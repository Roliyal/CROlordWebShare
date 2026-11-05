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
    if (!is_string($src) || !preg_match('/^(?:fieldnotes-|fntm-|crolord-keepsakes-)/', $handle)) return $src;
    $bases = array(get_template_directory_uri() => get_template_directory(), plugins_url() => WP_PLUGIN_DIR);
    foreach ($bases as $url => $directory) {
        $prefix = trailingslashit($url);
        if (strpos($src, $prefix) !== 0) continue;
        $relative = wp_parse_url(substr($src, strlen($prefix)), PHP_URL_PATH);
        if (!is_string($relative) || strpos($relative, '..') !== false || !preg_match('/\.(?:css|js)$/i', $relative)) return $src;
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
function crolord_first_visit_page() {
    return crolord_first_visit_assets_enabled() && (is_front_page() || is_page_template(array(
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
function crolord_inline_map_style() {
    return crolord_request_value('inline-map-style', function () {
        if (!defined('FNTM_DIR') || !defined('FNTM_URL')) return array();
        $file = FNTM_DIR . 'assets/map.min.css';
        if (!is_readable($file) || !filesize($file) || filesize($file) > 49152) return array();
        $css = file_get_contents($file); $safe = is_string($css) && !preg_match('~</style|@import~i', $css);
        if ($safe) $css = preg_replace_callback('~url\s*\(\s*([^)]*)\)~i', function ($match) use (&$safe) {
            $reference = trim($match[1], " \t\n\r\0\x0B\"'");
            if ($reference === '#default#VML' || strpos($reference, 'data:image/') === 0) return $match[0];
            if (!preg_match('~^vendor/leaflet/images/(?:layers(?:-2x)?|marker-icon)\.png$~', $reference)) {
                $safe = false; return $match[0];
            }
            return 'url("' . esc_url(FNTM_URL . 'assets/' . $reference) . '")';
        }, $css);
        return $safe && is_string($css) ? array('href' => FNTM_URL . 'assets/map.min.css', 'css' => $css) : array();
    });
}
function crolord_first_paint_styles() {
    return crolord_request_value('first-paint-styles', function () {
        if (!crolord_first_visit_page()) return array();
        $styles = array();
        $bytes = 0;
        $base = is_front_page() ? 'home' : (crolord_section_styles_enabled() ? 'section' : 'core');
        $files = array('fieldnotes-style' => $base,
            'fieldnotes-fields' => 'fields', 'fieldnotes-collections' => 'collections',
            'fieldnotes-motion' => 'motion', 'fieldnotes-catalog' => 'catalog',
            'fieldnotes-market' => 'market', 'fieldnotes-keepsakes' => 'keepsakes');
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
        // The map's small stylesheet is on the critical path on a cold visit.
        // Rebase only its bundled Leaflet icons; unknown URL forms stay external.
        if (is_page_template('templates/page-map.php') && wp_style_is('fntm-front', 'enqueued')) {
            $map = crolord_inline_map_style();
            if ($map && $bytes + strlen($map['css']) <= 163840) $styles['fntm-front'] = $map;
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

function crolord_navigation_theme_asset($name, $type = 'css') {
    $relative = '/assets/' . $type . '/' . $name . '.min.' . $type;
    if (!is_file(get_template_directory() . $relative)) return '';
    $url = add_query_arg('ver', FIELDNOTES_VERSION, get_template_directory_uri() . $relative);
    return crolord_asset_file_version($url, 'fieldnotes-style');
}
function crolord_navigation_plugin_asset($plugin, $asset, $handle, $version = '') {
    // Start with exactly the same URL and version as the plugin's enqueue call.
    // An unversioned warm-up is a different HTTP-cache key from the real asset.
    if ($plugin === 'crolord-comment-tools' && defined('FCT_URL') && defined('FCT_VERSION')) {
        $url = FCT_URL . $asset; $version = $version ?: FCT_VERSION;
    } elseif ($plugin === 'crolord-map' && defined('FNTM_URL') && defined('FNTM_VERSION')) {
        $url = FNTM_URL . $asset; $version = $version ?: FNTM_VERSION;
    } elseif ($plugin === 'crolord-keepsakes' && defined('CROLORD_KEEPSAKES_VERSION')) {
        $url = plugins_url($asset, WP_PLUGIN_DIR . '/crolord-keepsakes/crolord-keepsakes.php');
        $version = $version ?: CROLORD_KEEPSAKES_VERSION;
    } else return '';
    return crolord_asset_file_version(add_query_arg('ver', $version, $url), $handle);
}
function crolord_navigation_manifest() {
    $urls = array(home_url('/'));
    $labels = array(__('首页', 'crolord'));
    foreach (array('about', 'archive', 'map', 'categories', 'faves') as $section) {
        $urls[] = fieldnotes_section_url($section);
        $labels[] = fieldnotes_section_label($section);
    }
    if (function_exists('crolord_profile_enabled') && crolord_profile_enabled()) {
        $args = array('crolord_profile' => '1', '_wpnonce' => wp_create_nonce('crolord_profile'));
        foreach ($urls as &$url) $url = add_query_arg($args, $url);
        unset($url);
    }
    $inline_columns = crolord_first_visit_assets_enabled();
    $destinations = array(
        array(array('home', 'fields'), array(), array(), array()),
        array(array('core', 'motion', 'fields'), array(), array('motion'), array()),
        array(array('core', 'collections', 'market', 'fields'), array(array('crolord-comment-tools', 'assets/comment-tools.min.css', 'fieldnotes-comment-tools')), array('indicators', 'market'), array(array('crolord-comment-tools', 'assets/comment-tools.min.js', 'fieldnotes-comment-tools'))),
        array(array('core', 'fields'), array(array('crolord-map', 'assets/map.min.css', 'fntm-front')), array(), array(
            array('crolord-map', 'assets/vendor/leaflet/leaflet.js', 'fntm-leaflet', '1.9.4'),
            array('crolord-map', 'assets/vendor/markercluster/leaflet.markercluster.js', 'fntm-cluster', '1.5.3'),
            array('crolord-map', 'assets/world-atlas.min.js', 'fntm-atlas'),
            array('crolord-map', 'assets/map.min.js', 'fntm-front'))),
        array(array('core', 'collections', 'catalog', 'fields'), array(), array('motion'), array()),
        array(array('core', 'collections', 'keepsakes', 'fields'), array(array('crolord-keepsakes', 'assets/flow.min.css', 'crolord-keepsakes-flow')), array(), array(array('crolord-keepsakes', 'assets/keepsakes.min.js', 'fieldnotes-keepsakes'))),
    );
    if ($inline_columns) {
        foreach ($destinations as &$destination) $destination[0] = array();
        if (crolord_inline_map_style()) $destinations[3][1] = array();
    }
    unset($destination);
    $styles_by_url = array(); $scripts_by_url = array();
    foreach ($destinations as $index => $destination) {
        $styles = array(); $scripts = array();
        foreach ($destination[0] as $name) {
            $styles[] = crolord_navigation_theme_asset($name);
        }
        foreach ($destination[1] as $asset) {
            $styles[] = call_user_func_array('crolord_navigation_plugin_asset', $asset);
        }
        foreach ($destination[2] as $name) $scripts[] = crolord_navigation_theme_asset($name, 'js');
        foreach ($destination[3] as $asset) $scripts[] = call_user_func_array('crolord_navigation_plugin_asset', $asset);
        $styles_by_url[$urls[$index]] = array_values(array_unique(array_filter($styles)));
        $scripts_by_url[$urls[$index]] = array_values(array_unique(array_filter($scripts)));
    }
    return array('urls' => $urls, 'labels' => $labels, 'stylesByUrl' => $styles_by_url, 'scriptsByUrl' => $scripts_by_url);
}
add_action('wp_enqueue_scripts', function () {
    if (is_customize_preview() || !wp_script_is('fieldnotes-main', 'enqueued')) return;
    wp_localize_script('fieldnotes-main', 'fieldnotesNavigation', crolord_navigation_manifest());
}, 125);

function crolord_mobile_menu_styles() {
    if (!is_front_page() || is_customize_preview() || !wp_script_is('fieldnotes-main', 'enqueued')) return;
    if (crolord_first_visit_assets_enabled()) return;
    $url = crolord_asset_file_version(get_template_directory_uri() . '/assets/css/core.min.css', 'fieldnotes-style');
    $source = '(function(){"use strict";var done=false,connection=navigator.connection||navigator.mozConnection||navigator.webkitConnection;if(connection&&(connection.saveData||/^(slow-)?2g$/.test(connection.effectiveType||"")))return;function warm(){if(done||document.visibilityState==="hidden"||typeof fetch!=="function")return;done=true;fetch(' . wp_json_encode($url) . ',{credentials:"omit",cache:"force-cache",priority:"low"}).catch(function(){});}document.addEventListener("click",function(event){var button=event.target.closest&&event.target.closest(".menu-toggle");if(button&&button.getAttribute("aria-expanded")==="true")warm();});document.addEventListener("toggle",function(event){var menu=event.target;if(menu.matches&&menu.matches(".crolord-mobile-nav")&&menu.open)warm();},true);}());';
    wp_add_inline_script('fieldnotes-main', $source);
}
add_action('wp_enqueue_scripts', 'crolord_mobile_menu_styles', 130);

add_filter('wp_speculation_rules_href_exclude_paths', function ($paths) {
    $path = wp_parse_url(fieldnotes_section_url('chatgpt'), PHP_URL_PATH);
    if (is_string($path) && $path !== '/') $paths[] = rtrim($path, '/') . '/*';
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
 
function crolord_home_hero_image() {
    $base=get_template_directory_uri().'/assets/photos/kyoto-rain';
    $image = array('src'=>$base.'.webp','srcset'=>$base.'-480.webp 480w, '.$base.'-768.webp 768w, '.$base.'-1024.webp 1024w, '.$base.'.webp 1536w','sizes'=>'(max-width: 780px) calc(100vw - 48px), (max-width: 1200px) 50vw, 600px');
    if (is_readable(get_template_directory() . '/assets/photos/kyoto-rain.avif')) {
        $image['avif'] = $base . '.avif';
        $image['avif_srcset'] = $base . '-480.avif 480w, ' . $base . '-768.avif 768w, ' . $base . '-1024.avif 1024w, ' . $base . '.avif 1536w';
    }
    return $image;
}
function crolord_preload_home_hero() {
    if(!is_front_page())return;
    $image=crolord_home_hero_image();
    printf('<link rel="preload" as="image"%s href="%s" imagesrcset="%s" imagesizes="%s" fetchpriority="high">'."\n",isset($image['avif']) ? ' type="image/avif"' : '',esc_url($image['avif'] ?? $image['src']),esc_attr($image['avif_srcset'] ?? $image['srcset']),esc_attr($image['sizes']));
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

function crolord_plain_app_page() {
    if (crolord_plain_conversation_page() || (function_exists('fieldnotes_market_board_request') && fieldnotes_market_board_request())) return true;
    if (!is_singular('page') || !is_page_template(array('templates/page-about.php', 'templates/page-categories.php', 'templates/page-faves.php', 'templates/page-map.php'))) return false;
    $post = get_queried_object();
    if (!$post instanceof WP_Post) return false;
    if (has_blocks($post->post_content)) return false;
    $content = preg_replace('~<!--.*?-->~s', '', (string) $post->post_content);
    $content = preg_replace('~</?p\s*>|<br\s*/?>~i', '', $content);
    return trim($content) === '';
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

function crolord_public_cache_dirty($urls = null) {
    if (!function_exists('wp_cache_clear_cache')) return;
    if (!isset($GLOBALS['crolord_public_cache_dirty'])) {
        $GLOBALS['crolord_public_cache_dirty'] = array('all' => false, 'urls' => array());
        add_action('shutdown', 'crolord_public_cache_flush', 5);
    }
    if ($urls === null) $GLOBALS['crolord_public_cache_dirty']['all'] = true;
    else foreach ((array) $urls as $url) {
        
        $home = wp_parse_url(home_url('/'));
        $parts = is_string($url) ? wp_parse_url($url) : false;
        if (!$parts || !empty($parts['query']) || !empty($parts['fragment']) || !empty($parts['user']) || !empty($parts['pass'])) continue;
        if (strtolower($parts['host'] ?? '') !== strtolower($home['host'] ?? '') || ($parts['scheme'] ?? '') !== ($home['scheme'] ?? '') || ($parts['port'] ?? null) !== ($home['port'] ?? null)) continue;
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
    else foreach (array_keys($pending['urls']) as $url) wpsc_delete_url_cache($url);
}
function crolord_public_cache_option($option) {
    
    if ($option === 'fntm_settings') { crolord_public_cache_sections(array('map')); return; }
    if ($option === 'crolord_keepsakes_settings') { crolord_public_cache_sections(array('faves')); return; }
    $visible = array('sidebars_widgets', 'active_plugins', 'blogname', 'blogdescription', 'show_on_front', 'page_on_front', 'page_for_posts');
    if (in_array($option, $visible, true) || $option === 'theme_mods_' . get_stylesheet() || strpos($option, 'widget_') === 0) crolord_public_cache_dirty();
}
foreach (array('added_option', 'updated_option', 'deleted_option') as $hook) add_action($hook, 'crolord_public_cache_option');
function crolord_public_cache_post($post_id, $post = null) {
    $post = $post instanceof WP_Post ? $post : get_post($post_id);
    if (!$post || wp_is_post_revision($post_id)) return;
    if ($post->post_type === 'fntm_place') crolord_public_cache_sections(array('map'));
    elseif ($post->post_type === 'journal_fave') crolord_public_cache_sections(array('faves'));
    elseif ($post->post_type === 'post' && $post->post_status === 'publish') crolord_public_cache_sections(array('about', 'map', 'categories'), true);
    elseif ($post->post_type === 'page' && $post->post_status === 'publish') crolord_public_cache_dirty();
    elseif ($post->post_type === 'attachment') crolord_public_cache_dirty();
}
add_action('save_post', 'crolord_public_cache_post', 100, 2);
add_action('before_delete_post', 'crolord_public_cache_post', 100, 2);
add_action('transition_post_status', function ($new, $old, $post) {
    if ($new !== $old && $old === 'publish' && $post->post_type === 'post') crolord_public_cache_sections(array('about', 'map', 'categories'), true);
    elseif ($new !== $old && $old === 'publish' && $post->post_type === 'page') crolord_public_cache_dirty();
}, 100, 3);
function crolord_public_cache_meta($meta_id, $post_id, $key) {
    $post = get_post($post_id);
    if (!$post || wp_is_post_revision($post_id)) return;
    if ($key === '_wp_page_template' || $key === '_wp_attachment_metadata' || $key === '_crolord_web_image') { crolord_public_cache_dirty(); return; }
    if ($key === '_thumbnail_id' || strpos($key, '_fntm_') === 0 || ($post->post_type === 'journal_fave' && strpos($key, '_fieldnotes_') === 0)) {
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
