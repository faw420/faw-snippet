<?php
if (! defined('ABSPATH')) {
    exit;
}


require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-file-manager.php';
require_once FAW_SNIPPET_PATH . 'includes/core/class-faw-active-list-builder.php';


class Faw_Asset_Manager
{
    /**
     * Register asset loading.
     */
    public static function init(): void
    {
        add_action(
            'wp_enqueue_scripts',
            [self::class, 'enqueue_assets']
        );
    }


    /**
     * Enqueue all active JS and CSS snippets.
     */
    public static function enqueue_assets(): void
    {
        $active_list = Faw_Active_List_Builder::build();

        if (is_wp_error($active_list)) {
            error_log(
                '[FAW Snippet] ' . $active_list->get_error_message()
            );

            return;
        }

        // Preserve the execution order from the Active List.
        self::enqueue_bucket(
            $active_list['js'] ?? [],
            Faw_Snippet_Types::JS
        );

        self::enqueue_bucket(
            $active_list['css'] ?? [],
            Faw_Snippet_Types::CSS
        );
    }


    /**
     * Resolve snippet IDs to slugs and enqueue their assets.
     *
     * @param array $snippet_ids Ordered snippet IDs.
     */
    private static function enqueue_bucket(
        array $snippet_ids,
        int $type
    ): void {

        if ($snippet_ids === []) {
            return;
        }

        // Retrieve all slugs in one database query.
        $snippets = Faw_Snippet_Repository::get_snippet_slugs(
            $snippet_ids,
            $type
        );

        if (is_wp_error($snippets)) {
            error_log(
                '[FAW Snippet] ' . $snippets->get_error_message()
            );

            return;
        }

        /*
         * Iterate through the original IDs.
         * Do not iterate through the database results because
         * their order is not guaranteed to match the execution plan.
         */
        foreach ($snippet_ids as $snippet_id) {

            $slug = $snippets[(int) $snippet_id] ?? null;

            if (! is_string($slug) || $slug === '') {
                continue;
            }

            if ($type === Faw_Snippet_Types::JS) {
                self::enqueue_js($slug);
            } elseif ($type === Faw_Snippet_Types::CSS) {
                self::enqueue_css($slug);
            }
        }
    }


    /**
     * Enqueue a JavaScript snippet.
     */
    private static function enqueue_js(string $slug): void
    {
        $file_path = Faw_File_Manager::give_snippet_file_path(
            $slug,
            Faw_Snippet_Types::JS
        );

        if (
            ! is_string($file_path) ||
            ! is_file($file_path) ||
            ! is_readable($file_path)
        ) {
            return;
        }

        $file_url = Faw_File_Manager::give_snippet_file_url(
            $slug,
            Faw_Snippet_Types::JS
        );

        if (! is_string($file_url) || $file_url === '') {
            return;
        }

        wp_enqueue_script(
            'faw-snippet-js-' . sanitize_title($slug),
            $file_url,
            [],
            (string) filemtime($file_path),
            true
        );
    }


    /**
     * Enqueue a CSS snippet.
     */
    private static function enqueue_css(string $slug): void
    {
        $file_path = Faw_File_Manager::give_snippet_file_path(
            $slug,
            Faw_Snippet_Types::CSS
        );

        if (
            ! is_string($file_path) ||
            ! is_file($file_path) ||
            ! is_readable($file_path)
        ) {
            return;
        }

        $file_url = Faw_File_Manager::give_snippet_file_url(
            $slug,
            Faw_Snippet_Types::CSS
        );

        if (! is_string($file_url) || $file_url === '') {
            return;
        }

        wp_enqueue_style(
            'faw-snippet-css-' . sanitize_title($slug),
            $file_url,
            [],
            (string) filemtime($file_path)
        );
    }
}
