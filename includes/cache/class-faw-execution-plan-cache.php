<?php
if (! defined('ABSPATH')) {
    exit;
}


require_once FAW_SNIPPET_PATH . 'includes/core/class-faw_ordered_list_builder.php';


class Faw_Execution_Plan_Cache
{
    /**
     * WordPress object-cache settings.
     */
    private const CACHE_KEY = 'faw_execution_plan';
    private const CACHE_GROUP = 'faw_snippet';

    /**
     * WordPress transient settings.
     */
    private const TRANSIENT_KEY = 'faw_execution_plan';

    /**
     * Cache expiration: 24 hours.
     *
     * This is a fallback in case the cache is not invalidated
     * after a database change.
     */
    private const CACHE_TTL = DAY_IN_SECONDS;


    /**
     * Get the execution plan.
     *
     * Return the cached plan if available.
     * Otherwise, build a new plan and cache it.
     *
     * @return array|WP_Error
     */
    public static function get_execution_plan(): array|WP_Error
    {
        $cached_plan = self::get_cached_execution_plan();

        if ($cached_plan !== null) {
            return $cached_plan;
        }

        return self::rebuild_execution_plan();
    }


    /**
     * Save an execution plan to the cache.
     *
     * Uses the persistent object cache when available.
     * Otherwise, falls back to WordPress transients.
     *
     * @return bool
     */
    public static function save_execution_plan(array $execution_plan): bool
    {
        if (wp_using_ext_object_cache()) {

            // Remove any old transient copy.
            delete_transient(self::TRANSIENT_KEY);

            return wp_cache_set(
                self::CACHE_KEY,
                $execution_plan,
                self::CACHE_GROUP,
                self::CACHE_TTL
            );
        }

        // Remove any old object-cache copy.
        wp_cache_delete(
            self::CACHE_KEY,
            self::CACHE_GROUP
        );

        return set_transient(
            self::TRANSIENT_KEY,
            $execution_plan,
            self::CACHE_TTL
        );
    }


    /**
     * Invalidate the execution plan cache.
     *
     * The next request will build a fresh execution plan.
     */
    public static function invalidate(): void
    {
        wp_cache_delete(
            self::CACHE_KEY,
            self::CACHE_GROUP
        );

        delete_transient(self::TRANSIENT_KEY);
    }


    /**
     * Build a fresh execution plan and save it.
     *
     * @return array|WP_Error
     */
    public static function rebuild_execution_plan(): array|WP_Error
    {
        $execution_plan = Faw_Ordered_List_Builder::build();

        // Do not cache failed builds.
        if (is_wp_error($execution_plan)) {
            return $execution_plan;
        }

        self::save_execution_plan($execution_plan);

        return $execution_plan;
    }


    /**
     * Retrieve the cached execution plan.
     *
     * @return array|null
     */
    private static function get_cached_execution_plan(): ?array
    {
        // Use the persistent object cache when available.
        if (wp_using_ext_object_cache()) {

            $found = false;

            $cached_plan = wp_cache_get(
                self::CACHE_KEY,
                self::CACHE_GROUP,
                false,
                $found
            );

            if ($found && is_array($cached_plan)) {
                return $cached_plan;
            }
        } else {

            // Otherwise, use the Transients API.
            $cached_plan = get_transient(self::TRANSIENT_KEY);

            if (is_array($cached_plan)) {
                return $cached_plan;
            }
        }

        return null;
    }
}
