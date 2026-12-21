<?php
if (! defined('ABSPATH')) {
    exit;
}

/* -------------------------------------------------------------------------
 * Load data-layer dependencies.
 * ---------------------------------------------------------------------- */

require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-database-manager.php';
require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-component-repository.php';
require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-snippet-repository.php';
require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-file-manager.php';

/* -------------------------------------------------------------------------
 * Load API layers.
 * ---------------------------------------------------------------------- */

require_once FAW_SNIPPET_PATH . 'includes/api/class-faw-snippet-api-utils.php';
require_once FAW_SNIPPET_PATH . 'includes/api/class-faw-snippet-api-snippets.php';
require_once FAW_SNIPPET_PATH . 'includes/api/class-faw-snippet-api-components.php';

/**
 * API bootstrap and route registration.
 *
 * This class only wires routes to the relevant endpoint controller. Snippet
 * callbacks live in Faw_Snippet_API_Snippets, component callbacks live in
 * Faw_Snippet_API_Components, and shared REST helpers live in
 * Faw_Snippet_API_Utils.
 */
class Faw_Snippet_API
{
    private const REST_NAMESPACE = 'faw-snippet/v1';

    /** Register REST routes with WordPress. */
    public static function init(): void
    {
        add_action('rest_api_init', [self::class, 'register_routes']);
    }

    /** Register all FAW Snippet routes. */
    public static function register_routes(): void
    {
        self::register_snippet_routes();
        self::register_component_routes();
    }

    /** Register snippet CRUD and source routes. */
    private static function register_snippet_routes(): void
    {
        register_rest_route(
            self::REST_NAMESPACE,
            '/snippets',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [Faw_Snippet_API_Snippets::class, 'get_snippets'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [Faw_Snippet_API_Snippets::class, 'create_snippet'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/snippets/(?P<snippet_id>\\d+)',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [Faw_Snippet_API_Snippets::class, 'get_snippet'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [Faw_Snippet_API_Snippets::class, 'update_snippet'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
                [
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => [Faw_Snippet_API_Snippets::class, 'delete_snippet'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/snippets/(?P<snippet_id>\\d+)/source',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [Faw_Snippet_API_Snippets::class, 'get_snippet_source'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
                [
                    'methods'             => 'PUT',
                    'callback'            => [Faw_Snippet_API_Snippets::class, 'update_snippet_source'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
            ]
        );
    }

    /** Register component CRUD, membership, and ordering routes. */
    private static function register_component_routes(): void
    {
        register_rest_route(
            self::REST_NAMESPACE,
            '/components',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [Faw_Snippet_API_Components::class, 'get_components'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [Faw_Snippet_API_Components::class, 'create_component'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/components/order',
            [
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [Faw_Snippet_API_Components::class, 'reorder_components'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/components/(?P<component_id>\\d+)',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [Faw_Snippet_API_Components::class, 'get_component'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [Faw_Snippet_API_Components::class, 'update_component'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
                [
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => [Faw_Snippet_API_Components::class, 'delete_component'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/components/(?P<component_id>\\d+)/move',
            [
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [Faw_Snippet_API_Components::class, 'move_component'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/components/(?P<component_id>\\d+)/snippets',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [Faw_Snippet_API_Components::class, 'get_component_snippets'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [Faw_Snippet_API_Components::class, 'add_snippet_to_component'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/components/(?P<component_id>\\d+)/snippets/order',
            [
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [Faw_Snippet_API_Components::class, 'reorder_component_snippets'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/components/(?P<component_id>\\d+)/snippets/(?P<snippet_id>\\d+)',
            [
                [
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => [Faw_Snippet_API_Components::class, 'remove_snippet_from_component'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/components/(?P<component_id>\\d+)/snippets/(?P<snippet_id>\\d+)/move',
            [
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [Faw_Snippet_API_Components::class, 'move_snippet_in_component'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
            ]
        );
    }

    /** Require an administrator-level capability for every management route. */
    public static function permissions_check(): bool
    {
        return current_user_can('manage_options');
    }
}
