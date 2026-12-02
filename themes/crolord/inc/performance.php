<?php
 
if (!defined('ABSPATH')) exit;
function crolord_request_cache_reset() { $GLOBALS['crolord_request_cache'] = array(); }
foreach (array('clean_post_cache', 'added_post_meta', 'updated_post_meta', 'deleted_post_meta', 'switch_blog') as $hook) add_action($hook, 'crolord_request_cache_reset');
function crolord_request_value($key, $callback) {
    $key = get_current_blog_id() . ':' . get_locale() . ':' . $key;
    if (!isset($GLOBALS['crolord_request_cache'])) crolord_request_cache_reset();
    if (!array_key_exists($key, $GLOBALS['crolord_request_cache'])) $GLOBALS['crolord_request_cache'][$key] = call_user_func($callback);
    return $GLOBALS['crolord_request_cache'][$key];
}
 
function crolord_defer_scripts() {
    foreach (wp_scripts()->registered as $handle => $script) {
        if (strpos($handle, 'fieldnotes-') === 0 || strpos($handle, 'fntm-') === 0) wp_script_add_data($handle, 'strategy', 'defer');
    }
}
add_action('wp_enqueue_scripts', 'crolord_defer_scripts', 120);

function crolord_asset_file_version($src, $handle) {
    static $versions = null;
    if (!is_string($src) || !preg_match('/^(?:fieldnotes-|fntm-|crolord-keepsakes-)/', $handle)) return $src;
    $theme_url = get_template_directory_uri();
    $bases = array($theme_url => get_template_directory(), plugins_url() => WP_PLUGIN_DIR);
    foreach ($bases as $url => $directory) {
        $prefix = trailingslashit($url);
        if (strpos($src, $prefix) !== 0) continue;
        $relative = wp_parse_url(substr($src, strlen($prefix)), PHP_URL_PATH);
        if (!is_string($relative) || strpos($relative, '..') !== false || !preg_match('/\.(?:css|js)$/i', $relative)) return $src;
        if ($url === $theme_url) {
            if ($versions === null) {
                $manifest = __DIR__ . '/asset-versions.php';
                $versions = is_readable($manifest) ? (array) require $manifest : array();
            }
            if (isset($versions[$relative])) return add_query_arg('ver', $versions[$relative], $src);
        }
        $file = trailingslashit($directory) . $relative;
        $version = crolord_request_value('asset:' . $file, function () use ($file) { return is_file($file) ? filemtime($file) : false; });
        return $version ? add_query_arg('ver', (string) $version, $src) : $src;
    }
    return $src;
}
add_filter('style_loader_src', 'crolord_asset_file_version', 20, 2);
add_filter('script_loader_src', 'crolord_asset_file_version', 20, 2);

