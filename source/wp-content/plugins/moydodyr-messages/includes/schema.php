<?php
defined('ABSPATH') || exit;

function md_messages_normalize_fields($input): array
{
    $values = []; $errors = [];
    foreach (['sender_name' => 200, 'sender_email' => 254, 'message' => 10000] as $key => $limit) {
        $raw = is_array($input) ? ($input[$key] ?? null) : null;
        if (!is_string($raw)) { $errors[$key] = 'Введите строку.'; continue; }
        $value = trim($raw);
        if ($value === '' || preg_match('//u', $value) !== 1) { $errors[$key] = 'Заполните поле допустимым текстом.'; continue; }
        if (preg_match($key === 'message' ? '/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u' : '/[\x00-\x1f\x7f]/u', $value)) { $errors[$key] = 'Недопустимые управляющие символы.'; continue; }
        if (preg_match_all('/./us', $value) > $limit) { $errors[$key] = 'Допустимо не более ' . $limit . ' символов.'; continue; }
        $values[$key] = $value;
    }
    return ['values' => $values, 'errors' => $errors];
}

function md_messages_validate($input): array
{
    $result = md_messages_normalize_fields($input);
    if (isset($result['values']['sender_email']) && !is_email($result['values']['sender_email'])) $result['errors']['sender_email'] = 'Введите корректный email.';
    return $result;
}

function md_messages_table(): string
{
    global $wpdb;
    return $wpdb->prefix . 'md_messages';
}

function md_messages_db_call(callable $operation)
{
    global $wpdb;
    $previous = $wpdb->suppress_errors(true);
    try { return $operation($wpdb); } finally { $wpdb->suppress_errors($previous); }
}

function md_messages_schema_ready(bool $check_version = true): bool
{
    if ($check_version && (string) get_option('md_messages_db_version', '') !== '1') return false;
    return md_messages_db_call(static function ($db): bool {
        $columns = $db->get_results($db->prepare('SHOW COLUMNS FROM %i', md_messages_table()), ARRAY_A);
        $indexes = $db->get_results($db->prepare('SHOW INDEX FROM %i', md_messages_table()), ARRAY_A);
        return is_array($columns) && is_array($indexes) && md_messages_structure_ready($columns, $indexes);
    });
}

function md_messages_structure_ready(array $columns, array $indexes): bool
{
    if (count($columns) !== 5) return false;
    $columns = array_column($columns, null, 'Field');
    foreach (['id' => '/^bigint(?:\([0-9]+\))? unsigned$/i', 'created_at' => '/^datetime$/i', 'sender_name' => '/^varchar\(200\)$/i', 'sender_email' => '/^varchar\(254\)$/i', 'message' => '/^text$/i'] as $key => $pattern) {
        if (!isset($columns[$key]) || !preg_match($pattern, $columns[$key]['Type']) || $columns[$key]['Null'] !== 'NO') return false;
    }
    if ($columns['id']['Key'] !== 'PRI' || !str_contains($columns['id']['Extra'], 'auto_increment')) return false;
    $groups = [];
    foreach ($indexes as $index) {
        if (!isset($index['Key_name'], $index['Column_name'], $index['Non_unique'], $index['Seq_in_index'])) return false;
        $name = $index['Key_name'];
        $sequence = (int) $index['Seq_in_index'];
        if ($sequence < 1 || isset($groups[$name][$sequence])) return false;
        if ((int) $index['Non_unique'] === 0 && $name !== 'PRIMARY') return false;
        $groups[$name][$sequence] = [$index['Column_name'], (int) $index['Non_unique']];
    }
    return ($groups['PRIMARY'] ?? []) === [1 => ['id', 0]] && ($groups['created_at'] ?? []) === [1 => ['created_at', 1]];
}

function md_messages_install(): void
{
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = md_messages_table();
    $collation = $wpdb->get_charset_collate();
    md_messages_db_call(static function () use ($table, $collation): void {
        dbDelta("CREATE TABLE $table (
id bigint unsigned NOT NULL AUTO_INCREMENT,
created_at datetime NOT NULL,
sender_name varchar(200) NOT NULL,
sender_email varchar(254) NOT NULL,
message text NOT NULL,
PRIMARY KEY  (id),
KEY created_at (created_at)
) $collation;");
    });
    if (md_messages_schema_ready(false)) update_option('md_messages_db_version', '1', false);
}

function md_messages_upgrade(): void
{
    if (current_user_can('manage_options') && (string) get_option('md_messages_db_version', '') !== '1') md_messages_install();
}

function md_messages_insert($input)
{
    $result = md_messages_validate($input);
    if ($result['errors']) return new WP_Error('md_messages_invalid', 'Проверьте поля сообщения.', $result['errors']);
    if (!md_messages_schema_ready()) return new WP_Error('md_messages_unavailable', 'Хранилище сообщений недоступно.');
    return md_messages_db_call(static function ($db) use ($result) {
        $inserted = $db->insert(md_messages_table(), ['created_at' => current_time('mysql', true)] + $result['values'], ['%s', '%s', '%s', '%s']);
        return $inserted === 1 ? (int) $db->insert_id : new WP_Error('md_messages_insert_failed', 'Не удалось сохранить сообщение. Попробуйте позже.');
    });
}

function md_messages_read(int $id)
{
    if ($id < 1 || !md_messages_schema_ready()) return null;
    return md_messages_db_call(static function ($db) use ($id) { return $db->get_row($db->prepare('SELECT id, created_at, sender_name, sender_email, message FROM %i WHERE id = %d', md_messages_table(), $id)); });
}

function md_messages_page(int $page): array
{
    if (!md_messages_schema_ready()) return ['total' => 0, 'page' => 1, 'rows' => []];
    return md_messages_db_call(static function ($db) use ($page): array {
        $total = (int) $db->get_var($db->prepare('SELECT COUNT(*) FROM %i', md_messages_table()));
        $page = max(1, min($page, (int) max(1, ceil($total / 20))));
        $rows = $db->get_results($db->prepare('SELECT id, created_at, sender_name, sender_email FROM %i ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d', md_messages_table(), 20, ($page - 1) * 20));
        return ['total' => $total, 'page' => $page, 'rows' => $rows ?: []];
    });
}

function md_messages_delete(int $id): bool
{
    if ($id < 1 || !md_messages_schema_ready()) return false;
    return md_messages_db_call(static function ($db) use ($id): bool { return $db->delete(md_messages_table(), ['id' => $id], ['%d']) === 1; });
}
