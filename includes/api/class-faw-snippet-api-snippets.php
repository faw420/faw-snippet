<?php
if (! defined('ABSPATH')) {
    exit;
}

/** REST callbacks for individual snippets and their source files. */
class Faw_Snippet_API_Snippets
{

    /** GET /snippets */
    public static function get_snippets(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $args = Faw_Snippet_API_Utils::get_list_arguments($request, true);

        if (is_wp_error($args)) {
            return Faw_Snippet_API_Utils::rest_error($args);
        }

        $result = Faw_Snippet_Repository::database_get_all_snippets($args);

        return Faw_Snippet_API_Utils::finish_result($result);
    }


    /** POST /snippets */
    public static function create_snippet(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $body = Faw_Snippet_API_Utils::get_body_data($request);

        if (is_wp_error($body)) {
            return Faw_Snippet_API_Utils::rest_error($body);
        }

        $body_error = Faw_Snippet_API_Utils::validate_body_fields(
            $body,
            ['name', 'slug', 'type', 'enabled', 'conditions'],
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

        $type = Faw_Snippet_API_Utils::parse_integer($body['type'] ?? Faw_Snippet_Types::PHP);
        if ($type === null || Faw_Snippet_Types::get_type_string($type) === null) {
            return Faw_Snippet_API_Utils::rest_error(Faw_Snippet_API_Utils::input_error(
                'faw_invalid_snippet_type',
                'The type must be one of the supported snippet types.'
            ));
        }

        $enabled = Faw_Snippet_API_Utils::parse_enabled($body['enabled'] ?? true);
        if ($enabled === null) {
            return Faw_Snippet_API_Utils::rest_error(Faw_Snippet_API_Utils::input_error(
                'faw_invalid_snippet_enabled',
                'The enabled value must be true, false, 1, or 0.'
            ));
        }

        $conditions = Faw_Snippet_API_Utils::parse_conditions($body, 'conditions');
        if (is_wp_error($conditions)) {
            return Faw_Snippet_API_Utils::rest_error($conditions);
        }

        $snippet_id = Faw_Snippet_Repository::database_insert_snippet(
            $name,
            $slug,
            $type,
            $enabled ? 1 : 0,
            $conditions
        );

        if (is_wp_error($snippet_id)) {
            return Faw_Snippet_API_Utils::rest_error($snippet_id);
        }

        $snippet = Faw_Snippet_Repository::database_get_snippet($snippet_id);

        if (is_wp_error($snippet)) {
            return Faw_Snippet_API_Utils::rest_error($snippet);
        }

        return Faw_Snippet_API_Utils::response(['snippet' => $snippet], 201);
    }


    /** GET /snippets/{snippet_id} */
    public static function get_snippet(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $snippet_id = Faw_Snippet_API_Utils::get_route_id($request, 'snippet_id');

        if (is_wp_error($snippet_id)) {
            return Faw_Snippet_API_Utils::rest_error($snippet_id);
        }

        $snippet = Faw_Snippet_Repository::database_get_snippet($snippet_id);

        if ($snippet === null) {
            return Faw_Snippet_API_Utils::rest_error(Faw_Snippet_API_Utils::not_found_error('faw_snippet_not_found', 'Snippet does not exist.'));
        }

        if (is_wp_error($snippet)) {
            return Faw_Snippet_API_Utils::rest_error($snippet);
        }

        return Faw_Snippet_API_Utils::response(['snippet' => $snippet]);
    }


    /** PATCH/PUT /snippets/{snippet_id} */
    public static function update_snippet(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $snippet_id = Faw_Snippet_API_Utils::get_route_id($request, 'snippet_id');
        if (is_wp_error($snippet_id)) {
            return Faw_Snippet_API_Utils::rest_error($snippet_id);
        }

        $body = Faw_Snippet_API_Utils::get_body_data($request);
        if (is_wp_error($body)) {
            return Faw_Snippet_API_Utils::rest_error($body);
        }

        // Slug and type are immutable here because they affect source-file lookup.
        $body_error = Faw_Snippet_API_Utils::validate_body_fields($body, ['name', 'enabled', 'conditions']);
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

        if (array_key_exists('enabled', $body)) {
            $enabled = Faw_Snippet_API_Utils::parse_enabled($body['enabled']);
            if ($enabled === null) {
                return Faw_Snippet_API_Utils::rest_error(Faw_Snippet_API_Utils::input_error(
                    'faw_invalid_snippet_enabled',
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

        $updated = Faw_Snippet_Repository::database_update_snippet($snippet_id, $data);
        if (is_wp_error($updated)) {
            return Faw_Snippet_API_Utils::rest_error($updated);
        }

        $snippet = Faw_Snippet_Repository::database_get_snippet($snippet_id);
        if (is_wp_error($snippet)) {
            return Faw_Snippet_API_Utils::rest_error($snippet);
        }

        return Faw_Snippet_API_Utils::response(['snippet' => $snippet]);
    }


    /** DELETE /snippets/{snippet_id} */
    public static function delete_snippet(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $snippet_id = Faw_Snippet_API_Utils::get_route_id($request, 'snippet_id');
        if (is_wp_error($snippet_id)) {
            return Faw_Snippet_API_Utils::rest_error($snippet_id);
        }

        $deleted = Faw_Snippet_Repository::database_delete_snippet($snippet_id);
        if (is_wp_error($deleted)) {
            return Faw_Snippet_API_Utils::rest_error($deleted);
        }

        return Faw_Snippet_API_Utils::response([
            'deleted'    => true,
            'snippet_id' => $snippet_id,
        ]);
    }


    /**
     * GET /snippets/{snippet_id}/source
     *
     * Reads source through Faw_File_Manager. The file manager must implement:
     * read_snippet_source(string $slug, int $type): string|WP_Error
     */
    public static function get_snippet_source(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $snippet_id = Faw_Snippet_API_Utils::get_route_id($request, 'snippet_id');
        if (is_wp_error($snippet_id)) {
            return Faw_Snippet_API_Utils::rest_error($snippet_id);
        }

        $snippet = Faw_Snippet_Repository::database_get_snippet($snippet_id);
        if (is_wp_error($snippet)) {
            return Faw_Snippet_API_Utils::rest_error($snippet);
        }
        if ($snippet === null) {
            return Faw_Snippet_API_Utils::rest_error(
                Faw_Snippet_API_Utils::not_found_error('faw_snippet_not_found', 'Snippet does not exist.')
            );
        }

        $source = Faw_File_Manager::read_snippet_source(
            (string) $snippet['slug'],
            (int) $snippet['type']
        );

        if (is_wp_error($source)) {
            return Faw_Snippet_API_Utils::rest_error($source);
        }

        if (! is_string($source)) {
            return Faw_Snippet_API_Utils::rest_error(new WP_Error(
                'faw_invalid_source_result',
                'The file manager returned an invalid source value.',
                ['status' => 500]
            ));
        }

        return Faw_Snippet_API_Utils::response([
            'snippet_id' => $snippet_id,
            'code'       => $source,
        ]);
    }


    /**
     * PUT /snippets/{snippet_id}/source
     *
     * Receives raw text/plain source, retrieves the snippet's trusted slug/type,
     * and delegates filesystem work to:
     * write_snippet_source(string $slug, int $type, string $source): true|WP_Error
     */
    public static function update_snippet_source(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $snippet_id = Faw_Snippet_API_Utils::get_route_id($request, 'snippet_id');
        if (is_wp_error($snippet_id)) {
            return Faw_Snippet_API_Utils::rest_error($snippet_id);
        }

        $content_type = $request->get_header('content-type');
        $media_type = strtolower(trim(explode(';', (string) $content_type, 2)[0]));

        if ($media_type !== 'text/plain') {
            return Faw_Snippet_API_Utils::rest_error(new WP_Error(
                'faw_invalid_source_content_type',
                'Source code must be sent with Content-Type: text/plain.',
                ['status' => 415]
            ));
        }

        // Source code is intentionally not sanitized or decoded. Preserve it exactly.
        $source = $request->get_body();

        if (! is_string($source)) {
            return Faw_Snippet_API_Utils::rest_error(Faw_Snippet_API_Utils::input_error(
                'faw_invalid_source',
                'The source-code body must be text.'
            ));
        }

        if (strlen($source) > Faw_Snippet_API_Utils::MAX_SOURCE_BYTES) {
            return Faw_Snippet_API_Utils::rest_error(new WP_Error(
                'faw_source_too_large',
                'Source code cannot exceed 2 MiB.',
                ['status' => 413]
            ));
        }

        if (strpos($source, "\0") !== false || preg_match('//u', $source) !== 1) {
            return Faw_Snippet_API_Utils::rest_error(Faw_Snippet_API_Utils::input_error(
                'faw_invalid_source_encoding',
                'Source code must be valid UTF-8 text without null bytes.'
            ));
        }

        // Resolve the trusted slug and type here. The File Manager remains
        // filesystem-only and does not query the database.
        $snippet = Faw_Snippet_Repository::database_get_snippet($snippet_id);

        if (is_wp_error($snippet)) {
            return Faw_Snippet_API_Utils::rest_error($snippet);
        }

        if ($snippet === null) {
            return Faw_Snippet_API_Utils::rest_error(
                Faw_Snippet_API_Utils::not_found_error('faw_snippet_not_found', 'Snippet does not exist.')
            );
        }

        $written = Faw_File_Manager::write_snippet_source(
            (string) $snippet['slug'],
            (int) $snippet['type'],
            $source
        );

        if (is_wp_error($written)) {
            return Faw_Snippet_API_Utils::rest_error($written);
        }

        if ($written !== true) {
            return Faw_Snippet_API_Utils::rest_error(new WP_Error(
                'faw_source_write_failed',
                'Could not save the snippet source file.',
                ['status' => 500]
            ));
        }

        return Faw_Snippet_API_Utils::response([
            'saved'      => true,
            'snippet_id' => $snippet_id,
            'bytes'      => strlen($source),
        ]);
    }
}
