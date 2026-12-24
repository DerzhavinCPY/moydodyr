<?php
defined('ABSPATH') || exit;

function md_messages_require_admin(): void
{
    if (!current_user_can('manage_options')) wp_die(esc_html('Недостаточно прав.'), '', ['response' => 403]);
}

function md_messages_positive_id($value): int
{
    if (!is_string($value) && !is_int($value)) return 0;
    if (!preg_match('/^[1-9][0-9]*$/D', (string) $value)) return 0;
    $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $number === false ? 0 : $number;
}

function md_messages_admin_url(array $args = []): string
{
    return add_query_arg(['page' => 'md_messages'] + $args, admin_url('admin.php'));
}

function md_messages_menu(): void
{
    add_menu_page('Сообщения', 'Сообщения', 'manage_options', 'md_messages', 'md_messages_screen', 'dashicons-email');
}

function md_messages_post_guard(string $action): void
{
    md_messages_require_admin();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset($_POST['_wpnonce']) || !is_string($_POST['_wpnonce'])) wp_die(esc_html('Недопустимый запрос.'), '', ['response' => 403]);
    check_admin_referer($action);
}

function md_messages_redirect(string $status, array $args = []): void
{
    wp_safe_redirect(md_messages_admin_url(['status' => $status] + $args));
    exit;
}

function md_messages_create_action(): void
{
    md_messages_post_guard('md_messages_create');
    $input = [];
    foreach (['sender_name', 'sender_email', 'message'] as $key) $input[$key] = isset($_POST[$key]) ? wp_unslash($_POST[$key]) : null;
    $result = md_messages_insert($input);
    if (is_wp_error($result)) {
        $errors = $result->get_error_data();
        set_transient('md_messages_errors_' . get_current_user_id(), is_array($errors) ? $errors : ['storage' => $result->get_error_message()], 60);
        md_messages_redirect('error', ['view' => 'create']);
    }
    md_messages_redirect('created', ['id' => $result]);
}

function md_messages_delete_action(): void
{
    $id = md_messages_positive_id($_POST['id'] ?? null);
    md_messages_post_guard('md_messages_delete_' . $id);
    if (!$id || ($_POST['confirm'] ?? null) !== '1') md_messages_redirect('not-confirmed');
    md_messages_redirect(md_messages_delete($id) ? 'deleted' : 'not-found');
}

function md_messages_settings_action(): void
{
    md_messages_post_guard('md_messages_settings');
    $id = md_messages_positive_id($_POST['form_id'] ?? null);
    if (!$id || !class_exists('WPCF7_ContactForm') || get_post_type($id) !== 'wpcf7_contact_form' || get_post_status($id) !== 'publish') md_messages_redirect('invalid-form');
    update_option('md_messages_cf7_form_id', $id, false);
    md_messages_redirect('settings-saved');
}

function md_messages_notices(): void
{
    if (!current_user_can('manage_options')) return;
    if (!md_messages_schema_ready()) echo '<div class="notice notice-error"><p>МойДодыр: таблица сообщений не готова. Проверьте доступ базы данных к созданию таблиц. Форма обратной связи недоступна.</p></div>';
    if (!class_exists('WPCF7_ContactForm')) echo '<div class="notice notice-warning"><p>МойДодыр: Contact Form 7 отсутствует. Сохранённые сообщения доступны в разделе «Сообщения»; контактная форма недоступна.</p></div>';
}

function md_messages_created_label(string $utc): string
{
    return get_date_from_gmt($utc, get_option('date_format') . ' ' . get_option('time_format'));
}

function md_messages_screen(): void
{
    md_messages_require_admin();
    echo '<div class="wrap"><h1>Сообщения</h1>';
    $statuses = ['created' => 'Сообщение создано.', 'deleted' => 'Сообщение удалено.', 'settings-saved' => 'Форма выбрана.', 'invalid-form' => 'Укажите ID существующей опубликованной формы Contact Form 7.', 'not-found' => 'Сообщение не найдено или операция не выполнена.', 'not-confirmed' => 'Удаление не подтверждено.', 'error' => 'Сообщение не сохранено.'];
    $status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
    if (isset($statuses[$status])) echo '<div class="notice ' . (in_array($status, ['created', 'deleted', 'settings-saved'], true) ? 'notice-success' : 'notice-error') . '"><p>' . esc_html($statuses[$status]) . '</p></div>';
    $key = 'md_messages_errors_' . get_current_user_id();
    $errors = get_transient($key);
    if (is_array($errors)) {
        delete_transient($key);
        foreach ($errors as $field => $error) {
            $labels = ['sender_name' => 'Имя', 'sender_email' => 'Email', 'message' => 'Сообщение', 'storage' => 'Хранилище'];
            echo '<div class="notice notice-error"><p>' . esc_html(($labels[$field] ?? 'Поле') . ': ' . $error) . '</p></div>';
        }
    }
    echo '<p><a href="' . esc_url(md_messages_admin_url()) . '">Все сообщения</a> | <a href="' . esc_url(md_messages_admin_url(['view' => 'create'])) . '">Создать сообщение</a></p>';
    if (($_GET['view'] ?? '') === 'create') md_messages_create_screen();
    elseif (array_key_exists('id', $_GET)) md_messages_detail_screen(md_messages_positive_id($_GET['id']));
    else md_messages_list_screen();
    md_messages_form_settings_screen();
    echo '</div>';
}

