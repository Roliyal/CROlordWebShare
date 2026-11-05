<?php
if (!defined('ABSPATH')) exit;

final class Crolord_SEO_Verification {
    const RECEIPT = 'crolord_seo_baidu_received_';
    const INSPECT = 'crolord_seo_google_inspect_';
    const QUOTA = 'crolord_seo_baidu_quota';

    public static function fingerprint($url, $settings = null) {
        $s = $settings ?: Crolord_SEO_Core::settings(); $id = url_to_postid($url); $p = $id ? get_post($id) : null;
        $value = array('site'=>$s['site_name'],'home'=>Crolord_SEO_Core::home_info($s),'logo'=>Crolord_SEO_Core::image($s));
        if ($p) $value['post'] = array($p->post_title,$p->post_excerpt,$p->post_content,get_post_meta($id,Crolord_SEO_Core::META,true),get_post_thumbnail_id($id));
        foreach (Crolord_SEO_Core::sections($s) as $row) if (untrailingslashit($row['url']) === untrailingslashit($url)) {
            $d = Crolord_SEO_Editorial::describe($row,$s); $value['section'] = array($d['title'],$d['description'],$d['keywords']);
        }
        if (untrailingslashit($url) === untrailingslashit(home_url('/'))) {
            $value['navigation'] = array(); foreach (Crolord_SEO_Core::sections($s) as $row) { $d = Crolord_SEO_Editorial::describe($row,$s); $value['navigation'][] = array($row['url'],$row['name'],$d['title'],$d['description']); }
            $value['latest'] = array(); for($page=1,$pages=max(1,(int)ceil(Crolord_SEO_Discovery::total()/300));$page<=$pages;$page++) foreach(Crolord_SEO_Discovery::posts($page)as$post) if (Crolord_SEO_Core::public_post($post)) $value['latest'][] = array($post->ID,$post->post_title,$post->post_excerpt,hash('sha256',$post->post_content),get_post_thumbnail_id($post->ID));
        }
        return hash('sha256',wp_json_encode($value));
    }

    public static function received($url, $settings = null) {
        $s = $settings ?: Crolord_SEO_Core::settings(); $r = get_option(self::RECEIPT . hash('sha256',$url),array());
        return is_array($r) && ($r['credential_key'] ?? '') === Crolord_SEO_Discovery::proof_key($s,'baidu') && ($r['fingerprint'] ?? '') === self::fingerprint($url,$s) ? $r : array();
    }

    public static function tomorrow($at = null) {
        $date = new DateTimeImmutable('@' . ($at ?: time()));
        return $date->setTimezone(new DateTimeZone('Asia/Shanghai'))->modify('tomorrow')->setTime(0,5)->getTimestamp();
    }

    public static function quota($s = null) {
        $s = $s ?: Crolord_SEO_Core::settings(); $key = Crolord_SEO_Discovery::proof_key($s,'baidu'); $q = get_option(self::QUOTA,array());
        if (!is_array($q) || ($q['credential_key'] ?? '') !== $key) $q = array();
        if (!$q) { $status = (array)get_option(Crolord_SEO_Discovery::STATUS,array()); $r = $status['baidu'] ?? array();
            if (($r['credential_key'] ?? '') === $key && ($r['provider_reason'] ?? '') === 'over quota') $q = array('credential_key'=>$key,'until'=>self::tomorrow($r['at'] ?? time()),'at'=>(int)($r['at'] ?? 0));
        }
        if (($q['until'] ?? 0) <= time()) { unset($q['until']); if (isset($q['at']) && self::tomorrow($q['at']) <= time()) unset($q['remain']); }
        return $q;
    }

    public static function due($s = null) { $q = self::quota($s); return max(time(),(int)($q['until'] ?? 0)); }
    public static function limit($s = null) { $q = self::quota($s); return isset($q['remain']) && $q['remain'] > 0 ? min(100,(int)$q['remain']) : 1; }

