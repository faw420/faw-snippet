<?php
if (!defined('ABSPATH')) {
    exit;
}


require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-snippet-repository.php';


class Faw_Snippet_API
{
    public static function init(): void
    {
        add_action('rest_api_init', [self::class, 'register_routes']);
    }

    public static function register_routes(): void
    {
        register_rest_route('faw-snippet/v1', '/snippets', [
            'methods' => 'GET',
            'callback' => [self::class, 'get_snippets'],
            'permission_callback' => function () {
                return current_user_can('manage_options');
            },
        ]);
    }

    public static function get_snippets(WP_REST_Request $request)
    {
        $snippets = Faw_Snippet_Repository::get_all();

        return rest_ensure_response($snippets);
    }
}
