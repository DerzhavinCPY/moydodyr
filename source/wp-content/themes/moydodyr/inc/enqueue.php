<?php
defined('ABSPATH') || exit;

function md_theme_asset_version(string $relative): string
{
    $file = get_template_directory() . '/' . $relative;
    return is_file($file) ? (string) filemtime($file) : (string) wp_get_theme()->get('Version');
}

function md_theme_enqueue(): void
{
    foreach (['base', 'layout', 'components/site'] as $name) {
        $relative = 'assets/css/' . $name . '.css';
        wp_enqueue_style('md-theme-' . str_replace('/', '-', $name), get_template_directory_uri() . '/' . $relative, [], md_theme_asset_version($relative));
    }
    if (is_page('booking')) {
        $file = 'assets/js/booking-form.js';
        wp_enqueue_script_module('md-booking', get_template_directory_uri() . '/' . $file, [], md_theme_asset_version($file));
    }
    if (!is_front_page()) {
        $file = 'assets/js/back-navigation.js';
        wp_enqueue_script_module('md-back-navigation', get_template_directory_uri() . '/' . $file, [], md_theme_asset_version($file));
    }
    if (is_page('gallery')) {
        $file = 'assets/js/gallery-dialog.js';
        wp_enqueue_script_module('md-gallery', get_template_directory_uri() . '/' . $file, [], md_theme_asset_version($file));
    }
    if (is_singular('post') && comments_open() && get_option('thread_comments')) {
        wp_enqueue_script('comment-reply');
    }
}

function md_theme_admin_assets(string $hook): void
{
    if ($hook !== 'appearance_page_md_site_settings') {
        return;
    }
    wp_enqueue_media();
    $file = 'assets/js/admin-gallery.js';
    wp_enqueue_script('md-admin-gallery', get_template_directory_uri() . '/' . $file, ['media-views'], md_theme_asset_version($file), true);
    $css = 'assets/css/components/admin-settings.css';
    wp_enqueue_style('md-admin-settings', get_template_directory_uri() . '/' . $css, [], md_theme_asset_version($css));
}
