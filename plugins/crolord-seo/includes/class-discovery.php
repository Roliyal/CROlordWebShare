<?php
if (!defined('ABSPATH')) exit;

final class Crolord_SEO_Discovery {
    const EVENT = 'crolord_seo_notify';
    const PREFIX = 'crolord_seo_notice_';
    const LOCK = 'crolord_seo_worker';
    const STATUS = 'crolord_seo_delivery';

    public static function boot() {
        add_action('template_redirect', array(__CLASS__, 'route'), -100);
        add_filter('robots_txt', array(__CLASS__, 'robots_txt'), 99, 2);
        add_filter('wp_sitemaps_enabled', array(__CLASS__, 'core_sitemap'), 99);
        add_action('wp_after_insert_post', array(__CLASS__, 'post_saved'), 100, 4);
        add_action(self::EVENT, array(__CLASS__, 'run'));
    }

    public static function deactivate() {
        wp_clear_scheduled_hook(self::EVENT);
        wp_clear_scheduled_hook(Crolord_SEO_Editorial::EVENT);
        self::purge();
    }

    public static function core_sitemap($enabled) { return Crolord_SEO_Core::conflict() ? $enabled : false; }
    public static function sitemap_url() { return home_url('/crolord-seo-sitemap.xml'); }

    public static function robots_txt($output, $public) {
        if (Crolord_SEO_Core::conflict() || !$public) return $output;
        $lines = preg_split('/\r?\n/', $output);
        $legacy = array(home_url('/wp-sitemap.xml'), self::sitemap_url());
        $lines = array_filter($lines, function ($line) use ($legacy) {
            return !preg_match('/^Sitemap:\s*(\S+)/i', trim($line), $m) || !in_array($m[1], $legacy, true);
        });
        return rtrim(implode("\n", $lines)) . "\n\nSitemap: " . self::sitemap_url() . "\n";
    }

