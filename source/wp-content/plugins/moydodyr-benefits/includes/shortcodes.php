<?php
defined('ABSPATH') || exit;
function md_benefits_shortcodes(): void
{
    foreach (['terms' => ['hide_empty' => 1], 'list' => ['term_id' => 0, 'limit' => 6], 'item' => ['id' => null]] as $kind => $defaults) {
        $tag = 'md_benefits_' . $kind;
        add_shortcode($tag, static function ($attributes) use ($kind, $defaults, $tag): string {
            return md_benefits_render($kind, shortcode_atts($defaults, is_array($attributes) ? $attributes : [], $tag));
        });
    }
}
