<?php
if (!defined('ABSPATH')) exit;
?>
<dialog id="fnchat-article-dialog" class="fnchat-article-dialog" aria-labelledby="fnchat-article-title">
    <header class="fnchat-article-header">
        <h2 id="fnchat-article-title" tabindex="-1"></h2>
        <button type="button" class="fnchat-article-close fnchat-icon-button" aria-label="关闭表单"><?php $icon('close', 19); ?></button>
    </header>
    <?php foreach ($article_topics as $skill => $topic) : ?>
        <?php if ($skill === 'market-analyst') : ?>
            <?php require __DIR__ . '/stock-form.php'; continue; ?>
        <?php endif; ?>
        <form class="fnchat-article-form" data-article-form="<?php echo esc_attr($skill); ?>" data-title="<?php echo esc_attr($topic['title']); ?>" hidden>
            <div class="fnchat-article-fields">
                <?php foreach ($topic['fields'] as $name => $field) : ?>
                    <label class="fnchat-article-field<?php echo !empty($field['rows']) ? ' is-wide' : ''; ?>">
                        <span><?php echo esc_html($field['label']); ?><?php if (empty($field['required'])) : ?> <small>选填</small><?php endif; ?></span>
                        <?php if (!empty($field['rows'])) : ?>
                            <textarea name="<?php echo esc_attr($name); ?>" data-label="<?php echo esc_attr($field['label']); ?>" rows="<?php echo (int) $field['rows']; ?>" maxlength="<?php echo (int) $field['limit']; ?>" placeholder="<?php echo esc_attr($field['placeholder']); ?>" <?php if (!empty($field['required'])) echo 'required'; ?>></textarea>
                        <?php else : ?>
                            <input type="text" name="<?php echo esc_attr($name); ?>" data-label="<?php echo esc_attr($field['label']); ?>" maxlength="<?php echo (int) $field['limit']; ?>" placeholder="<?php echo esc_attr($field['placeholder']); ?>" <?php if (!empty($field['required'])) echo 'required'; ?>>
                        <?php endif; ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <?php if (!empty($topic['attachment']) && !empty($settings['uploads_enabled'])) : ?>
                <div class="fnchat-article-attachments">
                    <button type="button" class="fnchat-article-attach" aria-controls="fnchat-article-files-<?php echo esc_attr($skill); ?>">
                        <?php $icon($topic['attachment_icon'], 17); ?><span><?php echo esc_html($topic['attachment']); ?></span>
                    </button>
                    <input class="fnchat-article-file" type="file" multiple hidden accept=".jpg,.jpeg,.png,.webp,.gif">
                    <div id="fnchat-article-files-<?php echo esc_attr($skill); ?>" class="fnchat-article-files" role="list" aria-label="草稿附件" hidden></div>
                </div>
            <?php endif; ?>
            <p class="fnchat-article-status" role="status" hidden></p>
            <footer class="fnchat-article-footer">
                <button type="submit" class="fnchat-article-submit">生成草稿</button>
            </footer>
        </form>
    <?php endforeach; ?>
</dialog>
