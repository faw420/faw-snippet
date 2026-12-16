<?php
if (! defined('ABSPATH')) {
    exit;
}


require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-database-manager.php';
require_once FAW_SNIPPET_PATH . 'includes/cache/class-faw-execution-plan-cache.php';
require_once FAW_SNIPPET_PATH . 'includes/condition/class-faw-condition-resolver.php';
require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-snippet-repository.php';
require_once FAW_SNIPPET_PATH . 'includes/storage/class-faw-component-repository.php';


/**
 * Builds the final active snippet list from the cached execution plan.
 *
 * The execution plan contains ordering and activation metadata. Conditions
 * are retrieved from their owning repositories and evaluated for each request.
 */
class Faw_Active_List_Builder
{
    private const TYPE_BUCKETS = [
        'php',
        'js',
        'css',
        'embed_php',
    ];

    /**
     * Request-level active list cache.
     *
     * @var array<string, array<int, int>>|null
     */
    private static ?array $active_list = null;


    /**
     * Build the final active snippet list.
     *
     * A snippet is active when either:
     * - it belongs to at least one active component; or
     * - it is enabled for standalone execution and its own conditions pass.
     *
     * Component activation takes priority and bypasses the snippet's own
     * enabled state and conditions, as defined by FAW Snippet's activation rules.
     *
     * @return array<string, array<int, int>>|WP_Error
     */
    public static function build(): array|WP_Error
    {
        if (self::$active_list !== null) {
            return self::$active_list;
        }

        /* -----------------------------------------------------------------
         * 1. Retrieve the ordered execution plan.
         * ----------------------------------------------------------------- */

        $execution_plan = Faw_Execution_Plan_Cache::get_execution_plan();

        if (is_wp_error($execution_plan)) {
            return $execution_plan;
        }

        if (! is_array($execution_plan)) {
            return new WP_Error(
                'faw_invalid_execution_plan',
                'The execution plan has an invalid format.'
            );
        }

        /* -----------------------------------------------------------------
         * 2. Validate buckets and collect IDs requiring conditions.
         * ----------------------------------------------------------------- */

        $component_ids = $execution_plan['component_ids'] ?? [];

        if (! is_array($component_ids)) {
            return new WP_Error(
                'faw_invalid_execution_plan',
                'The execution plan contains an invalid component ID list.'
            );
        }

        $component_ids = Faw_Database_Manager::normalize_ids($component_ids);
        $snippet_ids = [];

        foreach (self::TYPE_BUCKETS as $type) {
            $bucket = $execution_plan[$type] ?? null;

            if (
                ! is_array($bucket) ||
                ! isset($bucket['order']) ||
                ! is_array($bucket['order'])
            ) {
                return new WP_Error(
                    'faw_invalid_execution_plan',
                    sprintf('The execution plan has an invalid %s bucket.', $type)
                );
            }

            $standalone_enabled = $bucket['standalone_enabled'] ?? [];
            $snippet_components = $bucket['snippet_components'] ?? [];

            if (! is_array($standalone_enabled) || ! is_array($snippet_components)) {
                return new WP_Error(
                    'faw_invalid_execution_plan',
                    sprintf('The execution plan metadata for %s is invalid.', $type)
                );
            }

            $snippet_ids = array_merge(
                $snippet_ids,
                array_keys($standalone_enabled)
            );
        }

        $snippet_ids = Faw_Database_Manager::normalize_ids($snippet_ids);

        /* -----------------------------------------------------------------
         * 3. Retrieve conditions from their owning repositories.
         * ----------------------------------------------------------------- */

        $snippet_conditions = Faw_Snippet_Repository::get_conditions_by_ids(
            $snippet_ids
        );

        if (is_wp_error($snippet_conditions)) {
            return $snippet_conditions;
        }

        $component_conditions = Faw_Component_Repository::get_component_conditions_by_ids(
            $component_ids
        );

        if (is_wp_error($component_conditions)) {
            return $component_conditions;
        }

        /* -----------------------------------------------------------------
         * 4. Evaluate each component's conditions once per request.
         * ----------------------------------------------------------------- */

        $active_components = [];

        foreach ($component_ids as $component_id) {
            if (! array_key_exists($component_id, $component_conditions)) {
                return new WP_Error(
                    'faw_missing_component_conditions',
                    sprintf('Conditions for component %d were not returned.', $component_id)
                );
            }

            if (Faw_Condition_Resolver::resolve($component_conditions[$component_id])) {
                $active_components[$component_id] = true;
            }
        }

        /* -----------------------------------------------------------------
         * 5. Build the final list in the execution plan's existing order.
         * ----------------------------------------------------------------- */

        $active_list = array_fill_keys(self::TYPE_BUCKETS, []);

        foreach (self::TYPE_BUCKETS as $type) {
            $bucket = $execution_plan[$type];
            $added_snippets = [];

            foreach ($bucket['order'] as $raw_snippet_id) {
                $snippet_id = absint($raw_snippet_id);

                if ($snippet_id === 0 || isset($added_snippets[$snippet_id])) {
                    continue;
                }

                /* ---------------------------------------------------------
                 * 5A. Check whether an active component activates this snippet.
                 * ------------------------------------------------------ */

                $activated_by_component = false;
                $snippet_component_ids = $bucket['snippet_components'][$snippet_id] ?? [];

                if (! is_array($snippet_component_ids)) {
                    return new WP_Error(
                        'faw_invalid_execution_plan',
                        sprintf('Component references for snippet %d are invalid.', $snippet_id)
                    );
                }

                foreach ($snippet_component_ids as $component_id) {
                    $component_id = absint($component_id);

                    if (isset($active_components[$component_id])) {
                        $activated_by_component = true;
                        break;
                    }
                }

                /* ---------------------------------------------------------
                 * 5B. Component activation bypasses standalone settings.
                 * ------------------------------------------------------ */

                if ($activated_by_component) {
                    $active_list[$type][] = $snippet_id;
                    $added_snippets[$snippet_id] = true;
                    continue;
                }

                /* ---------------------------------------------------------
                 * 5C. Check standalone eligibility.
                 * ------------------------------------------------------ */

                if (empty($bucket['standalone_enabled'][$snippet_id])) {
                    continue;
                }

                /* ---------------------------------------------------------
                 * 5D. Evaluate standalone snippet conditions.
                 * ------------------------------------------------------ */

                if (! array_key_exists($snippet_id, $snippet_conditions)) {
                    return new WP_Error(
                        'faw_missing_snippet_conditions',
                        sprintf('Conditions for snippet %d were not returned.', $snippet_id)
                    );
                }

                if (Faw_Condition_Resolver::resolve($snippet_conditions[$snippet_id])) {
                    $active_list[$type][] = $snippet_id;
                    $added_snippets[$snippet_id] = true;
                }
            }
        }

        return self::$active_list = $active_list;
    }


    /** Clear the request-level active list cache. */
    public static function reset(): void
    {
        self::$active_list = null;
    }
}
