<?php
if (!defined('ABSPATH')) exit;

function crolord_admin_workspace_screen() {
    $screen = get_current_screen();
    return $screen && in_array($screen->id, array('settings_page_fieldnotes-chatgpt', 'settings_page_crolord-keepsakes', 'settings_page_crolord-publisher', 'settings_page_roliyal-mcp', 'tools_page_crolord-publisher-jobs', 'fntm_place_page_fntm-settings', 'fntm_place_page_fntm-transfer', 'appearance_page_fieldnotes-boughs', 'settings_page_wpsupercache'), true);
}
function crolord_admin_classes($classes) {
    return $classes . ' crolord-admin' . (crolord_admin_workspace_screen() ? ' crolord-admin-screen' : '');
}
add_filter('admin_body_class', 'crolord_admin_classes');

function crolord_admin_assets() {
    $file = '/assets/css/admin.min.css';
    wp_enqueue_style('crolord-admin', get_template_directory_uri() . $file, array('common', 'admin-menu', 'buttons', 'forms'), (string) filemtime(get_template_directory() . $file));
}
add_action('admin_enqueue_scripts', 'crolord_admin_assets', 100);

function crolord_login_assets() {
    $file = '/assets/css/login.min.css';
    wp_enqueue_style('crolord-login', get_template_directory_uri() . $file, array('login'), (string) filemtime(get_template_directory() . $file));
    if (crolord_branding_logo_id()) {
        $logo = crolord_original_portrait_id() ? crolord_original_portrait_url() : crolord_brand_image_url(128);
    } else {
        $logo = get_template_directory_uri() . '/assets/branding/site-mark.svg';
    }
    wp_add_inline_style('crolord-login', 'body.login #login h1 a{background-image:url(' . wp_json_encode(esc_url_raw($logo), JSON_HEX_TAG | JSON_HEX_AMP) . ')}');
}
add_action('login_enqueue_scripts', 'crolord_login_assets');
add_filter('login_headerurl', function () { return home_url('/'); });
add_filter('login_headertext', function () { return get_bloginfo('name'); });
