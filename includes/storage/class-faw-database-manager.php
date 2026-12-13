<?php
if (! defined('ABSPATH')) {
    exit;
}


class Faw_Database_Manager
{
    private const POSITION_STEP = 1000;


    public static function database_insert_snippet(
        string $name,
        string $slug,
        int $type = 1,
        int $enabled = 1,
        ?array $conditions = null
    ): int|false {

        global $wpdb;

        $conditions_json = null;

        if ($conditions !== null) {
            $conditions_json = wp_json_encode($conditions);

            if ($conditions_json === false) {
                return false;
            }
        }

        $now = current_time('mysql');

        $data = [
            'name'       => $name,
            'slug'       => $slug,
            'type'       => $type,
            'enabled'    => $enabled,
            'conditions' => $conditions_json,
            'created_at' => $now,
            'updated_at' => $now,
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


    /**
     * Insert a component.
     *
     * If no position is provided, append it after
     * the component with the highest position.
     */
    public static function database_insert_component(
        string $name,
        string $slug,
        int $enabled = 1,
        ?array $conditions = null,
        ?int $position = null
    ): int|false {

        global $wpdb;

        $conditions_json = null;

        if ($conditions !== null) {
            $conditions_json = wp_json_encode($conditions);

            if ($conditions_json === false) {
                return false;
            }
        }

        $components_table = Faw_Database_Schema::get_components_table_name();

        // Automatically append the component if no position was provided.
        if ($position === null) {

            $max_position = $wpdb->get_var(
                "SELECT MAX(position) FROM {$components_table}"
            );

            if ($wpdb->last_error !== '') {
                return false;
            }

            $position = ((int) $max_position) + self::POSITION_STEP;
        }

        if ($position < 0) {
            return false;
        }

        $now = current_time('mysql');

        $data = [
            'name'       => $name,
            'slug'       => $slug,
            'enabled'    => $enabled,
            'position'   => $position,
            'conditions' => $conditions_json,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $result = $wpdb->insert(
            $components_table,
            $data,
            [
                '%s',
                '%s',
                '%d',
                '%d',
                '%s',
                '%s',
                '%s',
            ]
        );

        if ($result === false) {
            return false;
        }

        return $wpdb->insert_id;
    }


    /**
     * Add a snippet to a component.
     *
     * If no position is provided, append it after the
     * last snippet of the same type in that component.
     */
    public static function database_add_snippet_to_component(
        int $snippet_id,
        int $component_id,
        ?int $position = null
    ): bool {

        global $wpdb;

        if ($snippet_id <= 0 || $component_id <= 0) {
            return false;
        }

        $snippets_table = Faw_Database_Schema::get_table_name();
        $components_table = Faw_Database_Schema::get_components_table_name();
        $dependencies_table = Faw_Database_Schema::get_snippet_dependencies_table_name();


        // 1. Check that the snippet exists and retrieve its type.

        $snippet_type = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT type
                 FROM {$snippets_table}
                 WHERE id = %d",
                $snippet_id
            )
        );

        if ($snippet_type === null || $wpdb->last_error !== '') {
            return false;
        }

        $snippet_type = (int) $snippet_type;

        if (Faw_Snippet_Types::get_type_string($snippet_type) === null) {
            return false;
        }


        // 2. Check that the component exists.

        $component_exists = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id
                 FROM {$components_table}
                 WHERE id = %d",
                $component_id
            )
        );

        if ($component_exists === null || $wpdb->last_error !== '') {
            return false;
        }


        // 3. Check that the snippet isn't already assigned.

        $already_assigned = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                 FROM {$dependencies_table}
                 WHERE component_id = %d
                 AND snippet_id = %d",
                $component_id,
                $snippet_id
            )
        );

        if ($wpdb->last_error !== '' || $already_assigned > 0) {
            return false;
        }


        // 4. Automatically calculate the next position if needed.

        if ($position === null) {

            $max_position = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT MAX(member.position)
                     FROM {$dependencies_table} AS member

                     INNER JOIN {$snippets_table} AS member_snippet
                         ON member_snippet.id = member.snippet_id

                     WHERE member.component_id = %d
                     AND member_snippet.type = %d",
                    $component_id,
                    $snippet_type
                )
            );

            if ($wpdb->last_error !== '') {
                return false;
            }

            $position = ((int) $max_position) + self::POSITION_STEP;
        }

        if ($position < 0) {
            return false;
        }


        // 5. Insert the component membership and position.

        $result = $wpdb->insert(
            $dependencies_table,
            [
                'component_id' => $component_id,
                'snippet_id'   => $snippet_id,
                'position'     => $position,
            ],
            [
                '%d',
                '%d',
                '%d',
            ]
        );

        return $result !== false;
    }
}
