<?php
if (! defined('ABSPATH')) {
    exit;
}

require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-database-manager.php';
require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-snippet-repository.php';

/**
 * REST API endpoints for snippet records.
 *
 * The API layer owns HTTP validation, authorization, and response formatting.
 * Faw_Snippet_Repository owns snippet database operations.
 */
class Faw_Snippet_API
{
    private const REST_NAMESPACE = 'faw-snippet/v1';
    private const MAX_PER_PAGE = 100;
    private const MAX_PAGE = 10000;
    private const MAX_SEARCH_LENGTH = 100;


    /** Register this API's WordPress hooks. */
    public static function init(): void
    {
        add_action('rest_api_init', [self::class, 'register_routes']);
    }


    /** Register snippet routes. */
    public static function register_routes(): void
    {
        register_rest_route(
            self::REST_NAMESPACE,
            '/snippets',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [self::class, 'get_snippets'],
                    'permission_callback' => [self::class, 'permissions_check'],
                    'args'                => [
                        'page' => [
                            'default'           => 1,
                            'sanitize_callback' => [self::class, 'sanitize_integer_parameter'],
                            'validate_callback' => [self::class, 'validate_page'],
                        ],
                        'per_page' => [
                            'default'           => 20,
                            'sanitize_callback' => [self::class, 'sanitize_integer_parameter'],
                            'validate_callback' => [self::class, 'validate_per_page'],
                        ],
                        'search' => [
                            'default'           => '',
                            'sanitize_callback' => [self::class, 'sanitize_search_parameter'],
                            'validate_callback' => [self::class, 'validate_search'],
                        ],
                        'type' => [
                            'required'          => false,
                            'sanitize_callback' => [self::class, 'sanitize_integer_parameter'],
                            'validate_callback' => [self::class, 'validate_type'],
                        ],
                        'enabled' => [
                            'required'          => false,
                            'validate_callback' => [self::class, 'validate_enabled'],
                        ],
                    ],
                ],
            ]
        );
    }


    /**
     * Only administrators with the capability to manage site options may
     * retrieve snippet metadata.
     *
     * WordPress REST cookie authentication also requires a valid REST nonce.
     */
    public static function permissions_check(): bool
    {
        return current_user_can('manage_options');
    }


    /** Return the paginated and filtered snippet list. */
    public static function get_snippets(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $query_args = [
            'page'     => (int) $request->get_param('page'),
            'per_page' => (int) $request->get_param('per_page'),
            'search'   => (string) $request->get_param('search'),
        ];

        if ($request->has_param('type')) {
            $query_args['type'] = (int) $request->get_param('type');
        }

        if ($request->has_param('enabled')) {
            $enabled = self::parse_enabled($request->get_param('enabled'));

            // Defense in depth: route validation should already reject this.
            if ($enabled === null) {
                return new WP_Error(
                    'faw_invalid_enabled_parameter',
                    'The enabled parameter must be true, false, 1, or 0.',
                    ['status' => 400]
                );
            }

            $query_args['enabled'] = $enabled;
        }

        $snippets = Faw_Snippet_Repository::database_get_all_snippets($query_args);

        if (is_wp_error($snippets)) {
            return $snippets;
        }

        $response = rest_ensure_response($snippets);

        // Snippet metadata is administrative data and should not be cached by
        // browsers or shared intermediary caches.
        $response->header('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }


    /**
     * Preserve malformed input for validation instead of coercing it.
     * In particular, absint() would turn a negative value such as -1 into 1.
     */
    public static function sanitize_integer_parameter($value)
    {
        if (is_int($value)) {
            return $value;
        }

        if (! is_string($value) || ! preg_match('/^-?[0-9]+$/D', $value)) {
            return $value;
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT);

        return $integer === false ? $value : $integer;
    }


    /** Sanitize search text without silently accepting arrays or objects. */
    public static function sanitize_search_parameter($value)
    {
        if (! is_string($value)) {
            return $value;
        }

        return sanitize_text_field($value);
    }


    /** Validate a positive page number within the supported pagination range. */
    public static function validate_page($value): bool
    {
        $page = self::validated_integer($value);

        return $page !== null
            && $page >= 1
            && $page <= self::MAX_PAGE;
    }


    /** Validate a page size between 1 and MAX_PER_PAGE. */
    public static function validate_per_page($value): bool
    {
        $per_page = self::validated_integer($value);

        return $per_page !== null
            && $per_page >= 1
            && $per_page <= self::MAX_PER_PAGE;
    }


    /** Ensure search is a string with a bounded length. */
    public static function validate_search($value): bool
    {
        if (! is_string($value)) {
            return false;
        }

        if (function_exists('mb_strlen')) {
            return mb_strlen($value, 'UTF-8') <= self::MAX_SEARCH_LENGTH;
        }

        return strlen($value) <= (self::MAX_SEARCH_LENGTH * 4);
    }


    /** Validate a snippet type against the supported type constants. */
    public static function validate_type($value): bool
    {
        $type = self::validated_integer($value);

        return $type !== null
            && Faw_Snippet_Types::get_type_string($type) !== null;
    }


    /** Accept common REST query-string representations of true and false. */
    public static function validate_enabled($value): bool
    {
        return in_array(
            $value,
            [true, false, 1, 0, '1', '0', 'true', 'false'],
            true
        );
    }


    /** Convert a validated enabled parameter to a strict boolean. */
    private static function parse_enabled($value): ?bool
    {
        if (in_array($value, [true, 1, '1', 'true'], true)) {
            return true;
        }

        if (in_array($value, [false, 0, '0', 'false'], true)) {
            return false;
        }

        return null;
    }


    /** Parse an integer without accepting partial numeric strings. */
    private static function validated_integer($value): ?int
    {
        if (! is_int($value) && ! is_string($value)) {
            return null;
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT);

        return $integer === false ? null : (int) $integer;
    }
}
