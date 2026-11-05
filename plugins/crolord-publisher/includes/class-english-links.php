<?php
if (!defined('ABSPATH')) { exit; }

/** Explicit historical URL migration. It never enters the social publishing queue. */
final class Crolord_Publisher_English_Links {
    const STATE = 'crolord_publisher_english_links';
    const MAP = 'crolord_publisher_english_redirects';
    const LOCK = 'crolord_publisher_english_lock';
    const HISTORY = 'crolord_publisher_english_history';
    private static $map = null;

    public static function boot() {
        add_action('admin_menu', function () { add_management_page('英文网址', '英文网址', 'manage_options', 'crolord-publisher-links', array(__CLASS__, 'page')); });
        add_action('wp_ajax_crolord_publisher_english_links', array(__CLASS__, 'ajax'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
        add_action('template_redirect', array(__CLASS__, 'redirect'), 1);
        add_filter('the_content', array(__CLASS__, 'html'), 99);
        add_filter('widget_text_content', array(__CLASS__, 'html'), 99);
        add_filter('widget_block_content', array(__CLASS__, 'html'), 99);
        add_filter('wp_nav_menu_objects', array(__CLASS__, 'menus'), 99);
    }
    public static function allowed() { return current_user_can('manage_options') && current_user_can('crolord_publish_social'); }
    public static function assets($hook) {
        if ($hook !== 'tools_page_crolord-publisher-links' || !self::allowed()) return;
        wp_enqueue_script('crolord-publisher-links', plugins_url('assets/english-links.js', CROLORD_PUBLISHER_FILE), array(), CROLORD_PUBLISHER_VERSION, true);
        wp_localize_script('crolord-publisher-links', 'CrolordEnglishLinks', array('ajax'=>admin_url('admin-ajax.php'), 'nonce'=>wp_create_nonce('crolord_publisher_english_links')));
        wp_enqueue_style('crolord-publisher-links', plugins_url('assets/english-links.css', CROLORD_PUBLISHER_FILE), array(), CROLORD_PUBLISHER_VERSION);
    }
    public static function chinese($value) { return Crolord_Publisher_Poetic_Slug::chinese(rawurldecode((string)$value)); }
    public static function path($url) {
        if (!is_string($url) || preg_match('/[\x00-\x20\\\\]/', $url)) return '';
        $p = wp_parse_url($url); $home = wp_parse_url(home_url('/'));
        if (!is_array($p) || isset($p['user']) || isset($p['pass'])) return '';
        if (isset($p['host'])) {
            if (!in_array(strtolower($p['scheme'] ?? ''), array('http','https'), true) || strtolower($p['host']) !== strtolower($home['host']) || ($p['port'] ?? null) !== ($home['port'] ?? null)) return '';
        } elseif (substr($url,0,1) !== '/' || substr($url,0,2) === '//') return '';
        $raw = $p['path'] ?? '/';
        if (preg_match('/%(?:2f|5c|00)/i', $raw)) return '';
        $path = rawurldecode($raw);
        if (preg_match('/[\x00-\x1f\\\\]/', $path) || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $path)) return '';
        return '/' . trim($path, '/') . (trim($path,'/') !== '' ? '/' : '');
    }
    private static function public_post($post) {
        if (!$post) return false;
        $post = get_post($post);
        if (!$post || $post->post_status !== 'publish' || $post->post_password || !is_post_type_viewable($post->post_type) || in_array($post->post_type,array('attachment','journal_fave'),true)) return false;
        foreach (array_merge(array($post->ID),get_post_ancestors($post)) as $id) {
            $p = get_post($id); $template = (string)get_post_meta($id,'_wp_page_template',true);
            if (!$p || $p->post_status !== 'publish' || $p->post_password || $p->post_name === 'echoes' || preg_match('/(?:echoes|chatgpt)/i',$template)) return false;
        }
        $url = get_permalink($post);
        return self::path($url) && !wp_parse_url($url,PHP_URL_QUERY) && (int)url_to_postid($url) === (int)$post->ID;
    }
    private static function object($entry) {
        if ($entry['kind'] === 'post') {
            $p = get_post($entry['id']);
            if (!self::public_post($p) || !current_user_can('edit_post',$p->ID)) return null;
            return array('slug'=>$p->post_name,'title'=>$p->post_title,'url'=>get_permalink($p),'object'=>$p);
        }
        $tax = get_taxonomy($entry['taxonomy']);
        $term = $tax && is_taxonomy_viewable($tax) ? get_term($entry['id'],$entry['taxonomy']) : null;
        if (!$term || is_wp_error($term) || !current_user_can($tax->cap->manage_terms)) return null;
        $url = get_term_link($term);
        if (is_wp_error($url) || !self::path($url) || wp_parse_url($url,PHP_URL_QUERY)) return null;
        return array('slug'=>$term->slug,'title'=>$term->name,'url'=>$url,'object'=>$term);
    }
    private static function source_hash($o) { return hash('sha256', $o['slug'].'|'.$o['title']); }
    private static function snapshot($kind,$id,$taxonomy,$o) {
        return array('kind'=>$kind,'id'=>(int)$id,'taxonomy'=>$taxonomy,'title'=>$o['title'],'old_slug'=>$o['slug'],'old_url'=>$o['url'],'hash'=>self::source_hash($o));
    }
    public static function scan() {
        $items=array(); $snapshots=array(); $counts=array('posts'=>0,'terms'=>0,'media'=>0); $media=array();
        $types=array();
        foreach (get_post_types(array('public'=>true),'objects') as $type) if (is_post_type_viewable($type) && !in_array($type->name,array('attachment','journal_fave'),true)) $types[]=$type->name;
        $posts=get_posts(array('post_type'=>$types,'post_status'=>'publish','has_password'=>false,'posts_per_page'=>2001,'orderby'=>'ID','order'=>'ASC','suppress_filters'=>false));
        if (count($posts)>2000) throw new RuntimeException('公开内容超过本次扫描上限，未创建不完整迁移。');
        foreach ($posts as $post) {
            $e=array('kind'=>'post','id'=>$post->ID,'taxonomy'=>'');$o=self::object($e); if (!$o) continue;
            $counts['posts']++; $s=self::snapshot('post',$post->ID,'',$o);$snapshots[]=$s;
            if (self::chinese($o['slug'])) $items[]=$s+array('status'=>'pending','slug'=>'','started'=>false,'request'=>hash('sha256',wp_generate_uuid4().'|'.$o['url']),'attempts'=>0);
        }
        foreach (get_taxonomies(array('public'=>true),'objects') as $tax) {
            if (!is_taxonomy_viewable($tax) || !current_user_can($tax->cap->manage_terms)) continue;
            $terms=get_terms(array('taxonomy'=>$tax->name,'hide_empty'=>false,'number'=>2001));
            if (is_wp_error($terms)) throw new RuntimeException('分类与标签清单读取失败，未创建不完整迁移。');
            if (count($terms)>2000) throw new RuntimeException('分类与标签超过本次扫描上限。');
            foreach ($terms as $term) {
                $e=array('kind'=>'term','id'=>$term->term_id,'taxonomy'=>$tax->name);$o=self::object($e);if (!$o) continue;
                $counts['terms']++; $s=self::snapshot('term',$term->term_id,$tax->name,$o);$snapshots[]=$s;
                if (self::chinese($o['slug'])) $items[]=$s+array('status'=>'pending','slug'=>'','started'=>false,'request'=>hash('sha256',wp_generate_uuid4().'|'.$o['url']),'attempts'=>0);
            }
        }
        $attachments=get_posts(array('post_type'=>'attachment','post_status'=>'inherit','posts_per_page'=>2001,'orderby'=>'ID','order'=>'ASC'));
        if (count($attachments)>2000) throw new RuntimeException('媒体超过本次扫描上限。');
        foreach ($attachments as $a) {
            if ($a->post_parent && !self::public_post(get_post($a->post_parent))) continue;
            $counts['media']++; $url=wp_get_attachment_url($a->ID);
            if (self::path($url) && self::chinese(wp_parse_url($url,PHP_URL_PATH))) $media[]=array('id'=>$a->ID,'url'=>$url);
        }
        $s=array('id'=>wp_generate_uuid4(),'by'=>get_current_user_id(),'at'=>time(),'counts'=>$counts,'items'=>$items,'snapshots'=>$snapshots,'media'=>$media);
        update_option(self::STATE,$s,false); return $s;
    }
    private static function locked($work) {
        global $wpdb; $lease=(time()+90).'|'.wp_generate_uuid4();
        $held=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM $wpdb->options WHERE option_name=%s",self::LOCK));
        if ($held && (int)$held<time()) $wpdb->query($wpdb->prepare("DELETE FROM $wpdb->options WHERE option_name=%s AND option_value=%s",self::LOCK,$held));
        if (!add_option(self::LOCK,$lease,'',false)) throw new RuntimeException('另一项网址操作尚未结束，请稍后继续。');
        try { wp_cache_delete(self::STATE,'options');return $work(); }
        finally { $wpdb->query($wpdb->prepare("DELETE FROM $wpdb->options WHERE option_name=%s AND option_value=%s",self::LOCK,$lease));wp_cache_delete(self::LOCK,'options'); }
    }
    private static function unique($slug,$e,$o) {
        $slug=Crolord_Publisher_Poetic_Slug::candidate($slug);
        if ($e['kind']==='term') return wp_unique_term_slug($slug,$o['object']);
        $p=$o['object'];
        for ($i=0;$i<100;$i++) {
            $try=wp_unique_post_slug($i?$slug.'-'.($i+1):$slug,$p->ID,'publish',$p->post_type,(int)$p->post_parent);
            $collision=get_page_by_path($try,OBJECT,array('post','page'));
            if (!$collision || (int)$collision->ID===(int)$p->ID) return $try;
        }
        throw new RuntimeException('英文名称冲突过多，未改动网址。');
    }
    public static function generate($state) {
        foreach ($state['items'] as $i=>$e) {
            if (!in_array($e['status'],array('pending','generating'),true)) continue;
            $o=self::object($e);
            if (!$o || !hash_equals($e['hash'],self::source_hash($o))) {$e['status']='changed';$e['message']='来源已改变，重新扫描后处理。';}
            else try {
                $hash=hash('sha256','poetic-v1|'.$e['title']);$cache=get_transient('cp_poetic_'.$hash);
                if (is_string($cache) && $cache!=='') $candidate=Crolord_Publisher_Poetic_Slug::candidate($cache);
                else {
                    if (!class_exists('Crolord_Echoes_Account')) throw new RuntimeException('需要现有 Echoes 登录会话。');
                    $body=Crolord_Publisher_Poetic_Slug::request_body('historical-'.$e['kind'].'-'.$e['id'],array('title'=>$e['title'],'request'=>$e['request']));
                    $started=$e['started'];$e['started']=true;$e['status']='generating';$state['items'][$i]=$e;update_option(self::STATE,$state,false);
                    $r=Crolord_Echoes_Account::request($started?'poll':'start',$body,5);
                    if (is_wp_error($r)) throw new RuntimeException($r->get_error_message());
                    if (($r['status']??'')==='running') {$state['items'][$i]=$e;update_option(self::STATE,$state,false);return $state;}
                    if (($r['status']??'')!=='done') throw new RuntimeException('英文名称生成未完成，请重试本项。');
                    $candidate=Crolord_Publisher_Poetic_Slug::candidate($r['result']['text']??'');set_transient('cp_poetic_'.$hash,$candidate,365*DAY_IN_SECONDS);
                }
                $e['candidate']=$candidate;$e['slug']=self::unique($candidate,$e,$o);$e['status']='ready';$e['message']='英文名称已准备，尚未改动网址。';
            } catch(Throwable $error) {
                $e['attempts']++;$e['message']='英文名称暂未就绪，请继续生成或检查 Echoes。';
                if ($e['attempts']>=5) $e['status']='failed';
            }
            $state['items'][$i]=$e;update_option(self::STATE,$state,false);return $state;
        }
        return $state;
    }
    private static function remember($e) {
        $path=self::path($e['old_url']); if (!$path || !self::chinese($path)) return;
        $map=get_option(self::MAP,array());
        // Only this feature's former Chinese paths belong here. Unchanged English
        // aliases (for example several item kinds pointing to Keepsakes) are not moves.
        foreach ($map as $old=>$unused) if (!self::chinese($old)) unset($map[$old]);
        if (isset($map[$path]) && ($map[$path]['kind']!==$e['kind'] || (int)$map[$path]['id']!==(int)$e['id'] || $map[$path]['taxonomy']!==$e['taxonomy'])) throw new RuntimeException('旧网址已有其他内容的跳转记录，未覆盖。');
        $map[$path]=array('kind'=>$e['kind'],'id'=>(int)$e['id'],'taxonomy'=>$e['taxonomy']);
        update_option(self::MAP,$map,false); self::$map=null;
    }
    private static function update_post($id,$slug) {
        $hooks=array(
            array('save_post_post',array('Crolord_Publisher','save'),30,3),
            array('save_post_post',array('Crolord_Publisher_Poetic_Slug','saved'),15,3),
            array('wp_after_insert_post',array('Crolord_Publisher_Automatic','after_insert'),40,4),
        ); $removed=array();
        foreach ($hooks as $h) if (remove_action($h[0],$h[1],$h[2])) $removed[]=$h;
        try { return wp_update_post(array('ID'=>$id,'post_name'=>$slug),true); }
        finally { foreach ($removed as $h) add_action($h[0],$h[1],$h[2],$h[3]); }
    }
    public static function apply($state) {
        foreach ($state['items'] as $i=>$e) {
            if (!in_array($e['status'],array('ready','applying'),true)) continue;
            $o=self::object($e);
            if ($e['status']==='applying' && $o && $o['slug']===$e['slug']) {$e['status']='done';$e['url']=$o['url'];}
            elseif (!$o || !hash_equals($e['hash'],self::source_hash($o))) {$e['status']='changed';$e['message']='来源已改变，未覆盖当前编辑。';}
            else try {
                $e['slug']=self::unique($e['candidate'],$e,$o);
                // Preserve exact old paths, including descendants whose own names are English.
                foreach ($state['snapshots'] as $snapshot) self::remember($snapshot);
                $e['status']='applying';$state['items'][$i]=$e;update_option(self::STATE,$state,false);
                $result=$e['kind']==='post'?self::update_post($e['id'],$e['slug']):wp_update_term($e['id'],$e['taxonomy'],array('slug'=>$e['slug']));
                if (is_wp_error($result) || !$result) throw new RuntimeException('网址未能保存。');
                $actual=self::object($e);
                if (!$actual || $actual['slug']!==$e['slug'] || self::chinese($actual['slug'])) throw new RuntimeException('网址保存后核对未通过，请重新扫描。');
                if ($e['kind']==='post') add_post_meta($e['id'],'_wp_old_slug',$e['old_slug'],false);
                $e['url']=$actual['url'];$e['status']='done';$e['message']='已改为英文；旧网址 301 跳转到同一内容。';
                if (class_exists('Crolord_SEO_Discovery')) {
                    Crolord_SEO_Discovery::purge(array($e['old_url'],$e['url'],home_url('/')));
                    if ($e['kind']==='term') Crolord_SEO_Discovery::enqueue(array(home_url('/')));
                } elseif (function_exists('wp_cache_clear_cache')) wp_cache_clear_cache();
            } catch(Throwable $error) {$e['status']='failed';$e['message']=sanitize_text_field($error->getMessage());}
            if ($e['status']==='done') {
                $history=get_option(self::HISTORY,array());$entry=$e;$entry['at']=time();
                unset($entry['request'],$entry['attempts'],$entry['started'],$entry['hash']);
                $history[self::path($e['old_url'])]=$entry;update_option(self::HISTORY,$history,false);
            }
            $state['items'][$i]=$e;update_option(self::STATE,$state,false);return $state;
        }
        return $state;
    }
    public static function verify($state) {
        foreach ($state['items'] as $i=>$e) {
            if ($e['status']!=='done' || isset($e['redirect_check'])) continue;
            $current=self::object($e);$target=$current?$current['url']:'';
            $args=array('timeout'=>10,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>1024,'cookies'=>array(),'headers'=>array('Cookie'=>''));
            $check=array('at'=>time(),'http'=>0,'target_http'=>0,'ok'=>false);
            if ($target && self::path($e['old_url']) && self::path($target)!==self::path($e['old_url'])) {
                $old=wp_safe_remote_head($e['old_url'],$args);
                if (!is_wp_error($old)) {
                    $check['http']=(int)wp_remote_retrieve_response_code($old);
                    $location=wp_remote_retrieve_header($old,'location');
                    if ($check['http']===301 && is_string($location) && self::path($location)===self::path($target)) {
                        $new=wp_safe_remote_head($target,$args);
                        if (!is_wp_error($new)) $check['target_http']=(int)wp_remote_retrieve_response_code($new);
                        $check['ok']=$check['target_http']===200;
                    }
                }
            }
            $e['redirect_check']=$check;$state['items'][$i]=$e;update_option(self::STATE,$state,false);
            $history=get_option(self::HISTORY,array());if (isset($history[self::path($e['old_url'])])) {$history[self::path($e['old_url'])]['redirect_check']=$check;update_option(self::HISTORY,$history,false);}
            return $state;
        }
        return $state;
    }
    private static function target($e) {
        if ($e['kind']==='post') return self::public_post(get_post($e['id']))?get_permalink($e['id']):'';
        $tax=get_taxonomy($e['taxonomy']);$term=$tax && is_taxonomy_viewable($tax)?get_term($e['id'],$e['taxonomy']):null;
        if (!$term || is_wp_error($term)) return '';
        $url=get_term_link($term);return !is_wp_error($url)?$url:'';
    }
    public static function rewrite_url($url) {
        $path=self::path($url);if (!$path) return $url;
        if (self::$map===null) self::$map=get_option(self::MAP,array());
        if (!isset(self::$map[$path])) return $url;
        $target=self::target(self::$map[$path]);$next=self::path($target);
        if (!$next || $path===$next) return $url;
        $parts=wp_parse_url($url);
        return $target.(isset($parts['query'])?'?'.$parts['query']:'').(isset($parts['fragment'])?'#'.$parts['fragment']:'');
    }
    public static function redirect() {
        if (is_admin() || !is_404() || !in_array($_SERVER['REQUEST_METHOD']??'GET',array('GET','HEAD'),true)) return;
        $request=wp_unslash($_SERVER['REQUEST_URI']??'');$path=self::path($request);if (!$path) return;
        $target=self::rewrite_url($request);
        if ($target===$request || !self::path($target) || self::path($target)===$path) return;
        wp_safe_redirect($target,301,'Publisher');exit;
    }
    public static function html($html) {
        if (!is_string($html) || !class_exists('WP_HTML_Tag_Processor') || !get_option(self::MAP,array())) return $html;
        $tags=new WP_HTML_Tag_Processor($html);
        while ($tags->next_tag()) foreach (array('href','src','poster') as $attr) {
            $url=$tags->get_attribute($attr);if (!is_string($url)) continue;
            $new=self::rewrite_url($url);if ($new!==$url) $tags->set_attribute($attr,$new);
        }
        return $tags->get_updated_html();
    }
    public static function menus($items) { foreach ($items as $item) if (isset($item->url)) $item->url=self::rewrite_url($item->url);return $items; }
    public static function markup($s) {
        if (empty($s['id'])) return '<p>点击「扫描中文地址」读取当前公开网址。</p>';
        $labels=array('pending'=>'待生成','generating'=>'生成中','ready'=>'待应用','applying'=>'保存中','done'=>'已迁移','failed'=>'待处理','changed'=>'来源已改变');
        $tally=array_count_values(array_column($s['items']??array(),'status'));
        $html='<p class="cp-links-summary">中文地址 '.count($s['items']??array()).' 个 · 已迁移 '.($tally['done']??0).' 个 · 待生成 '.(($tally['pending']??0)+($tally['generating']??0)).' 个 · 待应用 '.($tally['ready']??0).' 个</p>';
        if (isset($s['counts'])) $html.='<p>已扫描公开内容 '.(int)$s['counts']['posts'].' 篇、分类与标签 '.(int)$s['counts']['terms'].' 个、媒体 '.(int)$s['counts']['media'].' 个。</p>';
        $html.='<table class="widefat striped"><thead><tr><th>内容</th><th>原网址</th><th>英文名称 / 新网址</th><th>结果</th></tr></thead><tbody>';
        foreach ($s['items']??array() as $e) {
            $html.='<tr><td>'.esc_html($e['title']).'<br><small>'.esc_html($e['kind']==='post'?'文章 / 页面':$e['taxonomy']).'</small></td><td><a href="'.esc_url($e['old_url']).'" target="_blank" rel="noopener">'.esc_html(rawurldecode($e['old_url'])).'</a></td><td>';
            $html.=isset($e['url'])?'<a href="'.esc_url($e['url']).'" target="_blank" rel="noopener">'.esc_html($e['url']).'</a>':esc_html($e['slug']?:'—');
            $html.='</td><td>'.esc_html($labels[$e['status']]??'待处理').'<br>'.esc_html($e['message']??'');
            if (isset($e['redirect_check'])) $html.='<br>'.(!empty($e['redirect_check']['ok'])?'实测：旧址 301 → 新址 200':'跳转尚未核对通过（HTTP '.(int)$e['redirect_check']['http'].' / '.(int)$e['redirect_check']['target_http'].'）');
            $html.='</td></tr>';
        }
        if (empty($s['items'])) $html.='<tr><td colspan="4">本次扫描未发现仍使用中文名称的公开内容或分类网址。</td></tr>';
        $html.='</tbody></table>';
        if (!empty($s['media'])) {
            $html.='<p>另有 '.count($s['media']).' 个中文媒体文件地址；文件尚未移动：</p><ul>';
            foreach ($s['media'] as $m) $html.='<li>'.esc_html($m['url']).'</li>';
            $html.='</ul>';
        }
        $history=get_option(self::HISTORY,array());
        if ($history && empty($s['items'])) {
            $html.='<details open><summary>历史迁移记录（'.count($history).' 条）</summary><table class="widefat striped"><thead><tr><th>内容</th><th>原网址（301）</th><th>当前英文网址</th></tr></thead><tbody>';
            foreach ($history as $e) {
                $target=self::target($e);if (!$target) continue;
                $html.='<tr><td>'.esc_html($e['title']).'</td><td><a href="'.esc_url($e['old_url']).'" target="_blank" rel="noopener">'.esc_html(rawurldecode($e['old_url'])).'</a></td><td><a href="'.esc_url($target).'" target="_blank" rel="noopener">'.esc_html($target).'</a>'.(!empty($e['redirect_check']['ok'])?'<br>实测：旧址 301 → 新址 200':'').'</td></tr>';
            }
            $html.='</tbody></table></details>';
        }
        return $html;
    }
    public static function page() {
        if (!self::allowed()) wp_die('没有权限。');$s=get_option(self::STATE,array());
        echo '<div class="wrap cp-english-links" data-run="'.esc_attr($s['id']??'').'"><h1>全站英文网址</h1><p>扫描已公开的文章、页面、分类与标签。复用 Publisher 的英文意译能力生成名称，应用后旧地址逐条 301 跳转到对应内容，站内正文和菜单链接同时使用新地址。已有英文名称保留。</p><p>此次只改网址，不新建或重发任何社交平台任务。生成和应用均保存进度，关闭页面后可继续。</p><p><button class="button" data-links="scan">扫描中文地址</button> <button class="button" data-links="generate">生成 / 继续生成英文名称</button> <button class="button button-primary" data-links="apply">应用 / 继续迁移</button> <button class="button" data-links="verify">检查旧址 301 跳转</button> <button class="button" data-links="stop" disabled>暂停</button></p><p class="cp-links-notice" role="status"></p><div class="cp-links-results">'.self::markup($s).'</div></div>';
    }
    public static function ajax() {
        check_ajax_referer('crolord_publisher_english_links','nonce');
        if (!self::allowed()) wp_send_json_error(array('message'=>'没有权限。'),403);
        $op=$_POST['operation']??'';$run=$_POST['run']??'';
        if (!is_string($op) || !in_array($op,array('scan','generate','apply','verify'),true) || !is_string($run)) wp_send_json_error(array('message'=>'操作无效。'),400);
        try {
            $s=self::locked(function()use($op,$run){
                if ($op==='scan') return self::scan();
                $s=get_option(self::STATE,array());
                if (empty($s['id']) || !hash_equals($s['id'],$run) || (int)$s['by']!==get_current_user_id()) throw new RuntimeException('迁移清单已改变，请刷新页面。');
                return $op==='generate'?self::generate($s):($op==='apply'?self::apply($s):self::verify($s));
            });
            $statuses=array_column($s['items'],'status');
            $more=$op==='generate'?(bool)array_intersect(array('pending','generating'),$statuses):($op==='apply'?(bool)array_intersect(array('ready','applying'),$statuses):false);
            if ($op==='verify') foreach ($s['items'] as $e) if ($e['status']==='done' && !isset($e['redirect_check'])) $more=true;
            wp_send_json_success(array('run'=>$s['id'],'html'=>self::markup($s),'more'=>$more,'failed'=>count(array_intersect(array('failed','changed'),$statuses))));
        } catch(Throwable $e) { wp_send_json_error(array('message'=>sanitize_text_field($e->getMessage())),400); }
    }
}
