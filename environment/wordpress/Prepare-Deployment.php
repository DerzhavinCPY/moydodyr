<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function deployment_credential_key(string $key): bool
{
    $normal = strtolower(preg_replace('/[^a-z0-9]/i', '', $key));
    if ($normal === 'pass' || $normal === 'userpass') return true;
    foreach (['password', 'passwd', 'secret', 'token', 'apikey', 'authkey', 'licensekey', 'privatekey', 'accesskey', 'clientsecret', 'nonce', 'authorization'] as $part) {
        if (str_contains($normal, $part)) return true;
    }
    return str_ends_with($normal, 'salt');
}

function deployment_decode(string $value): array
{
    if (preg_match('/^(?:a|s|i|b|d|O|C):|^N;/', $value)) {
        $decoded = @unserialize($value, ['allowed_classes' => false]);
        if ($decoded !== false || $value === 'b:0;') return ['serialized', $decoded];
    }
    if (str_starts_with($value, '{') || str_starts_with($value, '[')) {
        $decoded = json_decode($value, true);
        if (json_last_error() === JSON_ERROR_NONE) return ['json', $decoded];
    }
    return ['plain', $value];
}

function deployment_redact($value, array &$secrets, int &$redacted)
{
    if (is_object($value)) throw new RuntimeException('An object in stored configuration requires review.');
    if (is_array($value)) {
        foreach ($value as $key => $child) {
            if (deployment_credential_key((string) $key) && is_string($child) && $child !== '') {
                if (strlen($child) >= 8) $secrets[] = $child;
                $value[$key] = '';
                $redacted++;
            } else {
                $value[$key] = deployment_redact($child, $secrets, $redacted);
            }
        }
    }
    return $value;
}

