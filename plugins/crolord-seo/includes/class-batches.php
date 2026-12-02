<?php
if (!defined('ABSPATH')) exit;

final class Crolord_SEO_Batches {
    const PREFIX = 'crolord_seo_batch_';
    const ENGINES = array('google'=>'Google', 'baidu'=>'百度', 'indexnow'=>'IndexNow / Bing 等');

    public static function queue_name($engine,$url) { return Crolord_SEO_Discovery::PREFIX . $engine . '_' . substr(hash('sha256',$url),0,32); }

    public static function enqueue_full($force = false, $only_engines = null) {
        if (Crolord_SEO_Core::conflict() || !get_option('blog_public')) return false;
        $s = Crolord_SEO_Core::settings(); $urls = Crolord_SEO_Discovery::public_urls();
        if (!$urls) return false;
        $queued = false;
        foreach (Crolord_SEO_Discovery::engines($s) as $engine=>$enabled) {
            if (is_array($only_engines) && !in_array($engine,$only_engines,true)) continue;
            $prior = self::summary($engine);
            if (!$force && $prior && $prior['current'] && $prior['pending']) continue;
            $items = $engine === 'google' ? array($urls[0]) : $urls;
            $id = wp_generate_uuid4(); $expected = array(); $values = array(); $results=array();
            foreach ($items as $url) {
                $generation = wp_generate_uuid4(); $expected[$url] = $generation;
                $received = !$force && $engine==='baidu'?Crolord_SEO_Verification::received($url,$s):array();
                if ($received) { $results[$url]=array('outcome'=>'skipped','http'=>200,'at'=>$received['at']); continue; }
                $values[] = array('url'=>$url,'engine'=>$engine,'attempt'=>0,'due'=>$engine==='baidu'?Crolord_SEO_Verification::due($s):time(),'generation'=>$generation,'bulk_id'=>$id,'fingerprint'=>Crolord_SEO_Verification::fingerprint($url,$s),'credential_key'=>Crolord_SEO_Discovery::proof_key($s,$engine));
            }
            $batch = array('id'=>$id,'at'=>time(),'scope'=>Crolord_SEO_Core::INDEX_SCOPE,'credential_key'=>Crolord_SEO_Discovery::proof_key($s,$engine),'expected'=>$expected,'coverage'=>$urls,'results'=>$results,'reported'=>array());
            update_option(self::PREFIX . $engine,$batch,false);
            foreach ($values as $value) update_option(self::queue_name($engine,$value['url']),$value,false);
            $queued = true;
        }
        if ($queued) Crolord_SEO_Discovery::schedule(time());
        if ($queued && defined('DISABLE_WP_CRON') && DISABLE_WP_CRON && !has_action('shutdown',array('Crolord_SEO_Discovery','run'))) add_action('shutdown',array('Crolord_SEO_Discovery','run'),99);
        return $queued;
    }

    /** One response updates only generations included in that request, and never a newer full-site batch. */
    public static function record($engine,$entries,$result,$http,$body = null) {
        $updates = array(); $reported = null;
        $received = $engine === 'baidu' && $http === 200 && is_array($body) && isset($body['success']) && is_int($body['success']) && $body['success'] >= 0 && $body['success'] <= count($entries) && empty($body['error']) ? $body['success'] : null;
        $rejected = array(); $explicit = false;
        if ($received !== null && $received < count($entries)) {
            $urls = array_column(array_column($entries,'value'),'url');
            foreach (array('not_same_site','not_valid') as $key) if (isset($body[$key]) && is_array($body[$key])) foreach ($body[$key] as $url) if (is_string($url) && in_array($url,$urls,true)) $rejected[$url] = true;
            $explicit = count($rejected) === count($entries)-$received;
        }
        foreach ($entries as $entry) {
            $v = $entry['value'];
            if (empty($v['bulk_id'])) continue;
            if (!empty($result['blocked'])) $outcome = 'failed';
            elseif (!empty($result['ok'])) $outcome = $engine === 'indexnow' && $http === 202 ? 'validation_pending' : 'accepted';
            elseif ($received !== null) $outcome = $explicit ? (isset($rejected[$v['url']]) ? 'failed' : 'accepted') : 'unconfirmed';
            elseif ((!empty($result['deferred']) && ($v['quota_attempt'] ?? 0)<3) || (!empty($result['retry']) && ($v['attempt'] ?? 0) < 3)) $outcome = 'retry';
            else $outcome = $http === 0 || ($http >= 200 && $http < 300) ? 'unconfirmed' : 'failed';
            $updates[] = array('url'=>$v['url'],'bulk_id'=>$v['bulk_id'],'generation'=>$v['generation'],'outcome'=>$outcome,'http'=>(int)$http,'at'=>time());
        }
        if (!$updates) return;
        for ($attempt=0;$attempt<3;$attempt++) {
            $old = get_option(self::PREFIX . $engine,array());
            if (!is_array($old) || empty($old['id'])) return;
            $next = $old;
            foreach ($updates as $update) {
                if ($update['bulk_id'] !== $old['id'] || ($old['expected'][$update['url']] ?? '') !== $update['generation']) continue;
                $next['results'][$update['url']] = array('outcome'=>$update['outcome'],'http'=>$update['http'],'at'=>$update['at']);
            }
            if ($received !== null) {
                $matched = array_values(array_filter($updates,function($u) use ($old) { return $u['bulk_id'] === $old['id'] && ($old['expected'][$u['url']] ?? '') === $u['generation']; }));
                $ids = array_column($matched,'generation'); sort($ids);
                if ($ids && (!empty($result['ok']) || count($matched) === count($entries))) $next['reported'][hash('sha256',implode('|',$ids))] = !empty($result['ok']) ? count($matched) : $received;
            }
            if ($next === $old || Crolord_SEO_Discovery::replace_row(self::PREFIX . $engine,maybe_serialize($old),$next)) return;
        }
    }

