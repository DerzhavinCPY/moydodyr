<?php
defined('ABSPATH') || exit;

function md_staff_experience_text($value): string
{
    $field = md_staff_validate_field('_md_staff_experience_years', $value);
    if (!$field['valid']) return '';
    $years = $field['value'];
    $last = $years % 10;
    $hundred = $years % 100;
    $unit = $hundred >= 11 && $hundred <= 14 ? 'лет' : ($last === 1 ? 'год' : ($last >= 2 && $last <= 4 ? 'года' : 'лет'));
    return $years . ' ' . $unit;
}

function md_staff_archive_query($query): void
{
    if (is_admin() || !$query->is_main_query() || !$query->is_tax('md_staff_department')) return;
    $query->set('post_type', 'md_staff');
    $query->set('post_status', 'publish');
    $query->set('has_password', false);
    $query->set('orderby', ['menu_order' => 'ASC', 'ID' => 'ASC']);
}

function md_staff_parameters(string $kind, array $attributes): ?array
{
    $defaults = ['terms' => ['hide_empty' => 1], 'list' => ['term_id' => 0, 'limit' => 6], 'item' => ['id' => null]][$kind] ?? null;
    if ($defaults === null) return null;
    $result = [];
    foreach ($defaults as $key => $default) {
        $raw = array_key_exists($key, $attributes) ? $attributes[$key] : $default;
        if ($raw === '' && $default !== null) $raw = $default;
        if (!is_string($raw) && !is_int($raw)) return null;
        if (!preg_match('/^(0|[1-9][0-9]*)$/D', (string) $raw)) return null;
        $number = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => $key === 'id' || $key === 'limit' ? 1 : 0]]);
        if ($number === false || ($key === 'limit' && $number > 100) || ($key === 'hide_empty' && $number > 1)) return null;
        $result[$key] = $number;
    }
    return $result;
}

function md_staff_render(string $kind, array $attributes): string
{
    $params = md_staff_parameters($kind, $attributes);
    if ($params === null) return '';
    if ($kind === 'terms') {
        $terms = get_terms(['taxonomy' => 'md_staff_department', 'hide_empty' => (bool) $params['hide_empty']]);
        if (is_wp_error($terms) || !$terms) return '';
        $terms = wp_list_sort($terms, ['name' => 'ASC', 'term_id' => 'ASC']);
        $html = '';
        foreach ($terms as $term) {
            $url = get_term_link($term);
            if (!is_wp_error($url)) $html .= '<li><a href="' . esc_url($url) . '">' . esc_html($term->name) . '</a></li>';
        }
        return $html === '' ? '' : '<ul class="md-staff-departments">' . $html . '</ul>';
    }
    if ($kind === 'item') {
        $post = get_post($params['id']);
        return md_staff_public_post($post) ? md_staff_card($post, true) : '';
    }
    $args = ['post_type' => 'md_staff', 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => $params['limit'], 'no_found_rows' => true, 'orderby' => ['menu_order' => 'ASC', 'ID' => 'ASC']];
    if ($params['term_id'] > 0) {
        $term = get_term($params['term_id'], 'md_staff_department');
        if (!$term || is_wp_error($term) || $term->taxonomy !== 'md_staff_department') return '';
        $args['tax_query'] = [['taxonomy' => 'md_staff_department', 'field' => 'term_id', 'terms' => $params['term_id'], 'include_children' => true]];
    }
    $query = new WP_Query($args);
    $html = '';
    foreach ($query->posts as $post) if (md_staff_public_post($post)) $html .= md_staff_card($post, false);
    return $html === '' ? '' : '<div class="md-staff-list">' . $html . '</div>';
}

function md_staff_public_post($post): bool
{
    return $post instanceof WP_Post && $post->post_type === 'md_staff' && $post->post_status === 'publish' && $post->post_password === '';
}

function md_staff_card($post, bool $detail): string
{
    static $rendering = [];
    if (isset($rendering[$post->ID])) return '';
    $rendering[$post->ID] = true;
    $previous = $GLOBALS['post'] ?? null;
    if ($detail) { $GLOBALS['post'] = $post; setup_postdata($post); }
    ob_start();
    try {
        echo '<article class="md-staff-card">';
        echo get_the_post_thumbnail($post->ID, 'medium_large', ['title' => $post->post_title]);
        echo '<h3><a href="' . esc_url(get_permalink($post)) . '">' . esc_html($post->post_title) . '</a></h3>';
        echo '<p>' . esc_html((string) get_post_meta($post->ID, '_md_staff_position', true)) . '</p>';
        $terms = get_the_term_list($post->ID, 'md_staff_department', '<p>', ', ', '</p>');
        if (!is_wp_error($terms)) echo $terms ?: '';
        if ($detail) {
            echo '<dl>';
            $experience = md_staff_experience_text(get_post_meta($post->ID, '_md_staff_experience_years', true));
            if ($experience !== '') echo '<div class="staff-experience"><dt>Стаж</dt> <dd>' . esc_html($experience) . '</dd></div>';
            echo '<div><dt>Специализация</dt><dd>' . esc_html((string) get_post_meta($post->ID, '_md_staff_specialization', true)) . '</dd></div>';
            echo '</dl><div class="md-staff-content">' . apply_filters('the_content', $post->post_content) . '</div>';
        }
        echo '</article>';
        return (string) ob_get_contents();
    } finally {
        ob_end_clean();
        unset($rendering[$post->ID]);
        if ($detail) { $GLOBALS['post'] = $previous; if ($previous instanceof WP_Post) setup_postdata($previous); else wp_reset_postdata(); }
    }
}
