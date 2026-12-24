<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function md_content_json(string $file, string $key): array
{
    $data = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data) || ($data['status'] ?? '') !== 'утверждено' || !isset($data[$key]) || !is_array($data[$key])) throw new RuntimeException('Нужен утверждённый набор: ' . basename($file));
    return $data[$key];
}

function md_content_image_path(string $root, string $relative, string $group): string
{
    $prefix = 'content/media/' . $group . '/';
    if (!str_starts_with($relative, $prefix) || basename($relative) !== substr($relative, strlen($prefix)) || str_contains($relative, '\\')) throw new RuntimeException('Неверное размещение изображения.');
    $directory = realpath($root . '/' . $prefix);
    $path = realpath($root . '/' . $relative);
    if (!$directory || !$path || dirname($path) !== $directory || !is_file($path) || !getimagesize($path)) throw new RuntimeException('Исходное изображение недоступно: ' . $relative);
    return $path;
}

function md_content_require_id_set(array $records,int $count,string $label):void
{
    $ids=[];
    foreach($records as$record){
        if(!is_array($record)||!is_int($record['id']??null))throw new RuntimeException('Неверный ID: '.$label);
        $ids[]=$record['id'];
    }
    sort($ids,SORT_NUMERIC);
    if($ids!==range(1,$count))throw new RuntimeException('Набор ID не совпадает с утверждённым: '.$label);
}

function md_content_read_imports(string $root): array
{
    $pages = md_content_json($root . '/content/imports/pages.json', 'pages');
    $gallery = md_content_json($root . '/content/imports/gallery.json', 'images');
    $staff = md_content_json($root . '/content/imports/staff.json', 'people');
    return md_content_validate_imports($root,['pages'=>$pages,'gallery'=>$gallery,'staff'=>$staff]);
}

function md_content_validate_imports(string $root,array $data):array
{
    $pages=$data['pages'];$gallery=$data['gallery'];$staff=$data['staff'];
    $required_pages = ['home', 'services', 'booking', 'gallery', 'contacts', 'about', 'news', 'cafe'];
    $slugs = [];
    foreach ($pages as $page) {
        if (!is_array($page) || !is_string($page['slug'] ?? null) || !in_array($page['slug'], $required_pages, true) || isset($slugs[$page['slug']])) throw new RuntimeException('Неверная или повторная страница.');
        foreach (['title', 'content', 'navigation_label'] as $key) if (!is_string($page[$key] ?? null) || ($key !== 'content' && trim($page[$key]) === '')) throw new RuntimeException('Неполные данные страницы.');
        $slugs[$page['slug']] = true;
    }
    if (count($slugs) !== 8 || count($gallery) !== 13 || count($staff) !== 22) throw new RuntimeException('Количество исходных страниц, кадров или сотрудников не совпадает с заданием.');
    md_content_require_id_set($staff,22,'сотрудники');
    $filenames = ['entrance.png','aerial.webp','office-exterior.webp','parking.webp','reception.webp','barista.webp','waiting-area.webp','polo-exterior.webp','polo-interior.webp','xtrail-foam.webp','xtrail-trunk.webp','prado-exterior.webp','prado-interior.webp'];
    foreach ($gallery as $index => $image) {
        if (($image['id'] ?? null) !== $index + 1 || ($image['image'] ?? '') !== 'content/media/gallery/' . $filenames[$index]) throw new RuntimeException('Нарушен утверждённый порядок галереи.');
        foreach (['alt', 'caption'] as $key) if (!is_string($image[$key] ?? null) || trim($image[$key]) === '') throw new RuntimeException('Пустая подпись или alt галереи.');
        md_content_image_path($root, $image['image'], 'gallery');
    }
    $ids = []; $names = []; $photos = []; $counts = [];
    foreach ($staff as $person) {
        if (!is_int($person['id'] ?? null) || $person['id'] < 1 || isset($ids[$person['id']])) throw new RuntimeException('Неверный или повторный ID сотрудника.');
        if (!is_string($person['name'] ?? null) || trim($person['name']) === '' || preg_match('//u', $person['name']) !== 1 || isset($names[$person['name']])) throw new RuntimeException('Неверное или повторное имя.');
        if (!is_int($person['age'] ?? null) || $person['age'] < 0 || !is_string($person['department'] ?? null) || !is_string($person['photo'] ?? null) || isset($photos[$person['photo']])) throw new RuntimeException('Неверные данные карточки сотрудника.');
        foreach (['position' => '_md_staff_position', 'experience_years' => '_md_staff_experience_years', 'specialization' => '_md_staff_specialization'] as $key => $meta_key) if (!md_staff_validate_field($meta_key, $person[$key] ?? null)['valid']) throw new RuntimeException('Неверное поле сотрудника: ' . $key);
        md_content_image_path($root, $person['photo'], 'staff');
        $ids[$person['id']] = true; $names[$person['name']] = true; $photos[$person['photo']] = true;
        $counts[$person['department']] = ($counts[$person['department']] ?? 0) + 1;
    }
    $expected = ['Моечный участок' => 11, 'Клиентский сервис' => 1, 'Кафе' => 3, 'Ремонтный цех' => 2, 'Техническая служба' => 3, 'Руководство комплекса' => 1, 'Бухгалтерия' => 1];
    ksort($counts); ksort($expected);
    if ($counts !== $expected) throw new RuntimeException('Распределение сотрудников не совпадает с заданием.');
    return ['pages' => $pages, 'gallery' => $gallery, 'staff' => $staff];
}

