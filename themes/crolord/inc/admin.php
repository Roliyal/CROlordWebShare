<?php
if (!defined('ABSPATH')) exit;

function crolord_admin_workspace_screen() {
    $screen = get_current_screen();
    if (!$screen) return false;
    return strpos($screen->id, '_page_') !== false || in_array($screen->id, array(
        'edit-fntm_place', 'edit-journal_fave', 'fntm_place', 'journal_fave', 'edit-fave_kind',
    ), true);
}
function crolord_admin_classes($classes) {
    return $classes . ' crolord-admin' . (crolord_admin_workspace_screen() ? ' crolord-admin-screen' : '');
}
add_filter('admin_body_class', 'crolord_admin_classes');

function crolord_admin_assets() {
    $file = '/assets/css/admin.min.css';
    wp_enqueue_style('crolord-admin', get_template_directory_uri() . $file, array('common', 'admin-menu', 'buttons', 'forms'), FIELDNOTES_VERSION);
}
add_action('admin_enqueue_scripts', 'crolord_admin_assets', 1000);

function crolord_admin_editor_styles($settings) {
    $settings['styles'][] = array('css' => '
        .editor-styles-wrapper ::selection { background: rgba(137, 192, 253, .63); color: inherit; text-shadow: none; }
        .editor-styles-wrapper :is(input, textarea, [contenteditable="true"]):focus { outline: none; box-shadow: none; }
        .editor-styles-wrapper .block-editor-block-list__block.is-selected::after { box-shadow: none; }
    ');
    return $settings;
}
add_filter('block_editor_settings_all', 'crolord_admin_editor_styles');

/** Update the names of the installed sections once without changing their URLs. */
function crolord_update_section_names() {
    if (wp_doing_ajax() || !current_user_can('manage_options') || get_option('crolord_section_names_24103')) return;
    foreach (fieldnotes_section_labels() as $section => $label) {
        $page = fieldnotes_section_page($section);
        if (!$page || $page->post_title === $label) continue;
        if (is_wp_error(wp_update_post(array('ID' => $page->ID, 'post_title' => $label), true))) return;
    }
    $terms = array('works'=>'categories', 'cities'=>'map', 'investing'=>'archive', 'minimalism'=>'faves');
    foreach ($terms as $slug => $section) {
        $term = get_term_by('slug', $slug, 'category');
        $label = fieldnotes_section_label($section);
        if (!$term || $term->name === $label) continue;
        if (is_wp_error(wp_update_term($term->term_id, 'category', array('name' => $label, 'slug' => $term->slug)))) return;
    }
    update_option('crolord_section_names_24103', 1, false);
}
add_action('admin_init', 'crolord_update_section_names', 95);

function crolord_admin_category_list($query) {
    $args = $query->query_vars;
    if ((array) $args['taxonomy'] !== array('category') || $args['slug'] || $args['include'] || $args['name']) return;

    $screen = is_admin() && function_exists('get_current_screen') ? get_current_screen() : null;
    $menu = $screen && $screen->id === 'nav-menus';
    if (wp_doing_ajax() && current_user_can('edit_theme_options')) {
        $action = $_REQUEST['action'] ?? '';
        $menu = ($action === 'menu-quick-search' && ($_REQUEST['type'] ?? '') === 'quick-search-taxonomy-category')
            || ($action === 'menu-get-metabox' && ($_POST['item-type'] ?? '') === 'taxonomy'
                && ($_POST['item-object'] ?? '') === 'category');
    }
    $category_list = $screen && $screen->id === 'edit-category' && $args['fields'] === 'all';
    $menu_list = $menu && in_array($args['fields'], array('all', 'count'), true);
    if (!$category_list && !$menu_list) return;

    $legacy = get_term_by('slug', 'wordpress', 'category');
    if ($legacy && !$legacy->count && !get_term_children($legacy->term_id, 'category')) {
        $query->query_vars['exclude'] = array_merge(wp_parse_id_list($args['exclude']), array($legacy->term_id));
    }
}
add_action('pre_get_terms', 'crolord_admin_category_list');

/** Keep the contact asset in the site's media library. */
function crolord_save_about_contact() {
    if (!current_user_can('edit_theme_options')) wp_die(__('无权访问。', 'crolord'));
    check_admin_referer('crolord_about_contact');
    $image = isset($_POST['about_wechat_qr']) && is_scalar($_POST['about_wechat_qr']) ? absint($_POST['about_wechat_qr']) : 0;
    if ($image && !wp_attachment_is_image($image)) wp_die(__('请选择有效的图片媒体编号。', 'crolord'));
    $douyin = isset($_POST['about_douyin_url']) && is_string($_POST['about_douyin_url']) ? esc_url_raw(trim(wp_unslash($_POST['about_douyin_url'])), array('https')) : '';
    if ($douyin && !in_array(wp_parse_url($douyin, PHP_URL_HOST), array('www.douyin.com','v.douyin.com','www.iesdouyin.com'), true)) wp_die(__('请填写抖音主页的分享链接。', 'crolord'));
    set_theme_mod('fieldnotes_about_wechat_qr', $image);
    set_theme_mod('fieldnotes_about_douyin_url', $douyin);
    wp_safe_redirect(add_query_arg('contact_saved', '1', admin_url('themes.php?page=fieldnotes-boughs')));
    exit;
}
add_action('admin_post_crolord_about_contact', 'crolord_save_about_contact');

function crolord_about_admin_contact() {
    if (!current_user_can('edit_theme_options')) return;
    $image = absint(get_theme_mod('fieldnotes_about_wechat_qr', 0));
    if (isset($_GET['contact_saved'])) echo '<div class="notice notice-success inline"><p>About 联系方式已保存。</p></div>';
    echo '<section><h2>About · 微信与抖音</h2>';
    if ($image) echo wp_get_attachment_image($image, array(84, 84), false, array('alt'=>'当前微信二维码'));
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="crolord_about_contact">';
    wp_nonce_field('crolord_about_contact');
    echo '<p><label for="about-wechat-qr-media">微信二维码媒体编号</label> <input type="number" min="0" step="1" id="about-wechat-qr-media" name="about_wechat_qr" value="' . esc_attr((string) $image) . '"> <a href="' . esc_url(admin_url('upload.php')) . '">查看媒体库</a></p>';
    echo '<p><label for="about-douyin-url">抖音主页分享链接</label> <input class="regular-text" type="url" name="about_douyin_url" id="about-douyin-url" value="' . esc_attr(get_theme_mod('fieldnotes_about_douyin_url', '')) . '"></p>';
    submit_button('保存 About 联系方式', 'primary', 'submit', false);
    echo '</form></section>';
}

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
