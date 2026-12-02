<?php if (!defined('ABSPATH')) exit; ?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link screen-reader-text" href="#main-content"><span data-nosnippet><?php esc_html_e('跳转到正文', 'crolord'); ?></span></a>
<div class="crolord-site-identity" data-nosnippet><?php crolord_site_logo(); ?></div>
<?php if (fieldnotes_logo_only_header()) : ?>
<div class="article-logo-only" aria-hidden="true"></div>
<?php get_template_part('template-parts/mobile-navigation'); ?>
<?php else : ?>
<header class="site-header gallery-header">
    <div class="header-inner">
        <div class="site-branding">
            <?php if (!is_front_page()) : ?><div class="brand">
                <a class="brand-name" href="<?php echo esc_url(home_url('/')); ?>" rel="home"><?php bloginfo('name'); ?></a>
            </div><?php endif; ?>
        </div>
        <nav class="header-navigation" id="fieldnotes-navigation" aria-label="<?php esc_attr_e('主导航', 'crolord'); ?>">
            <?php wp_nav_menu(array('theme_location' => 'primary', 'container' => false, 'fallback_cb' => 'fieldnotes_menu_fallback', 'menu_class' => 'primary-nav')); ?>
        </nav>
        <div class="header-actions">
            <form role="search" method="get" class="site-search search-form" id="fieldnotes-site-search" action="<?php echo esc_url(home_url('/')); ?>">
                <label class="site-search-label" for="fieldnotes-header-query"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="10.75" cy="10.75" r="6.25"/><path d="m15.5 15.5 4.25 4.25" stroke-linecap="round"/></svg><span class="screen-reader-text"><?php esc_html_e('search Roliyal', 'crolord'); ?></span></label>
                <input id="fieldnotes-header-query" class="search-field" type="search" name="s" value="<?php echo esc_attr(get_search_query()); ?>" placeholder="<?php esc_attr_e('search Roliyal', 'crolord'); ?>" enterkeyhint="search" required>
            </form>
            <button class="menu-toggle header-action" type="button" hidden aria-controls="fieldnotes-navigation" aria-expanded="false" aria-label="<?php esc_attr_e('展开或收起导航', 'crolord'); ?>"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path class="menu-line-first" d="M5 9h14" stroke-linecap="round"/><path class="menu-line-last" d="M5 15h14" stroke-linecap="round"/></svg></button>
        </div>
    </div>
</header>
<?php $notice = get_theme_mod('fieldnotes_notice', ''); if ($notice) : ?>
    <div class="notice-bar"><span class="notice-symbol" aria-hidden="true">✳</span><?php echo esc_html($notice); ?><?php $notice_url = get_theme_mod('fieldnotes_notice_url'); if ($notice_url) : ?> <a href="<?php echo esc_url($notice_url); ?>"><?php esc_html_e('了解更多', 'crolord'); ?></a><?php endif; ?></div>
<?php endif; ?>
<?php endif; ?>
