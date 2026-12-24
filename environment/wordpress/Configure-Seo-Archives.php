<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function md_seo_configure_archives(): void
{
    if (!current_user_can('manage_options') || !function_exists('aioseo')) throw new RuntimeException('Нужны администратор и согласованный AIOSEO.');
    $templates = [
        'category' => 'Новости автомойки «#site_title». Раздел «#taxonomy_title».',
        'md_benefit_category' => 'Преимущества комплекса «#site_title»: #taxonomy_title.',
        'md_staff_department' => 'Сотрудники комплекса «#site_title»: #taxonomy_title.',
    ];
    $archives = [
        'author' => 'Публикации автора #author_name на сайте «#site_title».',
        'date' => 'Публикации «#site_title»: #archive_title.',
    ];
    $marker = get_option('md_seo_archive_setup', false);
    $legacy = ['version' => 1, 'descriptions' => $templates];
    $expected = ['version' => 2, 'descriptions' => $templates, 'archives' => $archives];
    if ($marker !== false && $marker !== $legacy && $marker !== $expected) throw new RuntimeException('Не подтверждено происхождение настройки SEO архивов.');
    $options = aioseo()->dynamicOptions->noConflict();
    foreach ($templates as $taxonomy => $description) {
        if (!taxonomy_exists($taxonomy) || !$options->searchAppearance->taxonomies->has($taxonomy)) throw new RuntimeException('Не найдены настройки таксономии: ' . $taxonomy);
        $current = $options->searchAppearance->taxonomies->{$taxonomy}->metaDescription;
        $allowed = $marker === false ? ['', '#taxonomy_description', $description] : [$description];
        if (!in_array($current, $allowed, true)) throw new RuntimeException('Описание архива изменено администратором; перезапись запрещена: ' . $taxonomy);
    }
    foreach ($archives as $kind => $description) {
        $current = aioseo()->options->searchAppearance->archives->{$kind}->metaDescription;
        $allowed = $marker === $expected ? [$description] : ['', $kind === 'author' ? '#author_bio' : '', $description];
        if (!in_array($current, $allowed, true)) throw new RuntimeException('Описание штатного архива изменено администратором; перезапись запрещена: ' . $kind);
    }
    foreach ($templates as $taxonomy => $description) aioseo()->dynamicOptions->searchAppearance->taxonomies->{$taxonomy}->metaDescription = $description;
    aioseo()->dynamicOptions->save(true);
    aioseo()->options->searchAppearance->advanced->useKeywords = true;
    aioseo()->options->searchAppearance->advanced->dynamicallyGenerateKeywords = true;
    foreach ($archives as $kind => $description) aioseo()->options->searchAppearance->archives->{$kind}->metaDescription = $description;
    aioseo()->options->save(true);
    if ($marker !== $expected) {
        $saved = $marker === false ? add_option('md_seo_archive_setup', $expected, '', false) : update_option('md_seo_archive_setup', $expected, false);
        if (!$saved && get_option('md_seo_archive_setup') !== $expected) throw new RuntimeException('Не сохранено происхождение настройки SEO архивов.');
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    require __DIR__ . '/Bootstrap.php';
    md_seo_configure_archives();
    echo "PASS: описания таксономий, автора и дат, Keywords архивов настроены штатными средствами AIOSEO.\n";
}
