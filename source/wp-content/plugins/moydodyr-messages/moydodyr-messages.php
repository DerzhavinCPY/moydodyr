<?php
/**
 * Plugin Name: МойДодыр — сообщения
 * Description: Собственная таблица сообщений, управление в админке и интеграция Contact Form 7 без исходящей почты.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.3
 * Author: Данил Державин
 * Text Domain: moydodyr-messages
 */
defined('ABSPATH') || exit;
foreach (['schema', 'admin', 'contact-form'] as $file) require_once __DIR__ . '/includes/' . $file . '.php';
register_activation_hook(__FILE__, 'md_messages_install');
add_action('admin_init', 'md_messages_upgrade');
add_action('admin_menu', 'md_messages_menu');
add_action('admin_notices', 'md_messages_notices');
add_action('admin_post_md_messages_create', 'md_messages_create_action');
add_action('admin_post_md_messages_delete', 'md_messages_delete_action');
add_action('admin_post_md_messages_settings', 'md_messages_settings_action');
add_filter('md_messages_form_ready', 'md_messages_form_ready', 10, 2);
add_filter('wpcf7_validate', 'md_messages_validate_contact_form', PHP_INT_MAX, 2);
add_action('wpcf7_before_send_mail', 'md_messages_before_send', PHP_INT_MAX, 3);
add_filter('wpcf7_skip_mail', 'md_messages_skip_mail', PHP_INT_MAX, 2);