function crolord_first_visit_assets_enabled() {
    return !is_admin() && !is_customize_preview() && get_stylesheet() === get_template()
        && !(defined('CROLORD_FULL_STYLES') && CROLORD_FULL_STYLES);
}
function crolord_public_article($post = null) {
    $post = get_post($post);
    return $post instanceof WP_Post && $post->post_type === 'post'
        && $post->post_status === 'publish' && $post->post_password === '';
}
function crolord_article_prefetch_attribute($post = null) {
    return crolord_public_article($post) ? ' data-crolord-article="true"' : '';
}
function crolord_first_visit_page() {
    return crolord_first_visit_assets_enabled() && (is_front_page() || crolord_plain_conversation_page() || is_page_template(array(
        'templates/page-about.php', 'templates/page-archive.php', 'templates/page-map.php',
        'templates/page-categories.php', 'templates/page-faves.php',
    )));
}
function crolord_section_styles_enabled() {
    // Empty, theme-owned columns have no article/sidebar markup. Custom page
    // content, child themes and the full-style switch retain the complete sheet.
    return crolord_first_visit_assets_enabled()
        && !post_password_required()
        && is_page_template(array('templates/page-about.php', 'templates/page-archive.php',
            'templates/page-map.php', 'templates/page-categories.php', 'templates/page-faves.php'))
        && crolord_plain_app_page()
        && is_readable(get_template_directory() . '/assets/css/section.min.css');
}
function crolord_first_paint_styles() {
    return crolord_request_value('first-paint-styles', function () {
        if (!crolord_first_visit_assets_enabled() || (!is_front_page() && !crolord_plain_conversation_page())) return array();
        $styles = array();
        $bytes = 0;
        // Reading and section pages share external assets across navigations.
        $base = is_front_page() ? 'home' : 'conversation';
        $files = array('fieldnotes-style' => $base,
            'fieldnotes-fields' => 'fields', 'fieldnotes-collections' => 'collections',
            'fieldnotes-motion' => 'motion', 'fieldnotes-catalog' => 'catalog',
            'fieldnotes-market' => 'market', 'fieldnotes-keepsakes' => 'keepsakes',
            'fieldnotes-article-actions' => 'article-actions');
        foreach ($files as $handle => $name) {
            if (!wp_style_is($handle, 'enqueued')) continue;
            $relative = '/assets/css/' . $name . '.min.css';
            $file = get_template_directory() . $relative;
            if (!is_readable($file)) continue;
            $length = filesize($file);
            if (!$length || $bytes + $length > 163840) continue;
            $css = file_get_contents($file);
            if (!is_string($css) || preg_match('~</style|@import~i', $css)) continue;
            // Only self-contained sheets: never change the base URL of a relative asset.
            preg_match_all('~url\s*\(\s*([^)]*)\)~i', $css, $references);
            foreach ($references[1] as $reference) {
                if (!preg_match('~^data:image/~i', trim($reference, " \t\n\r\0\x0B\"'"))) continue 2;
            }
            $styles[$handle] = array('href' => get_template_directory_uri() . $relative, 'css' => $css);
            $bytes += strlen($css);
        }
        return $styles;
    });
}
function crolord_first_paint_style_tag($html, $handle, $href, $media) {
    $styles = crolord_first_paint_styles();
    if (!isset($styles[$handle]) || strtok($href, '?') !== $styles[$handle]['href']) return $html;
    $registered = wp_styles()->registered[$handle] ?? null;
    if ($registered && (!empty($registered->extra['conditional']) || !empty($registered->extra['rtl']))) return $html;
    
    return '<style id="' . esc_attr($handle . '-css') . '" media="' . esc_attr($media ?: 'all') . '">' . $styles[$handle]['css'] . '</style>' . "\n";
}
add_filter('style_loader_tag', 'crolord_first_paint_style_tag', 30, 4);

function crolord_first_visit_script_tag($html, $handle, $src) {
    if ($handle !== 'fieldnotes-main' || !crolord_first_visit_page()
        || strtok($src, '?') !== get_template_directory_uri() . '/assets/js/site.min.js') return $html;
    $file = get_template_directory() . '/assets/js/site.min.js';
    if (!is_readable($file) || filesize($file) > 16384) return $html;
    $script = crolord_request_value('first-visit-script', function () use ($file) { return file_get_contents($file); });
    if (!is_string($script) || preg_match('~</script~i', $script)) return $html;
    // Replace only the standard external tag. WordPress may pass before/after
    // inline companions in the same HTML; preserve their bytes and order.
    // Custom loading/CSP/integrity attributes retain the original external tag.
    $inline = wp_get_inline_script_tag($script, array('id' => $handle . '-js'));
    if (!$inline) return $html;
    $attribute = '(?:\s+(?:id|src)=(?:"[^"]*"|\'[^\']*\')'
        . '|\s+type=(?:"(?:text|application)/javascript"|\'(?:text|application)/javascript\')'
        . '|\s+data-wp-strategy=(?:"defer"|\'defer\')|\s+defer(?:=(?:"defer"|\'defer\'))?)';
    $replaced = 0;
    $output = preg_replace_callback('~<script' . $attribute . '+\s*>\s*</script\s*>~i', function ($match) use ($handle, $src, $inline, &$replaced) {
        if (!preg_match('~\bid=(["\'])' . preg_quote($handle . '-js', '~') . '\1~', $match[0])
            || !preg_match('~\bsrc=(["\'])' . preg_quote(esc_url($src), '~') . '\1~', $match[0])) return $match[0];
        $replaced++; return $inline;
    }, $html);
    return $replaced === 1 && is_string($output) ? $output : $html;
}
add_filter('script_loader_tag', 'crolord_first_visit_script_tag', 30, 3);

