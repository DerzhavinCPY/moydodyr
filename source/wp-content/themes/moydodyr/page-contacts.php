<?php defined('ABSPATH') || exit; get_header(); $contacts = md_theme_settings()['contacts']; ?>
<section class="page-section">
<?php while (have_posts()) : the_post(); ?>
    <div class="page-section__heading"><p class="eyebrow">Связь с автомойкой</p><h1><?php the_title(); ?></h1><div class="entry-content"><?php the_content(); ?></div></div>
<?php endwhile; ?>
    <dl class="contacts-list">
        <div><dt>Адрес</dt><dd><?php echo esc_html($contacts['address']); ?></dd></div>
        <?php foreach (['phone' => 'Телефон', 'mobile_phone' => 'Мобильный телефон'] as $key => $label) : ?>
            <div><dt><?php echo esc_html($label); ?></dt><dd><a href="<?php echo esc_url('tel:' . md_theme_phone_href($contacts[$key])); ?>"><?php echo esc_html($contacts[$key]); ?></a></dd></div>
        <?php endforeach; ?>
        <div><dt>Электронная почта</dt><dd><a href="<?php echo esc_url('mailto:' . $contacts['email']); ?>"><?php echo esc_html($contacts['email']); ?></a></dd></div>
    </dl>
    <section class="section-addition" aria-labelledby="contact-form-title">
        <h2 id="contact-form-title">Обратная связь</h2>
        <?php
        $id = get_option('md_messages_cf7_form_id', 0);
        $id = is_scalar($id) && ctype_digit((string) $id) ? (int) $id : 0;
        if ($id > 0 && shortcode_exists('contact-form-7') && apply_filters('md_messages_form_ready', false, $id) === true) {
            echo do_shortcode('[contact-form-7 id="' . $id . '"]');
        } else { echo '<p>Форма обратной связи временно недоступна.</p>'; }
        ?>
    </section>
</section>
<?php get_footer(); ?>
