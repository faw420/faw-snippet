<?php
if (! defined('ABSPATH')) {
    exit;
}


class Faw_Ordered_List_Builder
{
    private const TYPE_BUCKETS = [
        'php',
        'js',
        'css',
        'embed_php',
    ];


    /**
     * Build the complete execution plan.
     *
     * @return array|WP_Error
     */
    public static function build(): array|WP_Error
    {
        global $wpdb;

        /*
         * 1. Get database table names.
         */

        $snippets_table = Faw_Database_Schema::get_table_name();
        $components_table = Faw_Database_Schema::get_components_table_name();
        $dependencies_table = Faw_Database_Schema::get_snippet_dependencies_table_name();


        /*
         * 2. Retrieve required database information.
         */

        $snippet_rows = self::get_rows(
            "SELECT id, type, enabled
             FROM `{$snippets_table}`",
            'Could not retrieve snippets.'
        );

        if (is_wp_error($snippet_rows)) {
            return $snippet_rows;
        }


        $component_rows = self::get_rows(
            "SELECT id, enabled, position
             FROM `{$components_table}`",
            'Could not retrieve components.'
        );

        if (is_wp_error($component_rows)) {
            return $component_rows;
        }


        $dependency_rows = self::get_rows(
            "SELECT component_id, snippet_id, position
             FROM `{$dependencies_table}`
             ORDER BY component_id ASC, position ASC, snippet_id ASC",
            'Could not retrieve snippet memberships.'
        );

        if (is_wp_error($dependency_rows)) {
            return $dependency_rows;
        }


        /*
         * 3. Organize snippets by ID and type.
         */

        $snippets = [];

        $standalone_enabled = array_fill_keys(
            self::TYPE_BUCKETS,
            []
        );

        foreach ($snippet_rows as $row) {

            $snippet_id = (int) $row['id'];

            $type = Faw_Snippet_Types::get_type_string(
                (int) $row['type']
            );

            if ($type === null) {
                return new WP_Error(
                    'faw_invalid_snippet_type',
                    "Snippet {$snippet_id} has an invalid type."
                );
            }

            // Store the snippet's type for membership lookup.
            $snippets[$snippet_id] = $type;

            // Store snippets eligible for standalone activation.
            if ((int) $row['enabled'] === 1) {
                $standalone_enabled[$type][$snippet_id] = true;
            }
        }


        /*
         * 4. Organize components.
         */

        $components = [];

        foreach ($component_rows as $row) {

            $component_id = (int) $row['id'];

            $components[$component_id] = [
                'enabled'  => (int) $row['enabled'] === 1,
                'position' => (int) $row['position'],
            ];
        }


        /*
         * 5. Prepare the component sequences and
         * snippet-to-component relationships.
         */

        $component_sequences = array_fill_keys(
            self::TYPE_BUCKETS,
            []
        );

        $snippet_components = array_fill_keys(
            self::TYPE_BUCKETS,
            []
        );

        $used_component_ids = [];


        /*
         * 6. Read each membership row.
         */

        foreach ($dependency_rows as $row) {

            $component_id = (int) $row['component_id'];
            $snippet_id = (int) $row['snippet_id'];

            // Validate component reference.
            if (! array_key_exists($component_id, $components)) {
                return new WP_Error(
                    'faw_missing_dependency_component',
                    "Membership references missing component {$component_id}."
                );
            }

            // Validate snippet reference.
            if (! array_key_exists($snippet_id, $snippets)) {
                return new WP_Error(
                    'faw_missing_dependency_snippet',
                    "Membership references missing snippet {$snippet_id}."
                );
            }

            // Ignore disabled components.
            if (! $components[$component_id]['enabled']) {
                continue;
            }

            $type = $snippets[$snippet_id];

            // Add snippet to its component's sequence.
            // SQL has already sorted these by position.
            $component_sequences[$type][$component_id][] = $snippet_id;

            // Record which enabled components contain this snippet.
            $snippet_components[$type][$snippet_id][] = $component_id;

            // Remember this component for runtime condition evaluation.
            $used_component_ids[$component_id] = true;
        }


        /*
         * 7. Build the final list for each snippet type.
         */

        $execution_plan = [];

        foreach (self::TYPE_BUCKETS as $type) {

            /*
             * 7A. Merge all component sequences.
             */

            $merge_result = self::merge_component_sequences(
                $component_sequences[$type],
                $components
            );

            if (is_wp_error($merge_result)) {
                return $merge_result;
            }

            $ordered_ids = $merge_result['order'];


            /*
             * 7B. Append standalone-enabled snippets
             * that aren't already in the ordered list.
             */

            $already_ordered = array_fill_keys(
                $ordered_ids,
                true
            );

            $standalone_ids = array_keys(
                $standalone_enabled[$type]
            );

            sort($standalone_ids, SORT_NUMERIC);

            foreach ($standalone_ids as $snippet_id) {

                if (! isset($already_ordered[$snippet_id])) {

                    $ordered_ids[] = $snippet_id;

                    $already_ordered[$snippet_id] = true;
                }

                // Every ordered snippet must have a relationship entry.
                // Standalone-only snippets get an empty component list.
                $snippet_components[$type][$snippet_id] ??= [];
            }


            /*
             * 7C. Build the final type bucket.
             */

            $execution_plan[$type] = [
                'order' => $ordered_ids,

                'snippet_components' => array_intersect_key(
                    $snippet_components[$type],
                    array_fill_keys($ordered_ids, true)
                ),

                'standalone_enabled' => $standalone_enabled[$type],

                'conflicts' => $merge_result['conflicts'],
            ];
        }


        /*
         * 8. Sort enabled components that need
         * condition evaluation at runtime.
         */

        $execution_plan['component_ids'] = self::sort_components_by_priority(
            array_keys($used_component_ids),
            $components
        );


        return $execution_plan;
    }


