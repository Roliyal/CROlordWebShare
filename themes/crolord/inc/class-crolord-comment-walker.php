<?php
if (!defined('ABSPATH')) exit;

class Crolord_Comment_Walker extends Walker_Comment {
    protected function html5_comment($comment, $depth, $args) {
        $tag = $args['style'] === 'div' ? 'div' : 'li';
        $pending = $comment->comment_approved === '0';
        $commenter = $pending ? wp_get_current_commenter() : array();
        $show_pending_links = !empty($commenter['comment_author']);
        $author_html = $pending && !$show_pending_links
            ? esc_html(get_comment_author($comment))
            : get_comment_author_link($comment);
        ?>
        <<?php echo $tag; ?> id="comment-<?php comment_ID(); ?>" <?php comment_class($this->has_children ? 'parent' : '', $comment); ?>>
            <article id="div-comment-<?php comment_ID(); ?>" class="comment-body crolord-comment">
                <header class="comment-meta">
                    <div class="comment-author vcard">
                        <?php if ($args['avatar_size']) echo get_avatar($comment, $args['avatar_size']); ?>
                        <b class="fn"><?php echo $author_html; ?></b>
                    </div>
                    <?php if ($pending) : ?>
                        <em class="comment-awaiting-moderation"><?php
                            if (!empty($commenter['comment_author_email'])) {
                                esc_html_e('Your comment is awaiting moderation.');
                            } else {
                                esc_html_e('Your comment is awaiting moderation. This is a preview; your comment will be visible after it has been approved.');
                            }
                        ?></em>
                    <?php endif; ?>
                </header>
                <div class="comment-content"><?php comment_text(); ?></div>
                <div class="reply"><?php
                    if ($comment->comment_approved === '1' || $show_pending_links) {
                        comment_reply_link(array_merge($args, array(
                            'add_below' => 'div-comment',
                            'depth' => $depth,
                        )), $comment);
                    }
                    edit_comment_link(__('Edit'), '<span class="edit-link">', '</span>', $comment);
                ?></div>
            </article>
        <?php
    }
}
