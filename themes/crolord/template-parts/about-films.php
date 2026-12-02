<?php
if (!defined('ABSPATH')) exit;

$films = array(
    array(
        'title' => 'Twilight',
        'slug' => 'twilight',
        'still' => 'twilight',
        'widths' => array(960, 1280, 1632),
        'avif' => true,
    ),
    array(
        'title' => 'Flipped',
        'slug' => 'flipped',
        'still' => 'flipped',
        'widths' => array(960, 1280, 1920, 2560),
    ),
    array(
        'title' => 'The Shawshank Redemption',
        'slug' => 'the-shawshank-redemption',
        'still' => 'shawshank',
        'widths' => array(960, 1280, 1920, 2560),
    ),
);
$cover_sizes = '(max-width: 760px) max(100vw, clamp(576px, 82.67svh, 827px)), max(57vw, 133.34svh)';
?>
<section class="about-films" lang="en" aria-label="Films" data-nosnippet>
    <div class="about-films-frame">
        <?php foreach ($films as $index => $film) :
            $number = $index + 1;
            $first = $index === 0;
            $image_path = 'assets/images/about-films/' . $film['still'] . '-still-';
            $image_base = get_theme_file_uri($image_path);
            $cover = is_file(get_theme_file_path($image_path . '1280.webp')) ? $image_base . '1280.webp' : '';
            $sources = array();
            $avif = array();
            foreach ($film['widths'] as $width) {
                if ($cover && is_file(get_theme_file_path($image_path . $width . '.webp'))) $sources[] = $image_base . $width . '.webp ' . $width . 'w';
                if ($cover && $first && !empty($film['avif']) && is_file(get_theme_file_path($image_path . $width . '.avif'))) $avif[] = $image_base . $width . '.avif ' . $width . 'w';
            }
            $url = 'https://mubi.com/en/us/films/' . $film['slug'];
        ?>
            <article class="about-film<?php echo $first ? ' is-current' : ''; ?>" id="about-film-<?php echo $number; ?>" data-film="<?php echo esc_attr($film['slug']); ?>" aria-labelledby="about-film-title-<?php echo $number; ?>"<?php echo $first ? '' : ' inert'; ?>>
                <?php if ($cover) : ?>
                <?php if ($avif) : ?><picture><source type="image/avif" srcset="<?php echo esc_attr(implode(', ', $avif)); ?>" sizes="<?php echo esc_attr($cover_sizes); ?>"><?php endif; ?>
                <img class="about-film-cover" alt="" <?php echo $first ? 'src' : 'data-src'; ?>="<?php echo esc_url($cover); ?>" <?php echo $first ? 'srcset' : 'data-srcset'; ?>="<?php echo esc_attr(implode(', ', $sources)); ?>" sizes="<?php echo esc_attr($cover_sizes); ?>" width="1280" height="960" decoding="async" fetchpriority="<?php echo $first ? 'high' : 'low'; ?>">
                <?php if ($avif) : ?></picture><?php endif; ?>
                <?php endif; ?>
                <h2 id="about-film-title-<?php echo $number; ?>">
                    <a class="about-film-link" href="<?php echo esc_url($url); ?>" aria-label="<?php echo esc_attr($film['title'] . ' on MUBI'); ?>" rel="noreferrer"><?php echo esc_html($film['title']); ?></a>
                </h2>
            </article>
        <?php endforeach; ?>
    </div>
</section>
