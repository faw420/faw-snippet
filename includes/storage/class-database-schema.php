<?php
if (!defined('ABSPATH')) {
    exit;
}


class Faw_Snippet_Types
{
    const PHP       = 1;
    const CSS       = 2;
    const JS        = 3;
    const EMBED_PHP = 4;


    public static function get_type_string(int $type, bool $ignore_embed = false): ?string
    {
        return match ($type) {
            self::PHP       => 'php',
            self::JS        => 'js',
            self::CSS       => 'css',
            self::EMBED_PHP => $ignore_embed ? 'php' : 'embed_php',
            default         => null,
        };
    }
}


class Faw_Database_Schema
{
    const TABLE_NAME = 'faw_snippets';

    const COMPONENTS_TABLE_NAME = 'faw_components';

    const SNIPPET_DEPENDENCIES_TABLE_NAME = 'faw_snippet_dependencies';


    public static function get_table_name(): string
    {
        global $wpdb;

        return $wpdb->prefix . self::TABLE_NAME;
    }


    public static function get_components_table_name(): string
    {
        global $wpdb;

        return $wpdb->prefix . self::COMPONENTS_TABLE_NAME;
    }


    public static function get_snippet_dependencies_table_name(): string
    {
        global $wpdb;

        return $wpdb->prefix . self::SNIPPET_DEPENDENCIES_TABLE_NAME;
    }


    public static function setup_database_table(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();

        $snippets_table = self::get_table_name();
        $components_table = self::get_components_table_name();
        $dependencies_table = self::get_snippet_dependencies_table_name();


        // Drop previous tables before recreating the schema.
        $tables_to_drop = [
            $wpdb->prefix . 'faw_snippet_dependencies',
            $wpdb->prefix . 'faw_component_dependencies',
            $wpdb->prefix . 'faw_component_snippets',
            $wpdb->prefix . 'faw_components',
            $wpdb->prefix . 'faw_snippets',
        ];

        foreach ($tables_to_drop as $table) {
            $wpdb->query("DROP TABLE IF EXISTS {$table}");
        }


        // Snippets table.
        $sql_snippets = "CREATE TABLE $snippets_table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(255) NOT NULL,
            slug varchar(191) NOT NULL,
            type tinyint(3) unsigned NOT NULL,
            enabled tinyint(1) NOT NULL DEFAULT 1,
            conditions longtext NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug),
            KEY enabled (enabled),
            KEY type (type)
        ) $charset_collate;";


        // Components table.
        $sql_components = "CREATE TABLE $components_table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(255) NOT NULL,
            slug varchar(191) NOT NULL,
            enabled tinyint(1) NOT NULL DEFAULT 1,
            position bigint(20) unsigned NOT NULL DEFAULT 0,
            conditions longtext NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug),
            KEY enabled (enabled),
            KEY position (position)
        ) $charset_collate;";


        // Component membership and snippet ordering table.
        $sql_dependencies = "CREATE TABLE $dependencies_table (
            component_id bigint(20) unsigned NOT NULL,
            snippet_id bigint(20) unsigned NOT NULL,
            position bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (component_id, snippet_id),
            KEY snippet_id (snippet_id),
            KEY component_position (component_id, position)
        ) $charset_collate;";


        // Create the tables.
        dbDelta($sql_snippets);
        dbDelta($sql_components);
        dbDelta($sql_dependencies);
    }
}