    /**
     * Retrieve database rows and handle errors.
     *
     * @return array|WP_Error
     */
    private static function get_rows(
        string $query,
        string $error_message
    ): array|WP_Error {

        global $wpdb;

        $rows = $wpdb->get_results($query, ARRAY_A);

        if ($wpdb->last_error !== '') {
            return new WP_Error(
                'faw_database_query_failed',
                $error_message
            );
        }

        return $rows ?? [];
    }


    /**
     * Sort component IDs by priority.
     *
     * Lower position = higher priority.
     * If positions tie, higher component ID wins.
     */
    private static function sort_components_by_priority(
        array $component_ids,
        array $components
    ): array {

        usort(
            $component_ids,
            static function (int $left, int $right) use ($components): int {

                $position_comparison =
                    $components[$left]['position'] <=>
                    $components[$right]['position'];

                if ($position_comparison !== 0) {
                    return $position_comparison;
                }

                return $right <=> $left;
            }
        );

        return $component_ids;
    }


    /**
     * Merge component sequences using a directed graph.
     *
     * Higher-priority components are processed first.
     * Only edges that create cycles are rejected.
     *
     * @return array|WP_Error
     */
    private static function merge_component_sequences(
        array $component_sequences,
        array $components
    ): array|WP_Error {

        $component_ids = self::sort_components_by_priority(
            array_keys($component_sequences),
            $components
        );


        $graph = [];
        $incoming = [];
        $edge_sources = [];
        $conflicts = [];


        /*
         * 1. Register all snippet IDs as graph nodes.
         */

        foreach ($component_ids as $component_id) {

            foreach ($component_sequences[$component_id] as $snippet_id) {

                if (! isset($graph[$snippet_id])) {

                    $graph[$snippet_id] = [];
                    $incoming[$snippet_id] = 0;
                }
            }
        }


        /*
         * 2. Add ordering edges.
         */

        foreach ($component_ids as $component_id) {

            $sequence = $component_sequences[$component_id];

            $sequence_count = count($sequence);

            for ($i = 0; $i < $sequence_count - 1; $i++) {

                $before = (int) $sequence[$i];
                $after = (int) $sequence[$i + 1];


                // An existing edge already satisfies this requirement.
                if (isset($graph[$before][$after])) {

                    $edge_sources[$before][$after][$component_id] = true;

                    continue;
                }


                /*
                 * Check whether adding before -> after
                 * would create a cycle.
                 */

                $blocking_path = self::find_path(
                    $graph,
                    $after,
                    $before
                );


                if ($blocking_path !== null) {

                    $conflicts[] = [
                        'component_id' => $component_id,
                        'before' => $before,
                        'after' => $after,
                        'blocking_path' => $blocking_path,
                        'blocking_component_ids' => self::get_path_sources(
                            $blocking_path,
                            $edge_sources
                        ),
                    ];

                    continue;
                }


                // Accept the edge.
                $graph[$before][$after] = true;

                $incoming[$after]++;

                $edge_sources[$before][$after][$component_id] = true;
            }
        }


        /*
         * 3. Topological sort using Kahn's algorithm.
         */

        $ready = new SplQueue();

        // Start with snippets that have no incoming edges.
        foreach (array_keys($graph) as $snippet_id) {

            if ($incoming[$snippet_id] === 0) {
                $ready->enqueue($snippet_id);
            }
        }


        $ordered_ids = [];

        while (! $ready->isEmpty()) {

            $current = $ready->dequeue();

            $ordered_ids[] = $current;

            // Unlock snippets that depend on the current snippet.
            foreach (array_keys($graph[$current]) as $next) {

                $incoming[$next]--;

                if ($incoming[$next] === 0) {
                    $ready->enqueue($next);
                }
            }
        }


        // Every node must be processed.
        if (count($ordered_ids) !== count($graph)) {

            return new WP_Error(
                'faw_graph_cycle',
                'The final execution graph contains a cycle.'
            );
        }


        return [
            'order' => $ordered_ids,
            'conflicts' => $conflicts,
        ];
    }


    /**
     * Find a directed path using iterative depth-first search.
     *
     * Returns the path from start to target, or null.
     */
    private static function find_path(
        array $graph,
        int $start,
        int $target
    ): ?array {

        if ($start === $target) {
            return [$start];
        }

        $stack = [$start];

        // Parent tracking also acts as a visited lookup.
        $parent = [
            $start => null,
        ];

        while (! empty($stack)) {

            $current = array_pop($stack);

            foreach (array_keys($graph[$current] ?? []) as $next) {

                if (array_key_exists($next, $parent)) {
                    continue;
                }

                $parent[$next] = $current;

                if ($next === $target) {

                    // Reconstruct the path backwards.
                    $path = [];

                    $cursor = $target;

                    while ($cursor !== null) {

                        $path[] = $cursor;

                        $cursor = $parent[$cursor];
                    }

                    return array_reverse($path);
                }

                $stack[] = $next;
            }
        }

        return null;
    }


    /**
     * Identify all components that contributed
     * edges to a blocking path.
     */
    private static function get_path_sources(
        array $path,
        array $edge_sources
    ): array {

        $sources = [];

        for ($i = 0; $i < count($path) - 1; $i++) {

            $before = $path[$i];
            $after = $path[$i + 1];

            foreach (
                array_keys($edge_sources[$before][$after] ?? [])
                as $component_id
            ) {
                $sources[(int) $component_id] = true;
            }
        }

        $component_ids = array_keys($sources);

        sort($component_ids, SORT_NUMERIC);

        return $component_ids;
    }
}
