<?php
defined('ABSPATH') || exit;
$contacts = md_theme_settings()['contacts'];
?>
</main>
<footer id="site-footer">
    <div class="site-footer__content">
        <div>
            <strong><?php echo esc_html(get_bloginfo('name')); ?></strong>
            <p><?php echo esc_html($contacts['address']); ?></p>
        </div>
        <div class="site-footer__contacts">
            <a href="<?php echo esc_url('tel:' . md_theme_phone_href($contacts['phone'])); ?>"><?php echo esc_html($contacts['phone']); ?></a>
            <a href="<?php echo esc_url('mailto:' . $contacts['email']); ?>"><?php echo esc_html($contacts['email']); ?></a>
        </div>
    </div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
