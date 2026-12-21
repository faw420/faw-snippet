<?php
if (! defined('ABSPATH')) {
    exit;
}

/** REST callbacks for components, memberships, and ordering. */
class Faw_Snippet_API_Components
{

    /** GET /components */
    public static function get_components(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $args = Faw_Snippet_API_Utils::get_list_arguments($request, false);
        if (is_wp_error($args)) {
            return Faw_Snippet_API_Utils::rest_error($args);
        }

        $result = Faw_Component_Repository::database_get_all_components($args);

        return Faw_Snippet_API_Utils::finish_result($result);
    }


    /** POST /components */
    public static function create_component(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $body = Faw_Snippet_API_Utils::get_body_data($request);
        if (is_wp_error($body)) {
            return Faw_Snippet_API_Utils::rest_error($body);
        }

        $body_error = Faw_Snippet_API_Utils::validate_body_fields(
            $body,
            ['name', 'slug', 'enabled', 'conditions'],
            ['name', 'slug']
        );
        if (is_wp_error($body_error)) {
            return Faw_Snippet_API_Utils::rest_error($body_error);
        }

        $name = Faw_Snippet_API_Utils::sanitize_required_text($body['name'], 'name', Faw_Snippet_API_Utils::MAX_NAME_LENGTH);
        if (is_wp_error($name)) {
            return Faw_Snippet_API_Utils::rest_error($name);
        }

        $slug = Faw_Snippet_API_Utils::sanitize_slug($body['slug']);
        if (is_wp_error($slug)) {
            return Faw_Snippet_API_Utils::rest_error($slug);
        }

        $enabled = Faw_Snippet_API_Utils::parse_enabled($body['enabled'] ?? true);
        if ($enabled === null) {
            return Faw_Snippet_API_Utils::rest_error(Faw_Snippet_API_Utils::input_error(
                'faw_invalid_component_enabled',
                'The enabled value must be true, false, 1, or 0.'
            ));
        }

        $conditions = Faw_Snippet_API_Utils::parse_conditions($body, 'conditions');
        if (is_wp_error($conditions)) {
            return Faw_Snippet_API_Utils::rest_error($conditions);
        }

        // Omitting position appends the new component after the current last one.
        $component_id = Faw_Component_Repository::database_insert_component(
            $name,
            $slug,
            $enabled ? 1 : 0,
            $conditions
        );

        if (is_wp_error($component_id)) {
            return Faw_Snippet_API_Utils::rest_error($component_id);
        }

        $component = Faw_Component_Repository::database_get_component($component_id);
        if (is_wp_error($component)) {
            return Faw_Snippet_API_Utils::rest_error($component);
        }

        return Faw_Snippet_API_Utils::response(['component' => $component], 201);
    }


    /** GET /components/{component_id} */
    public static function get_component(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $component_id = Faw_Snippet_API_Utils::get_route_id($request, 'component_id');
        if (is_wp_error($component_id)) {
            return Faw_Snippet_API_Utils::rest_error($component_id);
        }

        $component = Faw_Component_Repository::database_get_component($component_id);
        if ($component === null) {
            return Faw_Snippet_API_Utils::rest_error(Faw_Snippet_API_Utils::not_found_error('faw_component_not_found', 'Component does not exist.'));
        }
        if (is_wp_error($component)) {
            return Faw_Snippet_API_Utils::rest_error($component);
        }

        return Faw_Snippet_API_Utils::response(['component' => $component]);
    }


