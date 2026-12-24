<?php
defined('ABSPATH') || exit;

function md_staff_fields(): array
{
    return [
        '_md_staff_position' => ['label' => 'Должность', 'type' => 'string', 'max' => 200],
        '_md_staff_experience_years' => ['label' => 'Стаж', 'type' => 'integer'],
        '_md_staff_specialization' => ['label' => 'Специализация', 'type' => 'string', 'max' => 500],
    ];
}

function md_staff_validate_field(string $key, $value): array
{
    $valid = false;
    if ($key === '_md_staff_experience_years' && (is_string($value) || is_int($value))) {
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $valid = $number !== false && preg_match('/^(0|[1-9][0-9]*)$/D', (string) $value) === 1;
        if ($valid) $value = $number;
    } elseif (isset(md_staff_fields()[$key]['max']) && is_string($value)) {
        $value = trim($value);
        $valid = $value !== '' && preg_match('//u', $value) === 1 && !preg_match('/[<>\x00-\x1f\x7f]/u', $value) && preg_match_all('/./us', $value) <= md_staff_fields()[$key]['max'];
    }
    return ['valid' => $valid, 'value' => $value, 'error' => $valid ? '' : 'Введите допустимое значение; прежнее сохранено.'];
}

function md_staff_register_meta(): void
{
    foreach (md_staff_fields() as $key => $field) register_post_meta('md_staff', $key, [
        'type' => $field['type'], 'single' => true, 'show_in_rest' => false,
        'auth_callback' => static function ($allowed, $meta_key, $post_id): bool { return current_user_can('manage_options') && current_user_can('edit_post', $post_id); },
    ]);
}

function md_staff_metaboxes(): void
{
    foreach (md_staff_fields() as $key => $field) add_meta_box('md-staff-box-' . $key, $field['label'], 'md_staff_metabox', 'md_staff', 'normal', 'default', ['key' => $key]);
}

function md_staff_metabox($post, array $box): void
{
    $key = $box['args']['key'];
    $field = md_staff_fields()[$key];
    if ($key === '_md_staff_position') wp_nonce_field('md_staff_save', 'md_staff_nonce');
    echo '<label for="' . esc_attr($key) . '">' . esc_html($field['label']) . ($field['type'] === 'integer' ? ', лет' : '') . '</label> ';
    echo '<input class="widefat" id="' . esc_attr($key) . '" name="' . esc_attr($key) . '" value="' . esc_attr((string) get_post_meta($post->ID, $key, true)) . '" type="' . ($field['type'] === 'integer' ? 'number' : 'text') . '" ' . ($field['type'] === 'integer' ? 'min="0" step="1"' : 'maxlength="' . (2 * $field['max']) . '"') . '>';
}

function md_staff_save_meta(int $id): void
{
    if (get_post_type($id) !== 'md_staff' || wp_is_post_autosave($id) || wp_is_post_revision($id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) return;
    if (!current_user_can('manage_options') || !current_user_can('edit_post', $id)) return;
    $nonce = $_POST['md_staff_nonce'] ?? null;
    if (!is_string($nonce) || !wp_verify_nonce(wp_unslash($nonce), 'md_staff_save')) return;
    $errors = [];
    foreach (md_staff_fields() as $key => $field) {
        if (!array_key_exists($key, $_POST)) continue;
        $result = md_staff_validate_field($key, wp_unslash($_POST[$key]));
        if ($result['valid']) update_post_meta($id, $key, is_string($result['value']) ? wp_slash($result['value']) : $result['value']);
        else $errors[] = $field['label'] . ': ' . $result['error'];
    }
    if ($errors) set_transient('md_staff_errors_' . get_current_user_id(), $errors, 60);
}

function md_staff_notices(): void
{
    if (!current_user_can('manage_options')) return;
    $key = 'md_staff_errors_' . get_current_user_id();
    $errors = get_transient($key);
    if (!$errors) return;
    delete_transient($key);
    foreach ($errors as $message) echo '<div class="notice notice-error"><p>' . esc_html($message) . '</p></div>';
}
