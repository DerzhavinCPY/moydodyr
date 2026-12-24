<?php
/** Первоначальное наполнение новой локальной базы из утверждённых данных. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$projectRoot = dirname(__DIR__, 2);
$phase = $argv[1] ?? '';
$phases = ['initialize', 'activate-seo', 'content', 'editorial', 'contact', 'seo', 'verify'];
if (!in_array($phase, $phases, true)) {
    fwrite(STDERR, "Не указан допустимый этап первоначальной подготовки.\n");
    exit(1);
}
$settingsPath = $projectRoot . '/environment/runtime/private/local-settings.json';
$privateSettings = json_decode(file_get_contents($settingsPath), true, 512, JSON_THROW_ON_ERROR);
set_exception_handler(static function (Throwable $error) use ($privateSettings): void {
    $message = $error->getMessage();
    $secrets = [
        $privateSettings['root_password'] ?? '',
        $privateSettings['database_password'] ?? '',
        $privateSettings['admin_password'] ?? '',
        ...array_values($privateSettings['salts'] ?? []),
    ];
    foreach ($secrets as $secret) {
        if (is_string($secret) && $secret !== '') {
            $message = str_replace($secret, '[скрыто]', $message);
        }
    }
    fwrite(STDERR, $message . "\n");
    exit(1);
});

// Почтовые и внешние HTTP-запросы не нужны первоначальному наполнению.
$GLOBALS['wp_filter']['pre_wp_mail'][PHP_INT_MAX][] = [
    'function' => static fn() => true,
    'accepted_args' => 2,
];
if (!defined('WP_HTTP_BLOCK_EXTERNAL')) {
    define('WP_HTTP_BLOCK_EXTERNAL', true);
}
$scripts = $projectRoot . '/environment/wordpress/';

if ($phase === 'initialize') {
    require $scripts . 'Initialize.php';
    update_option('WPLANG', is_file(WP_LANG_DIR . '/ru_RU.mo') ? 'ru_RU' : '');
    exit;
}

if ($phase === 'contact') {
    require $scripts . 'Configure-Contact.php';
    exit;
}
if ($phase === 'seo') {
    require $scripts . 'Configure-Seo.php';
    exit;
}

require $scripts . 'Bootstrap.php';
if ($phase === 'activate-seo') {
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    $plugin = 'all-in-one-seo-pack/all_in_one_seo_pack.php';
    if (!is_plugin_active($plugin)) {
        $result = activate_plugin($plugin);
        if (is_wp_error($result)) {
            throw new RuntimeException($result->get_error_message());
        }
    }
    if (!is_plugin_active($plugin)) {
        throw new RuntimeException('SEO-плагин не активирован.');
    }
    echo "SEO-плагин активирован.\n";
    exit;
}
if ($phase === 'content') {
    require_once $scripts . 'Import-Content.php';
    md_content_import($projectRoot);
    echo "Страницы, сотрудники, галерея и навигация сохранены.\n";
    exit;
}
if ($phase === 'editorial') {
    require_once $scripts . 'Import-Editorial.php';
    md_editorial_import($projectRoot);
    echo "Преимущества и новости сохранены.\n";
    exit;
}

require_once ABSPATH . 'wp-admin/includes/plugin.php';
foreach ([
    'moydodyr-benefits/moydodyr-benefits.php',
    'moydodyr-staff/moydodyr-staff.php',
    'moydodyr-messages/moydodyr-messages.php',
    'contact-form-7/wp-contact-form-7.php',
    'all-in-one-seo-pack/all_in_one_seo_pack.php',
] as $plugin) {
    if (!is_plugin_active($plugin)) {
        throw new RuntimeException('Не активирован необходимый плагин: ' . $plugin);
    }
}
if (get_stylesheet() !== 'moydodyr') {
    throw new RuntimeException('Не активирована тема сайта.');
}
foreach (['page' => 8, 'md_staff' => 22, 'md_benefit' => 15, 'post' => 3] as $type => $expected) {
    if ((int) wp_count_posts($type)->publish !== $expected) {
        throw new RuntimeException('Не совпало количество опубликованных материалов: ' . $type);
    }
}
$site = md_theme_settings();
$washCount = array_sum(array_map('count', $site['wash_prices']));
if (count($site['gallery']) !== 13 || $washCount !== 9 || count($site['repair']) !== 9 || count($site['cafe']) !== 20) {
    throw new RuntimeException('Не совпал состав галереи, цен или меню кафе.');
}
$formId = (int) get_option('md_messages_cf7_form_id', 0);
if (!md_messages_schema_ready() || !md_messages_form_ready(false, $formId)) {
    throw new RuntimeException('Контактная форма или таблица сообщений не готовы.');
}
if (is_file(WP_LANG_DIR . '/ru_RU.mo') && get_option('WPLANG') !== 'ru_RU') {
    throw new RuntimeException('Не выбран имеющийся русский язык сайта.');
}
echo "Исходное наполнение и необходимые функции проверены.\n";
