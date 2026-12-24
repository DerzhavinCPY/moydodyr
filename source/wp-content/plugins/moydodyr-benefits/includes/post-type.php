<?php
defined('ABSPATH') || exit;
function md_benefits_post_type(): void
{
    register_post_type('md_benefit', [
        'labels' => ['name' => 'Преимущества', 'singular_name' => 'Преимущество', 'add_new_item' => 'Добавить преимущество', 'edit_item' => 'Редактировать преимущество'],
        'public' => true, 'show_in_rest' => false, 'has_archive' => false,
        'rewrite' => ['slug' => 'benefit'], 'menu_icon' => 'dashicons-awards',
        'supports' => ['title', 'editor', 'thumbnail'], 'map_meta_cap' => false,
        'capabilities' => array_fill_keys(['edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts'], 'manage_options'),
    ]);
}
