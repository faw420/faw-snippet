<?php
if (! defined('ABSPATH')) {
    exit;
}


require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-database-manager.php';
require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-component-repository.php';;
require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-snippet-repository.php';


/**
 * REST API for snippet and component administration.
 *
 * This class owns HTTP concerns only: routes, permissions, request validation,
 * and REST responses. Database work belongs to the corresponding repository.
 *
 * Snippet source-code files are intentionally outside this API. The current
 * snippet repository manages snippet metadata, not PHP/CSS/JS file contents.
 */
class Faw_Snippet_API
{
    private const REST_NAMESPACE = 'faw-snippet/v1';
    private const MAX_PER_PAGE = 100;
    private const MAX_PAGE = 10000;
    private const MAX_SEARCH_LENGTH = 100;
    private const MAX_NAME_LENGTH = 255;
    private const MAX_SLUG_LENGTH = 191;
    private const MAX_CONDITIONS_BYTES = 32768;
    private const MAX_ORDER_ITEMS = 1000;


    /** Register the REST API with WordPress. */
    public static function init(): void
    {
        add_action('rest_api_init', [self::class, 'register_routes']);
    }


    /** Register every snippet, component, membership, and ordering route. */
    public static function register_routes(): void
    {
        self::register_snippet_routes();
        self::register_component_routes();
    }