    /** PATCH/PUT /components/{component_id} */
    public static function update_component(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $component_id = Faw_Snippet_API_Utils::get_route_id($request, 'component_id');
        if (is_wp_error($component_id)) {
            return Faw_Snippet_API_Utils::rest_error($component_id);
        }

        $body = Faw_Snippet_API_Utils::get_body_data($request);
        if (is_wp_error($body)) {
            return Faw_Snippet_API_Utils::rest_error($body);
        }

        $body_error = Faw_Snippet_API_Utils::validate_body_fields($body, ['name', 'slug', 'enabled', 'conditions']);
        if (is_wp_error($body_error)) {
            return Faw_Snippet_API_Utils::rest_error($body_error);
        }

        $data = [];

        if (array_key_exists('name', $body)) {
            $name = Faw_Snippet_API_Utils::sanitize_required_text($body['name'], 'name', Faw_Snippet_API_Utils::MAX_NAME_LENGTH);
            if (is_wp_error($name)) {
                return Faw_Snippet_API_Utils::rest_error($name);
            }
            $data['name'] = $name;
        }

        if (array_key_exists('slug', $body)) {
            $slug = Faw_Snippet_API_Utils::sanitize_slug($body['slug']);
            if (is_wp_error($slug)) {
                return Faw_Snippet_API_Utils::rest_error($slug);
            }
            $data['slug'] = $slug;
        }

        if (array_key_exists('enabled', $body)) {
            $enabled = Faw_Snippet_API_Utils::parse_enabled($body['enabled']);
            if ($enabled === null) {
                return Faw_Snippet_API_Utils::rest_error(Faw_Snippet_API_Utils::input_error(
                    'faw_invalid_component_enabled',
                    'The enabled value must be true, false, 1, or 0.'
                ));
            }
            $data['enabled'] = $enabled;
        }

        if (array_key_exists('conditions', $body)) {
            $conditions = Faw_Snippet_API_Utils::parse_conditions($body, 'conditions');
            if (is_wp_error($conditions)) {
                return Faw_Snippet_API_Utils::rest_error($conditions);
            }
            $data['conditions'] = $conditions;
        }

        $updated = Faw_Component_Repository::database_update_component($component_id, $data);
        if (is_wp_error($updated)) {
            return Faw_Snippet_API_Utils::rest_error($updated);
        }

        $component = Faw_Component_Repository::database_get_component($component_id);
        if (is_wp_error($component)) {
            return Faw_Snippet_API_Utils::rest_error($component);
        }

        return Faw_Snippet_API_Utils::response(['component' => $component]);
    }


    /** DELETE /components/{component_id} */
    public static function delete_component(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $component_id = Faw_Snippet_API_Utils::get_route_id($request, 'component_id');
        if (is_wp_error($component_id)) {
            return Faw_Snippet_API_Utils::rest_error($component_id);
        }

        $deleted = Faw_Component_Repository::database_delete_component($component_id);
        if (is_wp_error($deleted)) {
            return Faw_Snippet_API_Utils::rest_error($deleted);
        }

        return Faw_Snippet_API_Utils::response([
            'deleted'      => true,
            'component_id' => $component_id,
        ]);
    }


    /** GET /components/{component_id}/snippets */
    public static function get_component_snippets(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $component_id = Faw_Snippet_API_Utils::get_route_id($request, 'component_id');
        if (is_wp_error($component_id)) {
            return Faw_Snippet_API_Utils::rest_error($component_id);
        }

        $snippets = Faw_Component_Repository::database_get_component_snippets($component_id);
        if (is_wp_error($snippets)) {
            return Faw_Snippet_API_Utils::rest_error($snippets);
        }

        return Faw_Snippet_API_Utils::response([
            'component_id' => $component_id,
            'snippets'     => $snippets,
        ]);
    }


