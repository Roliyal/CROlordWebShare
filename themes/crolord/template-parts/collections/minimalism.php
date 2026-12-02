<?php
if (!defined('ABSPATH')) exit;
$kind = isset($_GET['kind']) && is_string($_GET['kind']) ? sanitize_title(wp_unslash($_GET['kind'])) : 'personal';
if (!in_array($kind, array('personal','gear','workspace','life-style'), true)) $kind = 'personal';
$terms = get_terms(array('taxonomy' => 'fave_kind', 'hide_empty' => false));
if (!is_wp_error($terms)) { $order = array_flip(array('personal','gear','workspace','life-style')); $terms = array_values(array_filter($terms, function($term) use($order){ return isset($order[$term->slug]); })); usort($terms, function($a,$b) use($order){ return $order[$a->slug] <=> $order[$b->slug]; }); }
$labels = array('personal' => '随身之物', 'gear' => '出行装备', 'workspace' => '工作与阅读', 'life-style' => '生活器物');
$fave_page = isset($_GET['faves_page']) && is_scalar($_GET['faves_page']) ? max(1, absint($_GET['faves_page'])) : 1;
$args = array('post_type' => 'journal_fave', 'post_status' => 'publish', 'posts_per_page' => 24, 'paged' => $fave_page, 'orderby' => 'date', 'order' => 'DESC');
if ($kind) $args['tax_query'] = array(array('taxonomy' => 'fave_kind', 'field' => 'slug', 'terms' => $kind));
$life_locked = $kind === 'life-style' && function_exists('crks_life_unlocked') && !crks_life_unlocked();
$items = $life_locked ? null : new WP_Query($args);
if ($items) update_post_thumbnail_cache($items);
$image_sizes = '(max-width: 580px) calc(100vw - 44px), (max-width: 800px) calc(50vw - 42px), (min-width: 1600px) 480px, (max-width: 1200px) calc(33vw - 48px), 360px';
$base = fieldnotes_boughs_url('minimalism');
?>
<section class="boughs-keepsakes" aria-label="日常选择" data-crolord-seo-description="<?php echo esc_attr(fieldnotes_section_heading('faves') . ' ' . implode('、', array_values($labels)) . '。'); ?>">
    <?php $keepsakes_page = fieldnotes_section_page('faves'); if ($keepsakes_page && !post_password_required($keepsakes_page) && trim($keepsakes_page->post_content)) : ?><div class="boughs-custom-copy"><?php echo apply_filters('the_content', $keepsakes_page->post_content); ?></div><?php endif; ?>
    <div class="fn-keepsakes-selection" hidden><p class="fn-keepsakes-selection-caption" role="status"></p><button type="button" class="fn-keepsakes-clear">清空</button><button type="button" class="fn-keepsakes-review">查看已选 <span aria-hidden="true">↗</span></button></div>
    <nav class="boughs-fave-filters" aria-label="日常选择分类"><?php if (!is_wp_error($terms)) foreach ($terms as $item) : ?><a href="<?php echo esc_url(add_query_arg('kind', $item->slug, $base)); ?>"<?php echo $kind === $item->slug ? ' aria-current="page"' : ''; ?>><?php echo esc_html($labels[$item->slug] ?? $item->name); ?></a><?php endforeach; ?></nav>
    <?php if ($life_locked) : crks_render_life_gate(); else : ?>
    <?php if ($items->have_posts()) : ?><div class="faves-grid"><?php while ($items->have_posts()) : $items->the_post(); $product = fieldnotes_keepsake_product(get_the_ID()); ?>
        <article class="fave-card" data-keepsake="<?php echo esc_attr(wp_json_encode($product)); ?>">
            <div class="fave-card-image">
                <?php if (has_post_thumbnail()) : the_post_thumbnail('medium_large', array('sizes' => $image_sizes, 'loading' => 'lazy', 'decoding' => 'async')); else : ?><img src="<?php echo esc_url(fieldnotes_fave_image(get_the_ID())); ?>" alt="" loading="lazy" width="800" height="600"><?php endif; ?>
                <div class="fave-card-actions">
                <button class="fn-keepsake-like" type="button" data-keepsake-like aria-label="<?php echo esc_attr('喜欢 ' . $product['title']); ?>" title="<?php esc_attr_e('喜欢', 'crolord'); ?>" aria-pressed="false" hidden><?php echo crolord_article_action_icon('like'); ?></button>
                <?php if ($kind === 'life-style' && $product['sku']) : ?>
                    <label class="fn-keepsake-choose" title="<?php esc_attr_e('加入购物车', 'crolord'); ?>" hidden>
                        <input class="screen-reader-text" type="checkbox" name="crolord-keepsake" value="<?php echo esc_attr((string) get_the_ID()); ?>">
                        <svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.45" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path class="fn-keepsake-cart-shape" d="M3.5 4.5h2.1l2.3 9.2a2 2 0 0 0 2 1.5h7.2a2 2 0 0 0 2-1.5l1.3-5.2H6.7"/><circle class="fn-keepsake-cart-shape" cx="10" cy="19" r="1"/><circle class="fn-keepsake-cart-shape" cx="17.5" cy="19" r="1"/><path class="fn-keepsake-check-mark" d="m6.5 12 3.5 3.5 7.5-7.5"/></svg>
                        <span class="screen-reader-text">加入购物车：<?php echo esc_html($product['title']); ?></span>
                    </label>
                <?php endif; ?>
                </div>
            </div>
            <div class="fave-card-copy">
                <h3><?php the_title(); ?></h3>
                <span class="fn-keepsake-like-status screen-reader-text" role="status"></span>
            </div>
        </article>
    <?php endwhile; ?></div><?php echo wp_kses_post(paginate_links(array('base' => add_query_arg('faves_page', '%#%', $kind ? add_query_arg('kind', $kind, $base) : $base), 'format' => '', 'current' => $fave_page, 'total' => $items->max_num_pages, 'prev_text' => '上一页', 'next_text' => '下一页'))); ?>
    <?php else : ?><p class="boughs-empty">慢慢收集，值得长久相伴的小物。</p><?php endif; wp_reset_postdata(); ?>

    <dialog class="fn-keepsakes-dialog" aria-labelledby="fn-keepsakes-dialog-title"><header><div><h2 id="fn-keepsakes-dialog-title" tabindex="-1">已选之物</h2><p class="fn-keepsakes-dialog-caption">确认所需，再决定去处。</p></div></header><div class="fn-keepsakes-dialog-list"></div><p class="fn-keepsakes-dialog-status" role="status" aria-live="polite"></p><footer><a class="fn-keepsakes-authorize" target="_blank" rel="noopener noreferrer" hidden>连接京东账号 ↗</a><button type="button" class="fn-keepsakes-reload">重新读取规格</button><button type="button" class="fn-keepsakes-add" hidden>加入购物车</button><a class="fn-keepsakes-cart" href="https://cart.jd.com/cart.action" target="_blank" rel="noopener noreferrer">查看京东购物车 ↗</a></footer></dialog>

    <?php endif; ?>
</section>
<?php if ($boughs_term && (int) $boughs_term->count > 0) fieldnotes_boughs_collection_posts($boughs_term, '使用与取舍'); ?>
