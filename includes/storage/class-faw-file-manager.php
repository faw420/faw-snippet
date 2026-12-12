<?php

if (!defined('ABSPATH')) {
    exit;
}

class Faw_File_Manager
{
    const SNIPPET_DIRECTORY = 'includes/faw-snippet/';

    public static function give_snippet_file_path(string $slug, int $type): string
    {
        $extension = Faw_Snippet_Types::get_type_string($type, true);

        if (!in_array($extension, ['js', 'css', 'php'], true)) {
            return '';
        }

        return FAW_SNIPPET_PATH
            . self::SNIPPET_DIRECTORY
            . $slug
            . '.'
            . $extension;
    }


    public static function give_snippet_file_url(string $slug, int $type): string
    {
        $extension = Faw_Snippet_Types::get_type_string($type, true);

        if (!in_array($extension, ['js', 'css', 'php'], true)) {
            return '';
        }

        return FAW_SNIPPET_URL
            . self::SNIPPET_DIRECTORY
            . $slug
            . '.'
            . $extension;
    }


    public static function validate_file_path(string $slug, int $type): bool
    {
        $file_path = self::give_snippet_file_path($slug, $type);

        return $file_path !== '' && is_file($file_path);
    }
}
