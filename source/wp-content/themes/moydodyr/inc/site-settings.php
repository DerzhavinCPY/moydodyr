<?php
/**
 * Settings validation and WordPress administration adapter.
 */
defined('ABSPATH') || exit;

function md_theme_validate_settings($input, array $previous): array
{
    $defaults = md_theme_default_settings();
    $values = $previous;
    $errors = [];
    if (!is_array($input)) {
        return ['values' => $values, 'errors' => ['settings' => 'Ожидается набор полей настроек.']];
    }
    $visit = static function ($incoming, $current, $schema, string $path) use (&$visit, &$errors) {
        if (is_array($schema)) {
            if (!is_array($incoming)) {
                $errors[$path] = 'Проверьте поля этого раздела.';
                return $current;
            }
            foreach ($incoming as $key => $value) {
                if (array_key_exists($key, $schema)) {
                    $current[$key] = $visit($value, $current[$key], $schema[$key], $path . '.' . $key);
                }
            }
            return $current;
        }
        if (!is_string($incoming) && !is_int($incoming)) {
            $errors[$path] = 'Введите одно значение.';
            return $current;
        }
        $value = trim((string) $incoming);
        if (!preg_match('//u', $value) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            $errors[$path] = 'Удалите недопустимые символы.';
            return $current;
        }
        $isAmount = str_starts_with($path, 'wash_prices.') || str_contains($path, '.prices.') || str_ends_with($path, '.price');
        if ($isAmount || str_ends_with($path, '.portion')) {
            if (!preg_match('/^(0|[1-9][0-9]*)(?:\.[0-9]{1,2})?$/D', $value)
                || (str_ends_with($path, '.portion') && !preg_match('/[1-9]/', $value))) {
                $errors[$path] = $isAmount ? 'Введите сумму от нуля с точностью до копеек.' : 'Введите порцию больше нуля.';
                return $current;
            }
        } else {
            if ($value !== strip_tags($value)) {
                $errors[$path] = 'Введите обычный текст без HTML.';
                return $current;
            }
            $optionalUnit = str_starts_with($path, 'repair.') && str_ends_with($path, '.unit');
            if ($value === '' && !$optionalUnit) {
                $errors[$path] = 'Заполните поле.';
                return $current;
            }
            if ($path === 'contacts.email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $errors[$path] = 'Введите корректный email.';
                return $current;
            }
            if (in_array($path, ['contacts.phone', 'contacts.mobile_phone'], true)
                && !preg_match('/^\+?[0-9][0-9 ()-]*$/D', $value)) {
                $errors[$path] = 'Используйте цифры, пробелы, скобки, дефис и знак + в начале.';
                return $current;
            }
        }
        return $value;
    };
    foreach (['contacts', 'wash_prices', 'repair', 'cafe'] as $group) {
        if (!array_key_exists($group, $input)) {
            continue;
        }
        $before = count($errors);
        $candidate = $visit($input[$group], $values[$group], $defaults[$group], $group);
        if (count($errors) === $before) {
            $values[$group] = $candidate;
        }
    }
    if (array_key_exists('gallery', $input)) {
        $gallery = $input['gallery'];
        $valid = is_array($gallery) && array_is_list($gallery);
        $ids = [];
        if ($valid) {
            foreach ($gallery as $id) {
                if ((!is_int($id) && !is_string($id)) || !preg_match('/^[1-9][0-9]*$/D', (string) $id)
                    || filter_var($id, FILTER_VALIDATE_INT) === false) {
                    $valid = false;
                    break;
                }
                $ids[] = (int) $id;
            }
            $valid = $valid && count(array_unique($ids)) === count($ids);
        }
        if ($valid) {
            $values['gallery'] = $ids;
        } else {
            $errors['gallery'] = 'Выберите изображения без повторов в нужном порядке.';
        }
    }
    return ['values' => $values, 'errors' => $errors];
}