    public static function record($entries, $result, $http, $body, $s) {
        $key = Crolord_SEO_Discovery::proof_key($s,'baidu');
        if (Crolord_SEO_Discovery::proof_key(Crolord_SEO_Core::settings(),'baidu') !== $key) return;
        if (($result['reason'] ?? '') === 'over quota') update_option(self::QUOTA,array('credential_key'=>$key,'until'=>self::tomorrow(),'at'=>time()),false);
        elseif ($http === 200 && is_array($body) && isset($body['remain']) && is_int($body['remain']) && $body['remain'] >= 0 && empty($body['error'])) update_option(self::QUOTA,array('credential_key'=>$key,'remain'=>$body['remain'],'until'=>$body['remain'] === 0 ? self::tomorrow() : 0,'at'=>time()),false);
        if ($http!==200 || !is_array($body) || !is_int($body['success'] ?? null) || $body['success']<0 || $body['success']>count($entries) || !empty($body['error'])) return;
        $accepted=array();$urls=array_column(array_column($entries,'value'),'url');
        if ($body['success']===count($entries)) $accepted=array_fill_keys($urls,true);
        else {
            $rejected=array();foreach(array('not_same_site','not_valid')as$field)if(is_array($body[$field]??null))foreach($body[$field]as$url)if(is_string($url)&&in_array($url,$urls,true))$rejected[$url]=true;
            if(count($rejected)!==count($entries)-$body['success'])return;
            foreach($urls as$url)if(!isset($rejected[$url]))$accepted[$url]=true;
        }
        foreach ($entries as $entry) {
            $v = $entry['value']; $url = Crolord_SEO_Core::public_url($v['url']); if (!$url || !isset($accepted[$url]) || empty($v['fingerprint'])) continue;
            $queued = get_option(Crolord_SEO_Batches::queue_name('baidu',$url),array());
            if (($queued['generation'] ?? '') !== ($v['generation'] ?? '') || Crolord_SEO_Discovery::proof_key(Crolord_SEO_Core::settings(),'baidu') !== $key) continue;
            update_option(self::RECEIPT . hash('sha256',$url),array('at'=>time(),'http'=>200,'credential_key'=>$key,'fingerprint'=>$v['fingerprint']),false);
        }
    }

    public static function console($engine) {
        if ($engine === 'baidu') return 'https://ziyuan.baidu.com/linksubmit/index?site=' . rawurlencode(home_url('/'));
        return $engine === 'google' ? 'https://search.google.com/search-console' : 'https://www.bing.com/webmasters/';
    }

    public static function response_fields($receipt) {
        $source=is_array($receipt['response_fields'] ?? null)?$receipt['response_fields']:array();$out=array();
        foreach(array('success','remain','error')as$key)if(is_int($source[$key]??null)&&$source[$key]>=0)$out[$key]=$source[$key];
        if(in_array($source['message']??'',array('over quota','site error','empty content','only 2000 urls are allowed once','token is not valid','not found','internal error, please try later'),true))$out['message']=$source['message'];
        foreach(array('not_same_site','not_valid')as$key)if(is_array($source[$key]??null))$out[$key]=array_values(array_filter($source[$key],function($url){return is_string($url)&&Crolord_SEO_Core::public_url($url);}));
        return $out;
    }

    public static function official_link($link, $property) {
        if (!is_string($link) || strlen($link)>2048 || preg_match('/[\x00-\x20\\\\]/',$link)) return '';
        $u = wp_parse_url($link); if (!$u || ($u['scheme'] ?? '') !== 'https' || ($u['host'] ?? '') !== 'search.google.com' || isset($u['user']) || isset($u['pass']) || isset($u['port']) || isset($u['fragment']) || !preg_match('~^/(?:u/[0-9]+/)?search-console/inspect/?$~D',$u['path'] ?? '')) return '';
        parse_str($u['query'] ?? '',$query); if (($query['resource_id'] ?? '') !== $property || !is_string($query['id'] ?? null) || !preg_match('/^[A-Za-z0-9_-]{1,512}$/D',$query['id'])) return '';
        foreach (array_keys($query) as $key) if (!in_array($key,array('resource_id','id','utm_medium','utm_source','hl'),true)) return '';
        return $link;
    }

    public static function cached($url) {
        if (!Crolord_SEO_Core::public_url($url)) return array();
        $r = get_option(self::INSPECT . hash('sha256',$url),array()); $s = Crolord_SEO_Core::settings();
        return is_array($r) && ($r['credential_key'] ?? '') === Crolord_SEO_Discovery::proof_key($s,'google') ? $r : array();
    }

