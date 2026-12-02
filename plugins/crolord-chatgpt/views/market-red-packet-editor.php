<?php if (!defined('ABSPATH')) exit; ?>
<section id="market-red-packet" class="crolord-market-footer-settings">
    <h2>本篇红包口令</h2>
    <p><a href="<?php echo esc_url(get_edit_post_link($id, 'raw')); ?>"><?php echo esc_html(get_the_title($post)); ?></a></p>
    <?php if (($_GET['packet_saved'] ?? '') === '1') : ?><p role="status">本篇红包已保存。</p><?php endif; ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>">
        <input type="hidden" name="post_id" value="<?php echo esc_attr($id); ?>">
        <?php wp_nonce_field(self::ACTION . '_' . $id); ?>
        <label class="crolord-market-footer-field">
            <span>支付宝红包口令</span>
            <input class="regular-text" type="text" inputmode="numeric" pattern="[0-9]+" maxlength="32"
                name="red_packet_phrase" value="<?php echo esc_attr($phrase); ?>" autocomplete="off">
        </label>
        <label class="crolord-market-footer-field">
            <span>发出时间（北京时间，选填）</span>
            <input class="regular-text" type="datetime-local" name="red_packet_issued">
        </label>
        <p class="description">已发布文章的新口令从保存时起计 24 小时。草稿留空时，从文章发布起计。填写发出时间会按北京时间计算。</p>
        <?php if ($phrase && $issued) : ?>
            <p class="description">当前口令展示至 <?php echo esc_html(wp_date('Y-m-d H:i', $issued + DAY_IN_SECONDS, new DateTimeZone('Asia/Shanghai'))); ?>（北京时间）。</p>
        <?php endif; ?>
        <?php submit_button('保存本篇红包', 'primary', 'save_article_packet'); ?>
    </form>
</section>
