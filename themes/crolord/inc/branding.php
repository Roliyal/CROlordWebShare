<?php
if (!defined('ABSPATH')) exit;

function crolord_branding_logo_id() {
    if (get_theme_mod('crolord_identity_style', 'mark') !== 'image') return 0;
    $id = absint(get_theme_mod('custom_logo'));
    if (!$id || !wp_attachment_is_image($id)) return 0;
    return $id;
}

function crolord_brand_image_url($size = 512) {
    $id = crolord_branding_logo_id();
    if ($id) {
        $url = wp_get_attachment_image_url($id, (int) $size >= 512 ? 'full' : array((int) $size, (int) $size));
        if ($url) return $url;
    }
    $icon = absint(get_option('site_icon'));
    if ($icon && wp_attachment_is_image($icon)) {
        $native = wp_get_attachment_image_url($icon, (int) $size >= 512 ? 'full' : array((int) $size, (int) $size));
        if ($native) return $native;
    }
    $size = (int) $size;
    $available = array(16, 32, 48, 128, 180, 192, 270, 512);
    foreach ($available as $available_size) if ($available_size >= $size) {
        $size = $available_size;
        break;
    }
    $size = min(512, max(16, $size));
    return get_template_directory_uri() . '/assets/branding/site-icon-' . $size . '.png?ver=' . rawurlencode(FIELDNOTES_VERSION);
}

function crolord_site_logo() {
    $name = get_bloginfo('name');
    $image = crolord_branding_logo_id();
    if ($image && crolord_original_portrait_id()) {
        echo '<a class="custom-logo-link crolord-avatar-logo-link" href="' . esc_url(home_url('/')) . '" rel="home" aria-label="' . esc_attr(sprintf(__('返回 %s 首页', 'crolord'), $name)) . '">' . '<img class="custom-logo crolord-avatar-logo crolord-image-logo" src="' . esc_url(crolord_original_portrait_url()) . '" width="35" height="35" alt="' . esc_attr($name) . '" loading="eager" decoding="async">' . '</a>';
        return;
    }
    $source = $image ? crolord_brand_image_url(128) : get_template_directory_uri() . '/assets/branding/site-mark.svg';
    printf(
        '<a class="custom-logo-link crolord-avatar-logo-link" href="%1$s" rel="home" aria-label="%2$s"><img class="custom-logo crolord-avatar-logo crolord-image-logo" src="%3$s" width="35" height="35" alt="%4$s" loading="eager" decoding="async"></a>',
        esc_url(home_url('/')),
        esc_attr(sprintf(__('返回 %s 首页', 'crolord'), $name)),
        esc_url($source),
        esc_attr($name)
    );
}

function crolord_uses_browser_icon() {
    $id = crolord_branding_logo_id() ?: absint(get_option('site_icon'));
    return !$id || crolord_original_portrait_id() || (bool) get_theme_mod('crolord_use_theme_browser_icon', false);
}

function crolord_browser_icon_url($file) {
    $directory = '/assets/branding/';
    $fallbacks = array(
        'browser-icon-16.png' => 'site-icon-16.png',
        'browser-icon-32.png' => 'site-icon-32.png',
        'browser-icon.svg' => 'site-mark.svg',
    );
    if (isset($fallbacks[$file]) && !is_readable(get_template_directory() . $directory . $file)) $file = $fallbacks[$file];
    return get_template_directory_uri() . $directory . $file . '?ver=' . rawurlencode(FIELDNOTES_VERSION);
}

function crolord_brand_seo_icon() {
    if (!is_callable(array('Crolord_SEO_Core', 'search_icon')) || Crolord_SEO_Core::conflict()) return array();
    return Crolord_SEO_Core::search_icon(Crolord_SEO_Core::settings());
}

