<?php if (!defined('ABSPATH')) exit; 
$reward_icon_path = $variant === 'loss'
    ? 'M3.5 11.6h17a8.5 6.8 0 0 1-17 0Zm6 8.1h5M12 8.3c-1.45-1.4 1.4-2.5 0-4'
    : 'M7 3.5h10A2.5 2.5 0 0 1 19.5 6v12A2.5 2.5 0 0 1 17 20.5H7A2.5 2.5 0 0 1 4.5 18V6A2.5 2.5 0 0 1 7 3.5ZM5 8.2q7 5.5 14 0';
?>
<div class="crolord-market-footer" data-market-journal-footer data-outcome="<?php echo esc_attr($variant); ?>"
    <?php if ($packet_url !== '') : ?>data-reward-url="<?php echo esc_url($packet_url); ?>"<?php endif; ?> hidden>
    <button class="crolord-market-footer-trigger" type="button" aria-haspopup="dialog"
        aria-controls="<?php echo esc_attr($id); ?>">
        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.55" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="<?php echo esc_attr($reward_icon_path); ?>"/></svg>
        <span><?php echo esc_html($variant === 'loss' ? '亏了，讨碗饭' : '领个红包，再走'); ?></span>
    </button>
    <dialog class="crolord-market-footer-dialog" id="<?php echo esc_attr($id); ?>" aria-labelledby="<?php echo esc_attr($id . '-title'); ?>">
        <button class="crolord-market-footer-close" type="button" aria-label="关闭" data-reward-close autofocus>
            <svg viewBox="0 0 20 20" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" aria-hidden="true"><path d="m5 5 10 10m0-10L5 15"/></svg>
        </button>
        <div class="crolord-market-footer-panel">
            <svg class="crolord-market-footer-emblem" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.55" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="<?php echo esc_attr($reward_icon_path); ?>"/></svg>
            <p class="crolord-market-footer-title" role="heading" aria-level="2" id="<?php echo esc_attr($id . '-title'); ?>"
                <?php if ($variant === 'profit') : ?>lang="en"<?php endif; ?>><?php echo esc_html($variant === 'loss' ? '好想吃一份猪脚饭' : 'Alipay Red Packet Code'); ?></p>
            <?php if ($variant === 'profit') : ?>
                <p class="crolord-market-footer-message" data-reward-state role="status">这篇手记暂未设置红包口令。</p>
                <div data-reward-packet hidden>
                    <code class="crolord-market-footer-phrase" data-reward-phrase></code>
                    <p class="crolord-market-footer-expiry" lang="en">Expires <time data-reward-expiry></time> (UTC+8)</p>
                    <button class="crolord-market-footer-copy" type="button" data-reward-copy>
                        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                            <path d="M8 7V5a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2M5 8h9a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-9a2 2 0 0 1 2-2Z"/>
                        </svg>
                        <span data-reward-copy-label>复制口令</span>
                    </button>
                    <p class="crolord-market-footer-status screen-reader-text" data-reward-status role="status"></p>
                </div>
            <?php else : ?>
                <div data-reward-content></div>
            <?php endif; ?>
        </div>
    </dialog>
    <template>
        <?php if ($images) : ?>
            <div class="crolord-market-footer-codes">
                <?php foreach ($images as $key => $url) : ?>
                    <div class="crolord-market-footer-code-tile">
                        <?php if ($url !== '') : ?>
                            <img src="<?php echo esc_url($url); ?>" alt="<?php echo esc_attr(Crolord_Market_Journal_Footer::QR_LABELS[$key]); ?>" decoding="async">
                        <?php elseif ($preview) : ?>
                            <p class="crolord-market-footer-empty">未设置</p>
                        <?php endif; ?>
                        <span class="crolord-market-footer-platform" lang="en"><?php echo esc_html($key === 'alipay' ? 'Alipay' : 'WeChat Pay'); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </template>
</div>
