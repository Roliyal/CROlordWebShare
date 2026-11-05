<?php
/** One collection, with a quiet carousel and native detail fallbacks. */
if (!defined('ABSPATH')) exit;
$kind = fieldnotes_work_kind();
$opening = !empty($args['opening']);
$works = $kind === 'notes' ? array() : fieldnotes_work_items();
$tools = array_values(array_filter($works, function ($work) { return $work['group'] === 'wordpress'; }));
$projects = array_values(array_filter($works, function ($work) { return $work['group'] === 'projects'; }));
$slides = $kind === 'wordpress' ? $tools : ($kind === 'projects' ? $projects : array_merge($projects, $tools));
?>
<?php if ($opening) : ?>
<div class="boughs-opening">
    <?php while (have_posts()) : the_post(); if (trim(get_the_content())) : ?><div class="boughs-custom-copy"><?php the_content(); ?></div><?php endif; endwhile; ?>
<?php endif; ?>
<div class="fn-work-filter-status screen-reader-text" role="status" aria-live="polite"></div>
<?php if ($slides) : ?>
<section class="fn-showcase" aria-label="作品" aria-roledescription="轮播" aria-keyshortcuts="ArrowLeft ArrowRight Space" tabindex="0">
    <div class="fn-showcase-slides" aria-live="off">
        <?php foreach ($slides as $index => $work) get_template_part('template-parts/collection-entry', null, array('work' => $work, 'showcase' => true, 'eager' => $index === 0)); ?>
    </div>
    <p class="fn-showcase-status screen-reader-text" role="status" aria-live="polite"></p>
</section>
<?php endif; ?>
<?php if ($kind !== 'notes') : ?>
<noscript><style>.fn-work-inline{display:block}.fn-work-inline>summary{position:static!important;clip:auto;width:auto;height:auto;margin-top:12px;overflow:visible}</style></noscript>
<dialog class="fn-work-dialog" aria-label="作品介绍与预览" data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php', 'relative')); ?>"><button type="button" class="fn-work-close" aria-label="关闭预览">×</button><div class="fn-work-dialog-body"></div></dialog>
<?php endif; ?>
<?php if ($opening) : ?></div><?php endif; ?>
<?php if ($kind === '' || $kind === 'notes') fieldnotes_boughs_collection_posts(fieldnotes_boughs_term('works'), '最佳实践', array('practice' => true)); ?>
