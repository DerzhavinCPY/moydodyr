<?php defined('ABSPATH') || exit; get_header(); ?>
<section class="page-section">
    <h1><?php echo esc_html(get_the_title((int) get_option('page_for_posts')) ?: 'Новости'); ?></h1>
    <?php if (have_posts()) : ?>
        <div class="card-list"><?php while (have_posts()) : the_post(); get_template_part('template-parts/cards/post'); endwhile; ?></div>
        <?php the_posts_pagination(['prev_text' => 'Назад', 'next_text' => 'Далее']); ?>
    <?php else : ?><p>Новости пока не опубликованы.</p><?php endif; ?>
</section>
<?php get_footer(); ?>