    /** POST /components/{component_id}/snippets */
    public static function add_snippet_to_component(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $component_id = Faw_Snippet_API_Utils::get_route_id($request, 'component_id');
        if (is_wp_error($component_id)) {
            return Faw_Snippet_API_Utils::rest_error($component_id);
        }

        $body = Faw_Snippet_API_Utils::get_body_data($request);
        if (is_wp_error($body)) {
            return Faw_Snippet_API_Utils::rest_error($body);
        }

        $body_error = Faw_Snippet_API_Utils::validate_body_fields($body, ['snippet_id'], ['snippet_id']);
        if (is_wp_error($body_error)) {
            return Faw_Snippet_API_Utils::rest_error($body_error);
        }

        $snippet_id = Faw_Snippet_API_Utils::parse_positive_integer($body['snippet_id']);
        if ($snippet_id === null) {
            return Faw_Snippet_API_Utils::rest_error(Faw_Snippet_API_Utils::input_error('faw_invalid_snippet_id', 'A valid snippet_id is required.'));
        }

        // The repository appends the new member to the end of its type sequence.
        $added = Faw_Component_Repository::database_add_snippet_to_component(
            $snippet_id,
            $component_id
        );

        if (is_wp_error($added)) {
            return Faw_Snippet_API_Utils::rest_error($added);
        }

        return Faw_Snippet_API_Utils::response([
            'added'        => true,
            'component_id' => $component_id,
            'snippet_id'   => $snippet_id,
        ], 201);
    }


    /** DELETE /components/{component_id}/snippets/{snippet_id} */
    public static function remove_snippet_from_component(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $component_id = Faw_Snippet_API_Utils::get_route_id($request, 'component_id');
        if (is_wp_error($component_id)) {
            return Faw_Snippet_API_Utils::rest_error($component_id);
        }

        $snippet_id = Faw_Snippet_API_Utils::get_route_id($request, 'snippet_id');
        if (is_wp_error($snippet_id)) {
            return Faw_Snippet_API_Utils::rest_error($snippet_id);
        }

        $removed = Faw_Component_Repository::database_remove_snippet_from_component(
            $snippet_id,
            $component_id
        );

        if (is_wp_error($removed)) {
            return Faw_Snippet_API_Utils::rest_error($removed);
        }

        return Faw_Snippet_API_Utils::response([
            'removed'       => true,
            'component_id'  => $component_id,
            'snippet_id'    => $snippet_id,
        ]);
    }


    /** POST /components/{component_id}/snippets/{snippet_id}/move */
    public static function move_snippet_in_component(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $component_id = Faw_Snippet_API_Utils::get_route_id($request, 'component_id');
        if (is_wp_error($component_id)) {
            return Faw_Snippet_API_Utils::rest_error($component_id);
        }

        $snippet_id = Faw_Snippet_API_Utils::get_route_id($request, 'snippet_id');
        if (is_wp_error($snippet_id)) {
            return Faw_Snippet_API_Utils::rest_error($snippet_id);
        }

        $body = Faw_Snippet_API_Utils::get_body_data($request);
        if (is_wp_error($body)) {
            return Faw_Snippet_API_Utils::rest_error($body);
        }

        $body_error = Faw_Snippet_API_Utils::validate_body_fields($body, ['index'], ['index']);
        if (is_wp_error($body_error)) {
            return Faw_Snippet_API_Utils::rest_error($body_error);
        }

        $index = Faw_Snippet_API_Utils::parse_non_negative_integer($body['index']);
        if ($index === null) {
            return Faw_Snippet_API_Utils::rest_error(Faw_Snippet_API_Utils::input_error('faw_invalid_snippet_index', 'Index must be a non-negative integer.'));
        }

        $moved = Faw_Component_Repository::database_move_snippet_in_component(
            $snippet_id,
            $component_id,
            $index
        );

        if (is_wp_error($moved)) {
            return Faw_Snippet_API_Utils::rest_error($moved);
        }

        return Faw_Snippet_API_Utils::response([
            'moved'         => true,
            'component_id'  => $component_id,
            'snippet_id'    => $snippet_id,
            'index'         => $index,
        ]);
    }


