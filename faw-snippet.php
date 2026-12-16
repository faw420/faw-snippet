<?php

/**
 * Plugin Name: FAW Snippet
 * Description: A lightweight snippet manager for executing PHP, CSS, and JavaScript snippets in WordPress.
 * Version: 1.0.0
 * Author: Arash
 * Author URI: https://madebyfaw.ir
 * Text Domain: faw-snippet
 * Domain Path: /languages
 * Requires at least: 6.6
 * Requires PHP: 8.0
 */

if (! defined('ABSPATH')) {
    exit;
}

/*
|--------------------------------------------------------------------------
| Plugin Constants
|--------------------------------------------------------------------------
*/

define('FAW_SNIPPET_VERSION', '1.0.0');
define('FAW_SNIPPET_FILE', __FILE__);
define('FAW_SNIPPET_PATH', plugin_dir_path(__FILE__));
define('FAW_SNIPPET_URL', plugin_dir_url(__FILE__));
define('FAW_SNIPPET_BASENAME', plugin_basename(__FILE__));

function faw_console_log($value)
{
    echo '<script>console.log(' . json_encode($value) . ');</script>';
}


require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-database-schema.php';
require_once FAW_SNIPPET_PATH . 'includes/storage/registry.php';
require_once FAW_SNIPPET_PATH . 'includes/core/class-faw-runtime-manager.php';
require_once FAW_SNIPPET_PATH . 'includes/admin/class-faw-admin.php';
require_once FAW_SNIPPET_PATH . 'includes/api/class-faw-snippet-api.php';
require_once FAW_SNIPPET_PATH . 'includes/integrations/class-faw-shortcode.php';


// Register activation callback.
register_activation_hook(
    FAW_SNIPPET_FILE,
    'plugin_activated'
);

function plugin_activated()
{
    Faw_Database_Schema::setup_database_table();
    Faw_Registry::init();
}


Faw_Runtime_Manager::init();
Faw_Admin::init();
Faw_Snippet_API::init();
Faw_Shortcode::init();
