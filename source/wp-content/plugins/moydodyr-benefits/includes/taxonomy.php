<?php
defined('ABSPATH') || exit;
function md_benefits_taxonomy(): void
{
    register_taxonomy('md_benefit_category', ['md_benefit'], [
        'labels' => ['name' => 'Разделы преимуществ', 'singular_name' => 'Раздел преимуществ'],
        'public' => true, 'hierarchical' => true, 'show_in_rest' => false, 'show_admin_column' => true,
        'rewrite' => ['slug' => 'benefit-category'],
        'capabilities' => array_fill_keys(['manage_terms', 'edit_terms', 'delete_terms', 'assign_terms'], 'manage_options'),
    ]);
}
