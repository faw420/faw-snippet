<?php
if (! defined('ABSPATH')) {
    exit;
}


/**
 * Shared, entity-agnostic database utilities for FAW Snippet.
 *
 * This class contains generic database operations and helpers used by both
 * Faw_Snippet_Repository and Faw_Component_Repository. It deliberately does
 * not contain snippet-specific or component-specific queries or rules.
 */
class Faw_Database_Manager
{
    /* ---------------------------------------------------------------------
     * Generic read operations
     * ------------------------------------------------------------------ */

    /**
     * Run a prepared or trusted SQL query and return all rows as associative arrays.
     *
     * @return array<int, array<string, mixed>>|WP_Error
     */
    public static function get_results(
        string $query,
        string $error_code = 'faw_database_query_failed',
        string $error_message = 'Could not retrieve database records.'
    ): array|WP_Error {
        global $wpdb;

        $rows = $wpdb->get_results($query, ARRAY_A);

        if ($wpdb->last_error !== '') {
            return new WP_Error($error_code, $error_message);
        }

        return $rows ?? [];
    }


    /**
     * Run a query and return one associative row.
     *
     * A null result means that the query succeeded but found no matching row.
     *
     * @return array<string, mixed>|null|WP_Error
     */
    public static function get_row(
        string $query,
        string $error_code = 'faw_database_query_failed',
        string $error_message = 'Could not retrieve the database record.'
    ): array|null|WP_Error {
        global $wpdb;

        $row = $wpdb->get_row($query, ARRAY_A);

        if ($wpdb->last_error !== '') {
            return new WP_Error($error_code, $error_message);
        }

        return $row;
    }


    /**
     * Run a query and return its first column from the first row.
     *
     * A null result means that the query succeeded but returned no value.
     */
    public static function get_var(
        string $query,
        string $error_code = 'faw_database_query_failed',
        string $error_message = 'Could not retrieve the database value.'
    ): string|null|WP_Error {
        global $wpdb;

        $value = $wpdb->get_var($query);

        if ($wpdb->last_error !== '') {
            return new WP_Error($error_code, $error_message);
        }

        return $value;
    }


    /**
     * Run a query and return the values from its first column.
     *
     * @return array<int, mixed>|WP_Error
     */
    public static function get_col(
        string $query,
        string $error_code = 'faw_database_query_failed',
        string $error_message = 'Could not retrieve database values.'
    ): array|WP_Error {
        global $wpdb;

        $values = $wpdb->get_col($query);

        if ($wpdb->last_error !== '') {
            return new WP_Error($error_code, $error_message);
        }

        return $values ?? [];
    }


    /* ---------------------------------------------------------------------
     * Generic write operations
     * ------------------------------------------------------------------ */

    /**
     * Insert a row and return its auto-increment ID.
     *
     * Table names must come from trusted internal code, such as
     * Faw_Database_Schema. Formats follow the wpdb::insert() format syntax.
     *
     * @return int|WP_Error
     */
    public static function insert(
        string $table,
        array $data,
        ?array $formats = null,
        string $error_code = 'faw_database_insert_failed',
        string $error_message = 'Could not insert the database record.'
    ): int|WP_Error {
        global $wpdb;

        if ($table === '' || $data === []) {
            return new WP_Error($error_code, $error_message);
        }

        $inserted = $wpdb->insert($table, $data, $formats);

        if ($inserted === false) {
            return new WP_Error($error_code, $error_message);
        }

        return (int) $wpdb->insert_id;
    }


    /**
     * Update rows and return the number of affected rows.
     *
     * An empty WHERE clause is rejected to prevent accidentally updating an
     * entire table. A return value of zero is a successful query that changed
     * no rows (for example, because the supplied values were already stored).
     *
     * @return int|WP_Error
     */
    public static function update(
        string $table,
        array $data,
        array $where,
        ?array $data_formats = null,
        ?array $where_formats = null,
        string $error_code = 'faw_database_update_failed',
        string $error_message = 'Could not update the database record.'
    ): int|WP_Error {
        global $wpdb;

        if ($table === '' || $data === [] || $where === []) {
            return new WP_Error($error_code, $error_message);
        }

        $updated = $wpdb->update(
            $table,
            $data,
            $where,
            $data_formats,
            $where_formats
        );

        if ($updated === false) {
            return new WP_Error($error_code, $error_message);
        }

        return (int) $updated;
    }


    /**
     * Delete matching rows and return the number of deleted rows.
     *
     * An empty WHERE clause is rejected to prevent accidentally deleting an
     * entire table. A return value of zero is not treated as a database error.
     *
     * @return int|WP_Error
     */
    public static function delete(
        string $table,
        array $where,
        ?array $where_formats = null,
        string $error_code = 'faw_database_delete_failed',
        string $error_message = 'Could not delete the database record.'
    ): int|WP_Error {
        global $wpdb;

        if ($table === '' || $where === []) {
            return new WP_Error($error_code, $error_message);
        }

        $deleted = $wpdb->delete($table, $where, $where_formats);

        if ($deleted === false) {
            return new WP_Error($error_code, $error_message);
        }

        return (int) $deleted;
    }


