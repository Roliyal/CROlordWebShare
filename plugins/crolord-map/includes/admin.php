<?php
if (!defined('ABSPATH')) exit;

function fntm_add_admin_pages() {
    add_submenu_page('edit.php?post_type=fntm_place', __('地图设置', 'crolord-map'), __('地图设置', 'crolord-map'), 'manage_options', 'fntm-settings', 'fntm_settings_page');
    add_submenu_page('edit.php?post_type=fntm_place', __('导入与导出', 'crolord-map'), __('导入与导出', 'crolord-map'), 'manage_options', 'fntm-transfer', 'fntm_transfer_page');
}
add_action('admin_menu', 'fntm_add_admin_pages');

function fntm_register_settings() {
    register_setting('fntm_settings_group', 'fntm_settings', array('sanitize_callback' => 'fntm_sanitize_settings'));
}
add_action('admin_init', 'fntm_register_settings');
function fntm_sanitize_settings($input) {
    $input = is_array($input) ? $input : array();
    return array(
        'mapbox_token' => isset($input['mapbox_token']) ? sanitize_text_field($input['mapbox_token']) : '',
        'mapbox_style' => isset($input['mapbox_style']) ? sanitize_text_field($input['mapbox_style']) : 'mapbox/light-v11',
        'center_lat' => isset($input['center_lat']) ? (string) max(-90, min(90, (float) $input['center_lat'])) : '23',
        'center_lng' => isset($input['center_lng']) ? (string) max(-180, min(180, (float) $input['center_lng'])) : '12',
        'zoom' => isset($input['zoom']) ? (string) max(1, min(18, absint($input['zoom']))) : '2',
        'cluster_radius' => isset($input['cluster_radius']) ? (string) max(20, min(100, absint($input['cluster_radius']))) : '55',
        'map_height' => isset($input['map_height']) ? (string) max(360, min(1000, absint($input['map_height']))) : '620',
        'fit_bounds' => !empty($input['fit_bounds']) ? '1' : '',
    );
}
function fntm_settings_page() {
    if (!current_user_can('manage_options')) return;
    $s = fntm_settings(); ?>
    <div class="wrap">
        <h1><?php esc_html_e('Map', 'crolord-map'); ?></h1>
        <p><?php esc_html_e('让走过的地方，在地图上慢慢亮起。', 'crolord-map'); ?></p>
        <form action="options.php" method="post">
            <?php settings_fields('fntm_settings_group'); ?>
            <table class="form-table" role="presentation">
                <tr><th><label for="fntm-mapbox-token"><?php esc_html_e('Mapbox 公共令牌', 'crolord-map'); ?></label></th><td><input id="fntm-mapbox-token" name="fntm_settings[mapbox_token]" type="text" class="regular-text" value="<?php echo esc_attr($s['mapbox_token']); ?>" autocomplete="off"><p class="description"><?php esc_html_e('只使用受域名限制的公开令牌。不会把私有密钥存入前端。', 'crolord-map'); ?></p></td></tr>
                <tr><th><label for="fntm-mapbox-style"><?php esc_html_e('Mapbox 样式 ID', 'crolord-map'); ?></label></th><td><input id="fntm-mapbox-style" name="fntm_settings[mapbox_style]" type="text" class="regular-text" value="<?php echo esc_attr($s['mapbox_style']); ?>"></td></tr>
                <tr><th><?php esc_html_e('默认中心点', 'crolord-map'); ?></th><td><label><?php esc_html_e('纬度', 'crolord-map'); ?> <input name="fntm_settings[center_lat]" type="number" step="any" value="<?php echo esc_attr($s['center_lat']); ?>"></label> &nbsp; <label><?php esc_html_e('经度', 'crolord-map'); ?> <input name="fntm_settings[center_lng]" type="number" step="any" value="<?php echo esc_attr($s['center_lng']); ?>"></label></td></tr>
                <tr><th><label for="fntm-zoom"><?php esc_html_e('默认缩放', 'crolord-map'); ?></label></th><td><input id="fntm-zoom" name="fntm_settings[zoom]" type="number" min="1" max="18" value="<?php echo esc_attr($s['zoom']); ?>"></td></tr>
                <tr><th><label for="fntm-radius"><?php esc_html_e('标记聚合半径', 'crolord-map'); ?></label></th><td><input id="fntm-radius" name="fntm_settings[cluster_radius]" type="number" min="20" max="100" value="<?php echo esc_attr($s['cluster_radius']); ?>"> px</td></tr>
                <tr><th><label for="fntm-height"><?php esc_html_e('地图高度', 'crolord-map'); ?></label></th><td><input id="fntm-height" name="fntm_settings[map_height]" type="number" min="360" max="1000" value="<?php echo esc_attr($s['map_height']); ?>"> px</td></tr>
                <tr><th><?php esc_html_e('自适应缩放', 'crolord-map'); ?></th><td><label><input name="fntm_settings[fit_bounds]" type="checkbox" value="1" <?php checked($s['fit_bounds'], '1'); ?>> <?php esc_html_e('自动缩放以显示全部地点', 'crolord-map'); ?></label></td></tr>
            </table>
            <?php submit_button(); ?>
        </form>
        <hr><h2><?php esc_html_e('短代码', 'crolord-map'); ?></h2>
        <p><code>[fieldnotes_travel_map]</code> <?php esc_html_e('完整旅行地图；可选 height、zoom、cluster 属性。', 'crolord-map'); ?></p>
        <p><code>[fieldnotes_travel_countries]</code> <?php esc_html_e('显示有足迹的国家及地点数。', 'crolord-map'); ?></p>
    </div><?php
}

