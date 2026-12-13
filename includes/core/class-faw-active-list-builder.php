<?php
if (! defined('ABSPATH')) {
    exit;
}


require_once FAW_SNIPPET_PATH . 'includes/cache/class-faw-execution-plan-cache.php';
require_once FAW_SNIPPET_PATH . 'includes/condition/class-faw-condition-resolver.php';


class Faw_Active_List_Builder
{
    private const TYPE_BUCKETS = [
        'php',
        'js',
        'css',
        'embed_php',
    ];


    /**
     * Build the final active snippet list.
     *
     * @return array|WP_Error
     */
    public static function build(): array|WP_Error
    {
        /*
         * 1. Retrieve the cached ordered execution plan.
         */

        $execution_plan = Faw_Execution_Plan_Cache::get_execution_plan();

        if (is_wp_error($execution_plan)) {
            return $execution_plan;
        }


        /*
         * 2. Evaluate component conditions.
         *
         * Each component is evaluated only once.
         */

        $active_components = [];

        foreach ($execution_plan['component_ids'] as $component_id) {

            $conditions = $execution_plan['component_conditions'][$component_id]
                ?? null;

            if (Faw_Condition_Resolver::resolve($conditions)) {
                $active_components[$component_id] = true;
            }
        }


        /*
         * 3. Prepare the final active list.
         */

        $active_list = array_fill_keys(
            self::TYPE_BUCKETS,
            []
        );


        /*
         * 4. Evaluate snippets in their predefined order.
         */

        foreach (self::TYPE_BUCKETS as $type) {

            $bucket = $execution_plan[$type];

            foreach ($bucket['order'] as $snippet_id) {

                $snippet_id = (int) $snippet_id;

                /*
                 * 4A. Check component activation.
                 */

                $activated_by_component = false;

                foreach (
                    $bucket['snippet_components'][$snippet_id] ?? []
                    as $component_id
                ) {

                    if (isset($active_components[$component_id])) {
                        $activated_by_component = true;
                        break;
                    }
                }


                /*
                 * 4B. Component activation takes priority.
                 *
                 * The snippet's own enabled status and conditions
                 * are ignored when an active component contains it.
                 */

                if ($activated_by_component) {
                    $active_list[$type][] = $snippet_id;
                    continue;
                }


                /*
                 * 4C. Check standalone eligibility.
                 */

                if (! isset($bucket['standalone_enabled'][$snippet_id])) {
                    continue;
                }


                /*
                 * 4D. Evaluate standalone snippet conditions.
                 */

                $conditions = $bucket['snippet_conditions'][$snippet_id]
                    ?? null;

                if (Faw_Condition_Resolver::resolve($conditions)) {
                    $active_list[$type][] = $snippet_id;
                }
            }
        }


        return $active_list;
    }
}