    /** Register snippet CRUD routes. */
    private static function register_snippet_routes(): void
    {
        register_rest_route(
            self::REST_NAMESPACE,
            '/snippets',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [self::class, 'get_snippets'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [self::class, 'create_snippet'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/snippets/(?P<snippet_id>\d+)',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [self::class, 'get_snippet'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [self::class, 'update_snippet'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
                [
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => [self::class, 'delete_snippet'],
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
                    'callback'            => [self::class, 'get_components'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [self::class, 'create_component'],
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
                    'callback'            => [self::class, 'reorder_components'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/components/(?P<component_id>\d+)',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [self::class, 'get_component'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [self::class, 'update_component'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
                [
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => [self::class, 'delete_component'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/components/(?P<component_id>\d+)/move',
            [
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [self::class, 'move_component'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/components/(?P<component_id>\d+)/snippets',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [self::class, 'get_component_snippets'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [self::class, 'add_snippet_to_component'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/components/(?P<component_id>\d+)/snippets/order',
            [
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [self::class, 'reorder_component_snippets'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/components/(?P<component_id>\d+)/snippets/(?P<snippet_id>\d+)',
            [
                [
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => [self::class, 'remove_snippet_from_component'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
            ]
        );

        register_rest_route(
            self::REST_NAMESPACE,
            '/components/(?P<component_id>\d+)/snippets/(?P<snippet_id>\d+)/move',
            [
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [self::class, 'move_snippet_in_component'],
                    'permission_callback' => [self::class, 'permissions_check'],
                ],
            ]
        );
    }


    /** All routes are restricted to administrators. */
    public static function permissions_check(): bool
    {
        return current_user_can('manage_options');
    }


    /* ---------------------------------------------------------------------
     * Snippet endpoints
     * ------------------------------------------------------------------ */

    /** GET /snippets */
    public static function get_snippets(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $args = self::get_list_arguments($request, true);

        if (is_wp_error($args)) {
            return self::rest_error($args);
        }

        $result = Faw_Snippet_Repository::database_get_all_snippets($args);

        return self::finish_result($result);
    }


    /** POST /snippets */
    public static function create_snippet(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $body = self::get_body_data($request);

        if (is_wp_error($body)) {
            return self::rest_error($body);
        }

        $body_error = self::validate_body_fields(
            $body,
            ['name', 'slug', 'type', 'enabled', 'conditions'],
            ['name', 'slug']
        );

        if (is_wp_error($body_error)) {
            return self::rest_error($body_error);
        }

        $name = self::sanitize_required_text($body['name'], 'name', self::MAX_NAME_LENGTH);
        if (is_wp_error($name)) {
            return self::rest_error($name);
        }

        $slug = self::sanitize_slug($body['slug']);
        if (is_wp_error($slug)) {
            return self::rest_error($slug);
        }

        $type = self::parse_integer($body['type'] ?? Faw_Snippet_Types::PHP);
        if ($type === null || Faw_Snippet_Types::get_type_string($type) === null) {
            return self::rest_error(self::input_error(
                'faw_invalid_snippet_type',
                'The type must be one of the supported snippet types.'
            ));
        }

        $enabled = self::parse_enabled($body['enabled'] ?? true);
        if ($enabled === null) {
            return self::rest_error(self::input_error(
                'faw_invalid_snippet_enabled',
                'The enabled value must be true, false, 1, or 0.'
            ));
        }

        $conditions = self::parse_conditions($body, 'conditions');
        if (is_wp_error($conditions)) {
            return self::rest_error($conditions);
        }

        $snippet_id = Faw_Snippet_Repository::database_insert_snippet(
            $name,
            $slug,
            $type,
            $enabled ? 1 : 0,
            $conditions
        );

        if (is_wp_error($snippet_id)) {
            return self::rest_error($snippet_id);
        }

        $snippet = Faw_Snippet_Repository::database_get_snippet($snippet_id);

        if (is_wp_error($snippet)) {
            return self::rest_error($snippet);
        }

        return self::response(['snippet' => $snippet], 201);
    }


    /** GET /snippets/{snippet_id} */
    public static function get_snippet(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $snippet_id = self::get_route_id($request, 'snippet_id');

        if (is_wp_error($snippet_id)) {
            return self::rest_error($snippet_id);
        }

        $snippet = Faw_Snippet_Repository::database_get_snippet($snippet_id);

        if ($snippet === null) {
            return self::rest_error(self::not_found_error('faw_snippet_not_found', 'Snippet does not exist.'));
        }

        if (is_wp_error($snippet)) {
            return self::rest_error($snippet);
        }

        return self::response(['snippet' => $snippet]);
    }


    /** PATCH/PUT /snippets/{snippet_id} */
    public static function update_snippet(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $snippet_id = self::get_route_id($request, 'snippet_id');
        if (is_wp_error($snippet_id)) {
            return self::rest_error($snippet_id);
        }

        $body = self::get_body_data($request);
        if (is_wp_error($body)) {
            return self::rest_error($body);
        }

        // Slug and type are immutable here because they affect source-file lookup.
        $body_error = self::validate_body_fields($body, ['name', 'enabled', 'conditions']);
        if (is_wp_error($body_error)) {
            return self::rest_error($body_error);
        }

        $data = [];

        if (array_key_exists('name', $body)) {
            $name = self::sanitize_required_text($body['name'], 'name', self::MAX_NAME_LENGTH);
            if (is_wp_error($name)) {
                return self::rest_error($name);
            }
            $data['name'] = $name;
        }

        if (array_key_exists('enabled', $body)) {
            $enabled = self::parse_enabled($body['enabled']);
            if ($enabled === null) {
                return self::rest_error(self::input_error(
                    'faw_invalid_snippet_enabled',
                    'The enabled value must be true, false, 1, or 0.'
                ));
            }
            $data['enabled'] = $enabled;
        }

        if (array_key_exists('conditions', $body)) {
            $conditions = self::parse_conditions($body, 'conditions');
            if (is_wp_error($conditions)) {
                return self::rest_error($conditions);
            }
            $data['conditions'] = $conditions;
        }

        $updated = Faw_Snippet_Repository::database_update_snippet($snippet_id, $data);
        if (is_wp_error($updated)) {
            return self::rest_error($updated);
        }

        $snippet = Faw_Snippet_Repository::database_get_snippet($snippet_id);
        if (is_wp_error($snippet)) {
            return self::rest_error($snippet);
        }

        return self::response(['snippet' => $snippet]);
    }


    /** DELETE /snippets/{snippet_id} */
    public static function delete_snippet(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $snippet_id = self::get_route_id($request, 'snippet_id');
        if (is_wp_error($snippet_id)) {
            return self::rest_error($snippet_id);
        }

        $deleted = Faw_Snippet_Repository::database_delete_snippet($snippet_id);
        if (is_wp_error($deleted)) {
            return self::rest_error($deleted);
        }

        return self::response([
            'deleted'    => true,
            'snippet_id' => $snippet_id,
        ]);
    }


    /* ---------------------------------------------------------------------
     * Component endpoints
     * ------------------------------------------------------------------ */

    /** GET /components */
    public static function get_components(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $args = self::get_list_arguments($request, false);
        if (is_wp_error($args)) {
            return self::rest_error($args);
        }

        $result = Faw_Component_Repository::database_get_all_components($args);

        return self::finish_result($result);
    }


    /** POST /components */
    public static function create_component(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $body = self::get_body_data($request);
        if (is_wp_error($body)) {
            return self::rest_error($body);
        }

        $body_error = self::validate_body_fields(
            $body,
            ['name', 'slug', 'enabled', 'conditions'],
            ['name', 'slug']
        );
        if (is_wp_error($body_error)) {
            return self::rest_error($body_error);
        }

        $name = self::sanitize_required_text($body['name'], 'name', self::MAX_NAME_LENGTH);
        if (is_wp_error($name)) {
            return self::rest_error($name);
        }

        $slug = self::sanitize_slug($body['slug']);
        if (is_wp_error($slug)) {
            return self::rest_error($slug);
        }

        $enabled = self::parse_enabled($body['enabled'] ?? true);
        if ($enabled === null) {
            return self::rest_error(self::input_error(
                'faw_invalid_component_enabled',
                'The enabled value must be true, false, 1, or 0.'
            ));
        }

        $conditions = self::parse_conditions($body, 'conditions');
        if (is_wp_error($conditions)) {
            return self::rest_error($conditions);
        }

        // Omitting position appends the new component after the current last one.
        $component_id = Faw_Component_Repository::database_insert_component(
            $name,
            $slug,
            $enabled ? 1 : 0,
            $conditions
        );

        if (is_wp_error($component_id)) {
            return self::rest_error($component_id);
        }

        $component = Faw_Component_Repository::database_get_component($component_id);
        if (is_wp_error($component)) {
            return self::rest_error($component);
        }

        return self::response(['component' => $component], 201);
    }


    /** GET /components/{component_id} */
    public static function get_component(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $component_id = self::get_route_id($request, 'component_id');
        if (is_wp_error($component_id)) {
            return self::rest_error($component_id);
        }

        $component = Faw_Component_Repository::database_get_component($component_id);
        if ($component === null) {
            return self::rest_error(self::not_found_error('faw_component_not_found', 'Component does not exist.'));
        }
        if (is_wp_error($component)) {
            return self::rest_error($component);
        }

        return self::response(['component' => $component]);
    }


    /** PATCH/PUT /components/{component_id} */
    public static function update_component(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $component_id = self::get_route_id($request, 'component_id');
        if (is_wp_error($component_id)) {
            return self::rest_error($component_id);
        }

        $body = self::get_body_data($request);
        if (is_wp_error($body)) {
            return self::rest_error($body);
        }

        $body_error = self::validate_body_fields($body, ['name', 'slug', 'enabled', 'conditions']);
        if (is_wp_error($body_error)) {
            return self::rest_error($body_error);
        }

        $data = [];

        if (array_key_exists('name', $body)) {
            $name = self::sanitize_required_text($body['name'], 'name', self::MAX_NAME_LENGTH);
            if (is_wp_error($name)) {
                return self::rest_error($name);
            }
            $data['name'] = $name;
        }

        if (array_key_exists('slug', $body)) {
            $slug = self::sanitize_slug($body['slug']);
            if (is_wp_error($slug)) {
                return self::rest_error($slug);
            }
            $data['slug'] = $slug;
        }

        if (array_key_exists('enabled', $body)) {
            $enabled = self::parse_enabled($body['enabled']);
            if ($enabled === null) {
                return self::rest_error(self::input_error(
                    'faw_invalid_component_enabled',
                    'The enabled value must be true, false, 1, or 0.'
                ));
            }
            $data['enabled'] = $enabled;
        }

        if (array_key_exists('conditions', $body)) {
            $conditions = self::parse_conditions($body, 'conditions');
            if (is_wp_error($conditions)) {
                return self::rest_error($conditions);
            }
            $data['conditions'] = $conditions;
        }

        $updated = Faw_Component_Repository::database_update_component($component_id, $data);
        if (is_wp_error($updated)) {
            return self::rest_error($updated);
        }

        $component = Faw_Component_Repository::database_get_component($component_id);
        if (is_wp_error($component)) {
            return self::rest_error($component);
        }

        return self::response(['component' => $component]);
    }


    /** DELETE /components/{component_id} */
    public static function delete_component(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $component_id = self::get_route_id($request, 'component_id');
        if (is_wp_error($component_id)) {
            return self::rest_error($component_id);
        }

        $deleted = Faw_Component_Repository::database_delete_component($component_id);
        if (is_wp_error($deleted)) {
            return self::rest_error($deleted);
        }

        return self::response([
            'deleted'      => true,
            'component_id' => $component_id,
        ]);
    }


    /** GET /components/{component_id}/snippets */
    public static function get_component_snippets(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $component_id = self::get_route_id($request, 'component_id');
        if (is_wp_error($component_id)) {
            return self::rest_error($component_id);
        }

        $snippets = Faw_Component_Repository::database_get_component_snippets($component_id);
        if (is_wp_error($snippets)) {
            return self::rest_error($snippets);
        }

        return self::response([
            'component_id' => $component_id,
            'snippets'     => $snippets,
        ]);
    }


    /** POST /components/{component_id}/snippets */
    public static function add_snippet_to_component(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $component_id = self::get_route_id($request, 'component_id');
        if (is_wp_error($component_id)) {
            return self::rest_error($component_id);
        }

        $body = self::get_body_data($request);
        if (is_wp_error($body)) {
            return self::rest_error($body);
        }

        $body_error = self::validate_body_fields($body, ['snippet_id'], ['snippet_id']);
        if (is_wp_error($body_error)) {
            return self::rest_error($body_error);
        }

        $snippet_id = self::parse_positive_integer($body['snippet_id']);
        if ($snippet_id === null) {
            return self::rest_error(self::input_error('faw_invalid_snippet_id', 'A valid snippet_id is required.'));
        }

        // The repository appends the new member to the end of its type sequence.
        $added = Faw_Component_Repository::database_add_snippet_to_component(
            $snippet_id,
            $component_id
        );

        if (is_wp_error($added)) {
            return self::rest_error($added);
        }

        return self::response([
            'added'        => true,
            'component_id' => $component_id,
            'snippet_id'   => $snippet_id,
        ], 201);
    }


    /** DELETE /components/{component_id}/snippets/{snippet_id} */
    public static function remove_snippet_from_component(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $component_id = self::get_route_id($request, 'component_id');
        if (is_wp_error($component_id)) {
            return self::rest_error($component_id);
        }

        $snippet_id = self::get_route_id($request, 'snippet_id');
        if (is_wp_error($snippet_id)) {
            return self::rest_error($snippet_id);
        }

        $removed = Faw_Component_Repository::database_remove_snippet_from_component(
            $snippet_id,
            $component_id
        );

        if (is_wp_error($removed)) {
            return self::rest_error($removed);
        }

        return self::response([
            'removed'       => true,
            'component_id'  => $component_id,
            'snippet_id'    => $snippet_id,
        ]);
    }


    /** POST /components/{component_id}/snippets/{snippet_id}/move */
    public static function move_snippet_in_component(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $component_id = self::get_route_id($request, 'component_id');
        if (is_wp_error($component_id)) {
            return self::rest_error($component_id);
        }

        $snippet_id = self::get_route_id($request, 'snippet_id');
        if (is_wp_error($snippet_id)) {
            return self::rest_error($snippet_id);
        }

        $body = self::get_body_data($request);
        if (is_wp_error($body)) {
            return self::rest_error($body);
        }

        $body_error = self::validate_body_fields($body, ['index'], ['index']);
        if (is_wp_error($body_error)) {
            return self::rest_error($body_error);
        }

        $index = self::parse_non_negative_integer($body['index']);
        if ($index === null) {
            return self::rest_error(self::input_error('faw_invalid_snippet_index', 'Index must be a non-negative integer.'));
        }

        $moved = Faw_Component_Repository::database_move_snippet_in_component(
            $snippet_id,
            $component_id,
            $index
        );

        if (is_wp_error($moved)) {
            return self::rest_error($moved);
        }

        return self::response([
            'moved'         => true,
            'component_id'  => $component_id,
            'snippet_id'    => $snippet_id,
            'index'         => $index,
        ]);
    }


    /** PUT /components/{component_id}/snippets/order */
    public static function reorder_component_snippets(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $component_id = self::get_route_id($request, 'component_id');
        if (is_wp_error($component_id)) {
            return self::rest_error($component_id);
        }

        $body = self::get_body_data($request);
        if (is_wp_error($body)) {
            return self::rest_error($body);
        }

        $body_error = self::validate_body_fields($body, ['type', 'snippet_ids'], ['type', 'snippet_ids']);
        if (is_wp_error($body_error)) {
            return self::rest_error($body_error);
        }

        $type = self::parse_integer($body['type']);
        if ($type === null || Faw_Snippet_Types::get_type_string($type) === null) {
            return self::rest_error(self::input_error('faw_invalid_snippet_type', 'A valid snippet type is required.'));
        }

        $snippet_ids = self::parse_id_list($body['snippet_ids'], 'snippet_ids');
        if (is_wp_error($snippet_ids)) {
            return self::rest_error($snippet_ids);
        }

        $reordered = Faw_Component_Repository::database_reorder_component_snippets(
            $component_id,
            $type,
            $snippet_ids
        );

        if (is_wp_error($reordered)) {
            return self::rest_error($reordered);
        }

        return self::response([
            'reordered'    => true,
            'component_id' => $component_id,
            'type'         => $type,
            'snippet_ids'  => $snippet_ids,
        ]);
    }


    /** POST /components/{component_id}/move */
    public static function move_component(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $component_id = self::get_route_id($request, 'component_id');
        if (is_wp_error($component_id)) {
            return self::rest_error($component_id);
        }

        $body = self::get_body_data($request);
        if (is_wp_error($body)) {
            return self::rest_error($body);
        }

        $body_error = self::validate_body_fields($body, ['index'], ['index']);
        if (is_wp_error($body_error)) {
            return self::rest_error($body_error);
        }

        $index = self::parse_non_negative_integer($body['index']);
        if ($index === null) {
            return self::rest_error(self::input_error('faw_invalid_component_index', 'Index must be a non-negative integer.'));
        }

        $moved = Faw_Component_Repository::database_move_component($component_id, $index);
        if (is_wp_error($moved)) {
            return self::rest_error($moved);
        }

        return self::response([
            'moved'        => true,
            'component_id' => $component_id,
            'index'        => $index,
        ]);
    }


    /** PUT /components/order */
    public static function reorder_components(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $body = self::get_body_data($request);
        if (is_wp_error($body)) {
            return self::rest_error($body);
        }

        $body_error = self::validate_body_fields($body, ['component_ids'], ['component_ids']);
        if (is_wp_error($body_error)) {
            return self::rest_error($body_error);
        }

        $component_ids = self::parse_id_list($body['component_ids'], 'component_ids');
        if (is_wp_error($component_ids)) {
            return self::rest_error($component_ids);
        }

        $reordered = Faw_Component_Repository::database_reorder_components($component_ids);
        if (is_wp_error($reordered)) {
            return self::rest_error($reordered);
        }

        return self::response([
            'reordered'     => true,
            'component_ids' => $component_ids,
        ]);
    }


    /* ---------------------------------------------------------------------
     * Request validation helpers
     * ------------------------------------------------------------------ */

    /** Read and validate common list filters for the two repositories. */
    private static function get_list_arguments(WP_REST_Request $request, bool $include_type): array|WP_Error
    {
        $page = self::parse_integer($request->get_param('page') ?? 1);
        $per_page = self::parse_integer($request->get_param('per_page') ?? 20);

        if ($page === null || $page < 1 || $page > self::MAX_PAGE) {
            return self::input_error('faw_invalid_page', 'Page must be between 1 and ' . self::MAX_PAGE . '.');
        }

        if ($per_page === null || $per_page < 1 || $per_page > self::MAX_PER_PAGE) {
            return self::input_error('faw_invalid_per_page', 'per_page must be between 1 and ' . self::MAX_PER_PAGE . '.');
        }

        $search = $request->get_param('search') ?? '';
        if (! is_string($search)) {
            return self::input_error('faw_invalid_search', 'Search must be a string.');
        }

        $search = sanitize_text_field($search);
        if (self::text_length($search) > self::MAX_SEARCH_LENGTH) {
            return self::input_error('faw_search_too_long', 'Search cannot exceed ' . self::MAX_SEARCH_LENGTH . ' characters.');
        }

        $args = [
            'page'     => $page,
            'per_page' => $per_page,
            'search'   => $search,
        ];

        if ($include_type && $request->has_param('type')) {
            $type = self::parse_integer($request->get_param('type'));
            if ($type === null || Faw_Snippet_Types::get_type_string($type) === null) {
                return self::input_error('faw_invalid_snippet_type', 'Invalid snippet type filter.');
            }
            $args['type'] = $type;
        }

        if ($request->has_param('enabled')) {
            $enabled = self::parse_enabled($request->get_param('enabled'));
            if ($enabled === null) {
                return self::input_error('faw_invalid_enabled_parameter', 'Enabled must be true, false, 1, or 0.');
            }
            $args['enabled'] = $enabled;
        }

        return $args;
    }


    /** Get request JSON/form data as an array; reject malformed non-empty JSON. */
    private static function get_body_data(WP_REST_Request $request): array|WP_Error
    {
        $body = $request->get_json_params();

        if (is_array($body)) {
            return $body;
        }

        $form_body = $request->get_body_params();
        if (is_array($form_body) && $form_body !== []) {
            return $form_body;
        }

        if (trim((string) $request->get_body()) !== '') {
            return self::input_error('faw_invalid_request_body', 'The request body must contain valid JSON or form data.');
        }

        return [];
    }


    /** Reject unknown fields and check that required body fields are present. */
    private static function validate_body_fields(
        array $body,
        array $allowed_fields,
        array $required_fields = []
    ): ?WP_Error {
        $unknown_fields = array_diff(array_keys($body), $allowed_fields);

        if ($unknown_fields !== []) {
            return self::input_error(
                'faw_unknown_request_fields',
                'Unsupported request field(s): ' . implode(', ', array_map('sanitize_key', $unknown_fields)) . '.'
            );
        }

        foreach ($required_fields as $field) {
            if (! array_key_exists($field, $body)) {
                return self::input_error(
                    'faw_missing_request_field',
                    sprintf('The %s field is required.', $field)
                );
            }
        }

        return null;
    }


    /** Sanitize and validate a required text field. */
    private static function sanitize_required_text($value, string $field, int $max_length): string|WP_Error
    {
        if (! is_string($value)) {
            return self::input_error('faw_invalid_' . $field, sprintf('%s must be a string.', ucfirst($field)));
        }

        $value = sanitize_text_field($value);
        $value = trim($value);

        if ($value === '' || self::text_length($value) > $max_length) {
            return self::input_error(
                'faw_invalid_' . $field,
                sprintf('%s must contain between 1 and %d characters.', ucfirst($field), $max_length)
            );
        }

        return $value;
    }


    /** Sanitize a slug and enforce the schema's maximum length. */
    private static function sanitize_slug($value): string|WP_Error
    {
        if (! is_string($value)) {
            return self::input_error('faw_invalid_slug', 'Slug must be a string.');
        }

        $slug = sanitize_title($value);

        if ($slug === '' || self::text_length($slug) > self::MAX_SLUG_LENGTH) {
            return self::input_error(
                'faw_invalid_slug',
                'Slug must produce a valid value of at most ' . self::MAX_SLUG_LENGTH . ' characters.'
            );
        }

        return $slug;
    }


    /** Validate the nullable conditions array and bound its serialized size. */
    private static function parse_conditions(array $body, string $field): array|null|WP_Error
    {
        if (! array_key_exists($field, $body) || $body[$field] === null) {
            return null;
        }

        if (! is_array($body[$field])) {
            return self::input_error('faw_invalid_conditions', 'Conditions must be an array or null.');
        }

        $json = wp_json_encode($body[$field]);
        if ($json === false || strlen($json) > self::MAX_CONDITIONS_BYTES) {
            return self::input_error(
                'faw_conditions_too_large',
                'Conditions must be valid JSON and cannot exceed ' . self::MAX_CONDITIONS_BYTES . ' bytes.'
            );
        }

        return $body[$field];
    }


    /** Parse a strict integer value without accepting partial numeric strings. */
    private static function parse_integer($value): ?int
    {
        if (! is_int($value) && ! is_string($value)) {
            return null;
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT);

        return $integer === false ? null : (int) $integer;
    }


    /** Parse a positive integer ID. */
    private static function parse_positive_integer($value): ?int
    {
        $integer = self::parse_integer($value);

        return $integer !== null && $integer > 0 ? $integer : null;
    }


    /** Parse a non-negative ordering index. */
    private static function parse_non_negative_integer($value): ?int
    {
        $integer = self::parse_integer($value);

        return $integer !== null && $integer >= 0 ? $integer : null;
    }


    /** Parse supported boolean representations. */
    private static function parse_enabled($value): ?bool
    {
        if ($value === true || $value === 1 || $value === '1') {
            return true;
        }

        if ($value === false || $value === 0 || $value === '0') {
            return false;
        }

        if (is_string($value)) {
            $normalized = strtolower($value);
            if ($normalized === 'true') {
                return true;
            }
            if ($normalized === 'false') {
                return false;
            }
        }

        return null;
    }


    /** Parse an ordered list of unique positive IDs. */
    private static function parse_id_list($value, string $field): array|WP_Error
    {
        if (! is_array($value) || count($value) > self::MAX_ORDER_ITEMS) {
            return self::input_error(
                'faw_invalid_' . $field,
                sprintf('%s must be an array containing at most %d IDs.', $field, self::MAX_ORDER_ITEMS)
            );
        }

        $ids = [];
        foreach ($value as $item) {
            $id = self::parse_positive_integer($item);
            if ($id === null) {
                return self::input_error('faw_invalid_' . $field, sprintf('%s must contain only positive integer IDs.', $field));
            }
            $ids[] = $id;
        }

        if (count($ids) !== count(array_unique($ids))) {
            return self::input_error('faw_duplicate_' . $field, sprintf('%s cannot contain duplicate IDs.', $field));
        }

        return array_values($ids);
    }


    /** Parse a positive route parameter into an integer. */
    private static function get_route_id(WP_REST_Request $request, string $parameter): int|WP_Error
    {
        // Read IDs only from the URL route, never from a query string or body
        // parameter with the same name.
        $url_params = $request->get_url_params();
        $id = self::parse_positive_integer($url_params[$parameter] ?? null);

        if ($id === null) {
            return self::input_error('faw_invalid_' . $parameter, sprintf('Invalid %s.', $parameter));
        }

        return $id;
    }


    /** Count Unicode characters when mbstring is available. */
    private static function text_length(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }


    /* ---------------------------------------------------------------------
     * REST response helpers
     * ------------------------------------------------------------------ */

    /** Wrap successful responses and prevent caching of administrative data. */
    private static function response($data, int $status = 200): WP_REST_Response
    {
        $response = new WP_REST_Response($data, $status);
        $response->header('Cache-Control', 'private, no-store, max-age=0');
        $response->header('X-Content-Type-Options', 'nosniff');

        return $response;
    }


    /** Return repository results as a REST response or normalized REST error. */
    private static function finish_result($result): WP_REST_Response|WP_Error
    {
        if (is_wp_error($result)) {
            return self::rest_error($result);
        }

        return self::response($result);
    }


    /** Create a client-input error with HTTP 400. */
    private static function input_error(string $code, string $message): WP_Error
    {
        return new WP_Error($code, $message, ['status' => 400]);
    }


    /** Create a not-found error with HTTP 404. */
    private static function not_found_error(string $code, string $message): WP_Error
    {
        return new WP_Error($code, $message, ['status' => 404]);
    }


    /**
     * Ensure repository errors have a suitable HTTP status.
     * Unknown database failures default to 500; internal SQL details are not
     * returned to the client by the repositories.
     */
    private static function rest_error(WP_Error $error): WP_Error
    {
        $code = $error->get_error_code();
        $message = $error->get_error_message($code);
        $data = $error->get_error_data($code);

        if (is_array($data) && isset($data['status']) && is_int($data['status'])) {
            return $error;
        }

        $status = self::status_for_error($code, $message);
        $error_data = is_array($data) ? $data : [];
        $error_data['status'] = $status;

        return new WP_Error($code, $message, $error_data);
    }


    /** Map repository validation and lookup errors to HTTP status codes. */
    private static function status_for_error(string $code, string $message): int
    {
        if (
            str_contains($code, 'not_found') ||
            str_contains($code, 'not_in_component') ||
            str_contains($code, 'missing_')
        ) {
            return 404;
        }

        if (
            str_contains($code, 'already_') ||
            str_contains($code, 'duplicate_') ||
            str_contains($code, 'conflict')
        ) {
            return 409;
        }

        if (
            str_contains($code, 'invalid_') ||
            str_contains($code, 'empty_') ||
            str_contains($code, 'incomplete_') ||
            str_contains($code, 'outside_') ||
            str_contains($code, 'unknown_') ||
            str_contains($code, 'required_')
        ) {
            return 400;
        }

        if (str_contains($message, 'already be in use')) {
            return 409;
        }

        return 500;
    }
}
