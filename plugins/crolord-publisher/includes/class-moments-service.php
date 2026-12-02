<?php
if (!defined('ABSPATH')) { exit; }

/** Independent personal-WeChat publishing; retired transports are never resumed. */
final class Crolord_Publisher_Moments_Service {
    const OPTION = 'crolord_publisher_moments';
    const EVENT = 'crolord_publisher_moments_tick';
    const DEVICE_RESTRICTION_MESSAGE = '你已报告手机提示辅助设备限制，已暂停本站新任务；节点无法解除此限制。';
    public static function boot() {
        add_action(self::EVENT, array(__CLASS__, 'tick'));
        if (is_admin()) {
            add_action('admin_init', array(__CLASS__, 'install'));
            Crolord_Publisher_Moments_Admin::boot();
        }
    }
    public static function install() {
        if (!current_user_can('manage_options')) return;
        if (get_option('crolord_moments_db') !== '1') Crolord_Publisher_Moments_Store::install();
        $c = self::config();
        if (!empty($c['enabled']) && !wp_next_scheduled(self::EVENT)) wp_schedule_event(time() + 60, 'crolord_publisher_minute', self::EVENT);
    }
    public static function config() {
        $saved = get_option(self::OPTION, null);
        $plain = is_array($saved) ? Crolord_Publisher_Store::decrypt((string) ($saved['secret'] ?? '')) : '';
        $config = $plain !== '' ? json_decode($plain, true) : array();
        $config = is_array($config) ? $config : array();
        $config['_record'] = is_array($saved) ? ($saved['secret'] ?? null) : null;
        return $config;
    }
    private static function persist($config) {
        global $wpdb;
        $expected = $config['_record'] ?? null; unset($config['_record']);
        $value = array('secret' => Crolord_Publisher_Store::encrypt(wp_json_encode($config)));
        if ($expected === null) $ok = add_option(self::OPTION, $value, '', false);
        else $ok = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND option_value=%s", maybe_serialize($value), self::OPTION, maybe_serialize(array('secret' => $expected)))) === 1;
        wp_cache_delete(self::OPTION, 'options'); wp_cache_delete('notoptions', 'options');
        if (!$ok) throw new RuntimeException('朋友圈配置已被其他操作改变或未能保存，请刷新后重试。');
    }
    private static function restriction_public($c) {
        $reported = is_array($c['device_restriction_reported'] ?? null) && ($c['device_restriction_reported']['reason'] ?? '') === 'secondary_device_security';
        return array('device_restriction_reported'=>$reported,'restriction_message'=>$reported ? self::DEVICE_RESTRICTION_MESSAGE : '');
    }
    public static function public_config() {
        $c = self::config();
        return array_merge(array('endpoint' => $c['endpoint'] ?? '', 'configured' => !empty($c['endpoint']) && !empty($c['token']) && in_array($c['transport'] ?? '', array('native','gewe'), true),
            'transport' => $c['transport'] ?? 'native',
            'region_id' => $c['region_id'] ?? '', 'aid' => $c['aid'] ?? '',
            'enabled' => !empty($c['enabled']), 'account' => !empty($c['transport']) ? ($c['account'] ?? array('id' => '', 'name' => '')) : array('id' => '', 'name' => '')), self::restriction_public($c));
    }
    public static function endpoint($value) {
        if (!is_string($value) || strlen($value) > 512 || preg_match('/[\x00-\x20\x7f\\\\]/', $value)) throw new RuntimeException('执行节点地址无效。');
        $p = wp_parse_url($value);
        if (!$p || empty($p['host']) || isset($p['user'], $p['pass']) || isset($p['user']) || isset($p['pass']) || isset($p['query']) || isset($p['fragment'])) throw new RuntimeException('节点地址不能包含账号、密码或查询参数。');
        $host = strtolower($p['host']); $scheme = strtolower($p['scheme'] ?? '');
        if ($scheme !== 'https' && !($scheme === 'http' && in_array($host, array('127.0.0.1', '[::1]', '::1'), true))) throw new RuntimeException('远程执行节点必须使用 HTTPS；HTTP 仅允许本机回环地址。');
        if (preg_match('~(?:^|/)\.\.?(?:/|$)|%2e|%2f|%5c~i', $p['path'] ?? '')) throw new RuntimeException('节点路径无效。');
        return rtrim($value, '/');
    }
    public static function save_config($input) {
        $old = self::config(); $c = $old;
        $transport = $input['transport'] ?? 'native';
        if (!in_array($transport, array('native','gewe'), true)) throw new RuntimeException('执行节点类型无效。');
        $c['transport'] = $transport;
        $c['endpoint'] = self::endpoint(trim((string) ($input['endpoint'] ?? '')));
        $token = trim((string) ($input['token'] ?? ''));
        if ($token !== '') {
            if (strlen($token) > 4096 || preg_match('/[\x00-\x20\x7f]/', $token)) throw new RuntimeException('执行节点密钥格式无效。');
            $c['token'] = $token;
        }
        if (empty($c['token'])) throw new RuntimeException('请先配置执行节点密钥。');
        $region = trim((string) ($input['region_id'] ?? ($old['region_id'] ?? '')));
        $aid = trim((string) ($input['aid'] ?? ($old['aid'] ?? '')));
        if ($transport === 'gewe' && (($region !== '' && !preg_match('/^[0-9]{2,8}$/D', $region)) || ($aid !== '' && !preg_match('/^[0-9]{6}$/D', $aid)))) throw new RuntimeException('请填写执行节点支持的地区编码或六位 AID。');
        $c['region_id'] = $transport === 'gewe' ? $region : ''; $c['aid'] = $transport === 'gewe' ? $aid : '';
        $c['enabled'] = !empty($input['enabled']) && !in_array($input['enabled'], array('0', 'false'), true);
        // Checking and saving this existing control is an operator decision, not a
        // claim that WeChat detected recovery from the reported device restriction.
        if ($c['enabled']) unset($c['device_restriction_reported']);
        if (($old['endpoint'] ?? '') !== $c['endpoint'] || ($old['token'] ?? '') !== $c['token'] || ($old['transport'] ?? '') !== $transport) {
            unset($c['app_id'], $c['account'], $c['local_bootstrap']);
            update_option('crolord_moments_login_generation', bin2hex(random_bytes(16)), false);
        }
        self::persist($c);
        if ($c['enabled'] && !wp_next_scheduled(self::EVENT)) wp_schedule_event(time() + 60, 'crolord_publisher_minute', self::EVENT);
        if (!$c['enabled']) wp_clear_scheduled_hook(self::EVENT);
        return self::public_config();
    }
    /** Private local CLI bootstrap; this is deliberately absent from AJAX routes. */
    public static function bootstrap_local_config($endpoint, $token) {
        if (PHP_SAPI !== 'cli' || !defined('CROLORD_MOMENTS_LOCAL_BOOTSTRAP') || CROLORD_MOMENTS_LOCAL_BOOTSTRAP !== true) throw new RuntimeException('本机自动接入仅允许受信任的私有 CLI 入口。');
        $local = 'http://127.0.0.1:6175';
        if ($endpoint !== $local || !is_string($token) || strlen($token) < 32 || strlen($token) > 256 || preg_match('/[^\x21-\x7e]/',$token)) throw new RuntimeException('本机自动接入参数无效。');
        $saved = get_option(self::OPTION,null);
        if ($saved === null) {
            $c = array('transport'=>'native','endpoint'=>$local,'token'=>$token,'enabled'=>false,
                'local_bootstrap'=>array('owner'=>'roliyal_lnmp_v1','endpoint'=>$local),'_record'=>null);
            self::persist($c);
            wp_clear_scheduled_hook(self::EVENT);
            return array('status'=>'created');
        }
        if (!is_array($saved) || !is_string($saved['secret'] ?? null) || $saved['secret'] === '') return array('status'=>'preserved_unreadable');
        $plain = Crolord_Publisher_Store::decrypt($saved['secret']);
        $c = $plain !== '' ? json_decode($plain,true) : null;
        if (!is_array($c) || json_last_error() !== JSON_ERROR_NONE) return array('status'=>'preserved_unreadable');
        $c['_record'] = $saved['secret'];
        if (($c['transport'] ?? '') === 'native' && ($c['endpoint'] ?? '') === $local && is_string($c['token'] ?? null) && hash_equals($c['token'],$token)) {
            // Even re-encryption would invalidate an active browser QR candidate.
            return array('status'=>'unchanged');
        }
        $owner = is_array($c['local_bootstrap'] ?? null) ? $c['local_bootstrap'] : array();
        if (($c['transport'] ?? '') !== 'native' || ($c['endpoint'] ?? '') !== $local || ($owner['owner'] ?? '') !== 'roliyal_lnmp_v1' || ($owner['endpoint'] ?? '') !== $local || !is_string($c['token'] ?? null) || strlen($c['token']) < 32 || strlen($c['token']) > 256 || preg_match('/[^\x21-\x7e]/',$c['token'])) return array('status'=>'preserved_external');
        // Only a configuration originally created by this same-container bridge
        // may follow a token rotation. Manual settings and pause reports survive.
        $c['token'] = $token; $c['enabled'] = false;
        unset($c['app_id'],$c['account']);
        self::persist($c);
        update_option('crolord_moments_login_generation',bin2hex(random_bytes(16)),false);
        wp_clear_scheduled_hook(self::EVENT);
        return array('status'=>'rotated');
    }
    public static function report_device_restriction() {
        if (!current_user_can('manage_options')) throw new RuntimeException('只有管理员可以报告设备限制并暂停发布。');
        $c = self::config();
        $c['device_restriction_reported'] = array('reason'=>'secondary_device_security','actor'=>(int)get_current_user_id(),'time'=>time());
        $c['enabled'] = false;
        self::persist($c);
        wp_clear_scheduled_hook(self::EVENT);
        return self::public_config();
    }
    private static function configured($require_account = true) {
        $c = self::config();
        if (empty($c['endpoint']) || empty($c['token']) || !in_array($c['transport'] ?? '', array('native','gewe'), true)) throw new RuntimeException('请先保存自托管微信执行节点设置。');
        self::endpoint($c['endpoint']);
        if ($require_account && (empty($c['app_id']) || empty($c['account']['id']))) throw new RuntimeException('请先扫码并确认微信登录。');
        return $c;
    }
    private static function native($c) { return ($c['transport'] ?? '') === 'native'; }
    private static function adapter($c) { return self::native($c) ? new Crolord_Publisher_Native_WeChat_Moments_Adapter($c) : new Crolord_Publisher_WeChat_Moments_Adapter($c); }
    private static function fingerprint($c) {
        return hash_hmac('sha256', ($c['transport'] ?? 'unconfirmed') . ':1|' . ($c['endpoint'] ?? '') . '|' . ($c['token'] ?? ''), wp_salt('auth'));
    }
    public static function binding($c) {
        return hash_hmac('sha256', self::fingerprint($c) . '|' . ($c['app_id'] ?? '') . '|' . ($c['account']['id'] ?? ''), wp_salt('auth'));
    }
    private static function candidate_key($id) {
        if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/D', $id)) throw new RuntimeException('扫码会话无效或已过期。');
        return 'cp_moments_qr_' . hash('sha256', get_current_user_id() . '|' . wp_get_session_token() . '|' . $id);
    }
    public static function start_login() {
        $c = self::configured(false); $candidate = self::adapter($c)->start_login();
        if (empty($candidate['app_id']) || empty($candidate['uuid']) || !preg_match('~^data:image/(?:png|jpe?g);base64,[A-Za-z0-9+/=\r\n]+$~D', $candidate['qr_data_url'] ?? '')) throw new RuntimeException('执行节点未返回完整可用的微信二维码。');
        $candidate['qr_data_url'] = str_replace(array("\r", "\n"), '', $candidate['qr_data_url']);
        $id = bin2hex(random_bytes(16)); $generation = bin2hex(random_bytes(16));
        update_option('crolord_moments_login_generation', $generation, false);
        $candidate['generation'] = $generation; $candidate['config'] = self::fingerprint($c);
        $candidate['revision'] = hash('sha256', (string) ($c['_record'] ?? ''));
        if (!set_transient(self::candidate_key($id), Crolord_Publisher_Store::encrypt(wp_json_encode($candidate)), 150)) throw new RuntimeException('扫码候选状态未保存，请重试获取二维码。');
        return array('login_id' => $id, 'qr_data_url' => $candidate['qr_data_url'], 'expires_in' => 150);
    }
    public static function poll_login($id) {
        $key = self::candidate_key($id); $cipher = get_transient($key);
        $candidate = $cipher ? json_decode(Crolord_Publisher_Store::decrypt($cipher), true) : null; $c = self::configured(false);
        if (!is_array($candidate) || !hash_equals(hash('sha256', (string) ($c['_record'] ?? '')), (string) ($candidate['revision'] ?? '')) || !hash_equals(self::fingerprint($c), (string) ($candidate['config'] ?? ''))
            || !hash_equals((string) get_option('crolord_moments_login_generation'), (string) ($candidate['generation'] ?? ''))) throw new RuntimeException('二维码已过期或已被新的扫码请求替换。');
        $result = self::adapter($c)->poll_login($candidate);
        if (($result['state'] ?? '') === 'online') {
            if (empty($result['account']['id']) || empty($result['app_id'])) throw new RuntimeException('微信本人身份尚未核验。');
            // Reject a config/rebind racing the remote poll.
            $fresh = self::configured(false);
            if (!hash_equals(hash('sha256', (string) ($fresh['_record'] ?? '')), $candidate['revision']) || !hash_equals(self::fingerprint($fresh), $candidate['config']) || get_option('crolord_moments_login_generation') !== $candidate['generation']) throw new RuntimeException('节点配置已改变，请重新扫码。');
            $c = $fresh;
            $c['account'] = array('id' => (string) $result['account']['id'], 'name' => sanitize_text_field($result['account']['name'] ?? ''));
            $c['app_id'] = (string) $result['app_id']; self::persist($c); delete_transient($key);
            return array('state' => 'online', 'account' => $c['account'], 'capabilities' => $result['capabilities'] ?? null);
        }
        $state = $result['state'] ?? 'waiting';
        return array('state' => in_array($state, array('waiting', 'scanned', 'confirming', 'expired', 'failed', 'verification_required'), true) ? $state : 'waiting',
            'message' => $state === 'verification_required' ? '微信要求额外身份验证，请在微信中完成；本模块不会自动处理验证。' : '');
    }
    public static function status() {
        $c = self::config();
        try {
            $c = self::configured(false); $status = self::adapter($c)->status();
            $result = array_merge(array('state'=>'offline','account'=>$c['account'] ?? array('id'=>'','name'=>''),'checked_at'=>time(),'configured'=>true,'enabled'=>!empty($c['enabled'])),self::restriction_public($c));
            if (isset($status['capabilities'])) $result['capabilities'] = $status['capabilities'];
            if (in_array($status['state'] ?? '', array('unknown','unavailable'), true)) { $result['state'] = 'unavailable'; $result['message'] = '微信登录状态尚未核验，请稍后重新检测。'; return $result; }
            if (empty($c['app_id']) || empty($c['account']['id'])) { $result['message'] = '请扫码完成此网站的微信账号绑定。'; return $result; }
            if (($status['state'] ?? '') !== 'online' || (string)($status['account']['id'] ?? '') !== (string)$c['account']['id']) { $result['message'] = '微信已离线或执行节点账号与已绑定账号不一致。'; return $result; }
            $result['state'] = 'online'; return $result;
        } catch (Throwable $e) { return array_merge(array('state'=>'unavailable','account'=>$c['account'] ?? array('id'=>'','name'=>''),'checked_at'=>time(),'configured'=>!empty($c['endpoint']) && !empty($c['token']) && in_array($c['transport'] ?? '',array('native','gewe'),true),'enabled'=>!empty($c['enabled']),'message'=>self::safe_message($e->getMessage())),self::restriction_public($c)); }
    }
    public static function disconnect() {
        $c = self::configured(false); self::adapter($c)->disconnect();
        unset($c['app_id'], $c['account']); self::persist($c);
        update_option('crolord_moments_login_generation', bin2hex(random_bytes(16)), false);
        return self::public_config();
    }
    public static function public_url($url) {
        $p = is_string($url) ? wp_parse_url($url) : false;
        if (!$p || ($p['scheme'] ?? '') !== 'https' || empty($p['host']) || isset($p['user']) || isset($p['pass']) || preg_match('/[\x00-\x20\x7f]/', $url)) throw new RuntimeException('发布媒体与文章必须提供可公开读取的 HTTPS 地址。');
        if (filter_var($p['host'], FILTER_VALIDATE_IP) && !filter_var($p['host'], FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) throw new RuntimeException('发布资源不能指向内网地址。');
        return $url;
    }
    public static function limit($text, $length) {
        if (function_exists('mb_substr')) return mb_substr($text, 0, $length, 'UTF-8');
        return preg_match('/^.{0,' . (int) $length . '}/us', $text, $m) ? $m[0] : '';
    }
    private static function local_thumb_md5($url) {
        $u = wp_get_upload_dir(); $prefix = rtrim($u['baseurl'], '/') . '/';
        if (strpos($url, $prefix) !== 0 || strpos($url, '?') !== false) return '';
        $base = realpath($u['basedir']); $relative = rawurldecode(substr($url, strlen($prefix)));
        if (!$base || preg_match('~(?:^|/)\.\.?(?:/|$)|[\\\\\x00]~', $relative)) return '';
        $file = realpath($base . '/' . $relative);
        return $file && strpos($file, $base . DIRECTORY_SEPARATOR) === 0 && is_file($file) && is_readable($file) ? hash_file('md5', $file) : '';
    }
    public static function media($id, $actor, $video = false, $maximum = 0) {
        $id = absint($id);
        if (!$id || !user_can($actor, 'edit_post', $id) || get_post_type($id) !== 'attachment') throw new RuntimeException('无权使用所选媒体。');
        $file = Crolord_Publisher_Media::local($id);
        $mime = $video ? (wp_check_filetype_and_ext($file, basename($file))['type'] ?? '') : wp_get_image_mime($file);
        if (!in_array($mime, $video ? array('video/mp4') : array('image/jpeg', 'image/png'), true) || get_post_mime_type($id) !== $mime) throw new RuntimeException($video ? '视频需要媒体库中的 MP4 文件。' : '图片需要媒体库中的 JPEG 或 PNG 文件。');
        if ($video) {
            $stream = fopen($file, 'rb'); $header = $stream ? fread($stream, 64) : '';
            if (is_resource($stream)) fclose($stream);
            if (strlen($header) < 12 || substr($header, 4, 4) !== 'ftyp') throw new RuntimeException('所选文件不包含可识别的 MP4 容器头。');
        }
        $size = filesize($file);
        if (!$maximum) $maximum = ($video ? 100 : 10) * 1024 * 1024;
        if (!$size || $size > $maximum) throw new RuntimeException('所选媒体超过上限 ' . (int)($maximum / 1024 / 1024) . 'MiB。');
        return array('id' => $id, 'sha256' => hash_file('sha256', $file), 'url' => self::public_url(wp_get_attachment_url($id)), 'video' => $video);
    }
    public static function snapshot($input, $actor) {
        $type = $input['format'] ?? '';
        if (!in_array($type, array('text', 'images', 'video', 'link'), true)) throw new RuntimeException('朋友圈内容类型无效。');
        $content = sanitize_textarea_field((string) ($input['text'] ?? ''));
        if (self::limit($content, 2000) !== $content) throw new RuntimeException('本模块每条朋友圈文字最多 2000 字符。');
        $p = array('type' => $type, 'content' => $content, 'media' => array());
        if ($type === 'text' && trim($content) === '') throw new RuntimeException('请填写朋友圈文字。');
        if ($type === 'images') {
            $ids = $input['image_ids'] ?? array(); if (is_string($ids)) $ids = json_decode($ids, true);
            if (!is_array($ids) || !$ids || count($ids) > 9 || count(array_unique(array_map('absint', $ids))) !== count($ids)) throw new RuntimeException('请选择 1–9 张不重复的图片。');
            foreach ($ids as $id) $p['media'][] = self::media($id, $actor);
        }
        if ($type === 'video') {
            $native = self::native(self::config());
            $p['media'][] = self::media($input['video_id'] ?? 0, $actor, true, $native ? 8*1024*1024 : 0);
            $p['media'][] = self::media($input['cover_id'] ?? 0, $actor, false, $native ? 2*1024*1024 : 0);
        }
        if ($type === 'link') {
            $post = get_post(absint($input['post_id'] ?? 0));
            if (!$post || $post->post_type !== 'post' || $post->post_status !== 'publish' || $post->post_password || !user_can($actor, 'edit_post', $post->ID)) throw new RuntimeException('请选择有权限使用的公开文章。');
            $p['post_id'] = (int) $post->ID; $p['link_url'] = self::public_url(get_permalink($post));
            $p['title'] = self::limit(sanitize_text_field($input['title'] ?? get_the_title($post)), 120);
            $p['description'] = self::limit(trim(wp_strip_all_tags(strip_shortcodes($post->post_excerpt ?: $post->post_content))), 200);
            $cover = isset($input['title']) ? get_the_post_thumbnail_url($post, 'medium') : false;
            $cover = $cover ?: (function_exists('crolord_social_image') ? crolord_social_image() : get_site_icon_url(300));
            $p['thumb_url'] = self::public_url($cover);
            $p['thumb_md5'] = self::local_thumb_md5($p['thumb_url']);
        }
        return $p;
    }
    public static function enqueue($input, $actor) {
        if (!user_can($actor, 'crolord_publish_social')) throw new RuntimeException('当前用户没有朋友圈发布权限。');
        $c = self::configured(); if (empty($c['enabled'])) throw new RuntimeException('朋友圈发布尚未启用。');
        $uuid = (string) ($input['client_request_id'] ?? '');
        if (!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/iD', $uuid)) throw new RuntimeException('发布请求编号无效，请刷新后重试。');
        $p = self::snapshot($input, $actor);
        if (self::native($c)) self::adapter($c)->assert_supported($p['type']);
        $job = self::enqueue_snapshot($p, $actor, self::binding($c), $uuid);
        return self::public_job($job);
    }

    public static function enqueue_snapshot($p, $actor, $binding, $uuid) {
        $c = self::configured();
        self::guard_job(array('actor' => $actor, 'binding' => $binding, 'payload' => $p), $c);
        $job = Crolord_Publisher_Moments_Store::enqueue($p, $actor, $binding, $uuid);
        $args = array((int) $job['id']);
        if ($job['state'] === 'queued' && !wp_next_scheduled(self::EVENT, $args)) {
            wp_schedule_single_event(time() + 1, self::EVENT, $args);
        }
        return $job;
    }
    private static function public_job($j) {
        return array_merge(array('id' => (int) $j['id'], 'state' => $j['state'], 'format' => $j['payload']['type'] ?? '',
            'text' => self::limit($j['payload']['content'] ?? '', 140), 'remote_id' => $j['remote_id'] ?? '',
            'message' => self::safe_message($j['message'] ?? ''), 'created_at' => $j['created_at'], 'updated_at' => $j['updated_at']), Crolord_Publisher_Moments_Store::public_diagnostics($j['receipt'] ?? array()));
    }
    public static function jobs() { return Crolord_Publisher_Moments_Store::jobs(current_user_can('manage_options') ? 0 : get_current_user_id()); }
    private static function owned($id) {
        $j = Crolord_Publisher_Moments_Store::get(absint($id));
        if (!$j || (!current_user_can('manage_options') && (int) $j['actor'] !== get_current_user_id())) throw new RuntimeException('无权查看此朋友圈任务。');
        return $j;
    }
    public static function cancel($id) { self::owned($id); Crolord_Publisher_Moments_Store::cancel(absint($id)); return self::public_job(self::owned($id)); }
    public static function refresh_job($id) {
        $j = self::owned($id);
        if (in_array($j['state'], array('accepted', 'unknown'), true) && (!empty($j['receipt']['id']) || !empty($j['receipt']['job_id']))) self::verify_job($j);
        return self::public_job(self::owned($id));
    }
    public static function safe_message($text) {
        $c = self::config(); $text = (string) $text;
        foreach (array('token', 'app_id') as $key) if (!empty($c[$key])) $text = str_replace((string) $c[$key], '[已隐藏]', $text);
        return self::limit(sanitize_text_field($text), 300);
    }
    private static function guard_job($j, $c) {
        if (empty($c['enabled']) || !hash_equals(self::binding($c), $j['binding'])) throw new RuntimeException('微信绑定或节点配置已经改变，本任务不会转发给其他账号。');
        if (!user_can($j['actor'], 'crolord_publish_social')) throw new RuntimeException('原发布者已无朋友圈发布权限。');
        if (!empty($j['payload']['publisher_post']) && !Crolord_Publisher_Moments_Sync::enabled_since($c)) {
            throw new RuntimeException('WordPress 朋友圈自动同步已暂停或绑定已改变。');
        }
        foreach ($j['payload']['media'] ?? array() as $media) {
            $now = self::media($media['id'], $j['actor'], !empty($media['video']));
            if (!hash_equals($media['sha256'], $now['sha256']) || $media['url'] !== $now['url']) throw new RuntimeException('所选媒体已改变，任务已停止。');
        }
        if (!empty($j['payload']['post_id'])) {
            $post = get_post($j['payload']['post_id']);
            if (!$post || $post->post_status !== 'publish' || $post->post_password || !user_can($j['actor'], 'edit_post', $post->ID)) throw new RuntimeException('文章已不再公开或无权使用。');
            if (!empty($j['payload']['thumb_md5']) && !hash_equals($j['payload']['thumb_md5'], self::local_thumb_md5($j['payload']['thumb_url']))) throw new RuntimeException('文章分享图已改变，任务已停止。');
        }
    }
    private static function execute($id) {
        if (!Crolord_Publisher_Moments_Store::claim($id)) return;
        try {
            $j = Crolord_Publisher_Moments_Store::get($id); $c = self::configured(); self::guard_job($j, $c); $a = self::adapter($c);
            $p = $j['payload']; $native = self::native($c);
            try { $online = $a->status(); }
            catch (Throwable $error) {
                if (empty($p['publisher_post'])) { throw $error; }
                $online = array();
            }
            if (($online['state'] ?? '') !== 'online' || (string) ($online['account']['id'] ?? '') !== (string) $c['account']['id']) {
                if (empty($p['publisher_post'])) { throw new RuntimeException('微信未在线，或节点当前账号与绑定账号不一致。'); }
                Crolord_Publisher_Moments_Store::transition($id, array('preparing'), 'waiting_connection', array('message' => '等待已绑定微信账号上线，尚未提交发布。'));
                return;
            }
            if ($native) { $a->assert_supported($p['type'], $online); $p['client_request_id'] = $j['request_key']; }
            if ($p['type'] === 'images') {
                $p['images'] = array(); foreach ($p['media'] as $index=>$m) $p['images'][] = $native ? $a->upload_image($m,hash('sha256',$j['request_key'] . '|image|' . $index)) : $a->upload_image($m['url']);
            }
            if ($p['type'] === 'video') $p['video'] = $native ? $a->upload_video($p['media'][0],$p['media'][1],hash('sha256',$j['request_key'] . '|video')) : $a->upload_video($p['media'][0]['url'],$p['media'][1]['url']);
            self::guard_job($j, self::configured());
            // Durable compare-and-set BEFORE the sole final publishing request.
            $checkpoint = array('payload'=>$p,'message'=>'已保存发表意图，正在交给微信执行节点。');
            if ($native) $checkpoint['receipt'] = array('job_id'=>$p['client_request_id'],'account'=>$c['account']);
            if (!Crolord_Publisher_Moments_Store::transition($id, array('preparing'), 'submitting', $checkpoint)) return;
            try { $receipt = $a->publish($p); }
            catch (Throwable $e) {
                Crolord_Publisher_Moments_Store::transition($id, array('submitting'), 'unknown', array('message' => '最终请求结果未确认，请先在微信核对；不会自动重发。' . self::safe_message($e->getMessage()))); return;
            }
            if ($native && in_array($receipt['outcome'] ?? '',array('rejected','preparation_failed'),true)) {
                Crolord_Publisher_Moments_Store::transition($id,array('submitting'),'failed',array('receipt'=>$receipt,'message'=>Crolord_Publisher_Native_WeChat_Moments_Adapter::result_message($receipt))); return;
            }
            if (empty($receipt['id']) || (string) ($receipt['account']['id'] ?? '') !== (string) $c['account']['id']) {
                Crolord_Publisher_Moments_Store::transition($id, array('submitting'), 'unknown', array('receipt' => $receipt, 'message' => $native ? Crolord_Publisher_Native_WeChat_Moments_Adapter::result_message($receipt) : '执行节点未返回可核验的本人朋友圈编号，不会自动重发。')); return;
            }
            if (!Crolord_Publisher_Moments_Store::transition($id, array('submitting'), 'accepted', array('receipt' => $receipt, 'remote_id' => (string) $receipt['id'], 'message' => '节点已返回编号，等待朋友圈内容回读核对。'))) return;
            self::verify_job(Crolord_Publisher_Moments_Store::get($id));
        } catch (Throwable $e) {
            // A crash/write failure after submitting can never become retryable.
            Crolord_Publisher_Moments_Store::transition($id, array('preparing'), 'failed', array('message' => self::safe_message($e->getMessage())));
        }
    }
    private static function verify_job($j) {
        try {
            $c = self::configured();
            if (!hash_equals(self::binding($c), $j['binding'])) return;
            $adapter = self::adapter($c);
            if (self::native($c)) {
                $receipt = $adapter->inspect_job($j['receipt'], $j['payload']);
                $outcome = $receipt['outcome'] ?? 'unknown';
                if ($outcome === 'confirmed') {
                    Crolord_Publisher_Moments_Store::transition($j['id'],array('accepted','unknown'),'succeeded',array('receipt'=>$receipt,'remote_id'=>$receipt['id'],'message'=>'已回读本人朋友圈，编号、文字和分享内容核对通过。'));
                } elseif (in_array($outcome,array('rejected','preparation_failed'),true)) {
                    Crolord_Publisher_Moments_Store::transition($j['id'],array('accepted','unknown'),'failed',array('receipt'=>$receipt,'message'=>Crolord_Publisher_Native_WeChat_Moments_Adapter::result_message($receipt)));
                } elseif ($outcome === 'accepted') {
                    Crolord_Publisher_Moments_Store::transition($j['id'],array('accepted','unknown'),'accepted',array('receipt'=>$receipt,'remote_id'=>$receipt['id'],'message'=>Crolord_Publisher_Native_WeChat_Moments_Adapter::result_message($receipt)));
                } else {
                    // A diagnostic message cannot erase an already acknowledged SNS ID.
                    if (!empty($j['receipt']['id'])) { $receipt['id']=$j['receipt']['id']; $receipt['create_time']=$j['receipt']['create_time'] ?? 0; }
                    Crolord_Publisher_Moments_Store::transition($j['id'],array('accepted','unknown'),$j['state'],array('receipt'=>$receipt,'message'=>Crolord_Publisher_Native_WeChat_Moments_Adapter::result_message($receipt)));
                }
            } elseif ($adapter->verify($j['receipt'], $j['payload']) === true) Crolord_Publisher_Moments_Store::transition($j['id'], array('accepted', 'unknown'), 'succeeded', array('message' => '已回读本人朋友圈，编号、文字和媒体内容核对通过。'));
        } catch (Throwable $e) { /* Keep accepted/unknown; verification never publishes again. */ }
    }
    public static function tick($target = 0) {
        $lease = bin2hex(random_bytes(16)); $lock = 'crolord_moments_worker_lease'; $now = time();
        $previous = get_option($lock);
        if (is_array($previous) && (int) ($previous['until'] ?? 0) < $now) {
            // Compare-and-delete prevents an old worker from stealing a new lease.
            global $wpdb;
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s", $lock, maybe_serialize($previous)));
            wp_cache_delete($lock, 'options');
        }
        if (!add_option($lock, array('token' => $lease, 'until' => $now + 900), '', false)) return;
        try {
            $c = self::config(); if (empty($c['enabled'])) return;
            Crolord_Publisher_Moments_Store::recover();
            if ($target) {
                $job = Crolord_Publisher_Moments_Store::get((int) $target);
                if (!$job) { return; }
                if ($job['state'] === 'accepted') { self::verify_job($job); }
                elseif ($job['state'] === 'queued' || ($job['state'] === 'waiting_connection' && $job['updated_at'] <= time() - 300)) { self::execute($job['id']); }
                return;
            }
            foreach (Crolord_Publisher_Moments_Store::accepted() as $id) self::verify_job(Crolord_Publisher_Moments_Store::get($id));
            // One submission per tick keeps the protocol node and PHP request lightweight.
            $ids = Crolord_Publisher_Moments_Store::pending();
            if ($ids) { self::execute($ids[0]); }
        } finally {
            global $wpdb;
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s", $lock, maybe_serialize(array('token' => $lease, 'until' => $now + 900))));
            wp_cache_delete($lock, 'options');
        }
    }
}
