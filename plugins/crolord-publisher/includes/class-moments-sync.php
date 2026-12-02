<?php
if (!defined('ABSPATH')) { exit; }

/** Bridge an authorized WordPress publication to the existing Moments worker. */
final class Crolord_Publisher_Moments_Sync {
    const OPTION = 'crolord_publisher_moments_automatic';
    const LABELS = array('text' => '文章摘要', 'images' => '图文', 'video' => '视频', 'link' => '文章卡片');

    public static function enabled_since($config = null) {
        $settings = get_option(self::OPTION, array());
        if (empty($settings['since']) || empty($settings['binding'])) { return 0; }
        $config = $config ?? Crolord_Publisher_Moments_Service::config();
        if (empty($config['enabled']) || empty($config['account']['id']) || !empty($config['device_restriction_reported'])) { return 0; }
        return hash_equals($settings['binding'], Crolord_Publisher_Moments_Service::binding($config)) ? (int) $settings['since'] : 0;
    }

    public static function set_enabled($enable) {
        if (!$enable) { delete_option(self::OPTION); return; }
        $config = Crolord_Publisher_Moments_Service::config();
        if (empty($config['enabled']) || empty($config['app_id']) || empty($config['account']['id']) || !empty($config['device_restriction_reported'])) {
            throw new RuntimeException('请先绑定微信账号并允许发布新任务。');
        }
        if (self::enabled_since($config)) { return; }
        $settings = array('since' => time(), 'binding' => Crolord_Publisher_Moments_Service::binding($config));
        if (!update_option(self::OPTION, $settings, false) && get_option(self::OPTION) !== $settings) {
            throw new RuntimeException('自动同步设置未保存，请稍后重试。');
        }
    }

    public static function plan($post, $selection, $actor) {
        $title = $selection['title'] ?: wp_strip_all_tags(html_entity_decode(get_the_title($post), ENT_QUOTES, 'UTF-8'));
        $url = Crolord_Publisher_Moments_Service::public_url(get_permalink($post));
        $excerpt = sanitize_textarea_field(html_entity_decode(wp_strip_all_tags(strip_shortcodes($post->post_excerpt ?: $post->post_content)), ENT_QUOTES, 'UTF-8'));
        $excerpt = trim(preg_replace('/\n\s*\n+/u', "\n\n", $excerpt) ?? $excerpt);
        $caption = trim(Crolord_Publisher_Moments_Service::limit($title, 120) . "\n\n" . Crolord_Publisher_Moments_Service::limit($excerpt, 400));
        $plan = array('format' => 'text', 'title' => $title, 'text' => $caption . "\n\n" . $url, 'post_id' => (int) $post->ID);
        $mode = $selection['moments_format'] ?? 'auto';
        if ($mode === 'link') {
            $plan['format'] = 'link';
            $plan['text'] = Crolord_Publisher_Moments_Service::limit($excerpt, 150);
            return $plan;
        }
        $video_id = (int) ($selection['moments_video_id'] ?? 0);
        $cover_id = (int) ($selection['moments_cover_id'] ?? 0);
        $shared = array();
        if (($selection['xhs_format'] ?? '') === 'video' && !empty($selection['xhs_video_id'])) {
            $shared[(int) $selection['xhs_video_id']] = (int) ($selection['xhs_cover_id'] ?? 0);
        }
        if (($selection['weibo_format'] ?? '') === 'video' && !empty($selection['weibo_video_id'])) {
            $shared += array((int) $selection['weibo_video_id'] => 0);
        }
        $video = $mode === 'images' ? array('detected' => false, 'id' => 0, 'cover' => 0) : Crolord_Publisher_Media::article_video($post);
        if ($mode !== 'images' && ($mode === 'video' || $video_id || $video['detected'] || $shared)) {
            if (!$video_id && count($shared) > 1) { throw new RuntimeException('微博与小红书选择了不同视频，请明确选择朋友圈使用的 MP4。'); }
            $video_id = $video_id ?: ((int) key($shared) ?: $video['id']);
            if (!$video_id) { throw new RuntimeException('请选择要同步到朋友圈的媒体库 MP4。'); }
            $cover_id = $cover_id ?: ($shared[$video_id] ?? 0) ?: ($video_id === $video['id'] ? $video['cover'] : 0) ?: (int) get_post_thumbnail_id($post->ID);
            if (!$cover_id) { throw new RuntimeException('请为朋友圈视频选择 JPEG 或 PNG 封面，或给文章设置兼容的特色图。'); }
            if (!user_can($actor, 'edit_post', $video_id) || !user_can($actor, 'edit_post', $cover_id)) { throw new RuntimeException('发布者无权使用该视频或封面。'); }
            return array_merge($plan, array('format' => 'video', 'video_id' => $video_id, 'cover_id' => $cover_id));
        }
        if (($selection['media_mode'] ?? '') === 'manual') {
            $ids = array_slice($selection['platform_images']['moments'] ?? $selection['images'] ?? array(), 0, 9);
        } else {
            $images = Crolord_Publisher_Media::discover($post, $actor, 9);
            if ($images['blocked']) { throw new Crolord_Publisher_Media_Error($images['issues']); }
            $ids = $images['ids'];
        }
        if ($ids) { $plan['format'] = 'images'; $plan['image_ids'] = $ids; }
        elseif ($mode === 'images') { throw new RuntimeException('请至少选择一张媒体库 JPEG 或 PNG 图片。'); }
        return $plan;
    }

