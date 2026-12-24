<?php
defined('ABSPATH') || exit;

foreach (['site-data', 'site-settings', 'setup', 'enqueue', 'navigation', 'widget-areas', 'admin-dashboard'] as $file) {
    require_once __DIR__ . '/inc/' . $file . '.php';
}

add_action('after_setup_theme', 'md_theme_setup');
add_action('after_switch_theme', 'md_theme_initialize_settings');
add_action('wp_enqueue_scripts', 'md_theme_enqueue');
add_action('widgets_init', 'md_theme_widget_areas');
add_action('admin_init', 'md_theme_register_settings');
add_action('admin_menu', 'md_theme_settings_menu');
add_action('admin_enqueue_scripts', 'md_theme_admin_assets');
add_action('wp_dashboard_setup', 'md_theme_dashboard_setup', PHP_INT_MAX);
add_action('admin_enqueue_scripts', 'md_theme_dashboard_assets');
add_filter('admin_body_class', 'md_theme_dashboard_body_class');
add_filter('nav_menu_link_attributes', 'md_theme_navigation_attributes', 10, 3);
add_filter('md_service_choices', 'md_theme_service_choices');
add_filter('the_content', 'md_theme_unavailable_shortcodes', 9);