function deployment_clean_string(string $value, array &$secrets, int &$redacted): string
{
    [$format, $decoded] = deployment_decode($value);
    if ($format === 'plain') return $value;
    $clean = deployment_redact($decoded, $secrets, $redacted);
    if ($clean === $decoded) return $value;
    return $format === 'serialized' ? serialize($clean) : json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

function deployment_connection(array $settings, bool $root = false, ?string $database = null): mysqli
{
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli('127.0.0.1', $root ? 'root' : $settings['database_user'], $root ? $settings['root_password'] : $settings['database_password'], $database ?? $settings['database_name'], (int) $settings['database_port']);
    $db->set_charset('utf8mb4');
    return $db;
}

function deployment_snapshot(mysqli $db, string $prefix): array
{
    $snapshot = [];
    foreach ($db->query('SHOW TABLES')->fetch_all(MYSQLI_NUM) as [$name]) {
        if (!str_starts_with($name, $prefix) || !preg_match('/^[a-z0-9_]+$/D', $name)) throw new RuntimeException('Unexpected database table.');
        $ddl = $db->query("SHOW CREATE TABLE `$name`")->fetch_row()[1];
        $rows = $db->query("SELECT * FROM `$name`")->fetch_all(MYSQLI_ASSOC);
        $snapshot[$name] = ['ddl' => $ddl, 'rows' => $rows];
    }
    ksort($snapshot);
    if ($db->query('SHOW TRIGGERS')->num_rows !== 0 || $db->query('SHOW EVENTS')->num_rows !== 0) throw new RuntimeException('Database triggers or events require separate review.');
    return $snapshot;
}

function deployment_secrets(array $settings, array $snapshot, string $prefix): array
{
    $secrets = [$settings['database_password'], $settings['root_password'], $settings['admin_password'], ...array_values($settings['salts'])];
    foreach ($snapshot[$prefix . 'users']['rows'] as $row) {
        foreach (['user_pass', 'user_activation_key'] as $key) if (strlen($row[$key]) >= 8) $secrets[] = $row[$key];
    }
    foreach ($snapshot[$prefix . 'options']['rows'] as $row) {
        if ($row['option_name'] === 'secret_key') $secrets[] = $row['option_value'];
        if (str_contains($row['option_name'], 'sensitive')) {
            [, $decoded] = deployment_decode($row['option_value']);
            $count = 0; deployment_redact($decoded, $secrets, $count);
        }
    }
    foreach ($snapshot[$prefix . 'usermeta']['rows'] as $row) {
        if ($row['meta_key'] === 'session_tokens') {
            [, $tokens] = deployment_decode($row['meta_value']);
            if (is_array($tokens)) foreach (array_keys($tokens) as $token) if (strlen((string) $token) >= 8) $secrets[] = (string) $token;
        }
    }
    return array_values(array_unique(array_filter($secrets, static fn($value) => is_string($value) && strlen($value) >= 8)));
}

function deployment_clean_snapshot(array $snapshot, string $prefix, array &$secrets): array
{
    $clean = $snapshot;
    $changes = ['cleared_user_credentials' => 0, 'removed_private_metadata' => 0, 'removed_private_options' => 0, 'removed_cache_options' => 0, 'redacted_nested_credentials' => 0, 'emptied_operational_tables' => []];
    $empty = ['actionscheduler_actions', 'actionscheduler_claims', 'actionscheduler_groups', 'actionscheduler_logs', 'aioseo_cache', 'aioseo_notifications', 'md_messages'];
    foreach ($clean as $name => &$table) {
        $short = substr($name, strlen($prefix));
        if (in_array($short, $empty, true)) {
            $changes['emptied_operational_tables'][$short] = count($table['rows']);
            $table['rows'] = [];
            continue;
        }
        $retained = [];
        foreach ($table['rows'] as $row) {
            if ($short === 'users') {
                $row['user_pass'] = ''; $row['user_activation_key'] = '';
                $changes['cleared_user_credentials']++;
            }
            if ($short === 'usermeta' && (deployment_credential_key($row['meta_key']) || str_starts_with($row['meta_key'], 'seoboost_user_options_') || $row['meta_key'] === 'community-events-location')) {
                $changes['removed_private_metadata']++; continue;
            }
            if ($short === 'postmeta' && $row['meta_key'] === '_edit_lock') { $changes['removed_private_metadata']++; continue; }
            if ($short === 'options') {
                $nameKey = $row['option_name'];
                if (str_starts_with($nameKey, '_transient_') || str_starts_with($nameKey, '_site_transient_') || $nameKey === 'cron' || str_starts_with($nameKey, 'action_scheduler_lock_')) {
                    $changes['removed_cache_options']++; continue;
                }
                if (deployment_credential_key($nameKey) || str_contains($nameKey, 'sensitive') || $nameKey === 'new_admin_email' || str_starts_with($nameKey, 'mailserver_')) {
                    if (deployment_credential_key($nameKey) && strlen($row['option_value']) >= 8) $secrets[] = $row['option_value'];
                    $changes['removed_private_options']++; continue;
                }
            }
            if ($short === 'posts' && $row['post_password'] !== '') {
                $secrets[] = $row['post_password']; $row['post_password'] = ''; $row['post_status'] = 'draft';
            }
            foreach ($row as $key => $value) {
                if (is_string($value)) $row[$key] = deployment_clean_string($value, $secrets, $changes['redacted_nested_credentials']);
            }
            $retained[] = $row;
        }
        $table['rows'] = $retained;
    }
    unset($table);
    $sourceOptions = array_column($snapshot[$prefix . 'options']['rows'], 'option_value', 'option_name');
    $cleanOptions = array_column($clean[$prefix . 'options']['rows'], 'option_value', 'option_name');
    foreach (['md_site_settings', 'active_plugins', 'template', 'stylesheet', 'sidebars_widgets', 'aioseo_options', 'aioseo_options_dynamic'] as $key) {
        if (($sourceOptions[$key] ?? null) !== ($cleanOptions[$key] ?? null)) throw new RuntimeException('Public site configuration changed during redaction: ' . $key);
    }
    return [$clean, $changes, $cleanOptions];
}

function deployment_assert_no_secrets(string $contents, array $secrets, mysqli $db): void
{
    foreach ($secrets as $secret) {
        $forms = [$secret, $db->real_escape_string($secret), base64_encode($secret), substr(json_encode($secret, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 1, -1)];
        foreach (array_unique($forms) as $form) if (strlen($form) >= 8 && str_contains($contents, $form)) throw new RuntimeException('A source credential remains in the generated material.');
    }
    if (preg_match('/-----BEGIN (?:OPENSSH |RSA |EC |DSA |ENCRYPTED )?PRIVATE KEY-----/', $contents)) throw new RuntimeException('A private key was found in generated material.');
}

function deployment_media(array $snapshot, string $prefix): array
{
    $files = [];
    foreach ($snapshot[$prefix . 'postmeta']['rows'] as $row) {
        if ($row['meta_key'] === '_wp_attached_file') $files[] = $row['meta_value'];
        if ($row['meta_key'] === '_wp_attachment_metadata') {
            $meta = unserialize($row['meta_value'], ['allowed_classes' => false]);
            if (!is_array($meta) || empty($meta['file'])) continue;
            $folder = dirname($meta['file']); $files[] = $meta['file'];
            foreach (($meta['sizes'] ?? []) as $size) if (!empty($size['file'])) $files[] = $folder . '/' . $size['file'];
            if (!empty($meta['original_image'])) $files[] = $folder . '/' . $meta['original_image'];
        }
    }
    $files = array_values(array_unique($files)); sort($files);
    foreach ($files as $file) if (str_starts_with($file, '/') || str_contains($file, '..') || str_contains($file, '\\')) throw new RuntimeException('Non-portable media path.');
    return $files;
}

try {
    $mode = $argv[1] ?? '';
    if ($mode === 'self-test') {
        if (deployment_credential_key('passenger') || !deployment_credential_key('aiAccessToken')) throw new RuntimeException('Credential key classification failed.');
        $fixture = ['wash_prices' => ['passenger' => 500], 'label' => 'МойДодыр', 'apiToken' => 'example-secret-token'];
        $secrets = []; $count = 0;
        $clean = unserialize(deployment_clean_string(serialize($fixture), $secrets, $count), ['allowed_classes' => false]);
        if ($clean['wash_prices']['passenger'] !== 500 || $clean['label'] !== 'МойДодыр' || $clean['apiToken'] !== '' || $count !== 1) throw new RuntimeException('Serialized content redaction failed.');
        echo "Sanitizer checks: OK\n"; exit;
    }
    $root = dirname(__DIR__, 2);
    $settings = json_decode(file_get_contents($root . '/environment/runtime/private/local-settings.json'), true, 512, JSON_THROW_ON_ERROR);
    $prefix = $settings['table_prefix'];
    $db = deployment_connection($settings);
    $db->query('SET TRANSACTION READ ONLY'); $db->query('START TRANSACTION WITH CONSISTENT SNAPSHOT');
    $snapshot = deployment_snapshot($db, $prefix);
    $secrets = deployment_secrets($settings, $snapshot, $prefix);
    [$clean, $changes, $options] = deployment_clean_snapshot($snapshot, $prefix, $secrets);
    $secrets = array_values(array_unique($secrets));
    if ($mode === 'export') {
        $output = realpath($argv[2] ?? ''); $temporaryRoot = realpath($root . '/temp');
        if (!$output || !$temporaryRoot || !str_starts_with(strtolower($output . DIRECTORY_SEPARATOR), strtolower($temporaryRoot . DIRECTORY_SEPARATOR))) throw new RuntimeException('Export must stay inside project temp.');
        $sql = "SET NAMES utf8mb4;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\nSET FOREIGN_KEY_CHECKS=0;\nSTART TRANSACTION;\n";
        $counts = [];
        foreach ($clean as $tableName => $table) {
            $sql .= $table['ddl'] . ";\n";
            $counts[$tableName] = count($table['rows']);
            foreach ($table['rows'] as $row) {
                $columns = implode(',', array_map(static fn($key) => '`' . $key . '`', array_keys($row)));
                $values = implode(',', array_map(static fn($value) => $value === null ? 'NULL' : "'" . $db->real_escape_string((string) $value) . "'", array_values($row)));
                $sql .= "INSERT INTO `$tableName` ($columns) VALUES ($values);\n";
            }
        }
        $sql .= "COMMIT;\nSET FOREIGN_KEY_CHECKS=1;\n";
        deployment_assert_no_secrets($sql, $secrets, $db);
        $db->rollback();
        $db->query('SET TRANSACTION READ ONLY'); $db->query('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        $sourceUnchanged = $snapshot === deployment_snapshot($db, $prefix);
        if (!$sourceUnchanged) throw new RuntimeException('Source database changed during export; review before packaging.');
        file_put_contents($output . '/site.sql', $sql, LOCK_EX);
        $posts = [];
        foreach ($clean[$prefix . 'posts']['rows'] as $row) $posts[$row['post_type'] . ':' . $row['post_status']] = ($posts[$row['post_type'] . ':' . $row['post_status']] ?? 0) + 1;
        $summary = ['table_prefix' => $prefix, 'tables' => $counts, 'posts' => $posts, 'active_plugins' => unserialize($options['active_plugins'], ['allowed_classes' => false]), 'theme' => $options['stylesheet'], 'parent_theme' => $options['template'], 'source_url' => $options['siteurl'], 'blog_public' => $options['blog_public'], 'media_files' => deployment_media($clean, $prefix), 'redactions' => $changes, 'source_database_unchanged' => $sourceUnchanged, 'credentials_removed' => true, 'database_sha256' => hash('sha256', $sql)];
        file_put_contents($output . '/data.json', json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n", LOCK_EX);
        echo json_encode(['exported_tables' => count($counts), 'credentials_removed' => true, 'source_database_unchanged' => true, 'redactions' => $changes], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    } elseif ($mode === 'verify-archive') {
        $zip = new ZipArchive(); if ($zip->open($argv[2] ?? '') !== true) throw new RuntimeException('Cannot open package.');
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (str_ends_with($name, '/')) continue;
            deployment_assert_no_secrets($zip->getFromIndex($i), $secrets, $db);
        }
        $zip->close(); echo "Source credentials and private keys in package: 0\n";
    } elseif ($mode === 'restore-check') {
        $sql = file_get_contents($argv[2] ?? ''); deployment_assert_no_secrets($sql, $secrets, $db);
        $name = 'md_shipcheck_' . bin2hex(random_bytes(6));
        $admin = deployment_connection($settings, true);
        $admin->query("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        try {
            $admin->select_db($name); $admin->multi_query($sql);
            do { if ($result = $admin->store_result()) $result->free(); } while ($admin->more_results() && $admin->next_result());
            foreach ($clean as $tableName => $table) {
                $restored = $admin->query("SELECT * FROM `$tableName`")->fetch_all(MYSQLI_ASSOC);
                if ($restored !== $table['rows']) throw new RuntimeException('Restored content differs: ' . $tableName);
            }
            $count = $admin->query("SELECT COUNT(*) n FROM `{$prefix}users` WHERE user_pass<>'' OR user_activation_key<>''")->fetch_assoc()['n'];
            if ((int) $count !== 0) throw new RuntimeException('Restored credentials are not empty.');
        } finally { $admin->query("DROP DATABASE `$name`"); $admin->close(); }
        echo json_encode(['restored_tables_match' => count($clean), 'restored_credentials' => 0, 'temporary_database_removed' => true], JSON_THROW_ON_ERROR) . "\n";
    } else { throw new RuntimeException('Unknown preparation mode.'); }
    $db->rollback(); $db->close();
} catch (Throwable $error) {
    fwrite(STDERR, 'Preparation stopped: ' . $error->getMessage() . "\n"); exit(1);
}
