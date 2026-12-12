<?php
if (!defined('ABSPATH')) {
    exit;
}


require_once FAW_SNIPPET_PATH . 'includes/core/class-faw-snippet-executor.php';


class Faw_Shortcode
{
    public static function init(): void
    {
        add_action('init', [self::class, 'register']);
    }


    public static function register(): void
    {
        add_shortcode('faw_snippet', [self::class, 'render']);
    }


    public static function render($attributes): string
    {
        if (!is_array($attributes)) {
            $attributes = [];
        }

        $attributes = shortcode_atts(
            [
                'slug' => '',
            ],
            $attributes,
            'faw_snippet'
        );

        $slug = sanitize_title($attributes['slug']);

        if (empty($slug)) {
            return '';
        }

        return Faw_Snippet_Executor::render_embed($slug);
    }
}
