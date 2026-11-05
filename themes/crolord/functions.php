<?php
 
if (!defined('ABSPATH')) { exit; }

define('FIELDNOTES_VERSION', '2.4.97');

require_once get_template_directory() . '/inc/performance.php';
require_once get_template_directory() . '/inc/typography.php';
require_once get_template_directory() . '/inc/editorial.php';
require_once get_template_directory() . '/inc/profile.php';
require_once get_template_directory() . '/inc/poetic.php';
require_once get_template_directory() . '/inc/collections.php';
require_once get_template_directory() . '/inc/market.php';
require_once get_template_directory() . '/inc/intraday.php';
require_once get_template_directory() . '/inc/market-live.php';
require_once get_template_directory() . '/inc/keepsakes.php';
require_once get_template_directory() . '/inc/catalog.php';
require_once get_template_directory() . '/inc/motion.php';
require_once get_template_directory() . '/inc/ui.php';
require_once get_template_directory() . '/inc/branding.php';
require_once get_template_directory() . '/inc/article-actions.php';
require_once get_template_directory() . '/inc/wechat-share.php';
require_once get_template_directory() . '/inc/rooms.php';

function fieldnotes_setup() {
    load_theme_textdomain('crolord', get_template_directory() . '/languages');
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('custom-logo', array('height' => 192, 'width' => 192, 'flex-height' => true, 'flex-width' => true));
    add_theme_support('html5', array('search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script'));
    add_theme_support('automatic-feed-links');
    add_theme_support('responsive-embeds');
    add_image_size('fieldnotes-card', 520, 390, true);
    register_nav_menus(array('primary' => __('主导航', 'crolord')));
}
add_action('after_setup_theme', 'fieldnotes_setup');

function fieldnotes_assets() {
    if (get_stylesheet() === get_template()) {
        $sheet='core';
        if(!defined('CROLORD_FULL_STYLES')||!CROLORD_FULL_STYLES){
            if(is_front_page())$sheet='home';
            elseif(crolord_plain_conversation_page())$sheet='conversation';
            elseif(crolord_section_styles_enabled())$sheet='section';
        }
        wp_enqueue_style('fieldnotes-style', get_template_directory_uri() . '/assets/css/'.$sheet.'.min.css', array(), FIELDNOTES_VERSION);
        
        wp_register_style('fieldnotes-refinement', false, array('fieldnotes-style'), FIELDNOTES_VERSION);
        wp_register_style('fieldnotes-editorial', false, array('fieldnotes-refinement'), FIELDNOTES_VERSION);
        wp_enqueue_style('fieldnotes-editorial');
    } else {
        
        wp_enqueue_style('fieldnotes-parent', get_template_directory_uri() . '/style.css', array(), FIELDNOTES_VERSION);
        wp_enqueue_style('fieldnotes-style', get_stylesheet_uri(), array('fieldnotes-parent'), wp_get_theme()->get('Version'));
        wp_enqueue_style('fieldnotes-refinement', get_template_directory_uri() . '/assets/css/refinement.min.css', array('fieldnotes-style'), FIELDNOTES_VERSION);
        wp_enqueue_style('fieldnotes-editorial', get_template_directory_uri() . '/assets/css/editorial.min.css', array('fieldnotes-refinement'), FIELDNOTES_VERSION);
    }
    wp_enqueue_script('fieldnotes-main', get_template_directory_uri() . '/assets/js/site.min.js', array(), FIELDNOTES_VERSION, true);
    if (is_singular() && comments_open() && get_option('thread_comments')) {
        wp_enqueue_script('comment-reply');
        wp_script_add_data('comment-reply', 'strategy', 'defer');
    }
    if (is_singular('post')) wp_enqueue_script('fieldnotes-editorial', get_template_directory_uri() . '/assets/js/editorial.min.js', array(), FIELDNOTES_VERSION, true);
    wp_localize_script('fieldnotes-main', 'fieldnotesConfig', array(
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('fieldnotes_load_more'),
        'loadingLabel' => __('正在加载…', 'crolord'),
        'moreLabel' => __('加载更多文章', 'crolord'),
    ));
}
add_action('wp_enqueue_scripts', 'fieldnotes_assets');

