<?php get_header(); ?>
<main id="main-content" class="page-shell reading-page">
    <?php while (have_posts()) : the_post();
        $reading_locked = post_password_required();
        $reading_author = fieldnotes_article_author(get_post_field('post_author', get_the_ID()));
        $reading_minutes = fieldnotes_reading_minutes();
        $reading_note = fieldnotes_reading_short_note(get_the_ID());
        $reading_contents = !$reading_locked && fieldnotes_reading_contents_enabled(get_the_ID());
        $echoes_article = !$reading_locked && is_callable(array('Crolord_Article', 'managed')) && Crolord_Article::managed(get_post());
        $market_close = $echoes_article ? Crolord_Article::market_close_date(get_post()) : '';
    ?>
    <article <?php post_class('entry reading-entry' . ($reading_note ? ' reading-note' : '')); ?> itemscope itemtype="https://schema.org/BlogPosting">
        <header class="entry-header reading-header">
            <h1 class="entry-title" itemprop="headline"><?php the_title(); ?></h1>
            <?php if (!$reading_locked && !$reading_note && has_excerpt()) : ?><p class="reading-lead"><?php echo esc_html(fieldnotes_clean_text(get_the_excerpt())); ?></p><?php endif; ?>
            <div class="reading-byline">
                <span class="screen-reader-text" itemprop="author" itemscope itemtype="https://schema.org/Person"><span itemprop="name"><?php echo esc_html($reading_author['name']); ?></span></span>
                <time itemprop="datePublished" datetime="<?php echo esc_attr(get_the_date('c')); ?>"><?php echo esc_html(get_the_date($echoes_article ? 'n月j日' : 'Y年n月j日')); ?></time>
                <?php if ($market_close && $market_close !== get_the_date('Y-m-d')) : ?>
                    <span>行情截至 <time datetime="<?php echo esc_attr($market_close); ?>"><?php echo esc_html((new DateTimeImmutable($market_close))->format('n月j日')); ?></time>收盘</span>
                <?php endif; ?>
                <?php if ($reading_minutes && !$reading_note) : ?><span class="reading-duration"><?php printf(esc_html__('约 %s 分钟阅读', 'crolord'), esc_html(number_format_i18n($reading_minutes))); ?></span><?php endif; ?>
            </div>
        </header>
        <?php if (!$reading_locked && (has_post_thumbnail() || strpos(get_post_field('post_content', get_the_ID()), '<!-- roliyal-article -->') === false)) : ?>
        <div class="entry-featured reading-cover">
            <?php
            $cover_sizes = '(max-width: 680px) calc(100vw - 40px), (max-width: 900px) calc(100vw - 80px), 820px';
            if (has_post_thumbnail()) :
                the_post_thumbnail('large', array('itemprop' => 'image', 'loading' => 'eager', 'fetchpriority' => 'high', 'sizes' => $cover_sizes));
            else :
                $cover = fieldnotes_demo_image(get_the_ID());
                $cover_avif = crolord_bundled_photo_avif($cover);
                $cover_srcset = fieldnotes_demo_image_srcset(get_the_ID());
                ?>
                <picture>
                    <?php if ($cover_avif) : ?><source type="image/avif" srcset="<?php echo esc_attr($cover_avif['avif_srcset']); ?>" sizes="<?php echo esc_attr($cover_sizes); ?>"><?php endif; ?>
                    <img src="<?php echo esc_url($cover); ?>" srcset="<?php echo esc_attr($cover_srcset); ?>" sizes="<?php echo esc_attr($cover_sizes); ?>" alt="" itemprop="image" loading="eager" decoding="async" fetchpriority="high" width="1536" height="1024">
                </picture>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="reading-story">
                <?php if ($reading_contents) : ?>
                <details class="reading-contents" data-reading-contents hidden>
                    <summary><svg viewBox="0 0 20 20" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true"><path d="M7 5h9M7 10h9M7 15h9M3 5h.1M3 10h.1M3 15h.1" stroke-linecap="round"/></svg><span><?php esc_html_e('目录', 'crolord'); ?></span><span class="screen-reader-text" data-reading-current></span><svg class="reading-contents-chevron" viewBox="0 0 20 20" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true"><path d="m6 8 4 4 4-4" stroke-linecap="round" stroke-linejoin="round"/></svg></summary>
                    <nav aria-label="<?php esc_attr_e('本文目录', 'crolord'); ?>"><ol></ol></nav>
                </details>
                <?php endif; ?>
                <div class="entry-content" itemprop="articleBody"<?php if ($reading_contents) echo ' data-reading-document'; ?>><?php the_content(); wp_link_pages(); ?></div>
                <?php crolord_article_actions(get_the_ID()); ?>
                <?php if (!$reading_locked) :
                    $reading_neighbours = array_filter(array(
                        get_previous_post(true, '', 'category'),
                        get_next_post(true, '', 'category'),
                    ));
                    if ($reading_neighbours) :
                        $reading_card_sizes = '(max-width: 680px) calc(100vw - 40px), ' .
                            (count($reading_neighbours) === 1 ? '720px' : '352px');
                    ?>
                    <nav class="reading-next<?php echo $reading_contents ? ' is-boughs' : ''; ?>" aria-label="<?php esc_attr_e('继续阅读同主题文章', 'crolord'); ?>">
                        <h2><?php esc_html_e('接着读。', 'crolord'); ?></h2>
                        <div class="reading-next-grid">
                            <?php foreach ($reading_neighbours as $reading_neighbour) :
                                $reading_public_cover = empty($reading_neighbour->post_password)
                                    && (!is_callable(array('Crolord_Article', 'stock_cover_pending'))
                                        || !Crolord_Article::stock_cover_pending($reading_neighbour));
                                $reading_card_cover = fieldnotes_article_card_image($reading_neighbour, 'medium_large', array(
                                    'alt' => '',
                                    'loading' => 'lazy',
                                    'decoding' => 'async',
                                    'fetchpriority' => 'low',
                                    'sizes' => $reading_card_sizes,
                                ));
                            ?>
                                <a class="reading-next-card<?php echo $reading_public_cover ? ' has-cover' : ''; ?>" href="<?php echo esc_url(get_permalink($reading_neighbour)); ?>"<?php echo crolord_article_prefetch_attribute($reading_neighbour); ?>>
                                    <span class="reading-next-title"><?php echo esc_html(get_the_title($reading_neighbour)); ?></span>
                                    <?php if ($reading_card_cover) : ?>
                                        <?php echo $reading_card_cover; ?>
                                    <?php elseif ($reading_public_cover) : ?>
                                        <img src="<?php echo esc_url(fieldnotes_card_demo_image($reading_neighbour->ID)); ?>"
                                            srcset="<?php echo esc_attr(fieldnotes_demo_image_srcset($reading_neighbour->ID)); ?>"
                                            sizes="<?php echo esc_attr($reading_card_sizes); ?>" alt="" width="520" height="390"
                                            loading="lazy" decoding="async" fetchpriority="low">
                                    <?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </nav>
                    <?php endif;
                endif; ?>
        </div>
    </article>
    <?php if (comments_open() || get_comments_number()) comments_template(); endwhile; ?>
</main>
<?php get_footer(); ?>
