<?php
if (!defined('ABSPATH')) exit;

final class Crolord_SEO_Core {
    const OPTION = 'crolord_seo_settings';
    const META = '_crolord_seo';

    public static function boot() {
        add_action('wp', array(__CLASS__, 'take_over'), 99);
        add_filter('pre_get_document_title', array(__CLASS__, 'title'), 99);
        add_action('wp_head', array(__CLASS__, 'head'), 2);
        add_filter('wp_robots', array(__CLASS__, 'robots'), 99);
        add_filter('get_site_icon_url', array(__CLASS__, 'icon'), 99, 3);
        add_filter('site_icon_meta_tags', array(__CLASS__, 'icon_tags'), 99);
        add_action('updated_option', array(__CLASS__, 'site_changed'), 100, 3);
    }

    public static function conflict() {
        foreach (array('WPSEO_VERSION','RANK_MATH_VERSION','AIOSEO_VERSION','SEOPRESS_VERSION','THE_SEO_FRAMEWORK_VERSION') as $constant) {
            if (defined($constant)) return true;
        }
        return false;
    }

    public static function defaults($include_sections = true) {
        $name = self::text(get_bloginfo('name'), 100);
        $roliyal = strtolower($name) === 'roliyal';
        $rows = $include_sections ? Crolord_SEO_Editorial::default_rows() : array();
        return array(
            'site_name'=>$name, 'alternate_name'=>'', 'person_name'=>$roliyal ? 'issac' : $name,
            'home_mode'=>'auto', 'home_description_auto'=>1, 'home_title'=>$roliyal ? 'Roliyal | 技术实践、城市漫步与日常记录' : $name,
            'description'=>$roliyal ? '在开源与云原生里实践，在光影与市场间观察。记录技术、旅行、投资与生活中的细微变化。' : self::text(get_bloginfo('description'), 300),
            'logo_id'=>0, 'icon_id'=>0, 'image_id'=>0, 'sections'=>$rows,
            'google_verification'=>'', 'bing_verification'=>'', 'baidu_verification'=>'',
            'indexnow_enabled'=>0, 'indexnow_key'=>'', 'baidu_token'=>'', 'baidu_http_consent'=>'',
            'google_credentials'=>'', 'google_property'=>home_url('/'), 'google_property_auto'=>1, 'modified'=>0,
        );
    }

    public static function settings() {
        $saved = (array) get_option(self::OPTION, array());
        $s = array_replace(self::defaults(!array_key_exists('sections', $saved)), $saved);
        if (!array_key_exists('home_description_auto', $saved)) $s['home_description_auto'] = $s['home_mode'] === 'auto' ? 1 : 0;
        $rows = array();
        foreach ((array) $s['sections'] as $row) {
            if (!is_array($row) || strtolower(trim($row['name'] ?? '')) === 'journal') continue;
            if (!isset($row['title_auto'])) $row['title_auto'] = empty($row['title']) ? 1 : 0;
            if (!isset($row['description_auto'])) $row['description_auto'] = 1;
            $rows[] = $row;
        }
        $s['sections'] = $rows;
        return $s;
    }

    public static function home_info($s) {
        $title = $s['home_title']; $description = $s['description'];
        $title_auto = ($s['home_mode'] ?? 'auto') === 'auto';
        $description_auto = array_key_exists('home_description_auto', $s) ? !empty($s['home_description_auto']) : $title_auto;
        if ($title_auto || $description_auto) {
            $tagline = self::text(get_bloginfo('description'), 300);
            $automatic_title = self::text(get_bloginfo('name'), 100) . ($tagline ? ' | ' . $tagline : '');
            $automatic_description = $tagline;
            $front = get_option('show_on_front') === 'page' ? get_post((int) get_option('page_on_front')) : null;
            if ($front && self::public_post($front)) {
                $meta = (array) get_post_meta($front->ID, self::META, true);
                $automatic_title = self::text($meta['title'] ?? '', 150) ?: $automatic_title;
                $automatic_description = self::text($meta['description'] ?? '', 500) ?: self::text($front->post_excerpt ?: strip_shortcodes($front->post_content), 160) ?: $automatic_description;
            }
            if ($title_auto) $title = $automatic_title;
            if ($description_auto) $description = $automatic_description;
        }
        return array('title'=>$title, 'description'=>$description);
    }

