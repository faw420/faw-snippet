<?php

if (! defined('ABSPATH')) {
    exit;
}


class Faw_Snippet_Types
{
    const PHP  = 1;
    const CSS  = 2;
    const JS   = 3;
    const EMBED_PHP = 4;


    public static function get_type_string(int $type, bool $ignore_embed = false): ?string
    {
        return match ($type) {
            Faw_Snippet_Types::PHP       => 'php',
            Faw_Snippet_Types::JS        => 'js',
            Faw_Snippet_Types::CSS       => 'css',
            Faw_Snippet_Types::EMBED_PHP => $ignore_embed ? 'php' : 'embed_php',
            default                     => null,
        };
    }
}


class Faw_Database_Schema
{

    const TABLE_NAME = 'faw_snippets';
    const DB_VERSION = '1.0.0';


    public static function get_table_name(): string
    {
        global $wpdb;
        return $wpdb->prefix . self::TABLE_NAME;
    }

    public static function setup_database_table()
    {

        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table_name = $wpdb->prefix . self::TABLE_NAME;

        // Delete the existing table if it exists.
        $wpdb->query(
            "DROP TABLE IF EXISTS `$table_name`"
        );

        $charset_collate = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(191) NOT NULL,
            slug varchar(191) NOT NULL,
            type tinyint(1) unsigned NOT NULL DEFAULT 1,
            enabled tinyint(1) NOT NULL DEFAULT 1,
            conditions longtext NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug),
            KEY enabled (enabled),
            KEY language (type)
        ) $charset_collate;";

        dbDelta($sql);
    }
}
