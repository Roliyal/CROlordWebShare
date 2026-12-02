<?php
/**
 * Plugin Name: Echoes
 * Description: Echoes 对话与 Roliyal Personal Agent。
 * Version: 1.22.49
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: issac
 * License: GPL-2.0-or-later
 * Update URI: https://github.com/Roliyal/CROlordWebShare
 * Text Domain: crolord-chatgpt
 */
if (!defined('ABSPATH')) { exit; }

$crolord_legacy_plugin = 'fieldnotes-chatgpt/fieldnotes-chatgpt.php';
$crolord_legacy_active = in_array($crolord_legacy_plugin, (array) get_option('active_plugins', array()), true);
if (is_multisite()) $crolord_legacy_active = $crolord_legacy_active || isset(((array) get_site_option('active_sitewide_plugins', array()))[$crolord_legacy_plugin]);
if ($crolord_legacy_active) {
    add_action('admin_notices', function () { echo '<div class="notice notice-info"><p>crolord：请先停用旧版 fieldnotes-chatgpt，再刷新页面。原设置与内容会继续沿用，无需删除旧数据。</p></div>'; });
    return;
}

define('FIELDNOTES_CHATGPT_VERSION', '1.22.49');
define('FIELDNOTES_CHATGPT_FILE', __FILE__);
define('FIELDNOTES_CHATGPT_DIR', plugin_dir_path(__FILE__));
define('FIELDNOTES_CHATGPT_URL', plugin_dir_url(__FILE__));

require_once FIELDNOTES_CHATGPT_DIR . 'includes/class-crolord-echoes-account.php';
require_once FIELDNOTES_CHATGPT_DIR . 'includes/class-crolord-echoes-bailian.php';
require_once FIELDNOTES_CHATGPT_DIR . 'includes/class-crolord-personal-agent.php';
require_once FIELDNOTES_CHATGPT_DIR . 'includes/class-crolord-article.php';
require_once FIELDNOTES_CHATGPT_DIR . 'includes/class-crolord-market-journal-footer.php';
require_once FIELDNOTES_CHATGPT_DIR . 'includes/class-crolord-market-red-packet.php';
require_once FIELDNOTES_CHATGPT_DIR . 'includes/class-fieldnotes-chatgpt.php';
if (isset($_GET[Crolord_Article::PREVIEW]) && !defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
Fieldnotes_ChatGPT::instance();
Crolord_Personal_Agent::register();
Crolord_Market_Journal_Footer::register();
Crolord_Market_Red_Packet::register();
add_shortcode('roliyal_diagram', array('Crolord_Article', 'diagram'));
add_shortcode('roliyal_market_journey', array('Crolord_Article', 'market_journey'));
add_filter('fieldnotes_market_trade_marks', array('Crolord_Stock_Trade', 'market_marks'), 10, 2);
add_filter('fieldnotes_market_note_thumbnail', array('Crolord_Article', 'stock_note_thumbnail'), 10, 2);
add_filter('fieldnotes_article_card_image', array('Crolord_Article', 'stock_card_cover'), 10, 4);
add_action('wp_enqueue_scripts', array('Crolord_Article', 'stock_cover_styles'));
add_filter('the_content', array('Crolord_Article', 'stock_cover'), 20);
add_filter('wp_insert_post_data', array('Crolord_Article', 'save_summary'), 10, 2);
add_filter('wp_insert_post_data', array('Crolord_Article', 'save_market_date'), 10, 2);
add_filter('wp_insert_post_data', array('Crolord_Article', 'save_market_slug'), 30, 2);
add_action('wp_after_insert_post', array('Crolord_Article', 'save_layout'), 10, 4);

register_activation_hook(__FILE__, array('Fieldnotes_ChatGPT', 'activate'));

require_once FIELDNOTES_CHATGPT_DIR.'includes/class-crolord-echoes-updater.php';