    public static function summary($engine, $settings = null) {
        $batch = get_option(self::PREFIX . $engine,array());
        if (!is_array($batch) || empty($batch['id']) || ($batch['scope'] ?? 0) !== Crolord_SEO_Core::INDEX_SCOPE || !is_array($batch['expected'] ?? null)) return array();
        $s = $settings ?? Crolord_SEO_Core::settings();
        $out = array('at'=>(int)$batch['at'],'current'=>isset($batch['credential_key']) && hash_equals(Crolord_SEO_Discovery::proof_key($s,$engine),(string)$batch['credential_key']),'total'=>count($batch['expected']),'accepted'=>0,'pending'=>0,'failed'=>0,'unconfirmed'=>0,'excluded'=>0,'superseded'=>0,'validation_pending'=>0,'skipped'=>0,'next_due'=>0,'rows'=>array(),'coverage'=>array());
        foreach ($batch['expected'] as $url=>$generation) {
            if (!Crolord_SEO_Core::public_url($url)) { $out['excluded']++; continue; }
            $receipt = $batch['results'][$url] ?? array();
            $state = $receipt['outcome'] ?? '';
            if (!in_array($state,array('accepted','failed','unconfirmed','validation_pending','skipped'),true)) {
                $queue = get_option(self::queue_name($engine,$url),array());
                $state = ($queue['generation'] ?? '') === $generation ? 'pending' : 'superseded';
                if ($state==='pending') { $due=$engine==='baidu'?max((int)($queue['due'] ?? 0),Crolord_SEO_Verification::due($s)):(int)($queue['due'] ?? time()); $out['next_due']=$out['next_due']?min($due,$out['next_due']):$due; }
            }
            $out[$state]++;
            $out['rows'][] = array('url'=>$url,'state'=>$state,'http'=>(int)($receipt['http'] ?? 0));
        }
        foreach (($batch['coverage'] ?? array()) as $url) if (Crolord_SEO_Core::public_url($url)) $out['coverage'][] = $url;
        $out['reported_received'] = array_sum((array)($batch['reported'] ?? array()));
        return $out;
    }

    public static function snapshot($settings) {
        $batches = array(); $pending = 0; $next_due = 0;
        foreach (array_keys(self::ENGINES) as $engine) {
            $batch = $batches[$engine] = self::summary($engine, $settings);
            if (!$batch || !$batch['current'] || !$batch['pending']) continue;
            $pending += $batch['pending'];
            $next_due = $next_due ? min($next_due, $batch['next_due']) : $batch['next_due'];
        }
        return array('batches'=>$batches, 'pending'=>$pending, 'next_due'=>$next_due);
    }

    public static function markup($engine, $s) {
        if (!$s) return;
        echo '<div class="cseo-batch"><strong>最近全站批次</strong><small>' . esc_html(wp_date('Y-m-d H:i:s',$s['at'])) . ($s['current'] ? '' : ' · 凭据已变更，此批次仅作历史记录') . '</small>';
        $unit = $engine === 'google' ? '份地图' : '个网址';
        echo '<p>计划 ' . $s['total'] . ' ' . $unit . ' · 已接收 ' . $s['accepted'] . ' · 排队 ' . $s['pending'] . ' · 失败 ' . $s['failed'] . ' · 待确认 ' . ($s['unconfirmed']+$s['validation_pending']) . '</p>';
        if($s['skipped'])echo '<small>未变化，沿用此前接口回执：' . $s['skipped'] . ' 个；本次没有再次发送。</small>';
        if($s['pending']&&$s['next_due']>time())echo '<small>下次处理：' . esc_html(wp_date('Y-m-d H:i:s',$s['next_due'])) . '；等待期间不重复请求接口。</small>';
        if ($s['excluded'] || $s['superseded']) echo '<small>已排除 ' . $s['excluded'] . ' · 已被新任务替代 ' . $s['superseded'] . '</small>';
        if ($engine === 'baidu' && $s['reported_received'] !== $s['accepted']) echo '<small>接口报告接收 ' . $s['reported_received'] . ' 个，逐项确认 ' . $s['accepted'] . ' 个。</small>';
        if ($engine === 'google') {
            echo '<p>该站点地图覆盖 ' . count($s['coverage']) . ' 个公开网址；页面抓取与收录仍由 Google 处理。</p><details><summary>查看地图覆盖的网址（' . count($s['coverage']) . '）</summary><ul>';
            foreach ($s['coverage'] as $url) { echo '<li><a href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">' . esc_html($url) . '</a><span>此网址包含在站点地图中；单网址索引状态需另行回读。</span>'; Crolord_SEO_Verification::tools($engine,$url); echo '</li>'; }
        } else {
            $labels = array('accepted'=>'接口已接收；官方后台记录未核对','pending'=>'排队中','failed'=>'接口未接收','unconfirmed'=>'回执待确认','superseded'=>'已由新任务替代','validation_pending'=>'已接收，密钥验证待完成','skipped'=>'未变化，本次未重新发送');
            echo '<details><summary>查看逐项网址与回执（' . count($s['rows']) . '）</summary><ul>';
            foreach ($s['rows'] as $row) { echo '<li><a href="' . esc_url($row['url']) . '" target="_blank" rel="noopener noreferrer">' . esc_html($row['url']) . '</a><span>' . esc_html($labels[$row['state']]) . ($row['http'] ? ' · HTTP ' . $row['http'] : '') . '</span>'; Crolord_SEO_Verification::tools($engine,$row['url']); echo '</li>'; }
        }
        echo '</ul></details></div>';
    }
}
