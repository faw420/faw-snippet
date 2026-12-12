<?php
if (! defined('ABSPATH')) {
    exit;
}


function faw_console_log($data): void
{
    echo '<script>console.log(' . wp_json_encode($data) . ');</script>';
}


require_once FAW_SNIPPET_PATH . 'includes/core/class-faw-active-list-builder.php';
require_once FAW_SNIPPET_PATH . 'includes/core/class-faw-asset-manager.php';


class Faw_Runtime_Manager
{
    public static function init(): void
    {
        add_action('wp', [self::class, 'process_snippets']);
    }

    public static function process_snippets(): void
    {
        if (
            is_admin() ||
            wp_doing_ajax() ||
            (defined('REST_REQUEST') && REST_REQUEST)
        ) {
            return;
        }
        Faw_Active_List_Builder::get_active_list();
        Faw_Asset_Manager::init();
    }
}