function crolord_brand_site_icon_url($url, $size, $blog_id = 0) {
    if ($blog_id && (int) $blog_id !== get_current_blog_id()) return $url;
    $search_icon = crolord_brand_seo_icon();
    if ($search_icon) return $search_icon['url'];
    if ((int) $size <= 64) {
        if (crolord_uses_browser_icon()) {
            if ((int) $size <= 16) return crolord_browser_icon_url('browser-icon-16.png');
            if ((int) $size <= 32) return crolord_browser_icon_url('browser-icon-32.png');
            return crolord_browser_icon_url('browser-icon.svg');
        }
        $icon = get_option('crolord_brand_favicon', array());
        $id = crolord_branding_logo_id() ?: absint(get_option('site_icon'));
        if (is_array($icon) && $id && (int) ($icon['source_id'] ?? 0) === $id && !empty($icon['url'])) return $icon['url'];
    }
    return crolord_brand_image_url($size);
}
add_filter('get_site_icon_url', 'crolord_brand_site_icon_url', 20, 3);

/** Build a self-contained, softly backed browser icon once on an administrator request.
 * The uploaded identity remains untouched. Front-end requests only read the saved URL.
 */
function crolord_refresh_brand_favicon() {
    if (!current_user_can('manage_options')) return;
    $id = crolord_branding_logo_id() ?: absint(get_option('site_icon'));
    if (!$id || !wp_attachment_is_image($id)) return;
    $file = get_attached_file($id);
    if (!$file) return;
    $meta = wp_get_attachment_metadata($id);
    $medium = $meta['sizes']['medium'] ?? array();
    if (!empty($medium['file']) && basename($medium['file']) === $medium['file']) {
        $candidate = dirname($file) . '/' . $medium['file'];
        if (is_readable($candidate)) $file = $candidate;
    }
    if (!is_readable($file) || filesize($file) > 2097152) return;
    $key = hash('sha256', 'soft-v1|' . $id . '|' . $file . '|' . filemtime($file) . '|' . filesize($file));
    $saved = get_option('crolord_brand_favicon', array());
    if (is_array($saved) && ($saved['key'] ?? '') === $key) return;
    $bytes = file_get_contents($file);
    $info = $bytes !== false ? @getimagesizefromstring($bytes) : false;
    if (!$info || !in_array($info['mime'] ?? '', array('image/png','image/jpeg','image/gif','image/webp'), true) || max($info[0], $info[1]) > 1024) return;
    $bounds = array(0, 0, $info[0] - 1, $info[1] - 1);
    if (function_exists('imagecreatefromstring')) {
        $raster = @imagecreatefromstring($bytes);
        if ($raster) {
            $min_x = $info[0]; $min_y = $info[1]; $max_x = -1; $max_y = -1;
            $true_color = imageistruecolor($raster);
            for ($y = 0; $y < $info[1]; $y++) for ($x = 0; $x < $info[0]; $x++) {
                $color = imagecolorat($raster, $x, $y);
                $alpha = $true_color ? (($color >> 24) & 127) : (imagecolorsforindex($raster, $color)['alpha'] ?? 127);
                if ($alpha > 112) continue;
                $min_x = min($min_x, $x); $min_y = min($min_y, $y); $max_x = max($max_x, $x); $max_y = max($max_y, $y);
            }
            if (PHP_VERSION_ID < 80000) imagedestroy($raster);
            unset($raster);
            if ($max_x >= $min_x && $max_y >= $min_y) $bounds = array($min_x, $min_y, $max_x, $max_y);
        }
    }
    $width = $bounds[2] - $bounds[0] + 1; $height = $bounds[3] - $bounds[1] + 1;
    $scale = min(208 / $width, 208 / $height);
    $values = array((256 - $width * $scale) / 2 - $bounds[0] * $scale, (256 - $height * $scale) / 2 - $bounds[1] * $scale, $info[0] * $scale, $info[1] * $scale);
    $values = array_map(function ($value) { return number_format($value, 3, '.', ''); }, $values);
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 256 256" width="256" height="256"><defs><radialGradient id="soft"><stop stop-color="#fff" stop-opacity=".98"/><stop offset=".67" stop-color="#fff" stop-opacity=".96"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></radialGradient></defs><rect width="256" height="256" fill="url(#soft)"/><image x="' . $values[0] . '" y="' . $values[1] . '" width="' . $values[2] . '" height="' . $values[3] . '" xlink:href="data:' . $info['mime'] . ';base64,' . base64_encode($bytes) . '"/></svg>';
    $uploads = wp_upload_dir();
    if (!empty($uploads['error'])) return;
    $folder = '/crolord-brand'; $name = '/favicon-' . substr($key, 0, 16) . '.svg';
    $directory = $uploads['basedir'] . $folder;
    if (!wp_mkdir_p($directory) || file_put_contents($directory . $name, $svg, LOCK_EX) !== strlen($svg)) return;
    update_option('crolord_brand_favicon', array('source_id'=>$id, 'key'=>$key, 'url'=>$uploads['baseurl'] . $folder . $name), true);
}
add_action('admin_init', 'crolord_refresh_brand_favicon', 30);
add_action('customize_save_after', 'crolord_refresh_brand_favicon', 30);

