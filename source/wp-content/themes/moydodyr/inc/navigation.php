<?php
defined('ABSPATH') || exit;

function md_theme_navigation_attributes(array $attributes, $item, $args): array
{
    if (($args->theme_location ?? '') === 'primary') {
        $attributes['class'] = trim(($attributes['class'] ?? '') . ' site-navigation__link' . (!empty($item->current) ? ' site-navigation__link--current' : ''));
    }
    return $attributes;
}
