<?php
/** About contact settings and Wayfarer article lookup. */
if (!defined('ABSPATH')) exit;

function fieldnotes_profile_customize($customizer) {
    $customizer->add_section('fieldnotes_profile_page', array(
        'title' => __('About', 'crolord'),
        'description' => __('管理 About 的联系方式。微信二维码和抖音主页分享链接在「外观 → Boughs」中设置。', 'crolord'),
        'priority' => 36,
    ));
    $fields = array(
        'fieldnotes_about_weibo' => array(__('微博链接（留空隐藏）', 'crolord'), 'url'),
        'fieldnotes_about_x' => array(__('X 链接（留空隐藏）', 'crolord'), 'url'),
        'fieldnotes_about_email' => array(__('联系邮箱（留空隐藏）', 'crolord'), 'email'),
        'fieldnotes_about_douyin' => array(__('抖音号（可选）', 'crolord'), 'text'),
    );
    $callbacks = array('url' => 'esc_url_raw', 'email' => 'sanitize_email');
    foreach ($fields as $id => $field) {
        $customizer->add_setting($id, array('default' => '', 'sanitize_callback' => $callbacks[$field[1]] ?? 'sanitize_text_field'));
        $customizer->add_control($id, array('label' => $field[0], 'section' => 'fieldnotes_profile_page', 'type' => $field[1]));
    }
}
add_action('customize_register', 'fieldnotes_profile_customize', 21);

function crolord_wayfarer_posts($limit, $public_only = false) {
    $term = get_term_by('slug', 'cities', 'category');
    if (!$term || is_wp_error($term)) return array();
    $args = array(
        'post_type' => 'post',
        'post_status' => 'publish',
        'numberposts' => $limit,
        'category' => (int) $term->term_id,
        'orderby' => array('date' => 'DESC', 'ID' => 'DESC'),
        'ignore_sticky_posts' => true,
        'suppress_filters' => false,
    );
    if ($public_only) $args['has_password'] = false;
    return get_posts($args);
}

function crolord_about_social_links() {
    $links=array();
    $wechat = absint(get_theme_mod('fieldnotes_about_wechat_qr', 0));
    if ($wechat && wp_attachment_is_image($wechat)) $links[] = array('key'=>'wechat','label'=>'微信','dialog'=>'about-wechat','image'=>$wechat);
    $douyin = sanitize_text_field(get_theme_mod('fieldnotes_about_douyin', ''));
    $douyin_url = esc_url_raw(get_theme_mod('fieldnotes_about_douyin_url', ''), array('https'));
    if (!in_array(wp_parse_url($douyin_url, PHP_URL_HOST), array('www.douyin.com', 'v.douyin.com', 'www.iesdouyin.com'), true)) {
        $douyin_url = $douyin !== '' ? 'https://www.douyin.com/search/' . rawurlencode($douyin) . '?type=user' : '';
    }
    if ($douyin_url !== '') $links[] = array('key' => 'douyin', 'label' => '抖音', 'url' => $douyin_url, 'external' => true);
    foreach (array('x' => 'X', 'weibo' => '微博') as $key => $label) {
        $url = esc_url_raw(get_theme_mod('fieldnotes_about_' . $key, ''), array('https'));
        if ($url) $links[] = array('key' => $key, 'label' => $label, 'url' => $url, 'external' => true);
    }
    $email = sanitize_email(get_theme_mod('fieldnotes_about_email', ''));
    if ($email) $links[] = array('key' => 'email', 'label' => 'Email', 'url' => 'mailto:' . $email, 'external' => false);
    return $links;
}
function crolord_about_social_icon($key) {
    $paths=array(
        'wechat'=>'<path d="M14.5 8.3c-.7-2.4-3.3-4-6.2-4C5 4.3 2.5 6.3 2.5 9c0 1.6.8 2.8 2.1 3.7l-.5 2.1 2.4-1.1c.6.1 1.4.2 2 .2"/><path d="M21.5 13.7c0-2.5-2.5-4.5-5.6-4.5s-5.6 2-5.6 4.5 2.5 4.5 5.6 4.5c.6 0 1.2-.1 1.8-.2l2.1 1-.5-1.9c1.4-.8 2.2-2 2.2-3.4Z"/><path d="M6.5 8.7h.1m3.5 0h.1m4 4.6h.1m3.1 0h.1" stroke-width="2"/>',
        'douyin'=>'<path d="M15.3 3.5v10.9a4.6 4.6 0 1 1-4.6-4.6v2.7a1.9 1.9 0 1 0 1.9 1.9V3.5h2.7Zm0 0c.3 2.9 2 4.4 4.7 4.6v2.7c-1.9-.1-3.5-.6-4.7-1.7"/>',
        'close'=>'<path d="M7 7l10 10M7 17 17 7"/>',
        'x'=>'<path d="m5 4 14 16M19 4 5 20M4 4h5l11 16h-5L4 4Z"/>',
        'weibo'=>'<path d="M18 10c3 0 4 2 3 4-1 4-7 6-12 5-4-1-6-4-4-7 1-3 5-6 6-5 1 0 0 2 0 2s5-3 6-1c1 1-1 3-1 3"/><ellipse cx="11" cy="14" rx="4" ry="3"/><path d="M18 5c2 0 4 2 4 4M17 2c4 0 7 3 7 7"/>',
        'email'=>'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/>',
    );
    return '<svg viewBox="0 0 26 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($paths[$key]??$paths['email']).'</svg>';
}