function md_theme_register_settings(): void
{
    register_setting('md_theme_settings', 'md_site_settings', [
        'type' => 'array',
        'sanitize_callback' => 'md_theme_sanitize_settings',
        'default' => md_theme_default_settings(),
    ]);
}

function md_theme_sanitize_settings($input): array
{
    $previous = md_theme_settings();
    if (is_array($input) && array_key_exists('gallery', $input) && $input['gallery'] === '') {
        $input['gallery'] = [];
    }
    $result = md_theme_validate_settings($input, $previous);
    if (is_array($input) && array_key_exists('gallery', $input) && !isset($result['errors']['gallery'])) {
        foreach ($result['values']['gallery'] as $id) {
            if (!wp_attachment_is_image($id)) {
                $result['errors']['gallery'] = 'Выберите существующие изображения из медиатеки.';
                $result['values']['gallery'] = $previous['gallery'];
                break;
            }
        }
    }
    foreach ($result['errors'] as $path => $error) {
        add_settings_error('md_site_settings', 'md_' . sha1($path), md_theme_setting_label($path) . ': ' . $error);
    }
    return $result['values'];
}

function md_theme_settings_menu(): void
{
    add_theme_page('Данные сайта «МойДодыр»', 'Данные сайта', 'manage_options', 'md_site_settings', 'md_theme_settings_screen');
}

function md_theme_setting_label(string $path): string
{
    $parts = explode('.', $path);
    $labels = [
        'address' => 'Адрес', 'phone' => 'Телефон', 'mobile_phone' => 'Мобильный телефон', 'email' => 'Email',
        'category' => 'Раздел меню', 'name' => 'Название', 'portion' => 'Порция', 'unit' => 'Единица',
        'price' => 'Цена', 'base' => 'Цена', 'front' => 'Передние колодки', 'rear' => 'Задние колодки',
    ];
    $data = md_theme_settings();
    if ($parts[0] === 'wash_prices' && count($parts) === 3) {
        return ($data['vehicles'][$parts[1]] ?? '') . ' — ' . ($data['wash_services'][$parts[2]] ?? '');
    }
    if (in_array($parts[0], ['repair', 'cafe'], true) && isset($parts[1])) {
        return ($data[$parts[0]][$parts[1]]['name'] ?? '') . ' — ' . ($labels[end($parts)] ?? 'Поля раздела');
    }
    return $labels[end($parts)] ?? ['gallery' => 'Галерея', 'contacts' => 'Контакты', 'settings' => 'Настройки'][$parts[0]] ?? 'Поля раздела';
}

function md_theme_setting_errors(string $path): void
{
    foreach (get_settings_errors('md_site_settings') as $error) {
        if ($error['code'] === 'md_' . sha1($path)) {
            echo '<p class="md-settings-error" role="alert">' . esc_html($error['message']) . '</p>';
        }
    }
}

function md_theme_setting_input(array $path, string $value, string $label, string $type = 'text'): void
{
    $name = 'md_site_settings[' . implode('][', $path) . ']';
    $id = 'md-setting-' . implode('-', $path);
    echo '<label class="md-setting-field" for="' . esc_attr($id) . '"><span>' . esc_html($label) . '</span>';
    echo '<input id="' . esc_attr($id) . '" name="' . esc_attr($name) . '" type="' . esc_attr($type) . '" value="' . esc_attr($value) . '"';
    if ($type === 'number') {
        echo ' min="0" step="0.01" inputmode="decimal"';
    }
    echo ' required></label>';
    md_theme_setting_errors(implode('.', $path));
}

