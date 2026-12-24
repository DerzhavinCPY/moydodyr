<?php
defined('ABSPATH') || exit;

function md_benefits_fields(): array
{
    return [
        '_md_benefit_summary' => ['label' => 'Краткий тезис', 'type' => 'string', 'max' => 300],
        '_md_benefit_order' => ['label' => 'Порядок', 'type' => 'integer'],
        '_md_benefit_service' => ['label' => 'Связанная услуга', 'type' => 'string'],
    ];
}

function md_benefits_validate_field(string $key, $value): array
{
    $valid = false;
    if ($key === '_md_benefit_order' && (is_string($value) || is_int($value))) {
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $valid = $number !== false && preg_match('/^(0|[1-9][0-9]*)$/D', (string) $value) === 1;
        if ($valid) $value = $number;
    } elseif ($key === '_md_benefit_service') {
        $valid = is_string($value) && in_array($value, ['express', 'standard', 'complex'], true);
    } elseif ($key === '_md_benefit_summary' && is_string($value)) {
        $value = trim($value);
        $valid = $value !== '' && preg_match('//u', $value) === 1 && !preg_match('/[<>\x00-\x1f\x7f]/u', $value) && preg_match_all('/./us', $value) <= 300;
    }
    return ['valid' => $valid, 'value' => $value, 'error' => $valid ? '' : 'Введите допустимое значение; прежнее сохранено.'];
}

function md_benefits_register_meta(): void
{
    foreach (md_benefits_fields() as $key => $field) {
        $args = ['type' => $field['type'], 'single' => true, 'show_in_rest' => false,
            'auth_callback' => static function ($allowed, $meta_key, $post_id): bool { return current_user_can('manage_options') && current_user_can('edit_post', $post_id); }];
        if ($key === '_md_benefit_order') $args['default'] = 0;
        register_post_meta('md_benefit', $key, $args);
    }
}

function md_benefits_metaboxes(): void
{
    foreach (md_benefits_fields() as $key => $field) add_meta_box('md-benefits-box-' . $key, $field['label'], 'md_benefits_metabox', 'md_benefit', 'normal', 'default', ['key' => $key]);
}

function md_benefits_metabox($post, array $box): void
{
    $key = $box['args']['key'];
    $field = md_benefits_fields()[$key];
    if ($key === '_md_benefit_summary') wp_nonce_field('md_benefits_save', 'md_benefits_nonce');
    $value = get_post_meta($post->ID, $key, true);
    echo '<label for="' . esc_attr($key) . '">' . esc_html($field['label']) . '</label> ';
    if ($key === '_md_benefit_service') {
        $choices = apply_filters('md_service_choices', []);
        echo '<select id="' . esc_attr($key) . '" name="' . esc_attr($key) . '"><option value="">Выберите услугу</option>';
        foreach (['express', 'standard', 'complex'] as $code) {
            $label = is_array($choices) && isset($choices[$code]) && is_string($choices[$code]) ? $choices[$code] : $code;
            echo '<option value="' . esc_attr($code) . '" ' . selected($value, $code, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
        if (!is_array($choices) || array_diff(['express', 'standard', 'complex'], array_keys($choices))) echo '<p>Поставщик названий услуг недоступен; показаны сохранённые коды.</p>';
    } else {
        echo '<input class="widefat" id="' . esc_attr($key) . '" name="' . esc_attr($key) . '" value="' . esc_attr((string) $value) . '" type="' . ($field['type'] === 'integer' ? 'number' : 'text') . '" ' . ($field['type'] === 'integer' ? 'min="0" step="1"' : 'maxlength="600"') . '>';
    }
}

function md_benefits_save_meta(int $id): void
{
    if (get_post_type($id) !== 'md_benefit' || wp_is_post_autosave($id) || wp_is_post_revision($id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) return;
    if (!current_user_can('manage_options') || !current_user_can('edit_post', $id)) return;
    $nonce = $_POST['md_benefits_nonce'] ?? null;
    if (!is_string($nonce) || !wp_verify_nonce(wp_unslash($nonce), 'md_benefits_save')) return;
    $errors = [];
    foreach (md_benefits_fields() as $key => $field) {
        if (!array_key_exists($key, $_POST)) continue;
        $result = md_benefits_validate_field($key, wp_unslash($_POST[$key]));
        if ($result['valid']) update_post_meta($id, $key, is_string($result['value']) ? wp_slash($result['value']) : $result['value']);
        else $errors[] = $field['label'] . ': ' . $result['error'];
    }
    if ($errors) set_transient('md_benefits_errors_' . get_current_user_id(), $errors, 60);
}

function md_benefits_notices(): void
{
    if (!current_user_can('manage_options')) return;
    $key = 'md_benefits_errors_' . get_current_user_id();
    $errors = get_transient($key);
    if (!$errors) return;
    delete_transient($key);
    foreach ($errors as $message) echo '<div class="notice notice-error"><p>' . esc_html($message) . '</p></div>';
}