function crolord_navigation_manifest() {
    $urls = array(home_url('/'));
    $labels = array(__('首页', 'crolord'));
    $render = array();
    foreach (array('about', 'archive', 'map', 'categories', 'faves') as $section) {
        $page = fieldnotes_section_page($section);
        if (!$page || $page->post_password !== '') continue;
        $url = get_permalink($page);
        $urls[] = $url;
        $labels[] = fieldnotes_section_label($section);
        if (in_array($section, array('about', 'map', 'categories'), true)
            && get_page_template_slug($page->ID) === 'templates/page-' . $section . '.php'
            && crolord_page_content_empty($page)) {
            $render[] = $url;
        }
    }
    if (function_exists('crolord_profile_enabled') && crolord_profile_enabled()) {
        $args = array('crolord_profile' => '1', '_wpnonce' => wp_create_nonce('crolord_profile'));
        foreach ($urls as &$url) $url = add_query_arg($args, $url);
        unset($url);
    }
    $assets = array();
    if (is_front_page() && crolord_first_visit_assets_enabled()) {
        foreach (array('section', 'fields') as $sheet) {
            $assets[] = crolord_asset_file_version(get_template_directory_uri() . '/assets/css/' . $sheet . '.min.css', 'fieldnotes-style');
        }
    }
    return array('urls' => $urls, 'labels' => $labels, 'assets' => $assets, 'render' => $render,
        'privatePage' => fieldnotes_is_echoes_page() || post_password_required());
}
add_action('wp_enqueue_scripts', function () {
    if (is_customize_preview() || !wp_script_is('fieldnotes-main', 'enqueued')) return;
    wp_localize_script('fieldnotes-main', 'fieldnotesNavigation', crolord_navigation_manifest());
}, 125);

add_filter('wp_speculation_rules_href_exclude_paths', function ($paths) {
    $path = wp_parse_url(fieldnotes_section_url('chatgpt'), PHP_URL_PATH);
    if (is_string($path) && $path !== '/') $paths[] = rtrim($path, '/') . '/*';
    if (!is_customize_preview()) {
        foreach (crolord_navigation_manifest()['urls'] as $url) {
            $path = wp_parse_url($url, PHP_URL_PATH);
            if (is_string($path) && $path !== '') $paths[] = $path;
        }
    }
    return $paths;
});
 
function fieldnotes_card_demo_image($post_id) {
    $url = fieldnotes_demo_image($post_id);
    return preg_replace('~/(kyoto-rain|coast-dawn|studio-notes|paris-rain)\.webp$~', '/$1-card.webp', $url);
}

function fieldnotes_demo_image_srcset($post_id) {
    $url = fieldnotes_demo_image($post_id);
    if (!preg_match('~/assets/photos/(kyoto-rain|coast-dawn|studio-notes|paris-rain)\.webp$~', $url, $match)) return '';
    $base = substr($url, 0, -5);
    $widths = array('kyoto-rain' => 1536, 'coast-dawn' => 1536, 'studio-notes' => 1536, 'paris-rain' => 1536);
    return $base . '-card.webp 520w, ' . $base . '-768.webp 768w, ' . $base . '-1024.webp 1024w, ' . $url . ' ' . $widths[$match[1]] . 'w';
}

function crolord_inline_asset_style($handle,$relative,$dependencies) {
    wp_register_style($handle,false,$dependencies,FIELDNOTES_VERSION);
    wp_enqueue_style($handle);
    $css=crolord_request_value('css:'.$relative,function()use($relative){return file_get_contents(get_template_directory().'/assets/css/'.$relative.'.min.css');});
    if(is_string($css))wp_add_inline_style($handle,$css);
}
add_action('wp_enqueue_scripts', static function () {
    if (is_page_template('templates/page-map.php') && shortcode_exists('fieldnotes_travel_map')
        && fieldnotes_wayfarer_trail_available()) {
        crolord_inline_asset_style('crolord-wayfarer-trail', 'wayfarer-trail', array('fieldnotes-style'));
    }
}, 60);
 
function crolord_home_hero_image() {
    $base=get_template_directory_uri().'/assets/photos/kyoto-rain';
    $image = array('src'=>$base.'.webp','srcset'=>$base.'-480.webp 480w, '.$base.'-768.webp 768w, '.$base.'-1024.webp 1024w, '.$base.'.webp 1536w','sizes'=>'(max-width: 780px) calc(100vw - 48px), (max-width: 1200px) 50vw, (min-width: 1600px) min(48vw, 880px), 600px');
    if (is_readable(get_template_directory() . '/assets/photos/kyoto-rain.avif')) {
        $image['avif'] = $base . '.avif';
        $image['avif_srcset'] = $base . '-480.avif 480w, ' . $base . '-768.avif 768w, ' . $base . '-1024.avif 1024w, ' . $base . '.avif 1536w';
    }
    return $image;
}

function crolord_bundled_photo_avif($url) {
    $directory = '/assets/photos/';
    $uri = get_template_directory_uri() . $directory;
    if (strpos($url, $uri) !== 0) return array();
    $file = substr($url, strlen($uri));
    if (!preg_match('/^(kyoto-rain|coast-dawn|paris-rain|studio-notes)\.webp$/D', $file, $match)) return array();
    $base = $match[1];
    $variants = array(480 => '-480', 768 => '-768', 1024 => '-1024', 1536 => '');
    $srcset = array();
    foreach ($variants as $width => $suffix) {
        $name = $base . $suffix . '.avif';
        if (!is_readable(get_template_directory() . $directory . $name)) return array();
        $srcset[] = $uri . $name . ' ' . $width . 'w';
    }
    return array('avif' => $uri . $base . '.avif', 'avif_srcset' => implode(', ', $srcset));
}

