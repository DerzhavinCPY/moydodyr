<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$project_root = dirname(__DIR__, 2);
$settings_path = $project_root . '/environment/runtime/private/local-settings.json';
$settings = json_decode(file_get_contents($settings_path), true, 512, JSON_THROW_ON_ERROR);
foreach (['database_name', 'database_user', 'table_prefix'] as $key) if (!preg_match('/^[a-z0-9_]+$/D', $settings[$key])) throw new RuntimeException('Неверное техническое имя БД.');
if (!isset($settings['salts'])) {
    foreach (['AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT'] as $key) $settings['salts'][$key] = bin2hex(random_bytes(32));
    file_put_contents($settings_path, json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$root_db = new mysqli('127.0.0.1', 'root', $settings['root_password'], '', $settings['database_port']);
$root_db->set_charset('utf8mb4');
$database = $settings['database_name']; $user = $settings['database_user'];
$password = $root_db->real_escape_string($settings['database_password']);
$root_db->query("CREATE DATABASE IF NOT EXISTS `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
foreach (['localhost', '127.0.0.1'] as $host) {
    $root_db->query("CREATE USER IF NOT EXISTS '$user'@'$host' IDENTIFIED BY '$password'");
    $root_db->query("GRANT ALL PRIVILEGES ON `$database`.* TO '$user'@'$host'");
}
$root_db->close(); unset($password);
$app_db = new mysqli('127.0.0.1', $user, $settings['database_password'], $database, $settings['database_port']);
$existing_tables = $app_db->query('SHOW TABLES')->num_rows;
$app_db->close();
$config_path = $project_root . '/source/wp-config.php';
$template = file_get_contents(__DIR__ . '/wp-config.template.php');
if (is_file($config_path) && file_get_contents($config_path) !== $template) throw new RuntimeException('Существующая конфигурация WordPress отличается; перезапись запрещена.');
if (!is_file($config_path)) file_put_contents($config_path, $template, LOCK_EX);
if (!is_dir($project_root . '/temp/wordpress')) mkdir($project_root . '/temp/wordpress', 0775, true);
$base_url = 'http://127.0.0.1:' . $settings['http_port'];
define('WP_INSTALLING', true);
define('WP_SITEURL', $base_url);
$_SERVER['HTTP_HOST'] = '127.0.0.1:' . $settings['http_port'];
$_SERVER['SERVER_NAME'] = '127.0.0.1';
$_SERVER['SERVER_PORT'] = (string) $settings['http_port'];
$_SERVER['REQUEST_URI'] = '/wp-admin/install.php';
$_SERVER['SCRIPT_NAME'] = '/wp-admin/install.php';
$_SERVER['SCRIPT_FILENAME'] = $project_root . '/source/wp-admin/install.php';
require $project_root . '/source/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
add_filter('pre_wp_mail', static fn() => true);
$fresh = !is_blog_installed();
if ($fresh) {
    if ($existing_tables !== 0) throw new RuntimeException('Непустая БД не перезаписывается.');
    $result = wp_install('МойДодыр', $settings['admin_login'], $settings['admin_email'], false, '', $settings['admin_password'], 'ru_RU');
    if (is_wp_error($result)) throw new RuntimeException($result->get_error_message());
    // Remove only the standard sample content just created in this fresh database.
    foreach (get_posts(['post_type' => ['post', 'page'], 'post_status' => 'any', 'posts_per_page' => 100, 'fields' => 'ids']) as $id) wp_delete_post($id, true);
}
$admin = get_user_by('login', $settings['admin_login']);
if (!$admin) throw new RuntimeException('Локальная учётная запись не найдена.');
wp_set_current_user($admin->ID);
wp_update_user(['ID' => $admin->ID, 'display_name' => 'Данил Державин', 'first_name' => 'Данил', 'last_name' => 'Державин']);
update_option('blogdescription', '');
update_option('timezone_string', 'Europe/Samara');
update_option('date_format', 'd.m.Y');
update_option('time_format', 'H:i');
update_option('home', $base_url);
update_option('permalink_structure', '/%postname%/');
foreach (['contact-form-7/wp-contact-form-7.php', 'moydodyr-benefits/moydodyr-benefits.php', 'moydodyr-staff/moydodyr-staff.php', 'moydodyr-messages/moydodyr-messages.php'] as $plugin) {
    $result = activate_plugin($plugin);
    if (is_wp_error($result)) throw new RuntimeException($plugin . ': ' . $result->get_error_message());
}
switch_theme('moydodyr');
flush_rewrite_rules(false);
echo 'WordPress ' . $GLOBALS['wp_version'] . " установлен; тема и четыре плагина активированы.\n";
echo 'Локальный URL: ' . $base_url . "\n";
echo "Данные входа: environment/runtime/private/local-settings.json (вне Git).\n";
