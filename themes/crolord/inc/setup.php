<?php
if (!defined('ABSPATH')) exit;

function crolord_install_site() {
    $categories = array();
    foreach (fieldnotes_boughs_sections() as $slug => $section) $categories[] = array($section['name'], $slug, $section['description']);
    foreach ($categories as $cat) if (!term_exists($cat[0], 'category')) wp_insert_term($cat[0], 'category', array('slug' => $cat[1], 'description' => $cat[2]));
    $faves = array(array('Life Style','life-style'), array('Personal','personal'), array('Workspace','workspace'), array('Gear','gear'));
    foreach ($faves as $term) if (!term_exists($term[0], 'fave_kind')) wp_insert_term($term[0], 'fave_kind', array('slug' => $term[1]));
    $pages = array('about' => array('About', 'templates/page-about.php'), 'archive' => array('Markets', 'templates/page-archive.php'), 'map' => array(fieldnotes_section_heading('map'), 'templates/page-map.php'), 'categories' => array(fieldnotes_section_heading('categories'), 'templates/page-categories.php'), 'faves' => array(fieldnotes_section_heading('faves'), 'templates/page-faves.php'), 'chatgpt' => array('Echoes', 'templates/page-chatgpt.php', '[fieldnotes_chatgpt]'));
    $page_ids = array();
    foreach ($pages as $slug => $page) {
        $existing = fieldnotes_section_page($slug);
        $page_id = $existing ? $existing->ID : wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => $page[0], 'post_name' => $slug, 'post_content' => isset($page[2]) ? $page[2] : ''));
        if ($page_id && !is_wp_error($page_id)) { update_post_meta($page_id, '_wp_page_template', $page[1]); $page_ids[$slug] = $page_id; }
    }
    $locations = (array) get_theme_mod('nav_menu_locations', array());
    $menu = !empty($locations['primary']) ? wp_get_nav_menu_object(absint($locations['primary'])) : false;
    if (!$menu) $menu = wp_get_nav_menu_object('Roliyal 主导航');
    if (!$menu) $menu = wp_get_nav_menu_object('博客导航');
    if (!$menu) {
        $menu_id = wp_create_nav_menu('Roliyal 主导航');
        if (!is_wp_error($menu_id)) {
            foreach (array('about', 'archive', 'map', 'categories', 'faves', 'chatgpt') as $slug) if (!empty($page_ids[$slug])) wp_update_nav_menu_item($menu_id, 0, array('menu-item-title' => fieldnotes_section_label($slug), 'menu-item-object' => 'page', 'menu-item-object-id' => $page_ids[$slug], 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish'));
            $locations['primary'] = $menu_id; set_theme_mod('nav_menu_locations', $locations);
        }
    }
    flush_rewrite_rules();
}
