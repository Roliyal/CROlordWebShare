<?php
/** Shared typography for the theme, plugins, and editor. */
if (!defined('ABSPATH')) exit;

add_filter('wp_theme_json_data_theme', function ($data) {
    $font = array('name' => 'SFProPingFangSC', 'slug' => 'crolord-system', 'fontFamily' => 'var(--crolord-font-text)');
    return $data->update_with(array(
        'version' => 2,
        'settings' => array('typography' => array('fontFamilies' => array($font))),
        'styles' => array('typography' => array('fontFamily' => 'var:preset|font-family|crolord-system')),
    ));
});

function crolord_typography_assets() {
    $handle = 'fieldnotes-typefaces';
    if (wp_style_is($handle, 'enqueued')) return;
    $has_webfonts = is_file(get_template_directory() . '/assets/fonts/SFProPingFangSC-Regular-site-v3.woff2');
    $file = $has_webfonts ? 'typefaces.css' : 'system.css';
    wp_enqueue_style($handle, get_template_directory_uri() . '/assets/fonts/' . $file, array(), FIELDNOTES_VERSION);
}
add_action('wp_enqueue_scripts', 'crolord_typography_assets', 5);
add_action('admin_enqueue_scripts', 'crolord_typography_assets', 5);
add_action('login_enqueue_scripts', 'crolord_typography_assets', 5);
add_action('enqueue_block_assets', function () {
    if (is_admin()) crolord_typography_assets();
});

function crolord_preload_typography() {
    $path = '/assets/fonts/SFProPingFangSC-Regular-site-v3.woff2';
    if (!is_front_page() || !wp_style_is('fieldnotes-typefaces', 'enqueued')
        || !is_file(get_template_directory() . $path)) return;
    printf(
        '<link rel="preload" as="font" type="font/woff2" crossorigin="anonymous" href="%s">' . "\n",
        esc_url(get_template_directory_uri() . $path)
    );
}
add_action('wp_head', 'crolord_preload_typography', 2);

function crolord_native_typography() {
    if (get_stylesheet() !== get_template()) return;
    foreach (array('wp_print_font_faces', 'wp_print_font_faces_from_style_variations') as $callback) {
        foreach (array('wp_head', 'admin_print_styles') as $hook) {
            $priority = has_action($hook, $callback);
            if ($priority !== false) remove_action($hook, $callback, $priority);
        }
    }
}
add_action('init', 'crolord_native_typography', 100);
