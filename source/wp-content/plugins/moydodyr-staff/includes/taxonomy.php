<?php
defined('ABSPATH') || exit;
function md_staff_taxonomy(): void
{
    register_taxonomy('md_staff_department', ['md_staff'], [
        'labels' => ['name' => 'Подразделения', 'singular_name' => 'Подразделение'],
        'public' => true, 'hierarchical' => true, 'show_in_rest' => false, 'show_admin_column' => true,
        'rewrite' => ['slug' => 'staff-department'],
        'capabilities' => array_fill_keys(['manage_terms', 'edit_terms', 'delete_terms', 'assign_terms'], 'manage_options'),
    ]);
}