function fntm_add_metaboxes() {
    add_meta_box('fntm-place-data', __('地图地点信息', 'crolord-map'), 'fntm_place_metabox', 'fntm_place', 'normal', 'high');
    add_meta_box('fntm-post-locations', __('旅行地点（地图）', 'crolord-map'), 'fntm_post_metabox', 'post', 'side', 'default');
}
add_action('add_meta_boxes', 'fntm_add_metaboxes');

function fntm_place_metabox($post) {
    wp_nonce_field('fntm_save_place', 'fntm_place_nonce');
    $lat = get_post_meta($post->ID, '_fntm_lat', true);
    $lng = get_post_meta($post->ID, '_fntm_lng', true);
    $country = get_post_meta($post->ID, '_fntm_country', true);
    $code = get_post_meta($post->ID, '_fntm_country_code', true);
    $year = get_post_meta($post->ID, '_fntm_year', true);
    $preview = get_post_meta($post->ID, '_fntm_preview', true);
    $related = get_post_meta($post->ID, '_fntm_related_posts', true);
    $related = is_array($related) ? implode(',', array_map('absint', $related)) : '';
    ?>
    <div class="fntm-admin-fields">
        <p><label for="fntm-place-search"><strong><?php esc_html_e('搜索地点并自动填入坐标', 'crolord-map'); ?></strong></label><br><input id="fntm-place-search" class="widefat" type="search" placeholder="<?php esc_attr_e('输入城市或地点名称', 'crolord-map'); ?>"><button type="button" class="button fntm-geocode"><?php esc_html_e('搜索', 'crolord-map'); ?></button><span class="fntm-geocode-status" aria-live="polite"></span><div class="fntm-geocode-results"></div></p>
        <p><label><?php esc_html_e('纬度', 'crolord-map'); ?> <input name="fntm_lat" type="number" step="any" value="<?php echo esc_attr($lat); ?>"></label> &nbsp; <label><?php esc_html_e('经度', 'crolord-map'); ?> <input name="fntm_lng" type="number" step="any" value="<?php echo esc_attr($lng); ?>"></label></p>
        <p><label><?php esc_html_e('国家/地区', 'crolord-map'); ?> <input name="fntm_country" type="text" value="<?php echo esc_attr($country); ?>"></label> &nbsp; <label><?php esc_html_e('国家代码', 'crolord-map'); ?> <input name="fntm_country_code" type="text" maxlength="2" size="4" value="<?php echo esc_attr($code); ?>" placeholder="JP"></label> &nbsp; <label><?php esc_html_e('年份', 'crolord-map'); ?> <input name="fntm_year" type="number" min="1900" max="2100" value="<?php echo esc_attr($year); ?>" placeholder="2025"></label></p>
        <p><label><?php esc_html_e('关联文章 ID（多个用逗号分隔）', 'crolord-map'); ?><br><input class="widefat" name="fntm_related_posts" type="text" value="<?php echo esc_attr($related); ?>"></label></p>
        <p><label><?php esc_html_e('地点预览图 URL', 'crolord-map'); ?><br><input class="widefat fntm-preview-url" name="fntm_preview" type="url" value="<?php echo esc_attr($preview); ?>"></label> <button type="button" class="button fntm-media"><?php esc_html_e('选择图片', 'crolord-map'); ?></button></p>
        <p class="description"><?php esc_html_e('没有已发布关联文章的地点会显示灰色标记。也可设置特色图片作为预览图。', 'crolord-map'); ?></p>
    </div>
    <?php
}

