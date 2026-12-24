<?php
defined('ABSPATH') || exit;

function md_theme_dashboard_cards(): array
{
    if (!current_user_can('manage_options')) return [];
    $settings = admin_url('themes.php?page=md_site_settings');
    $staff = post_type_exists('md_staff') && current_user_can(get_post_type_object('md_staff')->cap->edit_posts);
    $benefits = post_type_exists('md_benefit') && current_user_can(get_post_type_object('md_benefit')->cap->edit_posts);
    return [
        'services' => ['title' => 'Услуги и цены', 'description' => 'Стоимость мойки и услуг ремонтного цеха.', 'icon' => 'car', 'url' => $settings . '#md-settings-wash-prices'],
        'cafe' => ['title' => 'Меню кафе', 'description' => 'Блюда, напитки, порции и цены.', 'icon' => 'food', 'url' => $settings . '#md-settings-cafe'],
        'news' => ['title' => 'Новости', 'description' => 'Публикации на главной и в разделе новостей.', 'icon' => 'megaphone', 'url' => current_user_can('edit_posts') ? admin_url('edit.php') : null],
        'staff' => ['title' => 'Сотрудники', 'description' => 'Фотографии, должности, стаж и подразделения.', 'icon' => 'groups', 'url' => $staff ? admin_url('edit.php?post_type=md_staff') : null],
        'benefits' => ['title' => 'Преимущества', 'description' => 'Карточки возможностей и услуг комплекса.', 'icon' => 'awards', 'url' => $benefits ? admin_url('edit.php?post_type=md_benefit') : null],
        'gallery' => ['title' => 'Галерея', 'description' => 'Фотографии, подписи и порядок изображений.', 'icon' => 'format-gallery', 'url' => $settings . '#md-settings-gallery'],
        'contacts' => ['title' => 'Контакты', 'description' => 'Адрес, телефоны и электронная почта.', 'icon' => 'location', 'url' => $settings . '#md-settings-contacts'],
        'messages' => ['title' => 'Сообщения', 'description' => 'Обращения из контактной формы сайта.', 'icon' => 'email-alt', 'url' => function_exists('md_messages_screen') && function_exists('md_messages_admin_url') ? md_messages_admin_url() : null],
        'pages' => ['title' => 'Страницы', 'description' => 'Тексты и содержимое разделов сайта.', 'icon' => 'admin-page', 'url' => current_user_can('edit_pages') ? admin_url('edit.php?post_type=page') : null],
        'media' => ['title' => 'Медиатека', 'description' => 'Все изображения, загруженные на сайт.', 'icon' => 'images-alt2', 'url' => current_user_can('upload_files') ? admin_url('upload.php') : null],
    ];
}

function md_theme_dashboard_setup(): void
{
    if (!current_user_can('manage_options') || get_current_screen()?->id !== 'dashboard') return;
    global $wp_meta_boxes;
    foreach ($wp_meta_boxes['dashboard'] ?? [] as $context => $priorities) {
        foreach ($priorities as $widgets) foreach (array_keys($widgets) as $id) {
            if (!in_array($id, ['dashboard_browser_nag', 'dashboard_php_nag', 'md_site_dashboard'], true)) remove_meta_box($id, 'dashboard', $context);
        }
    }
    remove_action('welcome_panel', 'wp_welcome_panel');
    wp_add_dashboard_widget('md_site_dashboard', 'МойДодыр — управление сайтом', 'md_theme_dashboard_render', null, null, 'normal', 'high');
}

