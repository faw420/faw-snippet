<?php
if (! defined('ABSPATH')) {
    exit;
}

require_once FAW_SNIPPET_PATH . 'includes/condition/class-faw-condition-validator.php';

class Faw_Condition_Resolver
{
    /**
     * Evaluate a condition configuration.
     *
     * @param mixed $raw_conditions Raw conditions from the database.
     */
    public static function resolve($raw_conditions): bool
    {
        $conditions = Faw_Condition_Validator::normalize_conditions(
            $raw_conditions
        );

        // Invalid condition configurations must not activate.
        if ($conditions === false) {
            return false;
        }

        $include = $conditions['include'];
        $exclude = $conditions['exclude'];

        // At least one include rule must match, when include rules exist.
        if (
            $include !== [] &&
            ! self::matches_any_rule($include)
        ) {
            return false;
        }

        // Any matching exclude rule blocks activation.
        if (
            $exclude !== [] &&
            self::matches_any_rule($exclude)
        ) {
            return false;
        }

        return true;
    }


    /**
     * Check whether at least one rule in a group matches.
     */
    private static function matches_any_rule(array $rules): bool
    {
        foreach ($rules as $key => $value) {

            // Numeric keys contain standalone rules.
            // Associative keys contain a rule and its parameters.
            $rule = is_int($key) ? $value : $key;
            $parameters = is_int($key) ? null : $value;

            if (! is_string($rule)) {
                continue;
            }

            if (self::matches_rule($rule, $parameters)) {
                return true;
            }
        }

        return false;
    }


    /**
     * Evaluate an individual condition rule.
     */
    private static function matches_rule(string $rule, $value): bool
    {
        return match ($rule) {

            // General conditions.
            'all'        => true,
            'front_page' => is_front_page(),
            'posts_page' => is_home(),
            'archive'    => is_archive(),
            'search'     => is_search(),
            '404'        => is_404(),

            // Singular pages.
            'singular' => self::matches_singular($value),

            // Post type archives.
            'post_type_archive' => self::matches_post_type_archive($value),

            // Specific post IDs.
            'post_id' => is_array($value)
                && self::matches_post_id($value),

            // Taxonomy archives.
            'taxonomy' => is_array($value)
                && self::matches_taxonomy($value),

            default => false,
        };
    }


    /**
     * Check singular pages.
     *
     * null  = Any singular page.
     * array = Specific post types.
     */
    private static function matches_singular($post_types): bool
    {
        if (! is_singular()) {
            return false;
        }

        if ($post_types === null) {
            return true;
        }

        return is_array($post_types)
            && is_singular($post_types);
    }


    /**
     * Check post type archives.
     *
     * null  = Any post type archive.
     * array = Specific post types.
     */
    private static function matches_post_type_archive($post_types): bool
    {
        if ($post_types === null) {
            return is_post_type_archive();
        }

        return is_array($post_types)
            && is_post_type_archive($post_types);
    }


    /**
     * Check specific post IDs.
     */
    private static function matches_post_id(array $ids): bool
    {
        if (! is_singular()) {
            return false;
        }

        $current_id = (int) get_queried_object_id();

        return (
            $current_id > 0 &&
            in_array($current_id, $ids, true)
        );
    }


    /**
     * Check taxonomy archives.
     */
    private static function matches_taxonomy(array $value): bool
    {
        $taxonomy = $value['taxonomy'] ?? null;

        if (
            ! is_string($taxonomy) ||
            $taxonomy === '' ||
            ! taxonomy_exists($taxonomy)
        ) {
            return false;
        }

        $term_ids = $value['term_ids'] ?? null;

        // An empty term list means any term in this taxonomy.
        if ($term_ids === []) {
            $term_ids = null;
        }

        return match ($taxonomy) {

            // Built-in taxonomies.
            'category' => is_category($term_ids),
            'post_tag' => is_tag($term_ids),

            // Custom taxonomies.
            default => is_tax($taxonomy, $term_ids),
        };
    }
}
