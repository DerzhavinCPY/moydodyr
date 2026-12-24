<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/Import-Content.php';

/** Roll back only while the original record, metadata and file are still intact. */
function md_content_rollback_entrance(int $old_id, int $new_id, array $previous, int $benefit_id, array $old_state): bool
{
    $old = get_post($old_id);
    $file = $old ? wp_get_original_image_path($old_id) : false;
    if (!$old || $old->post_type !== 'attachment' || get_post_meta($old_id) !== $old_state['meta']
        || !$file || !is_file($file) || realpath($file) !== realpath($old_state['file']) || hash_file('sha256', $file) !== $old_state['hash']) return false;
    update_option('md_site_settings', $previous);
    set_post_thumbnail($benefit_id, $old_id);
    if (get_option('md_site_settings') !== $previous || get_post_thumbnail_id($benefit_id) !== $old_id) throw new RuntimeException('Не восстановлены прежние привязки; новое вложение сохранено.');
    if ($new_id && get_post($new_id)) {
        md_content_delete_media($new_id);
    }
    return true;
}

/** One approved replacement, using WordPress media APIs rather than overwriting uploaded bytes. */
function md_content_update_entrance(string $root): int
{
    if (!current_user_can('manage_options') || !current_user_can('upload_files')) throw new RuntimeException('Нужны права администратора и загрузки файлов.');
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    $source = 'content/media/gallery/entrance.png';
    $old_source = 'content/media/gallery/entrance.webp';
    $digest = '8dd5b71842131159a861fa52336529d6c7edbee72bcd72f603b1543db478b59f';
    $path = md_content_image_path($root, $source, 'gallery');
    if (hash_file('sha256', $path) !== $digest || hash_file('sha256', $root . '/visualizations/gallery-reference/front-entrance-v2.png') !== $digest) throw new RuntimeException('Новый исходник не совпадает с утверждённым эталоном.');
    $data = md_content_read_imports($root);
    if ($data['gallery'][0]['image'] !== $source) throw new RuntimeException('Новый въезд не назначен первым в исходных данных.');
    $benefit_data = md_content_json($root . '/content/imports/benefits.json', 'items');
    $benefit_source = array_values(array_filter($benefit_data, static fn($item) => $item['id'] === 4));
    $benefit = md_content_find_post('md_benefit', 'benefit-4', 'benefit:4');
    if (count($benefit_source) !== 1 || $benefit_source[0]['image'] !== $source || !$benefit) throw new RuntimeException('Нужна утверждённая карточка мастера с новым источником изображения.');
    $previous = get_option('md_site_settings');
    if (!is_array($previous) || count($previous['gallery'] ?? []) !== 13) throw new RuntimeException('Не найден утверждённый порядок галереи.');
    $old = get_posts(['post_type'=>'attachment','post_status'=>['inherit','publish','private','trash'],'meta_key'=>'_md_content_source','meta_value'=>$old_source,'posts_per_page'=>2]);
    if (count($old) > 1 || ($old && $old[0]->post_status === 'trash')) throw new RuntimeException('Коллизия старого изображения.');
    $new_id = md_content_find_media($root, $source, 'gallery');
    global $wpdb;
    if ((int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='attachment'") !== 35) throw new RuntimeException('Количество вложений не совпадает с исходным набором 35.');
    if (!$old) {
        if (!$new_id || $previous['gallery'][0] !== $new_id || get_post_thumbnail_id($benefit->ID) !== $new_id || get_post_mime_type($new_id) !== 'image/png') throw new RuntimeException('Состояние уже выполненной замены не согласовано.');
        return $new_id;
    }
    if ($new_id) throw new RuntimeException('Одновременно существуют старый и новый исходники; нужна проверка происхождения.');
    $old_id = $old[0]->ID;
    if ($previous['gallery'][0] !== $old_id) throw new RuntimeException('Первый кадр уже изменён другим действием.');
    $uses = array_map('intval', $wpdb->get_col($wpdb->prepare("SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key='_thumbnail_id' AND meta_value=%s", (string)$old_id)));
    if ($uses !== [$benefit->ID]) throw new RuntimeException('Обнаружена посторонняя привязка старого изображения.');
    $old_digest = 'df6ab58b1421ed22f5bc546ac568b3424a5e2a1b41272a5590a9a2ca594d9c41';
    $old_file = wp_get_original_image_path($old_id);
    $old_meta = wp_get_attachment_metadata($old_id);
    if (!$old_file || !is_file($old_file) || hash_file('sha256', $old_file) !== $old_digest || get_post_meta($old_id, '_md_content_sha256', true) !== $old_digest) throw new RuntimeException('Старое вложение имеет другое содержимое.');
    $upload_root = realpath($root . '/source/wp-content/uploads');
    $old_file = realpath($old_file);
    if (!$upload_root || !$old_file || !str_starts_with(str_replace('\\','/',$old_file), str_replace('\\','/',$upload_root) . '/') || basename($old_file) !== 'entrance.webp') throw new RuntimeException('Старый файл находится вне ожидаемой медиатеки.');
    if (!is_array($old_meta) || get_post_meta($old_id, '_wp_attachment_backup_sizes', true)) throw new RuntimeException('Неожиданные резервные изображения; удаление остановлено.');
    foreach (['thumb','original_image','source_image','animated_video','animated_video_poster'] as $key) if (!empty($old_meta[$key])) throw new RuntimeException('Неожиданный сопутствующий файл старого изображения.');
    $old_files = [$old_file];
    foreach ($old_meta['sizes'] ?? [] as $size) {
        $name = $size['file'] ?? '';
        if (!is_string($name) || basename($name) !== $name || !preg_match('/^entrance-[0-9]+x[0-9]+\.webp$/D', $name)) throw new RuntimeException('Неожиданное имя уменьшенного изображения.');
        $old_files[] = dirname($old_file) . '/' . $name;
    }
    $old_attached = get_post_meta($old_id, '_wp_attached_file', true);
    if ((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key='_wp_attached_file' AND meta_value=%s", $old_attached)) !== 1) throw new RuntimeException('Старый файл используется другим вложением.');
    $old_state = ['meta'=>get_post_meta($old_id),'file'=>$old_file,'hash'=>$old_digest];
    $new_id = 0;
    try {
        $image = $data['gallery'][0];
        $new_id = md_content_media($root, $source, 'gallery', $image['caption'], $image['caption'], $image['alt']);
        if (hash_file('sha256', wp_get_original_image_path($new_id)) !== $digest || get_post_mime_type($new_id) !== 'image/png') throw new RuntimeException('Не подтверждён новый PNG в медиатеке.');
        $updated = $previous; $updated['gallery'][0] = $new_id;
        update_option('md_site_settings', $updated);
        set_post_thumbnail($benefit->ID, $new_id);
        if (md_theme_settings()['gallery'] !== $updated['gallery'] || get_post_thumbnail_id($benefit->ID) !== $new_id) throw new RuntimeException('Не сохранены новые привязки.');
        md_content_delete_media($old_id);
    } catch (Throwable $error) {
        if (!md_content_rollback_entrance($old_id, $new_id, $previous, $benefit->ID, $old_state)) throw new RuntimeException('Новое рабочее изображение сохранено. Старое вложение ' . $old_id . ' частично удалено; требуется проверка его записи и файлов.', 0, $error);
        throw $error;
    }
    foreach ($old_files as $old_path) if (is_file($old_path) && !wp_delete_file_from_directory($old_path, dirname($old_file))) throw new RuntimeException('Остался файл заменённого изображения: ' . basename($old_path));
    return $new_id;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require __DIR__ . '/Bootstrap.php';
    echo json_encode(['attachment_id'=>md_content_update_entrance(dirname(__DIR__, 2))], JSON_UNESCAPED_UNICODE) . "\n";
}
