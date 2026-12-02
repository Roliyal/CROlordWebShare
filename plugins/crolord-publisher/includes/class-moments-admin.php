<?php
if (!defined('ABSPATH')) { exit; }

/** Manage the personal WeChat account and its publishing tasks in Publisher. */
final class Crolord_Publisher_Moments_Admin {
    const NONCE = 'crolord_publisher_moments_ajax';
    public static function boot() {
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
        add_action('wp_ajax_crolord_publisher_moments', array(__CLASS__, 'ajax'));
        add_action('admin_post_crolord_publisher_moments_automatic', array(__CLASS__, 'save_automatic'));
    }

    public static function save_automatic() {
        if (!current_user_can('manage_options') || !current_user_can('crolord_publish_social')) { wp_die('没有自动同步设置权限。', '', array('response' => 403)); }
        check_admin_referer('crolord_publisher_moments_automatic');
        try { Crolord_Publisher_Moments_Sync::set_enabled(!empty($_POST['automatic'])); }
        catch (RuntimeException $e) { wp_die(esc_html($e->getMessage()), '', array('back_link' => true, 'response' => 409)); }
        wp_safe_redirect(add_query_arg('saved', '1', Crolord_Publisher_Admin::moments_url()));
        exit;
    }
    public static function assets($hook) {
        if (!Crolord_Publisher_Admin::is_moments_screen($hook)) { return; }
        wp_enqueue_media();
        wp_enqueue_style('crolord-publisher-moments', plugins_url('assets/moments.css', CROLORD_PUBLISHER_FILE), array('crolord-publisher'), CROLORD_PUBLISHER_VERSION);
        wp_enqueue_script('crolord-publisher-moments', plugins_url('assets/moments.js', CROLORD_PUBLISHER_FILE), array('media-views'), CROLORD_PUBLISHER_VERSION, true);
        wp_localize_script('crolord-publisher-moments', 'CrolordMoments', array(
            'ajax' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce(self::NONCE),
            'canManage' => current_user_can('manage_options'),
            'config' => self::client_config(Crolord_Publisher_Moments_Service::public_config()),
        ));
    }

    private static function client_config($config) {
        $transport = $config['transport'] ?? 'native';
        $region = $config['region_id'] ?? '';
        $aid = $config['aid'] ?? '';
        $has_region = (is_string($region) || is_int($region)) && preg_match('/^[0-9]{2,8}$/D', (string) $region);
        $has_aid = is_string($aid) && preg_match('/^[0-9]{6}$/D', $aid);
        $route_ready = $transport === 'native'
            || ($transport === 'gewe' && ($has_region || $has_aid) && ($region === '' || $has_region) && ($aid === '' || $has_aid));
        return array(
            'configured' => !empty($config['configured']),
            'enabled' => !empty($config['enabled']),
            'transport' => $transport,
            'route_ready' => $route_ready,
            'device_restriction_reported' => !empty($config['device_restriction_reported']),
        );
    }

