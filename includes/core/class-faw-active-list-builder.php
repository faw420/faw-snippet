<?php

if (!defined('ABSPATH')) {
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

        if (!is_array($snippets)) {
            self::$active_list = $active_list;
            return;
        }

        foreach ($snippets as $snippet) {

            // Validate snippet data.
            if (
                !is_array($snippet) ||
                empty($snippet['slug']) ||
                !isset($snippet['type'])
            ) {
                continue;
            }

            $slug = $snippet['slug'];
            $type = (int) $snippet['type'];

            // Get the bucket name from the snippet type.
            $bucket = Faw_Snippet_Types::get_type_string($type);

            if ($bucket === null) {
                continue;
            }

            // Validate file path using snippet slug and numeric type.
            if (!Faw_File_Manager::validate_file_path($slug, $type)) {
                error_log(
                    'FAW Snippet: Invalid file path for snippet ' . $slug
                );

                continue;
            }

            // Check snippet conditions.
            $conditions = $snippet['conditions'] ?? null;

            if (!Faw_Condition_Resolver::resolve($conditions)) {
                continue;
            }

            // Add snippet to active list.
            $active_list[$bucket][] = $slug;
        }

        self::$active_list = $active_list;
    }
}
