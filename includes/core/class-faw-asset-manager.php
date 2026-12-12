<?php

if (!defined('ABSPATH')) {
    exit;
}

require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-file-manager.php';
require_once FAW_SNIPPET_PATH . 'includes/core/class-faw-active-list-builder.php';


class Faw_Asset_Manager
{
    public static function init(): void
    {
        add_action('wp_enqueue_scripts', [self::class, 'enqueue_assets']);
    }


    public static function enqueue_assets(): void
    {
        $active_list = Faw_Active_List_Builder::get_active_list();

        // Enqueue JavaScript snippets.
        if (!empty($active_list['js']) && is_array($active_list['js'])) {
            foreach ($active_list['js'] as $slug) {
                self::enqueue_js($slug);
            }
        }

        // Enqueue CSS snippets.
        if (!empty($active_list['css']) && is_array($active_list['css'])) {
            foreach ($active_list['css'] as $slug) {
                self::enqueue_css($slug);
            }
        }
    }


    private static function enqueue_js(string $slug): void
    {
        $file_path = Faw_File_Manager::give_snippet_file_path(
            $slug,
            Faw_Snippet_Types::JS
        );

        if (!is_file($file_path)) {
            return;
        }

        $file_url = Faw_File_Manager::give_snippet_file_url(
            $slug,
            Faw_Snippet_Types::JS
        );

        wp_enqueue_script(
            'faw-snippet-js-' . sanitize_title($slug),
            $file_url,
            [],
            filemtime($file_path),
            true
        );
    }


    private static function enqueue_css(string $slug): void
    {
        $file_path = Faw_File_Manager::give_snippet_file_path(
            $slug,
            Faw_Snippet_Types::CSS
        );

        if (!is_file($file_path)) {
            return;
        }

        $file_url = Faw_File_Manager::give_snippet_file_url(
            $slug,
            Faw_Snippet_Types::CSS
        );

        wp_enqueue_style(
            'faw-snippet-css-' . sanitize_title($slug),
            $file_url,
            [],
            filemtime($file_path)
        );
    }
}
