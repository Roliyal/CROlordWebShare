<?php
/** Reuse an independently configured, signed WeChat SDK on public pages. */
if (!defined('ABSPATH')) exit;

function crolord_wechat_share_script() {
    if (is_admin() || is_search() || is_404() || is_preview() || is_feed() || is_attachment()
        || is_customize_preview() || !get_option('blog_public') || (!is_front_page() && !is_singular())) return;
    if (class_exists('Crolord_SEO_Core') && Crolord_SEO_Core::private_context()) return;
    if (function_exists('fieldnotes_is_echoes_page') && fieldnotes_is_echoes_page()) return;
    if (is_singular()) {
        $post = get_queried_object();
        if (!$post instanceof WP_Post || !is_post_publicly_viewable($post) || $post->post_password !== ''
            || in_array($post->post_type, array('attachment', 'journal_fave'), true)) return;
        foreach (array_merge(array($post->ID), get_post_ancestors($post)) as $id) {
            $page = get_post($id);
            $template = (string) get_post_meta($id, '_wp_page_template', true);
            if (!$page || $page->post_status !== 'publish' || $page->post_password !== '' || $page->post_name === 'echoes'
                || get_post_meta($id, '_crolord_seo_noindex', true) === '1'
                || strpos($template, 'chatgpt') !== false || strpos($template, 'echoes') !== false) return;
        }
    }
    // A small inline companion adds no first-visit request and runs independently
    // of the article action bar. It does not load or pretend to configure the SDK.
    $file = get_template_directory() . '/assets/js/wechat-share.min.js';
    if (!wp_script_is('fieldnotes-main', 'enqueued') || !is_readable($file) || filesize($file) > 4096) return;
    // Print independently: the first-visit main-script filter replaces the
    // complete WordPress script tag, including its attached inline companions.
    wp_print_inline_script_tag(file_get_contents($file), array('id'=>'fieldnotes-wechat-share-js'));
}
add_action('wp_footer', 'crolord_wechat_share_script', 25);
