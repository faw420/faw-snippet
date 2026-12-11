<?php
if (! defined('ABSPATH')) {
    exit;
}


require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-database-manager.php';
require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-file-manager.php';


class Faw_Snippet_Repository
{
    public static function init() {}


    public static function insert_snippet(
        string $name,
        string $slug,
        int $type = 1,
        int $enabled = 1,
        ?array $conditions = null
    ) {
        FAW_Database_Manager::database_insert_snippet(
            $name,
            $slug,
            $type,
            $enabled,
            $conditions
        );
    }

    public static function get_all_enabled(): array
    {
        global $wpdb;
        $table = Faw_Database_Schema::get_table_name();

        $rows = $wpdb->get_results(
            "SELECT slug, type, conditions
            FROM {$table}
            WHERE enabled = 1",
            ARRAY_A
        ) ?: [];

        foreach ($rows as &$row) {
            if ($row['conditions'] !== null) {
                $row['conditions'] = json_decode($row['conditions'], true);

                // Handle invalid JSON.
                if (json_last_error() !== JSON_ERROR_NONE) {
                    $row['conditions'] = null;
                }
            }
        }

        unset($row);

        return $rows;
    }

    public static function get_all(): array
    {
        global $wpdb;
        $table = Faw_Database_Schema::get_table_name();

        $rows = $wpdb->get_results(
            "SELECT *
            FROM {$table}",
            ARRAY_A
        ) ?: [];
        return $rows;
    }
}
