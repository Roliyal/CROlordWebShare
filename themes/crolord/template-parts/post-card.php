<?php
$excerpt = get_the_excerpt();
$excerpt = !empty($args['featured']) ? wp_strip_all_tags($excerpt) : wp_trim_words($excerpt, 32, '…');
$prefetch = crolord_article_prefetch_attribute();
$image = fieldnotes_article_card_image(get_post(), 'fieldnotes-card', array_merge(
    array('class' => 'post-thumb', 'decoding' => 'async'),
    is_front_page() ? array('loading' => 'lazy', 'fetchpriority' => 'low') : array()
));
$cover_pending = !$image && is_callable(array('Crolord_Article', 'stock_cover_pending'))
    && Crolord_Article::stock_cover_pending(get_post());
?>
<article <?php post_class($cover_pending ? 'post-card post-card-text-only' : 'post-card'); ?>>
    <div class="post-card-main">
        <h2 class="post-title"><a href="<?php the_permalink(); ?>"<?php echo $prefetch; ?>><?php the_title(); ?></a></h2>
        <p class="post-excerpt"><?php echo esc_html($excerpt); ?></p>
        <div class="post-meta">
            <?php $cats = get_the_category(); if ($cats) : ?><a href="<?php echo esc_url(get_category_link($cats[0]->term_id)); ?>"><?php echo esc_html(fieldnotes_category_label($cats[0])); ?></a><span class="dot"></span><?php endif; ?>
            <time datetime="<?php echo esc_attr(get_the_date('c')); ?>"><?php echo esc_html(get_the_date('M d, Y')); ?></time>
        </div>
    </div>
    <?php if (!$cover_pending) : ?>
    <a class="post-visual" href="<?php the_permalink(); ?>" aria-label="<?php echo esc_attr(get_the_title()); ?>"<?php echo $prefetch; ?>>
        <?php if ($image) : echo $image; else : ?><img class="post-thumb post-thumb-demo" src="<?php echo esc_url(fieldnotes_card_demo_image(get_the_ID())); ?>" alt="" loading="lazy" decoding="async" width="520" height="390"><?php endif; ?>
    </a>
    <?php endif; ?>
</article>
