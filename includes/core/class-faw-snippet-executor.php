<?php
if (! defined('ABSPATH')) {
    exit;
}


require_once FAW_SNIPPET_PATH . 'includes/core/class-faw-active-list-builder.php';
require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-database-manager.php';


final class Faw_Snippet_Executor
{
    /**
     * Reusable execution callbacks.
     *
     * @var array<string, Closure>
     */
    private static array $callbacks = [];

    /**
     * Cache shortcode slug-to-ID lookups for this request.
     *
     * @var array<string, int|null>
     */
    private static array $snippet_ids = [];


    /**
     * Execute all active global PHP snippets in order.
     */
    public static function execute_active_php(): void
    {
        $active_list = self::get_active_list();

        if ($active_list === null) {
            return;
        }

        $snippet_ids = $active_list['php'] ?? [];

        if ($snippet_ids === []) {
            return;
        }

        // Retrieve all slugs in one database query.
        $snippets = Faw_Snippet_Repository::get_snippet_slugs(
            $snippet_ids,
            Faw_Snippet_Types::PHP
        );

        if (is_wp_error($snippets)) {
            error_log(
                '[FAW Snippet] ' . $snippets->get_error_message()
            );

            return;
        }

        /*
         * Iterate through the original active list.
         *
         * The database lookup does not determine execution order.
         */
        foreach ($snippet_ids as $snippet_id) {

            $snippet_id = (int) $snippet_id;

            if (! isset($snippets[$snippet_id])) {
                continue;
            }

            $slug = $snippets[$snippet_id];

            $callback = self::get_callback(
                $snippet_id,
                $slug,
                Faw_Snippet_Types::PHP
            );

            if ($callback !== null) {
                echo $callback();
            }
        }
    }


    /**
     * Render an active embedded PHP snippet by slug.
     *
     * Called by the shortcode integration.
     */
    public static function render_embed(string $slug): string
    {
        $slug = sanitize_title($slug);

        if ($slug === '') {
            return '';
        }

        $active_list = self::get_active_list();

        if ($active_list === null) {
            return '';
        }

        // Resolve the shortcode slug to its database ID.
        $snippet_id = Faw_Snippet_Repository::get_snippet_id_by_slug(
            $slug,
            Faw_Snippet_Types::EMBED_PHP
        );

        if ($snippet_id === null) {
            return '';
        }

        // Active List Builder stores IDs, not slugs.
        if (! in_array(
            $snippet_id,
            $active_list['embed_php'] ?? [],
            true
        )) {
            return '';
        }

        $callback = self::get_callback(
            $snippet_id,
            $slug,
            Faw_Snippet_Types::EMBED_PHP
        );

        return $callback !== null ? $callback() : '';
    }


    /**
     * Retrieve the active list and handle build errors.
     */
    private static function get_active_list(): ?array
    {
        $active_list = Faw_Active_List_Builder::build();

        if (is_wp_error($active_list)) {
            error_log(
                '[FAW Snippet] ' . $active_list->get_error_message()
            );

            return null;
        }

        return is_array($active_list) ? $active_list : null;
    }


    /**
     * Get an existing callback or create a new one.
     */
    private static function get_callback(
        int $snippet_id,
        string $slug,
        int $type
    ): ?Closure {

        $callback_key = $type . ':' . $snippet_id;

        if (isset(self::$callbacks[$callback_key])) {
            return self::$callbacks[$callback_key];
        }

        $file = Faw_File_Manager::give_snippet_file_path(
            $slug,
            $type
        );

        if (! is_string($file) || $file === '') {
            return null;
        }

        self::$callbacks[$callback_key] = static function () use (
            $file,
            $snippet_id,
            $slug
        ): string {
            return self::execute_file(
                $file,
                $snippet_id,
                $slug
            );
        };

        return self::$callbacks[$callback_key];
    }


    /**
     * Execute a PHP file and capture its output.
     */
    private static function execute_file(
        string $file,
        int $snippet_id,
        string $slug
    ): string {

        if (! is_file($file) || ! is_readable($file)) {
            return '';
        }

        $buffer_level = ob_get_level();

        ob_start();

        try {
            include $file;
        } catch (\Throwable $error) {

            // Clean all buffers opened during snippet execution.
            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }

            error_log(sprintf(
                '[FAW Snippet] Snippet #%d ("%s") failed: %s',
                $snippet_id,
                $slug,
                $error->getMessage()
            ));

            return '';
        }

        // Flush nested buffers into our own buffer.
        while (ob_get_level() > $buffer_level + 1) {
            ob_end_flush();
        }

        if (ob_get_level() !== $buffer_level + 1) {
            return '';
        }

        $output = ob_get_clean();

        return $output === false ? '' : $output;
    }
}
