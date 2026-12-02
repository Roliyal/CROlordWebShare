<?php if (!defined('ABSPATH')) exit;
if (fieldnotes_show_site_footer()) :
    $registration = sanitize_text_field(get_theme_mod('crolord_footer_registration', ''));
?>
<footer class="site-footer home-colophon">
    <div class="colophon-quiet-inner">
        <?php if ($registration !== '') : ?><p class="colophon-theme"><a href="https://beian.miit.gov.cn/" target="_blank" rel="noopener noreferrer"><?php echo esc_html($registration); ?></a></p><?php endif; ?>
        <p class="colophon-copyright">&copy; <?php echo esc_html(wp_date('Y')); ?> <?php echo esc_html(get_bloginfo('name')); ?></p>
    </div>
</footer>
<?php endif; ?>
<?php wp_footer(); ?>
</body>
</html>
