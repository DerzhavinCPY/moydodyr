<?php
defined('ABSPATH') || exit;

function md_theme_widget_areas(): void
{
    foreach ([
        'md-home-benefits' => 'Главная — преимущества',
        'md-home-staff' => 'Главная — сотрудники',
        'md-about-departments' => 'О компании — подразделения',
        'md-about-staff' => 'О компании — сотрудники',
        'md-benefit-detail' => 'Преимущество — дополнительные сведения',
        'md-staff-detail' => 'Сотрудник — дополнительные сведения',
    ] as $id => $name) {
        register_sidebar([
            'id' => $id,
            'name' => $name,
            'before_widget' => '<section id="%1$s" class="md-widget %2$s">',
            'after_widget' => '</section>',
            'before_title' => '<h2 class="md-widget__title">',
            'after_title' => '</h2>',
        ]);
    }
}
