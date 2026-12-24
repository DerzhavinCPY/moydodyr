<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$local_project_root = dirname(__DIR__, 2);
$md_local_settings = json_decode(file_get_contents($local_project_root . '/environment/runtime/private/local-settings.json'), true, 512, JSON_THROW_ON_ERROR);
$_SERVER['HTTP_HOST'] = '127.0.0.1:' . $md_local_settings['http_port'];
$_SERVER['SERVER_NAME'] = '127.0.0.1';
$_SERVER['SERVER_PORT'] = (string) $md_local_settings['http_port'];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
require_once $local_project_root . '/source/wp-load.php';
$local_admin = get_user_by('login', $md_local_settings['admin_login']);
if (!$local_admin) throw new RuntimeException('Технический администратор не найден.');
wp_set_current_user($local_admin->ID);
return $md_local_settings;