/** Separate raster derivatives for share sheets and clients without SVG icons.
 * Never modify the uploaded identity or the transparent logo used on the page.
 * Generation is bounded and only runs on an administrator request.
 */
function crolord_refresh_brand_rasters() {
    if (!current_user_can('manage_options') || !function_exists('imagecreatefromstring') || !function_exists('imagejpeg') || !function_exists('imagepng')) return;
    $id = crolord_branding_logo_id() ?: absint(get_option('site_icon'));
    if (!$id || !wp_attachment_is_image($id)) return;
    $file = get_attached_file($id);
    if (!$file) return;
    $meta = wp_get_attachment_metadata($id);
    $medium = $meta['sizes']['medium'] ?? array();
    if (!empty($medium['file']) && basename($medium['file']) === $medium['file']) {
        $candidate = dirname($file) . '/' . $medium['file'];
        if (is_readable($candidate)) $file = $candidate;
    }
    if (!$file || !is_readable($file) || filesize($file) > 2097152) return;
    $key = hash('sha256', 'share-raster-v1|' . $id . '|' . $file . '|' . filemtime($file) . '|' . filesize($file));
    $saved = get_option('crolord_brand_rasters', array());
    if (is_array($saved) && ($saved['key'] ?? '') === $key && !empty($saved['share']['url']) && !empty($saved['icon_url'])) return;
    $bytes = file_get_contents($file);
    $info = $bytes !== false ? @getimagesizefromstring($bytes) : false;
    if (!$info || !in_array($info['mime'] ?? '', array('image/png', 'image/jpeg', 'image/gif', 'image/webp'), true) || min($info[0], $info[1]) < 1 || max($info[0], $info[1]) > 1024) return;
    $source = @imagecreatefromstring($bytes);
    if (!$source) return;
    $min_x = $info[0]; $min_y = $info[1]; $max_x = -1; $max_y = -1;
    $true_color = imageistruecolor($source);
    for ($y = 0; $y < $info[1]; $y++) for ($x = 0; $x < $info[0]; $x++) {
        $color = imagecolorat($source, $x, $y);
        $alpha = $true_color ? (($color >> 24) & 127) : (imagecolorsforindex($source, $color)['alpha'] ?? 127);
        if ($alpha > 112) continue;
        $min_x = min($min_x, $x); $min_y = min($min_y, $y); $max_x = max($max_x, $x); $max_y = max($max_y, $y);
    }
    if ($max_x < $min_x || $max_y < $min_y) return;
    $bounds = array($min_x, $min_y, $max_x, $max_y);
    $width = $bounds[2] - $bounds[0] + 1; $height = $bounds[3] - $bounds[1] + 1;
    $share = imagecreatetruecolor(300, 300);
    imagefill($share, 0, 0, imagecolorallocate($share, 255, 255, 255));
    $scale = min(252 / $width, 252 / $height);
    $w = max(1, (int) round($width * $scale)); $h = max(1, (int) round($height * $scale));
    imagecopyresampled($share, $source, (int) ((300 - $w) / 2), (int) ((300 - $h) / 2), $bounds[0], $bounds[1], $w, $h, $width, $height);
    ob_start(); $share_ok = imagejpeg($share, null, 90); $share_bytes = ob_get_clean();

    $icon = imagecreatetruecolor(32, 32);
    imagealphablending($icon, false); imagesavealpha($icon, true);
    for ($y = 0; $y < 32; $y++) for ($x = 0; $x < 32; $x++) {
        $radius = min(1, sqrt(pow(($x - 15.5) / 16, 2) + pow(($y - 15.5) / 16, 2)));
        $alpha = (int) round(127 * max(0, ($radius - .67) / .33));
        imagesetpixel($icon, $x, $y, imagecolorallocatealpha($icon, 255, 255, 255, $alpha));
    }
    imagealphablending($icon, true);
    $scale = min(26 / $width, 26 / $height);
    $w = max(1, (int) round($width * $scale)); $h = max(1, (int) round($height * $scale));
    imagecopyresampled($icon, $source, (int) ((32 - $w) / 2), (int) ((32 - $h) / 2), $bounds[0], $bounds[1], $w, $h, $width, $height);
    ob_start(); $icon_ok = imagepng($icon, null, 9); $icon_bytes = ob_get_clean();
    if (PHP_VERSION_ID < 80000) { imagedestroy($source); imagedestroy($share); imagedestroy($icon); }
    if (!$share_ok || !$icon_ok || !is_string($share_bytes) || !is_string($icon_bytes)) return;
    $uploads = wp_upload_dir();
    if (!empty($uploads['error'])) return;
    $folder = '/crolord-brand'; $suffix = substr($key, 0, 16);
    $share_name = '/share-' . $suffix . '.jpg'; $icon_name = '/favicon-' . $suffix . '-32.png';
    $directory = $uploads['basedir'] . $folder;
    if (!wp_mkdir_p($directory)) return;
    if (file_put_contents($directory . $share_name, $share_bytes, LOCK_EX) !== strlen($share_bytes)
        || file_put_contents($directory . $icon_name, $icon_bytes, LOCK_EX) !== strlen($icon_bytes)) return;
    update_option('crolord_brand_rasters', array('source_id'=>$id, 'key'=>$key,
        'share'=>array('url'=>$uploads['baseurl'] . $folder . $share_name, 'width'=>300, 'height'=>300, 'type'=>'image/jpeg'),
        'icon_url'=>$uploads['baseurl'] . $folder . $icon_name), true);
}
add_action('admin_init', 'crolord_refresh_brand_rasters', 31);
add_action('customize_save_after', 'crolord_refresh_brand_rasters', 31);

