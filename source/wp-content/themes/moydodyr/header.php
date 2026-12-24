<?php
defined('ABSPATH') || exit;
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php echo esc_attr(get_bloginfo('charset')); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link" href="#main-content">Перейти к содержимому</a>
<header id="site-header">
    <div class="site-header__content">
        <a class="site-logo" href="<?php echo esc_url(home_url('/')); ?>" aria-label="<?php echo esc_attr(get_bloginfo('name') . ', главная страница'); ?>">
            <span class="site-logo__mark" aria-hidden="true">✦</span>
            <span><?php echo esc_html(get_bloginfo('name')); ?></span>
        </a>
        <a class="site-header__login" href="<?php echo esc_url(admin_url()); ?>" aria-label="Вход в панель управления">ВХОД</a>
    </div>
</header>
<nav id="site-navigation" aria-label="Основное меню">
    <?php wp_nav_menu(['theme_location' => 'primary', 'container' => false, 'menu_class' => 'site-navigation__content', 'fallback_cb' => false, 'depth' => 1]); ?>
</nav>
<main id="main-content" tabindex="-1">
<?php if (!is_front_page()) get_template_part('template-parts/back-link'); ?>
