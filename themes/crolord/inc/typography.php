<?php
/** Device-native typography, available in the WordPress Font Library. */
if (!defined('ABSPATH')) exit;

add_filter('wp_theme_json_data_theme', function ($data) {
    return $data->update_with(array(
        'version' => 2,
        'settings' => array('typography' => array('fontFamilies' => array(
            array(
                'name' => 'Apple 系统字体',
                'slug' => 'crolord-system',
                'fontFamily' => '-apple-system, BlinkMacSystemFont, "Segoe UI", "PingFang SC", "Hiragino Sans GB", "Microsoft YaHei", "Noto Sans CJK SC", system-ui, sans-serif',
            ),
        ))),
    ));
});

function crolord_native_typography() {
    if (is_admin() || get_stylesheet() !== get_template()) return;
    foreach (array('wp_print_font_faces', 'wp_print_font_faces_from_style_variations') as $callback) {
        $priority = has_action('wp_head', $callback);
        if ($priority !== false) remove_action('wp_head', $callback, $priority);
    }
    add_action('wp_head', 'crolord_native_typography_style', 1);
}
add_action('wp', 'crolord_native_typography');

function crolord_native_typography_style() {
    echo '<style id="crolord-native-type">:root:root{--crolord-font-text:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Hiragino Sans GB","Microsoft YaHei","Noto Sans CJK SC",system-ui,sans-serif!important;--crolord-font-display:var(--crolord-font-text)!important;--sans:var(--crolord-font-text)!important;--serif:var(--crolord-font-text)!important}</style>' . "\n";
}
