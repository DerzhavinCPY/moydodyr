<?php
// Local project configuration. Credentials are stored outside the document root.
$project_root = dirname(__DIR__);
$local_settings = json_decode(file_get_contents($project_root . '/environment/runtime/private/local-settings.json'), true, 512, JSON_THROW_ON_ERROR);
define('DB_NAME', $local_settings['database_name']);
define('DB_USER', $local_settings['database_user']);
define('DB_PASSWORD', $local_settings['database_password']);
define('DB_HOST', '127.0.0.1:' . $local_settings['database_port']);
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');
define('WP_HOME', 'http://127.0.0.1:' . $local_settings['http_port']);
if (!defined('WP_SITEURL')) define('WP_SITEURL', WP_HOME);
$table_prefix = $local_settings['table_prefix'];
foreach ($local_settings['salts'] as $key => $value) define($key, $value);
unset($local_settings);
define('WP_ENVIRONMENT_TYPE', 'local');
define('WP_DEBUG', true);
define('WP_DEBUG_DISPLAY', false);
define('WP_DEBUG_LOG', $project_root . '/environment/runtime/logs/wordpress.log');
define('WP_TEMP_DIR', $project_root . '/temp/wordpress/');
define('DISABLE_WP_CRON', true);
define('AUTOMATIC_UPDATER_DISABLED', true);
define('FS_METHOD', 'direct');
if (!defined('ABSPATH')) define('ABSPATH', __DIR__ . '/');
require_once ABSPATH . 'wp-settings.php';