function md_messages_create_screen(): void
{
    echo '<h2>Создать сообщение</h2><form action="' . esc_url(admin_url('admin-post.php')) . '" method="post"><input type="hidden" name="action" value="md_messages_create">';
    wp_nonce_field('md_messages_create');
    echo '<table class="form-table"><tbody>';
    foreach (['sender_name' => ['Имя', 400, 'text'], 'sender_email' => ['Email', 508, 'email']] as $key => [$label, $max, $type]) echo '<tr><th><label for="md-' . esc_attr($key) . '">' . esc_html($label) . '</label></th><td><input class="regular-text" id="md-' . esc_attr($key) . '" name="' . esc_attr($key) . '" type="' . esc_attr($type) . '" maxlength="' . $max . '" required></td></tr>';
    echo '<tr><th><label for="md-message">Сообщение</label></th><td><textarea class="large-text" id="md-message" name="message" rows="8" maxlength="20000" required></textarea></td></tr></tbody></table>';
    submit_button('Создать сообщение');
    echo '</form>';
}

function md_messages_detail_screen(int $id): void
{
    $row = md_messages_read($id);
    if (!$row) { echo '<p>Сообщение не найдено.</p>'; return; }
    echo '<h2>Сообщение № ' . esc_html((string) $row->id) . '</h2><dl>';
    foreach (['Имя' => $row->sender_name, 'Email' => $row->sender_email, 'Создано' => md_messages_created_label($row->created_at)] as $label => $value) echo '<dt><strong>' . esc_html($label) . '</strong></dt><dd>' . esc_html($value) . '</dd>';
    echo '</dl><h3>Текст</h3><div class="md-messages-body">' . nl2br(esc_html($row->message)) . '</div>';
    echo '<form action="' . esc_url(admin_url('admin-post.php')) . '" method="post"><input type="hidden" name="action" value="md_messages_delete"><input type="hidden" name="id" value="' . esc_attr((string) $row->id) . '">';
    wp_nonce_field('md_messages_delete_' . $row->id);
    echo '<p><label><input type="checkbox" name="confirm" value="1" required> Подтверждаю удаление этого сообщения. Восстановление не предусмотрено.</label></p>';
    submit_button('Удалить сообщение', 'delete');
    echo '</form>';
}

function md_messages_list_screen(): void
{
    $data = md_messages_page(md_messages_positive_id($_GET['paged'] ?? 1) ?: 1);
    echo '<table class="widefat striped"><thead><tr><th>ID</th><th>Дата</th><th>Имя</th><th>Email</th><th>Просмотр</th></tr></thead><tbody>';
    foreach ($data['rows'] as $row) {
        echo '<tr><td>' . esc_html((string) $row->id) . '</td><td>' . esc_html(md_messages_created_label($row->created_at)) . '</td><td>' . esc_html($row->sender_name) . '</td><td>' . esc_html($row->sender_email) . '</td><td><a href="' . esc_url(md_messages_admin_url(['id' => $row->id])) . '">Открыть</a></td></tr>';
    }
    if (!$data['rows']) echo '<tr><td colspan="5">Сообщений нет.</td></tr>';
    echo '</tbody></table>';
    if ($data['total'] > 20) echo '<div class="tablenav"><div class="tablenav-pages">' . paginate_links(['base' => add_query_arg('paged', '%#%', md_messages_admin_url()), 'format' => '', 'current' => $data['page'], 'total' => (int) ceil($data['total'] / 20)]) . '</div></div>';
}

function md_messages_form_settings_screen(): void
{
    $id = md_messages_positive_id(get_option('md_messages_cf7_form_id', 0));
    echo '<h2>Контактная форма</h2><p>Выберите существующую форму Contact Form 7 с обязательными полями: <code>[text* md_name maxlength:400]</code>, <code>[email* md_email maxlength:508]</code> и <code>[textarea* md_message maxlength:20000]</code>. Дополнительные настройки: <code>skip_mail: on</code>; режим demo_mode выключен. Сервер ограничивает имя 200 символами, email — 254, сообщение — 10000; увеличенный предел полей браузера позволяет вводить символы вне основной плоскости Unicode. Текст успешного ответа задаётся в самой форме после согласования.</p>';
    echo '<p>Состояние: ' . (md_messages_form_ready(false, $id) ? 'форма и хранилище готовы.' : 'форма или хранилище не готовы; публичная отправка недоступна.') . '</p>';
    echo '<form action="' . esc_url(admin_url('admin-post.php')) . '" method="post"><input type="hidden" name="action" value="md_messages_settings">';
    wp_nonce_field('md_messages_settings');
    echo '<label for="md-form-id">ID формы</label> <input id="md-form-id" name="form_id" type="number" min="1" step="1" value="' . esc_attr($id ? (string) $id : '') . '" required>';
    submit_button('Сохранить выбор формы');
    echo '</form>';
}