function crolord_home_travel_hero() {
    return crolord_request_value(__FUNCTION__, function () {
        $fallback = crolord_home_hero_image() + array(
            'width' => 1536,
            'height' => 1024,
            'alt' => __('雨后的京都街巷与远处的塔影', 'crolord'),
            'url' => '',
        );
        $posts = crolord_wayfarer_posts(1, true);
        if (!$posts) return $fallback;

        $post = $posts[0];
        $title = wp_strip_all_tags(get_the_title($post)) ?: fieldnotes_section_label('map');
        $hero = array(
            'url' => get_permalink($post) ?: '',
            'prefetch' => crolord_article_prefetch_attribute($post),
            'title' => $title,
            'alt' => $title,
            'sizes' => $fallback['sizes'],
        );
        $attachment = get_post_thumbnail_id($post);
        if ($attachment) {
            $source = wp_get_attachment_image_src($attachment, 'large');
            if ($source) {
                $alt = trim(wp_strip_all_tags(get_post_meta($attachment, '_wp_attachment_image_alt', true)));
                if ($alt !== '') $hero['alt'] = $alt;
                $image_id = crolord_web_image_id($attachment) ?: $attachment;
                return $hero + array(
                    'src' => $source[0],
                    'srcset' => wp_get_attachment_image_srcset($image_id, 'large'),
                    'width' => $source[1],
                    'height' => $source[2],
                );
            }
        }

        $source = fieldnotes_demo_image($post->ID);
        if ($source === $fallback['src']) return $hero + $fallback;
        return $hero + crolord_bundled_photo_avif($source) + array(
            'src' => $source,
            'srcset' => fieldnotes_demo_image_srcset($post->ID),
            'width' => 1536,
            'height' => 1024,
        );
    });
}

function crolord_preload_home_hero() {
    if (!is_front_page()) return;
    $image = crolord_home_travel_hero();
    $srcset = $image['avif_srcset'] ?? $image['srcset'];
    $responsive = $srcset ? ' imagesrcset="' . esc_attr($srcset) . '" imagesizes="' . esc_attr($image['sizes']) . '"' : '';
    printf('<link rel="preload" as="image"%s href="%s"%s fetchpriority="high">' . "\n",
        isset($image['avif']) ? ' type="image/avif"' : '', esc_url($image['avif'] ?? $image['src']), $responsive);
}
add_action('wp_head','crolord_preload_home_hero',1);

function crolord_plain_conversation_page() {
    if(!fieldnotes_is_echoes_page())return false;
    $post=get_queried_object();if(!$post instanceof WP_Post)return false;
    $content=preg_replace('~<!--.*?-->~s','',(string)$post->post_content);
    $content=preg_replace('~</?p\s*>|<br\s*/?>~i','',$content);
    return (bool)preg_match('/^(?:\s*\[fieldnotes_chatgpt\]\s*)+$/D',$content);
}