function crolord_brand_raster_icon_tags($tags) {
    $id = crolord_branding_logo_id() ?: absint(get_option('site_icon'));
    $saved = get_option('crolord_brand_rasters', array());
    if (!$id || !is_array($saved) || (int) ($saved['source_id'] ?? 0) !== $id || empty($saved['icon_url'])) return $tags;
    // Keep the existing SVG/touch icons. A PNG alternative also covers clients
    // that skip SVG; it appears first so SVG-capable browsers retain their choice.
    array_unshift($tags, '<link rel="icon" type="image/png" sizes="32x32" href="' . esc_url($saved['icon_url']) . '">');
    return $tags;
}

function crolord_brand_browser_icon_tags($tags) {
    $search_icon = is_admin() ? crolord_brand_seo_icon() : array();
    if (!$search_icon && !crolord_uses_browser_icon()) return crolord_brand_raster_icon_tags($tags);
    $tags = array_values(array_filter($tags, function ($tag) {
        return !preg_match('~\brel\s*=\s*(["\'])(?:shortcut\s+)?icon\1~i', $tag);
    }));
    if ($search_icon) {
        $tags[] = sprintf('<link rel="icon" href="%s" type="%s" sizes="%dx%d">',
            esc_url($search_icon['url']), esc_attr($search_icon['type']), $search_icon['width'], $search_icon['height']);
        return $tags;
    }
    $tags[] = sprintf('<link rel="icon" type="image/x-icon" sizes="16x16 32x32 48x48" href="%s">', esc_url(crolord_browser_icon_url('favicon.ico')));
    foreach (array(16, 32) as $size) {
        $tags[] = sprintf('<link rel="icon" type="image/png" sizes="%1$dx%1$d" href="%2$s">', $size, esc_url(crolord_browser_icon_url('browser-icon-' . $size . '.png')));
    }
    $tags[] = sprintf('<link rel="icon" type="image/svg+xml" sizes="any" href="%s">', esc_url(crolord_browser_icon_url('browser-icon.svg')));
    return $tags;
}
add_filter('site_icon_meta_tags', 'crolord_brand_browser_icon_tags', 110);

