<?php
/**
 * Plugin Name: Map
 * Description: 点亮走过的地方，收藏旅途的片刻。
 * Version: 1.6.17
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: issac
 * License: GPL-2.0-or-later
 * Update URI: https://github.com/Roliyal/CROlordWebShare
 * Text Domain: crolord-map
 */
if (!defined('ABSPATH')) { exit; }

$crolord_legacy_plugin = 'fieldnotes-travel-map/fieldnotes-travel-map.php';
$crolord_legacy_active = in_array($crolord_legacy_plugin, (array) get_option('active_plugins', array()), true);
if (is_multisite()) $crolord_legacy_active = $crolord_legacy_active || isset(((array) get_site_option('active_sitewide_plugins', array()))[$crolord_legacy_plugin]);
if ($crolord_legacy_active) {
    add_action('admin_notices', function () { echo '<div class="notice notice-info"><p>crolord：请先停用旧版 fieldnotes-travel-map，再刷新页面。原设置与内容会继续沿用，无需删除旧数据。</p></div>'; });
    return;
}

define('FNTM_VERSION', '1.6.17');

define('FNTM_FILE', __FILE__);
define('FNTM_DIR', plugin_dir_path(__FILE__));
define('FNTM_URL', plugin_dir_url(__FILE__));

require_once FNTM_DIR . 'includes/city-boundaries.php';
if (is_admin()) require_once FNTM_DIR . 'includes/admin.php';

function fntm_register_place_type() {
    register_post_type('fntm_place', array(
        'labels' => array(
            'name' => __('Map', 'crolord-map'),
            'singular_name' => __('Map', 'crolord-map'),
            'add_new_item' => __('添加足迹', 'crolord-map'),
            'edit_item' => __('编辑地点', 'crolord-map'),
            'search_items' => __('搜索地点', 'crolord-map'),
            'not_found' => __('还没有地点', 'crolord-map'),
        ),
        'public' => false, 'show_ui' => true, 'show_in_rest' => true,
        'menu_icon' => 'dashicons-location-alt', 'supports' => array('title', 'editor', 'excerpt', 'thumbnail'),
        'has_archive' => false, 'rewrite' => false, 'map_meta_cap' => true,
    ));
}
add_action('init', 'fntm_register_place_type', 5);

function fntm_activate() {
    add_option('fntm_settings', array(
        'mapbox_token' => '', 'mapbox_style' => 'mapbox/light-v11',
        'center_lat' => '23', 'center_lng' => '12', 'zoom' => '2',
        'cluster_radius' => '55', 'map_height' => '620', 'fit_bounds' => '1',
    ));
    fntm_register_place_type();
    flush_rewrite_rules();
}
register_activation_hook(FNTM_FILE, 'fntm_activate');
register_deactivation_hook(FNTM_FILE, 'fntm_deactivate');
function fntm_deactivate() { flush_rewrite_rules(); }

function fntm_settings() {
    $defaults = array('mapbox_token' => '', 'mapbox_style' => 'mapbox/light-v11', 'center_lat' => '23', 'center_lng' => '12', 'zoom' => '2', 'cluster_radius' => '55', 'map_height' => '620', 'fit_bounds' => '1');
    $saved = get_option('fntm_settings', array());
    return wp_parse_args(is_array($saved) ? $saved : array(), $defaults);
}

