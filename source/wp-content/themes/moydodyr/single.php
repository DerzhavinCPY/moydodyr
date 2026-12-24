<?php defined('ABSPATH') || exit; get_header(); ?>
<section class="page-section">
<?php while (have_posts()) : the_post(); ?>
<article <?php post_class('entry'); ?>>
    <h1><?php the_title(); ?></h1>
    <?php if (get_post_type() === 'post') : ?>
        <p class="entry-meta"><?php echo esc_html(get_the_author()); ?> · <time datetime="<?php echo esc_attr(get_the_date(DATE_W3C)); ?>"><?php echo esc_html(get_the_date()); ?></time></p>
    <?php endif; ?>
    <?php if (!post_password_required()) : ?>
        <?php the_post_thumbnail('large', ['class' => 'entry-image', 'title' => get_the_title()]); ?>
        <?php if (get_post_type() === 'md_benefit') : ?>
            <p><?php echo esc_html(get_post_meta(get_the_ID(), '_md_benefit_summary', true)); ?></p>
            <?php $service = get_post_meta(get_the_ID(), '_md_benefit_service', true); $choices = md_theme_settings()['wash_services']; ?>
            <?php if (isset($choices[$service])) : ?><p>Услуга: <?php echo esc_html($choices[$service]); ?></p><?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
    <div class="entry-content"><?php the_content(); wp_link_pages(); ?></div>
</article>
<?php
if (get_post_type() === 'post' && (comments_open() || get_comments_number())) comments_template();
if (get_post_type() === 'md_benefit' && is_active_sidebar('md-benefit-detail')) dynamic_sidebar('md-benefit-detail');
endwhile;
?>
</section>
<?php get_footer(); ?>
