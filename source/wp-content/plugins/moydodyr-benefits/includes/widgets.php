<?php
defined('ABSPATH') || exit;

abstract class MD_Benefits_Widget extends WP_Widget
{
    protected string $kind;
    public function __construct(string $id, string $label, string $kind)
    {
        $this->kind = $kind;
        parent::__construct($id, $label);
    }
    public function widget($args, $instance): void
    {
        $html = md_benefits_render($this->kind, is_array($instance) ? $instance : []);
        if ($html === '') return;
        echo $args['before_widget'];
        $title = $instance['title'] ?? '';
        if (is_string($title) && $title !== '') echo $args['before_title'] . esc_html(apply_filters('widget_title', $title, $instance, $this->id_base)) . $args['after_title'];
        echo $html . $args['after_widget'];
    }
    public function update($new_instance, $old_instance): array
    {
        if (!current_user_can('manage_options') || !is_array($new_instance)) return (array) $old_instance;
        $params = md_benefits_parameters($this->kind, $new_instance);
        if ($params === null || (isset($new_instance['title']) && !is_string($new_instance['title']))) return (array) $old_instance;
        if (isset($params['id']) && !md_benefits_public_post(get_post($params['id']))) return (array) $old_instance;
        if (isset($params['term_id']) && $params['term_id'] > 0) {
            $term = get_term($params['term_id'], 'md_benefit_category');
            if (!$term || is_wp_error($term)) return (array) $old_instance;
        }
        return ['title' => sanitize_text_field($new_instance['title'] ?? '')] + $params;
    }
    public function form($instance): void
    {
        $params = md_benefits_parameters($this->kind, (array) $instance) ?? ($this->kind === 'item' ? ['id' => ''] : md_benefits_parameters($this->kind, []));
        $fields = ['title' => is_string($instance['title'] ?? null) ? $instance['title'] : ''] + $params;
        foreach ($fields as $key => $value) {
            $labels = ['title' => 'Заголовок', 'hide_empty' => 'Скрыть пустые разделы (0 или 1)', 'term_id' => 'ID раздела (0 — все)', 'limit' => 'Количество (1–100)', 'id' => 'ID преимущества'];
            echo '<p><label for="' . esc_attr($this->get_field_id($key)) . '">' . esc_html($labels[$key]) . '</label><input class="widefat" id="' . esc_attr($this->get_field_id($key)) . '" name="' . esc_attr($this->get_field_name($key)) . '" type="' . ($key === 'title' ? 'text' : 'number') . '" value="' . esc_attr((string) $value) . '"' . ($key !== 'title' ? ' min="' . (in_array($key, ['limit', 'id'], true) ? '1' : '0') . '" step="1"' : '') . '></p>';
        }
    }
}
class MD_Benefits_Terms_Widget extends MD_Benefits_Widget { public function __construct() { parent::__construct('md_benefits_terms', 'МойДодыр: разделы преимуществ', 'terms'); } }
class MD_Benefits_List_Widget extends MD_Benefits_Widget { public function __construct() { parent::__construct('md_benefits_list', 'МойДодыр: список преимуществ', 'list'); } }
class MD_Benefits_Item_Widget extends MD_Benefits_Widget { public function __construct() { parent::__construct('md_benefits_item', 'МойДодыр: преимущество по ID', 'item'); } }
function md_benefits_widgets(): void
{
    register_widget(MD_Benefits_Terms_Widget::class);
    register_widget(MD_Benefits_List_Widget::class);
    register_widget(MD_Benefits_Item_Widget::class);
}