    /** Read the indexed version only. This endpoint never uploads, requests indexing, or consumes a submission queue. */
    public static function inspect($url) {
        $url = Crolord_SEO_Core::public_url($url); $s = Crolord_SEO_Core::settings();
        if (!$url || Crolord_SEO_Core::conflict() || empty($s['google_credentials'])) return array('ok'=>false,'message'=>'只能核验本站允许索引的公开网址，并需保存 Google 凭据。');
        $cached = self::cached($url); if ($cached && ($cached['at'] ?? 0)>time()-900) return $cached;
        $lock_name = self::INSPECT . 'lock_' . hash('sha256',$url); $lock = array('until'=>time()+90,'id'=>wp_generate_uuid4()); $prior = get_option($lock_name);
        if (is_array($prior) && ($prior['until'] ?? 0)<time()) Crolord_SEO_Discovery::replace_row($lock_name,maybe_serialize($prior));
        if (!add_option($lock_name,$lock,'',false)) return array('ok'=>false,'message'=>'此网址的官方回读正在进行，请稍后查看。');
        try {
            $key = Crolord_SEO_Discovery::proof_key($s,'google'); $auth = Crolord_SEO_Discovery::google_token($s);
            if (empty($auth['token'])) return array('ok'=>false,'message'=>'Google 授权未确认，本次没有请求收录。');
            $access = Crolord_SEO_Discovery::google_resource($s,$auth['token']);
            if (($access['check'] ?? '') !== 'ready') return array('ok'=>false,'message'=>$access['message']);
            $response = wp_safe_remote_request('https://searchconsole.googleapis.com/v1/urlInspection/index:inspect',array('method'=>'POST','timeout'=>15,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>65536,'headers'=>array('Authorization'=>'Bearer ' . $auth['token'],'Content-Type'=>'application/json; charset=utf-8'),'body'=>wp_json_encode(array('inspectionUrl'=>$url,'siteUrl'=>$access['property'],'languageCode'=>'zh-CN'))));
            $http = is_wp_error($response)?0:(int)wp_remote_retrieve_response_code($response); $body = is_wp_error($response)?null:json_decode(wp_remote_retrieve_body($response),true);
            $out = array('ok'=>false,'at'=>time(),'http'=>$http,'credential_key'=>$key,'message'=>'Google 尚未返回可核验的单网址报告；本次没有请求收录。');
            if ($http===200 && is_array($body['inspectionResult'] ?? null) && is_array($body['inspectionResult']['indexStatusResult'] ?? null)) {
                $source = $body['inspectionResult']; $index = $source['indexStatusResult'];
                $out['ok']=true; $out['message']='已只读回查 Google 索引记录；这不是本次提交通知的逐条受理回执。';
                $out['link']=self::official_link($source['inspectionResultLink'] ?? '',$access['property']);
                foreach (array('verdict','robotsTxtState','indexingState','pageFetchState') as $field) if (is_string($index[$field] ?? null) && preg_match('/^[A-Z0-9_]{1,60}$/D',$index[$field])) $out[$field]=$index[$field];
                if (is_string($index['coverageState'] ?? null)) $out['coverage']=Crolord_SEO_Core::text($index['coverageState'],200);
                if (is_string($index['lastCrawlTime'] ?? null) && preg_match('/^\d{4}-\d\d-\d\dT[0-9:.]+Z$/D',$index['lastCrawlTime']) && strtotime($index['lastCrawlTime'])) $out['last_crawl']=strtotime($index['lastCrawlTime']);
            } elseif ($http===429) $out['message']='Google 单网址检查达到限额；稍后再核验，本次没有重新提交。';
            elseif (in_array($http,array(401,403),true)) $out['message']='Google 拒绝读取此网址的索引记录，请核对 Search Console 权限。';
            if (!Crolord_SEO_Core::public_url($url) || Crolord_SEO_Discovery::proof_key(Crolord_SEO_Core::settings(),'google') !== $key) return array('ok'=>false,'message'=>'网址公开状态或凭据已变化，请刷新后核对。');
            update_option(self::INSPECT . hash('sha256',$url),$out,false); return $out;
        } finally { Crolord_SEO_Discovery::replace_row($lock_name,maybe_serialize($lock)); }
    }

    public static function inspection_markup($url) {
        $r = self::cached($url); $html='';
        if ($r) {
            $html.='<small>' . esc_html($r['message']) . (!empty($r['http'])?' · HTTP ' . absint($r['http']):'') . ' · ' . esc_html(wp_date('Y-m-d H:i:s',$r['at'])) . '</small>';
            if (!empty($r['ok'])) {
                $html.='<small>Google 索引：' . esc_html(($r['verdict'] ?? '')==='PASS'?'已收录':($r['coverage'] ?? '尚无明确结论')) . (!empty($r['last_crawl'])?' · 最近抓取 ' . esc_html(wp_date('Y-m-d H:i:s',$r['last_crawl'])):' · 未返回抓取时间') . '</small>';
                if (!empty($r['link'])) $html.='<a href="' . esc_url($r['link']) . '" target="_blank" rel="noopener noreferrer">打开 Google 本网址报告 ↗</a>';
            }
        }
        return $html;
    }

    public static function tools($engine,$url) {
        if (!Crolord_SEO_Core::public_url($url)) return;
        echo '<div class="cseo-url-tools" data-url="' . esc_attr($url) . '"><button type="button" class="button-link cseo-copy-url">复制网址</button>';
        if ($engine==='google') echo '<button type="button" class="button-link cseo-inspect-url">读取 Google 官方结果</button><div class="cseo-url-inspection" aria-live="polite">' . self::inspection_markup($url) . '</div>';
        else echo '<a href="' . esc_url(self::console($engine)) . '" target="_blank" rel="noopener noreferrer">' . ($engine==='baidu'?'百度普通收录 / 数据反馈':'Bing IndexNow / 网址检查') . ' ↗</a><small>官方后台展示情况：未核对。打开后使用本条网址核对。</small>';
        echo '</div>';
    }
}