function crolord_toolbar_favicon_style() {
    if (!is_admin_bar_showing()) return;
    wp_add_inline_style('admin-bar', '#wpadminbar #wp-admin-bar-site-name > .ab-item > img.site-icon[src*="/roliyal-favicon"] {
      filter: brightness(0) invert(1);
      mix-blend-mode: difference;
      opacity: .86;
    }');
}
add_action('wp_enqueue_scripts', 'crolord_toolbar_favicon_style', 20);
add_action('admin_enqueue_scripts', 'crolord_toolbar_favicon_style', 20);

function crolord_brand_customize($customizer) {
    $customizer->add_setting('crolord_identity_style', array('default'=>'mark', 'sanitize_callback'=>'crolord_brand_style_sanitize'));
    $customizer->add_control('crolord_identity_style', array('label'=>__('站点标识样式', 'crolord'), 'section'=>'title_tagline', 'type'=>'select', 'choices'=>array('mark'=>__('透明线稿', 'crolord'), 'image'=>__('已上传的 Logo 图片', 'crolord')), 'description'=>__('简约标识，也可选用自己的图片。', 'crolord')));
    $customizer->add_setting('crolord_use_bundled_portrait', array('default' => false, 'sanitize_callback' => 'rest_sanitize_boolean'));
    $customizer->add_control('crolord_use_bundled_portrait', array('label' => __('在页眉和登录页使用主题线稿', 'crolord'), 'section' => 'title_tagline', 'type' => 'checkbox'));
    $customizer->add_setting('crolord_use_theme_browser_icon', array('default' => false, 'sanitize_callback' => 'rest_sanitize_boolean'));
    $customizer->add_control('crolord_use_theme_browser_icon', array('label' => __('使用主题浏览器图标', 'crolord'), 'section' => 'title_tagline', 'type' => 'checkbox'));
    $customizer->add_setting('crolord_footer_registration', array('default' => '', 'sanitize_callback' => 'sanitize_text_field'));
    $customizer->add_control('crolord_footer_registration', array('label' => __('页脚网站备案号（留空隐藏）', 'crolord'), 'section' => 'title_tagline', 'type' => 'text'));
}
function crolord_brand_style_sanitize($value) { return $value === 'image' ? 'image' : 'mark'; }
add_action('customize_register', 'crolord_brand_customize', 22);

function crolord_site_description() {
    $description = html_entity_decode((string) get_bloginfo('description', 'raw'), ENT_QUOTES | ENT_HTML5, get_bloginfo('charset') ?: 'UTF-8');
    $description = trim(wp_strip_all_tags($description));
    if ($description === '' || in_array($description, array('Just another WordPress site', '又一个WordPress站点', '又一个 WordPress 站点'), true)) $description = __('Ideas, Stories & Things I Build.', 'crolord');
    return $description;
}

function crolord_share_post() {
    if (!is_singular() || is_front_page()) return null;
    $post = get_post(get_queried_object_id());
    return $post && $post->post_status === 'publish' && !$post->post_password ? $post : null;
}
function crolord_social_description($description = '') {
    if ($description !== '') return $description;
    $post = crolord_share_post();
    if ($post) {
        $source = trim((string) $post->post_excerpt) !== '' ? $post->post_excerpt : $post->post_content;
        $source = preg_replace('~</(?:p|div|li|h[1-6]|figure)>|<br\s*/?>~i', ' ', strip_shortcodes($source));
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags($source), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($text !== '') { preg_match('/\A.{0,160}/us', $text, $m); $short = rtrim($m[0] ?? ''); return $short . (strlen($short) < strlen($text) ? '…' : ''); }
    }
    return crolord_site_description();
}
function crolord_social_logo() {
    $id = crolord_branding_logo_id() ?: absint(get_option('site_icon'));
    $raster = get_option('crolord_brand_rasters', array());
    if ($id && is_array($raster) && (int) ($raster['source_id'] ?? 0) === $id && !empty($raster['share']['url'])) return $raster['share'];
    $image = $id ? wp_get_attachment_image_src($id, array(300, 300)) : false;
    if ($image) return array('url'=>$image[0], 'width'=>(int) $image[1], 'height'=>(int) $image[2], 'type'=>get_post_mime_type($id));
    $data = array('url'=>crolord_brand_image_url(300));
    if (!$id) $data += array('width'=>512, 'height'=>512, 'type'=>'image/png');
    return $data;
}