function fntm_post_metabox($post) {
    wp_nonce_field('fntm_save_post_places', 'fntm_post_nonce');
    $ids = get_post_meta($post->ID, '_fntm_places', true);
    $ids = is_array($ids) ? array_map('absint', $ids) : array();
    $items = array();
    foreach ($ids as $id) {
        $place = get_post($id);
        if (!$place || $place->post_type !== 'fntm_place') continue;
        $items[] = array(
            'id' => $id, 'title' => get_the_title($id),
            'lat' => (float) get_post_meta($id, '_fntm_lat', true),
            'lng' => (float) get_post_meta($id, '_fntm_lng', true),
            'country' => (string) get_post_meta($id, '_fntm_country', true),
            'country_code' => (string) get_post_meta($id, '_fntm_country_code', true),
            'year' => (string) get_post_meta($id, '_fntm_year', true),
        );
    }
    ?>
    <div class="fntm-admin-fields">
        <p><?php esc_html_e('输入地点名称，通过 Mapbox 搜索坐标，再加入这篇文章。', 'crolord-map'); ?></p>
        <input id="fntm-post-place-search" class="widefat" type="search" placeholder="<?php esc_attr_e('例如：京都', 'crolord-map'); ?>">
        <button type="button" class="button fntm-geocode"><?php esc_html_e('搜索地点', 'crolord-map'); ?></button>
        <span class="fntm-geocode-status" aria-live="polite"></span>
        <div class="fntm-geocode-results"></div>
        <ul class="fntm-selected-places"></ul>
        <input type="hidden" name="fntm_post_places" value="<?php echo esc_attr(wp_json_encode($items)); ?>">
        <p class="description"><?php esc_html_e('地点会出现在旅行地图上，并自动显示在这篇游记下方。', 'crolord-map'); ?></p>
    </div>
    <?php
}

function fntm_admin_assets($hook) {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || $screen->base !== 'post' || !in_array($screen->post_type, array('post', 'fntm_place'), true)) return;
    wp_enqueue_media();
    wp_enqueue_script('fntm-admin', FNTM_URL . 'assets/admin.min.js', array(), FNTM_VERSION, true);
    wp_enqueue_style('fntm-admin', FNTM_URL . 'assets/admin.min.css', array(), FNTM_VERSION);
    $settings = fntm_settings();
    wp_localize_script('fntm-admin', 'fntmAdmin', array(
        'token' => $settings['mapbox_token'],
        'noToken' => __('请先在「旅行地点 > 地图设置」填写 Mapbox 公共令牌；也可以手动输入坐标。', 'crolord-map'),
        'searching' => __('正在搜索…', 'crolord-map'),
        'noResults' => __('没有找到结果。', 'crolord-map'),
        'searchError' => __('搜索失败，请检查令牌或稍后重试。', 'crolord-map'),
        'usePlace' => __('使用此地点', 'crolord-map'),
        'remove' => __('移除', 'crolord-map'),
    ));
}
add_action('admin_enqueue_scripts', 'fntm_admin_assets', 10, 1);

function fntm_transfer_page() {
    if (!current_user_can('manage_options')) return;
    ?>
    <div class="wrap">
        <h1><?php esc_html_e('导入与导出', 'crolord-map'); ?></h1>
        <p><?php esc_html_e('导出为 GeoJSON，可在 Google My Maps 等地图工具中继续编辑。导入支持 GeoJSON、JSON 和 KML 的点位。', 'crolord-map'); ?></p>
        <p><a class="button button-primary" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=fntm_export_geojson'), 'fntm_export_geojson')); ?>"><?php esc_html_e('导出 GeoJSON', 'crolord-map'); ?></a></p>
        <hr>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" enctype="multipart/form-data">
            <input type="hidden" name="action" value="fntm_import_places"><?php wp_nonce_field('fntm_import_places'); ?>
            <input type="file" name="fntm_import_file" accept=".json,.geojson,.kml,application/json,application/vnd.google-earth.kml+xml" required>
            <?php submit_button(__('导入地点', 'crolord-map'), 'secondary', 'submit', false); ?>
        </form>
        <p class="description"><?php esc_html_e('导入时会创建新的地点记录；请先备份现有数据。', 'crolord-map'); ?></p>
        <hr>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
            <input type="hidden" name="action" value="fntm_seed_demo">
            <?php wp_nonce_field('fntm_seed_demo'); ?>
            <?php submit_button(__('添加原创演示地点与游记', 'crolord-map'), 'secondary', 'submit', false); ?>
        </form>
    </div>
    <?php
}

