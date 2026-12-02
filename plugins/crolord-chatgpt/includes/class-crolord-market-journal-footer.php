<?php
if (!defined('ABSPATH')) exit;

final class Crolord_Market_Journal_Footer {
    const OPTION = 'crolord_market_journal_footer';
    const QR_LABELS = array(
        'alipay' => '支付宝收款码',
        'wechat' => '微信收款码',
    );

    public static function register() {
        add_action('admin_init', array(__CLASS__, 'register_settings'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'public_assets'));
        add_filter('the_content', array(__CLASS__, 'append_footer'), 120);
        foreach (array('add_option_', 'update_option_', 'delete_option_') as $hook) {
            add_action($hook . self::OPTION, array(__CLASS__, 'invalidate'));
        }
    }

    public static function register_settings() {
        register_setting(self::OPTION, self::OPTION, array(
            'type' => 'array',
            'default' => array(),
            'sanitize_callback' => array(__CLASS__, 'sanitize'),
        ));
    }

    public static function settings() {
        return (array) get_option(self::OPTION, array());
    }

    public static function sanitize($input) {
        $before = self::settings();
        if (!is_array($input)) return $before;
        $next = array();
        foreach (self::QR_LABELS as $key => $label) {
            $value = $input[$key] ?? '';
            if ($value === '' || $value === 0 || $value === '0') continue;
            if (!is_scalar($value) || !ctype_digit((string) $value)
                || !current_user_can('read_post', (int) $value) || !self::image_url((int) $value)) {
                add_settings_error(self::OPTION, 'invalid_image', '请为「' . $label . '」重新选择媒体库图片。');
                return $before;
            }
            $next[$key] = (int) $value;
        }

        return $next + array_intersect_key($before, array('phrase' => true, 'issued_at' => true));
    }

    private static function image_url($id) {
        if (!$id || !wp_attachment_is_image($id) || get_post_status($id) === 'trash') return '';
        $url = wp_get_original_image_url($id) ?: wp_get_attachment_url($id);
        return $url ? esc_url_raw($url, array('https', 'http')) : '';
    }

    private static function assets($dependencies = array()) {
        $handle = 'crolord-market-journal-footer';
        wp_enqueue_style($handle, FIELDNOTES_CHATGPT_URL . 'assets/css/market-journal-footer.css', array(), FIELDNOTES_CHATGPT_VERSION);
        wp_enqueue_script($handle, FIELDNOTES_CHATGPT_URL . 'assets/js/market-journal-footer.js', $dependencies, FIELDNOTES_CHATGPT_VERSION, true);
    }

    public static function admin_assets() {
        wp_enqueue_media();
        self::assets(array('media-editor'));
    }

    public static function in_markets($post) {
        if (!Crolord_Article::managed($post) || $post->post_password !== '' || !function_exists('fieldnotes_boughs_term')) return false;
        $term = fieldnotes_boughs_term('investing');
        return $term && has_category($term->term_id, $post);
    }

    private static function view($variant, $settings, $post_id = 0) {
        $images = array();
        $packet_url = '';
        if ($variant === 'loss') {
            foreach (self::QR_LABELS as $key => $label) {
                $images[$key] = self::image_url((int) ($settings[$key] ?? 0));
            }
        } elseif ($post_id) {
            $packet_url = add_query_arg(array('action' => Crolord_Market_Red_Packet::ACTION, 'post_id' => $post_id),
                admin_url('admin-ajax.php', 'relative'));
        }
        return array('variant' => $variant, 'images' => $images, 'packet_url' => $packet_url);
    }

    private static function public_view() {
        static $view = null;
        if ($view !== null) return $view;
        $view = array();
        if (!is_singular('post')) return $view;

        $settings = self::settings();
        $post = get_queried_object();
        if (!self::in_markets($post) || $post->post_status !== 'publish') return $view;

        $variant = Crolord_Market_Red_Packet::has_manual_code($post) ? 'profit' : Crolord_Article::stock_cover_variant($post);
        if ($variant === '') return $view;
        $candidate = self::view($variant, $settings, (int) $post->ID);
        if ($variant === 'profit' || array_filter($candidate['images'])) $view = $candidate;
        return $view;
    }

    public static function public_assets() {
        if (self::public_view()) self::assets();
    }

    public static function append_footer($content) {
        if (!in_the_loop() || !is_main_query() || (int) get_the_ID() !== (int) get_queried_object_id()
            || strpos($content, 'data-market-journal-footer') !== false) return $content;
        $view = self::public_view();
        return $view ? $content . "\n" . self::markup($view) : $content;
    }

    public static function preview($variant, $settings) {
        return self::markup(self::view($variant, $settings), true);
    }

    private static function markup($view, $preview = false) {
        $variant = $view['variant'];
        $packet_url = $view['packet_url'];
        $images = $preview ? $view['images'] : array_filter($view['images']);
        $id = wp_unique_id('market-journal-footer-');
        ob_start();
        require FIELDNOTES_CHATGPT_DIR . 'views/market-journal-footer.php';
        return ob_get_clean();
    }

    public static function invalidate() {
        if (!function_exists('crolord_public_cache_dirty') || !function_exists('fieldnotes_boughs_term')) return;
        $term = fieldnotes_boughs_term('investing');
        if (!$term) return;
        $posts = get_posts(array(
            'cat' => (int) $term->term_id,
            'numberposts' => -1,
            'has_password' => false,
            'update_post_meta_cache' => false,
        ));
        $urls = array();
        foreach ($posts as $post) {
            if (Crolord_Article::managed($post)) $urls[] = get_permalink($post);
        }
        if ($urls) crolord_public_cache_dirty($urls);
    }
}
