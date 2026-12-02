<?php
if (!defined('ABSPATH')) { exit; }

final class Crolord_Publisher_Douyin_Admin {
    public static function boot() { add_action('wp_ajax_crolord_publisher_douyin', array(__CLASS__, 'ajax')); }
    public static function status($message = '') {
        return array('connected'=>false, 'enabled'=>false, 'ready'=>false, 'label'=>'当前分发包未启用', 'nickname'=>'', 'message'=>Crolord_Publisher_Douyin_HTTP::UNAVAILABLE_MESSAGE, 'diagnostic'=>null, 'verification_required'=>false, 'publication_notice'=>'');
    }
    public static function operation($op, $input = array()) {
        if ($op === 'status') { return self::status(); }
        throw new RuntimeException(Crolord_Publisher_Douyin_HTTP::UNAVAILABLE_MESSAGE);
    }
    public static function ajax() {
        check_ajax_referer('crolord_publisher_ajax', 'nonce');
        if (!current_user_can('manage_options') || !current_user_can('crolord_publish_social')) { wp_send_json_error(array('message'=>'没有账号管理权限。'), 403); return; }
        if (sanitize_key($_POST['operation'] ?? '') === 'status') { wp_send_json_success(self::status()); return; }
        wp_send_json_error(self::status(), 409);
    }
    public static function render() {
        echo '<section class="cp-panel cp-douyin-settings cp-platform-card" data-unavailable="true"><h2>抖音</h2><p class="cp-douyin-status" role="status">'.esc_html(Crolord_Publisher_Douyin_HTTP::UNAVAILABLE_MESSAGE).'</p></section>';
    }
    public static function fields($value) { echo '<p class="description">'.esc_html(Crolord_Publisher_Douyin_HTTP::UNAVAILABLE_MESSAGE).'</p>'; }
}
