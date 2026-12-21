<?php
if (!defined('ABSPATH')) {
    exit;
}


class Faw_Admin
{
    public static function init(): void
    {
        add_action('admin_menu', [self::class, 'register_menu']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_assets']);
    }

    public static function register_menu(): void
    {
        add_menu_page(
            'FAW Snippet',
            'FAW Snippet',
            'manage_options',
            'faw-snippet',
            [self::class, 'render_page'],
            'dashicons-editor-code'
        );
    }

    public static function render_page(): void
    {
        echo '<div class="wrap">';
        echo '<div id="faw-snippet-app"></div>';
        echo '</div>';
    }

    public static function enqueue_assets($hook): void
    {
        if ($hook !== 'toplevel_page_faw-snippet') {
            return;
        }

        $asset_file = FAW_SNIPPET_PATH . 'admin/build/index.asset.php';

        if (!file_exists($asset_file)) {
            return;
        }

        $asset = require $asset_file;

        wp_enqueue_script(
            'faw-snippet-admin',
            FAW_SNIPPET_URL . 'admin/build/index.js',
            $asset['dependencies'],
            $asset['version'],
            true
        );
        wp_enqueue_style(
            'faw-snippet-admin',
            plugins_url('admin/build/index.css', FAW_SNIPPET_FILE),
            array(),
            filemtime(
                plugin_dir_path(FAW_SNIPPET_FILE) . 'admin/build/index.css'
            )
        );
    }
}