function md_content_find_post(string $type, string $slug, string $key): ?WP_Post
{
    $owned = get_posts(['post_type' => $type, 'post_status' => ['publish','draft','pending','private','future','trash'], 'meta_key' => '_md_content_import_key', 'meta_value' => $key, 'posts_per_page' => 2]);
    if (count($owned) > 1 || ($owned && $owned[0]->post_status === 'trash')) throw new RuntimeException('Коллизия происхождения или запись в корзине: ' . $slug);
    $same_slug = get_page_by_path($slug, OBJECT, $type);
    if ($same_slug && (!$owned || $same_slug->ID !== $owned[0]->ID)) throw new RuntimeException('Коллизия: посторонняя запись с адресом ' . $slug);
    return $owned[0] ?? null;
}

function md_content_find_department(string $name): ?WP_Term
{
    $taxonomy = 'md_staff_department';
    $slug = sanitize_title($name);
    $key = 'staff-department:' . $slug;
    $owned = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false, 'meta_key' => '_md_content_import_key', 'meta_value' => $key, 'number' => 2]);
    $named = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false, 'name' => $name, 'number' => 2]);
    $addressed = get_term_by('slug', $slug, $taxonomy);
    if (is_wp_error($owned) || is_wp_error($named) || count($owned) > 1 || count($named) > 1) throw new RuntimeException('Коллизия подразделения: ' . $name);
    $term = $owned[0] ?? null;
    if (($named && (!$term || $named[0]->term_id !== $term->term_id)) || ($addressed && (!$term || $addressed->term_id !== $term->term_id))
        || ($term && ($term->name !== $name || $term->slug !== $slug || (int) $term->parent !== 0 || get_term_meta($term->term_id, '_md_content_import_key', false) !== [$key]))) {
        throw new RuntimeException('Коллизия подразделения: ' . $name);
    }
    return $term;
}

function md_content_department(string $name): int
{
    $existing = md_content_find_department($name);
    if ($existing) return $existing->term_id;
    $slug = sanitize_title($name);
    $term = wp_insert_term($name, 'md_staff_department', ['slug' => $slug, 'parent' => 0]);
    if (is_wp_error($term)) throw new RuntimeException('Не сохранено подразделение: ' . $term->get_error_message());
    $id = (int) $term['term_id'];
    $marked = add_term_meta($id, '_md_content_import_key', 'staff-department:' . $slug, true);
    if (is_wp_error($marked) || !$marked) {
        $deleted = wp_delete_term($id, 'md_staff_department');
        if (is_wp_error($deleted) || !$deleted) throw new RuntimeException('Не сохранено происхождение подразделения; очистка не завершена: ' . $id);
        throw new RuntimeException('Не сохранено происхождение подразделения: ' . $name);
    }
    return $id;
}