function fntm_export_geojson() {
    if (!current_user_can('manage_options')) wp_die(esc_html__('权限不足。', 'crolord-map'));
    check_admin_referer('fntm_export_geojson');
    $features = array();
    foreach (fntm_get_places_data() as $p) {
        $features[] = array('type' => 'Feature', 'geometry' => array('type' => 'Point', 'coordinates' => array($p['lng'], $p['lat'])), 'properties' => array(
            'title' => $p['title'], 'country' => $p['country'], 'country_code' => $p['countryCode'], 'year' => $p['year'], 'preview' => $p['preview'],
            'description' => $p['description'], 'post_ids' => $p['storyIds'],
        ));
    }
    nocache_headers();
    header('Content-Type: application/geo+json; charset=utf-8');
    header('Content-Disposition: attachment; filename="fieldnotes-travel-map.geojson"');
    echo wp_json_encode(array('type' => 'FeatureCollection', 'features' => $features), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}
add_action('admin_post_fntm_export_geojson', 'fntm_export_geojson');

function fntm_import_features($file_path, $extension = '') {
    $ext = strtolower($extension ?: pathinfo($file_path, PATHINFO_EXTENSION));
    if ($ext === 'kml') {
        $xml_text = file_get_contents($file_path);
        if (!$xml_text || !function_exists('simplexml_load_string')) return new WP_Error('invalid_kml', __('无法读取 KML 文件。', 'crolord-map'));
        if (preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i', $xml_text)) return new WP_Error('invalid_kml', __('KML 不允许包含外部实体或文档类型声明。', 'crolord-map'));
        $previous_errors = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xml_text, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors(); libxml_use_internal_errors($previous_errors);
        if (!$xml) return new WP_Error('invalid_kml', __('KML 格式无效。', 'crolord-map'));
        $nodes = $xml->xpath('//*[local-name()="Placemark"]');
        $features = array();
        foreach ((array) $nodes as $node) {
            $names = $node->xpath('./*[local-name()="name"]');
            $name = isset($names[0]) ? (string) $names[0] : '';
            $coords = $node->xpath('.//*[local-name()="Point"]/*[local-name()="coordinates"]');
            if (!$name || empty($coords[0])) continue;
            $parts = explode(',', trim((string) $coords[0]));
            if (count($parts) < 2 || !is_numeric($parts[0]) || !is_numeric($parts[1])) continue;
            $features[] = array('type' => 'Feature', 'geometry' => array('type' => 'Point', 'coordinates' => array((float) $parts[0], (float) $parts[1])), 'properties' => array('title' => $name));
        }
        return $features;
    }
    $decoded = json_decode(file_get_contents($file_path), true);
    if (!is_array($decoded)) return new WP_Error('invalid_json', __('JSON 文件格式无效。', 'crolord-map'));
    if (isset($decoded['type']) && $decoded['type'] === 'FeatureCollection' && isset($decoded['features']) && is_array($decoded['features'])) return $decoded['features'];
    return isset($decoded[0]) && is_array($decoded[0]) ? $decoded : new WP_Error('invalid_geojson', __('未识别的 GeoJSON/JSON 格式。', 'crolord-map'));
}
function fntm_import_places() {
    if (!current_user_can('manage_options')) wp_die(esc_html__('权限不足。', 'crolord-map'));
    check_admin_referer('fntm_import_places');
    
    if (empty($_FILES['fntm_import_file']['tmp_name'])) wp_die(esc_html__('请选择导入文件。', 'crolord-map'));
    $file = $_FILES['fntm_import_file'];
    if (!is_array($file) || !is_string($file['name'] ?? null) || !is_string($file['tmp_name'] ?? null) || (int) ($file['error'] ?? -1) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) wp_die(esc_html__('上传文件无效或未完整上传。', 'crolord-map'));
    $ext = strtolower(pathinfo(sanitize_file_name($file['name']), PATHINFO_EXTENSION));
    if (!in_array($ext, array('json', 'geojson', 'kml'), true) || filesize($file['tmp_name']) > 5 * MB_IN_BYTES) wp_die(esc_html__('文件类型不支持或文件超过 5 MB。', 'crolord-map'));
    $features = fntm_import_features($file['tmp_name'], $ext);
    if (is_wp_error($features)) wp_die(esc_html($features->get_error_message()));
    if (count($features) > 5000) wp_die(esc_html__('一次最多导入 5000 个点位，请拆分文件。', 'crolord-map'));
    $created = 0;
    foreach ($features as $feature) {
        if (!is_array($feature)) continue;
        $props = isset($feature['properties']) && is_array($feature['properties']) ? $feature['properties'] : $feature;
        $geometry = isset($feature['geometry']) ? $feature['geometry'] : array();
        $coords = isset($geometry['coordinates']) && is_array($geometry['coordinates']) ? $geometry['coordinates'] : array();
        if (isset($feature['lat'], $feature['lng'])) $coords = array($feature['lng'], $feature['lat']);
        $title = isset($props['title']) ? $props['title'] : (isset($props['name']) ? $props['name'] : '');
        if (!is_string($title) || trim($title) === '' || count($coords) < 2 || !is_numeric($coords[0]) || !is_numeric($coords[1]) || !is_finite((float) $coords[0]) || !is_finite((float) $coords[1])) continue;
        if (isset($geometry['type']) && $geometry['type'] !== 'Point') continue;
        $lng = (float) $coords[0]; $lat = (float) $coords[1];
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) continue;
        $id = wp_insert_post(array('post_type' => 'fntm_place', 'post_status' => 'publish', 'post_title' => sanitize_text_field($title), 'post_content' => isset($props['description']) ? wp_kses_post($props['description']) : ''), true);
        if (is_wp_error($id)) continue;
        update_post_meta($id, '_fntm_lat', $lat); update_post_meta($id, '_fntm_lng', $lng);
        update_post_meta($id, '_fntm_country', isset($props['country']) ? sanitize_text_field($props['country']) : '');
        update_post_meta($id, '_fntm_country_code', isset($props['country_code']) ? strtoupper(substr(sanitize_text_field($props['country_code']), 0, 2)) : '');
        update_post_meta($id, '_fntm_year', isset($props['year']) ? absint($props['year']) : '');
        update_post_meta($id, '_fntm_preview', isset($props['preview']) ? esc_url_raw($props['preview']) : '');
        $post_ids = isset($props['post_ids']) && is_array($props['post_ids']) ? array_map('absint', $props['post_ids']) : array();
        $post_ids = array_values(array_filter($post_ids, function ($post_id) { return get_post_type($post_id) === 'post'; }));
        update_post_meta($id, '_fntm_related_posts', $post_ids);
        $created++;
    }
    wp_safe_redirect(add_query_arg(array('post_type' => 'fntm_place', 'page' => 'fntm-transfer', 'imported' => $created), admin_url('edit.php')));
    exit;
}
add_action('admin_post_fntm_import_places', 'fntm_import_places');

function fntm_seed_demo_places($force = false) {
    
    $existing = get_posts(array('post_type' => 'fntm_place', 'post_status' => array_values(get_post_stati()), 'numberposts' => 1, 'fields' => 'ids'));
    if ($existing && !$force) return 0;
    $demo = array(
        array('京都', 35.0116, 135.7681, '日本', 'JP', '2025', 'demo-travel-kyoto'),
        array('台北', 25.0330, 121.5654, '中国台湾', 'TW', '2025', 'demo-travel-taipei'),
        array('巴黎', 48.8566, 2.3522, '法国', 'FR', '2025', 'demo-travel-paris'),
        array('阿姆斯特丹', 52.3676, 4.9041, '荷兰', 'NL', '2025', 'demo-travel-amsterdam'),
        array('布拉格', 50.0755, 14.4378, '捷克', 'CZ', '2024', 'demo-travel-prague'),
        array('大阪', 34.6937, 135.5023, '日本', 'JP', '2024', 'demo-travel-osaka'),
        array('里斯本', 38.7223, -9.1393, '葡萄牙', 'PT', '2024', ''),
        array('哥本哈根', 55.6761, 12.5683, '丹麦', 'DK', '2023', ''),
        array('温哥华', 49.2827, -123.1207, '加拿大', 'CA', '2023', ''),
        array('罗马', 41.9028, 12.4964, '意大利', 'IT', '2022', ''),
    );
    $created = 0;
    foreach ($demo as $row) {
        $identity = md5(strtolower($row[0]) . '|' . round($row[1], 5) . '|' . round($row[2], 5));
        $match = get_posts(array('post_type' => 'fntm_place', 'post_status' => array('publish', 'draft', 'private'), 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => '_fntm_identity', 'meta_value' => $identity));
        if ($match) continue;
        $story = $row[6] ? get_page_by_path($row[6], OBJECT, 'post') : null;
        if (!$story && $row[6]) {
            $category = get_term_by('slug', 'footprint', 'category');
            $story_id = wp_insert_post(array(
                'post_type' => 'post', 'post_status' => 'publish', 'post_name' => $row[6],
                'post_title' => sprintf(__('在%s散步（演示游记）', 'crolord-map'), $row[0]),
                'post_excerpt' => sprintf(__('原创演示游记：一段关于%s街巷、日常和慢旅行的记录。', 'crolord-map'), $row[0]),
                'post_content' => '<p>' . esc_html(sprintf(__('这是一篇原创虚构的演示游记。沿着%s的街道慢慢走，观察街边小店、城市声音和天气变化；在不赶行程的间隙，记录这段旅途留下的感受。', 'crolord-map'), $row[0])) . '</p>',
                'post_category' => $category ? array((int) $category->term_id) : array(),
            ));
            if ($story_id && !is_wp_error($story_id)) $story = get_post($story_id);
        }
        $id = wp_insert_post(array('post_type' => 'fntm_place', 'post_status' => 'publish', 'post_title' => $row[0], 'post_excerpt' => sprintf(__('原创演示地点：%s。', 'crolord-map'), $row[3])));
        if (!$id || is_wp_error($id)) continue;
        update_post_meta($id, '_fntm_lat', $row[1]); update_post_meta($id, '_fntm_lng', $row[2]);
        update_post_meta($id, '_fntm_country', $row[3]); update_post_meta($id, '_fntm_country_code', $row[4]); update_post_meta($id, '_fntm_year', $row[5]);
        update_post_meta($id, '_fntm_related_posts', $story ? array((int) $story->ID) : array());
        update_post_meta($id, '_fntm_identity', $identity);
        $created++;
    }
    return $created;
}
function fntm_maybe_seed_demo() {
    if (get_option('fntm_demo_seeded') || !current_user_can('manage_options') || wp_doing_ajax()) return;
    
    if (!in_array(get_template(), array('fieldnotes-journal', 'crolord'), true)) return;
    $lock = (int) get_option('fntm_demo_seed_lock');
    if ($lock && $lock < time()) delete_option('fntm_demo_seed_lock');
    if (!add_option('fntm_demo_seed_lock', time() + 90, '', false)) return;
    try {
        
        if (get_option('fntm_demo_seeded')) return;
        $created = fntm_seed_demo_places();
        $existing = get_posts(array('post_type' => 'fntm_place', 'post_status' => array_values(get_post_stati()), 'numberposts' => 1, 'fields' => 'ids'));
        
        if ($created || $existing) update_option('fntm_demo_seeded', 1, false);
    } finally { delete_option('fntm_demo_seed_lock'); }
}
add_action('admin_init', 'fntm_maybe_seed_demo', 30);
function fntm_seed_demo_action() {
    if (!current_user_can('manage_options')) wp_die(esc_html__('权限不足。', 'crolord-map'));
    check_admin_referer('fntm_seed_demo');
    
    $count = fntm_seed_demo_places(true);
    wp_safe_redirect(add_query_arg(array('post_type' => 'fntm_place', 'page' => 'fntm-transfer', 'demo' => $count), admin_url('edit.php')));
    exit;
}
add_action('admin_post_fntm_seed_demo', 'fntm_seed_demo_action');

function fntm_maybe_notice() {
    if (!empty($_GET['imported']) && current_user_can('manage_options')) echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(__('已导入 %d 个地点。', 'crolord-map'), absint($_GET['imported']))) . '</p></div>';
    if (!empty($_GET['demo']) && current_user_can('manage_options')) echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(__('已创建 %d 个地点演示。', 'crolord-map'), absint($_GET['demo']))) . '</p></div>';
}
add_action('admin_notices', 'fntm_maybe_notice');

