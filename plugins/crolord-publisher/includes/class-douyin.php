<?php
if (!defined('ABSPATH')) { exit; }

/** Keeps existing WordPress data names while excluding the platform protocol. */
final class Crolord_Publisher_Douyin {
    const PROTOCOL = 'qr-http-20261103';
    const OPTION = 'crolord_publisher_douyin_http_v1';
    const SECONDARY_MESSAGE = '此分发包未启用抖音连接与自动发表。原会话与任务保留。';
    public static function config() {
        $c = wp_parse_args(get_option(self::OPTION, array()), array('enabled'=>false, 'uid'=>'', 'nickname'=>'', 'session'=>'', 'revision'=>'', 'checked'=>0, 'status'=>'missing'));
        $c['enabled'] = false;
        $c['status'] = 'unavailable';
        return $c;
    }
    public static function secondary($config) { return false; }
    public static function binding($config = null) {
        $config = $config ?? self::config();
        return $config['uid'] ? hash_hmac('sha256', self::PROTOCOL . '|' . $config['uid'], wp_salt('auth')) : '';
    }
    private static function unavailable() { throw new RuntimeException(Crolord_Publisher_Douyin_HTTP::UNAVAILABLE_MESSAGE); }
    public static function call($op, $data = array(), $before = null, &$diagnostic = null, &$private_challenge = null, &$public_verification = null) { self::unavailable(); }
    public static function action($job, $op) { self::unavailable(); }
    public static function validate($payload, $receipt = false) { return new WP_Error('douyin_unavailable', Crolord_Publisher_Douyin_HTTP::UNAVAILABLE_MESSAGE); }
    public static function video_snapshot($id, $owner) { self::unavailable(); }
    public static function step($job, $payload, $progress) {
        $ids = json_decode($job['remote_ids'], true) ?: array();
        $started = !empty($progress['douyin_http']['publish_started']);
        Crolord_Publisher_Store::write($job, array('state'=>$ids ? 'external_paused' : ($started ? 'unknown' : 'failed'), 'lease'=>'', 'error_text'=>Crolord_Publisher_Douyin_HTTP::UNAVAILABLE_MESSAGE));
    }
    public static function units($text) { preg_match_all('/./us', (string) $text, $matches); $units = 0; foreach ($matches[0] as $char) { $units += strlen($char) === 4 ? 2 : 1; } return $units; }
    public static function description($post, $selection, $url) {
        $text = trim((string) ($selection['douyin_text'] ?? ''));
        if ($text === '') {
            $text = wp_strip_all_tags(strip_shortcodes($post->post_excerpt ?: $post->post_content));
            $text = trim(preg_replace('/[ \t]+/u', ' ', html_entity_decode($text, ENT_QUOTES, 'UTF-8')));
            if (function_exists('mb_substr')) { $text = mb_substr($text, 0, 300, 'UTF-8'); }
            else { preg_match_all('/./us', $text, $matches); $text = implode('', array_slice($matches[0], 0, 300)); }
        }
        $text = trim(preg_replace('~'.preg_quote($url, '~').'\s*$~u', '', $text));
        return rtrim($text) . ($text !== '' ? "\n\n" : '') . $url;
    }
    public static function diagnostic_message($message) { return $message === Crolord_Publisher_Douyin_HTTP::UNAVAILABLE_MESSAGE ? $message : null; }
    public static function safe_diagnostic($input) { return array(); }
    public static function publication_diagnostic($job, $progress) { return array(); }
    public static function lookup_diagnostic($input) { return array(); }
    public static function publication_mfa_view($job, $progress) { return null; }
    public static function publication_sdk_metadata($job, $progress) { return array(); }
    public static function publication_verification_status($job, $progress) { return array('bound'=>false, 'expired'=>true); }
}
