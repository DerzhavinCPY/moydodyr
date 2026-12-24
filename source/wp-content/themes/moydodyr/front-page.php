<?php defined('ABSPATH') || exit; get_header(); ?>
<?php while (have_posts()) : the_post(); ?>
<section class="hero">
    <div class="hero__content">
        <p class="eyebrow">Автомойка</p>
        <h1><?php echo esc_html(get_bloginfo('name')); ?></h1>
        <div class="entry-content"><?php the_content(); ?></div>
        <div class="hero__actions">
            <a class="button" href="<?php echo esc_url(md_theme_page_url('booking')); ?>">Записаться</a>
            <a class="button button--secondary" href="<?php echo esc_url(md_theme_page_url('services')); ?>">Услуги и цены</a>
        </div>
    </div>
    <div class="hero__symbol" aria-hidden="true">✦</div>
</section>
<?php endwhile; ?>
<?php get_template_part('template-parts/sections/wash-offers'); ?>
<section class="page-section">
    <h2>Новости</h2>
    <?php
    $news = new WP_Query(['post_type' => 'post', 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => 6, 'cat' => (int) get_option('default_category'), 'ignore_sticky_posts' => true]);
    if ($news->have_posts()) {
        echo '<div class="card-list">';
        while ($news->have_posts()) { $news->the_post(); get_template_part('template-parts/cards/post', null, ['heading' => 3]); }
        echo '</div>';
    } else { echo '<p>Новости пока не опубликованы.</p>'; }
    wp_reset_postdata();
    ?>
    <a href="<?php echo esc_url(get_permalink((int) get_option('page_for_posts')) ?: home_url('/')); ?>">Все новости</a>
</section>
<?php foreach (['benefits' => ['Преимущества', 'md_benefits_list'], 'staff' => ['Сотрудники', 'md_staff_list']] as $key => [$title, $shortcode]) : ?>
<section class="page-section">
    <h2><?php echo esc_html($title); ?></h2>
    <?php
    echo md_theme_content_section('md-home-' . $key, $shortcode, ['limit' => 6]);
    ?>
</section>
<?php endforeach; get_footer(); ?>
