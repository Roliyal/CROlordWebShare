<?php
/** One collection, with a quiet carousel and native detail fallbacks. */
if (!defined('ABSPATH')) exit;
$kind = fieldnotes_work_kind();
$opening = !empty($args['opening']);
$works = fieldnotes_work_items();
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
        <?php if (count($slides) > 1) : ?>
        <span class="fn-showcase-countdown" aria-hidden="true" hidden>
            <svg viewBox="0 0 24 24" fill="none" focusable="false">
                <circle class="fn-showcase-countdown-track" cx="12" cy="12" r="9"/>
                <circle class="fn-showcase-countdown-arc" cx="12" cy="12" r="9" pathLength="1" transform="rotate(-90 12 12)"/>
                <path d="m11 9.5 2.5 2.5-2.5 2.5"/>
            </svg>
        </span>
        <?php endif; ?>
    </div>
    <p class="fn-showcase-status screen-reader-text" role="status" aria-live="polite"></p>
</section>
<style>.fn-work-inline:target{display:block}.fn-work-inline:target>.fn-work-detail-content{padding-top:24px}</style>
<dialog class="fn-work-dialog" aria-label="作品介绍与预览" data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php', 'relative')); ?>"><button type="button" class="fn-work-close" aria-label="关闭预览">×</button><div class="fn-work-dialog-body"></div></dialog>
<?php endif; ?>
<?php if ($opening) : ?></div><?php endif; ?>
<?php if ($kind === '' || $kind === 'notes') fieldnotes_boughs_collection_posts(fieldnotes_boughs_term('works'), '最佳实践', array('practice' => true)); ?>
