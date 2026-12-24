<?php defined('ABSPATH') || exit; get_header(); $data = md_theme_settings(); ?>
<section class="page-section">
<?php while (have_posts()) : the_post(); ?>
    <div class="page-section__heading">
        <p class="eyebrow">Услуги автомойки</p>
        <h1><?php the_title(); ?></h1>
        <div class="entry-content"><?php the_content(); ?></div>
    </div>
<?php endwhile; ?>
    <div class="service-table-wrapper" role="region" aria-label="Цены мойки" tabindex="0">
        <table class="service-table">
            <thead><tr><th scope="col">Тип автомобиля</th><?php foreach ($data['wash_services'] as $label) : ?><th scope="col"><?php echo esc_html($label); ?></th><?php endforeach; ?></tr></thead>
            <tbody><?php foreach ($data['vehicles'] as $vehicle => $label) : ?>
                <tr><th scope="row"><?php echo esc_html($label); ?></th><?php foreach ($data['wash_services'] as $key => $name) : ?><td><?php echo esc_html(md_theme_format_price($data['wash_prices'][$vehicle][$key])); ?></td><?php endforeach; ?></tr>
            <?php endforeach; ?></tbody>
        </table>
    </div>
    <a class="button" href="<?php echo esc_url(md_theme_page_url('booking')); ?>">Записаться</a>
    <section class="section-addition" aria-labelledby="repair-title">
        <h2 id="repair-title">Ремонтный цех</h2>
        <div class="service-table-wrapper" role="region" aria-label="Цены ремонтных услуг" tabindex="0">
            <table class="service-table service-table--compact">
                <thead><tr><th scope="col">Услуга</th><th scope="col">Цена</th></tr></thead>
                <tbody><?php foreach ($data['repair'] as $item) : ?>
                    <tr><th scope="row"><?php echo esc_html($item['name']); ?></th><td>
                    <?php
                    $prices = [];
                    foreach ($item['prices'] as $part => $price) {
                        $prices[] = ($part === 'front' ? 'передние — ' : ($part === 'rear' ? 'задние — ' : '')) . md_theme_format_price($price);
                    }
                    echo esc_html(implode('; ', $prices) . ($item['unit'] !== '' ? ' ' . $item['unit'] : ''));
                    ?>
                    </td></tr>
                <?php endforeach; ?></tbody>
            </table>
        </div>
        <a class="button" href="<?php echo esc_url(add_query_arg('department', 'repair', md_theme_page_url('booking'))); ?>" aria-label="Записаться в ремонтный цех">Записаться</a>
    </section>
</section>
<?php get_footer(); ?>
