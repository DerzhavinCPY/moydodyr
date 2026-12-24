<?php defined('ABSPATH') || exit; $data = md_theme_settings(); ?>
<section class="page-section">
    <h2>Услуги автомойки</h2>
    <div class="card-list">
    <?php foreach ($data['wash_services'] as $key => $label) : ?>
        <article class="content-card">
            <h3><?php echo esc_html($label); ?></h3>
            <dl><?php foreach ($data['vehicles'] as $vehicle => $name) : ?>
                <div><dt><?php echo esc_html($name); ?></dt><dd><?php echo esc_html(md_theme_format_price($data['wash_prices'][$vehicle][$key])); ?></dd></div>
            <?php endforeach; ?></dl>
            <a class="button" href="<?php echo esc_url(md_theme_page_url('booking')); ?>">Записаться</a>
        </article>
    <?php endforeach; ?>
    </div>
</section>