function md_theme_settings_screen(): void
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Недостаточно прав.', 'moydodyr'));
    }
    $data = md_theme_settings();
    echo '<div class="wrap"><h1>Данные сайта «МойДодыр»</h1>';
    settings_errors('md_site_settings');
    echo '<form action="' . esc_url(admin_url('options.php')) . '" method="post">';
    settings_fields('md_theme_settings');

    echo '<section class="md-settings-section" id="md-settings-contacts"><h2>Контакты</h2>';
    md_theme_setting_errors('contacts');
    foreach ($data['contacts'] as $key => $value) {
        md_theme_setting_input(['contacts', $key], $value, md_theme_setting_label('contacts.' . $key), $key === 'email' ? 'email' : 'text');
    }
    echo '</section><section class="md-settings-section" id="md-settings-wash-prices"><h2>Цены мойки</h2>';
    md_theme_setting_errors('wash_prices');
    foreach ($data['wash_prices'] as $vehicle => $prices) {
        echo '<fieldset><legend>' . esc_html($data['vehicles'][$vehicle]) . '</legend>';
        foreach ($prices as $service => $price) {
            md_theme_setting_input(['wash_prices', $vehicle, $service], $price, $data['wash_services'][$service] . ', ₽', 'number');
        }
        echo '</fieldset>';
    }
    echo '</section><section class="md-settings-section" id="md-settings-repair"><h2>Ремонтный цех</h2>';
    md_theme_setting_errors('repair');
    foreach ($data['repair'] as $key => $item) {
        echo '<fieldset><legend>' . esc_html($item['name']) . '</legend>';
        md_theme_setting_input(['repair', $key, 'name'], $item['name'], 'Название услуги');
        foreach ($item['prices'] as $part => $price) {
            md_theme_setting_input(['repair', $key, 'prices', $part], $price, ($part === 'front' ? 'Передние колодки' : ($part === 'rear' ? 'Задние колодки' : 'Цена')) . ', ₽', 'number');
        }
        $name = 'md_site_settings[repair][' . $key . '][unit]';
        echo '<label class="md-setting-field"><span>Единица услуги (при необходимости)</span><input name="' . esc_attr($name) . '" value="' . esc_attr($item['unit']) . '"></label>';
        md_theme_setting_errors('repair.' . $key . '.unit');
        echo '</fieldset>';
    }
    echo '</section><section class="md-settings-section" id="md-settings-cafe"><h2>Меню кафе</h2>';
    md_theme_setting_errors('cafe');
    foreach ($data['cafe'] as $key => $item) {
        echo '<fieldset><legend>' . esc_html($item['name']) . '</legend>';
        foreach (['category' => 'Раздел меню', 'name' => 'Название', 'portion' => 'Порция', 'unit' => 'Единица порции', 'price' => 'Цена, ₽'] as $field => $label) {
            md_theme_setting_input(['cafe', $key, $field], $item[$field], $label, in_array($field, ['portion', 'price'], true) ? 'number' : 'text');
        }
        echo '</fieldset>';
    }
    echo '</section><section class="md-settings-section" id="md-settings-gallery"><h2>Галерея</h2>';
    echo '<p>Выберите изображения из медиатеки и расположите их в нужном порядке. Подписи и альтернативный текст редактируются в медиатеке.</p>';
    md_theme_setting_errors('gallery');
    echo '<div id="md-gallery-items" data-edit-url="' . esc_url(admin_url('post.php')) . '">';
    if (!$data['gallery']) {
        echo '<input type="hidden" name="md_site_settings[gallery]" value="" data-gallery-empty>';
    }
    foreach ($data['gallery'] as $id) {
        echo '<div class="md-gallery-item" data-id="' . esc_attr((string) $id) . '">';
        echo wp_get_attachment_image($id, 'thumbnail');
        echo '<span>' . esc_html(get_the_title($id)) . '</span>';
        echo '<input type="hidden" name="md_site_settings[gallery][]" value="' . esc_attr((string) $id) . '">';
        echo '<a href="' . esc_url(get_edit_post_link($id)) . '">Редактировать изображение</a>';
        echo '<button type="button" class="button" data-gallery-action="up">Выше</button> <button type="button" class="button" data-gallery-action="down">Ниже</button> <button type="button" class="button" data-gallery-action="remove">Убрать из галереи</button></div>';
    }
    echo '</div><button type="button" class="button" id="md-gallery-select">Выбрать изображения</button></section>';
    submit_button('Сохранить данные сайта');
    echo '</form></div>';
}