    /** PUT /components/{component_id}/snippets/order */
    public static function reorder_component_snippets(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $component_id = Faw_Snippet_API_Utils::get_route_id($request, 'component_id');
        if (is_wp_error($component_id)) {
            return Faw_Snippet_API_Utils::rest_error($component_id);
        }

        $body = Faw_Snippet_API_Utils::get_body_data($request);
        if (is_wp_error($body)) {
            return Faw_Snippet_API_Utils::rest_error($body);
        }

        $body_error = Faw_Snippet_API_Utils::validate_body_fields($body, ['type', 'snippet_ids'], ['type', 'snippet_ids']);
        if (is_wp_error($body_error)) {
            return Faw_Snippet_API_Utils::rest_error($body_error);
        }

        $type = Faw_Snippet_API_Utils::parse_integer($body['type']);
        if ($type === null || Faw_Snippet_Types::get_type_string($type) === null) {
            return Faw_Snippet_API_Utils::rest_error(Faw_Snippet_API_Utils::input_error('faw_invalid_snippet_type', 'A valid snippet type is required.'));
        }

        $snippet_ids = Faw_Snippet_API_Utils::parse_id_list($body['snippet_ids'], 'snippet_ids');
        if (is_wp_error($snippet_ids)) {
            return Faw_Snippet_API_Utils::rest_error($snippet_ids);
        }

        $reordered = Faw_Component_Repository::database_reorder_component_snippets(
            $component_id,
            $type,
            $snippet_ids
        );

        if (is_wp_error($reordered)) {
            return Faw_Snippet_API_Utils::rest_error($reordered);
        }

        return Faw_Snippet_API_Utils::response([
            'reordered'    => true,
            'component_id' => $component_id,
            'type'         => $type,
            'snippet_ids'  => $snippet_ids,
        ]);
    }


    /** POST /components/{component_id}/move */
    public static function move_component(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $component_id = Faw_Snippet_API_Utils::get_route_id($request, 'component_id');
        if (is_wp_error($component_id)) {
            return Faw_Snippet_API_Utils::rest_error($component_id);
        }

        $body = Faw_Snippet_API_Utils::get_body_data($request);
        if (is_wp_error($body)) {
            return Faw_Snippet_API_Utils::rest_error($body);
        }

        $body_error = Faw_Snippet_API_Utils::validate_body_fields($body, ['index'], ['index']);
        if (is_wp_error($body_error)) {
            return Faw_Snippet_API_Utils::rest_error($body_error);
        }

        $index = Faw_Snippet_API_Utils::parse_non_negative_integer($body['index']);
        if ($index === null) {
            return Faw_Snippet_API_Utils::rest_error(Faw_Snippet_API_Utils::input_error('faw_invalid_component_index', 'Index must be a non-negative integer.'));
        }

        $moved = Faw_Component_Repository::database_move_component($component_id, $index);
        if (is_wp_error($moved)) {
            return Faw_Snippet_API_Utils::rest_error($moved);
        }

        return Faw_Snippet_API_Utils::response([
            'moved'        => true,
            'component_id' => $component_id,
            'index'        => $index,
        ]);
    }


    /** PUT /components/order */
    public static function reorder_components(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $body = Faw_Snippet_API_Utils::get_body_data($request);
        if (is_wp_error($body)) {
            return Faw_Snippet_API_Utils::rest_error($body);
        }

        $body_error = Faw_Snippet_API_Utils::validate_body_fields($body, ['component_ids'], ['component_ids']);
        if (is_wp_error($body_error)) {
            return Faw_Snippet_API_Utils::rest_error($body_error);
        }

        $component_ids = Faw_Snippet_API_Utils::parse_id_list($body['component_ids'], 'component_ids');
        if (is_wp_error($component_ids)) {
            return Faw_Snippet_API_Utils::rest_error($component_ids);
        }

        $reordered = Faw_Component_Repository::database_reorder_components($component_ids);
        if (is_wp_error($reordered)) {
            return Faw_Snippet_API_Utils::rest_error($reordered);
        }

        return Faw_Snippet_API_Utils::response([
            'reordered'     => true,
            'component_ids' => $component_ids,
        ]);
    }
}
