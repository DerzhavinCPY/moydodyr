<?php defined('ABSPATH') || exit; get_header(); $first_url = ''; $first_alt = ''; $first_title = ''; ?>
<section class="page-section">
<?php while (have_posts()) : the_post(); ?>
    <div class="page-section__heading"><p class="eyebrow"><?php echo esc_html(get_bloginfo('name')); ?></p><h1><?php the_title(); ?></h1><div class="entry-content"><?php the_content(); ?></div></div>
<?php endwhile; ?>
    <div class="gallery-grid">
    <?php foreach (md_theme_settings()['gallery'] as $id) :
        $url = wp_get_attachment_image_url($id, 'full');
        if (!$url || !wp_attachment_is_image($id)) continue;
        $caption = wp_strip_all_tags(wp_get_attachment_caption($id) ?: '');
        $alt = (string) get_post_meta($id, '_wp_attachment_image_alt', true);
        $title = get_the_title($id);
        if ($first_url === '') {
            $first_url = $url;
            $first_alt = $alt;
            $first_title = $title ?: $alt;
        }
    ?>
        <figure class="gallery-card">
            <button class="gallery-card__open" type="button" data-gallery-image="<?php echo esc_url($url); ?>" data-gallery-alt="<?php echo esc_attr($alt); ?>" data-gallery-title="<?php echo esc_attr($title); ?>" data-gallery-caption="<?php echo esc_attr($caption); ?>" aria-label="<?php echo esc_attr('Открыть изображение: ' . ($caption ?: $alt)); ?>">
                <?php echo wp_get_attachment_image($id, 'large', false, ['loading' => 'lazy', 'decoding' => 'async', 'title' => $title]); ?>
            </button>
            <figcaption><?php echo esc_html($caption); ?></figcaption>
        </figure>
    <?php endforeach; ?>
    </div>
    <?php if ($first_url === '') : ?><p>Изображения пока не опубликованы.</p><?php else : ?>
    <dialog class="gallery-dialog" id="md-gallery-dialog" aria-labelledby="md-gallery-caption">
        <div class="gallery-dialog__toolbar"><span data-gallery-count aria-live="polite"></span><button type="button" class="button" data-gallery-close>Закрыть</button></div>
        <img src="<?php echo esc_url($first_url); ?>" alt="<?php echo esc_attr($first_alt); ?>" title="<?php echo esc_attr($first_title); ?>" loading="lazy" decoding="async">
        <p id="md-gallery-caption" data-gallery-caption aria-live="polite"></p>
        <div class="gallery-dialog__controls"><button type="button" class="button button--secondary" data-gallery-prev>Предыдущее</button><button type="button" class="button button--secondary" data-gallery-next>Следующее</button></div>
    </dialog>
    <?php endif; ?>
</section>
<?php get_footer(); ?>
