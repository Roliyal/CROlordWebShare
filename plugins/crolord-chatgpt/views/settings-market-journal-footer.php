<?php
if (!defined('ABSPATH')) exit;
$reward_settings = Crolord_Market_Journal_Footer::settings();
$reward_option = Crolord_Market_Journal_Footer::OPTION;
?>
<section class="crolord-market-footer-settings" id="market-journal-footer">
    <h2>手记页尾</h2>
    <p class="description">亏损手记使用这里的收款码。盈利红包跟随对应的卖出手记。</p>
    <?php settings_errors($reward_option); ?>
    <form method="post" action="<?php echo esc_url(admin_url('options.php')); ?>" data-reward-settings>
        <?php settings_fields($reward_option); ?>
        <div class="crolord-market-footer-settings-grid">
            <?php foreach (array('loss' => '亏损', 'profit' => '盈利') as $variant => $group) : ?>
                <fieldset>
                    <legend><?php echo esc_html($group); ?></legend>
                    <div class="crolord-market-footer-preview">
                        <?php echo Crolord_Market_Journal_Footer::preview($variant, $reward_settings); ?>
                        <span>预览</span>
                    </div>
                    <?php if ($variant === 'loss') : ?>
                        <?php foreach (Crolord_Market_Journal_Footer::QR_LABELS as $key => $label) :
                            $image_id = (int) ($reward_settings[$key] ?? 0);
                            $image_name = $image_id && wp_attachment_is_image($image_id) ? get_the_title($image_id) : ''; ?>
                            <div class="crolord-market-footer-field" data-reward-media>
                                <span class="crolord-market-footer-field-label"><?php echo esc_html($label); ?></span>
                                <input type="hidden" name="<?php echo esc_attr($reward_option . '[' . $key . ']'); ?>" value="<?php echo esc_attr($image_id ?: ''); ?>">
                                <div class="crolord-market-footer-media-controls">
                                    <button type="button" class="button" data-reward-choose aria-label="<?php echo esc_attr('选择' . $label); ?>">选择图片</button>
                                    <button type="button" class="button-link" data-reward-remove aria-label="<?php echo esc_attr('移除' . $label); ?>" <?php if (!$image_id) echo 'hidden'; ?>>移除</button>
                                    <span data-reward-file role="status"><?php echo esc_html($image_name ?: '未设置'); ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <p class="description">可在 Echoes 的卖出表单填写口令，也可在股票手记的 WordPress 编辑页设置本篇红包。</p>
                    <?php endif; ?>
                </fieldset>
            <?php endforeach; ?>
        </div>
        <?php submit_button('保存页尾设置', 'primary', 'save_market_journal_footer'); ?>
    </form>
</section>
<?php Crolord_Market_Red_Packet::editor_settings(); ?>
