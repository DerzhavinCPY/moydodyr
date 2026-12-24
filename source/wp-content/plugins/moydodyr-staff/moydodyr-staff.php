<?php
/**
 * Plugin Name: МойДодыр — сотрудники
 * Description: Сотрудники, подразделения, метаполя, три виджета и три шорткода.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.3
 * Author: Данил Державин
 * Text Domain: moydodyr-staff
 */
defined('ABSPATH') || exit;
foreach (['post-type', 'taxonomy', 'meta', 'render', 'widgets', 'shortcodes'] as $file) require_once __DIR__ . '/includes/' . $file . '.php';
add_action('init', 'md_staff_post_type');
add_action('init', 'md_staff_taxonomy');
add_action('init', 'md_staff_register_meta');
add_action('init', 'md_staff_shortcodes');
add_action('widgets_init', 'md_staff_widgets');
add_action('add_meta_boxes', 'md_staff_metaboxes');
add_action('save_post_md_staff', 'md_staff_save_meta');
add_action('admin_notices', 'md_staff_notices');
add_action('pre_get_posts', 'md_staff_archive_query');
function md_staff_activate(): void { md_staff_post_type(); md_staff_taxonomy(); md_staff_register_meta(); flush_rewrite_rules(); }
function md_staff_deactivate(): void { unregister_post_type('md_staff'); unregister_taxonomy('md_staff_department'); flush_rewrite_rules(); }
register_activation_hook(__FILE__, 'md_staff_activate');
register_deactivation_hook(__FILE__, 'md_staff_deactivate');
