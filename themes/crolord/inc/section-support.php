<?php
if (!defined('ABSPATH')) exit;

function crolord_market_reward_script($src, $handle) {
    if ($handle !== 'crolord-market-journal-footer' || is_admin()
        || !defined('FIELDNOTES_CHATGPT_DIR') || !defined('FIELDNOTES_CHATGPT_URL') || !is_string($src)) return $src;

    $path = 'assets/js/market-journal-footer.js';
    if (strtok($src, '?') !== FIELDNOTES_CHATGPT_URL . $path) return $src;

    // Use the localized copy only with the exact upstream script it was built from.
    $upstream = FIELDNOTES_CHATGPT_DIR . $path;
    if (!is_readable($upstream)
        || hash_file('sha256', $upstream) !== '891fcfdee57702f9cd6fcd513f930b1f7f64b445ccf9784c58d2468ff5bb68ec') return $src;

    return crolord_asset_file_version(get_template_directory_uri() . '/' . $path, 'fieldnotes-market-journal-footer');
}
add_filter('script_loader_src', 'crolord_market_reward_script', 15, 2);

function crolord_market_footer_outcome() {
    return crolord_request_value(__FUNCTION__, function () {
        if (!is_singular('post') || !class_exists('Crolord_Market_Journal_Footer', false)) return '';
        $post = get_queried_object();
        if (!crolord_article_actions_allowed($post) || !Crolord_Market_Journal_Footer::in_markets($post)) return '';

        $layout = Crolord_Article::layout($post->post_content);
        if (($layout['skill'] ?? '') !== 'market-analyst') return '';
        if (($layout['trade']['state'] ?? '') !== 'closed') return 'support';

        // Only a confirmed sale can decide the footer. Cover art may still reflect open positions.
        $mood = Crolord_Article::stock_mood($post);
        if (($mood['basis'] ?? '') === 'sale_price_difference'
            && in_array($mood['state'] ?? '', array('profit', 'loss'), true)) return $mood['state'];
        return 'support';
    });
}

function crolord_market_support_replace_footer() {
    if (!in_array(crolord_market_footer_outcome(), array('support', 'loss'), true)) return;
    remove_filter('the_content', array('Crolord_Market_Journal_Footer', 'append_footer'), 120);
    remove_action('wp_enqueue_scripts', array('Crolord_Market_Journal_Footer', 'public_assets'));
}
add_action('wp', 'crolord_market_support_replace_footer');

function crolord_section_support_view() {
    if (!is_singular('post') || !class_exists('Crolord_Market_Journal_Footer', false)) return array();
    return crolord_request_value(__FUNCTION__, function () {
        $post = get_queried_object();
        if (!crolord_article_actions_allowed($post)) return array();

        $variant = crolord_market_footer_outcome();
        if ($variant === 'profit') return array();
        if ($variant === 'support') {
            $trigger = __('路过，支持下', 'crolord');
            $title = __('谢谢支持', 'crolord');
        } elseif ($variant === 'loss') {
            $trigger = __('亏了，讨碗饭', 'crolord');
            $title = __('好想吃一份猪脚饭', 'crolord');
        } else {
            $sections = array();
            foreach (get_the_category($post->ID) as $term) {
                $sections[fieldnotes_boughs_key($term->slug)] = true;
                foreach (get_ancestors($term->term_id, 'category', 'taxonomy') as $parent_id) {
                    $parent = get_category($parent_id);
                    if ($parent instanceof WP_Term) $sections[fieldnotes_boughs_key($parent->slug)] = true;
                }
            }

            if (isset($sections['investing'])) return array();
            if (isset($sections['works'])) {
                $trigger = __('写累了，讨杯咖啡', 'crolord');
                $title = __('好想喝杯咖啡。', 'crolord');
            } elseif (isset($sections['cities'])) {
                $trigger = __('走累了，讨杯茶', 'crolord');
                $title = __('好想找个地方歇歇脚。', 'crolord');
            } else {
                return array();
            }
        }

        $settings = Crolord_Market_Journal_Footer::settings();
        $images = array();
        foreach (Crolord_Market_Journal_Footer::QR_LABELS as $key => $label) {
            $attachment_id = absint($settings[$key] ?? 0);
            if (!$attachment_id || !wp_attachment_is_image($attachment_id) || get_post_status($attachment_id) === 'trash') continue;
            $url = wp_get_original_image_url($attachment_id) ?: wp_get_attachment_url($attachment_id);
            $url = esc_url_raw($url ?: '', array('https', 'http'));
            if ($url !== '') $images[$key] = array('url' => $url, 'label' => $label);
        }

        return $images ? compact('trigger', 'title', 'images', 'variant') : array();
    });
}

function crolord_section_support_assets() {
    if (!crolord_section_support_view()) return;
    $handle = 'crolord-market-journal-footer';
    wp_enqueue_style($handle, FIELDNOTES_CHATGPT_URL . 'assets/css/market-journal-footer.css', array(), FIELDNOTES_CHATGPT_VERSION);
    wp_enqueue_script($handle, FIELDNOTES_CHATGPT_URL . 'assets/js/market-journal-footer.js', array(), FIELDNOTES_CHATGPT_VERSION, true);
}
add_action('wp_enqueue_scripts', 'crolord_section_support_assets');

function crolord_section_support_render($post_id) {
    if ((int) $post_id !== get_queried_object_id()) return;
    $view = crolord_section_support_view();
    if ($view) get_template_part('template-parts/section-support', null, $view);
}