    public static function snapshot($post, $selection) {
        $actor = (int) $selection['requested_by'];
        $plan = self::plan($post, $selection, $actor);
        $content = Crolord_Publisher_Moments_Service::snapshot($plan, $actor);
        $content['post_id'] = (int) $post->ID;
        $content['publisher_post'] = true;
        return array('requested_by' => $actor, 'title' => $plan['title'], 'url' => get_permalink($post),
            'images' => array(), 'not_before' => (int) ($selection['not_before'] ?? 0), 'moments' => $content,
            'moments_binding' => Crolord_Publisher_Moments_Service::binding(Crolord_Publisher_Moments_Service::config()));
    }

    public static function validate($payload) {
        $config = Crolord_Publisher_Moments_Service::config();
        if (!self::enabled_since($config)) { return new WP_Error('moments_disabled', '请在 Publisher 朋友圈启用文章自动同步并检查账号。'); }
        if (!hash_equals(Crolord_Publisher_Moments_Service::binding($config), (string) ($payload['moments_binding'] ?? '')) || empty($payload['moments']['post_id'])) {
            return new WP_Error('moments_binding', '朋友圈绑定或任务内容已改变，请重新核对。');
        }
        return true;
    }

    private static function request_id($job) {
        $hash = hash_hmac('sha256', 'moments|'.$job['id'].'|'.$job['post_id'], wp_salt('nonce'));
        return substr($hash, 0, 8).'-'.substr($hash, 8, 4).'-4'.substr($hash, 13, 3).'-a'.substr($hash, 17, 3).'-'.substr($hash, 20, 12);
    }

    public static function receipt($job, $payload, $progress) {
        $id = (int) ($progress['moments']['id'] ?? 0);
        if ($id) { return Crolord_Publisher_Moments_Store::get($id); }
        return Crolord_Publisher_Moments_Store::by_request((int) $payload['requested_by'], self::request_id($job));
    }

    public static function step($job, $payload, $progress) {
        $native = self::receipt($job, $payload, $progress);
        if (!$native) {
            if (!empty($progress['moments']['id'])) { throw new RuntimeException('原朋友圈任务暂不可读取，请核对发布记录。'); }
            $valid = self::validate($payload);
            if (is_wp_error($valid)) { throw new RuntimeException($valid->get_error_message()); }
            $native = Crolord_Publisher_Moments_Service::enqueue_snapshot($payload['moments'], (int) $payload['requested_by'], $payload['moments_binding'], self::request_id($job));
        }
        if ((int) ($native['payload']['post_id'] ?? 0) !== (int) $job['post_id'] || !hash_equals($payload['moments_binding'], $native['binding'])) {
            throw new RuntimeException('朋友圈回执与本次 WordPress 发布不匹配。');
        }
        $progress['moments'] = array('id' => (int) $native['id'], 'state' => $native['state']);
        $state = in_array($native['state'], array('failed', 'unknown', 'cancelled', 'succeeded'), true) ? $native['state'] : 'external_pending';
        $ids = array();
        if ($state === 'succeeded') {
            if (empty($native['remote_id'])) { throw new RuntimeException('朋友圈未返回有效回执编号。'); }
            $ids[] = $native['remote_id'];
        }
        $next = time() + ($state === 'external_pending' ? 20 : 0);
        if ($native['state'] === 'waiting_connection' && (int) $native['updated_at'] + 300 > time()) { $next = (int) $native['updated_at'] + 300; }
        Crolord_Publisher_Store::write($job, array('state' => $state, 'lease' => '', 'available' => $next,
            'progress' => wp_json_encode($progress), 'remote_ids' => wp_json_encode($ids), 'error_text' => Crolord_Publisher_Moments_Service::safe_message($native['message'] ?: '')));
        if ($state === 'external_pending') { Crolord_Publisher_Moments_Service::tick((int) $native['id']); }
    }
}
