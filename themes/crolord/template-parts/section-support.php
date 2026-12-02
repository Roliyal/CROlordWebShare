<?php
if (!defined('ABSPATH')) exit;
$id = wp_unique_id('section-support-');
$variant = $args['variant'];
$icons = array(
    'support' => 'M13.6 6.25a1.85 1.85 0 1 0 0-3.7 1.85 1.85 0 0 0 0 3.7ZM6.5 12.5l2-2.7 3.6-1.7c.7-.3 1.4-.15 1.86.4l2.2 2.6 3 .8M12.9 8.1l-1.55 5.75 4.15 3.15.9 4M11.35 13.85l-1.6 3.4-3.2 3.75',
    'loss' => 'M3.5 11.6h17a8.5 6.8 0 0 1-17 0Zm6 8.1h5M12 8.3c-1.45-1.4 1.4-2.5 0-4',
    '' => 'M5 8.5h12v4a6 6 0 0 1-12 0v-4Zm12 1h1.5a2.5 2.5 0 0 1 0 5h-1.8M3.5 21h15M10.5 5.7c-.8-.9.8-1.6 0-2.5',
);
$reward_icon_path = $icons[$variant];
?>
<div class="crolord-market-footer" data-market-journal-footer data-outcome="<?php echo esc_attr($variant ?: 'loss'); ?>" hidden>
    <button class="crolord-market-footer-trigger" type="button" aria-haspopup="dialog" aria-controls="<?php echo esc_attr($id); ?>">
        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.55" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="<?php echo esc_attr($reward_icon_path); ?>"/></svg>
        <span><?php echo esc_html($args['trigger']); ?></span>
    </button>
    <dialog class="crolord-market-footer-dialog" id="<?php echo esc_attr($id); ?>" aria-labelledby="<?php echo esc_attr($id . '-title'); ?>">
        <button class="crolord-market-footer-close" type="button" aria-label="<?php esc_attr_e('关闭', 'crolord'); ?>" data-reward-close autofocus>
            <svg viewBox="0 0 20 20" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" aria-hidden="true"><path d="m5 5 10 10m0-10L5 15"/></svg>
        </button>
        <div class="crolord-market-footer-panel">
            <svg class="crolord-market-footer-emblem" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.55" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="<?php echo esc_attr($reward_icon_path); ?>"/></svg>
            <p class="crolord-market-footer-title" role="heading" aria-level="2" id="<?php echo esc_attr($id . '-title'); ?>"><?php echo esc_html($args['title']); ?></p>
            <div data-reward-content></div>
        </div>
    </dialog>
    <template>
        <div class="crolord-market-footer-codes">
            <?php foreach ($args['images'] as $key => $image) : ?>
                <div class="crolord-market-footer-code-tile">
                    <img src="<?php echo esc_url($image['url']); ?>" alt="<?php echo esc_attr($image['label']); ?>" decoding="async">
                    <span class="crolord-market-footer-platform" lang="en"><?php echo esc_html($key === 'alipay' ? 'Alipay' : 'WeChat Pay'); ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </template>
</div>
