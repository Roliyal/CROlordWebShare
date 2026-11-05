<?php
/**
 * Plugin Name: Roliyal MCP
 * Description: 连接 Echoes 与你的创作空间。
 * Version: 1.2.1
 * Author: issac
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * Text Domain: roliyal-mcp
 */
defined('ABSPATH') || exit;
define('ROLIYAL_MCP_VERSION', '1.2.1');
// Public pages need the route hooks, not the management and tool implementations.
// Keep an explicit map: callers may use PHP's case-insensitive class names.
spl_autoload_register(function ($class) {
    $files = array(
        'roliyal_mcp_scopes' => 'class-scopes.php',
        'roliyal_mcp_management' => 'class-management.php',
        'roliyal_mcp_tools' => 'class-tools.php',
        'roliyal_mcp_input_error' => 'class-tools.php',
        'roliyal_mcp_tool_error' => 'class-tools.php',
        'roliyal_mcp_server' => 'class-server.php',
        'roliyal_mcp_admin' => 'class-admin.php',
    );
    $key = strtolower($class);
    if (isset($files[$key])) require_once __DIR__ . '/includes/' . $files[$key];
});
add_action('plugins_loaded', function () {
    Roliyal_MCP_Server::boot();
    if (is_admin()) { Roliyal_MCP_Admin::boot(); }
});
