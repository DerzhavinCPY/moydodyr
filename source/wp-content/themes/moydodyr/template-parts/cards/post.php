<?php defined('ABSPATH') || exit; ?>
<article <?php post_class('content-card'); ?>>
    <?php if (!post_password_required()) : ?>
        <a href="<?php the_permalink(); ?>" tabindex="-1" aria-hidden="true"><?php the_post_thumbnail('medium_large', ['title' => get_the_title()]); ?></a>
    <?php endif; ?>
    <?php $heading = ($args['heading'] ?? 2) === 3 ? 'h3' : 'h2'; ?>
    <<?php echo $heading; ?>><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></<?php echo $heading; ?>>
    <p><time datetime="<?php echo esc_attr(get_the_date(DATE_W3C)); ?>"><?php echo esc_html(get_the_date()); ?></time></p>
    <?php the_excerpt(); ?>
</article>
