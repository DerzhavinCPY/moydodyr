<?php
defined('ABSPATH') || exit;

function md_benefits_parameters(string $kind, array $attributes): ?array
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

function md_benefits_order_query(array $clauses, $query): array
{
    if (!$query->get('md_benefits_order')) return $clauses;
    global $wpdb;
    $clauses['join'] .= " LEFT JOIN {$wpdb->postmeta} AS md_benefits_order_meta ON ({$wpdb->posts}.ID = md_benefits_order_meta.post_id AND md_benefits_order_meta.meta_key = '_md_benefit_order')";
    $clauses['orderby'] = "CAST(COALESCE(md_benefits_order_meta.meta_value, '0') AS UNSIGNED) ASC, {$wpdb->posts}.ID ASC";
    return $clauses;
}

function md_benefits_archive_query($query): void
{
    if (is_admin() || !$query->is_main_query() || !$query->is_tax('md_benefit_category')) return;
    $query->set('post_type', 'md_benefit');
    $query->set('post_status', 'publish');
    $query->set('has_password', false);
    $query->set('md_benefits_order', true);
}

function md_benefits_render(string $kind, array $attributes): string
{
    $params = md_benefits_parameters($kind, $attributes);
    if ($params === null) return '';
    if ($kind === 'terms') {
        $terms = get_terms(['taxonomy' => 'md_benefit_category', 'hide_empty' => (bool) $params['hide_empty']]);
        if (is_wp_error($terms) || !$terms) return '';
        $terms = wp_list_sort($terms, ['name' => 'ASC', 'term_id' => 'ASC']);
        $html = '';
        foreach ($terms as $term) {
            $url = get_term_link($term);
            if (!is_wp_error($url)) $html .= '<li><a href="' . esc_url($url) . '">' . esc_html($term->name) . '</a></li>';
        }
        return $html === '' ? '' : '<ul class="md-benefits-terms">' . $html . '</ul>';
    }
    if ($kind === 'item') {
        $post = get_post($params['id']);
        return md_benefits_public_post($post) ? md_benefits_card($post, true) : '';
    }
    $args = ['post_type' => 'md_benefit', 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => $params['limit'], 'no_found_rows' => true, 'md_benefits_order' => true];
    if ($params['term_id'] > 0) {
        $term = get_term($params['term_id'], 'md_benefit_category');
        if (!$term || is_wp_error($term) || $term->taxonomy !== 'md_benefit_category') return '';
        $args['tax_query'] = [['taxonomy' => 'md_benefit_category', 'field' => 'term_id', 'terms' => $params['term_id'], 'include_children' => true]];
    }
    $query = new WP_Query($args);
    $html = '';
    foreach ($query->posts as $post) if (md_benefits_public_post($post)) $html .= md_benefits_card($post, false);
    return $html === '' ? '' : '<div class="md-benefits-list">' . $html . '</div>';
}

function md_benefits_public_post($post): bool
{
    return $post instanceof WP_Post && $post->post_type === 'md_benefit' && $post->post_status === 'publish' && $post->post_password === '';
}

function md_benefits_card($post, bool $detail): string
{
    static $rendering = [];
    if (isset($rendering[$post->ID])) return '';
    $rendering[$post->ID] = true;
    $previous = $GLOBALS['post'] ?? null;
    if ($detail) { $GLOBALS['post'] = $post; setup_postdata($post); }
    ob_start();
    try {
        echo '<article class="md-benefits-card">';
        echo get_the_post_thumbnail($post->ID, 'medium_large', ['title' => $post->post_title]);
        echo '<h3><a href="' . esc_url(get_permalink($post)) . '">' . esc_html($post->post_title) . '</a></h3>';
        echo '<p>' . esc_html((string) get_post_meta($post->ID, '_md_benefit_summary', true)) . '</p>';
        if ($detail) {
            echo '<div class="md-benefits-content">' . apply_filters('the_content', $post->post_content) . '</div>';
            $choices = apply_filters('md_service_choices', []);
            $code = get_post_meta($post->ID, '_md_benefit_service', true);
            if (is_array($choices) && in_array($code, ['express', 'standard', 'complex'], true) && isset($choices[$code]) && is_string($choices[$code])) echo '<p>Услуга: ' . esc_html($choices[$code]) . '</p>';
        }
        echo '</article>';
        return (string) ob_get_contents();
    } finally {
        ob_end_clean();
        unset($rendering[$post->ID]);
        if ($detail) { $GLOBALS['post'] = $previous; if ($previous instanceof WP_Post) setup_postdata($previous); else wp_reset_postdata(); }
    }
}