function crolord_section_page_ids() {
    return crolord_request_value(__FUNCTION__, function () {
        $context = get_stylesheet() . ':' . get_locale();
        $saved = get_option('crolord_section_page_ids', array());
        if (!is_array($saved) || ($saved['context'] ?? '') !== $context || (int) ($saved['until'] ?? 0) < time()) {
            $templates = array();
            foreach (array_keys(fieldnotes_section_labels()) as $section) $templates[] = 'templates/page-' . $section . '.php';
            $query = new WP_Query(array('post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => -1, 'no_found_rows' => true, 'orderby' => array('menu_order' => 'ASC', 'ID' => 'ASC'), 'update_post_term_cache' => false, 'meta_query' => array(array('key' => '_wp_page_template', 'value' => $templates, 'compare' => 'IN'))));
            $ids = array();
            foreach ($query->posts as $page) {
                $template = get_post_meta($page->ID, '_wp_page_template', true);
                foreach (array_keys(fieldnotes_section_labels()) as $section) if ($template === 'templates/page-' . $section . '.php' && !isset($ids[$section])) $ids[$section] = (int) $page->ID;
            }
            $saved = array('context' => $context, 'until' => time() + 300, 'ids' => $ids);
            update_option('crolord_section_page_ids', $saved, true);
        }
        $ids = isset($saved['ids']) && is_array($saved['ids']) ? array_map('absint', $saved['ids']) : array();
        if ($ids && function_exists('_prime_post_caches')) _prime_post_caches(array_values($ids), false, true);
        return $ids;
    });
}
function crolord_clear_section_page_ids($post_id = 0, $post = null) {
    if (($post instanceof WP_Post ? $post->post_type : get_post_type($post_id)) !== 'page') return;
    delete_option('crolord_section_page_ids');
    crolord_request_cache_reset();
}
add_action('clean_post_cache', 'crolord_clear_section_page_ids', 20, 2);
add_action('before_delete_post', 'crolord_clear_section_page_ids', 20, 2);
function crolord_clear_section_template_ids($meta_id, $post_id, $key) {
    if ($key === '_wp_page_template') crolord_clear_section_page_ids($post_id);
}
foreach (array('added_post_meta', 'updated_post_meta', 'deleted_post_meta') as $hook) add_action($hook, 'crolord_clear_section_template_ids', 20, 3);

add_action('admin_init', function () {
    if (!current_user_can('update_plugins') || get_option('crolord_license_retired_246')) return;
    wp_clear_scheduled_hook('crolord_license_refresh_v1');
    update_option('crolord_license_retired_246', 1, false);
}, 90);

function crolord_page_content_empty($post) {
    if (!$post instanceof WP_Post || has_blocks($post->post_content)) return false;
    $content = preg_replace('~<!--.*?-->~s', '', (string) $post->post_content);
    $content = preg_replace('~</?p\s*>|<br\s*/?>~i', '', $content);
    return trim($content) === '';
}
function crolord_plain_app_page() {
    if (crolord_plain_conversation_page() || (function_exists('fieldnotes_market_board_request') && fieldnotes_market_board_request())) return true;
    return is_singular('page')
        && is_page_template(array('templates/page-about.php', 'templates/page-categories.php', 'templates/page-faves.php', 'templates/page-map.php'))
        && crolord_page_content_empty(get_queried_object());
}

add_action('wp_enqueue_scripts', function () {
    if (crolord_plain_app_page()) {
        wp_dequeue_style('wp-block-library'); wp_dequeue_style('wp-block-library-theme'); wp_dequeue_style('global-styles'); wp_dequeue_style('classic-theme-styles');

        wp_dequeue_style('wp-global-styles-placeholder');
        remove_action('wp_footer', 'wp_enqueue_global_styles', 1);
    }
}, 200);
 
function crolord_home_plain_blocks($blocks) {
    $allowed = array(
        'core/group' => array(),
        'core/heading' => array('level'),
        'core/search' => array('label', 'showLabel', 'placeholder', 'buttonText', 'buttonUseIcon', 'buttonPosition'),
        'core/latest-posts' => array('postsToShow', 'displayPostDate', 'displayAuthor', 'displayPostContent', 'excerptLength', 'order', 'orderBy', 'categories', 'selectedAuthor'),
        'core/latest-comments' => array('commentsToShow', 'displayAvatar', 'displayDate', 'displayExcerpt'),
    );
    foreach ($blocks as $block) {
        $name = $block['blockName'] ?? null;
        if ($name === null && trim($block['innerHTML'] ?? '') === '') continue;
        if (!isset($allowed[$name])) return false;
        foreach (array_keys($block['attrs'] ?? array()) as $attribute) if (!in_array($attribute, $allowed[$name], true)) return false;
        
        if (preg_match('/\bstyle\s*=|\bhas-[\w-]+|--wp--|\bis-layout-(?:grid|flex)/i', $block['innerHTML'] ?? '')) return false;
        if (!crolord_home_plain_blocks($block['innerBlocks'] ?? array())) return false;
    }
    return true;
}
function crolord_home_without_presets() {
    if (!is_front_page() || is_customize_preview() || get_stylesheet() !== get_template()) return false;
    if (defined('CROLORD_FULL_STYLES') && CROLORD_FULL_STYLES) return false;
    if (is_file(get_template_directory() . '/theme.json')) return false;
    // Custom CSS without WordPress preset references does not require the preset sheet.
    // Keep the full fallback for imports and rules that can depend on those variables/classes.
    if (preg_match('/@import|--wp--|\\bhas-[\\w-]+|\\bis-layout-[\\w-]+/i', wp_get_custom_css())) return false;
    if (!class_exists('WP_Theme_JSON_Resolver')) return false;
    $custom = WP_Theme_JSON_Resolver::get_user_data()->get_raw_data();
    if (!empty($custom['styles']) || !empty($custom['settings'])) return false;
    $sidebars = wp_get_sidebars_widgets();
    $widgets = get_option('widget_block', array());
    foreach ($sidebars['journal-sidebar'] ?? array() as $widget) {
        if (!preg_match('/^block-([0-9]+)$/D', $widget, $match)) return false;
        if (!isset($widgets[(int) $match[1]]['content'])) return false;
        if (!crolord_home_plain_blocks(parse_blocks($widgets[(int) $match[1]]['content']))) return false;
    }
    return (bool) apply_filters('crolord_home_without_presets', true);
}
 
add_action('wp_enqueue_scripts', function () {
    if (!crolord_home_without_presets()) return;
    wp_dequeue_style('global-styles');
    wp_dequeue_style('wp-global-styles-placeholder');
    remove_action('wp_footer', 'wp_enqueue_global_styles', 1);
}, 205);

remove_action('wp_head', 'print_emoji_detection_script', 7);
remove_action('wp_print_styles', 'print_emoji_styles');
remove_action('wp_enqueue_scripts', 'wp_enqueue_emoji_styles');

add_action('wp_enqueue_scripts', function () {
    wp_add_inline_style('fieldnotes-style', '@supports(content-visibility:auto){.post-list>.post-card{content-visibility:auto;contain-intrinsic-size:auto 212px}.faves-grid>.fave-card{content-visibility:auto;contain-intrinsic-size:auto 380px}@media(max-width:680px){.post-list>.post-card{contain-intrinsic-size:auto 170px}}}');
}, 210);

function crolord_bind_web_image($metadata, $attachment_id) {
    if (!is_array($metadata) || empty($metadata['file']) || empty($metadata['width']) || empty($metadata['height'])) return $metadata;
    if (!preg_match('/^crolord-web-([0-9]+)(?:-[0-9]+)?\.webp$/D', basename($metadata['file']), $match)) return $metadata;
    $original_id = (int) $match[1];
    if ($original_id === (int) $attachment_id || !current_user_can('edit_post', $original_id)) return $metadata;
    $original = get_post($original_id);
    if (!$original || $original->post_type !== 'attachment' || !in_array($original->post_mime_type, array('image/png', 'image/jpeg'), true) || get_post_mime_type($attachment_id) !== 'image/webp') return $metadata;
    $source = wp_get_attachment_metadata($original_id);
    if (!is_array($source) || empty($source['width']) || empty($source['height']) || abs($source['width'] / $source['height'] - $metadata['width'] / $metadata['height']) > .001) return $metadata;
    update_post_meta($original_id, '_crolord_web_image', (int) $attachment_id);
    crolord_request_cache_reset();
    return $metadata;
}
add_filter('wp_update_attachment_metadata', 'crolord_bind_web_image', 20, 2);
function crolord_web_image_id($attachment_id) {
    if (is_admin()) return 0;
    $attachment_id = (int) $attachment_id;
    return crolord_request_value('web-image:' . $attachment_id, function () use ($attachment_id) {
        $replacement = (int) get_post_meta($attachment_id, '_crolord_web_image', true);
        if (!$replacement || $replacement === $attachment_id) return 0;
        $post = get_post($replacement);
        if (!$post || $post->post_type !== 'attachment' || $post->post_status === 'trash' || $post->post_mime_type !== 'image/webp') return 0;
        $metadata = wp_get_attachment_metadata($replacement);
        if (!is_array($metadata) || empty($metadata['file']) || !preg_match('/^crolord-web-' . $attachment_id . '(?:-[0-9]+)?\.webp$/D', basename($metadata['file']))) return 0;
        return $replacement;
    });
}
add_filter('image_downsize', function ($image, $id, $size) {
    if ($image) return $image;
    $replacement = crolord_web_image_id($id);
    return $replacement ? image_downsize($replacement, $size) : $image;
}, 20, 3);
add_filter('wp_get_attachment_image_attributes', function ($attributes, $attachment, $size) {
    
    if (isset($attributes['class'], $attributes['sizes']) && strpos(' ' . $attributes['class'] . ' ', ' about-update-photo ') !== false) $attributes['sizes'] = preg_replace('/^auto\s*,\s*/i', '', $attributes['sizes']);
    $replacement = crolord_web_image_id($attachment->ID);
    if (!$replacement) return $attributes;
    $image = wp_get_attachment_image_src($replacement, $size);
    if (!$image) return $attributes;
    $attributes['src'] = $image[0];
    $srcset = wp_get_attachment_image_srcset($replacement, $size);
    if ($srcset) $attributes['srcset'] = $srcset;
    else unset($attributes['srcset']);
    return $attributes;
}, 20, 3);

function crolord_is_public_cache_url($url) {
    if (!is_string($url) || strpbrk($url, '?#') !== false) return false;
    $home = wp_parse_url(home_url('/'));
    $parts = wp_parse_url($url);
    return $parts && !isset($parts['user']) && !isset($parts['pass'])
        && !empty($parts['host'])
        && in_array($parts['scheme'] ?? '', array('http', 'https'), true)
        && strtolower($parts['host']) === strtolower($home['host'] ?? '')
        && $parts['scheme'] === ($home['scheme'] ?? '')
        && ($parts['port'] ?? null) === ($home['port'] ?? null);
}

function crolord_public_cache_warmup_enabled() {
    if (!defined('WP_CACHE') || !WP_CACHE || !function_exists('wpsc_delete_url_cache')) return false;
    if (!empty($GLOBALS['cache_enabled'])) return true;
    // A hostless CLI cron cannot serve HTML, even if the saved cache setting is enabled.
    $config = $GLOBALS['wp_cache_config_file'] ?? '';
    return wp_doing_cron() && function_exists('wp_cache_is_enabled')
        && $config !== '' && is_readable($config)
        && !get_option('gzipcompression') && wp_cache_is_enabled();
}

function crolord_schedule_public_cache_warmup() {
    if (!crolord_public_cache_warmup_enabled() || wp_next_scheduled('crolord_warm_public_cache')) return;
    wp_schedule_single_event(time(), 'crolord_warm_public_cache');
}
add_action('wp_cache_cleared', 'crolord_schedule_public_cache_warmup');
add_action('wp_cache_gc', 'crolord_schedule_public_cache_warmup', 20);

function crolord_warm_public_cache() {
    if (!crolord_public_cache_warmup_enabled()) return;
    $urls = array(home_url('/'));
    foreach (array('about', 'archive', 'map', 'categories', 'faves') as $section) {
        $page = fieldnotes_section_page($section);
        if ($page && $page->post_password === '') $urls[] = get_permalink($page);
    }
    $result = array('time' => time(), 'responses' => array());
    foreach (array_unique(array_filter($urls, 'crolord_is_public_cache_url')) as $url) {
        $response = wp_safe_remote_get($url, array(
            'timeout' => 4,
            'redirection' => 0,
            'headers' => array('Accept-Encoding' => 'gzip'),
        ));
        $path = wp_parse_url($url, PHP_URL_PATH) ?: '/';
        $result['responses'][$path] = is_wp_error($response)
            ? $response->get_error_code()
            : (int) wp_remote_retrieve_response_code($response);
    }
    update_option('crolord_public_cache_warmup_result', $result, false);
}
add_action('crolord_warm_public_cache', 'crolord_warm_public_cache');

add_filter('debug_information', function ($info) {
    if (!current_user_can('manage_options') || !function_exists('wpsc_delete_url_cache')) return $info;
    $next = wp_next_scheduled('crolord_warm_public_cache');
    $last = get_option('crolord_public_cache_warmup_result', array());
    $fields = array(
        'next' => array('label' => '下次预热', 'value' => $next ? wp_date('Y-m-d H:i:s T', $next) : '等待缓存失效'),
        'last' => array('label' => '上次预热', 'value' => !empty($last['time']) ? wp_date('Y-m-d H:i:s T', $last['time']) : '尚未运行'),
    );
    if (!empty($last['responses'])) {
        $fields['responses'] = array('label' => '公开页面响应', 'value' => $last['responses']);
    }
    $info['crolord-public-cache'] = array('label' => 'Crolord 页面缓存', 'private' => true, 'fields' => $fields);
    return $info;
});

function crolord_public_cache_dirty($urls = null) {
    if (!function_exists('wp_cache_clear_cache')) return;
    if (!isset($GLOBALS['crolord_public_cache_dirty'])) {
        $GLOBALS['crolord_public_cache_dirty'] = array('all' => false, 'urls' => array());
        add_action('shutdown', 'crolord_public_cache_flush', 5);
    }
    if ($urls === null) $GLOBALS['crolord_public_cache_dirty']['all'] = true;
    else foreach ((array) $urls as $url) {
        
        if (!crolord_is_public_cache_url($url)) continue;
        $GLOBALS['crolord_public_cache_dirty']['urls'][$url] = true;
    }
}
function crolord_public_cache_sections($sections, $home = false) {
    $urls = $home ? array(home_url('/')) : array();
    foreach ($sections as $section) $urls[] = fieldnotes_section_url($section);
    crolord_public_cache_dirty($urls);
}
function crolord_public_cache_flush() {
    if (empty($GLOBALS['crolord_public_cache_dirty']) || !function_exists('wp_cache_clear_cache')) return;
    $pending = $GLOBALS['crolord_public_cache_dirty'];
    unset($GLOBALS['crolord_public_cache_dirty']);
    if ($pending['all'] || !function_exists('wpsc_delete_url_cache')) wp_cache_clear_cache(is_multisite() ? get_current_blog_id() : 0);
    elseif ($pending['urls']) {
        foreach (array_keys($pending['urls']) as $url) wpsc_delete_url_cache($url);
        crolord_schedule_public_cache_warmup();
    }
}
function crolord_public_cache_option($option) {
    
    if ($option === 'fntm_settings') { crolord_public_cache_sections(array('map')); return; }
    if ($option === 'crolord_keepsakes_settings') { crolord_public_cache_sections(array('faves')); return; }
    $visible = array('sidebars_widgets', 'active_plugins', 'blogname', 'blogdescription', 'show_on_front', 'page_on_front', 'page_for_posts', 'crolord_market_journal_footer');
    if (in_array($option, $visible, true) || $option === 'theme_mods_' . get_stylesheet() || strpos($option, 'widget_') === 0) crolord_public_cache_dirty();
}
foreach (array('added_option', 'updated_option', 'deleted_option') as $hook) add_action($hook, 'crolord_public_cache_option');
function crolord_public_cache_post($post_id, $post = null) {
    $post = $post instanceof WP_Post ? $post : get_post($post_id);
    if (!$post || wp_is_post_revision($post_id)) return;
    if ($post->post_type === 'fntm_place') crolord_public_cache_sections(array('map'));
    elseif ($post->post_type === 'journal_fave') crolord_public_cache_sections(array('faves'));
    elseif ($post->post_type === 'post' && $post->post_status === 'publish') {
        $sections = array('about', 'map', 'categories');
        $markets = fieldnotes_boughs_term('investing');
        if ($markets && has_category($markets->term_id, $post)) $sections[] = 'archive';
        crolord_public_cache_sections($sections, true);
    }
    elseif ($post->post_type === 'page' && $post->post_status === 'publish') crolord_public_cache_dirty();
    elseif ($post->post_type === 'attachment') crolord_public_cache_dirty();
}
add_action('save_post', 'crolord_public_cache_post', 100, 2);
add_action('before_delete_post', 'crolord_public_cache_post', 100, 2);
add_action('transition_post_status', function ($new, $old, $post) {
    if ($new !== $old && $old === 'publish' && $post->post_type === 'post') crolord_public_cache_sections(array('about', 'map', 'categories', 'archive'), true);
    elseif ($new !== $old && $old === 'publish' && $post->post_type === 'page') crolord_public_cache_dirty();
}, 100, 3);
function crolord_public_cache_meta($meta_id, $post_id, $key) {
    $post = get_post($post_id);
    if (!$post || wp_is_post_revision($post_id)) return;
    if ($key === '_wp_page_template' || $key === '_wp_attachment_metadata' || $key === '_crolord_web_image') { crolord_public_cache_dirty(); return; }
    if (in_array($key, array('_thumbnail_id', '_fn_boughs_170_image'), true) || strpos($key, '_fntm_') === 0 || ($post->post_type === 'journal_fave' && strpos($key, '_fieldnotes_') === 0)) {
        crolord_public_cache_post($post_id, $post);
        if ($post->post_status === 'publish') crolord_public_cache_dirty(array(get_permalink($post_id)));
    }
}
foreach (array('added_post_meta', 'updated_post_meta', 'deleted_post_meta') as $hook) add_action($hook, 'crolord_public_cache_meta', 100, 3);
function crolord_public_cache_term($term_id, $tt_id, $taxonomy) {
    if (in_array($taxonomy, array('category', 'post_tag', 'fave_kind'), true)) crolord_public_cache_dirty();
}
foreach (array('created_term', 'edited_term', 'delete_term') as $hook) add_action($hook, 'crolord_public_cache_term', 100, 3);
foreach (array('upgrader_process_complete', 'switch_theme') as $hook) add_action($hook, 'crolord_public_cache_dirty', 100, 0);

add_action('admin_bar_menu', function ($bar) {
    if (!current_user_can('manage_options') || is_admin()) return;
    $bar->add_node(array('id' => 'crolord-performance', 'title' => '页面性能', 'href' => add_query_arg(array('crolord_profile' => '1', '_wpnonce' => wp_create_nonce('crolord_profile')), home_url('/'))));
}, 999);

if (isset($_GET['crolord_profile']) && $_GET['crolord_profile'] === '1') require_once __DIR__ . '/diagnostics.php';
