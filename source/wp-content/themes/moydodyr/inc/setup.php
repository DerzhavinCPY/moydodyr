<?php
defined('ABSPATH') || exit;

function md_theme_setup(): void
{
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('html5', ['search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script']);
    register_nav_menus(['primary' => 'Основное меню']);
}

function md_theme_initialize_settings(): void
{
    add_option('md_site_settings', md_theme_default_settings());
}

function md_theme_page_url(string $slug): string
{
    $page = get_page_by_path($slug);
    return $page ? get_permalink($page) : home_url('/' . $slug . '/');
}

function md_theme_shortcode(string $tag, array $attributes = []): string
{
    if (!shortcode_exists($tag)) {
        return '';
    }
    $text = '[' . $tag;
    foreach ($attributes as $key => $value) {
        if (in_array($key, ['id', 'term_id', 'limit', 'hide_empty'], true) && is_int($value)) {
            $text .= ' ' . $key . '="' . $value . '"';
        }
    }
    return do_shortcode($text . ']');
}

function md_theme_unavailable_shortcodes(string $content): string
{
    foreach (['md_benefits_terms', 'md_benefits_list', 'md_benefits_item', 'md_staff_departments', 'md_staff_list', 'md_staff_item'] as $tag) {
        if (!shortcode_exists($tag)) {
            $pattern = get_shortcode_regex([$tag]);
            $content = preg_replace('/' . $pattern . '/s', '', $content) ?? $content;
        }
    }
    return $content;
}

function md_theme_phone_href(string $phone): string
{
    return (str_starts_with($phone, '+') ? '+' : '') . preg_replace('/[^0-9]/', '', $phone);
}

function md_theme_content_state(string $html): string
{
    return trim($html) === '' ? '<p>Информация пока не опубликована.</p>' : $html;
}

function md_theme_content_section(string $sidebar, string $shortcode, array $attributes = []): string
{
    if (!is_active_sidebar($sidebar)) return md_theme_content_state(md_theme_shortcode($shortcode, $attributes));
    ob_start();
    dynamic_sidebar($sidebar);
    $html = (string) ob_get_clean();
    return md_theme_content_state($html);
}