function md_content_find_media(string $root, string $relative, string $group): int
{
    $path = md_content_image_path($root, $relative, $group);
    $posts = get_posts(['post_type' => 'attachment', 'post_status' => ['inherit','publish','private','trash'], 'meta_key' => '_md_content_source', 'meta_value' => $relative, 'posts_per_page' => 2]);
    if (count($posts) > 1 || ($posts && $posts[0]->post_status === 'trash')) throw new RuntimeException('Коллизия изображения: ' . $relative);
    if (!$posts) {
        $upload = wp_upload_dir();
        if ($upload['error']) throw new RuntimeException('Каталог медиатеки недоступен.');
        if (file_exists($upload['path'] . '/' . basename($path))) throw new RuntimeException('Коллизия: имя изображения занято посторонним файлом.');
        return 0;
    }
    $id = $posts[0]->ID;
    $original = wp_get_original_image_path($id);
    $digest = hash_file('sha256', $path);
    if (!$original || !is_file($original) || hash_file('sha256', $original) !== $digest || get_post_meta($id, '_md_content_sha256', true) !== $digest) throw new RuntimeException('Содержимое импортированного изображения изменено: ' . $relative);
    return $id;
}

function md_content_delete_media(int $id): void
{
    $post = get_post($id);
    $source = get_post_meta($id, '_md_content_source', true);
    $file = get_attached_file($id);
    $metadata = wp_get_attachment_metadata($id);
    $uploads = realpath(wp_get_upload_dir()['basedir']);
    $file = $file ? realpath($file) : false;
    if (!$post || $post->post_type !== 'attachment' || !is_string($source) || !str_starts_with($source, 'content/media/') || !$file || !$uploads || !is_array($metadata)
        || !str_starts_with(str_replace('\\','/',$file), str_replace('\\','/',$uploads) . '/')) throw new RuntimeException('Не подтверждено происхождение удаляемого медиа.');
    if (get_post_meta($id, '_wp_attachment_backup_sizes', true)) throw new RuntimeException('Медиа содержит неожиданные резервные файлы.');
    foreach (['thumb','source_image','animated_video','animated_video_poster'] as $key) if (!empty($metadata[$key])) throw new RuntimeException('Медиа содержит неожиданные сопутствующие файлы.');
    $names = [basename($file)];
    foreach ($metadata['sizes'] ?? [] as $size) $names[] = $size['file'] ?? '';
    if (!empty($metadata['original_image'])) $names[] = $metadata['original_image'];
    $stem = pathinfo(basename($source), PATHINFO_FILENAME);
    $paths = [];
    global $wpdb;
    foreach (array_unique($names) as $name) {
        if (!is_string($name) || basename($name) !== $name || !preg_match('/^' . preg_quote($stem, '/') . '(?:-[a-zA-Z0-9_-]+)?\.[a-zA-Z0-9]+$/D', $name)) throw new RuntimeException('Неожиданное имя удаляемого файла.');
        $path = dirname($file) . DIRECTORY_SEPARATOR . $name;
        $relative = substr(str_replace('\\','/',$path), strlen(str_replace('\\','/',$uploads)) + 1);
        if ($wpdb->get_var($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key='_wp_attached_file' AND meta_value=%s AND post_id<>%d LIMIT 1", $relative, $id))) throw new RuntimeException('Файл принадлежит другому вложению.');
        if (is_file($path) && dirname(realpath($path)) !== dirname($file)) throw new RuntimeException('Файл вышел за пределы своего каталога.');
        $paths[] = $path;
    }
    if (!wp_delete_attachment($id, true) || get_post($id)) throw new RuntimeException('WordPress не удалил запись вложения: ' . $id);
    foreach ($paths as $path) {
        if (is_file($path)) wp_delete_file_from_directory($path, dirname($file));
        if (is_file($path)) throw new RuntimeException('Запись удалена, но файл остался: ' . basename($path));
    }
}

function md_content_media(string $root, string $relative, string $group, string $title, string $caption, string $alt): int
{
    $id = md_content_find_media($root, $relative, $group);
    $source = md_content_image_path($root, $relative, $group);
    $created = false;
    try {
    if (!$id) {
        $temporary_root = $root . '/temp/imports';
        if (!is_dir($temporary_root) && !mkdir($temporary_root, 0775, true)) throw new RuntimeException('Не создан рабочий каталог импорта.');
        $temporary = $temporary_root . '/' . bin2hex(random_bytes(12)) . '-' . basename($source);
        try {
            $input = fopen($source, 'rb');
            if (!$input) throw new RuntimeException('Не открыт исходный файл изображения.');
            try {
                $output = fopen($temporary, 'x');
                if (!$output) throw new RuntimeException('Не открыт рабочий файл изображения.');
                try {
                    if (stream_copy_to_stream($input, $output) !== filesize($source)) throw new RuntimeException('Изображение скопировано не полностью.');
                } finally { fclose($output); }
            } finally { fclose($input); }
            $id = media_handle_sideload(['name' => basename($source), 'tmp_name' => $temporary], 0, $title);
            if (is_wp_error($id)) throw new RuntimeException('Не удалось добавить изображение: ' . $relative . ' — ' . $id->get_error_message());
            $created = true;
        } finally { if (is_file($temporary)) unlink($temporary); }
        update_post_meta($id, '_md_content_source', wp_slash($relative));
        update_post_meta($id, '_md_content_sha256', hash_file('sha256', $source));
    }
    $result = wp_update_post(wp_slash(['ID' => $id, 'post_title' => $title, 'post_excerpt' => $caption]), true);
    if (is_wp_error($result)) throw new RuntimeException('Не сохранена подпись изображения.');
    update_post_meta($id, '_wp_attachment_image_alt', wp_slash($alt));
    return (int) $id;
    } catch (Throwable $error) {
        if ($created && get_post($id)) {
            try { md_content_delete_media($id); }
            catch (Throwable $cleanup_error) { throw new RuntimeException('Ошибка импорта; очистка нового вложения ' . $id . ' не завершена: ' . $cleanup_error->getMessage(), 0, $error); }
        }
        throw $error;
    }
}

function md_content_save_post(array $fields, string $key): int
{
    $existing = md_content_find_post($fields['post_type'], $fields['post_name'], $key);
    if ($existing) $fields['ID'] = $existing->ID;
    $id = wp_insert_post(wp_slash($fields), true);
    if (is_wp_error($id)) throw new RuntimeException($id->get_error_message());
    update_post_meta($id, '_md_content_import_key', wp_slash($key));
    return (int) $id;
}

function md_content_navigation_items(array $pages): array
{
    $result=[];
    foreach($pages as$page){
        $owned=get_posts(['post_type'=>'nav_menu_item','post_status'=>array_keys(get_post_stati()),'meta_key'=>'_md_content_import_key','meta_value'=>'navigation:'.$page['slug'],'posts_per_page'=>2]);
        if(count($owned)>1||($owned&&$owned[0]->post_status==='trash'))throw new RuntimeException('Коллизия пункта навигации: '.$page['slug']);
        $result[$page['slug']]=$owned[0]??null;
    }
    return$result;
}

function md_content_widgets(bool $save=true): void
{
    $definitions = [
        ['md_staff_list', 2, ['title' => '', 'term_id' => 0, 'limit' => 6], 'md-home-staff'],
        ['md_staff_list', 3, ['title' => '', 'term_id' => 0, 'limit' => 100], 'md-about-staff'],
        ['md_staff_departments', 2, ['title' => '', 'hide_empty' => 0], 'md-about-departments'],
        ['md_benefits_list', 2, ['title' => '', 'term_id' => 0, 'limit' => 6], 'md-home-benefits'],
    ];
    $sidebars = $save ? wp_get_sidebars_widgets() : [];
    foreach ($definitions as [$base, $number, $instance, $area]) {
        $option = get_option('widget_' . $base, []);
        if (isset($option[$number]) && $option[$number] !== $instance) throw new RuntimeException('Коллизия: настройки виджета уже изменены.');
        if(!$save)continue;
        $option[$number] = $instance; $option['_multiwidget'] = 1;
        update_option('widget_' . $base, $option);
        $id = $base . '-' . $number;
        $sidebars[$area] = array_values(array_unique(array_merge($sidebars[$area] ?? [], [$id])));
    }
    if($save)wp_set_sidebars_widgets($sidebars);
}

function md_content_import(string $root): array
{
    if (!current_user_can('manage_options') || !current_user_can('upload_files')) throw new RuntimeException('Нужны права администратора и загрузки файлов.');
    if (!post_type_exists('md_staff') || !function_exists('md_theme_settings')) throw new RuntimeException('Нужны активные тема и плагин сотрудников.');
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    $data = md_content_read_imports($root);
    // Verify all source records and media before writing the first record.
    foreach ($data['pages'] as $page) md_content_find_post('page', $page['slug'], 'page:' . $page['slug']);
    foreach ($data['staff'] as $person) { md_content_find_post('md_staff', 'staff-' . $person['id'], 'staff:' . $person['id']); md_content_find_media($root, $person['photo'], 'staff'); }
    foreach ($data['gallery'] as $image) md_content_find_media($root, $image['image'], 'gallery');
    foreach (array_unique(array_column($data['staff'], 'department')) as $department) md_content_find_department($department);
    $menus = get_terms(['taxonomy' => 'nav_menu', 'hide_empty' => false, 'meta_key' => '_md_content_import_key', 'meta_value' => 'primary-navigation']);
    if (is_wp_error($menus) || count($menus) > 1) throw new RuntimeException('Коллизия основного меню.');
    if (!$menus && wp_get_nav_menu_object('Основное меню')) throw new RuntimeException('Коллизия: основное меню имеет другое происхождение.');
    $navigation=md_content_navigation_items($data['pages']);
    md_content_widgets(false);
    $result = ['pages' => [], 'staff' => [], 'gallery' => []];
    foreach ($data['pages'] as $page) $result['pages'][$page['slug']] = md_content_save_post(['post_type' => 'page', 'post_name' => $page['slug'], 'post_title' => $page['title'], 'post_content' => $page['content'], 'post_status' => 'publish', 'comment_status' => 'closed'], 'page:' . $page['slug']);
    foreach ($data['gallery'] as $image) $result['gallery'][] = md_content_media($root, $image['image'], 'gallery', $image['caption'], $image['caption'], $image['alt']);
    foreach ($data['staff'] as $person) {
        $photo = md_content_media($root, $person['photo'], 'staff', $person['name'], '', $person['name']);
        $id = md_content_save_post(['post_type' => 'md_staff', 'post_name' => 'staff-' . $person['id'], 'post_title' => $person['name'], 'post_content' => 'Возраст: ' . $person['age'], 'post_status' => 'publish', 'menu_order' => $person['id'], 'comment_status' => 'closed'], 'staff:' . $person['id']);
        foreach (['position' => '_md_staff_position', 'experience_years' => '_md_staff_experience_years', 'specialization' => '_md_staff_specialization'] as $key => $meta_key) update_post_meta($id, $meta_key, is_string($person[$key]) ? wp_slash($person[$key]) : $person[$key]);
        $department = md_content_department($person['department']);
        $assigned = wp_set_object_terms($id, [$department], 'md_staff_department', false);
        if (is_wp_error($assigned)) throw new RuntimeException('Не назначено подразделение.');
        set_post_thumbnail($id, $photo);
        $result['staff'][$person['id']] = $id;
    }
    update_option('md_site_settings', array_replace(md_theme_settings(), ['gallery' => $result['gallery']]));
    $menu_id = $menus ? $menus[0]->term_id : wp_create_nav_menu('Основное меню');
    if (is_wp_error($menu_id)) throw new RuntimeException('Не создано основное меню.');
    update_term_meta($menu_id, '_md_content_import_key', 'primary-navigation');
    foreach ($data['pages'] as $position => $page) {
        $key = 'navigation:' . $page['slug'];
        $owned = $navigation[$page['slug']];
        $item = wp_update_nav_menu_item($menu_id, $owned ? $owned->ID : 0, ['menu-item-title' => $page['navigation_label'], 'menu-item-object' => 'page', 'menu-item-object-id' => $result['pages'][$page['slug']], 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish', 'menu-item-position' => $position + 1]);
        if (is_wp_error($item)) throw new RuntimeException('Не сохранён пункт навигации.');
        update_post_meta($item, '_md_content_import_key', $key);
    }
    $locations = get_theme_mod('nav_menu_locations', []); $locations['primary'] = (int) $menu_id;
    set_theme_mod('nav_menu_locations', $locations);
    update_option('show_on_front', 'page');
    update_option('page_on_front', $result['pages']['home']);
    update_option('page_for_posts', $result['pages']['news']);
    md_content_widgets();
    flush_rewrite_rules(false);
    return $result;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require __DIR__ . '/Bootstrap.php';
    $result = md_content_import(dirname(__DIR__, 2));
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
}
