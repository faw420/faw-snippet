<?php
if (! defined('ABSPATH')) {
    exit;
}


/**
 * Database repository for components and snippet-component relationships.
 *
 * Owns:
 * - wp_faw_components
 * - wp_faw_snippet_dependencies
 *
 * Individual snippet records are owned by Faw_Snippet_Repository. This class
 * only reads snippet IDs and types when it needs to validate or order a
 * component membership.
 *
 * Generic SQL, JSON, ID, transaction, and execution-cache helpers are shared
 * through Faw_Database_Manager.
 */
class Faw_Component_Repository
{
    private const POSITION_STEP = 1000;


    /* ---------------------------------------------------------------------
     * Component create, read, and update
     * ------------------------------------------------------------------ */

    /**
     * Create a component.
     *
     * If position is omitted, the component is appended after the current
     * highest position. A supplied position is a raw database position, not
     * a zero-based list index.
     *
     * @return int|WP_Error The new component ID, or an error.
     */
    public static function database_insert_component(
        string $name,
        string $slug,
        int $enabled = 1,
        ?array $conditions = null,
        ?int $position = null
    ): int|WP_Error {
        global $wpdb;

        $name = sanitize_text_field($name);
        $slug = sanitize_title($slug);

        if ($name === '' || $slug === '') {
            return new WP_Error(
                'faw_invalid_component_fields',
                'A component name and valid slug are required.'
            );
        }

        if (! in_array($enabled, [0, 1], true)) {
            return new WP_Error(
                'faw_invalid_component_enabled',
                'The enabled value must be 0 or 1.'
            );
        }

        if ($position !== null && $position < 0) {
            return new WP_Error(
                'faw_invalid_component_position',
                'Component position cannot be negative.'
            );
        }

        $conditions_json = Faw_Database_Manager::encode_json($conditions);

        if (is_wp_error($conditions_json)) {
            return $conditions_json;
        }

        $table = Faw_Database_Schema::get_components_table_name();

        if ($position === null) {
            $max_position = Faw_Database_Manager::get_var(
                "SELECT MAX(position) FROM `{$table}`",
                'faw_component_position_query_failed',
                'Could not determine the last component position.'
            );

            if (is_wp_error($max_position)) {
                return $max_position;
            }

            $position = (int) $max_position + self::POSITION_STEP;
        }

        $now = current_time('mysql');
        $component_id = Faw_Database_Manager::insert(
            $table,
            [
                'name'       => $name,
                'slug'       => $slug,
                'enabled'    => $enabled,
                'position'   => $position,
                'conditions' => $conditions_json,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%s', '%s', '%d', '%d', '%s', '%s', '%s'],
            'faw_component_insert_failed',
            'Could not create the component. Its slug may already be in use.'
        );

        if (is_wp_error($component_id)) {
            return $component_id;
        }

        self::invalidate_after_write();

        return $component_id;
    }


    /**
     * Get a paginated, filterable list of components, including member counts.
     *
     * Supported arguments: page, per_page, search, enabled.
     *
     * @return array|WP_Error
     */
    public static function database_get_all_components(array $args = []): array|WP_Error
    {
        global $wpdb;

        $components_table = Faw_Database_Schema::get_components_table_name();
        $memberships_table = Faw_Database_Schema::get_snippet_dependencies_table_name();

        $page = max(1, absint($args['page'] ?? 1));
        $per_page = min(100, max(1, absint($args['per_page'] ?? 20)));
        $offset = ($page - 1) * $per_page;

        $where = [];
        $values = [];

        if (isset($args['search']) && trim((string) $args['search']) !== '') {
            $search = sanitize_text_field((string) $args['search']);
            $like = '%' . $wpdb->esc_like($search) . '%';
            $where[] = '(c.name LIKE %s OR c.slug LIKE %s)';
            $values[] = $like;
            $values[] = $like;
        }

        if (array_key_exists('enabled', $args)) {
            $enabled = Faw_Database_Manager::normalize_enabled($args['enabled']);

            if ($enabled === null) {
                return new WP_Error(
                    'faw_invalid_component_enabled',
                    'The enabled filter must be true, false, 1, or 0.'
                );
            }

            $where[] = 'c.enabled = %d';
            $values[] = $enabled;
        }

        $where_sql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $count_query = "SELECT COUNT(*) FROM `{$components_table}` AS c{$where_sql}";

        if ($values !== []) {
            $count_query = $wpdb->prepare($count_query, $values);
        }

        $total = Faw_Database_Manager::get_var(
            $count_query,
            'faw_components_count_failed',
            'Could not count components.'
        );

        if (is_wp_error($total)) {
            return $total;
        }

        $query = "SELECT
                    c.id,
                    c.name,
                    c.slug,
                    c.enabled,
                    c.conditions,
                    c.position,
                    c.created_at,
                    c.updated_at,
                    (
                        SELECT COUNT(*)
                        FROM `{$memberships_table}` AS d
                        WHERE d.component_id = c.id
                    ) AS snippet_count
                  FROM `{$components_table}` AS c
                  {$where_sql}
                  ORDER BY c.position ASC, c.id DESC
                  LIMIT %d OFFSET %d";

        $query = $wpdb->prepare(
            $query,
            array_merge($values, [$per_page, $offset])
        );

        $rows = Faw_Database_Manager::get_results(
            $query,
            'faw_components_query_failed',
            'Could not retrieve components.'
        );

        if (is_wp_error($rows)) {
            return $rows;
        }

        return [
            'items'       => array_map([self::class, 'format_component_row'], $rows),
            'total'       => (int) $total,
            'page'        => $page,
            'per_page'    => $per_page,
            'total_pages' => (int) ceil((int) $total / $per_page),
        ];
    }


    /**
     * Get one component by ID, including its snippet count.
     *
     * @return array|null|WP_Error Null means the component does not exist.
     */
    public static function database_get_component(int $component_id): array|null|WP_Error
    {
        $component_id = absint($component_id);

        if ($component_id === 0) {
            return new WP_Error('faw_invalid_component_id', 'Invalid component ID.');
        }

        $components_table = Faw_Database_Schema::get_components_table_name();
        $memberships_table = Faw_Database_Schema::get_snippet_dependencies_table_name();

        $row = Faw_Database_Manager::get_row(
            $GLOBALS['wpdb']->prepare(
                "SELECT
                    c.id,
                    c.name,
                    c.slug,
                    c.enabled,
                    c.conditions,
                    c.position,
                    c.created_at,
                    c.updated_at,
                    (
                        SELECT COUNT(*)
                        FROM `{$memberships_table}` AS d
                        WHERE d.component_id = c.id
                    ) AS snippet_count
                 FROM `{$components_table}` AS c
                 WHERE c.id = %d
                 LIMIT 1",
                $component_id
            ),
            'faw_component_query_failed',
            'Could not retrieve the component.'
        );

        if (is_wp_error($row)) {
            return $row;
        }

        return $row === null ? null : self::format_component_row($row);
    }


    /**
     * Update component metadata. Overall component priority is changed only
     * through the move/reorder methods.
     *
     * Supported fields: name, slug, enabled, conditions.
     */
    public static function database_update_component(
        int $component_id,
        array $data
    ): bool|WP_Error {
        $component_id = absint($component_id);

        if ($component_id === 0) {
            return new WP_Error('faw_invalid_component_id', 'Invalid component ID.');
        }

        if ($data === []) {
            return new WP_Error(
                'faw_empty_component_update',
                'No component fields were supplied for update.'
            );
        }

        $allowed_fields = ['name', 'slug', 'enabled', 'conditions'];

        if (array_diff(array_keys($data), $allowed_fields) !== []) {
            return new WP_Error(
                'faw_invalid_component_fields',
                'One or more component fields cannot be updated.'
            );
        }

        $exists = self::component_exists($component_id);

        if (is_wp_error($exists)) {
            return $exists;
        }

        if (! $exists) {
            return new WP_Error('faw_component_not_found', 'Component does not exist.');
        }

        $update = [];
        $formats = [];

        if (array_key_exists('name', $data)) {
            $name = sanitize_text_field((string) $data['name']);

            if ($name === '') {
                return new WP_Error(
                    'faw_invalid_component_name',
                    'Component name cannot be empty.'
                );
            }

            $update['name'] = $name;
            $formats[] = '%s';
        }

        if (array_key_exists('slug', $data)) {
            $slug = sanitize_title((string) $data['slug']);

            if ($slug === '') {
                return new WP_Error(
                    'faw_invalid_component_slug',
                    'Component slug cannot be empty.'
                );
            }

            $update['slug'] = $slug;
            $formats[] = '%s';
        }

        if (array_key_exists('enabled', $data)) {
            $enabled = Faw_Database_Manager::normalize_enabled($data['enabled']);

            if ($enabled === null) {
                return new WP_Error(
                    'faw_invalid_component_enabled',
                    'The enabled value must be true, false, 1, or 0.'
                );
            }

            $update['enabled'] = $enabled;
            $formats[] = '%d';
        }

        if (array_key_exists('conditions', $data)) {
            if ($data['conditions'] !== null && ! is_array($data['conditions'])) {
                return new WP_Error(
                    'faw_invalid_component_conditions',
                    'Component conditions must be an array or null.'
                );
            }

            $conditions_json = Faw_Database_Manager::encode_json($data['conditions']);

            if (is_wp_error($conditions_json)) {
                return $conditions_json;
            }

            $update['conditions'] = $conditions_json;
            $formats[] = '%s';
        }

        $update['updated_at'] = current_time('mysql');
        $formats[] = '%s';

        $result = Faw_Database_Manager::update(
            Faw_Database_Schema::get_components_table_name(),
            $update,
            ['id' => $component_id],
            $formats,
            ['%d'],
            'faw_component_update_failed',
            'Could not update the component. Its slug may already be in use.'
        );

        if (is_wp_error($result)) {
            return $result;
        }

        self::invalidate_after_write();

        return true;
    }


    /* ---------------------------------------------------------------------
     * Component membership reads
     * ------------------------------------------------------------------ */

    /**
     * Get a component's snippets grouped by type and ordered within each type.
     *
     * @return array|WP_Error Keys are php, js, css, and embed_php.
     */
    public static function database_get_component_snippets(int $component_id): array|WP_Error
    {
        global $wpdb;

        $component_id = absint($component_id);

        if ($component_id === 0) {
            return new WP_Error('faw_invalid_component_id', 'Invalid component ID.');
        }

        $components_table = Faw_Database_Schema::get_components_table_name();
        $snippets_table = Faw_Database_Schema::get_table_name();
        $memberships_table = Faw_Database_Schema::get_snippet_dependencies_table_name();

        $rows = Faw_Database_Manager::get_results(
            $wpdb->prepare(
                "SELECT
                    s.id AS snippet_id,
                    s.name,
                    s.slug,
                    s.type,
                    d.position
                 FROM `{$components_table}` AS c
                 LEFT JOIN `{$memberships_table}` AS d
                    ON d.component_id = c.id
                 LEFT JOIN `{$snippets_table}` AS s
                    ON s.id = d.snippet_id
                 WHERE c.id = %d
                 ORDER BY s.type ASC, d.position ASC, d.snippet_id ASC",
                $component_id
            ),
            'faw_component_snippets_query_failed',
            'Could not retrieve component snippets.'
        );

        if (is_wp_error($rows)) {
            return $rows;
        }

        if ($rows === []) {
            return new WP_Error('faw_component_not_found', 'Component does not exist.');
        }

        $result = [
            'php'       => [],
            'js'        => [],
            'css'       => [],
            'embed_php' => [],
        ];

        foreach ($rows as $row) {
            // LEFT JOIN returns a row with a null snippet ID for an empty component.
            if ($row['snippet_id'] === null) {
                continue;
            }

            $type = Faw_Snippet_Types::get_type_string((int) $row['type']);

            if ($type === null) {
                return new WP_Error(
                    'faw_invalid_snippet_type',
                    sprintf('Snippet %d has an invalid type.', (int) $row['snippet_id'])
                );
            }

            $result[$type][] = [
                'id'       => (int) $row['snippet_id'],
                'name'     => (string) $row['name'],
                'slug'     => (string) $row['slug'],
                'position' => (int) $row['position'],
            ];
        }

        return $result;
    }


    /* ---------------------------------------------------------------------
     * Component membership writes
     * ------------------------------------------------------------------ */

    /**
     * Remove every component-membership row for a snippet being deleted.
     *
     * This is called by Faw_Snippet_Repository while its snippet-deletion
     * transaction is active. Transaction ownership and cache invalidation
     * remain with the caller.
     *
     * @return int|WP_Error Number of removed membership rows, or an error.
     */
    public static function database_remove_all_snippet_memberships(int $snippet_id): int|WP_Error
    {
        $snippet_id = absint($snippet_id);

        if ($snippet_id === 0) {
            return new WP_Error('faw_invalid_snippet_id', 'Invalid snippet ID.');
        }

        return Faw_Database_Manager::delete(
            Faw_Database_Schema::get_snippet_dependencies_table_name(),
            ['snippet_id' => $snippet_id],
            ['%d'],
            'faw_snippet_membership_delete_failed',
            'Could not remove the snippet from its components.'
        );
    }


    /**
     * Add an existing snippet to a component.
     *
     * When position is omitted, append after the last member of the same
     * snippet type. A supplied position is a raw database position.
     */
    public static function database_add_snippet_to_component(
        int $snippet_id,
        int $component_id,
        ?int $position = null
    ): bool|WP_Error {
        global $wpdb;

        $snippet_id = absint($snippet_id);
        $component_id = absint($component_id);

        if ($snippet_id === 0 || $component_id === 0) {
            return new WP_Error('faw_invalid_membership_ids', 'Invalid snippet or component ID.');
        }

        if ($position !== null && $position < 0) {
            return new WP_Error('faw_invalid_snippet_position', 'Snippet position cannot be negative.');
        }

        if (! Faw_Database_Manager::begin_transaction()) {
            return new WP_Error(
                'faw_membership_transaction_failed',
                'Could not start the membership operation.'
            );
        }

        $component_lock = self::lock_component($component_id);

        if (is_wp_error($component_lock)) {
            return self::rollback_with_error($component_lock);
        }

        // Lock the snippet row while checking its type so it cannot be deleted
        // midway through adding this membership.
        $snippet = Faw_Database_Manager::get_row(
            $wpdb->prepare(
                'SELECT id, type FROM `' . Faw_Database_Schema::get_table_name() . '` WHERE id = %d LIMIT 1 FOR UPDATE',
                $snippet_id
            ),
            'faw_membership_snippet_lookup_failed',
            'Could not retrieve the snippet.'
        );

        if (is_wp_error($snippet)) {
            return self::rollback_with_error($snippet);
        }

        if ($snippet === null) {
            return self::rollback_with_error(
                new WP_Error('faw_snippet_not_found', 'Snippet does not exist.')
            );
        }

        $type = (int) $snippet['type'];

        if (Faw_Snippet_Types::get_type_string($type) === null) {
            return self::rollback_with_error(
                new WP_Error('faw_invalid_snippet_type', 'Snippet has an invalid type.')
            );
        }

        $memberships_table = Faw_Database_Schema::get_snippet_dependencies_table_name();
        $existing_membership = Faw_Database_Manager::get_var(
            $wpdb->prepare(
                "SELECT snippet_id
                 FROM `{$memberships_table}`
                 WHERE component_id = %d AND snippet_id = %d
                 LIMIT 1",
                $component_id,
                $snippet_id
            ),
            'faw_membership_lookup_failed',
            'Could not check the existing membership.'
        );

        if (is_wp_error($existing_membership)) {
            return self::rollback_with_error($existing_membership);
        }

        if ($existing_membership !== null) {
            return self::rollback_with_error(
                new WP_Error('faw_snippet_already_in_component', 'Snippet already belongs to this component.')
            );
        }

        if ($position === null) {
            $max_position = Faw_Database_Manager::get_var(
                $wpdb->prepare(
                    "SELECT MAX(d.position)
                     FROM `{$memberships_table}` AS d
                     INNER JOIN `" . Faw_Database_Schema::get_table_name() . "` AS s
                        ON s.id = d.snippet_id
                     WHERE d.component_id = %d AND s.type = %d",
                    $component_id,
                    $type
                ),
                'faw_membership_position_query_failed',
                'Could not determine the last snippet position.'
            );

            if (is_wp_error($max_position)) {
                return self::rollback_with_error($max_position);
            }

            $position = (int) $max_position + self::POSITION_STEP;
        }

        $inserted = Faw_Database_Manager::insert(
            $memberships_table,
            [
                'component_id' => $component_id,
                'snippet_id'   => $snippet_id,
                'position'     => $position,
            ],
            ['%d', '%d', '%d'],
            'faw_membership_insert_failed',
            'Could not add the snippet to the component.'
        );

        if (is_wp_error($inserted)) {
            return self::rollback_with_error($inserted);
        }

        if (! Faw_Database_Manager::commit_transaction()) {
            return new WP_Error(
                'faw_membership_commit_failed',
                'Could not complete the membership operation.'
            );
        }

        self::invalidate_after_write();

        return true;
    }


    /** Remove membership while preserving the snippet record. */
    public static function database_remove_snippet_from_component(
        int $snippet_id,
        int $component_id
    ): bool|WP_Error {
        global $wpdb;

        $snippet_id = absint($snippet_id);
        $component_id = absint($component_id);

        if ($snippet_id === 0 || $component_id === 0) {
            return new WP_Error('faw_invalid_membership_ids', 'Invalid snippet or component ID.');
        }

        if (! Faw_Database_Manager::begin_transaction()) {
            return new WP_Error(
                'faw_membership_transaction_failed',
                'Could not start the membership operation.'
            );
        }

        $component_lock = self::lock_component($component_id);

        if (is_wp_error($component_lock)) {
            return self::rollback_with_error($component_lock);
        }

        $memberships_table = Faw_Database_Schema::get_snippet_dependencies_table_name();
        $snippets_table = Faw_Database_Schema::get_table_name();

        $type = Faw_Database_Manager::get_var(
            $wpdb->prepare(
                "SELECT s.type
                 FROM `{$memberships_table}` AS d
                 INNER JOIN `{$snippets_table}` AS s ON s.id = d.snippet_id
                 WHERE d.component_id = %d AND d.snippet_id = %d
                 LIMIT 1",
                $component_id,
                $snippet_id
            ),
            'faw_membership_lookup_failed',
            'Could not retrieve the snippet membership.'
        );

        if (is_wp_error($type)) {
            return self::rollback_with_error($type);
        }

        if ($type === null) {
            return self::rollback_with_error(
                new WP_Error('faw_snippet_not_in_component', 'Snippet does not belong to this component.')
            );
        }

        $deleted = Faw_Database_Manager::delete(
            $memberships_table,
            [
                'component_id' => $component_id,
                'snippet_id'   => $snippet_id,
            ],
            ['%d', '%d'],
            'faw_membership_delete_failed',
            'Could not remove the snippet from the component.'
        );

        if (is_wp_error($deleted)) {
            return self::rollback_with_error($deleted);
        }

        if ($deleted !== 1) {
            return self::rollback_with_error(
                new WP_Error('faw_membership_delete_failed', 'The snippet membership was not deleted.')
            );
        }

        $remaining_ids = self::get_component_snippet_ids($component_id, (int) $type);

        if (is_wp_error($remaining_ids)) {
            return self::rollback_with_error($remaining_ids);
        }

        $saved = self::save_component_snippet_order($component_id, $remaining_ids);

        if (is_wp_error($saved)) {
            return self::rollback_with_error($saved);
        }

        if (! Faw_Database_Manager::commit_transaction()) {
            return new WP_Error(
                'faw_membership_commit_failed',
                'Could not complete the membership removal.'
            );
        }

        self::invalidate_after_write();

        return true;
    }


    /**
     * Move a snippet within its component and snippet type.
     *
     * The target index is zero-based: 0 means first.
     */
    public static function database_move_snippet_in_component(
        int $snippet_id,
        int $component_id,
        int $new_index
    ): bool|WP_Error {
        global $wpdb;

        $snippet_id = absint($snippet_id);
        $component_id = absint($component_id);

        if ($snippet_id === 0 || $component_id === 0 || $new_index < 0) {
            return new WP_Error('faw_invalid_snippet_move', 'Invalid snippet ID, component ID, or target index.');
        }

        if (! Faw_Database_Manager::begin_transaction()) {
            return new WP_Error('faw_snippet_move_transaction_failed', 'Could not start the reorder operation.');
        }

        $component_lock = self::lock_component($component_id);

        if (is_wp_error($component_lock)) {
            return self::rollback_with_error($component_lock);
        }

        $memberships_table = Faw_Database_Schema::get_snippet_dependencies_table_name();
        $snippets_table = Faw_Database_Schema::get_table_name();

        $type = Faw_Database_Manager::get_var(
            $wpdb->prepare(
                "SELECT s.type
                 FROM `{$memberships_table}` AS d
                 INNER JOIN `{$snippets_table}` AS s ON s.id = d.snippet_id
                 WHERE d.component_id = %d AND d.snippet_id = %d
                 LIMIT 1",
                $component_id,
                $snippet_id
            ),
            'faw_membership_lookup_failed',
            'Could not retrieve the snippet membership.'
        );

        if (is_wp_error($type)) {
            return self::rollback_with_error($type);
        }

        if ($type === null) {
            return self::rollback_with_error(
                new WP_Error('faw_snippet_not_in_component', 'Snippet does not belong to this component.')
            );
        }

        if (Faw_Snippet_Types::get_type_string((int) $type) === null) {
            return self::rollback_with_error(
                new WP_Error('faw_invalid_snippet_type', 'Snippet has an invalid type.')
            );
        }

        $ordered_ids = self::get_component_snippet_ids($component_id, (int) $type);

        if (is_wp_error($ordered_ids)) {
            return self::rollback_with_error($ordered_ids);
        }

        $old_index = array_search($snippet_id, $ordered_ids, true);

        if ($old_index === false || $new_index >= count($ordered_ids)) {
            return self::rollback_with_error(
                new WP_Error('faw_invalid_snippet_index', 'The target index is outside the component sequence.')
            );
        }

        if ($old_index === $new_index) {
            return self::commit_or_error(
                'faw_snippet_move_commit_failed',
                'Could not complete the snippet move.'
            );
        }

        array_splice($ordered_ids, $old_index, 1);
        array_splice($ordered_ids, $new_index, 0, [$snippet_id]);

        $saved = self::save_component_snippet_order($component_id, $ordered_ids);

        if (is_wp_error($saved)) {
            return self::rollback_with_error($saved);
        }

        if (! Faw_Database_Manager::commit_transaction()) {
            return new WP_Error('faw_snippet_move_commit_failed', 'Could not complete the snippet move.');
        }

        self::invalidate_after_write();

        return true;
    }


    /**
     * Apply the complete order for one snippet type in a component.
     *
     * Every current member of that type must be supplied exactly once.
     */
    public static function database_reorder_component_snippets(
        int $component_id,
        int $type,
        array $ordered_snippet_ids
    ): bool|WP_Error {
        $component_id = absint($component_id);

        if ($component_id === 0 || Faw_Snippet_Types::get_type_string($type) === null) {
            return new WP_Error('faw_invalid_component_or_type', 'Invalid component ID or snippet type.');
        }

        $ordered_snippet_ids = array_map('absint', array_values($ordered_snippet_ids));

        if (
            in_array(0, $ordered_snippet_ids, true) ||
            count($ordered_snippet_ids) !== count(array_unique($ordered_snippet_ids))
        ) {
            return new WP_Error(
                'faw_invalid_snippet_order',
                'Snippet IDs must be positive and must not contain duplicates.'
            );
        }

        if (! Faw_Database_Manager::begin_transaction()) {
            return new WP_Error('faw_snippet_reorder_transaction_failed', 'Could not start the reorder operation.');
        }

        $component_lock = self::lock_component($component_id);

        if (is_wp_error($component_lock)) {
            return self::rollback_with_error($component_lock);
        }

        $current_ids = self::get_component_snippet_ids($component_id, $type);

        if (is_wp_error($current_ids)) {
            return self::rollback_with_error($current_ids);
        }

        if (! Faw_Database_Manager::same_id_set($current_ids, $ordered_snippet_ids)) {
            return self::rollback_with_error(
                new WP_Error(
                    'faw_incomplete_snippet_order',
                    'The supplied order must contain every current member of this type exactly once.'
                )
            );
        }

        if ($current_ids === $ordered_snippet_ids) {
            return self::commit_or_error(
                'faw_snippet_reorder_commit_failed',
                'Could not complete the snippet reorder.'
            );
        }

        $saved = self::save_component_snippet_order($component_id, $ordered_snippet_ids);

        if (is_wp_error($saved)) {
            return self::rollback_with_error($saved);
        }

        if (! Faw_Database_Manager::commit_transaction()) {
            return new WP_Error('faw_snippet_reorder_commit_failed', 'Could not complete the snippet reorder.');
        }

        self::invalidate_after_write();

        return true;
    }


    /* ---------------------------------------------------------------------
     * Component deletion and overall priority
     * ------------------------------------------------------------------ */

    /**
     * Delete a component and all membership rows belonging to it.
     * Snippet records are preserved.
     */
    public static function database_delete_component(int $component_id): bool|WP_Error
    {
        $component_id = absint($component_id);

        if ($component_id === 0) {
            return new WP_Error('faw_invalid_component_id', 'Invalid component ID.');
        }

        if (! Faw_Database_Manager::begin_transaction()) {
            return new WP_Error('faw_component_delete_transaction_failed', 'Could not start the component deletion.');
        }

        // Lock all component rows to serialize component deletion and priority changes.
        $component_ids = self::get_ordered_component_ids(true);

        if (is_wp_error($component_ids)) {
            return self::rollback_with_error($component_ids);
        }

        if (! in_array($component_id, $component_ids, true)) {
            return self::rollback_with_error(
                new WP_Error('faw_component_not_found', 'Component does not exist.')
            );
        }

        $deleted_memberships = Faw_Database_Manager::delete(
            Faw_Database_Schema::get_snippet_dependencies_table_name(),
            ['component_id' => $component_id],
            ['%d'],
            'faw_component_memberships_delete_failed',
            'Could not remove component memberships.'
        );

        if (is_wp_error($deleted_memberships)) {
            return self::rollback_with_error($deleted_memberships);
        }

        $deleted_component = Faw_Database_Manager::delete(
            Faw_Database_Schema::get_components_table_name(),
            ['id' => $component_id],
            ['%d'],
            'faw_component_delete_failed',
            'Could not delete the component.'
        );

        if (is_wp_error($deleted_component)) {
            return self::rollback_with_error($deleted_component);
        }

        if ($deleted_component !== 1) {
            return self::rollback_with_error(
                new WP_Error('faw_component_delete_failed', 'The component was not deleted.')
            );
        }

        $remaining_ids = array_values(array_filter(
            $component_ids,
            static fn(int $id): bool => $id !== $component_id
        ));

        $saved = self::save_component_order($remaining_ids);

        if (is_wp_error($saved)) {
            return self::rollback_with_error($saved);
        }

        if (! Faw_Database_Manager::commit_transaction()) {
            return new WP_Error('faw_component_delete_commit_failed', 'Could not complete component deletion.');
        }

        self::invalidate_after_write();

        return true;
    }


    /** Move a component to a new priority index; zero is highest priority. */
    public static function database_move_component(int $component_id, int $new_index): bool|WP_Error
    {
        $component_id = absint($component_id);

        if ($component_id === 0 || $new_index < 0) {
            return new WP_Error('faw_invalid_component_move', 'Invalid component ID or target index.');
        }

        if (! Faw_Database_Manager::begin_transaction()) {
            return new WP_Error('faw_component_move_transaction_failed', 'Could not start the component reorder.');
        }

        $component_ids = self::get_ordered_component_ids(true);

        if (is_wp_error($component_ids)) {
            return self::rollback_with_error($component_ids);
        }

        $old_index = array_search($component_id, $component_ids, true);

        if ($old_index === false) {
            return self::rollback_with_error(
                new WP_Error('faw_component_not_found', 'Component does not exist.')
            );
        }

        if ($new_index >= count($component_ids)) {
            return self::rollback_with_error(
                new WP_Error('faw_invalid_component_index', 'The target index is outside the component list.')
            );
        }

        if ($old_index === $new_index) {
            return self::commit_or_error(
                'faw_component_move_commit_failed',
                'Could not complete the component move.'
            );
        }

        array_splice($component_ids, $old_index, 1);
        array_splice($component_ids, $new_index, 0, [$component_id]);

        $saved = self::save_component_order($component_ids);

        if (is_wp_error($saved)) {
            return self::rollback_with_error($saved);
        }

        if (! Faw_Database_Manager::commit_transaction()) {
            return new WP_Error('faw_component_move_commit_failed', 'Could not complete the component move.');
        }

        self::invalidate_after_write();

        return true;
    }


    /**
     * Apply a complete component priority order.
     *
     * The supplied IDs must include every existing component exactly once.
     */
    public static function database_reorder_components(array $ordered_component_ids): bool|WP_Error
    {
        $ordered_component_ids = array_map('absint', array_values($ordered_component_ids));

        if (
            in_array(0, $ordered_component_ids, true) ||
            count($ordered_component_ids) !== count(array_unique($ordered_component_ids))
        ) {
            return new WP_Error(
                'faw_invalid_component_order',
                'Component IDs must be positive and must not contain duplicates.'
            );
        }

        if (! Faw_Database_Manager::begin_transaction()) {
            return new WP_Error('faw_component_reorder_transaction_failed', 'Could not start the component reorder.');
        }

        $current_ids = self::get_ordered_component_ids(true);

        if (is_wp_error($current_ids)) {
            return self::rollback_with_error($current_ids);
        }

        if (! Faw_Database_Manager::same_id_set($current_ids, $ordered_component_ids)) {
            return self::rollback_with_error(
                new WP_Error(
                    'faw_incomplete_component_order',
                    'The supplied order must contain every existing component exactly once.'
                )
            );
        }

        if ($current_ids === $ordered_component_ids) {
            return self::commit_or_error(
                'faw_component_reorder_commit_failed',
                'Could not complete the component reorder.'
            );
        }

        $saved = self::save_component_order($ordered_component_ids);

        if (is_wp_error($saved)) {
            return self::rollback_with_error($saved);
        }

        if (! Faw_Database_Manager::commit_transaction()) {
            return new WP_Error('faw_component_reorder_commit_failed', 'Could not complete the component reorder.');
        }

        self::invalidate_after_write();

        return true;
    }


    /* ---------------------------------------------------------------------
     * Component activation conditions
     * ------------------------------------------------------------------ */

    /**
     * Retrieve decoded conditions for component IDs.
     *
     * Snippet conditions are owned by Faw_Snippet_Repository.
     *
     * @return array<int, array|null|false>|WP_Error
     */
    public static function get_component_conditions_by_ids(array $component_ids): array|WP_Error
    {
        $component_ids = Faw_Database_Manager::normalize_ids($component_ids);

        if ($component_ids === []) {
            return [];
        }

        $table = Faw_Database_Schema::get_components_table_name();
        $placeholders = Faw_Database_Manager::make_placeholders(count($component_ids));
        $query = $GLOBALS['wpdb']->prepare(
            "SELECT id, conditions
             FROM `{$table}`
             WHERE id IN ({$placeholders})",
            $component_ids
        );

        $rows = Faw_Database_Manager::get_results(
            $query,
            'faw_component_conditions_query_failed',
            'Could not retrieve component conditions.'
        );

        if (is_wp_error($rows)) {
            return $rows;
        }

        $conditions = [];

        foreach ($rows as $row) {
            $conditions[(int) $row['id']] = Faw_Database_Manager::decode_json($row['conditions']);
        }

        foreach ($component_ids as $id) {
            if (! array_key_exists($id, $conditions)) {
                return new WP_Error(
                    'faw_missing_component_record',
                    sprintf('Could not find component %d.', $id)
                );
            }
        }

        return $conditions;
    }


    /* ---------------------------------------------------------------------
     * Private component helpers
     * ------------------------------------------------------------------ */

    /** Format database values for API responses. */
    private static function format_component_row(array $row): array
    {
        return [
            'id'            => (int) $row['id'],
            'name'          => (string) $row['name'],
            'slug'          => (string) $row['slug'],
            'enabled'       => (bool) $row['enabled'],
            'conditions'    => Faw_Database_Manager::decode_json($row['conditions']),
            'position'      => (int) $row['position'],
            'snippet_count' => (int) $row['snippet_count'],
            'created_at'    => $row['created_at'],
            'updated_at'    => $row['updated_at'],
        ];
    }


    /** Check whether a component exists. */
    private static function component_exists(int $component_id): bool|WP_Error
    {
        $table = Faw_Database_Schema::get_components_table_name();
        $id = Faw_Database_Manager::get_var(
            $GLOBALS['wpdb']->prepare(
                "SELECT id FROM `{$table}` WHERE id = %d LIMIT 1",
                $component_id
            ),
            'faw_component_lookup_failed',
            'Could not check whether the component exists.'
        );

        if (is_wp_error($id)) {
            return $id;
        }

        return $id !== null;
    }


    /** Lock an existing component row inside an active transaction. */
    private static function lock_component(int $component_id): bool|WP_Error
    {
        $table = Faw_Database_Schema::get_components_table_name();
        $id = Faw_Database_Manager::get_var(
            $GLOBALS['wpdb']->prepare(
                "SELECT id FROM `{$table}` WHERE id = %d LIMIT 1 FOR UPDATE",
                $component_id
            ),
            'faw_component_lock_failed',
            'Could not lock the component.'
        );

        if (is_wp_error($id)) {
            return $id;
        }

        if ($id === null) {
            return new WP_Error('faw_component_not_found', 'Component does not exist.');
        }

        return true;
    }


    /** Retrieve snippet IDs for one component and snippet type in display order. */
    private static function get_component_snippet_ids(
        int $component_id,
        int $type
    ): array|WP_Error {
        $snippets_table = Faw_Database_Schema::get_table_name();
        $memberships_table = Faw_Database_Schema::get_snippet_dependencies_table_name();

        $ids = Faw_Database_Manager::get_col(
            $GLOBALS['wpdb']->prepare(
                "SELECT d.snippet_id
                 FROM `{$memberships_table}` AS d
                 INNER JOIN `{$snippets_table}` AS s ON s.id = d.snippet_id
                 WHERE d.component_id = %d AND s.type = %d
                 ORDER BY d.position ASC, d.snippet_id ASC
                 FOR UPDATE",
                $component_id,
                $type
            ),
            'faw_component_snippet_order_query_failed',
            'Could not retrieve the component snippet order.'
        );

        if (is_wp_error($ids)) {
            return $ids;
        }

        return array_map('intval', $ids);
    }


    /** Save one component's snippet order using spaced position values. */
    private static function save_component_snippet_order(
        int $component_id,
        array $ordered_snippet_ids
    ): bool|WP_Error {
        $table = Faw_Database_Schema::get_snippet_dependencies_table_name();

        foreach ($ordered_snippet_ids as $index => $snippet_id) {
            $updated = Faw_Database_Manager::update(
                $table,
                ['position' => ($index + 1) * self::POSITION_STEP],
                [
                    'component_id' => $component_id,
                    'snippet_id'   => (int) $snippet_id,
                ],
                ['%d'],
                ['%d', '%d'],
                'faw_component_snippet_position_update_failed',
                'Could not save the component snippet order.'
            );

            if (is_wp_error($updated)) {
                return $updated;
            }
        }

        return true;
    }


    /** Get all component IDs in priority order, optionally locking their rows. */
    private static function get_ordered_component_ids(bool $for_update = false): array|WP_Error
    {
        $table = Faw_Database_Schema::get_components_table_name();
        $query = "SELECT id FROM `{$table}` ORDER BY position ASC, id DESC";

        if ($for_update) {
            $query .= ' FOR UPDATE';
        }

        $ids = Faw_Database_Manager::get_col(
            $query,
            'faw_component_order_query_failed',
            'Could not retrieve the component priority order.'
        );

        if (is_wp_error($ids)) {
            return $ids;
        }

        return array_map('intval', $ids);
    }


    /** Save overall component priority using spaced position values. */
    private static function save_component_order(array $ordered_component_ids): bool|WP_Error
    {
        $table = Faw_Database_Schema::get_components_table_name();
        $now = current_time('mysql');

        foreach ($ordered_component_ids as $index => $component_id) {
            $updated = Faw_Database_Manager::update(
                $table,
                [
                    'position'   => ($index + 1) * self::POSITION_STEP,
                    'updated_at' => $now,
                ],
                ['id' => (int) $component_id],
                ['%d', '%s'],
                ['%d'],
                'faw_component_position_update_failed',
                'Could not save the component priority order.'
            );

            if (is_wp_error($updated)) {
                return $updated;
            }
        }

        return true;
    }


    /** Commit an active transaction and return a descriptive error on failure. */
    private static function commit_or_error(string $error_code, string $message): bool|WP_Error
    {
        if (! Faw_Database_Manager::commit_transaction()) {
            return new WP_Error($error_code, $message);
        }

        return true;
    }


    /** Roll back an active transaction and return the error that caused it. */
    private static function rollback_with_error(WP_Error $error): WP_Error
    {
        Faw_Database_Manager::rollback_transaction();

        return $error;
    }


    /** Invalidate execution caches after a component or membership change. */
    private static function invalidate_after_write(): void
    {
        Faw_Database_Manager::invalidate_execution_caches();
    }
}