    public static function activate() {
        if (!get_option(self::OPTION)) {
            $settings = self::defaults();
            $settings['modified'] = time();
            add_option(self::OPTION, $settings, '', false);
        }
        Crolord_SEO_Discovery::purge();
    }

    public static function site_changed($name, $old, $new) {
        if (!in_array($name, array('blogname','blogdescription','show_on_front','page_on_front','blog_public','site_icon'), true) || $old === $new) return;
        Crolord_SEO_Discovery::purge();
        update_option('crolord_seo_home_modified', time(), false);
        Crolord_SEO_Discovery::enqueue(array(home_url('/')));
    }

    public static function text($value, $limit = 300) {
        if (!is_scalar($value)) return '';
        $value = html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('~</(?:p|div|li|h[1-6]|figure)>|<br\s*/?>~i', ' ', $value);
        $value = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($value)));
        return function_exists('mb_substr') ? mb_substr($value, 0, $limit) : implode('', array_slice(preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY) ?: array(), 0, $limit));
    }

    /** Only clean URLs on this WordPress site's origin; never admin, login or API URLs. */
    public static function local_url($value, $fragment = false) {
        if (!is_string($value) || preg_match('/[\x00-\x20\\\\]/', $value)) return '';
        $home = wp_parse_url(home_url('/'));
        if (substr($value, 0, 1) === '/' && substr($value, 0, 2) !== '//') $value = home_url($value);
        $url = wp_parse_url($value);
        if (!$url || !in_array($url['scheme'] ?? '', array('https','http'), true) ||
            strtolower($url['host'] ?? '') !== strtolower($home['host'] ?? '') ||
            ($url['scheme'] ?? '') !== ($home['scheme'] ?? '') || ($url['port'] ?? null) !== ($home['port'] ?? null) ||
            isset($url['user']) || isset($url['pass']) || isset($url['query'])) return '';
        $path = rawurldecode($url['path'] ?? '/');
        $base = rtrim($home['path'] ?? '', '/');
        if ($base && $path !== $base && strpos($path, $base . '/') !== 0) return '';
        if (preg_match('~(?:^|/)(?:wp-admin|wp-json|wp-login\.php|xmlrpc\.php|echoes)(?:/|$)|(?:^|/)\.{1,2}(?:/|$)|[\x00-\x20\\\\]~i', $path)) return '';
        $clean = preg_replace('/#.*$/', '', $value);
        if ($fragment && !empty($url['fragment'])) $clean .= '#' . rawurlencode(rawurldecode($url['fragment']));
        return esc_url_raw($clean);
    }

    public static function public_post($post) {
        $post = get_post($post);
        if (!$post || $post->post_status !== 'publish' || $post->post_password !== '' || !is_post_type_viewable($post->post_type) || in_array($post->post_type, array('attachment','journal_fave'), true)) return false;
        if (get_post_meta($post->ID, '_crolord_seo_noindex', true) === '1') return false;
        $template = get_post_meta($post->ID, '_wp_page_template', true);
        if ($post->post_name === 'echoes' || strpos((string) $template, 'chatgpt') !== false || strpos((string) $template, 'echoes') !== false) return false;
        foreach (get_post_ancestors($post) as $id) {
            $parent = get_post($id);
            if (!$parent || $parent->post_status !== 'publish' || $parent->post_password !== '' || $parent->post_name === 'echoes' || get_post_meta($id, '_crolord_seo_noindex', true) === '1') return false;
        }
        return (bool) apply_filters('crolord_seo_public_post', true, $post);
    }

    /** Reuse the theme's already primed section pages; arbitrary URLs keep the native resolver. */
    public static function post_id($value) {
        $url = self::local_url($value);
        if (!$url) return 0;
        if (function_exists('crolord_section_page_ids')) {
            foreach (crolord_section_page_ids() as $id) {
                $post = get_post($id);
                if ($post && untrailingslashit(get_permalink($post)) === untrailingslashit($url)) return (int) $id;
            }
        }
        return (int) url_to_postid($url);
    }

    public static function public_url($value) {
        if (!get_option('blog_public')) return '';
        $clean = self::local_url($value);
        if (!$clean) return '';
        if (untrailingslashit($clean) === untrailingslashit(home_url('/'))) {
            $front = (int) get_option('page_on_front');
            if (get_option('show_on_front') === 'page' && $front && !self::public_post($front)) return '';
            return home_url('/');
        }
        $id = self::post_id($clean);
        return $id && self::public_post($id) ? $clean : '';
    }

    public static function sections($settings = null) {
        $settings = $settings ?: self::settings();
        $out = array();
        foreach ((array) ($settings['sections'] ?? array()) as $row) {
            if (!is_array($row) || empty($row['name']) || empty($row['url']) || !self::public_url($row['url'])) continue;
            $row['url'] = self::local_url($row['url'], true);
            if ($row['url']) $out[] = $row;
        }
        return $out;
    }

    public static function take_over() {
        if (self::conflict() || is_admin() || is_feed()) return;
        foreach (array('crolord_social_metadata', array('Crolord_Publisher_Share_Metadata','render')) as $callback) {
            $priority = has_action('wp_head', $callback);
            if ($priority !== false) remove_action('wp_head', $callback, $priority);
        }
        remove_action('wp_head', 'rel_canonical');
    }

    public static function private_context() {
        if (!get_option('blog_public') || is_search() || is_404() || is_preview() || is_feed() || is_attachment() || is_author() || is_date()) return true;
        if (isset($_GET['kind']) && is_string($_GET['kind']) && wp_unslash($_GET['kind']) === 'life-style') return true;
        if (is_singular() && !self::public_post(get_queried_object_id())) return true;
        if (function_exists('fieldnotes_is_echoes_page') && fieldnotes_is_echoes_page()) return true;
        return false;
    }

    public static function robots($robots) {
        if (self::conflict()) return $robots;
        if (self::private_context()) {
            unset($robots['index']);
            $robots['noindex'] = true;
        } elseif (empty($robots['noindex'])) {
            $robots['max-image-preview'] = 'large';
        }
        return $robots;
    }

    public static function descriptor() {
        $s = self::settings();
        $home = home_url('/');
        $info = self::home_info($s);
        $out = array('title'=>$info['title'], 'description'=>$info['description'], 'url'=>$home, 'image'=>'', 'post'=>null);
        if (is_singular() && !is_front_page()) {
            $post = get_post(get_queried_object_id());
            $out['post'] = $post;
            $meta = (array) get_post_meta($post->ID, self::META, true);
            $out['title'] = $post->post_type === 'post' ? self::text($post->post_title, 150) : (self::text($meta['title'] ?? '', 150) ?: self::text($post->post_title, 130) . ' | ' . $s['site_name']);
            $out['description'] = self::text($meta['description'] ?? '', 500);
            $out['url'] = get_permalink($post);
            foreach (self::sections($s) as $row) {
                if (untrailingslashit(self::local_url($row['url'])) !== untrailingslashit($out['url'])) continue;
                $editorial = Crolord_SEO_Editorial::describe($row,$s);
                if ($editorial['title_auto'] || empty($meta['title'])) $out['title'] = $editorial['title'];
                if ($editorial['description_auto'] || !$out['description']) $out['description'] = $editorial['description'];
            }
            if (!$out['description'] && self::public_post($post)) {
                $out['description'] = self::text($post->post_excerpt ?: strip_shortcodes($post->post_content), 160);
            }
            $image_id = absint($meta['image_id'] ?? 0) ?: get_post_thumbnail_id($post);
            $out['image'] = $image_id ? wp_get_attachment_image_url($image_id, 'full') : '';
            if (!$out['image'] && self::public_post($post) && preg_match('~<img\b[^>]*\bsrc\s*=\s*([\'\"])(.*?)\1~is', (string) $post->post_content, $image)) {
                $candidate = html_entity_decode($image[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (preg_match('~^https?://~i', $candidate)) $out['image'] = esc_url_raw($candidate);
            }
        } elseif (!is_front_page() || (int) get_query_var('paged') > 1) {
            $out['url'] = get_pagenum_link(max(1, (int) get_query_var('paged')), false);
            $out['title'] = (is_home() ? '文章与日常记录' : self::text(get_the_archive_title(), 120)) . ' | ' . $s['site_name'];
            $out['description'] = self::text(get_the_archive_description(), 300) ?: $s['description'];
        }
        $page = max((int) get_query_var('paged'), (int) get_query_var('page'));
        if ($page > 1) {
            $out['title'] .= ' · 第 ' . $page . ' 页';
            if (is_singular()) $out['url'] = trailingslashit(get_permalink()) . user_trailingslashit($page, 'single_paged');
        }
        if (!$out['description']) $out['description'] = $s['description'];
        if (!$out['image']) $out['image'] = self::image($s, 'image_id');
        return $out;
    }

    public static function title($title) {
        if (self::conflict() || is_admin() || self::private_context()) return $title;
        return self::descriptor()['title'];
    }

    public static function image($s, $key = 'logo_id', $size = 512) {
        static $resolving = false;
        if ($resolving) return '';
        $resolving = true;
        try {
            $size = max(16, absint($size));
            if (function_exists('crolord_brand_image_url')) return crolord_brand_image_url($size);
            $id = function_exists('get_theme_mod') ? absint(get_theme_mod('custom_logo')) : 0;
            $id = $id ?: absint(get_option('site_icon'));
            return $id ? (wp_get_attachment_image_url($id, $size >= 512 ? 'full' : array($size, $size)) ?: '') : '';
        } finally { $resolving = false; }
    }

    public static function icon($url, $size = 512, $blog_id = 0) {
        if (self::conflict() || ($blog_id && $blog_id !== get_current_blog_id())) return $url;
        if (function_exists('crolord_brand_site_icon_url')) return crolord_brand_site_icon_url($url, $size, $blog_id);
        return self::image(self::settings(),'icon_id',$size) ?: $url;
    }

    public static function icon_tags($tags) {
        $s = self::settings();
        if (self::conflict()) return $tags;
        $url = get_site_icon_url(64) ?: self::image($s,'icon_id',64);
        if (!$url) return $tags;
        $touch = self::image($s,'icon_id',180) ?: $url;
        return array('<link rel="icon" href="' . esc_url($url) . '" sizes="any">', '<link rel="apple-touch-icon" href="' . esc_url($touch) . '">');
    }

    public static function head() {
        if (self::conflict() || is_admin() || is_feed()) return;
        $s = self::settings();
        echo "<!-- Crolord SEO " . CROLORD_SEO_VERSION . " -->\n";
        foreach (array('google-site-verification'=>'google_verification','msvalidate.01'=>'bing_verification','baidu-site-verification'=>'baidu_verification') as $name=>$key) {
            if ($s[$key] !== '') printf('<meta name="%s" content="%s">' . "\n", esc_attr($name), esc_attr($s[$key]));
        }
        // No protected post text, private image, URL or structured data goes into the head.
        if (self::private_context()) return;
        $d = self::descriptor();
        $logo_data = function_exists('crolord_social_logo') ? crolord_social_logo() : array('url'=>self::image($s));
        $logo = $logo_data['url'] ?? '';
        $share_image = $logo ?: $d['image'];
        $share_alt = $logo ? $s['site_name'] : $d['title'];
        printf('<meta name="description" content="%s">' . "\n", esc_attr($d['description']));
        printf('<link rel="canonical" href="%s">' . "\n", esc_url($d['url']));
        $tags = array('og:type'=>$d['post'] && $d['post']->post_type === 'post' ? 'article' : 'website', 'og:site_name'=>$s['site_name'], 'og:title'=>$d['title'], 'og:description'=>$d['description'], 'og:url'=>$d['url'], 'og:locale'=>get_locale());
        if ($share_image) {
            $tags['og:image'] = $share_image;
            $tags['og:image:alt'] = $share_alt;
            if (strpos($share_image, 'https://') === 0) $tags['og:image:secure_url'] = $share_image;
            if ($logo) foreach (array('type','width','height') as $key) if (!empty($logo_data[$key])) $tags['og:image:' . $key] = $logo_data[$key];
            printf('<link rel="image_src" href="%s">' . "\n", esc_url($share_image));
        }
        if ($d['post'] && $d['post']->post_type === 'post') {
            $tags['article:published_time'] = get_post_time('c', true, $d['post']);
            $tags['article:modified_time'] = get_post_modified_time('c', true, $d['post']);
        }
        foreach ($tags as $name=>$value) printf('<meta property="%s" content="%s">' . "\n", esc_attr($name), esc_attr($value));
        $twitter = array('twitter:card'=>!$logo && $share_image ? 'summary_large_image' : 'summary','twitter:title'=>$d['title'],'twitter:description'=>$d['description']);
        if ($share_image) { $twitter['twitter:image'] = $share_image; $twitter['twitter:image:alt'] = $share_alt; }
        foreach ($twitter as $name=>$value) printf('<meta name="%s" content="%s">' . "\n", esc_attr($name), esc_attr($value));
        echo '<script type="application/ld+json" id="crolord-seo-schema">' . wp_json_encode(self::schema($d, $s), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . "</script>\n";
    }

    public static function schema($d, $s) {
        $home = home_url('/');
        $person = array('@type'=>'Person','@id'=>$home . '#person','name'=>$s['person_name'],'url'=>$home);
        $logo_data = function_exists('crolord_social_logo') ? crolord_social_logo() : array('url'=>self::image($s));
        $logo = $logo_data['url'] ?? '';
        $identity = array('@type'=>'ImageObject','@id'=>$home . '#site-logo','url'=>$logo,'contentUrl'=>$logo,'caption'=>$s['site_name']);
        foreach (array('width','height') as $key) if (!empty($logo_data[$key])) $identity[$key] = (int) $logo_data[$key];
        if ($logo) $person['image'] = array('@id'=>$identity['@id']);
        $site = array('@type'=>'WebSite','@id'=>$home . '#website','url'=>$home,'name'=>$s['site_name'],'publisher'=>array('@id'=>$person['@id']),'inLanguage'=>get_bloginfo('language'));
        if ($logo) $site['image'] = array('@id'=>$identity['@id']);
        if ($s['alternate_name']) $site['alternateName'] = $s['alternate_name'];
        $page = array('@type'=>'WebPage','@id'=>$d['url'] . '#webpage','url'=>$d['url'],'name'=>$d['title'],'description'=>$d['description'],'isPartOf'=>array('@id'=>$site['@id']));
        if (is_front_page() && $logo) {
            $page['image'] = array('@id'=>$identity['@id']);
            $page['primaryImageOfPage'] = array('@id'=>$identity['@id']);
        } elseif ($d['image']) $page['primaryImageOfPage'] = array('@type'=>'ImageObject','url'=>$d['image']);
        $graph = array($person, $site, $page);
        if ($logo) $graph[] = $identity;
        if (is_front_page() && (int) get_query_var('paged') < 2) {
            foreach (self::sections($s) as $i=>$row) { $editorial=Crolord_SEO_Editorial::describe($row,$s); $graph[] = array('@type'=>'SiteNavigationElement','@id'=>$home . '#section-' . ($i+1), 'name'=>$row['name'],'description'=>$editorial['description'],'url'=>$row['url'],'isPartOf'=>array('@id'=>$site['@id'])); }
        } else {
            $crumb = array('@type'=>'BreadcrumbList','@id'=>$d['url'] . '#breadcrumb','itemListElement'=>array(
                array('@type'=>'ListItem','position'=>1,'name'=>$s['site_name'],'item'=>$home),
                array('@type'=>'ListItem','position'=>2,'name'=>$d['post'] ? self::text($d['post']->post_title, 130) : $d['title'],'item'=>$d['url']),
            ));
            $graph[] = $crumb;
        }
        if ($d['post'] && $d['post']->post_type === 'post') {
            $article = array('@type'=>'BlogPosting','@id'=>$d['url'] . '#article','headline'=>self::text($d['post']->post_title, 150),'description'=>$d['description'],'mainEntityOfPage'=>array('@id'=>$page['@id']),'datePublished'=>get_post_time('c', true, $d['post']),'dateModified'=>get_post_modified_time('c', true, $d['post']),'author'=>array('@id'=>$person['@id']),'publisher'=>array('@id'=>$person['@id']));
            if ($d['image']) $article['image'] = array($d['image']);
            $graph[] = $article;
        }
        return array('@context'=>'https://schema.org','@graph'=>$graph);
    }
}
