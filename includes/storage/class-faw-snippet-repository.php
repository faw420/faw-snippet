<?php
if (! defined('ABSPATH')) {
    exit;
}

/**
 * Database repository for individual snippet records.
 *
 * Owns the wp_faw_snippets table and snippet-specific lookups. Shared SQL,
 * JSON, transaction, and execution-cache utilities are delegated to
 * Faw_Database_Manager. Component membership is only cleaned up when a
 * snippet is deleted; membership management itself belongs to
 * Faw_Component_Repository.
 */
class Faw_Snippet_Repository
{
    /**
     * Request-level cache for slug-to-ID lookups.
     *
     * @var array<string, int|null>
     */
    private static array $snippet_id_cache = [];


    /* ---------------------------------------------------------------------
     * Create, read, update, and delete
     * ------------------------------------------------------------------ */

    /**
     * Create a snippet record.
     *
     * @return int|WP_Error Inserted snippet ID, or an error.
     */
    public static function database_insert_snippet(
        string $name,
        string $slug,
        int $type = Faw_Snippet_Types::PHP,
        int $enabled = 1,
        ?array $conditions = null
    ): int|WP_Error {
        $name = sanitize_text_field($name);
        $slug = sanitize_title($slug);

        if ($name === '' || $slug === '') {
            return new WP_Error(
                'faw_invalid_snippet_fields',
                'A snippet name and valid slug are required.'
            );
        }

        if (Faw_Snippet_Types::get_type_string($type) === null) {
            return new WP_Error(
                'faw_invalid_snippet_type',
                'Invalid snippet type.'
            );
        }

        if (! in_array($enabled, [0, 1], true)) {
            return new WP_Error(
                'faw_invalid_snippet_enabled',
                'The enabled value must be 0 or 1.'
            );
        }

        $conditions_json = Faw_Database_Manager::encode_json($conditions);

        if (is_wp_error($conditions_json)) {
            return $conditions_json;
        }

        $now = current_time('mysql');

        $snippet_id = Faw_Database_Manager::insert(
            Faw_Database_Schema::get_table_name(),
            [
                'name'       => $name,
                'slug'       => $slug,
                'type'       => $type,
                'enabled'    => $enabled,
                'conditions' => $conditions_json,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            ['%s', '%s', '%d', '%d', '%s', '%s', '%s'],
            'faw_snippet_insert_failed',
            'Could not create the snippet. The slug may already be in use.'
        );

        if (is_wp_error($snippet_id)) {
            return $snippet_id;
        }

        self::invalidate_after_write();

        return $snippet_id;
    }


    /**
     * Get a paginated, filterable list of snippets.
     *
     * Supported arguments: page, per_page, search, type, enabled.
     *
     * @return array|WP_Error
     */
    public static function database_get_all_snippets(array $args = []): array|WP_Error
    {
        global $wpdb;

        $table = Faw_Database_Schema::get_table_name();
        $page = max(1, absint($args['page'] ?? 1));
        $per_page = min(100, max(1, absint($args['per_page'] ?? 20)));
        $offset = ($page - 1) * $per_page;

        $where = [];
        $values = [];

        if (isset($args['search']) && trim((string) $args['search']) !== '') {
            $search = sanitize_text_field((string) $args['search']);
            $like = '%' . $wpdb->esc_like($search) . '%';

            $where[] = '(name LIKE %s OR slug LIKE %s)';
            $values[] = $like;
            $values[] = $like;
        }

        if (array_key_exists('type', $args)) {
            $type = filter_var($args['type'], FILTER_VALIDATE_INT);

            if (
                $type === false ||
                Faw_Snippet_Types::get_type_string((int) $type) === null
            ) {
                return new WP_Error(
                    'faw_invalid_snippet_type',
                    'Invalid snippet type filter.'
                );
            }

            $where[] = 'type = %d';
            $values[] = (int) $type;
        }

        if (array_key_exists('enabled', $args)) {
            $enabled = Faw_Database_Manager::normalize_enabled($args['enabled']);

            if ($enabled === null) {
                return new WP_Error(
                    'faw_invalid_snippet_enabled',
                    'The enabled filter must be true, false, 1, or 0.'
                );
            }

            $where[] = 'enabled = %d';
            $values[] = $enabled;
        }

        $where_sql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

        $count_query = "SELECT COUNT(*) FROM `{$table}`{$where_sql}";

        if ($values !== []) {
            $count_query = $wpdb->prepare($count_query, $values);
        }

        $total = Faw_Database_Manager::get_var(
            $count_query,
            'faw_snippets_count_failed',
            'Could not count snippets.'
        );

        if (is_wp_error($total)) {
            return $total;
        }

        $query = "SELECT
                    id,
                    name,
                    slug,
                    type,
                    enabled,
                    conditions,
                    created_at,
                    updated_at
                  FROM `{$table}`{$where_sql}
                  ORDER BY id DESC
                  LIMIT %d OFFSET %d";

        $query = $wpdb->prepare(
            $query,
            array_merge($values, [$per_page, $offset])
        );

        $rows = Faw_Database_Manager::get_results(
            $query,
            'faw_snippets_query_failed',
            'Could not retrieve snippets.'
        );

        if (is_wp_error($rows)) {
            return $rows;
        }

        $items = [];

        foreach ($rows as $row) {
            $items[] = self::format_snippet_row($row);
        }

        $total = (int) $total;

        return [
            'items'       => $items,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $per_page,
            'total_pages' => (int) ceil($total / $per_page),
        ];
    }


    /**
     * Get one snippet by ID.
     *
     * @return array|null|WP_Error Null means the snippet does not exist.
     */
    public static function database_get_snippet(int $snippet_id): array|null|WP_Error
    {
        $snippet_id = absint($snippet_id);

        if ($snippet_id === 0) {
            return new WP_Error(
                'faw_invalid_snippet_id',
                'Invalid snippet ID.'
            );
        }

        $table = Faw_Database_Schema::get_table_name();
        $row = Faw_Database_Manager::get_row(
            $GLOBALS['wpdb']->prepare(
                "SELECT
                    id,
                    name,
                    slug,
                    type,
                    enabled,
                    conditions,
                    created_at,
                    updated_at
                 FROM `{$table}`
                 WHERE id = %d
                 LIMIT 1",
                $snippet_id
            ),
            'faw_snippet_query_failed',
            'Could not retrieve the snippet.'
        );

        if (is_wp_error($row) || $row === null) {
            return $row;
        }

        return self::format_snippet_row($row);
    }


    /**
     * Update snippet metadata. Only supplied fields are changed.
     *
     * Supported fields: name, enabled, conditions. Slug and type are
     * intentionally immutable because they affect source-file lookup.
     */
    public static function database_update_snippet(
        int $snippet_id,
        array $data
    ): bool|WP_Error {
        $snippet_id = absint($snippet_id);

        if ($snippet_id === 0) {
            return new WP_Error(
                'faw_invalid_snippet_id',
                'Invalid snippet ID.'
            );
        }

        if ($data === []) {
            return new WP_Error(
                'faw_empty_snippet_update',
                'No snippet fields were supplied for update.'
            );
        }

        $allowed_fields = ['name', 'enabled', 'conditions'];

        if (array_diff(array_keys($data), $allowed_fields) !== []) {
            return new WP_Error(
                'faw_invalid_snippet_fields',
                'One or more snippet fields cannot be updated.'
            );
        }

        $existing = self::database_get_snippet($snippet_id);

        if (is_wp_error($existing)) {
            return $existing;
        }

        if ($existing === null) {
            return new WP_Error(
                'faw_snippet_not_found',
                'Snippet does not exist.'
            );
        }

        $update = [];
        $formats = [];

        if (array_key_exists('name', $data)) {
            $name = sanitize_text_field((string) $data['name']);

            if ($name === '') {
                return new WP_Error(
                    'faw_invalid_snippet_name',
                    'Snippet name cannot be empty.'
                );
            }

            $update['name'] = $name;
            $formats[] = '%s';
        }

        if (array_key_exists('enabled', $data)) {
            $enabled = Faw_Database_Manager::normalize_enabled($data['enabled']);

            if ($enabled === null) {
                return new WP_Error(
                    'faw_invalid_snippet_enabled',
                    'The enabled value must be true, false, 1, or 0.'
                );
            }

            $update['enabled'] = $enabled;
            $formats[] = '%d';
        }

        if (array_key_exists('conditions', $data)) {
            if ($data['conditions'] !== null && ! is_array($data['conditions'])) {
                return new WP_Error(
                    'faw_invalid_snippet_conditions',
                    'Snippet conditions must be an array or null.'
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

        $updated = Faw_Database_Manager::update(
            Faw_Database_Schema::get_table_name(),
            $update,
            ['id' => $snippet_id],
            $formats,
            ['%d'],
            'faw_snippet_update_failed',
            'Could not update the snippet.'
        );

        if (is_wp_error($updated)) {
            return $updated;
        }

        self::invalidate_after_write();

        return true;
    }


    /**
     * Delete a snippet record and its component-membership rows.
     *
     * Component membership cleanup is delegated to Faw_Component_Repository,
     * which owns the relationship table. Source files are not deleted.
     */
    public static function database_delete_snippet(int $snippet_id): bool|WP_Error
    {
        $snippet_id = absint($snippet_id);

        if ($snippet_id === 0) {
            return new WP_Error(
                'faw_invalid_snippet_id',
                'Invalid snippet ID.'
            );
        }

        if (! Faw_Database_Manager::begin_transaction()) {
            return new WP_Error(
                'faw_snippet_delete_transaction_failed',
                'Could not start the delete operation.'
            );
        }

        $snippets_table = Faw_Database_Schema::get_table_name();
        $wpdb = $GLOBALS['wpdb'];

        // Lock the snippet row so another request cannot delete it concurrently.
        $exists = Faw_Database_Manager::get_var(
            $wpdb->prepare(
                "SELECT id
                 FROM `{$snippets_table}`
                 WHERE id = %d
                 LIMIT 1
                 FOR UPDATE",
                $snippet_id
            ),
            'faw_snippet_lookup_failed',
            'Could not verify the snippet.'
        );

        if (is_wp_error($exists)) {
            Faw_Database_Manager::rollback_transaction();
            return $exists;
        }

        if ($exists === null) {
            Faw_Database_Manager::rollback_transaction();
            return new WP_Error(
                'faw_snippet_not_found',
                'Snippet does not exist.'
            );
        }

        $deleted_memberships = Faw_Component_Repository::database_remove_all_snippet_memberships(
            $snippet_id
        );

        if (is_wp_error($deleted_memberships)) {
            Faw_Database_Manager::rollback_transaction();
            return $deleted_memberships;
        }

        $deleted_snippet = Faw_Database_Manager::delete(
            $snippets_table,
            ['id' => $snippet_id],
            ['%d'],
            'faw_snippet_delete_failed',
            'Could not delete the snippet.'
        );

        if (is_wp_error($deleted_snippet) || $deleted_snippet !== 1) {
            Faw_Database_Manager::rollback_transaction();

            return is_wp_error($deleted_snippet)
                ? $deleted_snippet
                : new WP_Error(
                    'faw_snippet_delete_failed',
                    'Could not delete the snippet.'
                );
        }

        if (! Faw_Database_Manager::commit_transaction()) {
            return new WP_Error(
                'faw_snippet_delete_commit_failed',
                'Could not complete the delete operation.'
            );
        }

        self::invalidate_after_write();

        return true;
    }


    /* ---------------------------------------------------------------------
     * Snippet lookups used by execution and activation
     * ------------------------------------------------------------------ */

    /**
     * Retrieve snippet slugs for multiple IDs in one query.
     *
     * @return array<int, string>|WP_Error Map of snippet ID to slug.
     */
    public static function get_snippet_slugs(array $snippet_ids, int $type): array|WP_Error
    {
        global $wpdb;

        if (Faw_Snippet_Types::get_type_string($type) === null) {
            return new WP_Error(
                'faw_invalid_snippet_type',
                'Invalid snippet type.'
            );
        }

        $snippet_ids = Faw_Database_Manager::normalize_ids($snippet_ids);

        if ($snippet_ids === []) {
            return [];
        }

        $table = Faw_Database_Schema::get_table_name();
        $placeholders = Faw_Database_Manager::make_placeholders(count($snippet_ids));
        $query = $wpdb->prepare(
            "SELECT id, slug
             FROM `{$table}`
             WHERE type = %d AND id IN ({$placeholders})",
            array_merge([$type], $snippet_ids)
        );

        $rows = Faw_Database_Manager::get_results(
            $query,
            'faw_snippet_lookup_failed',
            'Could not retrieve snippet slugs.'
        );

        if (is_wp_error($rows)) {
            return $rows;
        }

        $slugs = [];

        foreach ($rows as $row) {
            $slugs[(int) $row['id']] = (string) $row['slug'];
        }

        return $slugs;
    }


    /**
     * Get a snippet ID from its slug and type.
     *
     * Both found and not-found results are cached for the current request.
     * Database errors are logged and returned as null to preserve the existing
     * nullable return contract used by snippet execution code.
     */
    public static function get_snippet_id_by_slug(string $slug, int $type): ?int
    {
        global $wpdb;

        $slug = sanitize_title($slug);

        if ($slug === '' || Faw_Snippet_Types::get_type_string($type) === null) {
            return null;
        }

        $cache_key = $type . ':' . $slug;

        if (array_key_exists($cache_key, self::$snippet_id_cache)) {
            return self::$snippet_id_cache[$cache_key];
        }

        $table = Faw_Database_Schema::get_table_name();
        $snippet_id = Faw_Database_Manager::get_var(
            $wpdb->prepare(
                "SELECT id
                 FROM `{$table}`
                 WHERE slug = %s AND type = %d
                 LIMIT 1",
                $slug,
                $type
            ),
            'faw_snippet_id_lookup_failed',
            'Could not resolve snippet ID from its slug.'
        );

        if (is_wp_error($snippet_id)) {
            error_log('[FAW Snippet] Could not resolve snippet ID for slug: ' . $slug);
            return null;
        }

        self::$snippet_id_cache[$cache_key] = $snippet_id === null
            ? null
            : (int) $snippet_id;

        return self::$snippet_id_cache[$cache_key];
    }


    /**
     * Retrieve decoded conditions for a set of snippet IDs.
     *
     * @return array<int, array|null|false>|WP_Error
     *         null means no conditions; false means invalid stored JSON.
     */
    public static function get_conditions_by_ids(array $snippet_ids): array|WP_Error
    {
        global $wpdb;

        $snippet_ids = Faw_Database_Manager::normalize_ids($snippet_ids);

        if ($snippet_ids === []) {
            return [];
        }

        $table = Faw_Database_Schema::get_table_name();
        $placeholders = Faw_Database_Manager::make_placeholders(count($snippet_ids));
        $query = $wpdb->prepare(
            "SELECT id, conditions
             FROM `{$table}`
             WHERE id IN ({$placeholders})",
            $snippet_ids
        );

        $rows = Faw_Database_Manager::get_results(
            $query,
            'faw_snippet_conditions_query_failed',
            'Could not retrieve snippet conditions.'
        );

        if (is_wp_error($rows)) {
            return $rows;
        }

        $conditions = [];

        foreach ($rows as $row) {
            $conditions[(int) $row['id']] = Faw_Database_Manager::decode_json(
                $row['conditions']
            );
        }

        foreach ($snippet_ids as $id) {
            if (! array_key_exists($id, $conditions)) {
                return new WP_Error(
                    'faw_missing_snippet_record',
                    sprintf('Could not find snippet %d.', $id)
                );
            }
        }

        return $conditions;
    }


    /** Clear the request-level slug-to-ID cache. */
    public static function reset_cache(): void
    {
        self::$snippet_id_cache = [];
    }


    /* ---------------------------------------------------------------------
     * Private helpers
     * ------------------------------------------------------------------ */

    /** Format database values for API responses. */
    private static function format_snippet_row(array $row): array
    {
        return [
            'id'         => (int) $row['id'],
            'name'       => (string) $row['name'],
            'slug'       => (string) $row['slug'],
            'type'       => (int) $row['type'],
            'enabled'    => (bool) $row['enabled'],
            'conditions' => Faw_Database_Manager::decode_json($row['conditions']),
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ];
    }


    /** Invalidate snippet lookup and shared execution caches after a write. */
    private static function invalidate_after_write(): void
    {
        self::reset_cache();
        Faw_Database_Manager::invalidate_execution_caches();
    }
}
