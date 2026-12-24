<?php
// Router for the PHP development server bound to 127.0.0.1.
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
$root = realpath(__DIR__ . '/../../source');
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
if (str_contains($path, "\0") || preg_match('~(?:^|/)\.~', $path)) { http_response_code(404); exit; }
$file = realpath($root . $path);
if ($file !== false && str_starts_with(strtolower(str_replace('\\', '/', $file)), strtolower(str_replace('\\', '/', $root)) . '/')) {
    if (is_file($file) || (is_dir($file) && is_file($file . '/index.php'))) return false;
}
$_SERVER['SCRIPT_FILENAME'] = $root . '/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
require $root . '/index.php';
