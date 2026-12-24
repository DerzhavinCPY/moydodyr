<?php defined('ABSPATH') || exit; get_header(); $data = md_theme_settings(); ?>
<section class="page-section">
<?php while (have_posts()) : the_post(); ?>
    <div class="page-section__heading">
        <p class="eyebrow"><?php echo esc_html(get_bloginfo('name')); ?></p>
        <h1><?php the_title(); ?></h1>
        <div class="entry-content"><?php the_content(); ?></div>
    </div>
<?php endwhile; ?>
    <div class="service-table-wrapper" role="region" aria-label="Меню кафе с порциями и ценами" tabindex="0">
        <table class="service-table">
            <thead><tr><th scope="col">Раздел</th><th scope="col">Наименование</th><th scope="col">Порция</th><th scope="col">Цена</th></tr></thead>
            <tbody><?php foreach ($data['cafe'] as $item) : ?>
                <tr>
                    <td><?php echo esc_html($item['category']); ?></td>
                    <th scope="row"><?php echo esc_html($item['name']); ?></th>
                    <td><?php echo esc_html(str_replace('.', ',', $item['portion']) . ' ' . $item['unit']); ?></td>
                    <td><?php echo esc_html(md_theme_format_price($item['price'])); ?></td>
                </tr>
            <?php endforeach; ?></tbody>
        </table>
    </div>
</section>
<?php get_footer(); ?>