function fieldnotes_widgets_init() {
    register_sidebar(array('name' => __('博客侧栏', 'crolord'), 'id' => 'journal-sidebar', 'description' => __('显示在文章列表旁边的小工具区域。', 'crolord'), 'before_widget' => '<section class="sidebar-block widget">', 'after_widget' => '</section>', 'before_title' => '<h2>', 'after_title' => '</h2>'));
}
add_action('widgets_init', 'fieldnotes_widgets_init');

function fieldnotes_register_content_types() {
    register_post_type('journal_fave', array(
        'labels' => array('name' => __('Keepsakes', 'crolord'), 'singular_name' => __('物品', 'crolord'), 'add_new_item' => __('添加物品', 'crolord'), 'edit_item' => __('编辑物品', 'crolord')),
        'public' => true, 'show_in_rest' => true, 'menu_icon' => 'dashicons-heart', 'has_archive' => 'fave-items',
        'rewrite' => array('slug' => 'fave-items'), 'supports' => array('title', 'editor', 'excerpt', 'thumbnail', 'custom-fields'),
    ));
    register_taxonomy('fave_kind', 'journal_fave', array('labels' => array('name' => __('物品分类', 'crolord')), 'public' => true, 'show_in_rest' => true, 'hierarchical' => true, 'rewrite' => array('slug' => 'fave-kind')));
}
add_action('init', 'fieldnotes_register_content_types');

function fieldnotes_customize_register($wp_customize) {
    $wp_customize->add_section('fieldnotes_options', array('title' => __('博客简介与公告', 'crolord'), 'priority' => 35));
    $settings = array(
        'fieldnotes_notice' => array(__('顶部公告内容', 'crolord'), ''),
        'fieldnotes_notice_url' => array(__('公告链接地址', 'crolord'), ''),
        'fieldnotes_profile' => array(__('个人自述', 'crolord'), ''),
    );
    foreach ($settings as $id => $details) {
        $wp_customize->add_setting($id, array('default' => $details[1], 'sanitize_callback' => 'sanitize_text_field'));
        $wp_customize->add_control($id, array('label' => $details[0], 'section' => 'fieldnotes_options', 'type' => 'text'));
    }
}
add_action('customize_register', 'fieldnotes_customize_register');

function fieldnotes_seed_site() {
    require_once get_template_directory() . '/inc/setup.php';
    crolord_install_site();
}
add_action('after_switch_theme', 'fieldnotes_seed_site');

function fieldnotes_menu_fallback() {
    echo '<nav class="primary-nav" aria-label="' . esc_attr__('主导航', 'crolord') . '">';
    $items = fieldnotes_section_labels();
    foreach ($items as $slug => $label) {
        $url = fieldnotes_section_url($slug);
        echo '<a href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
    }
    echo '</nav>';
}

