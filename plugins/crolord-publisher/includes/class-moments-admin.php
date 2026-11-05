<?php
if (!defined('ABSPATH')) { exit; }

/** Independent personal-WeChat workspace. Retired Publisher jobs remain read-only. */
final class Crolord_Publisher_Moments_Admin {
    const SLUG = 'crolord-publisher-moments';
    const NONCE = 'crolord_publisher_moments_ajax';
    public static function boot() {
        add_action('admin_menu', function () {
            add_management_page('Publisher 朋友圈', 'Publisher 朋友圈', 'crolord_publish_social', self::SLUG, array(__CLASS__, 'render'));
        });
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
        add_action('wp_ajax_crolord_publisher_moments', array(__CLASS__, 'ajax'));
    }
    public static function assets($hook) {
        if ($hook !== 'tools_page_' . self::SLUG || !current_user_can('crolord_publish_social')) { return; }
        wp_enqueue_media();
        wp_enqueue_style('crolord-publisher-moments', plugins_url('assets/moments.css', CROLORD_PUBLISHER_FILE), array(), CROLORD_PUBLISHER_VERSION);
        wp_enqueue_script('crolord-publisher-moments', plugins_url('assets/moments.js', CROLORD_PUBLISHER_FILE), array('media-views'), CROLORD_PUBLISHER_VERSION, true);
        $config = Crolord_Publisher_Moments_Service::public_config();
        wp_localize_script('crolord-publisher-moments', 'CrolordMoments', array(
            'ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce(self::NONCE),
            'canManage' => current_user_can('manage_options'),
            'config' => array('configured' => !empty($config['configured']), 'enabled' => !empty($config['enabled']),
                'transport' => (string) ($config['transport'] ?? 'native'), 'device_restriction_reported' => !empty($config['device_restriction_reported']), 'restriction_message' => (string) ($config['restriction_message'] ?? '')),
        ));
    }
    public static function render() {
        if (!current_user_can('crolord_publish_social')) { wp_die('没有朋友圈发布权限。', '', array('response' => 403)); }
        $config = Crolord_Publisher_Moments_Service::public_config();
        echo '<div class="wrap cp-moments" id="cp-moments"><h1>Publisher 朋友圈</h1><p class="cp-moments-intro">通过自托管节点连接个人微信；发布类型按节点当前能力开放。</p><p class="cp-moments-notice" role="status" aria-live="polite"></p>';
        echo '<section class="cp-moments-account"><h2>微信账号</h2><p class="cp-moments-status" aria-live="polite">正在检测登录状态…</p><div class="cp-moments-actions">';
        if (current_user_can('manage_options')) {
            echo '<button type="button" class="button" data-moments-action="login">扫码连接</button>';
        }
        echo '<button type="button" class="button" data-moments-action="status">检测登录状态</button>';
        if (current_user_can('manage_options')) {
            echo '<button type="button" class="button" data-moments-action="disconnect">断开连接</button><button type="button" class="button" data-moments-action="report_device_restriction">手机提示设备限制，暂停发布</button>';
        }
        echo '</div><p class="cp-moments-capabilities" aria-live="polite">正在读取发布能力…</p><p class="cp-moments-restriction" role="status" hidden></p><div class="cp-moments-login" hidden><img alt="使用本人微信扫描登录二维码" width="220" height="220"><p>请用需要发布朋友圈的微信扫码，并在手机上确认。</p></div></section>';
        if (current_user_can('manage_options')) {
            echo '<details class="cp-moments-config"' . (empty($config['configured']) ? ' open' : '') . '><summary>执行服务设置</summary><p>同容器部署会自动完成本机连接设置，打开本页后可直接点“扫码连接”。扫码不需要地区编码或第三方协议账号。</p><form id="cp-moments-config-form"><input type="hidden" name="transport" value="native"><label>服务地址<input type="url" name="endpoint" value="' . esc_attr($config['endpoint'] ?? '') . '" placeholder="http://127.0.0.1:6175" autocomplete="off" required></label><label>连接密钥<input type="password" name="token" value="" autocomplete="new-password" placeholder="留空保留已保存的密钥"></label><p class="cp-moments-help">登录与朋友圈发布分别检测。未启用的类型无法建立发布任务；实验协议须先在节点开启，再用本人账号验证。</p><label class="cp-moments-check"><input type="checkbox" name="enabled" value="1" ' . checked(!empty($config['enabled']), true, false) . '> 允许发布新任务</label><p class="cp-moments-help">报告设备限制后，重新勾选并保存只代表你恢复本站调度，不代表微信限制已解除。</p><button type="submit" class="button">保存连接设置</button></form></details>';
        }
        echo '<section class="cp-moments-compose"><h2>新朋友圈</h2><form id="cp-moments-compose-form"><label>内容类型<select name="format"><option value="text">文字</option><option value="images">图片</option><option value="video">视频</option><option value="link">文章链接</option></select></label><label>朋友圈文字<textarea name="text" rows="5" maxlength="2000" placeholder="写下要分享的内容"></textarea></label><div class="cp-moments-image-fields" hidden><button type="button" class="button" data-moments-media="images">选择图片</button><span class="cp-moments-help">最多 9 张 JPEG / PNG，单张 10MiB</span><div class="cp-moments-images"></div></div><div class="cp-moments-video-fields" hidden><div class="cp-moments-actions"><button type="button" class="button" data-moments-media="video">选择 MP4 视频</button><button type="button" class="button" data-moments-media="cover">选择视频封面</button></div><p class="cp-moments-help">MP4 上限 8MiB，JPEG / PNG 封面上限 2MiB。</p><p class="cp-moments-video-name"></p><div class="cp-moments-cover"></div></div><div class="cp-moments-link-fields" hidden><label>公开文章<select name="post_id"><option value="">选择文章</option>';
        $posts = get_posts(array('post_type' => 'post', 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 100, 'orderby' => 'date', 'order' => 'DESC', 'suppress_filters' => false));
        foreach ($posts as $post) {
            if (!current_user_can('edit_post', $post->ID)) { continue; }
            echo '<option value="' . (int) $post->ID . '">' . esc_html(get_the_title($post)) . '</option>';
        }
        echo '</select></label><p class="cp-moments-help">使用文章公开链接；标题、摘要与分享图由网站读取。</p></div><button type="submit" class="button button-primary cp-moments-publish" disabled>发布到朋友圈</button><p class="cp-moments-help">仅在点击发布后创建任务；平台接收与发布成功分别显示。</p></form></section><section class="cp-moments-history"><div class="cp-moments-history-head"><h2>发布记录</h2><button type="button" class="button" data-moments-action="jobs">刷新记录</button></div><div class="cp-moments-jobs" aria-live="polite"><p>正在读取…</p></div></section></div>';
    }
    private static function input() {
        $input = wp_unslash($_POST);
        $ids = $input['image_ids'] ?? array();
        if (is_string($ids)) { $ids = json_decode($ids, true); }
        if (!is_array($ids) || count($ids) > 9) { throw new InvalidArgumentException('请选择最多九张图片。'); }
        foreach ($ids as $id) {
            if (!is_scalar($id) || !preg_match('/^[1-9][0-9]*$/D', (string) $id)) { throw new InvalidArgumentException('图片编号无效。'); }
        }
        $format = is_string($input['format'] ?? null) ? $input['format'] : '';
        if (!in_array($format, array('text', 'images', 'video', 'link'), true)) { throw new InvalidArgumentException('朋友圈内容类型无效。'); }
        return array(
            'format' => $format, 'text' => is_string($input['text'] ?? null) ? $input['text'] : '',
            'image_ids' => array_values(array_unique(array_map('absint', $ids))),
            'video_id' => absint($input['video_id'] ?? 0), 'cover_id' => absint($input['cover_id'] ?? 0),
            'post_id' => absint($input['post_id'] ?? 0),
            'client_request_id' => is_string($input['client_request_id'] ?? null) ? $input['client_request_id'] : '',
        );
    }
    public static function ajax() {
        check_ajax_referer(self::NONCE, 'nonce');
        if (!current_user_can('crolord_publish_social')) { wp_send_json_error(array('message' => '没有朋友圈发布权限。'), 403); }
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_send_json_error(array('message' => '请使用后台操作。'), 405); }
        $operation = is_string($_POST['operation'] ?? null) ? sanitize_key($_POST['operation']) : '';
        if (in_array($operation, array('config', 'login', 'login_poll', 'disconnect', 'report_device_restriction'), true) && !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => '没有微信账号管理权限。'), 403);
        }
        try {
            switch ($operation) {
                case 'config':
                    $input = wp_unslash($_POST);
                    Crolord_Publisher_Moments_Service::save_config(array('endpoint' => $input['endpoint'] ?? '', 'token' => $input['token'] ?? '',
                        'transport' => $input['transport'] ?? 'native', 'enabled' => !empty($input['enabled'])));
                    $result = Crolord_Publisher_Moments_Service::public_config(); break;
                case 'report_device_restriction': $result = Crolord_Publisher_Moments_Service::report_device_restriction(); break;
                case 'login': $result = Crolord_Publisher_Moments_Service::start_login(); break;
                case 'login_poll':
                    $id = is_string($_POST['login_id'] ?? null) ? wp_unslash($_POST['login_id']) : '';
                    if ($id === '' || strlen($id) > 256) { throw new InvalidArgumentException('本次扫码标识无效，请重新连接。'); }
                    $result = Crolord_Publisher_Moments_Service::poll_login($id); break;
                case 'status': $result = Crolord_Publisher_Moments_Service::status(); break;
                case 'disconnect': Crolord_Publisher_Moments_Service::disconnect(); $result = Crolord_Publisher_Moments_Service::status(); break;
                case 'enqueue': $result = Crolord_Publisher_Moments_Service::enqueue(self::input(), get_current_user_id()); break;
                case 'jobs': $result = Crolord_Publisher_Moments_Service::jobs(); break;
                case 'refresh': $result = Crolord_Publisher_Moments_Service::refresh_job(absint($_POST['id'] ?? 0)); break;
                case 'cancel': $result = Crolord_Publisher_Moments_Service::cancel(absint($_POST['id'] ?? 0)); break;
                default: throw new InvalidArgumentException('不支持的朋友圈操作。');
            }
            if (is_wp_error($result)) { wp_send_json_error(array('message' => Crolord_Publisher_Moments_Service::safe_message($result->get_error_message())), 409); }
            wp_send_json_success($result);
        } catch (InvalidArgumentException $error) {
            wp_send_json_error(array('message' => Crolord_Publisher_Moments_Service::safe_message($error->getMessage())), 400);
        } catch (RuntimeException $error) {
            wp_send_json_error(array('message' => Crolord_Publisher_Moments_Service::safe_message($error->getMessage())), 409);
        } catch (Throwable $error) {
            wp_send_json_error(array('message' => '本次操作未完成，请检测执行服务状态。'), 500);
        }
    }
}
