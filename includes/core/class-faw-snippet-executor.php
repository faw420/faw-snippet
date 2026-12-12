<?php

if (!defined('ABSPATH')) {
    exit;
}

require_once FAW_SNIPPET_PATH . 'includes/core/class-faw-active-list-builder.php';


final class Faw_Snippet_Executor
{
    private static array $callbacks = [];

    public static function render_embed(string $slug): string
    {
        $slug = sanitize_title($slug);

        if ($slug === '') {
            return '';
        }

        // Check active list.
        $active_list = Faw_Active_List_Builder::get_active_list();

        if (!in_array($slug, $active_list['embed_php'] ?? [], true)) {
            return '';
        }

        // Get or create execution callback.
        $callback = self::get_callback($slug);

        if (!is_callable($callback)) {
            return '';
        }

        // Execute snippet.
        return $callback();
    }


    /**
     * Get an existing callback or create a new one.
     */
    private static function get_callback(string $slug): ?Closure
    {
        // Reuse existing callback.
        if (array_key_exists($slug, self::$callbacks)) {
            return self::$callbacks[$slug];
        }

        $type = Faw_Snippet_Types::EMBED_PHP;

        $file = Faw_File_Manager::give_snippet_file_path($slug, $type);

        // Create and pool execution callback.
        self::$callbacks[$slug] = static function () use ($file, $slug): string {
            return self::execute_file($file, $slug);
        };

        return self::$callbacks[$slug];
    }


    /**
     * Execute PHP file and capture its output.
     */
    private static function execute_file(string $file, string $slug): string
    {
        if (!is_file($file)) {
            return '';
        }
        $buffer_level = ob_get_level();

        ob_start();
        try {
            include $file;
        } catch (\Throwable $error) {

            while (ob_get_level() > $buffer_level) {
                ob_end_clean();
            }

            error_log(sprintf(
                '[FAW Snippet] Snippet "%s" failed: %s',
                $slug,
                $error->getMessage()
            ));

            return '';
        }

        // Flush nested buffers into our buffer.
        while (ob_get_level() > $buffer_level + 1) {
            ob_end_flush();
        }

        $output = ob_get_clean();
        return $output === false ? '' : $output;
    }
}