function fieldnotes_ajax_load_more() {
    check_ajax_referer('fieldnotes_load_more', 'nonce');
    $page = isset($_POST['page']) ? max(2, absint($_POST['page'])) : 2;
    $query = new WP_Query(array('post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 8, 'paged' => $page, 'ignore_sticky_posts' => true, 'meta_query' => array(array('key' => '_fieldnotes_sample_key', 'compare' => 'NOT EXISTS')), 'orderby' => array('date' => 'DESC', 'ID' => 'DESC')));
    ob_start();
    while ($query->have_posts()) { $query->the_post(); get_template_part('template-parts/post-card'); }
    $html = ob_get_clean();
    $has_more = $page < (int) $query->max_num_pages;
    wp_reset_postdata();
    wp_send_json_success(array('html' => $html, 'page' => $page, 'hasMore' => $has_more));
}
add_action('wp_ajax_fieldnotes_load_more', 'fieldnotes_ajax_load_more');
add_action('wp_ajax_nopriv_fieldnotes_load_more', 'fieldnotes_ajax_load_more');

function fieldnotes_demo_image($post_id = 0, $category_slug = null) {
    $post_id = $post_id ? absint($post_id) : get_the_ID();
    $saved = get_post_meta($post_id, '_fn_boughs_170_image', true);
    if (is_string($saved) && in_array($saved, array('kyoto-rain.webp', 'coast-dawn.webp', 'studio-notes.webp', 'paris-rain.webp'), true)) return get_template_directory_uri() . '/assets/photos/' . $saved;
    $categories = $category_slug === null ? get_the_category($post_id) : array();
    $slug = $category_slug !== null ? (string) $category_slug : (!empty($categories) ? $categories[0]->slug : '');
    $sets = array(
        'footprint' => array('kyoto-rain.webp', 'coast-dawn.webp', 'paris-rain.webp'),
        'getaway' => array('coast-dawn.webp', 'kyoto-rain.webp', 'paris-rain.webp'),
        'cities' => array('paris-rain.webp', 'kyoto-rain.webp', 'coast-dawn.webp'),
        'minimalism' => array('studio-notes.webp'),
        'reviews' => array('studio-notes.webp'),
        'lifestyle' => array('studio-notes.webp', 'coast-dawn.webp'),
        'long-termism' => array('studio-notes.webp'),
        'notes' => array('studio-notes.webp', 'kyoto-rain.webp'),
        'things-i-buy' => array('studio-notes.webp'),
        'wordpress-themes' => array('studio-notes.webp'),
        'wordpress-plugins' => array('studio-notes.webp'),
    );
    $choices = isset($sets[$slug]) ? $sets[$slug] : array('kyoto-rain.webp', 'coast-dawn.webp', 'studio-notes.webp', 'paris-rain.webp');
    $index = $post_id ? $post_id % count($choices) : 0;
    return get_template_directory_uri() . '/assets/photos/' . $choices[$index];
}

function fieldnotes_topic_image($slug) {
    $slug = sanitize_title($slug);
    $images = array(
        'footprint' => array('kyoto-rain.webp', 'coast-dawn.webp', 'paris-rain.webp'),
        'getaway' => array('coast-dawn.webp', 'kyoto-rain.webp', 'paris-rain.webp'),
        'cities' => array('paris-rain.webp', 'kyoto-rain.webp', 'coast-dawn.webp'),
        'small-pleasures' => array('coast-dawn.webp', 'studio-notes.webp'),
        'lifestyle' => array('coast-dawn.webp', 'studio-notes.webp'),
        'life-style' => array('coast-dawn.webp', 'studio-notes.webp'),
        'personal' => array('studio-notes.webp', 'kyoto-rain.webp'),
        'workspace' => array('studio-notes.webp', 'paris-rain.webp'),
        'gear' => array('studio-notes.webp', 'coast-dawn.webp'),
        'minimalism' => array('studio-notes.webp'),
        'long-termism' => array('studio-notes.webp', 'paris-rain.webp'),
        'reviews' => array('studio-notes.webp', 'paris-rain.webp'),
        'things-i-buy' => array('studio-notes.webp', 'coast-dawn.webp'),
        'wordpress-themes' => array('studio-notes.webp', 'paris-rain.webp'),
        'wordpress-plugins' => array('studio-notes.webp'),
        'notes' => array('studio-notes.webp', 'kyoto-rain.webp'),
    );
    $choices = isset($images[$slug]) ? $images[$slug] : array('kyoto-rain.webp', 'paris-rain.webp', 'coast-dawn.webp', 'studio-notes.webp');
    $index = hexdec(substr(md5($slug), 0, 4)) % count($choices);
    return get_template_directory_uri() . '/assets/photos/' . $choices[$index];
}

function fieldnotes_fave_image($post_id) {
    $post_id = absint($post_id);
    $image = get_the_post_thumbnail_url($post_id, 'medium_large');
    if ($image) return $image;
    $title = wp_strip_all_tags(get_the_title($post_id));
    $objects = array('笔记'=>'notebook', '灯'=>'lamp', '相机'=>'camera', '杯'=>'mug', '袋'=>'bag', '耳机'=>'headphones', '键盘'=>'keyboard', '托盘'=>'tray');
    foreach ($objects as $word => $object) if (strpos($title, $word) !== false) return get_template_directory_uri() . '/assets/objects/' . $object . '.svg';
    return get_template_directory_uri() . '/assets/objects/notebook.svg';
}

function fieldnotes_market_board_request() {
    $page = fieldnotes_section_page('archive');
    if (!$page) return false;
    if (is_singular('page') && get_queried_object_id() === (int) $page->ID) return true;
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['comment_post_ID']) && is_scalar($_POST['comment_post_ID']) && ctype_digit((string) $_POST['comment_post_ID']) && (int) $_POST['comment_post_ID'] === (int) $page->ID;
}
function fieldnotes_market_guest_registration($value) {
    return fieldnotes_market_board_request() ? 0 : $value;
}
add_filter('pre_option_comment_registration', 'fieldnotes_market_guest_registration');

function crolord_install_sample_content() {
    if (!current_user_can('publish_posts') || wp_doing_ajax()) return;
    if (get_option('fieldnotes_samples_200_done') && get_option('crolord_samples_210_done')) return;
    require_once get_template_directory() . '/inc/samples.php';
    fieldnotes_samples_install();
    crolord_samples_install_210();
}
add_action('admin_init', 'crolord_install_sample_content', 60);
if (is_admin() || ($GLOBALS['pagenow'] ?? '') === 'wp-login.php') require_once get_template_directory() . '/inc/admin.php';


/* Exact vector covers for the eight Boughs technical articles. */
function crolord_architecture_svg($post_id) {
    static $cache = array();
    $post_id = absint($post_id);
    if (array_key_exists($post_id, $cache)) return $cache[$post_id];
    $cache[$post_id] = '';
    if (!in_array($post_id, array(404, 408, 447, 451, 453, 455, 458, 461), true)) return '';
    $post = get_post($post_id);
    if (!$post || post_password_required($post)) return '';
    if (!preg_match('/<!-- crolord-architecture:start -->(.*?)<!-- crolord-architecture:end -->/s', $post->post_content, $match)) return '';
    $raw = trim($match[1]);
    if (strlen($raw) > 1000000 || strpos($raw, '<svg ') !== 0) return '';
    $shape = array('fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'stroke-dasharray' => true, 'transform' => true, 'opacity' => true, 'aria-hidden' => true);
    $allowed = array(
        'svg' => array('xmlns' => true, 'width' => true, 'height' => true, 'viewbox' => true, 'preserveaspectratio' => true, 'class' => true, 'role' => true, 'aria-label' => true),
        'g' => $shape,
        'path' => array_merge($shape, array('d' => true)),
        'rect' => array_merge($shape, array('x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true)),
        'polyline' => array_merge($shape, array('points' => true)),
        'polygon' => array_merge($shape, array('points' => true)),
        'title' => array(),
        'desc' => array(),
    );
    $cache[$post_id] = wp_kses($raw, $allowed);
    return $cache[$post_id];
}
function crolord_architecture_thumbnail($html, $post_id) {
    if (is_admin() || is_feed()) return $html;
    if (!is_singular('post') || get_queried_object_id() !== absint($post_id)) {
        if (!in_array(absint($post_id), array(404, 408, 447, 451, 453, 455, 458, 461), true)) return $html;
        $attachment = get_post_thumbnail_id($post_id);
        return $attachment ? wp_get_attachment_image($attachment, 'medium_large', false, array('class'=>'post-thumb crolord-architecture-thumb', 'loading'=>'lazy', 'decoding'=>'async', 'fetchpriority'=>'low', 'style'=>'object-fit:contain', 'sizes'=>'(max-width: 680px) calc(100vw - 48px), 520px')) : $html;
    }
    $svg = crolord_architecture_svg($post_id);
    return $svg !== '' ? $svg : $html;
}
add_filter('post_thumbnail_html', 'crolord_architecture_thumbnail', 20, 2);
function crolord_architecture_hide_source($content) {
    return preg_replace('/<template class="crolord-architecture-source">.*?<\/template>/s', '', $content);
}
add_filter('the_content', 'crolord_architecture_hide_source', 8);
function crolord_architecture_assets() {
    if (is_admin() || !is_singular('post') || crolord_architecture_svg(get_queried_object_id()) === '') return;
    wp_add_inline_style('fieldnotes-style', <<<'CROLORD_ARCHITECTURE_CSS'
/* Architecture covers stay vector from the card to the full-screen preview. */
svg.crolord-architecture-vector{display:block;width:100%;height:100%;max-width:none;max-height:none;overflow:visible;isolation:isolate}
.post-visual:has(>svg.crolord-architecture-vector){aspect-ratio:5/3;background:#fff;border:0;box-shadow:none;object-fit:contain}
.post-visual:has(>svg.crolord-architecture-vector):hover>svg{transform:none!important}
body .reading-entry:has(.boughs-guide) .reading-cover:has(>svg.crolord-architecture-vector){display:block!important;width:100%!important;aspect-ratio:5/3!important;margin:0 0 34px!important;padding:0!important;border:0!important;border-radius:0!important;background:#fff!important;box-shadow:none!important;overflow:hidden!important}
.crolord-architecture-trigger{cursor:zoom-in!important;line-height:0}
.crolord-architecture-trigger:focus-visible{outline:2px solid #6d8cbd;outline-offset:4px}
dialog.crolord-architecture-viewer{position:fixed;inset:0;width:min(1440px,calc(100vw - 40px));height:min(950px,calc(100dvh - 40px));max-width:none;max-height:none;margin:auto;padding:0;border:0;border-radius:14px;background:#fff;color:#1d1d1f;box-shadow:0 28px 90px #0003;overflow:hidden;font-family:var(--crolord-font-text,-apple-system,BlinkMacSystemFont,"PingFang SC",sans-serif)}
.crolord-architecture-viewer::backdrop{background:#111827b8;backdrop-filter:blur(6px)}
.crolord-architecture-toolbar{position:absolute;z-index:2;inset:0 0 auto;display:flex;align-items:center;justify-content:space-between;gap:16px;height:64px;padding:12px 20px;background:#fffffff2;border-bottom:1px solid #f0f1f3;line-height:1.4}
.crolord-architecture-title{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:14px;font-weight:500;color:#545963}
.crolord-architecture-controls{display:flex;align-items:center;gap:8px;flex:none}
.crolord-architecture-controls button{display:inline-flex;align-items:center;justify-content:center;min-width:36px;height:36px;margin:0;padding:0 10px;border:0;border-radius:8px;background:#f5f5f7;box-shadow:none;color:#313640;cursor:pointer;font-family:inherit;font-size:18px;font-weight:400;line-height:1}
.crolord-architecture-controls button:hover{background:#e8ebef}
.crolord-architecture-controls button:focus-visible{outline:2px solid #6d8cbd;outline-offset:2px}
.crolord-architecture-controls button[data-action="reset"]{min-width:56px;font-size:12px;font-variant-numeric:tabular-nums}
.crolord-architecture-controls button:disabled{opacity:.35;cursor:default}
.crolord-architecture-stage{position:absolute;inset:64px 0 0;overflow:hidden;touch-action:none;cursor:zoom-out;user-select:none}
.crolord-architecture-stage.is-zoomed{cursor:grab}
.crolord-architecture-stage.is-dragging{cursor:grabbing}
.crolord-architecture-stage>svg{width:100%;height:100%;overflow:visible;transform-origin:center;will-change:transform;pointer-events:none}
html:has(.crolord-architecture-viewer[open]){overflow:hidden}
@media(max-width:680px){dialog.crolord-architecture-viewer{width:100vw;height:100dvh;border-radius:0}.crolord-architecture-toolbar{height:60px;padding:10px 12px;gap:8px}.crolord-architecture-title{font-size:12px}.crolord-architecture-controls{gap:4px}.crolord-architecture-controls button{min-width:32px;height:34px;padding:0 7px}.crolord-architecture-stage{top:60px}}

CROLORD_ARCHITECTURE_CSS
    );
    wp_add_inline_script('fieldnotes-main', <<<'CROLORD_ARCHITECTURE_JS'
(() => {
  'use strict';
  if (window.crolordArchitectureReady) return;
  window.crolordArchitectureReady = true;
  let viewer, stage, title, resetButton, minusButton, plusButton, closeButton;
  let trigger, scale = 1, offsetX = 0, offsetY = 0, drag = null;
  const limit = (value, min, max) => Math.min(max, Math.max(min, value));
  const render = () => {
    const svg = stage.firstElementChild;
    if (!svg) return;
    if (scale === 1) offsetX = offsetY = 0;
    const width = stage.clientWidth, height = stage.clientHeight;
    offsetX = limit(offsetX, -width * (scale - 1) / 2, width * (scale - 1) / 2);
    offsetY = limit(offsetY, -height * (scale - 1) / 2, height * (scale - 1) / 2);
    svg.style.transform = `translate(${offsetX}px,${offsetY}px) scale(${scale})`;
    resetButton.textContent = `${Math.round(scale * 100)}%`;
    minusButton.disabled = scale <= 1;
    plusButton.disabled = scale >= 6;
    stage.classList.toggle('is-zoomed', scale > 1);
  };
  const zoom = value => { scale = limit(value, 1, 6); render(); };
  const close = () => viewer.close();
  const build = () => {
    viewer = document.createElement('dialog');
    viewer.className = 'crolord-architecture-viewer';
    viewer.setAttribute('aria-label', '架构图预览');
    const toolbar = document.createElement('div');
    toolbar.className = 'crolord-architecture-toolbar';
    title = document.createElement('span');
    title.className = 'crolord-architecture-title';
    const controls = document.createElement('div');
    controls.className = 'crolord-architecture-controls';
    const button = (label, text, action) => {
      const control = document.createElement('button');
      control.type = 'button';
      control.setAttribute('aria-label', label);
      control.textContent = text;
      control.dataset.action = action;
      controls.append(control);
      return control;
    };
    minusButton = button('缩小架构图', '−', 'minus');
    resetButton = button('恢复架构图大小', '100%', 'reset');
    plusButton = button('放大架构图', '+', 'plus');
    closeButton = button('关闭架构图', '×', 'close');
    toolbar.append(title, controls);
    stage = document.createElement('div');
    stage.className = 'crolord-architecture-stage';
    viewer.append(toolbar, stage);
    document.body.append(viewer);
    minusButton.addEventListener('click', () => zoom(scale / 1.4));
    plusButton.addEventListener('click', () => zoom(scale * 1.4));
    resetButton.addEventListener('click', () => zoom(1));
    closeButton.addEventListener('click', close);
    viewer.addEventListener('click', event => { if (event.target === viewer) close(); });
    viewer.addEventListener('close', () => {
      stage.replaceChildren();
      drag = null;
      stage.classList.remove('is-dragging');
      if (trigger && trigger.isConnected) trigger.focus({ preventScroll: true });
    });
    viewer.addEventListener('keydown', event => {
      if (event.key === '+' || event.key === '=') { event.preventDefault(); zoom(scale * 1.4); }
      if (event.key === '-') { event.preventDefault(); zoom(scale / 1.4); }
      if (event.key === '0') { event.preventDefault(); zoom(1); }
      if (scale > 1 && ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) {
        event.preventDefault();
        offsetX += event.key === 'ArrowLeft' ? 60 : event.key === 'ArrowRight' ? -60 : 0;
        offsetY += event.key === 'ArrowUp' ? 60 : event.key === 'ArrowDown' ? -60 : 0;
        render();
      }
    });
    stage.addEventListener('wheel', event => { event.preventDefault(); zoom(scale * Math.exp(-event.deltaY * .0016)); }, { passive: false });
    stage.addEventListener('pointerdown', event => {
      if (event.button !== 0) return;
      drag = { id: event.pointerId, x: event.clientX, y: event.clientY, ox: offsetX, oy: offsetY, moved: false };
      stage.setPointerCapture(event.pointerId);
      if (scale > 1) stage.classList.add('is-dragging');
    });
    stage.addEventListener('pointermove', event => {
      if (!drag || event.pointerId !== drag.id) return;
      const dx = event.clientX - drag.x, dy = event.clientY - drag.y;
      if (Math.abs(dx) + Math.abs(dy) > 4) drag.moved = true;
      if (scale <= 1) return;
      offsetX = drag.ox + dx;
      offsetY = drag.oy + dy;
      render();
    });
    const finish = event => {
      if (!drag || event.pointerId !== drag.id) return;
      const tap = !drag.moved && event.type !== 'pointercancel';
      if (stage.hasPointerCapture(event.pointerId)) stage.releasePointerCapture(event.pointerId);
      drag = null;
      stage.classList.remove('is-dragging');
      if (tap) close();
    };
    stage.addEventListener('pointerup', finish);
    stage.addEventListener('pointercancel', finish);
    window.addEventListener('resize', () => { if (viewer.open) render(); });
  };
  const open = element => {
    const svg = element.querySelector('svg.crolord-architecture-vector');
    if (!svg) return;
    if (!viewer) build();
    trigger = element;
    scale = 1;
    offsetX = offsetY = 0;
    const copy = svg.cloneNode(true);
    copy.removeAttribute('style');
    stage.replaceChildren(copy);
    title.textContent = svg.getAttribute('aria-label') || '架构图';
    viewer.showModal();
    render();
    closeButton.focus({ preventScroll: true });
  };
  document.querySelectorAll('svg.crolord-architecture-vector').forEach(svg => {
    const element = svg.closest('a') || svg.parentElement;
    if (!element || element.closest('template')) return;
    element.classList.add('crolord-architecture-trigger');
    element.setAttribute('role', 'button');
    element.setAttribute('tabindex', '0');
    element.setAttribute('aria-haspopup', 'dialog');
    element.setAttribute('aria-label', '放大架构图：' + (svg.getAttribute('aria-label') || '文章架构'));
    element.addEventListener('click', event => { event.preventDefault(); open(element); });
    element.addEventListener('keydown', event => {
      if (event.key === ' ' || (event.key === 'Enter' && element.tagName !== 'A')) {
        event.preventDefault();
        open(element);
      }
    });
  });
})();

CROLORD_ARCHITECTURE_JS
    );
}
add_action('wp_enqueue_scripts', 'crolord_architecture_assets', 99);

/** Recognised legacy guide assets are served once, with reusable public caching. */
function crolord_boughs_guide_bundle($post_id) {
    return crolord_request_value(__FUNCTION__ . ':' . (int) $post_id, function () use ($post_id) {
        if (!in_array((int) $post_id, array(404,408,447,451,453,455,458,461), true)) return array();
        $post = get_post($post_id);
        if (!$post || strpos($post->post_content, 'class="boughs-guide"') === false) return array();
        $root = get_template_directory();
        if (!is_readable($root . '/assets/css/boughs-guide.css') || !is_readable($root . '/assets/js/boughs-guide.js')) return array();
        if (!preg_match('~<style\b[^>]*>(.*?)</style>~s', $post->post_content, $style) || !preg_match('~<script\b[^>]*>(.*?)</script>~s', $post->post_content, $script)) return array();
        if (hash('sha256', $style[1]) !== '6046eed603ca1ecf385e94d90c724354c1affc34ce2360940ad169db72939d5b' || hash('sha256', $script[1]) !== '26323f06206c1bb4eb87e25013c1f3ce8573cbf727e8631759df6e8572d4b208') return array();
        return array('style'=>$style[0], 'script'=>$script[0]);
    });
}
function crolord_boughs_guide_assets() {
    if (is_admin() || is_feed() || !is_singular('post') || !crolord_boughs_guide_bundle(get_queried_object_id())) return;
    $base = get_template_directory_uri();
    wp_enqueue_style('fieldnotes-boughs-guide', $base . '/assets/css/boughs-guide.css', array('fieldnotes-editorial'), FIELDNOTES_VERSION);
    wp_enqueue_script('fieldnotes-boughs-guide', $base . '/assets/js/boughs-guide.js', array('fieldnotes-editorial'), FIELDNOTES_VERSION, true);
    wp_script_add_data('fieldnotes-boughs-guide', 'strategy', 'defer');
}
add_action('wp_enqueue_scripts', 'crolord_boughs_guide_assets', 100);
function crolord_boughs_guide_content($content) {
    if (is_admin() || is_feed() || !is_singular('post') || get_the_ID() !== get_queried_object_id()) return $content;
    $bundle = crolord_boughs_guide_bundle(get_the_ID());
    if (!$bundle) return $content;
    $content = str_replace(array($bundle['style'], $bundle['script']), '', $content);
    return preg_replace('~<div\b[^>]*class="guide-topics"[^>]*>.*?</div>~s', '', $content, 1);
}
add_filter('the_content', 'crolord_boughs_guide_content', 9);
