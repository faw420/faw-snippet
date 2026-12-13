<?php
if (! defined('ABSPATH')) {
    exit;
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
        faw_console_log(Faw_Active_List_Builder::build());
        Faw_Snippet_Executor::execute_active_php();
        Faw_Asset_Manager::init();
    }
}