    public static function xml($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_XML1, 'UTF-8'); }

    public static function post_types() {
        $types = array();
        foreach (get_post_types(array('public'=>true), 'objects') as $type) {
            if (!in_array($type->name, array('attachment','journal_fave'), true) && is_post_type_viewable($type)) $types[] = $type->name;
        }
        return $types;
    }

    /** Cursor is an offset over the same ID-sorted query on index and child pages. */
    public static function posts($page = 1) {
        return get_posts(array('post_type'=>self::post_types(), 'post_status'=>'publish', 'has_password'=>false,
            'posts_per_page'=>300, 'offset'=>(max(1, $page)-1)*300, 'orderby'=>'ID','order'=>'ASC','suppress_filters'=>false,
            'meta_query'=>array('relation'=>'OR', array('key'=>'_crolord_seo_noindex','compare'=>'NOT EXISTS'), array('key'=>'_crolord_seo_noindex','value'=>'1','compare'=>'!=')),
        ));
    }

    public static function total() {
        $query = new WP_Query(array('post_type'=>self::post_types(), 'post_status'=>'publish', 'has_password'=>false, 'posts_per_page'=>1, 'fields'=>'ids', 'no_found_rows'=>false,
            'meta_query'=>array('relation'=>'OR', array('key'=>'_crolord_seo_noindex','compare'=>'NOT EXISTS'), array('key'=>'_crolord_seo_noindex','value'=>'1','compare'=>'!='))));
        return (int) $query->found_posts;
    }

    public static function public_urls() {
        $urls = array();
        if (Crolord_SEO_Core::public_url(home_url('/'))) $urls[] = home_url('/');
        for ($page=1,$pages=max(1,(int)ceil(self::total()/300));$page<=$pages;$page++) foreach (self::posts($page) as $post) {
            if (!Crolord_SEO_Core::public_post($post)) continue;
            $url = Crolord_SEO_Core::public_url(get_permalink($post));
            if ($url) $urls[] = $url;
        }
        return array_values(array_unique($urls));
    }

    public static function sitemap_index() {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        for ($page=1, $pages=max(1, (int) ceil(self::total()/300)); $page<=$pages; $page++) {
            $xml .= '<sitemap><loc>' . self::xml(home_url('/crolord-seo-posts-' . $page . '.xml')) . '</loc></sitemap>';
        }
        return $xml . '</sitemapindex>';
    }

    public static function entry($url, $modified) {
        return '<url><loc>' . self::xml($url) . '</loc>' . ($modified ? '<lastmod>' . self::xml(gmdate('c', (int) $modified)) . '</lastmod>' : '') . '</url>';
    }

    public static function sitemap_page($number) {
        $s = Crolord_SEO_Core::settings();
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        if ($number === 1 && Crolord_SEO_Core::public_url(home_url('/'))) $xml .= self::entry(home_url('/'), (int) get_option('crolord_seo_home_modified', $s['modified']));
        foreach (self::posts($number) as $post) {
            if (!Crolord_SEO_Core::public_post($post)) continue;
            $url = Crolord_SEO_Core::public_url(get_permalink($post));
            if (!$url || untrailingslashit($url) === untrailingslashit(home_url('/'))) continue;
            // Public aliases (for example a map object pointing to Wayfarer) are not another page.
            if ((int)url_to_postid($url)!==(int)$post->ID) continue;
            $modified = max((int) get_post_modified_time('U', true, $post), (int) get_post_meta($post->ID, '_crolord_seo_modified', true));
            $xml .= self::entry($url, $modified);
        }
        return $xml . '</urlset>';
    }

    public static function route() {
        if (Crolord_SEO_Core::conflict()) return;
        $request = wp_parse_url(wp_unslash($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $base = rtrim(wp_parse_url(home_url('/'), PHP_URL_PATH) ?: '', '/');
        $path = substr((string) $request, strlen($base));
        $s = Crolord_SEO_Core::settings();
        $index = in_array($path, array('/crolord-seo-sitemap.xml','/sitemap.xml','/wp-sitemap.xml'), true);
        $child = preg_match('~^/crolord-seo-posts-([1-9][0-9]{0,5})\.xml$~D', $path, $match);
        $key = $s['indexnow_key'] && $path === '/' . $s['indexnow_key'] . '.txt';
        if (!$index && !$child && !$key) return;
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
        nocache_headers();
        header('X-Robots-Tag: noindex, follow', true);
        if (!get_option('blog_public') || ($key && !$s['indexnow_enabled'])) { status_header(404); exit; }
        if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', array('GET','HEAD'), true)) { status_header(405); header('Allow: GET, HEAD'); exit; }
        if ($child && (int) $match[1] > max(1, (int) ceil(self::total()/300))) { status_header(404); exit; }
        status_header(200);
        header('Content-Type: ' . ($key ? 'text/plain' : 'application/xml') . '; charset=UTF-8');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') exit;
        echo $key ? $s['indexnow_key'] : ($index ? self::sitemap_index() : self::sitemap_page((int) $match[1]));
        exit;
    }

    public static function purge($urls = null) {
        if ($urls !== null && function_exists('wpsc_delete_url_cache')) {
            foreach ($urls as $url) if (Crolord_SEO_Core::local_url($url)) wpsc_delete_url_cache($url);
        } elseif (function_exists('wp_cache_clear_cache')) wp_cache_clear_cache(is_multisite() ? get_current_blog_id() : 0);
        if (function_exists('rocket_clean_domain')) rocket_clean_domain();
        do_action('litespeed_purge_all');
        do_action('crolord_seo_cache_invalidated', $urls);
    }

    public static function post_saved($id, $post, $update, $before = null) {
        if (wp_is_post_revision($id) || wp_is_post_autosave($id)) return;
        $old_public = $before && $before->post_status === 'publish';
        if ($post->post_status !== 'publish' && !$old_public) return;
        $url = get_permalink($post);
        self::purge(array(home_url('/'), $url));
        update_option('crolord_seo_home_modified', time(), false);
        Crolord_SEO_Editorial::schedule();
        // Removed/private URLs are never sent to engines; their old notifications are discarded by the worker.
        if (Crolord_SEO_Core::public_post($post)) self::enqueue(array($url, home_url('/')));
    }

    public static function settings_saved($old, $new) {
        $before = array(); $targets = array(home_url('/'));
        foreach (array_merge(Crolord_SEO_Core::sections($old),Crolord_SEO_Core::sections($new)) as $row) $targets[]=$row['url'];
        foreach (array_unique($targets) as $url) $before[$url]=Crolord_SEO_Verification::fingerprint($url,$old);
        self::purge();
        Crolord_SEO_Editorial::refresh($new);
        update_option('crolord_seo_home_modified', time(), false);
        $urls = array(home_url('/'));
        foreach (Crolord_SEO_Core::sections($new) as $row) {
            $url = Crolord_SEO_Core::local_url($row['url']);
            $urls[] = $url;
            $id = url_to_postid($url);
            if ($id) update_post_meta($id, '_crolord_seo_modified', time());
        }
        // Anonymous source reads can fill page caches with the previous metadata.
        // Evict those entries after the new source snapshots are saved.
        self::purge($urls);
        $changed = array(); foreach (array_unique($urls) as $url) if (($before[$url] ?? '') !== Crolord_SEO_Verification::fingerprint($url,$new)) $changed[]=$url;
        if ($changed) self::enqueue($changed);
        // A settings save still notifies Google of the current map, without pushing every unchanged URL to Baidu.
        self::enqueue(array(home_url('/')),array('google'));
        foreach (self::engines($new) as $engine=>$enabled) if (self::proof_key($old,$engine)!==self::proof_key($new,$engine)) self::enqueue(self::public_urls(),array($engine));
    }

    public static function engines($s) {
        return array_filter(array('indexnow'=>!empty($s['indexnow_enabled']) && preg_match('/^[a-f0-9]{32}$/D', $s['indexnow_key']), 'baidu'=>!empty($s['baidu_token']), 'google'=>!empty($s['google_credentials'])));
    }

    public static function schedule($at = null) {
        if (!wp_next_scheduled(self::EVENT)) wp_schedule_single_event($at ?: time()+10, self::EVENT);
    }

    public static function enqueue($urls, $only_engines = null) {
        if (Crolord_SEO_Core::conflict() || !get_option('blog_public')) return;
        $s = Crolord_SEO_Core::settings();
        if (!self::engines($s)) return;
        foreach (array_unique($urls) as $url) {
            $url = Crolord_SEO_Core::public_url($url);
            if (!$url) continue;
            foreach (self::engines($s) as $engine=>$enabled) {
                if (is_array($only_engines) && !in_array($engine,$only_engines,true)) continue;
                if ($engine==='baidu' && Crolord_SEO_Verification::received($url,$s)) continue;
                $name = self::PREFIX . $engine . '_' . substr(hash('sha256', $url), 0, 32);
                $value = array('url'=>$url, 'engine'=>$engine, 'attempt'=>0, 'due'=>$engine==='baidu'?Crolord_SEO_Verification::due($s):time(), 'generation'=>wp_generate_uuid4(),'fingerprint'=>Crolord_SEO_Verification::fingerprint($url,$s),'credential_key'=>self::proof_key($s,$engine));
                $prior = $engine==='baidu'?get_option($name,array()):array();
                if ($engine==='baidu' && is_array($prior) && !empty($prior['generation']) && ($prior['fingerprint'] ?? '')===$value['fingerprint'] && ($prior['credential_key'] ?? '')===$value['credential_key']) continue;
                update_option($name, $value, false);
            }
        }
        self::schedule(time());
        if (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON && !has_action('shutdown', array(__CLASS__, 'run'))) add_action('shutdown', array(__CLASS__, 'run'), 99);
    }

    /** Compare-and-swap prevents an in-flight delivery from deleting a newer saved version. */
    public static function replace_row($name, $raw, $new = null) {
        global $wpdb;
        if ($new === null) $result = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $raw));
        else $result = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", maybe_serialize($new), $name, $raw));
        wp_cache_delete($name, 'options');
        return (bool) $result;
    }

    public static function classify($engine, $http, $body, $count) {
        if ($engine === 'google' && in_array($http, array(200,204), true) && empty($body['error'])) return array('ok'=>true,'retry'=>false,'message'=>'Google 已接收更新后的站点地图；等待抓取与处理。');
        if ($engine === 'indexnow' && in_array($http, array(200,202), true)) return array('ok'=>true, 'retry'=>false, 'message'=>$http === 202 ? '已接收，等待验证密钥；不代表已收录。' : '更新通知已接收；不代表已收录。');
        if ($engine === 'baidu' && $http === 200 && is_array($body) && isset($body['success']) && is_int($body['success']) && $body['success'] === $count && empty($body['error'])) return array('ok'=>true,'retry'=>false,'message'=>'百度已接收 ' . $count . ' 个网址；不代表已收录。');
        if ($engine === 'baidu' && is_array($body) && isset($body['error'])) {
            $known = array('over quota'=>'百度本次提交超过当日可用配额；本批次未接收，请待额度恢复后重新提交。','site error'=>'百度未确认本站验证；请核对搜索资源平台中的协议、域名与本站一致。','empty content'=>'百度收到的提交内容为空，本批次未接收。','only 2000 urls are allowed once'=>'百度拒绝超量请求，每次最多 2000 个网址。','token is not valid'=>'百度拒绝当前 Token，请核对普通收录的准入密钥。','not found'=>'百度未找到推送接口。','internal error, please try later'=>'百度接口暂时异常，更新通知等待有限重试。');
            $reason = strtolower(trim(is_string($body['message'] ?? null) ? $body['message'] : ''));
            if (isset($known[$reason])) return array('ok'=>false,'retry'=>$http >= 500,'message'=>$known[$reason],'reason'=>$reason);
        }
        if ($http === 411) $message = '接口要求明确的请求长度，本次提交格式未通过；不代表密钥无效。';
        elseif ($http === 0) $message = '未取得 HTTP 响应，尚不能判断凭据是否有效。';
        elseif (in_array($http, array(401,403), true)) $message = $engine === 'google' ? 'Google 拒绝此站点的提交权限；请核对服务账号权限与 Search Console API。' : '接口拒绝凭据或站点权限，请核对本站 API 提交配置。';
        elseif ($http === 429) $message = '接口限流，更新通知等待有限重试。';
        elseif ($http >= 500) $message = '搜索引擎接口暂时异常，更新通知等待有限重试。';
        else $message = $engine === 'baidu' && $http === 200 ? '百度未确认全部网址已接收；请检查资源平台额度与配置。' : '接口未确认接收本次更新通知。';
        return array('ok'=>false,'retry'=>$http === 0 || $http === 429 || $http >= 500, 'message'=>$message);
    }

    public static function proof_key($s, $engine) {
        $material = $engine === 'google' ? $s['google_credentials'] . '|' . $s['google_property'] . '|' . (int) !empty($s['google_property_auto']) : ($engine === 'baidu' ? $s['baidu_token'] . '|' . (self::baidu_http_allowed($s) ? 'http' : 'https') : $s['indexnow_key']);
        return hash('sha256', $engine . '|' . home_url('/') . '|' . $material);
    }

    public static function baidu_consent_signature($s) {
        return !empty($s['baidu_token']) ? hash_hmac('sha256', home_url('/') . '|http://data.zz.baidu.com/urls|' . $s['baidu_token'],wp_salt('secure_auth')) : '';
    }

    public static function baidu_http_allowed($s) {
        return !empty($s['baidu_token']) && !empty($s['baidu_http_consent']) && is_string($s['baidu_http_consent']) && hash_equals(self::baidu_consent_signature($s),$s['baidu_http_consent']);
    }

    /** Read the existing grant only; never creates a property or changes Google permissions. */
    public static function google_resource($s, $token) {
        $response = wp_safe_remote_request('https://www.googleapis.com/webmasters/v3/sites',array('method'=>'GET','timeout'=>12,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>262144,'headers'=>array('Authorization'=>'Bearer ' . $token)));
        $http = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
        $raw = is_wp_error($response) ? '' : wp_remote_retrieve_body($response);
        $body = json_decode($raw,true);
        $out = array('http'=>$http,'check'=>'unconfirmed','retry'=>$http === 0 || $http === 429 || $http >= 500,'message'=>'未能读取 Google 的本站资源授权，本次没有提交站点地图。','transport'=>self::transport_error($response));
        if ($http !== 200 || !is_object(json_decode($raw)) || !empty($body['error']) || (isset($body['siteEntry']) && !is_array($body['siteEntry']))) {
            $error = self::google_error($body);
            if ($error) { $out['reason'] = $error['reason']; $out['message'] = $error['message']; }
            if ($out['transport']) $out['message'] = self::transport_message($out['transport']);
            return $out;
        }
        $allowed = array(home_url('/'),'sc-domain:' . wp_parse_url(home_url('/'),PHP_URL_HOST));
        $permissions = array();
        $levels = array('siteOwner'=>'owner','siteFullUser'=>'full','siteRestrictedUser'=>'restricted','siteUnverifiedUser'=>'unverified');
        foreach (($body['siteEntry'] ?? array()) as $entry) {
            if (!is_array($entry) || !in_array($entry['siteUrl'] ?? null,$allowed,true) || !is_string($entry['permissionLevel'] ?? null) || !isset($levels[$entry['permissionLevel']])) continue;
            $url = $entry['siteUrl']; $level = $levels[$entry['permissionLevel']];
            $permissions[$url] = isset($permissions[$url]) && $permissions[$url] !== $level ? 'ambiguous' : $level;
        }
        $candidates = array($s['google_property']);
        if (!empty($s['google_property_auto'])) $candidates = array_unique(array_merge($candidates,$allowed));
        foreach ($candidates as $url) {
            if (!in_array($url,$allowed,true) || !in_array($permissions[$url] ?? '',array('owner','full'),true)) continue;
            $out['check'] = 'ready'; $out['property'] = $url; $out['permission'] = $permissions[$url];
            $out['auto_matched'] = $url !== $s['google_property'];
            $out['message'] = 'Google 已确认本站资源的提交权限。';
            return $out;
        }
        $out['check'] = $permissions ? 'read_only' : 'missing';
        $out['retry'] = false;
        $out['message'] = $permissions ? 'Google 未返回所选本站资源的完整提交权限；本次没有提交。请授予本站完整用户权限，或启用自动匹配已授权资源。' : 'Google 已确认此服务账号尚未获本站资源授权；JSON 有效，本次没有提交。请在 Search Console 将此服务账号添加为本站完整用户。';
        return $out;
    }

    /** Provider bodies can contain keys, URLs and identifiers: retain only known reason codes. */
    public static function google_error($body) {
        if (!is_array($body) || !is_array($body['error'] ?? null)) return array();
        $error = $body['error']; $reasons = array();
        foreach ((array) ($error['details'] ?? array()) as $detail) {
            if (is_array($detail) && ($detail['@type'] ?? '') === 'type.googleapis.com/google.rpc.ErrorInfo' && ($detail['domain'] ?? '') === 'googleapis.com') $reasons[] = $detail['reason'] ?? '';
        }
        foreach ((array) ($error['errors'] ?? array()) as $detail) if (is_array($detail)) $reasons[] = $detail['reason'] ?? '';
        $reasons[] = $error['status'] ?? '';
        $messages = array(
            'SERVICE_DISABLED'=>'Google 项目尚未启用 Search Console API；请在此 JSON 所属项目启用后重新检查。',
            'API_DISABLED'=>'Google 项目尚未启用 Search Console API；请在此 JSON 所属项目启用后重新检查。',
            'accessNotConfigured'=>'Google 项目未配置 Search Console API；请在此 JSON 所属项目启用后重新检查。',
            'ACCESS_TOKEN_SCOPE_INSUFFICIENT'=>'Google 授权范围不足，未接收本站地图提交。',
            'insufficientPermissions'=>'Google 拒绝所需权限；请核对服务账号在所选 Search Console 站点的提交权限。',
            'forbidden'=>'Google 拒绝访问所选站点；请核对资源名称与该服务账号的站点权限。',
            'PERMISSION_DENIED'=>'Google 拒绝本次提交权限；请核对 API 启用状态、资源名称和服务账号的站点权限。',
            'UNAUTHENTICATED'=>'Google 未接受本次提交授权，请重新检查凭据。',
        );
        foreach ($reasons as $reason) if (is_string($reason) && isset($messages[$reason])) return array('reason'=>$reason,'message'=>$messages[$reason]);
        return array();
    }

    /** Store only an allowlisted classification, never the raw WP_Error message or request URL. */
    public static function transport_error($response) {
        if (!is_wp_error($response)) return array();
        $message = (string) $response->get_error_message();
        $errno = preg_match('/cURL error\s+(\d+)/i', $message, $m) ? (int) $m[1] : 0;
        $kind = 'transport';
        if ($errno === 6 || preg_match('/resolve host|name resolution|name or service not known/i', $message)) $kind = 'dns';
        elseif ($errno === 28 || preg_match('/timed?\s*out|timeout/i', $message)) $kind = 'timeout';
        elseif (in_array($errno, array(51,60,77), true) || preg_match('/certificate verify|certificate problem/i', $message)) $kind = 'certificate';
        elseif (in_array($errno, array(35,59), true) || preg_match('/SSL|TLS|handshake/i', $message)) $kind = 'tls';
        elseif ($errno === 7 || preg_match('/connect to|connection refused/i', $message)) $kind = 'connect';
        elseif (in_array($errno, array(52,56), true)) $kind = 'connection_lost';
        elseif (preg_match('/valid URL|unsafe|not allowed|blocked|disallowed/i', $message)) $kind = 'policy';
        $out = array('kind'=>$kind, 'curl_errno'=>$errno);
        if ($kind === 'certificate') {
            if (preg_match('/no alternative certificate|subject name.*match|hostname.*match|IP address mismatch/i',$message)) $out['detail'] = 'hostname';
            elseif (preg_match('/certificate has expired|certificate is not yet valid/i',$message)) $out['detail'] = 'validity';
            elseif (preg_match('/unable to get local issuer|unable to verify.*certificate|self[- ]signed|CA certificate|certificate issuer/i',$message)) $out['detail'] = 'trust_chain';
        }
        return $out;
    }

    public static function transport_message($error) {
        if (($error['kind'] ?? '') === 'certificate') {
            $certificates = array('hostname'=>'接口 TLS 证书与请求域名不匹配；已停止发送 Token。','validity'=>'接口 TLS 证书不在有效期内；已停止发送 Token。','trust_chain'=>'服务器无法验证接口 TLS 证书信任链；Token 尚未核验。');
            if (isset($certificates[$error['detail'] ?? ''])) return $certificates[$error['detail']];
        }
        $messages = array('dns'=>'服务器无法解析搜索引擎接口域名。', 'timeout'=>'连接搜索引擎接口超时。', 'certificate'=>'接口 TLS 证书校验未通过；已保留证书校验。', 'tls'=>'接口 TLS 握手未完成。', 'connect'=>'服务器未能连接搜索引擎接口。', 'connection_lost'=>'连接中断或接口未返回响应。', 'policy'=>'请求未通过安全网址或出网策略检查。', 'transport'=>'网络请求失败，尚未取得接口回执。');
        return $messages[$error['kind'] ?? 'transport'] ?? $messages['transport'];
    }

    public static function secret($value, $decrypt = false, $purpose = 'baidu') {
        if (!function_exists('openssl_encrypt') || !function_exists('openssl_decrypt')) return '';
        $key = hash('sha256', wp_salt('auth') . wp_salt('secure_auth'), true);
        if ($decrypt) {
            $bytes = base64_decode($value, true);
            if ($bytes === false || strlen($bytes) < 29 || substr($bytes,0,1) !== "\x01") return '';
            return openssl_decrypt(substr($bytes,29), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($bytes,1,12), substr($bytes,13,16), 'crolord-seo-' . $purpose) ?: '';
        }
        try { $iv = random_bytes(12); } catch (Exception $e) { return ''; }
        $tag = '';
        $cipher = openssl_encrypt($value, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'crolord-seo-' . $purpose);
        return $cipher === false ? '' : base64_encode("\x01" . $iv . $tag . $cipher);
    }

    public static function base64url($value) { return rtrim(strtr(base64_encode($value), '+/', '-_'), '='); }

    /** Only the fixed Google OAuth endpoint receives the signed assertion. No delegated impersonation. */
    public static function google_token($s) {
        $credentials = json_decode(self::secret($s['google_credentials'], true, 'google'), true);
        if (!is_array($credentials) || empty($credentials['client_email']) || empty($credentials['private_key']) || !function_exists('openssl_sign')) return array('http'=>0,'stage'=>'credentials','reason'=>'local_credentials');
        $header = array('alg'=>'RS256','typ'=>'JWT');
        if (!empty($credentials['private_key_id'])) $header['kid'] = $credentials['private_key_id'];
        $claims = array('iss'=>$credentials['client_email'], 'scope'=>'https://www.googleapis.com/auth/webmasters', 'aud'=>'https://oauth2.googleapis.com/token', 'iat'=>time()-30, 'exp'=>time()+3300);
        $input = self::base64url(wp_json_encode($header)) . '.' . self::base64url(wp_json_encode($claims));
        $signature = '';
        if (!openssl_sign($input, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) return array('http'=>0,'stage'=>'credentials','reason'=>'local_signing');
        $response = wp_safe_remote_post('https://oauth2.googleapis.com/token', array('timeout'=>12,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>16384,'body'=>array('grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$input . '.' . self::base64url($signature))));
        $http = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
        $body = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);
        if ($http !== 200 || empty($body['access_token']) || ($body['token_type'] ?? '') !== 'Bearer') {
            $reason = $body['error'] ?? '';
            if (!is_string($reason) || !in_array($reason, array('invalid_grant','invalid_client','unauthorized_client','invalid_scope','access_denied','disabled_client','deleted_client','admin_policy_enforced'), true)) $reason = 'unconfirmed';
            return array('http'=>$http,'stage'=>'authorization','reason'=>$reason,'transport'=>self::transport_error($response));
        }
        return array('http'=>200,'stage'=>'authorization','token'=>$body['access_token']);
    }

    public static function google_readback($endpoint, $token, $started) {
        $response = wp_safe_remote_request($endpoint, array('method'=>'GET','timeout'=>8,'httpversion'=>'1.1','redirection'=>0,'sslverify'=>true,'limit_response_size'=>16384,'headers'=>array('Authorization'=>'Bearer ' . $token)));
        $http = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
        $body = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);
        $out = array('http'=>$http,'exists'=>false,'fresh'=>false);
        if ($http !== 200 || !is_array($body) || ($body['path'] ?? '') !== self::sitemap_url()) return $out;
        $out['exists'] = true;
        $submitted = isset($body['lastSubmitted']) && is_string($body['lastSubmitted']) && preg_match('/^\d{4}-\d{2}-\d{2}T[0-9:.+Z-]{8,30}$/D',$body['lastSubmitted']) ? strtotime($body['lastSubmitted']) : false;
        if ($submitted && $submitted <= time()+300) {
            $out['last_submitted'] = (int) $submitted;
            $out['fresh'] = $submitted >= $started-300;
        }
        if (isset($body['isPending']) && is_bool($body['isPending'])) $out['pending'] = $body['isPending'];
        if (isset($body['lastDownloaded']) && is_string($body['lastDownloaded']) && preg_match('/^\d{4}-\d{2}-\d{2}T[0-9:.+Z-]{8,30}$/D',$body['lastDownloaded'])) {
            $downloaded = strtotime($body['lastDownloaded']);
            if ($downloaded && $downloaded <= time()+300) $out['last_downloaded'] = $downloaded;
        }
        foreach (array('errors','warnings') as $key) {
            $value = $body[$key] ?? null;
            if ((is_int($value) && $value >= 0) || (is_string($value) && preg_match('/^[0-9]{1,9}$/D',$value))) $out[$key] = min(999999999,(int)$value);
        }
        foreach (($body['contents'] ?? array()) as $content) if (is_array($content) && ($content['type'] ?? '') === 'web') {
            $value = $content['submitted'] ?? null;
            if ((is_int($value) && $value >= 0) || (is_string($value) && preg_match('/^[0-9]{1,9}$/D',$value))) $out['reported_urls'] = min(999999999,(int)$value);
        }
        return $out;
    }

    public static function run() {
        if (Crolord_SEO_Core::conflict() || !get_option('blog_public')) return false;
        global $wpdb;
        $s = Crolord_SEO_Core::settings();
        $lock = array('until'=>time()+120, 'nonce'=>wp_generate_uuid4());
        $existing = get_option(self::LOCK);
        if (is_array($existing) && (int) ($existing['until'] ?? 0) < time()) self::replace_row(self::LOCK, maybe_serialize($existing));
        if (!add_option(self::LOCK, $lock, '', false)) return false;
        try {
            $rows = $wpdb->get_results($wpdb->prepare("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id ASC LIMIT 500", $wpdb->esc_like(self::PREFIX) . '%'));
            $groups = array(); $pending = false;
            foreach ($rows as $row) {
                $v = maybe_unserialize($row->option_value);
                if (!is_array($v) || empty($v['url']) || !isset(self::engines($s)[$v['engine'] ?? '']) || !Crolord_SEO_Core::public_url($v['url'])) { self::replace_row($row->option_name, $row->option_value); continue; }
                $pending = true;
                $due = $v['engine']==='baidu'?max((int)($v['due'] ?? 0),Crolord_SEO_Verification::due($s)):(int)($v['due'] ?? 0);
                $limit = $v['engine']==='baidu'?Crolord_SEO_Verification::limit($s):100;
                if ($due > time() || count($groups[$v['engine']] ?? array()) >= $limit) continue;
                if (empty($v['fingerprint'])) $v['fingerprint']=Crolord_SEO_Verification::fingerprint($v['url'],$s);
                $groups[$v['engine']][] = array('row'=>$row, 'value'=>$v);
            }
            $status = (array) get_option(self::STATUS, array());
            foreach ($groups as $engine=>$entries) {
                $urls = array_column(array_column($entries, 'value'), 'url');
                $started = time();
                $proof = array('credential_key'=>self::proof_key($s,$engine), 'credential_check'=>'unconfirmed', 'stage'=>'submission','submission_attempted'=>false,'urls'=>$urls,'request_id'=>wp_generate_uuid4());
                $options = array('timeout'=>15, 'httpversion'=>'1.1', 'redirection'=>0, 'sslverify'=>true, 'limit_response_size'=>16384, 'reject_unsafe_urls'=>true, 'headers'=>array('User-Agent'=>'Crolord-SEO/' . CROLORD_SEO_VERSION . '; ' . home_url('/')));
                if ($engine === 'indexnow') {
                    $endpoint = 'https://api.indexnow.org/indexnow';
                    $options['headers']['Content-Type'] = 'application/json; charset=utf-8';
                    $options['body'] = wp_json_encode(array('host'=>wp_parse_url(home_url('/'), PHP_URL_HOST),'key'=>$s['indexnow_key'],'keyLocation'=>home_url('/' . $s['indexnow_key'] . '.txt'),'urlList'=>$urls));
                } elseif ($engine === 'baidu') {
                    $token = self::secret($s['baidu_token'], true);
                    if (!$token) {
                        $status[$engine] = array_merge($proof,array('at'=>time(),'http'=>0,'ok'=>false,'stage'=>'credentials','credential_check'=>'failed','message'=>'百度 Token 无法解密，请重新保存 Token。'));
                        Crolord_SEO_Batches::record($engine,$entries,array('ok'=>false,'blocked'=>true),0);
                        foreach ($entries as $entry) self::replace_row($entry['row']->option_name, $entry['row']->option_value);
                        continue;
                    }
                    $http_allowed = self::baidu_http_allowed($s);
                    $proof['transport_mode'] = $http_allowed ? 'official_http' : 'https';
                    $endpoint = add_query_arg(array('site'=>untrailingslashit(home_url('/')), 'token'=>$token), ($http_allowed ? 'http' : 'https') . '://data.zz.baidu.com/urls');
                    $options['headers']['Content-Type'] = 'text/plain; charset=utf-8';
                    $options['body'] = implode("\n", $urls);
                    $options['headers']['Content-Length'] = (string)strlen($options['body']);
                    $options['headers']['Accept'] = 'application/json';
                } else {
                    $auth = self::google_token($s);
                    if (empty($auth['token'])) {
                        $result = self::classify('google', $auth['http'], null, count($urls));
                        if ($auth['stage'] === 'credentials') $result['retry'] = false;
                        $message = $auth['stage'] === 'credentials' ? '已保存的 Google 密钥无法解密或签名，请重新保存有效 JSON。' : 'Google 未确认授权，请核对服务账号密钥、API 启用状态及权限。';
                        if (!empty($auth['transport'])) $message = self::transport_message($auth['transport']);
                        $status[$engine] = array_merge($proof,array('at'=>time(),'http'=>$auth['http'],'ok'=>false,'stage'=>$auth['stage'],'credential_check'=>$auth['http'] === 0 && !empty($auth['transport']) ? 'unconfirmed' : 'failed','message'=>$message,'authorization_http'=>$auth['http'],'authorization_reason'=>$auth['reason'],'transport'=>$auth['transport'] ?? array()));
                        Crolord_SEO_Batches::record($engine,$entries,array_merge($result,array('blocked'=>!$result['retry'])),$auth['http']);
                        foreach ($entries as $entry) {
                            $v = $entry['value']; $row = $entry['row'];
                            if ($result['retry'] && $v['attempt'] < 3) { $v['attempt']++; $v['due'] = time()+240*pow(4,$v['attempt']-1); self::replace_row($row->option_name,$row->option_value,$v); }
                            else self::replace_row($row->option_name,$row->option_value);
                        }
                        continue;
                    }
                    $proof['credential_check'] = 'verified';
                    $proof['authorization_http'] = 200;
                    $access = self::google_resource($s,$auth['token']);
                    $proof['resource_check'] = $access['check']; $proof['resource_http'] = $access['http'];
                    if ($access['check'] !== 'ready') {
                        $status[$engine] = array_merge($proof,array('at'=>time(),'http'=>$access['http'],'ok'=>false,'stage'=>'property','message'=>$access['message'],'transport'=>$access['transport']));
                        if (!empty($access['reason'])) $status[$engine]['provider_reason'] = $access['reason'];
                        Crolord_SEO_Batches::record($engine,$entries,array('ok'=>false,'retry'=>$access['retry'],'blocked'=>!$access['retry']),$access['http']);
                        foreach ($entries as $entry) {
                            $v = $entry['value']; $row = $entry['row'];
                            if ($access['retry'] && $v['attempt'] < 3) { $v['attempt']++; $v['due'] = time()+240*pow(4,$v['attempt']-1); self::replace_row($row->option_name,$row->option_value,$v); }
                            else self::replace_row($row->option_name,$row->option_value);
                        }
                        continue;
                    }
                    $proof['resource'] = $access['property']; $proof['resource_permission'] = $access['permission']; $proof['resource_auto_matched'] = $access['auto_matched'];
                    $proof['sitemap_count'] = 1; $proof['coverage_count'] = count(self::public_urls()); $proof['child_sitemaps'] = max(1,(int)ceil(self::total()/300));
                    $endpoint = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode($access['property']) . '/sitemaps/' . rawurlencode(self::sitemap_url());
                    $options['method'] = 'PUT';
                    $options['headers']['Authorization'] = 'Bearer ' . $auth['token'];
                    // A zero-length PUT is still a bodyless request. Explicit framing avoids Google's 411.
                    $options['headers']['Content-Length'] = '0';
                    $options['body'] = '';
                }
                $proof['submission_attempted'] = true;
                $response = wp_safe_remote_request($endpoint, array_replace(array('method'=>'POST'), $options));
                $http = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
                $body = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);
                $result = self::classify($engine, $http, $body, count($urls));
                if ($engine === 'baidu' && !empty($result['reason'])) $proof['provider_reason'] = $result['reason'];
                if ($engine === 'baidu') {
                    Crolord_SEO_Verification::record($entries,$result,$http,$body,$s);
                    $fields=array(); foreach (array('success','remain','error') as $field) if (is_int($body[$field] ?? null) && $body[$field]>=0) $fields[$field]=$body[$field];
                    if (!empty($result['reason'])) $fields['message']=$result['reason'];
                    foreach (array('not_same_site','not_valid') as $field) if (is_array($body[$field] ?? null)) $fields[$field]=array_values(array_filter($body[$field],function($url) use ($urls) { return is_string($url) && in_array($url,$urls,true) && Crolord_SEO_Core::public_url($url); }));
                    $proof['response_fields']=$fields;
                    if (($result['reason'] ?? '')==='over quota') $result['deferred']=true;
                }
                if ($engine === 'google' && !$result['ok']) {
                    $google_error = self::google_error($body);
                    if ($google_error) { $proof['provider_reason'] = $google_error['reason']; $result['message'] = $google_error['message']; }
                }
                $transport = self::transport_error($response);
                if ($transport) $result['message'] = self::transport_message($transport);
                if ($engine === 'indexnow') $proof['credential_check'] = $http === 200 ? 'verified' : 'unconfirmed';
                if ($engine === 'baidu' && $http === 200 && is_array($body) && !empty($body['success']) && is_int($body['success']) && empty($body['error'])) $proof['credential_check'] = 'verified';
                if ($engine === 'baidu' && in_array($http, array(401,403), true)) $proof['credential_check'] = 'failed';
                if ($engine === 'baidu' && is_array($body) && isset($body['error']) && is_int($body['error'])) $proof['provider_code'] = $body['error'];
                if ($engine === 'baidu' && $http === 200 && is_array($body) && isset($body['success']) && is_int($body['success'])) $proof['accepted_count'] = max(0,min(count($urls),$body['success']));
                if ($engine === 'indexnow' && $result['ok']) $proof['accepted_count'] = count($urls);
                if ($engine === 'baidu' && $http === 200 && is_array($body) && isset($body['remain']) && is_int($body['remain']) && $body['remain'] >= 0) $proof['quota_remaining'] = $body['remain'];
                if ($engine === 'google' && $result['ok']) $proof['readback'] = self::google_readback($endpoint,$auth['token'],$started);
                // Never persist response bodies, credentials, or provider-generated URLs/errors.
                $status[$engine] = array_merge($proof,array('at'=>time(),'http'=>$http,'ok'=>$result['ok'],'message'=>$result['message'],'count'=>count($urls),'transport'=>$transport));
                Crolord_SEO_Batches::record($engine,$entries,$result,$http,$body);
                foreach ($entries as $entry) {
                    $v = $entry['value']; $row = $entry['row'];
                    if (!empty($result['deferred']) && ($v['quota_attempt'] ?? 0)<3) {
                        $v['quota_attempt']=($v['quota_attempt'] ?? 0)+1; $v['due']=Crolord_SEO_Verification::due($s);
                        self::replace_row($row->option_name,$row->option_value,$v);
                    } elseif (!$result['ok'] && $result['retry'] && $v['attempt'] < 3) {
                        $v['attempt']++; $v['due'] = time() + min(3600, 60 * pow(4, $v['attempt']));
                        self::replace_row($row->option_name, $row->option_value, $v);
                    } else self::replace_row($row->option_name, $row->option_value);
                }
            }
            update_option(self::STATUS, $status, false);
            if ($pending) self::schedule(time()+60);
        } finally { self::replace_row(self::LOCK, maybe_serialize($lock)); }
        return true;
    }
}
