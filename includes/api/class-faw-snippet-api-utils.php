<?php
if (! defined('ABSPATH')) {
    exit;
}

/**
 * Shared request validation, parsing, and REST response helpers.
 *
 * Keep HTTP utilities here so snippet and component endpoints do not duplicate
 * validation or response behavior.
 */
class Faw_Snippet_API_Utils
{
    public const MAX_PER_PAGE = 100;
    public const MAX_PAGE = 10000;
    public const MAX_SEARCH_LENGTH = 100;
    public const MAX_NAME_LENGTH = 255;
    public const MAX_SLUG_LENGTH = 191;
    public const MAX_CONDITIONS_BYTES = 32768;
    public const MAX_ORDER_ITEMS = 1000;
    public const MAX_SOURCE_BYTES = 2097152; // 2 MiB.


    /** Read and validate common list filters for the two repositories. */
    public static function get_list_arguments(WP_REST_Request $request, bool $include_type): array|WP_Error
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
    public static function get_body_data(WP_REST_Request $request): array|WP_Error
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
    public static function validate_body_fields(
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
    public static function sanitize_required_text($value, string $field, int $max_length): string|WP_Error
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
    public static function sanitize_slug($value): string|WP_Error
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
    public static function parse_conditions(array $body, string $field): array|null|WP_Error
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
    public static function parse_integer($value): ?int
    {
        if (! is_int($value) && ! is_string($value)) {
            return null;
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT);

        return $integer === false ? null : (int) $integer;
    }


    /** Parse a positive integer ID. */
    public static function parse_positive_integer($value): ?int
    {
        $integer = self::parse_integer($value);

        return $integer !== null && $integer > 0 ? $integer : null;
    }


    /** Parse a non-negative ordering index. */
    public static function parse_non_negative_integer($value): ?int
    {
        $integer = self::parse_integer($value);

        return $integer !== null && $integer >= 0 ? $integer : null;
    }


    /** Parse supported boolean representations. */
    public static function parse_enabled($value): ?bool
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
    public static function parse_id_list($value, string $field): array|WP_Error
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
    public static function get_route_id(WP_REST_Request $request, string $parameter): int|WP_Error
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
    public static function text_length(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }


    /* ---------------------------------------------------------------------
     * REST response helpers
     * ------------------------------------------------------------------ */

    /** Wrap successful responses and prevent caching of administrative data. */
    public static function response($data, int $status = 200): WP_REST_Response
    {
        $response = new WP_REST_Response($data, $status);
        $response->header('Cache-Control', 'private, no-store, max-age=0');
        $response->header('X-Content-Type-Options', 'nosniff');

        return $response;
    }


    /** Return repository results as a REST response or normalized REST error. */
    public static function finish_result($result): WP_REST_Response|WP_Error
    {
        if (is_wp_error($result)) {
            return self::rest_error($result);
        }

        return self::response($result);
    }


    /** Create a client-input error with HTTP 400. */
    public static function input_error(string $code, string $message): WP_Error
    {
        return new WP_Error($code, $message, ['status' => 400]);
    }


    /** Create a not-found error with HTTP 404. */
    public static function not_found_error(string $code, string $message): WP_Error
    {
        return new WP_Error($code, $message, ['status' => 404]);
    }


    /**
     * Ensure repository errors have a suitable HTTP status.
     * Unknown database failures default to 500; internal SQL details are not
     * returned to the client by the repositories.
     */
    public static function rest_error(WP_Error $error): WP_Error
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
    public static function status_for_error(string $code, string $message): int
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