    /**
     * Execute a query that does not need a result set.
     *
     * The SQL must be prepared by the caller when it contains user-controlled
     * values. The return value is the number of affected rows.
     *
     * @return int|WP_Error
     */
    public static function query(
        string $query,
        string $error_code = 'faw_database_query_failed',
        string $error_message = 'The database operation failed.'
    ): int|WP_Error {
        global $wpdb;

        if (trim($query) === '') {
            return new WP_Error($error_code, $error_message);
        }

        $result = $wpdb->query($query);

        if ($result === false) {
            return new WP_Error($error_code, $error_message);
        }

        return (int) $result;
    }


    /* ---------------------------------------------------------------------
     * Shared data helpers
     * ------------------------------------------------------------------ */

    /**
     * Normalize a list of IDs to unique positive integers while preserving order.
     *
     * @return array<int, int>
     */
    public static function normalize_ids(array $ids): array
    {
        $ids = array_map('absint', $ids);
        $ids = array_filter($ids, static fn(int $id): bool => $id > 0);

        return array_values(array_unique($ids));
    }


    /** Build the placeholder list for a prepared SQL IN() clause. */
    public static function make_placeholders(int $count): string
    {
        if ($count <= 0) {
            return '';
        }

        return implode(', ', array_fill(0, $count, '%d'));
    }


    /** Compare two ID lists as sets, ignoring their ordering. */
    public static function same_id_set(array $left, array $right): bool
    {
        $left = array_map('intval', $left);
        $right = array_map('intval', $right);

        sort($left, SORT_NUMERIC);
        sort($right, SORT_NUMERIC);

        return $left === $right;
    }


    /** Normalize common REST/API boolean representations to 0 or 1. */
    public static function normalize_enabled($value): ?int
    {
        if ($value === true || $value === 1 || $value === '1') {
            return 1;
        }

        if ($value === false || $value === 0 || $value === '0') {
            return 0;
        }

        return null;
    }


    /**
     * Encode nullable array data as JSON.
     *
     * Null remains SQL NULL. Encoding failures are returned as WP_Error so
     * repositories can stop before attempting a database write.
     */
    public static function encode_json(?array $data): string|null|WP_Error
    {
        if ($data === null) {
            return null;
        }

        $json = wp_json_encode($data);

        if ($json === false) {
            return new WP_Error(
                'faw_database_json_encode_failed',
                'The data could not be encoded as JSON.'
            );
        }

        return $json;
    }


    /**
     * Decode nullable JSON data.
     *
     * Returns null for SQL NULL and false for invalid JSON or a non-array JSON
     * value. Repositories can use this for conditions and other array data.
     *
     * @return array|null|false
     */
    public static function decode_json(?string $json): array|null|false
    {
        if ($json === null) {
            return null;
        }

        $decoded = json_decode($json, true);

        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
            return false;
        }

        return $decoded;
    }


    /* ---------------------------------------------------------------------
     * Transactions
     * ------------------------------------------------------------------ */

    /** Start a database transaction. */
    public static function begin_transaction(): bool
    {
        global $wpdb;

        return $wpdb->query('START TRANSACTION') !== false;
    }


    /** Commit the current transaction; attempt rollback if the commit fails. */
    public static function commit_transaction(): bool
    {
        global $wpdb;

        if ($wpdb->query('COMMIT') === false) {
            self::rollback_transaction();
            return false;
        }

        return true;
    }


    /** Roll back the current transaction. */
    public static function rollback_transaction(): void
    {
        global $wpdb;

        $wpdb->query('ROLLBACK');
    }


    /* ---------------------------------------------------------------------
     * Shared runtime-cache invalidation
     * ------------------------------------------------------------------ */

    /**
     * Invalidate caches derived from database records.
     *
     * Snippet-specific caches remain owned by Faw_Snippet_Repository. This
     * method only invalidates the shared execution plan and active list, which
     * can be affected by changes to either snippets or components.
     */
    public static function invalidate_execution_caches(): void
    {
        if (
            class_exists('Faw_Execution_Plan_Cache') &&
            method_exists('Faw_Execution_Plan_Cache', 'invalidate')
        ) {
            Faw_Execution_Plan_Cache::invalidate();
        }

        if (
            class_exists('Faw_Active_List_Builder') &&
            method_exists('Faw_Active_List_Builder', 'reset')
        ) {
            Faw_Active_List_Builder::reset();
        }
    }
}
