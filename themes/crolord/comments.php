<?php
if (post_password_required()) return;
$fieldnotes_has_comments = have_comments();
?>
<section class="comments-area <?php echo $fieldnotes_has_comments ? 'has-comments' : 'no-comments'; ?>" id="comments">
    <?php if ($fieldnotes_has_comments) : ?>
        <h2 class="section-heading crolord-comments-heading"><?php esc_html_e('对话', 'crolord'); ?></h2>
        <ol class="comment-list">
            <?php wp_list_comments(array(
                'style' => 'ol',
                'format' => 'html5',
                'short_ping' => true,
                'avatar_size' => 38,
                'walker' => new Crolord_Comment_Walker(),
            )); ?>
        </ol>
        <?php the_comments_navigation(); ?>
    <?php endif; ?>
    <?php if (!comments_open() && get_comments_number()) : ?><p><?php esc_html_e('评论已关闭。', 'crolord'); ?></p><?php endif; ?>
    <?php fieldnotes_comment_form(); ?>
</section>