function md_theme_dashboard_render(): void
{
    if (!current_user_can('manage_options')) return;
    $cards = md_theme_dashboard_cards();
    $stats = [];
    foreach (['news' => ['Новости', 'post'], 'staff' => ['Сотрудники', 'md_staff'], 'benefits' => ['Преимущества', 'md_benefit']] as $key => [$label, $type]) {
        $stats[$key] = ['label' => $label, 'value' => $cards[$key]['url'] !== null && post_type_exists($type) ? (int) wp_count_posts($type)->publish : null, 'url' => $cards[$key]['url']];
    }
    $stats['gallery'] = ['label' => 'Фото в галерее', 'value' => count(md_theme_settings()['gallery']), 'url' => $cards['gallery']['url']];
    ?>
    <div class="md-admin-dashboard">
        <header class="md-admin-hero">
            <div class="md-admin-hero__brand">
                <span class="md-admin-mark" aria-hidden="true">✦</span>
                <div>
                    <p class="md-admin-eyebrow">Панель управления</p>
                    <h2><?php echo esc_html(get_bloginfo('name')); ?></h2>
                    <p class="md-admin-hero__intro">Здесь всё для работы с сайтом вашего комплекса.</p>
                </div>
            </div>
            <a class="md-admin-preview" href="<?php echo esc_url(home_url('/')); ?>" target="_blank" rel="noopener noreferrer">Открыть сайт <span aria-hidden="true">↗</span><span class="screen-reader-text"> в новой вкладке</span></a>
        </header>

        <section class="md-admin-stats" aria-label="Содержимое сайта">
            <?php foreach ($stats as $key => $stat) : ?>
                <?php if ($stat['url'] !== null) : ?><a class="md-admin-stat" href="<?php echo esc_url($stat['url']); ?>"><?php else : ?><div class="md-admin-stat"><?php endif; ?>
                    <span class="md-admin-stat__value" data-md-stat="<?php echo esc_attr($key); ?>"><?php echo $stat['value'] === null ? '—' : esc_html((string) $stat['value']); ?></span>
                    <span class="md-admin-stat__label"><?php echo esc_html($stat['label']); ?></span>
                <?php echo $stat['url'] !== null ? '</a>' : '</div>'; ?>
            <?php endforeach; ?>
        </section>

        <section aria-labelledby="md-admin-sections-title">
            <div class="md-admin-section-heading"><h2 id="md-admin-sections-title">Что хотите изменить?</h2><p>Выберите нужный раздел.</p></div>
            <div class="md-admin-cards">
                <?php foreach ($cards as $key => $card) : ?>
                    <?php if ($card['url'] !== null) : ?>
                        <a class="md-admin-card" data-md-dashboard-link="<?php echo esc_attr($key); ?>" href="<?php echo esc_url($card['url']); ?>" aria-labelledby="md-admin-title-<?php echo esc_attr($key); ?>" aria-describedby="md-admin-description-<?php echo esc_attr($key); ?>">
                    <?php else : ?><article class="md-admin-card md-admin-card--unavailable"><?php endif; ?>
                        <span class="md-admin-card__icon dashicons dashicons-<?php echo esc_attr($card['icon']); ?>" aria-hidden="true"></span>
                        <div class="md-admin-card__body">
                            <h3 id="md-admin-title-<?php echo esc_attr($key); ?>"><?php echo esc_html($card['title']); ?></h3>
                            <p id="md-admin-description-<?php echo esc_attr($key); ?>"><?php echo esc_html($card['url'] !== null ? $card['description'] : 'Раздел сейчас недоступен.'); ?></p>
                        </div>
                        <?php if ($card['url'] !== null) : ?><span class="md-admin-card__arrow" aria-hidden="true">↗</span><?php endif; ?>
                    <?php echo $card['url'] !== null ? '</a>' : '</article>'; ?>
                <?php endforeach; ?>
            </div>
        </section>

        <footer class="md-admin-help">
            <p>Сохраните изменения в выбранном разделе, затем откройте сайт и проверьте результат.</p>
            <nav class="md-admin-tools" aria-label="Другие инструменты сайта">
                <?php if (current_user_can('edit_theme_options')) : ?>
                    <a href="<?php echo esc_url(admin_url('nav-menus.php')); ?>">Меню сайта</a>
                    <a href="<?php echo esc_url(admin_url('widgets.php')); ?>">Виджеты</a>
                <?php endif; ?>
                <?php if (current_user_can('activate_plugins')) : ?><a href="<?php echo esc_url(admin_url('plugins.php')); ?>">Плагины</a><?php endif; ?>
            </nav>
        </footer>
    </div>
    <?php
}

function md_theme_dashboard_assets(string $hook): void
{
    if ($hook !== 'index.php' || !current_user_can('manage_options') || get_current_screen()?->id !== 'dashboard') return;
    $file = 'assets/css/components/admin-dashboard.css';
    wp_enqueue_style('md-admin-dashboard', get_template_directory_uri() . '/' . $file, [], md_theme_asset_version($file));
}

function md_theme_dashboard_body_class(string $classes): string
{
    return current_user_can('manage_options') && function_exists('get_current_screen') && get_current_screen()?->id === 'dashboard' ? $classes . ' md-site-dashboard' : $classes;
}