    public static function render() {
        if (!current_user_can('crolord_publish_social')) { wp_die('没有朋友圈发布权限。', '', array('response' => 403)); }
        $config = Crolord_Publisher_Moments_Service::public_config();
        $can_manage = current_user_can('manage_options');
        $posts = get_posts(array('post_type' => 'post', 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 100, 'orderby' => 'date', 'order' => 'DESC', 'suppress_filters' => false));
        ?>
        <div class="cp-moments" id="cp-moments">
            <p class="cp-moments-notice" role="status"></p>
            <div class="cp-moments-layout">
                <div class="cp-moments-connection">
                    <section class="cp-admin-card cp-moments-account">
                        <h2>微信账号</h2>
                        <p class="cp-moments-status" aria-live="polite">正在检查登录状态…</p>
                        <div class="cp-moments-actions">
                            <?php if ($can_manage) : ?>
                                <button type="button" class="button button-primary" data-moments-action="login">扫码连接</button>
                            <?php endif; ?>
                            <button type="button" class="button" data-moments-action="status">检查登录状态</button>
                        </div>
                        <p class="cp-moments-capabilities" aria-live="polite"></p>
                        <p class="cp-moments-restriction" role="status" hidden></p>
                        <div class="cp-moments-login" hidden>
                            <img alt="微信登录二维码" width="220" height="220">
                            <p>用发布朋友圈的微信扫码，并在手机上确认。</p>
                        </div>
                        <?php if ($can_manage) : ?>
                            <div class="cp-moments-actions cp-moments-account-actions">
                                <button type="button" class="button button-link" data-moments-action="disconnect">断开连接</button>
                                <button type="button" class="button button-link" data-moments-action="report_device_restriction">报告设备限制并暂停发布</button>
                            </div>
                        <?php endif; ?>
                    </section>

                    <?php if ($can_manage) : ?>
                        <section class="cp-admin-card cp-moments-automatic">
                            <h2>文章自动同步</h2>
                            <?php if (isset($_GET['saved']) && $_GET['saved'] === '1') : ?>
                                <p role="status">已保存自动同步设置。</p>
                            <?php endif; ?>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                <input type="hidden" name="action" value="crolord_publisher_moments_automatic">
                                <?php wp_nonce_field('crolord_publisher_moments_automatic'); ?>
                                <label class="cp-moments-check">
                                    <input type="checkbox" name="automatic" value="1" <?php checked((bool) Crolord_Publisher_Moments_Sync::enabled_since()); ?>>
                                    新文章默认同步到朋友圈
                                </label>
                                <p class="cp-moments-help">可在文章编辑页修改单篇的同步方式。</p>
                                <button type="submit" class="button">保存自动同步</button>
                            </form>
                        </section>

                        <details class="cp-admin-card cp-moments-config"<?php if (empty($config['configured'])) echo ' open'; ?>>
                            <summary>执行服务设置</summary>
                            <form id="cp-moments-config-form" method="post">
                                <input type="hidden" name="transport" value="<?php echo ($config['transport'] ?? '') === 'gewe' ? 'gewe' : 'native'; ?>">
                                <label>服务地址
                                    <input type="url" name="endpoint" value="<?php echo esc_attr($config['endpoint'] ?? ''); ?>" placeholder="http://127.0.0.1:6175" autocomplete="off" required>
                                </label>
                                <label>连接密钥
                                    <input type="password" name="token" autocomplete="new-password" placeholder="留空保留当前密钥">
                                </label>
                                <label class="cp-moments-check">
                                    <input type="checkbox" name="enabled" value="1" <?php checked(!empty($config['enabled'])); ?>>
                                    允许发布新任务
                                </label>
                                <button type="submit" class="button">保存连接设置</button>
                            </form>
                        </details>
                    <?php endif; ?>
                </div>

                <div class="cp-moments-publishing">
                    <section class="cp-admin-card cp-moments-compose">
                        <h2>发朋友圈</h2>
                        <form id="cp-moments-compose-form" method="post">
                            <label>内容类型
                                <select name="format">
                                    <option value="text">文字</option>
                                    <option value="images">图片</option>
                                    <option value="video">视频</option>
                                    <option value="link">文章链接</option>
                                </select>
                            </label>
                            <label>朋友圈文字
                                <textarea name="text" rows="5" maxlength="2000"></textarea>
                            </label>
                            <div class="cp-moments-image-fields" hidden>
                                <button type="button" class="button" data-moments-media="images">选择图片</button>
                                <p class="cp-moments-help">最多 9 张 JPEG 或 PNG，单张上限 10 MiB。</p>
                                <div class="cp-moments-images"></div>
                            </div>
                            <div class="cp-moments-video-fields" hidden>
                                <div class="cp-moments-actions">
                                    <button type="button" class="button" data-moments-media="video">选择 MP4 视频</button>
                                    <button type="button" class="button" data-moments-media="cover">选择视频封面</button>
                                </div>
                                <p class="cp-moments-help">视频上限 8 MiB，JPEG 或 PNG 封面上限 2 MiB。</p>
                                <p class="cp-moments-video-name"></p>
                                <div class="cp-moments-cover"></div>
                            </div>
                            <div class="cp-moments-link-fields" hidden>
                                <label>公开文章
                                    <select name="post_id">
                                        <option value="">选择文章</option>
                                        <?php foreach ($posts as $post) : ?>
                                            <?php if (!current_user_can('edit_post', $post->ID)) continue; ?>
                                            <option value="<?php echo (int) $post->ID; ?>"><?php echo esc_html(get_the_title($post)); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                            </div>
                            <button type="submit" class="button button-primary cp-moments-publish" disabled>发布到朋友圈</button>
                        </form>
                    </section>

                    <section class="cp-admin-card cp-moments-history">
                        <div class="cp-moments-history-head">
                            <h2>发布记录</h2>
                            <button type="button" class="button" data-moments-action="jobs">刷新记录</button>
                        </div>
                        <div class="cp-moments-jobs" aria-live="polite"><p>正在读取记录…</p></div>
                    </section>
                </div>
            </div>
        </div>
        <?php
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
                    $config = Crolord_Publisher_Moments_Service::save_config(array('endpoint' => $input['endpoint'] ?? '', 'token' => $input['token'] ?? '',
                        'transport' => $input['transport'] ?? 'native', 'enabled' => !empty($input['enabled'])));
                    $result = self::client_config($config); break;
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
