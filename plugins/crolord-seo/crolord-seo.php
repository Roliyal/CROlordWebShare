<?php
/**
 * Plugin Name: SEO
 * Description: 让站点的名称、文字与栏目，清晰地呈现在搜索中。
 * Version: 1.2.12
 * Author: issac
 * Text Domain: crolord-seo
 * Requires at least: 6.2
 * Requires PHP: 7.4
 */
if (!defined('ABSPATH')) exit;
define('CROLORD_SEO_VERSION', '1.2.12');
define('CROLORD_SEO_FILE', __FILE__);
require_once __DIR__ . '/includes/class-core.php';
require_once __DIR__ . '/includes/class-discovery.php';
require_once __DIR__ . '/includes/class-editorial.php';
spl_autoload_register(function ($class) {
    $files = array('crolord_seo_batches'=>'class-batches.php', 'crolord_seo_verification'=>'class-verification.php', 'crolord_seo_admin'=>'class-admin.php');
    $key = strtolower($class);
    if (isset($files[$key])) require_once __DIR__ . '/includes/' . $files[$key];
});
Crolord_SEO_Core::boot();
Crolord_SEO_Discovery::boot();
Crolord_SEO_Editorial::boot();
if (is_admin()) Crolord_SEO_Admin::boot();
register_activation_hook(__FILE__, array('Crolord_SEO_Core', 'activate'));
register_deactivation_hook(__FILE__, array('Crolord_SEO_Discovery', 'deactivate'));