function crolord_social_image($url = '') {
    $logo = crolord_social_logo();
    return $logo['url'] ?: $url;
}

function crolord_has_social_provider() {
    return defined('WPSEO_VERSION') || defined('RANK_MATH_VERSION') || defined('AIOSEO_VERSION') || defined('SEOPRESS_VERSION') || defined('THE_SEO_FRAMEWORK_VERSION');
}

function crolord_social_metadata() {
    if (crolord_has_social_provider()) return;
    $name = wp_strip_all_tags(get_bloginfo('name'));
    $description = crolord_social_description();
    $post = crolord_share_post();
    $title = $post ? wp_strip_all_tags($post->post_title) : $name;
    $url = is_singular() ? get_permalink(get_queried_object_id()) : home_url('/');
    if (!is_singular() && !is_front_page() && !is_search() && !is_404()) {
        global $wp;
        $url = home_url(user_trailingslashit('/' . ltrim($wp->request ?? '', '/')));
    }
    $image = crolord_social_image();
    $logo = crolord_social_logo();
    $brand_image = $image === $logo['url'];
    $tags = array('og:type'=>$post && $post->post_type === 'post' ? 'article' : 'website', 'og:site_name'=>$name, 'og:title'=>$title, 'og:description'=>$description, 'og:url'=>$url, 'og:locale'=>get_locale(), 'og:image'=>$image, 'og:image:alt'=>$brand_image ? sprintf(__('%s 的站点标识', 'crolord'), $name) : $title);
    if ($brand_image) foreach (array('type','width','height') as $key) if (!empty($logo[$key])) $tags['og:image:' . $key] = $logo[$key];
    if (strpos($image, 'https://') === 0) $tags['og:image:secure_url'] = $image;
    printf("<meta name=\"description\" content=\"%s\">\n", esc_attr($description));
    if ($image) printf("<link rel=\"image_src\" href=\"%s\">\n", esc_url($image));
    foreach ($tags as $property => $value) printf("<meta property=\"%s\" content=\"%s\">\n", esc_attr($property), esc_attr($value));
    foreach (array('twitter:card'=>$brand_image?'summary':'summary_large_image', 'twitter:title'=>$title, 'twitter:description'=>$description, 'twitter:image'=>$image, 'twitter:image:alt'=>$tags['og:image:alt']) as $property => $value) printf("<meta name=\"%s\" content=\"%s\">\n", esc_attr($property), esc_attr($value));
}
add_action('wp_head', 'crolord_social_metadata', 5);

function crolord_article_title_parts($parts) {
    if (is_admin() || !is_singular('post')) return $parts;
    $post = get_post(get_queried_object_id());
    return $post ? array('title'=>fieldnotes_clean_text($post->post_title)) : $parts;
}
add_filter('document_title_parts', 'crolord_article_title_parts', 99);

foreach (array('wpseo_opengraph_image', 'wpseo_twitter_image', 'rank_math/opengraph/facebook/image', 'rank_math/opengraph/twitter/image') as $hook) add_filter($hook, 'crolord_social_image', 20);
foreach (array('wpseo_opengraph_desc', 'wpseo_twitter_description', 'rank_math/opengraph/facebook/og_description', 'rank_math/opengraph/twitter/twitter_description') as $hook) add_filter($hook, 'crolord_social_description', 20);

function crolord_migrate_theme_identity() {
    if (!current_user_can('edit_theme_options') || get_option('crolord_identity_210_done')) return;
    $current = get_option('theme_mods_crolord', array());
    $legacy = get_option('theme_mods_fieldnotes-journal', array());
    if (is_array($legacy) && is_array($current)) {
        if (empty($current['nav_menu_locations']) && !empty($legacy['nav_menu_locations'])) $current['nav_menu_locations'] = $legacy['nav_menu_locations'];
        update_option('theme_mods_crolord', array_replace($legacy, $current));
    }
    update_option('crolord_identity_210_done', 1, false);
}
add_action('after_switch_theme', 'crolord_migrate_theme_identity');
add_action('admin_init', 'crolord_migrate_theme_identity', 1);