function fntm_save_place($post_id) {
    if (!isset($_POST['fntm_place_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['fntm_place_nonce'])), 'fntm_save_place')) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;
    foreach (array('lat' => 90, 'lng' => 180) as $axis => $limit) {
        $raw = $_POST['fntm_' . $axis] ?? null;
        if (!is_string($raw)) continue;
        $raw = trim(wp_unslash($raw));
        if ($raw === '') delete_post_meta($post_id, '_fntm_' . $axis);
        elseif (is_numeric($raw) && is_finite((float) $raw) && abs((float) $raw) <= $limit) update_post_meta($post_id, '_fntm_' . $axis, (float) $raw);
    }
    update_post_meta($post_id, '_fntm_country', isset($_POST['fntm_country']) ? sanitize_text_field(wp_unslash($_POST['fntm_country'])) : '');
    update_post_meta($post_id, '_fntm_country_code', isset($_POST['fntm_country_code']) ? strtoupper(substr(sanitize_text_field(wp_unslash($_POST['fntm_country_code'])), 0, 2)) : '');
    update_post_meta($post_id, '_fntm_year', isset($_POST['fntm_year']) ? absint($_POST['fntm_year']) : '');
    update_post_meta($post_id, '_fntm_preview', isset($_POST['fntm_preview']) ? esc_url_raw(wp_unslash($_POST['fntm_preview'])) : '');
    $related_ids = isset($_POST['fntm_related_posts']) ? array_unique(array_filter(array_map('absint', explode(',', sanitize_text_field(wp_unslash($_POST['fntm_related_posts'])))))) : array();
    update_post_meta($post_id, '_fntm_related_posts', $related_ids);
}
add_action('save_post_fntm_place', 'fntm_save_place');

function fntm_save_post_places($post_id) {
    if (get_post_type($post_id) !== 'post' || !isset($_POST['fntm_post_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['fntm_post_nonce'])), 'fntm_save_post_places')) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;
    $raw = isset($_POST['fntm_post_places']) && is_string($_POST['fntm_post_places']) ? json_decode(wp_unslash($_POST['fntm_post_places']), true) : null;
    
    if (!is_array($raw) || count($raw) > 100) return;
    $old_ids = get_post_meta($post_id, '_fntm_places', true);
    $old_ids = is_array($old_ids) ? array_map('absint', $old_ids) : array();
    foreach ($old_ids as $old_id) {
        $related = get_post_meta($old_id, '_fntm_related_posts', true);
        $related = is_array($related) ? array_map('absint', $related) : array();
        update_post_meta($old_id, '_fntm_related_posts', array_values(array_diff($related, array((int) $post_id))));
    }
    $new_ids = array();
    foreach ($raw as $entry) {
        if (!is_array($entry)) continue;
        $lat = isset($entry['lat']) && is_numeric($entry['lat']) && is_finite((float) $entry['lat']) ? (float) $entry['lat'] : null;
        $lng = isset($entry['lng']) && is_numeric($entry['lng']) && is_finite((float) $entry['lng']) ? (float) $entry['lng'] : null;
        $title = isset($entry['title']) ? sanitize_text_field($entry['title']) : '';
        if ($title === '' || $lat === null || $lng === null || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) continue;
        $identity = md5(strtolower(trim($title)) . '|' . round($lat, 5) . '|' . round($lng, 5));
        $matches = get_posts(array('post_type' => 'fntm_place', 'post_status' => array('publish', 'draft', 'private'), 'numberposts' => 1, 'meta_key' => '_fntm_identity', 'meta_value' => $identity));
        $place_id = !empty($entry['id']) ? absint($entry['id']) : (!empty($matches) ? (int) $matches[0]->ID : 0);
        if ($place_id && get_post_type($place_id) !== 'fntm_place') $place_id = 0;
        if ($place_id && !current_user_can('edit_post', $place_id)) continue;
        if (!$place_id) $place_id = wp_insert_post(array('post_type' => 'fntm_place', 'post_status' => 'publish', 'post_title' => $title), true);
        if (!$place_id || is_wp_error($place_id)) continue;
        update_post_meta($place_id, '_fntm_identity', $identity);
        update_post_meta($place_id, '_fntm_lat', $lat);
        update_post_meta($place_id, '_fntm_lng', $lng);
        update_post_meta($place_id, '_fntm_country', isset($entry['country']) ? sanitize_text_field($entry['country']) : '');
        update_post_meta($place_id, '_fntm_country_code', isset($entry['country_code']) ? strtoupper(substr(sanitize_text_field($entry['country_code']), 0, 2)) : '');
        update_post_meta($place_id, '_fntm_year', isset($entry['year']) ? absint($entry['year']) : (int) get_the_date('Y', $post_id));
        $related = get_post_meta($place_id, '_fntm_related_posts', true);
        $related = is_array($related) ? array_map('absint', $related) : array();
        $related[] = (int) $post_id;
        update_post_meta($place_id, '_fntm_related_posts', array_values(array_unique($related)));
        $new_ids[] = (int) $place_id;
    }
    update_post_meta($post_id, '_fntm_places', array_values(array_unique($new_ids)));
}
add_action('save_post_post', 'fntm_save_post_places', 20);

function fntm_register_front_assets() {
    wp_register_style('fntm-leaflet', false, array('fntm-front'), '1.9.4');
    wp_register_style('fntm-cluster', false, array('fntm-leaflet'), '1.5.3');
    wp_register_style('fntm-cluster-default', false, array('fntm-cluster'), '1.5.3');
    wp_register_style('fntm-front', FNTM_URL . 'assets/map.min.css', array(), FNTM_VERSION);
    wp_register_style('fntm-related', FNTM_URL . 'assets/related.min.css', array(), FNTM_VERSION);
    wp_register_script('fntm-leaflet', FNTM_URL . 'assets/vendor/leaflet/leaflet.js', array(), '1.9.4', true);
    wp_register_script('fntm-cluster', FNTM_URL . 'assets/vendor/markercluster/leaflet.markercluster.js', array('fntm-leaflet'), '1.5.3', true);
    wp_register_script('fntm-land', FNTM_URL . 'assets/world-land.min.js', array(), FNTM_VERSION, true);
    wp_register_script('fntm-atlas', FNTM_URL . 'assets/world-atlas.min.js', array(), FNTM_VERSION, true);
    wp_register_script('fntm-front', FNTM_URL . 'assets/map.min.js', array('fntm-cluster', 'fntm-atlas'), FNTM_VERSION, true);

}
add_action('wp_enqueue_scripts', 'fntm_register_front_assets');

function fntm_front_script_config() {
    if (!wp_script_is('fntm-front', 'enqueued')) return;
    $settings = fntm_settings();
    wp_localize_script('fntm-front', 'fntmConfig', array(
        'token' => $settings['mapbox_token'], 'style' => $settings['mapbox_style'],
        'center' => array((float) $settings['center_lat'], (float) $settings['center_lng']),
        'zoom' => (int) $settings['zoom'], 'clusterRadius' => (int) $settings['cluster_radius'],
        'height' => (int) $settings['map_height'], 'fitBounds' => $settings['fit_bounds'] === '1',
        'logoUrl' => FNTM_URL . 'assets/mapbox-logo.svg',
        'labels' => array(
            'allCountries' => __('所有国家', 'crolord-map'),
            'allYears' => __('所有年份', 'crolord-map'),
            'noPosts' => __('暂无关联游记', 'crolord-map'),
            'noPlaces' => __('还没有旅行地点', 'crolord-map'),
            'searchPlaceholder' => __('搜索地点、国家或游记', 'crolord-map'),
            'storyCount' => __('篇游记', 'crolord-map'),
            'map' => __('地图', 'crolord-map'),
        ),
    ));
}
add_action('wp_print_footer_scripts', 'fntm_front_script_config', 5);

function fntm_enqueue_map_page_assets() {
    $post = get_queried_object();
    $content = $post instanceof WP_Post ? $post->post_content : '';
    $has_map = is_page_template('templates/page-map.php') || has_shortcode($content, 'fieldnotes_travel_map');
    if ($has_map || has_shortcode($content, 'fieldnotes_travel_countries')) {
        
        wp_enqueue_style('fntm-front');
        if ($has_map) wp_enqueue_script('fntm-front');
    }
    if (is_singular('post') && !post_password_required() && fntm_related_place_ids(get_queried_object_id())) wp_enqueue_style('fntm-related');
}
add_action('wp_enqueue_scripts', 'fntm_enqueue_map_page_assets', 20);

function fntm_map_page_template($template) {
    if (in_array(get_template(), array('fieldnotes-journal', 'crolord'), true) && is_page() && is_page_template('templates/page-map.php')) return FNTM_DIR . 'templates/map-page.php';
    return $template;
}
add_filter('template_include', 'fntm_map_page_template', 20);

function fntm_get_places_data() {
    if (function_exists('crolord_request_value')) return crolord_request_value('fntm:places', 'fntm_get_places_data_uncached');
    return fntm_get_places_data_uncached();
}
function fntm_get_places_data_uncached() {
    $places = get_posts(array('post_type' => 'fntm_place', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC'));
    $related_ids = array();
    foreach ($places as $place) {
        $ids = get_post_meta($place->ID, '_fntm_related_posts', true);
        if (is_array($ids)) foreach ($ids as $id) {
            $id = absint($id);
            if ($id) $related_ids[$id] = $id;
        }
    }
    $related_ids = array_values($related_ids);
    if ($related_ids) _prime_post_caches($related_ids, true, true);
    $thumbnail_ids = array();
    foreach (array_merge(wp_list_pluck($places, 'ID'), $related_ids) as $post_id) {
        $thumbnail_id = get_post_thumbnail_id($post_id);
        if ($thumbnail_id) $thumbnail_ids[] = $thumbnail_id;
    }
    if ($thumbnail_ids) _prime_post_caches(array_unique($thumbnail_ids), false, true);
    $data = array();
    foreach ($places as $place) {
        if ($place->post_password !== '') continue;
        $lat = get_post_meta($place->ID, '_fntm_lat', true);
        $lng = get_post_meta($place->ID, '_fntm_lng', true);
        if ($lat === '' || $lng === '' || !is_numeric($lat) || !is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) continue;
        $ids = get_post_meta($place->ID, '_fntm_related_posts', true);
        $ids = is_array($ids) ? array_map('absint', $ids) : array();
        $stories = array();
        $story_ids = array();
        foreach ($ids as $id) {
            $story = get_post($id);
            if (!$story || $story->post_type !== 'post' || $story->post_status !== 'publish' || $story->post_password !== '') continue;
            $story_ids[] = $id;
            $stories[] = array('title' => get_the_title($id), 'url' => esc_url_raw(get_permalink($id)));
        }
        $preview = get_post_meta($place->ID, '_fntm_preview', true);
        if (!$preview && has_post_thumbnail($place->ID)) $preview = get_the_post_thumbnail_url($place->ID, 'medium');
        if (!$preview && !empty($story_ids)) {
            $preview = get_the_post_thumbnail_url($story_ids[0], 'medium');
            if (!$preview && function_exists('fieldnotes_card_demo_image')) $preview = fieldnotes_card_demo_image($story_ids[0]);
            elseif (!$preview && function_exists('fieldnotes_demo_image')) $preview = fieldnotes_demo_image($story_ids[0]);
        }
        $boundary=get_post_meta($place->ID, '_fntm_city_boundary', true);
        if(!is_array($boundary)||($boundary['coordinates_key']??'')!==hash('sha256',$lat.'|'.$lng))$boundary=array();
        $data[] = array(
            'id' => (int) $place->ID, 'lat' => (float) $lat, 'lng' => (float) $lng,
            'title' => get_the_title($place->ID), 'country' => (string) get_post_meta($place->ID, '_fntm_country', true),
            'countryCode' => (string) get_post_meta($place->ID, '_fntm_country_code', true),
            'year' => (string) get_post_meta($place->ID, '_fntm_year', true),
            'preview' => $preview ? esc_url_raw($preview) : '',
            'storyIds' => $story_ids,
            'stories' => $stories, 'gray' => empty($stories),
            'description' => wp_strip_all_tags(get_the_excerpt($place->ID)),
            'boundary' => fntm_city_geometry($boundary['geometry']??null),
        );
    }
    return $data;
}

function fntm_map_icon($name) {
    $paths = array(
        'search' => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4.5 4.5"/>',
        'map' => '<path d="m3 6 6-3 6 3 6-3v15l-6 3-6-3-6 3V6Z"/><path d="M9 3v15M15 6v15"/>',
        'list' => '<path d="M9 6h12M9 12h12M9 18h12"/><circle cx="3.5" cy="6" r=".5"/><circle cx="3.5" cy="12" r=".5"/><circle cx="3.5" cy="18" r=".5"/>',
        'reset' => '<path d="M3 10a9 9 0 1 1 2 8M3 4v6h6"/>',
        'info' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 10.5v6M12 7.5h.01"/>',
    );
    return '<svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">' . ($paths[$name] ?? '') . '</svg>';
}

function fntm_map_shortcode($atts = array()) {
    $atts = shortcode_atts(array('height' => '', 'zoom' => '', 'cluster' => 'true', 'filter' => 'true', 'heading_level' => '2'), $atts, 'fieldnotes_travel_map');
    $settings = fntm_settings();
    $height = absint($atts['height']) ?: (int) $settings['map_height'];
    $height = max(360, min(1000, $height));
    $zoom = absint($atts['zoom']) ?: (int) $settings['zoom'];
    wp_enqueue_style('fntm-front');
    wp_enqueue_script('fntm-front');
    $id = wp_unique_id('fntm-map-');
    $points = fntm_get_places_data();
    $countries = array(); $stories = array();
    foreach ($points as $point) {
        $country = $point['countryCode'] ?: $point['country'];
        if ($country !== '') $countries[strtoupper($country)] = true;
        foreach ($point['stories'] as $story) $stories[$story['url']] = true;
    }
    $has_boundaries = (bool) array_filter($points, function ($point) { return !empty($point['boundary']); });
    $heading = $atts['heading_level'] === '1' ? 'h1' : 'h2';
    $map_settings = array('center' => array((float) $settings['center_lat'], (float) $settings['center_lng']), 'zoom' => $zoom, 'cluster' => strtolower($atts['cluster']) !== 'false', 'fitBounds' => $settings['fit_bounds'] === '1');
    ob_start(); ?>
    <section class="fntm-map-wrap" data-view="map" data-crolord-seo-description="<?php echo esc_attr(sprintf(__('%1$d 处旅行足迹，覆盖 %2$d 个国家与地区；%3$d 篇旅行笔记，记录城市漫步与沿途见闻。', 'crolord-map'), count($points), count($countries), count($stories))); ?>" style="--fntm-height:<?php echo esc_attr($height); ?>px" aria-labelledby="<?php echo esc_attr($id . '-heading'); ?>">
        <<?php echo $heading; ?> id="<?php echo esc_attr($id . '-heading'); ?>" class="fntm-sr-only"><?php esc_html_e('旅行足迹', 'crolord-map'); ?></<?php echo $heading; ?>>
        <div class="fntm-map-toolbar" data-nosnippet>
            <dl class="fntm-map-stats"><div><dt><?php esc_html_e('处地点', 'crolord-map'); ?></dt><dd><?php echo esc_html(str_pad((string) count($points), 2, '0', STR_PAD_LEFT)); ?></dd></div><div><dt><?php esc_html_e('个国家 / 地区', 'crolord-map'); ?></dt><dd><?php echo esc_html(str_pad((string) count($countries), 2, '0', STR_PAD_LEFT)); ?></dd></div><div><dt><?php esc_html_e('篇旅行笔记', 'crolord-map'); ?></dt><dd><?php echo esc_html(str_pad((string) count($stories), 2, '0', STR_PAD_LEFT)); ?></dd></div></dl>
            <label class="fntm-place-search"><span class="fntm-sr-only"><?php esc_html_e('搜索已记录的地点和游记', 'crolord-map'); ?></span><?php echo fntm_map_icon('search'); ?><input type="search" class="fntm-search" placeholder="<?php esc_attr_e('寻找一座城市，一段记忆', 'crolord-map'); ?>" autocomplete="off"></label>
            <div class="fntm-view-toggle"><button type="button" data-map-view="map" aria-pressed="true"><?php echo fntm_map_icon('map'); ?><?php esc_html_e('地图', 'crolord-map'); ?></button></div>
        </div>
        <div class="fntm-map-layout">
            <button class="fntm-index-toggle" type="button" aria-controls="<?php echo esc_attr($id . '-index'); ?>" aria-expanded="true" aria-label="<?php esc_attr_e('收起足迹索引', 'crolord-map'); ?>" title="<?php esc_attr_e('收起足迹索引', 'crolord-map'); ?>" hidden><svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m14 6-6 6 6 6"/></svg><span><?php esc_html_e('足迹', 'crolord-map'); ?></span></button>
            <aside id="<?php echo esc_attr($id . '-index'); ?>" class="fntm-map-places" aria-label="<?php esc_attr_e('旅行地点索引', 'crolord-map'); ?>"><div class="fntm-index-heading"><span><?php esc_html_e('足迹索引', 'crolord-map'); ?></span><span class="fntm-map-count" role="status" aria-live="polite"></span></div><div class="fntm-place-list"></div></aside>
            <div id="<?php echo esc_attr($id); ?>" class="fntm-map-pane" aria-label="<?php esc_attr_e('交互式旅行足迹地图', 'crolord-map'); ?>"><div class="fntm-map"></div><button type="button" class="fntm-map-reset" aria-label="<?php esc_attr_e('显示当前筛选的全部地点', 'crolord-map'); ?>" title="<?php esc_attr_e('查看全部地点', 'crolord-map'); ?>"><?php echo fntm_map_icon('reset'); ?></button><div class="fntm-map-status" role="status" hidden><span class="fntm-map-status-text"></span><button type="button" class="fntm-tile-retry"><?php esc_html_e('重新加载', 'crolord-map'); ?></button><button type="button" class="fntm-browse-places"><?php esc_html_e('浏览地点', 'crolord-map'); ?></button></div></div>
        </div>
        <script class="fntm-map-data" type="application/json"><?php echo wp_json_encode(array('places' => $points, 'settings' => $map_settings), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?></script>
        <div class="fntm-map-legend" aria-label="地图图例"><span><i class="fntm-legend-visited" aria-hidden="true"></i>到访区域</span><span><i class="fntm-legend-unvisited" aria-hidden="true"></i>尚未到访</span><span class="fntm-region-count" role="status"></span><button class="fntm-detail-toggle" type="button" aria-pressed="false">详细底图</button></div>
        <div class="fntm-map-footer">
            <p class="fntm-map-credit"><?php esc_html_e('点击一枚坐标，重新翻开那时的笔记。', 'crolord-map'); ?></p>
            <div class="fntm-map-attribution">
                <span data-map-detail-credit hidden></span>
                <a data-map-osm-credit href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer"<?php echo $has_boundaries ? '' : ' hidden'; ?>>© OpenStreetMap</a>
                <details class="fntm-map-sources"><summary aria-label="<?php esc_attr_e('地图数据来源', 'crolord-map'); ?>" title="<?php esc_attr_e('地图数据来源', 'crolord-map'); ?>"><?php echo fntm_map_icon('info'); ?></summary><div><p><?php esc_html_e('本地世界轮廓', 'crolord-map'); ?> · <a href="https://www.naturalearthdata.com/" target="_blank" rel="noopener noreferrer">Natural Earth</a></p><?php if ($has_boundaries) : ?><p><?php esc_html_e('城市边界', 'crolord-map'); ?> · © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a></p><?php endif; ?></div></details>
            </div>
        </div>

        <noscript><p><?php esc_html_e('交互地图需要启用 JavaScript。也可以直接阅读这些旅行笔记：', 'crolord-map'); ?></p><ul><?php foreach ($points as $point) : foreach ($point['stories'] as $story) : ?><li><a href="<?php echo esc_url($story['url']); ?>"><?php echo esc_html($story['title']); ?></a></li><?php endforeach; endforeach; ?></ul></noscript>
    </section>
    <?php return ob_get_clean();
}
add_shortcode('fieldnotes_travel_map', 'fntm_map_shortcode');

function fntm_country_flag($code) {
    $code = strtoupper(preg_replace('/[^A-Z]/', '', (string) $code));
    if (strlen($code) !== 2) return '';
    return html_entity_decode('&#' . (127397 + ord($code[0])) . ';&#' . (127397 + ord($code[1])) . ';', ENT_COMPAT, 'UTF-8');
}
function fntm_countries_shortcode() {
    $places = fntm_get_places_data();
    $countries = array();
    foreach ($places as $place) {
        $key = $place['countryCode'] ? strtoupper($place['countryCode']) : $place['country'];
        if ($key === '') continue;
        if (!isset($countries[$key])) $countries[$key] = array('name' => $place['country'] ?: $key, 'code' => $place['countryCode'], 'count' => 0);
        $countries[$key]['count']++;
    }
    if (!$countries) return '';
    $html = '<ul class="fntm-country-list">';
    foreach ($countries as $country) $html .= '<li><span class="fntm-flag">' . esc_html(fntm_country_flag($country['code'])) . '</span> ' . esc_html($country['name']) . ' <span>' . absint($country['count']) . '</span></li>';
    return $html . '</ul>';
}
add_shortcode('fieldnotes_travel_countries', 'fntm_countries_shortcode');

function fntm_related_place_ids($post_id) {
    static $cache=array();$post_id=absint($post_id);if(isset($cache[$post_id]))return $cache[$post_id];
    $ids = get_post_meta($post_id, '_fntm_places', true);
    $ids = is_array($ids) ? array_map('absint', $ids) : array();
    $linked = get_posts(array(
        'post_type' => 'fntm_place', 'post_status' => 'publish',
        'numberposts' => -1, 'fields' => 'ids', 'meta_key' => '_fntm_related_posts',
        'meta_compare' => 'LIKE', 'meta_value' => 'i:' . $post_id . ';',
    ));
    return $cache[$post_id]=array_values(array_unique(array_merge($ids, array_map('absint', $linked))));
}
function fntm_related_places_content($content) {
    if (!is_singular('post') || !in_the_loop() || !is_main_query() || post_password_required()) return $content;
    $ids=fntm_related_place_ids(get_the_ID());
    if (!$ids) return $content;
    if (function_exists('_prime_post_caches')) _prime_post_caches($ids, false, true);
    $html = '<section class="fntm-related-places"><h2>' . esc_html__('相关地点', 'crolord-map') . '</h2><ul>';
    foreach ($ids as $id) {
        $place = get_post($id);
        if (!$place || $place->post_type !== 'fntm_place' || $place->post_status !== 'publish' || $place->post_password !== '') continue;
        $lat = get_post_meta($id, '_fntm_lat', true); $lng = get_post_meta($id, '_fntm_lng', true);
        $country = get_post_meta($id, '_fntm_country', true); $code = get_post_meta($id, '_fntm_country_code', true);
        $html .= '<li><span>' . esc_html(fntm_country_flag($code)) . '</span> <strong>' . esc_html(get_the_title($id)) . '</strong>';
        if ($country) $html .= ' <span>' . esc_html($country) . '</span>';
        if ($lat !== '' && $lng !== '') $html .= ' <a href="' . esc_url(fntm_wayfarer_place_url($id)) . '">' . esc_html__('查看地图', 'crolord-map') . '</a>';
        $html .= '</li>';
    }
    return $content . $html . '</ul></section>';
}
add_filter('the_content', 'fntm_related_places_content', 30);
