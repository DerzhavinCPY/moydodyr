<?php
defined('ABSPATH') || exit;
$data = md_theme_settings();
$repair_booking = isset($_GET['department']) && is_string($_GET['department']) && $_GET['department'] === 'repair';
if ($repair_booking) {
    $repair_title = static fn(): string => 'Запись в ремонтный цех — ' . get_bloginfo('name');
    add_filter('pre_get_document_title', $repair_title);
    add_filter('aioseo_title', $repair_title);
    add_filter('aioseo_description', static fn(): string => 'Запись в ремонтный цех. Укажите контактные данные, тип автомобиля и желаемую дату.');
}
get_header();
?>
<section class="page-section">
<?php while (have_posts()) : the_post(); ?>
    <div class="page-section__heading">
        <p class="eyebrow"><?php echo $repair_booking ? 'Запись в ремонтный цех' : 'Форма записи'; ?></p>
        <h1><?php if ($repair_booking) echo 'Запись в ремонтный цех'; else the_title(); ?></h1>
        <div class="entry-content"><?php if ($repair_booking) : ?><p>Укажите контактные данные, тип автомобиля и желаемую дату.</p><?php else : the_content(); endif; ?></div>
    </div>
<?php endwhile; ?>
    <form class="booking-form" id="booking-form" novalidate>
        <fieldset disabled>
            <legend class="screen-reader-text"><?php echo $repair_booking ? 'Данные для записи в ремонтный цех' : 'Данные для записи на мойку'; ?></legend>
            <?php foreach (['name' => ['Имя', 'text', 'name'], 'phone' => ['Телефон', 'tel', 'tel']] as $key => [$label, $type, $autocomplete]) : ?>
            <div class="form-field">
                <label for="booking-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label>
                <input id="booking-<?php echo esc_attr($key); ?>" name="<?php echo esc_attr($key); ?>" type="<?php echo esc_attr($type); ?>" autocomplete="<?php echo esc_attr($autocomplete); ?>" aria-describedby="booking-error-<?php echo esc_attr($key); ?>">
                <span class="form-field__error" id="booking-error-<?php echo esc_attr($key); ?>" data-error-for="<?php echo esc_attr($key); ?>"></span>
            </div>
            <?php endforeach; ?>
            <?php foreach (['vehicle' => 'Тип автомобиля', 'service' => $repair_booking ? 'Направление записи' : 'Вид мойки'] as $key => $label) : ?>
            <div class="form-field">
                <label for="booking-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label>
                <select id="booking-<?php echo esc_attr($key); ?>" name="<?php echo esc_attr($key); ?>" aria-describedby="booking-error-<?php echo esc_attr($key); ?>"><option value="">Выберите <?php echo $key === 'vehicle' ? 'автомобиль' : 'услугу'; ?></option></select>
                <span class="form-field__error" id="booking-error-<?php echo esc_attr($key); ?>" data-error-for="<?php echo esc_attr($key); ?>"></span>
            </div>
            <?php endforeach; ?>
            <div class="form-field">
                <label for="booking-date">Желаемая дата</label>
                <input id="booking-date" name="date" type="date" aria-describedby="booking-error-date">
                <span class="form-field__error" id="booking-error-date" data-error-for="date"></span>
            </div>
        </fieldset>
        <button class="button" type="submit" disabled>Отправить заявку</button>
        <p class="form-message" id="booking-message" role="status"></p>
        <noscript><p>Для работы формы включите JavaScript в браузере.</p></noscript>
    </form>
    <script type="application/json" id="md-booking-data"><?php echo wp_json_encode(array_intersect_key($data, array_flip(['vehicles', 'wash_services', 'wash_prices'])) + ['department' => $repair_booking ? 'repair' : 'wash'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
    <dialog class="booking-dialog" id="booking-confirmation" aria-labelledby="booking-confirmation-title">
        <h2 id="booking-confirmation-title">Заявка отправлена</h2>
        <p>Для подтверждения записи, наш менеджер свяжется с Вами в течении 10 мин.</p>
        <form method="dialog"><button class="button" type="submit">Понятно</button></form>
    </dialog>
</section>
<?php get_footer(); ?>
