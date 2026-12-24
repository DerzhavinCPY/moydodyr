<?php
defined('ABSPATH') || exit;
function md_staff_post_type(): void
{
    register_post_type('md_staff', [
        'labels' => ['name' => 'Сотрудники', 'singular_name' => 'Сотрудник', 'add_new_item' => 'Добавить сотрудника', 'edit_item' => 'Редактировать сотрудника'],
        'public' => true, 'show_in_rest' => false, 'has_archive' => false,
        'rewrite' => ['slug' => 'staff'], 'menu_icon' => 'dashicons-groups',
        'supports' => ['title', 'editor', 'thumbnail', 'page-attributes'], 'map_meta_cap' => false,
        'capabilities' => array_fill_keys(['edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts'], 'manage_options'),
    ]);
}
