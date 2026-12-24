<?php
/**
 * Plugin Name: МойДодыр — преимущества
 * Description: Преимущества, разделы, метаполя, три виджета и три шорткода.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.3
 * Author: Данил Державин
 * Text Domain: moydodyr-benefits
 */
defined('ABSPATH') || exit;
foreach (['post-type', 'taxonomy', 'meta', 'render', 'widgets', 'shortcodes'] as $file) require_once __DIR__ . '/includes/' . $file . '.php';
add_action('init', 'md_benefits_post_type');
add_action('init', 'md_benefits_taxonomy');
add_action('init', 'md_benefits_register_meta');
add_action('init', 'md_benefits_shortcodes');
add_action('widgets_init', 'md_benefits_widgets');
add_action('add_meta_boxes', 'md_benefits_metaboxes');
add_action('save_post_md_benefit', 'md_benefits_save_meta');
add_action('admin_notices', 'md_benefits_notices');
add_filter('posts_clauses', 'md_benefits_order_query', 10, 2);
add_action('pre_get_posts', 'md_benefits_archive_query');
function md_benefits_activate(): void { md_benefits_post_type(); md_benefits_taxonomy(); md_benefits_register_meta(); flush_rewrite_rules(); }
function md_benefits_deactivate(): void { unregister_post_type('md_benefit'); unregister_taxonomy('md_benefit_category'); flush_rewrite_rules(); }
register_activation_hook(__FILE__, 'md_benefits_activate');
register_deactivation_hook(__FILE__, 'md_benefits_deactivate');
