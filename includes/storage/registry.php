<?php
if (! defined('ABSPATH')) {
    exit;
}

require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-database-manager.php';


class Faw_Registry
{
    public static function init()
    {
        Faw_Database_Manager::database_insert_snippet(
            'test',
            'test',
            3,
            1,
            []
        );
        Faw_Database_Manager::database_insert_snippet(
            'php',
            'ph',
            4,
            1,
            []
        );
        Faw_Database_Manager::database_insert_component(
            "ligma",
            "gaga"
        );
        Faw_Database_Manager::database_add_snippet_to_component(1, 1);
    }
}
