<?php get_header(); ?>
<main id="main-content" class="page-shell page-home">
    <?php
    $latest = new WP_Query(array('post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 8, 'ignore_sticky_posts' => true, 'meta_query' => array(array('key' => '_fieldnotes_sample_key', 'compare' => 'NOT EXISTS')), 'orderby' => array('date' => 'DESC', 'ID' => 'DESC')));
    update_post_thumbnail_cache($latest);
    ?>
    <section class="home-hero" aria-labelledby="home-title">
        <div class="home-hero-copy">
            <p class="home-kicker"><span><?php esc_html_e('心有所见，记寻常。', 'crolord'); ?></span></p>
            <h1 id="home-title">溪山行旅，<br><em>坐看晚云归。</em></h1>
            <div class="home-hero-actions">
                <a class="home-primary-link" href="#latest-notes"><?php esc_html_e('开始阅读', 'crolord'); ?><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
            </div>
        </div>
        <?php $hero_image = crolord_home_travel_hero(); ?>
        <?php if ($hero_image['url']) : ?>
        <a class="home-hero-visual" href="<?php echo esc_url($hero_image['url']); ?>" aria-label="<?php echo esc_attr($hero_image['title']); ?>"<?php echo $hero_image['prefetch']; ?>>
        <?php else : ?>
        <figure class="home-hero-visual">
        <?php endif; ?>
            <picture class="home-hero-picture">
            <?php if (!empty($hero_image['avif_srcset'])) : ?><source type="image/avif" srcset="<?php echo esc_attr($hero_image['avif_srcset']); ?>" sizes="<?php echo esc_attr($hero_image['sizes']); ?>"><?php endif; ?>
            <img src="<?php echo esc_url($hero_image['src']); ?>" alt="<?php echo esc_attr($hero_image['alt']); ?>" width="<?php echo esc_attr($hero_image['width']); ?>" height="<?php echo esc_attr($hero_image['height']); ?>" fetchpriority="high" loading="eager" decoding="async"<?php if ($hero_image['srcset']) : ?> srcset="<?php echo esc_attr($hero_image['srcset']); ?>" sizes="<?php echo esc_attr($hero_image['sizes']); ?>"<?php endif; ?>>
            </picture>
        <?php if ($hero_image['url']) : ?>
        </a>
        <?php else : ?>
        </figure>
        <?php endif; ?>
    </section>

    <section class="home-journal" id="latest-notes" tabindex="-1" aria-labelledby="latest-title">
        <div class="columns">
            <section class="home-post-column">
                <h2 class="screen-reader-text" id="latest-title"><?php esc_html_e('最新文章', 'crolord'); ?></h2>
                <?php if ($latest->have_posts()) : ?>
                    <div class="post-list" id="fieldnotes-post-list" data-page="1" data-max-pages="<?php echo esc_attr($latest->max_num_pages); ?>">
                        <?php while ($latest->have_posts()) :
                            $latest->the_post();
                            get_template_part('template-parts/post-card', null, array('featured' => $latest->current_post === 0));
                        endwhile; ?>
                    </div>
                    <?php if ($latest->max_num_pages > 1) : ?>
                        <nav class="pagination" aria-label="<?php esc_attr_e('文章分页', 'crolord'); ?>">
                            <span><button class="load-more" id="fieldnotes-load-more" type="button"><?php esc_html_e('加载更多文章', 'crolord'); ?></button></span>
                        </nav>
                    <?php endif; ?>
                <?php else : ?><p class="empty-state"><?php esc_html_e('博客已准备就绪。发布第一篇文章后，首页会显示文章列表。', 'crolord'); ?></p><?php endif; wp_reset_postdata(); ?>
            </section>
            <?php get_template_part('template-parts/sidebar'); ?>
        </div>
    </section>
</main>
<?php get_footer(); ?>
