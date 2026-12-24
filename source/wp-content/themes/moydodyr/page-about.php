<?php defined('ABSPATH') || exit; get_header(); ?>
<section class="page-section">
<?php while (have_posts()) : the_post(); ?>
    <h1><?php the_title(); ?></h1>
    <div class="entry-content"><?php the_content(); ?></div>
<?php endwhile; ?>
    <h2>Подразделения</h2>
    <?php
    echo md_theme_content_section('md-about-departments', 'md_staff_departments', ['hide_empty' => 0]);
    ?>
    <h2>Сотрудники</h2>
    <?php
    echo md_theme_content_section('md-about-staff', 'md_staff_list', ['limit' => 100]);
    ?>
</section>
<?php get_footer(); ?>
