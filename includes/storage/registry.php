<?php
if (! defined('ABSPATH')) {
    exit;
}


require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-database-manager.php';
require_once FAW_SNIPPET_PATH . 'includes/cache/class-faw-execution-plan-cache.php';


class Faw_Registry
{
    public static function init()
    {

        Faw_Snippet_Repository::database_insert_snippet(
            'second',
            'second',
            3,
            1,
            []
        );
        Faw_Snippet_Repository::database_insert_snippet(
            'test',
            'test',
            3,
            1,
            []
        );
        Faw_Snippet_Repository::database_insert_snippet(
            'php',
            'ph',
            4,
            0,
            []
        );
        Faw_Component_Repository::database_insert_component(
            "ligma",
            "gaga",
            1,
            []
        );
        Faw_Component_Repository::database_add_snippet_to_component(2, 1);
        Faw_Component_Repository::database_add_snippet_to_component(1, 1);
        Faw_Execution_Plan_Cache::invalidate();
    }
}