function crolord_install_named_urls() {
    global $wp_rewrite;
    if (!current_user_can('manage_options') || wp_doing_ajax() || get_option('crolord_named_urls_210_done') || !is_object($wp_rewrite)) return;
    $lock = (int) get_option('crolord_named_urls_210_lock');
    if ($lock && $lock < time()) delete_option('crolord_named_urls_210_lock');
    if (!add_option('crolord_named_urls_210_lock', time() + 90, '', false)) return;
    try {
        $registry = array('about'=>'about', 'archive'=>'markets', 'map'=>'wayfarer', 'categories'=>'boughs', 'faves'=>'keepsakes', 'chatgpt'=>'echoes');
        $pages = array();
        foreach ($registry as $section => $slug) {
            $page = fieldnotes_section_page($section);
            if ($page) $pages[$page->ID] = array('slug'=>$slug, 'old_slug'=>$page->post_name, 'old_url'=>get_permalink($page));
        }
        foreach (array('cities') as $section) {
            $page = fieldnotes_room_page($section);
            if ($page) $pages[$page->ID] = array('slug'=>$section, 'old_slug'=>$page->post_name, 'old_url'=>get_permalink($page));
        }
        if (!get_option('crolord_named_urls_210_backup')) {
            if (!add_option('crolord_named_urls_210_backup', array('structure'=>get_option('permalink_structure'), 'pages'=>$pages), '', false)) return;
        }
        foreach ($pages as $id => $entry) {
            if ($entry['old_slug'] === $entry['slug']) continue;
            $result = wp_update_post(array('ID'=>$id, 'post_name'=>$entry['slug']), true);
            if (is_wp_error($result) || !$result) return;
            add_post_meta($id, '_wp_old_slug', $entry['old_slug']);
        }
        
        flush_rewrite_rules(true);
        update_option('crolord_named_urls_210_done', 1, false);
    } finally { delete_option('crolord_named_urls_210_lock'); }
}
add_action('admin_init', 'crolord_install_named_urls', 80);

function crolord_redirect_old_page_paths() {
    if (!is_404() || is_admin() || !in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', array('GET','HEAD'), true)) return;
    $backup = get_option('crolord_named_urls_210_backup', array());
    $requested = wp_parse_url(wp_unslash($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    foreach ($backup['pages'] ?? array() as $id => $entry) {
        $old = wp_parse_url($entry['old_url'], PHP_URL_PATH);
        if (wp_parse_url($entry['old_url'], PHP_URL_QUERY) || !$old || untrailingslashit($requested) !== untrailingslashit($old)) continue;
        if (get_post_status($id) !== 'publish') continue;
        $target = get_permalink($id);
        if (untrailingslashit(wp_parse_url($target, PHP_URL_PATH)) === untrailingslashit($old)) continue;
        wp_safe_redirect($target, 301, 'crolord');
        exit;
    }
}
add_action('template_redirect', 'crolord_redirect_old_page_paths', 8);

function crolord_original_portrait_id() {
    $id = crolord_branding_logo_id();
    return $id && get_theme_mod('crolord_use_bundled_portrait', false) ? $id : 0;
}

function crolord_original_portrait_url() {
    return get_template_directory_uri() . '/assets/branding/site-mark.svg';
}

function crolord_original_portrait_icon($tags) {
    if (!crolord_original_portrait_id()) return $tags;
    $transparent = array();
    foreach ($tags as $tag) {
        if (preg_match('~\brel\s*=\s*(["\'])(?:shortcut\s+)?icon\1~i', $tag)) continue;
        $transparent[] = $tag;
    }
    $transparent[] = '<link rel="icon" type="image/svg+xml" sizes="any" href="' . esc_url(crolord_original_portrait_url()) . '">';
    return $transparent;
}
add_filter('site_icon_meta_tags', 'crolord_original_portrait_icon', 30);

function crolord_sync_portrait_identity() {
    $id = crolord_branding_logo_id();
    if ($id && (int) get_option('site_icon') !== $id) update_option('site_icon', $id);
}
add_action('customize_save_after', 'crolord_sync_portrait_identity', 30);
