<?php
if (! defined('ABSPATH')) {
    exit;
}

require_once FAW_SNIPPET_PATH . 'includes/storage/class-snippet-repository.php';


class Faw_Registry
{
    public static function init()
    {
        Faw_Snippet_Repository::insert_snippet(
            'test',
            'test',
            3,
            1,
            []
        );
    }
}
