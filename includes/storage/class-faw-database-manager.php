<?php
if (! defined('ABSPATH')) {
    exit;
}


class Faw_Database_Manager
{

    public static function database_insert_snippet(
        string $name,
        string $slug,
        int $type = 1,
        int $enabled = 1,
        ?array $conditions = null
    ) {
        global $wpdb;
        $conditions_json = null;

        if ($conditions !== null) {
            $conditions_json = wp_json_encode($conditions);

            if ($conditions_json === false) {
                return false;
            }
        }
        $data = [
            'name'           => $name,
            'slug'           => $slug,
            'type'           => $type,
            'enabled'        => $enabled,
            'conditions'     => $conditions_json,
            'created_at'     => current_time('mysql'),
            'updated_at'     => current_time('mysql'),
        ];

        $result = $wpdb->insert(
            Faw_Database_Schema::get_table_name(),
            $data
        );

        if ($result === false) {
            return false;
        }

        return $wpdb->insert_id;
    }
}
