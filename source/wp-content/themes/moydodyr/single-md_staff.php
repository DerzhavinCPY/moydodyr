<?php defined('ABSPATH') || exit; get_header(); ?>
<section class="page-section">
<?php while (have_posts()) : the_post(); ?>
    <article <?php post_class('entry'); ?>>
        <h1><?php the_title(); ?></h1>
        <?php if (!post_password_required()) : ?>
            <?php the_post_thumbnail('large', ['class' => 'staff-portrait', 'title' => get_the_title()]); ?>
            <dl class="staff-details">
                <?php foreach (['_md_staff_position' => 'Должность', '_md_staff_experience_years' => 'Стаж', '_md_staff_specialization' => 'Специализация'] as $key => $label) :
                    $value = (string) get_post_meta(get_the_ID(), $key, true);
                    $is_experience = $key === '_md_staff_experience_years';
                    if ($is_experience) {
                        $value = function_exists('md_staff_experience_text') ? md_staff_experience_text($value) : '';
                        if ($value === '') continue;
                    }
                ?>
                    <div<?php if ($is_experience) echo ' class="staff-experience"'; ?>><dt><?php echo esc_html($label); ?></dt> <dd><?php echo esc_html($value); ?></dd></div>
                <?php endforeach; ?>
            </dl>
            <?php if (taxonomy_exists('md_staff_department')) {
                $terms = get_the_term_list(get_the_ID(), 'md_staff_department', '<p>Подразделение: ', ', ', '</p>');
                if (!is_wp_error($terms)) echo $terms ?: '';
            } ?>
        <?php endif; ?>
        <div class="entry-content"><?php the_content(); ?></div>
    </article>
    <?php if (is_active_sidebar('md-staff-detail')) dynamic_sidebar('md-staff-detail'); ?>
<?php endwhile; ?>
</section>
<?php get_footer(); ?>
