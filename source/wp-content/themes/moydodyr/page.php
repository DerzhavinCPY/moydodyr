<?php defined('ABSPATH') || exit; get_header(); ?>
<section class="page-section">
<?php while (have_posts()) : the_post(); ?>
    <h1><?php the_title(); ?></h1>
    <div class="entry-content"><?php the_content(); wp_link_pages(); ?></div>
<?php endwhile; ?>
</section>
<?php get_footer(); ?>
