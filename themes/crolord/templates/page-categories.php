<?php
/* Template Name: Boughs */
if (!defined('ABSPATH')) exit;
get_header();
$key = fieldnotes_room_context();
if ($key && $key !== 'works') { fieldnotes_render_room($key); get_footer(); return; }
?>
<main id="main-content" class="page-shell boughs-page boughs-index boughs-unified<?php echo fieldnotes_work_kind() === 'notes' ? ' is-notes' : ''; ?>">
    <?php get_template_part('template-parts/collections/wordpress', null, array('opening' => true)); ?>
</main>
<?php get_footer(); ?>
