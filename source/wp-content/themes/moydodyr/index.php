<?php defined('ABSPATH') || exit; get_header(); ?>
<section class="page-section">
    <h1><?php echo esc_html(is_archive() ? wp_strip_all_tags(get_the_archive_title()) : 'Публикации'); ?></h1>
    <?php if (have_posts()) : ?>
    <?php if (is_tax(['md_staff_department', 'md_benefit_category'])) : ?><h2 class="screen-reader-text"><?php echo is_tax('md_staff_department') ? 'Сотрудники' : 'Преимущества'; ?></h2><?php endif; ?>
    <div class="card-list">
        <?php while (have_posts()) : the_post(); ?>
            <?php if (in_array(get_post_type(), ['md_staff', 'md_benefit'], true)) {
                echo md_theme_shortcode(get_post_type() === 'md_staff' ? 'md_staff_item' : 'md_benefits_item', ['id' => get_the_ID()]);
            } else { get_template_part('template-parts/cards/post'); } ?>
        <?php endwhile; ?>
    </div>
    <?php the_posts_pagination(['prev_text' => 'Назад', 'next_text' => 'Далее']); ?>
    <?php else : ?><p>Публикаций пока нет.</p><?php endif; ?>
</section>
<?php get_footer(); ?>
