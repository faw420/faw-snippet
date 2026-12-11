<?php
if (! defined('ABSPATH')) {
    exit;
}


class Faw_Condition_Validator
{
    /**
     * Normalize conditions into a standard configuration.
     *
     * null, [], and an empty include/exclude configuration
     * all represent the "all pages" condition.
     *
     * Returns false when the configuration is invalid.
     */
    public static function normalize_conditions($conditions): array|false
    {
        // Actual null means all.
        if ($conditions === null || $conditions === []) {
            return self::get_all_conditions();
        }

        // Validate the resulting configuration.
        if (! self::validate_condition($conditions)) {
            return false;
        }

        // Empty include and exclude groups mean all.
        if (
            $conditions['include'] === [] &&
            $conditions['exclude'] === []
        ) {
            return self::get_all_conditions();
        }

        return $conditions;
    }


    private static function get_all_conditions(): array
    {
        return [
            'include' => ['all'],
            'exclude' => [],
        ];
    }


    /**
     * Validate the complete condition configuration.
     */
    public static function validate_condition($conditions): bool
    {
        // Null and empty arrays are valid.
        if ($conditions === null || $conditions === []) {
            return true;
        }

        // Must be an array.
        if (! is_array($conditions)) {
            return false;
        }

        // Must contain exactly include and exclude.
        if (
            count($conditions) !== 2 ||
            ! array_key_exists('include', $conditions) ||
            ! array_key_exists('exclude', $conditions)
        ) {
            return false;
        }

        // Both groups must be arrays.
        if (
            ! is_array($conditions['include']) ||
            ! is_array($conditions['exclude'])
        ) {
            return false;
        }

        // Validate both rule sets.
        return (
            self::validate_rule_set($conditions['include']) &&
            self::validate_rule_set($conditions['exclude'])
        );
    }


    /**
     * Validate a collection of condition rules.
     */
    private static function validate_rule_set(array $rules): bool
    {
        foreach ($rules as $key => $value) {

            // Parameterless rule.
            if (is_int($key)) {

                if (
                    ! is_string($value) ||
                    ! self::validate_rule($value, null)
                ) {
                    return false;
                }

                continue;
            }

            // Rule with parameters.
            if (! self::validate_rule($key, $value)) {
                return false;
            }
        }

        return true;
    }


    /**
     * Validate an individual rule and its parameters.
     */
    private static function validate_rule(string $key, $value): bool
    {
        return match ($key) {

            // Parameterless rules.
            'all',
            'front_page',
            'posts_page',
            'archive',
            'search',
            '404' => $value === null,

            // Rules accepting post type lists.
            'singular',
            'post_type_archive' =>
            $value === null || self::valid_string_list($value),

            // Rules accepting post ID lists.
            'post_id' => self::valid_id_list($value),

            // Taxonomy rule.
            'taxonomy' =>
            is_array($value)
                && isset($value['taxonomy'])
                && is_string($value['taxonomy'])
                && sanitize_key($value['taxonomy']) !== ''
                && (
                    ! isset($value['term_ids']) ||
                    self::valid_id_list($value['term_ids'], true)
                ),

            default => false,
        };
    }


    /**
     * Validate a list of non-empty strings.
     */
    private static function valid_string_list($value): bool
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return false;
        }

        foreach ($value as $item) {
            if (! is_string($item) || trim($item) === '') {
                return false;
            }
        }

        return true;
    }


    /**
     * Validate a list of positive integer IDs.
     */
    private static function valid_id_list(
        $value,
        bool $allow_empty = false
    ): bool {
        if (! is_array($value) || ! array_is_list($value)) {
            return false;
        }

        if (! $allow_empty && empty($value)) {
            return false;
        }

        foreach ($value as $id) {
            if (! is_int($id) || $id <= 0) {
                return false;
            }
        }

        return true;
    }
}
