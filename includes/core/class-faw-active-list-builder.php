<?php

if (! defined('ABSPATH')) {
    exit;
}

require_once FAW_SNIPPET_PATH . 'includes/condition/class-faw-condition-resolver.php';
require_once FAW_SNIPPET_PATH . 'includes/storage/registry.php';
require_once FAW_SNIPPET_PATH . 'includes/storage/class-snippet-repository.php';
require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-file-manager.php';


class Faw_Active_List_Builder
{
    public static $active_list = null;


    /**
     * Get the current active snippet list.
     */
    public static function get_active_list(): array
    {
        if (self::$active_list === null) {
            self::build_active_list();
        }

        return self::$active_list;
    }


    /**
     * Build the active snippet list for the current request.
     */
    public static function build_active_list(): void
    {
        $active_list = [
            'php'       => [],
            'js'        => [],
            'css'       => [],
            'embed_php' => [],
        ];

        $snippets = Faw_Snippet_Repository::get_all_enabled();
        if (! is_array($snippets)) {
            self::$active_list = $active_list;
            return;
        }

        foreach ($snippets as $snippet) {

            // Validate snippet data.
            if (
                ! is_array($snippet) ||
                empty($snippet['slug'])
            ) {
                continue;
            }

            $slug = $snippet['slug'];

            // Validate file path.
            if (! Faw_File_Manager::validate_file_path($slug)) {
                error_log(
                    'FAW Snippet: Invalid file path for snippet ' . $slug
                );

                continue;
            }

            // Decode stored conditions.
            $conditions = $snippet['conditions'] ?? null;

            // Check whether conditions match the current page.
            if (! Faw_Condition_Resolver::resolve($conditions)) {
                continue;
            }

            // Determine destination bucket.
            $bucket = self::get_bucket((int) $snippet['type']);

            if ($bucket === null) {
                continue;
            }

            // Add snippet to active list.
            $active_list[$bucket][] = [
                'slug'       => $slug,
            ];
        }

        self::$active_list = $active_list;
    }


    /**
     * Get the active list bucket for a snippet type.
     */
    private static function get_bucket(int $type): ?string
    {
        return match ($type) {
            Faw_Snippet_Types::PHP       => 'php',
            Faw_Snippet_Types::JS        => 'js',
            Faw_Snippet_Types::CSS       => 'css',
            Faw_Snippet_Types::EMBED_PHP => 'embed_php',
            default                     => null,
        };
    }
}
