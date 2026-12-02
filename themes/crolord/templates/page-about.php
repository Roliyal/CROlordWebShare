<?php
/* Template Name: About */
if (!defined('ABSPATH')) exit;
get_header(); ?>
<main id="main-content" class="page-shell about-unhurried">
<?php while (have_posts()) : the_post(); if (post_password_required()) : ?><h1><?php the_title(); ?></h1><?php the_content(); ?>
<?php else :
    $contacts = crolord_about_social_links();
    $intro = '小舟从此逝，江海寄余生。';
?>
    <h1 class="screen-reader-text"><span data-nosnippet>About</span></h1>
    <div class="about-spread">
        <section class="about-person" aria-label="个人简介">
            <p class="about-person-interests" data-crolord-seo-description="<?php echo esc_attr($intro); ?>"><?php echo esc_html($intro); ?></p>
            <div data-nosnippet>
                <nav class="about-social-icons" aria-label="联系与社交">
                    <?php foreach ($contacts as $contact) : ?>
                        <?php if (!empty($contact['dialog'])) : ?>
                            <button type="button" data-about-contact="<?php echo esc_attr($contact['dialog']); ?>" aria-haspopup="dialog" aria-controls="<?php echo esc_attr($contact['dialog']); ?>" aria-label="<?php echo esc_attr($contact['label']); ?>" title="<?php echo esc_attr($contact['label']); ?>"><?php echo crolord_about_social_icon($contact['key']); ?></button>
                        <?php else : ?>
                            <a href="<?php echo esc_url($contact['url']); ?>" aria-label="<?php echo esc_attr($contact['label']); ?>" title="<?php echo esc_attr($contact['label']); ?>"<?php if ($contact['external']) : ?> target="_blank" rel="noopener noreferrer"<?php endif; ?>><?php echo crolord_about_social_icon($contact['key']); ?></a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </nav>
            </div>
        </section>
        <?php get_template_part('template-parts/about-films'); ?>
    </div>
    <div data-nosnippet>
        <?php foreach ($contacts as $contact) : if (empty($contact['dialog'])) continue; ?>
            <dialog class="about-contact" id="<?php echo esc_attr($contact['dialog']); ?>" aria-label="微信二维码">
                <form class="about-contact-close" method="dialog"><button type="submit" aria-label="关闭"><?php echo crolord_about_social_icon('close'); ?></button></form>
                <?php echo wp_get_attachment_image($contact['image'], 'full', false, array('class'=>'about-contact-qr', 'alt'=>'微信二维码', 'loading'=>'lazy', 'decoding'=>'async')); ?>
            </dialog>
        <?php endforeach; ?>
    </div>
<?php endif; endwhile; ?>
</main>
<?php get_footer(); ?>
