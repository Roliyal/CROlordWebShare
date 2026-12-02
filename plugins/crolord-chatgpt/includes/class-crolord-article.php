<?php
if (!defined('ABSPATH')) exit;
require_once __DIR__ . '/class-crolord-stock-data.php';
require_once __DIR__ . '/class-crolord-stock-trade.php';

final class Crolord_Article {
    const PREVIEW = 'echoes_draft';
    const STOCK_REVISION = 'echoes_stock_revision';
    const MARKER = '<!-- roliyal-article -->';
    const SECTIONS = array('market-analyst' => 'investing', 'life-writer' => 'cities');
    private const LEGACY_PRACTICE_SKILL = 'technical-architect';

    public static function managed($post) {
        return $post instanceof WP_Post && $post->post_type === 'post' && strpos($post->post_content, self::MARKER) !== false;
    }

    public static function responsive_images($content) {
        $post = get_queried_object();
        if (!is_singular('post') || !self::managed($post) || (int) get_the_ID() !== (int) $post->ID
            || strpos($content, '<img') === false || !class_exists('WP_HTML_Tag_Processor')) return $content;
        $upload = wp_get_upload_dir();
        $base = trailingslashit(set_url_scheme($upload['baseurl'], 'https'));
        $tags = new WP_HTML_Tag_Processor($content);
        while ($tags->next_tag(array('tag_name' => 'IMG'))) {
            $src = $tags->get_attribute('src');
            if (!is_string($src) || strpos(set_url_scheme($src, 'https'), $base) !== 0) continue;
            $classes = (string) $tags->get_attribute('class');
            if (preg_match('/(?:^|\s)wp-image-\d+(?:\s|$)/', $classes)) continue;
            $id = attachment_url_to_postid($src);
            if ($id && wp_attachment_is_image($id)) $tags->add_class('wp-image-' . $id);
        }
        return $tags->get_updated_html();
    }

    public static function references() {
        $theme = wp_get_theme();
        $key = 'rol_article_ref_' . md5(FIELDNOTES_CHATGPT_VERSION . '|' . $theme->get_stylesheet() . '|' . $theme->get('Version') . '|' . get_lastpostmodified('gmt', 'post'));
        $cached = get_transient($key);
        if (is_array($cached)) return $cached;
        $references = array('theme' => array('name' => $theme->get('Name'), 'version' => $theme->get('Version')));
        $collections = array(
            'wayfarer' => array('cities', 'demo-travel-kyoto'),
            'markets' => array('investing', 'luxshare-sold-into-strength'),
        );
        foreach ($collections as $name => $collection) {
            list($category, $slug) = $collection;
            $term = function_exists('fieldnotes_boughs_term') ? fieldnotes_boughs_term($category) : null;
            $query = array('has_password' => false, 'numberposts' => 2, 'post_status' => 'publish');
            $query += $term ? array('category' => (int) $term->term_id) : array('category_name' => $category);
            $posts = get_posts($query);
            $reference = $slug ? get_page_by_path($slug, OBJECT, 'post') : null;
            if ($reference && $name === 'markets') {
                $posts = array_merge(array($reference), array_filter($posts, function ($post) use ($reference) {
                    return $post->ID !== $reference->ID;
                }));
            } elseif ($reference && !in_array($reference->ID, wp_list_pluck($posts, 'ID'), true)) {
                $posts[] = $reference;
            }
            foreach ($posts as $post) {
                if ($post->post_status !== 'publish' || $post->post_password !== '') continue;
                $content = preg_replace('~<(style|script|template|svg|pre)\b[^>]*>.*?</\1>~is', '', $post->post_content);
                preg_match_all('~<h[23]\b[^>]*>(.*?)</h[23]>~is', $content, $headings);
                $paragraph = preg_match('~<p\b[^>]*>(.*?)</p>~is', $content, $match) ? $match[1] : ($post->post_excerpt ?: strip_shortcodes($content));
                $item = array(
                    'id' => (int) $post->ID, 'title' => wp_strip_all_tags($post->post_title), 'url' => get_permalink($post),
                    'category_id' => $term ? (int) $term->term_id : null,
                    'opening' => wp_html_excerpt(wp_strip_all_tags($paragraph), 180, '…'),
                    'headings' => array_map('wp_strip_all_tags', array_slice($headings[1], 0, 5)),
                );
                if ($name === 'markets' && $reference && $post->ID === $reference->ID) {
                    preg_match_all('~<h2\b[^>]*>(.*?)</h2>\s*<ul\b[^>]*>(.*?)</ul>~is', $content, $sections, PREG_SET_ORDER);
                    $item['style_example'] = array();
                    foreach (array_slice($sections, 0, 4) as $section) {
                        $item['style_example'][wp_strip_all_tags($section[1])] = wp_html_excerpt(wp_strip_all_tags($section[2]), 130, '…');
                    }
                }
                $references[$name][] = $item;
            }
        }
        set_transient($key, $references, HOUR_IN_SECONDS);
        return $references;
    }

    public static function quote($message) {
        if (!function_exists('fieldnotes_market_symbol') || !function_exists('fieldnotes_market_quote')) return null;
        if (!preg_match('/行情|收盘|盘中|盘后|股价|龙虎榜|持仓|最新|即时|quote/iu', $message)) return null;
        if (preg_match('/历史|回溯|\d{4}\s*[-年\/.]\s*\d{1,2}\s*[-月\/.]\s*\d{1,2}|\d{1,2}\s*月\s*\d{1,2}\s*[日号]/u', $message)) return null;
        if (preg_match_all('/(?<![a-z0-9])(?:SH|SZ|BJ)?[.\:]?\d{6}(?:\.(?:SH|SZ|BJ))?(?![a-z0-9])/i', $message, $matches) !== 1) return null;
        $symbol = fieldnotes_market_symbol($matches[0][0]);
        if (is_wp_error($symbol)) return null;
        $quote = fieldnotes_market_quote($symbol);
        return is_wp_error($quote) ? null : $quote;
    }

    public static function writing_context($messages, $author, $article_skill = '', $draft = null) {
        $user = array_reverse(array_column(array_filter($messages, function ($item) {
            return $item['role'] === 'user';
        }), 'content'));
        $current = $user[0] ?? '';
        $context = array('places' => array());
        if ($article_skill !== '') {
            if ($article_skill === 'life-writer') $context['places'] = self::matching_places($current);
            if ($article_skill === 'market-analyst') {
                $symbol = self::stock_symbol($current);
                $context['market'] = $symbol ? self::market_records($symbol, $author, $current, true)
                    : array('trade_error' => '请核对股票名称，或填写六位股票代码后重试。');
            }
            return $context;
        }
        if (preg_match('/足迹|旅行|游记|沿途|wayfarer|相关地点|定位|这篇|续写/iu', $current)) {
            $context['places'] = self::matching_places(implode("\n", array_slice($user, 0, 4)));
        }
        $stock_request = '/拿捏|股票|持仓|加仓|减仓|清仓|卖出|离场|买入|复盘|markets|手记/iu';
        $date_revision = preg_match('/(?:修正|校正|更新|刷新).{0,14}(?:日期|截止日|行情)|买入日期|行情日期/u', $current);
        if ($draft && ($date_revision || preg_match('/这篇|正文|草稿|加仓|卖出|清仓|减仓|离场/u', $current))) {
            $stock = self::layout($draft['post']->post_content)['symbol'] ?? '';
            $symbol = function_exists('fieldnotes_market_symbol') ? fieldnotes_market_symbol($stock) : null;
            if (is_array($symbol)) {
                $material = implode("\n", array_reverse(array_slice($user, 0, 4)));
                $context['market'] = self::market_records($symbol, $author, $material, true, $draft, $current);
                return $context;
            }
        }
        if (preg_match($stock_request, $current) || $date_revision || preg_match('/这篇/u', $current)) {
            $article = $date_revision || preg_match('/拿捏|持仓|复盘|手记|草稿|正文|这篇/u', $current);
            foreach (array_slice($user, 0, 4) as $message) {
                if (!preg_match($stock_request, $message)) continue;
                $symbol = self::stock_symbol($message);
                if ($symbol) {
                    $context['market'] = self::market_records($symbol, $author, $message, (bool) $article, null, $current);
                    break;
                }
            }
        }
        return $context;
    }

    private static function stock_symbol($message) {
        if (!function_exists('fieldnotes_market_symbol')) return null;
        if (preg_match('/^股票：([^\r\n]+)$/mu', $message, $field)) $message = '股票：' . trim($field[1]) . "\n";
        preg_match_all('/(?<![a-z0-9])(?:(?:SH|SZ|BJ)[:.]?)?\d{6}(?:\.(?:SH|SZ|BJ))?(?![a-z0-9])/i', $message, $matches);
        $symbols = array();
        foreach (array_unique($matches[0]) as $match) {
            $symbol = fieldnotes_market_symbol($match);
            if (!is_wp_error($symbol)) $symbols[$symbol['canonical']] = $symbol;
        }
        if ($symbols) return count($symbols) === 1 ? reset($symbols) : null;
        if (!function_exists('fieldnotes_market_search')) return null;
        $name = '[ \t]*(?<name>(?:\*?ST)?\p{Han}{2,8}?)(?=[ \t]*(?:的?(?:股票|持仓|手记|股价|行情|走势|复盘)|[，。；,\n]))';
        if (!preg_match('/(?:写(?:一篇)?|整理(?:一篇)?|给我|复盘|买入|股票[：:])' . $name . '/iu', $message, $match)
            && !preg_match('/^' . $name . '/imu', $message, $match)) return null;
        $items = fieldnotes_market_search($match['name']);
        if (!is_array($items)) return null;
        foreach ($items as $item) {
            if (strcasecmp($item['name'] ?? '', $match['name']) !== 0) continue;
            $symbol = fieldnotes_market_symbol($item['symbol'] ?? '');
            if (!is_wp_error($symbol)) $symbols[$symbol['canonical']] = $symbol;
        }
        return count($symbols) === 1 ? reset($symbols) : null;
    }

    private static function market_records($symbol, $author, $message, $article, $draft = null, $latest = null) {
        $term = function_exists('fieldnotes_boughs_term') ? fieldnotes_boughs_term('investing') : null;
        $url = function_exists('fieldnotes_boughs_url') ? fieldnotes_boughs_url('investing') : home_url('/markets/');
        $data = array('symbol' => $symbol['canonical'], 'url' => add_query_arg(array('stock' => $symbol['canonical'], 'period' => 'day', 'adjust' => 'none'), $url),
            'notes_status' => $term ? 'empty' : 'unavailable', 'notes' => array(), 'bars' => array());
        if ($term && $author) {
            $notes = get_posts(array('post_type' => 'post', 'post_status' => 'publish', 'author' => (int) $author,
                'has_password' => false, 'numberposts' => 13, 'category' => (int) $term->term_id, 'orderby' => array('date' => 'DESC', 'ID' => 'DESC'),
                'meta_query' => array(
                    array('key' => '_fieldnotes_stock_code', 'value' => array($symbol['canonical'], $symbol['code']), 'compare' => 'IN'),
                    array('key' => '_fieldnotes_sample_key', 'compare' => 'NOT EXISTS'),
                )));
            foreach (array_reverse(array_slice($notes, 0, 12)) as $note) {
                if ($note->post_status !== 'publish' || $note->post_password !== '') continue;
                $data['notes'][] = array('id' => (int) $note->ID, 'title' => get_the_title($note), 'url' => get_permalink($note), 'published' => get_the_date('Y-m-d', $note),
                    'text' => wp_html_excerpt(wp_strip_all_tags(strip_shortcodes($note->post_content)), 950, '…'));
            }
            if ($data['notes']) $data['notes_status'] = count($notes) > 12 ? 'partial' : 'found';
        }
        $stamp = current_datetime();
        $now = $stamp->setTimezone(new DateTimeZone('Asia/Shanghai'));
        $article_datetime = $draft ? get_post_datetime($draft['post']) : $stamp;
        $dates = Crolord_Stock_Data::date_scope($message, $article_datetime ?: $stamp, $now);
        if ($article) {
            $material = $latest ?? $message;
            $trade = Crolord_Stock_Trade::material($material, $stamp, $dates['entry']);
            $is_add = ($trade['operation'] ?? '') === 'add';
            $is_sale = in_array($trade['state'] ?? '', array('reduced', 'sold', 'closed'), true);
            if (preg_match('/^本次操作[：:]\h*卖出\h*$/mu', $material) && !$is_sale) {
                return $data + array('trade_error' => '请选择部分卖出或全部卖出。');
            }
            if ($is_sale && (empty($trade['sale_date']) || empty($trade['sale']))) {
                return $data + array('trade_error' => '请补充实际卖出日期和卖出价，再更新原手记。');
            }
            if ($is_add && (empty($trade['add_date']) || empty($trade['add_price']))) {
                return $data + array('trade_error' => '请核对加仓日期和实际加仓价，再更新原手记。');
            }
            if ($is_add && empty($trade['after_cost']) && preg_match('/^加仓后每股成本[：:]\h*\S/mu', $material)) {
                return $data + array('trade_error' => '加仓后每股成本需要大于零，请核对账户上的数字。');
            }
            $source = Crolord_Stock_Trade::update_source($material, $trade, $author, $symbol, $draft['post'] ?? null);
            if (($is_sale || $is_add) && empty($source['post'])) {
                $errors = array('ambiguous' => '找到多篇符合的买入手记。请先选择需要更新的原手记。',
                    'pending' => '原手记已有待发布修订，请在 Echoes 交易记录中先核对。');
                return $data + array('trade_error' => $errors[$source['status'] ?? '']
                    ?? '还没有定位到可更新的原手记。请核对原手记编号、股票、成本和交易日期。');
            }
            if (!empty($source['post'])) {
                $prior = $source['trade'];
                $trade = array_intersect_key($prior, array('entry' => true, 'buy_price' => true, 'cost' => true, 'origin' => true)) + $trade;
                if ($is_add) {
                    $trade['prior_cost'] = $trade['cost'] ?? null;
                    $error = Crolord_Stock_Trade::add_cost_error($trade['prior_cost'], $trade['add_price'], $trade['after_cost'] ?? null);
                    if ($error !== '') return $data + array('trade_error' => $error);
                    unset($trade['cost']);
                    if (isset($trade['after_cost'])) $trade['cost'] = $trade['after_cost'];
                }
                $post = $source['post'];
                $draft = array('post' => $post, 'explicit' => false);
                $dates = Crolord_Stock_Data::date_scope($message, get_post_datetime($post), $now);
                $dates['entry'] = $trade['entry'] ?? $dates['entry'];
                $dates['trade_day'] = $trade[$is_add ? 'add_date' : 'sale_date'];
                $data['stock_update'] = array('post_id' => (int) $post->ID, 'status' => $post->post_status,
                     'title' => get_the_title($post), 'content' => $post->post_content, 'base' => hash('sha256', $post->post_content),
                     'operation' => $is_add ? 'add' : 'sale', 'original_trade' => $prior);
            }
            $data['trade'] = $trade;
        }
        if ($draft) {
            $dates['draft_id'] = (int) $draft['post']->ID;
            $dates['explicit_draft'] = $draft['explicit'];
            if (empty($dates['trade_day'])) {
                $saved_trade = self::layout($draft['post']->post_content)['trade'] ?? array();
                $trade_days = array_filter(array($saved_trade['add_date'] ?? null, $saved_trade['sale_date'] ?? null), array(__CLASS__, 'journey_date'));
                if ($trade_days) $dates['trade_day'] = max($trade_days);
            }
        }
        $closed = $dates['closed_through'];
        if (function_exists('fieldnotes_market_series') && ($article || $data['notes'] || preg_match('/\d{1,4}[-年\/.]\s*\d{1,2}[-月\/.]\s*\d{1,2}|\d{1,2}\s*月\s*\d{1,2}\s*日/u', $message))) {
            $key = 'rol_journey_bars_' . strtolower($symbol['canonical']) . '_' . $closed;
            $history = get_transient($key);
            if (!is_array($history)) {
                $history = fieldnotes_market_series($symbol, 'day', 'none');
                if (is_array($history) && empty($history['stale'])) set_transient($key, $history, MINUTE_IN_SECONDS);
            }
            if (is_array($history) && ($history['symbol'] ?? '') === $symbol['canonical']) {
                $data['name'] = $history['name'] ?? $symbol['canonical'];
                $data['source'] = $history['source'] ?? '';
                $data['stale'] = !empty($history['stale']);
                foreach (array_slice($history['bars'] ?? array(), -320) as $bar) {
                    if ($bar['date'] > $closed || ($bar['date'] === $dates['today'] && ($history['fetched_at'] ?? 0) < $now->setTime(15, 0)->getTimestamp())) continue;
                    $data['bars'][] = array($bar['date'], $bar['close'], $bar['high'], $bar['low'], $bar['volume'] ?? null, $bar['open'] ?? null);
                }
            }
        }
        if ($article) {
            $data['date_scope'] = $dates;
            $data['closed_through'] = $closed;
            $limit = min(max($dates['article_date'], $dates['trade_day'] ?? ''), $closed);
            $daily = Crolord_Stock_Data::daily($symbol, $limit);
            $data['daily'] = $daily['metrics'];
            $primary_dates = array_filter(array_column($data['bars'], 0), function ($day) use ($limit) { return $day <= $limit; });
            $primary_last = $primary_dates ? max($primary_dates) : '';
            $backup_last = $daily['bars'] ? end($daily['bars'])[0] : '';
            if ($backup_last > $primary_last) {
                $data['bars'] = $daily['bars'];
                $data['source'] = '东方财富';
                $data['stale'] = false;
            }
            if (!empty($data['trade']['state'])) {
                $data['trade_checks'] = Crolord_Stock_Trade::session_checks($data['trade'], $data['bars']);
                if (isset($data['stock_update'])) $data['stock_update']['checks'] = $data['trade_checks'];
            }
        }
        return $data;
    }

    private static function matching_places($message) {
        if (!function_exists('fntm_wayfarer_place_url')) return array();
        $matches = array();
        $places = get_posts(array('post_type' => 'fntm_place', 'post_status' => 'publish', 'has_password' => false, 'numberposts' => -1));
        foreach ($places as $place) {
            $title = trim(get_the_title($place));
            if ($title === '' || strpos($message, $title) === false || $place->post_password !== '') continue;
            $lat = get_post_meta($place->ID, '_fntm_lat', true);
            $lng = get_post_meta($place->ID, '_fntm_lng', true);
            if (!is_numeric($lat) || !is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) continue;
            $matches[] = array('id' => (int) $place->ID, 'name' => $title, 'country' => (string) get_post_meta($place->ID, '_fntm_country', true),
                'url' => fntm_wayfarer_place_url($place->ID));
            if (count($matches) >= 12) break;
        }
        return $matches;
    }

    public static function layout($content) {
        if (!is_string($content) || strpos($content, self::MARKER) === false
            || !preg_match('/<!-- roliyal-layout ([A-Za-z0-9+\/=]{8,3000}) -->/', $content, $match)) return array();
        $raw = base64_decode($match[1], true);
        $layout = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($layout) || !is_string($layout['skill'] ?? null)
            || (!isset(self::SECTIONS[$layout['skill']]) && $layout['skill'] !== self::LEGACY_PRACTICE_SKILL)) return array();
        return $layout;
    }

    public static function save_summary($data, $postarr) {
        if (($data['post_type'] ?? '') !== 'post') return $data;
        $layout = self::layout($data['post_content'] ?? '');
        if (($layout['skill'] ?? '') !== self::LEGACY_PRACTICE_SKILL || !is_string($layout['summary'] ?? null) || $layout['summary'] === '') return $data;
        $before = !empty($postarr['ID']) ? get_post((int) $postarr['ID']) : null;
        $previous = $before ? self::layout($before->post_content) : array();
        if (($previous['skill'] ?? '') !== self::LEGACY_PRACTICE_SKILL || ($previous['summary'] ?? '') === $layout['summary']) return $data;
        $data['post_excerpt'] = wp_slash(wp_html_excerpt(sanitize_text_field($layout['summary']), 180, ''));
        return $data;
    }

    public static function save_market_date($data, $postarr) {
        if (($data['post_type'] ?? '') !== 'post' || ($data['post_status'] ?? '') !== 'draft') return $data;
        $layout = self::layout($data['post_content'] ?? '');
        $stamp = $layout['article_timestamp'] ?? null;
        if (($layout['skill'] ?? '') !== 'market-analyst' || !is_string($stamp)) return $data;
        $article_time = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $stamp, wp_timezone());
        if (!$article_time || $article_time->format('Y-m-d H:i:s') !== $stamp) return $data;
        if (!empty($postarr['ID'])) {
            $before = get_post((int) $postarr['ID']);
            $revision = $layout['market_date_revision'] ?? '';
            if (!$before || $before->post_status !== 'draft' || $before->post_date !== $stamp
                || !is_string($revision) || !preg_match('/^[a-f0-9-]{32,64}$/D', $revision)
                || (self::layout($before->post_content)['market_date_revision'] ?? '') === $revision) return $data;
        } elseif (abs($article_time->getTimestamp() - time()) > 10 * MINUTE_IN_SECONDS) {
            return $data;
        }
        $data['post_date'] = $stamp;
        $data['post_date_gmt'] = get_gmt_from_date($stamp);
        return $data;
    }

    public static function save_market_slug($data, $postarr) {
        if (($data['post_type'] ?? '') !== 'post' || !in_array($data['post_status'] ?? '', array('draft', 'pending', 'future', 'publish'), true)) return $data;
        $layout = self::layout($data['post_content'] ?? '');
        $symbol = $layout['symbol'] ?? null;
        if (($layout['skill'] ?? '') !== 'market-analyst' || !is_string($symbol) || !preg_match('/^(?:SH|SZ|BJ)[0-9]{6}$/D', $symbol)) return $data;
        $id = (int) ($postarr['ID'] ?? 0);
        $before = $id ? get_post($id) : null;
        if ($before && ($before->post_status === 'publish' || get_post_meta($id, '_wp_old_slug', false))) return $data;
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $data['post_name'] ?? '')) return $data;

        $names = array('SZ002242' => 'joyoung', 'SZ002384' => 'dongshan-precision', 'SZ002432' => 'andon-health', 'SZ002475' => 'luxshare');
        $entry = $layout['trade']['entry'] ?? null;
        $is_buy = self::journey_date($entry);
        $day = $is_buy ? $entry : substr($data['post_date'] ?? '', 0, 10);
        $slug = ($names[$symbol] ?? 'stock-' . strtolower($symbol)) . (self::journey_date($day) ? '-' . $day : '') . ($is_buy ? '-buy' : '-trade-note');
        $data['post_name'] = wp_unique_post_slug($slug, $id, $data['post_status'], 'post', (int) ($data['post_parent'] ?? 0));
        return $data;
    }

    public static function stock_update_signature($update, $page_id, $request) {
        $parts = array('echoes-stock-update', Crolord_Personal_Agent::scope($page_id),
            $request, $update['post_id'], $update['status'], $update['base']);
        if (($update['red_packet_requested'] ?? false) === true) $parts[] = 'red-packet';
        return hash_hmac('sha256', implode('|', $parts), wp_salt('auth'));
    }

    private static function stock_exit_title($post, $update) {
        $title = $post->post_title;
        if (($update['operation'] ?? '') !== 'sale') return $title;
        $before = self::layout($post->post_content);
        $after = self::layout($update['content']);
        $prior = $before['trade'] ?? $update['original_trade'] ?? array();
        $trade = $after['trade'] ?? array();
        if (!is_array($prior) || !is_array($trade)) return $title;
        $symbol = $after['symbol'] ?? '';
        $sale_day = $trade['sale_date'] ?? '';
        $entry = $trade['entry'] ?? '';
        $add_day = $trade['add_date'] ?? $entry;
        if (!is_string($symbol) || !preg_match('/^(?:SH|SZ|BJ)[0-9]{6}$/D', $symbol)
            || ($before['symbol'] ?? '') !== $symbol || ($prior['state'] ?? '') === 'closed'
            || ($trade['state'] ?? '') !== 'closed' || !self::journey_date($entry)
            || (isset($prior['entry']) && $prior['entry'] !== $entry)
            || !self::journey_date($add_day) || $add_day < $entry
            || (isset($prior['add_date']) && $prior['add_date'] !== $add_day) || !self::journey_date($sale_day)
            || $sale_day < $add_day || $sale_day < ($prior['sale_date'] ?? $entry)
            || $sale_day > (new DateTimeImmutable('now', new DateTimeZone('Asia/Shanghai')))->format('Y-m-d')) return $title;

        $sale_marker = '/<!-- roliyal-sale:[a-f0-9]{16} -->/';
        preg_match_all($sale_marker, $post->post_content, $existing_sales);
        preg_match_all($sale_marker, $update['content'], $closing_sales);
        if (count(array_unique(array_diff($closing_sales[0], $existing_sales[0]))) !== 1) return $title;

        $outcome = '清仓';
        $sale = self::stock_mood_price($trade['sale'] ?? null);
        $cost = self::stock_mood_price($trade['cost'] ?? null);
        $prior_cost = self::stock_mood_price($prior['cost'] ?? null);
        if (!$existing_sales[0] && count($closing_sales[0]) === 1 && ($after['sale_days'] ?? null) === array($sale_day)
            && ($prior['state'] ?? '') === 'holding' && empty($prior['sale_date']) && empty($before['sale_days'])
            && ($prior['entry'] ?? '') === $entry && ($prior['add_date'] ?? $entry) === $add_day
            && $sale !== null && $cost !== null && $prior_cost !== null
            && round($cost * 10000) === round($prior_cost * 10000)) {
            $difference = round($sale * 10000) - round($cost * 10000);
            $outcome = ($difference > 0 ? '盈利卖出' : ($difference < 0 ? '亏损卖出' : '持平清仓')) . '（未计费）';
        }
        if (($trade['origin'] ?? '') === 'simulation' || ($prior['origin'] ?? '') === 'simulation') $outcome = '模拟' . $outcome;
        if (strpos($title, $outcome) !== false) return $title;
        $name = $after['name'] ?? null;
        if (!is_string($name) || $name !== ($before['name'] ?? null)) {
            $name = preg_match('/^(.{1,35}?)\h*[，,：:｜|]\h*/u', $title, $parts) ? $parts[1] : $title;
        }
        $name = sanitize_text_field($name);
        return ($name !== '' ? $name : $symbol) . '，' . self::month_day($sale_day) . $outcome;
    }

    public static function save_stock_update($update, $page_id, $request) {
        if (!is_array($update) || !is_int($update['post_id'] ?? null) || !in_array($update['status'] ?? '', array('draft', 'publish'), true)
            || !is_string($update['base'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $update['base'])
            || !is_string($update['signature'] ?? null) || !hash_equals(self::stock_update_signature($update, $page_id, $request), $update['signature'])
            || !is_string($update['content'] ?? null) || strlen($update['content']) > 150000
            || (self::layout($update['content'])['skill'] ?? '') !== 'market-analyst') {
            return new WP_Error('agent_stock_update_invalid', '未能核对本次原手记更新。');
        }
        $key = 'rol_stock_update_' . hash('sha256', $update['signature']);
        $saved = get_transient($key);
        if (is_array($saved)) return self::stock_update_links($saved, $page_id);
        $lock = self::post_write_lock($update['post_id']);
        if (!$lock) {
            return new WP_Error('agent_stock_update_busy', '原手记正在保存，请稍候重新检查。');
        }
        try {
            $saved = get_transient($key);
            if (is_array($saved)) return self::stock_update_links($saved, $page_id);
            $post = get_post($update['post_id']);
            if (!$post || $post->post_type !== 'post' || $post->post_status !== $update['status']
                || (int) $post->post_author !== (int) Crolord_Personal_Agent::config()['owner'] || $post->post_password !== '') {
                return new WP_Error('agent_stock_update_source', '原手记的状态已变化，请重新确认。');
            }
            if ($post->post_content !== $update['content'] && !hash_equals($update['base'], hash('sha256', $post->post_content))) {
                return new WP_Error('agent_stock_update_conflict', '原手记有更新，请从最新版本重新生成交易记录。');
            }
            if (($update['operation'] ?? '') === 'add' && $post->post_content !== $update['content']) {
                $prior = self::layout($post->post_content)['trade'] ?? ($update['original_trade'] ?? array());
                $trade = self::layout($update['content'])['trade'] ?? array();
                $error = Crolord_Stock_Trade::add_cost_error($prior['cost'] ?? null, $trade['add_price'] ?? null, $trade['cost'] ?? null);
                if ($error !== '') return new WP_Error('agent_stock_add_cost', $error);
            }
            $packet = Crolord_Market_Red_Packet::for_update($post, $update, $page_id, $request);
            if (is_wp_error($packet)) return $packet;
            $title = self::stock_exit_title($post, $update);
            if ($post->post_status === 'draft') {
                $id = $post->ID;
                if ($post->post_content !== $update['content'] || $post->post_title !== $title) {
                    $fields = array('ID' => $post->ID, 'post_content' => wp_slash($update['content']),
                        'post_date' => $post->post_date, 'post_date_gmt' => $post->post_date_gmt, 'edit_date' => true);
                    if ($title !== $post->post_title) $fields['post_title'] = wp_slash($title);
                    $id = wp_update_post($fields, true);
                }
                if (is_wp_error($id)) return $id;
                $readback = get_post($id);
                if (!$readback || $readback->post_status !== 'draft' || $readback->post_content !== $update['content']
                    || $readback->post_title !== $title) {
                    return new WP_Error('agent_stock_update_readback', '原草稿未通过保存后的核对。');
                }
                if ($packet && !Crolord_Market_Red_Packet::save($id, $packet)) {
                    return new WP_Error('agent_stock_packet_save', '卖出记录已保存，红包口令暂未保存。可在这篇 WordPress 手记的红包设置中补填。');
                }
                $saved = array('draft_id' => (int) $id);
            } else {
                if (Crolord_Stock_Trade::pending_revision($post)) {
                    return new WP_Error('agent_stock_update_pending', '原手记已有待发布修订，请在 Echoes 交易记录中先核对。');
                }
                $revision = $post->to_array();
                $revision['post_content'] = $update['content'];
                $revision['post_title'] = $title;
                $revision['post_modified'] = current_time('mysql');
                $revision['post_modified_gmt'] = current_time('mysql', true);
                $id = _wp_put_post_revision($revision);
                if (is_wp_error($id)) return $id;
                $readback = wp_get_post_revision($id);
                if (!$readback || (int) $readback->post_parent !== (int) $post->ID || $readback->post_content !== $update['content']
                    || $readback->post_title !== $title) {
                    return new WP_Error('agent_stock_revision_readback', '修订版未通过保存后的核对。');
                }
                if ($packet && !Crolord_Market_Red_Packet::save($id, $packet)) {
                    wp_delete_post_revision($id);
                    return new WP_Error('agent_stock_packet_save', '红包口令暂未保存，请重试。');
                }
                $pending = array('id' => (int) $id, 'base' => $update['base']);
                if ($title !== $post->post_title) $pending['title_base'] = hash('sha256', $post->post_title);
                if (!update_post_meta($post->ID, '_crolord_stock_revision', $pending) &&
                    get_post_meta($post->ID, '_crolord_stock_revision', true) !== $pending) {
                    wp_delete_post_revision($id);
                    return new WP_Error('agent_stock_revision_write', '待确认修订暂未保存，请重试。');
                }
                $saved = array('stock_revision_id' => (int) $id, 'stock_post_id' => (int) $post->ID);
            }
            if ($packet) $saved['red_packet_saved'] = true;
            set_transient($key, $saved, DAY_IN_SECONDS);
            if ($packet) Crolord_Market_Red_Packet::clear_request($page_id, $request);
            return self::stock_update_links($saved, $page_id);
        } finally {
            delete_option($lock);
        }
    }

    private static function stock_update_links($saved, $page_id) {
        if (!empty($saved['stock_revision_id']) && !empty($saved['stock_post_id'])) {
            $settings = get_option(Fieldnotes_ChatGPT::OPTION, array());
            $saved['stock_revision_url'] = add_query_arg('revision', $saved['stock_revision_id'], admin_url('revision.php'));
            $saved['stock_publication_url'] = self::stock_publication_url($saved['stock_post_id'], $saved['stock_revision_id'],
                $page_id, $settings['password_hash'] ?? '');
        }
        return $saved;
    }

    private static function post_write_lock($id) {
        $lock = 'rol_stock_update_post_' . $id;
        $expires = (int) get_option($lock);
        if ($expires && $expires < time()) delete_option($lock);
        return add_option($lock, time() + 45, '', false) ? $lock : '';
    }

    public static function save_layout($post_id, $post, $update, $before) {
        if (!self::managed($post) || wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) return;
        $layout = self::layout($post->post_content);
        if (!$layout || !isset(self::SECTIONS[$layout['skill']])) return;
        $previous = $before ? self::layout($before->post_content) : array();
        if ($layout === $previous) return;
        $kind = $layout['skill'];
        if ($kind !== ($previous['skill'] ?? '') && function_exists('fieldnotes_boughs_term')) {
            $term = fieldnotes_boughs_term(self::SECTIONS[$kind]);
            if ($term) wp_set_post_categories($post_id, array((int) $term->term_id));
        }
        if ($kind === 'market-analyst' && is_string($layout['symbol'] ?? null) && function_exists('fieldnotes_market_symbol')) {
            $symbol = fieldnotes_market_symbol($layout['symbol']);
            if (!is_wp_error($symbol)) update_post_meta($post_id, '_fieldnotes_stock_code', $symbol['canonical']);
        }
        if ($kind === 'life-writer' && is_array($layout['place_ids'] ?? null) && function_exists('fntm_wayfarer_place_url')) {
            $places = array();
            foreach (array_unique(array_map('absint', array_slice($layout['place_ids'], 0, 8))) as $id) {
                $place = get_post($id);
                if ($place && $place->post_type === 'fntm_place' && $place->post_status === 'publish' && $place->post_password === '') $places[] = $id;
            }
            $existing = (array) get_post_meta($post_id, '_fntm_places', true);
            $existing = array_diff(array_filter(array_map('absint', $existing)), (array) ($previous['place_ids'] ?? array()));
            update_post_meta($post_id, '_fntm_places', array_values(array_unique(array_merge($existing, $places))));
        }
    }

    private static function journey_data($encoded) {
        if (!is_string($encoded) || strlen($encoded) > 9000) return array();
        $raw = base64_decode($encoded, true);
        $journey = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($journey) ? $journey : array();
    }

    const STOCK_CHART_CLOSE_HOOK = 'crolord_settle_stock_chart_close';
    private const STOCK_CHART_CLOSE_META = '_crolord_stock_chart_close';

    private static function stock_chart_close_target($post, $journey) {
        if (!self::managed($post) || $post->post_status !== 'publish' || $post->post_password !== '') return array();
        $layout = self::layout($post->post_content);
        $symbol = $layout['symbol'] ?? '';
        if (($layout['skill'] ?? '') !== 'market-analyst' || !is_string($symbol)
            || !preg_match('/^(?:SH|SZ|BJ)\d{6}$/D', $symbol) || ($journey['symbol'] ?? '') !== $symbol) return array();
        $last = self::last_daily_bar($journey);
        $marks = Crolord_Stock_Trade::marks($layout);
        $mark = end($marks);
        if (!$last || count($journey['daily_k']) > 16 || !$mark || $mark['date'] <= $last[0]) return array();
        return array('symbol' => $symbol, 'day' => $mark['date'],
            'baseline' => hash('sha256', serialize(array($journey, $layout['trade'], $marks))));
    }

    private static function stock_chart_close_merge($post, $journey) {
        $target = self::stock_chart_close_target($post, $journey);
        if (!$target) return $journey;
        $stored = get_post_meta($post->ID, self::STOCK_CHART_CLOSE_META, true);
        if (!is_array($stored) || array_intersect_key($stored, $target) !== $target
            || !is_array($stored['bar'] ?? null) || count($stored['bar']) !== 6
            || ($stored['bar'][0] ?? '') !== $target['day']) return $journey;

        $journey['daily_k'] = array_slice(array_merge($journey['daily_k'], array($stored['bar'])), -16);
        if (isset($journey['last'])) $journey['last'] = $target['day'];
        if (isset($journey['first'])) $journey['first'] = $journey['daily_k'][0][0];
        if (isset($journey['dates'])) $journey['dates'] = array_column($journey['daily_k'], 0);
        if (isset($journey['chart'])) $journey['chart'] = array_column($journey['daily_k'], 4);
        if (is_array($journey['date_scope'] ?? null)) $journey['date_scope']['market_as_of'] = $target['day'];
        if (is_array($journey['cost_reference'] ?? null)) $journey['cost_reference']['as_of'] = $target['day'];
        return $journey;
    }

    public static function schedule_stock_chart_close($post_id, $post) {
        if (!self::managed($post) || $post->post_status !== 'publish' || $post->post_password !== '') return;
        $journey = self::saved_journey($post, false);
        $target = self::stock_chart_close_target($post, $journey);
        if (!$target || self::stock_chart_close_merge($post, $journey) !== $journey) return;

        $zone = new DateTimeZone('Asia/Shanghai');
        if ($target['day'] > (new DateTimeImmutable('now', $zone))->format('Y-m-d')) return;
        $args = array((int) $post_id);
        if (!wp_next_scheduled(self::STOCK_CHART_CLOSE_HOOK, $args)) {
            $close = new DateTimeImmutable($target['day'] . ' 15:15:00', $zone);
            wp_schedule_single_event(max(time() + 5, $close->getTimestamp()), self::STOCK_CHART_CLOSE_HOOK, $args);
        }
    }

    public static function settle_stock_chart_close($post_id) {
        $post = get_post($post_id);
        if (!self::managed($post) || $post->post_status !== 'publish' || $post->post_password !== ''
            || !function_exists('fieldnotes_market_symbol') || !function_exists('fieldnotes_market_series')) return;
        $journey = self::saved_journey($post, false);
        $target = self::stock_chart_close_target($post, $journey);
        if (!$target || self::stock_chart_close_merge($post, $journey) !== $journey) return;

        $args = array((int) $post_id);
        $close = (new DateTimeImmutable($target['day'] . ' 15:15:00', new DateTimeZone('Asia/Shanghai')))->getTimestamp();
        if (time() < $close) {
            self::schedule_stock_chart_close($post_id, $post);
            return;
        }
        $lock = self::post_write_lock($post_id);
        $saved = false;
        if ($lock) {
            try {
                $symbol = fieldnotes_market_symbol($target['symbol']);
                if (is_wp_error($symbol)) return;
                $history = fieldnotes_market_series($symbol, 'day', 'none');
                if (is_array($history) && empty($history['stale']) && ($history['symbol'] ?? '') === $target['symbol']
                    && ($history['period'] ?? '') === 'day' && ($history['adjust'] ?? '') === 'none'
                    && ($history['fetched_at'] ?? 0) >= $close) {
                    foreach ($history['bars'] ?? array() as $bar) {
                        if (($bar['date'] ?? '') !== $target['day']) continue;
                        $open = self::stock_mood_price($bar['open'] ?? null);
                        $high = self::stock_mood_price($bar['high'] ?? null);
                        $low = self::stock_mood_price($bar['low'] ?? null);
                        $close_price = self::stock_mood_price($bar['close'] ?? null);
                        if ($open === null || $high === null || $low === null || $close_price === null
                            || $low > min($open, $close_price) || $high < max($open, $close_price)) break;
                        $volume = $bar['volume'] ?? null;
                        $volume = is_numeric($volume) && is_finite((float) $volume) && (float) $volume >= 0 ? (float) $volume : null;
                        $latest = get_post($post_id);
                        if (!self::managed($latest)
                            || self::stock_chart_close_target($latest, self::saved_journey($latest, false)) !== $target) return;
                        $value = $target + array('bar' => array($target['day'], $open, $high, $low, $close_price, $volume));
                        $saved = (bool) update_post_meta($post_id, self::STOCK_CHART_CLOSE_META, $value);
                        break;
                    }
                }
            } finally {
                delete_option($lock);
            }
        }
        if ($saved && function_exists('crolord_public_cache_dirty')) {
            $markets = function_exists('fieldnotes_boughs_url') ? fieldnotes_boughs_url('investing') : home_url('/markets/');
            crolord_public_cache_dirty(array(get_permalink($post_id), home_url('/'), $markets));
        }
        if (!$saved) {
            $retry = time() + 15 * MINUTE_IN_SECONDS;
            if ($retry <= $close + HOUR_IN_SECONDS && !wp_next_scheduled(self::STOCK_CHART_CLOSE_HOOK, $args)) {
                wp_schedule_single_event($retry, self::STOCK_CHART_CLOSE_HOOK, $args);
            }
        }
    }

    private static function saved_journey($post, $include_followup = true) {
        $journey = preg_match('/\[roliyal_market_journey data="([A-Za-z0-9+\/=]{8,9000})"\]/', $post->post_content, $tag)
            ? self::journey_data($tag[1]) : array();
        return $include_followup ? self::stock_chart_close_merge($post, $journey) : $journey;
    }

    private static function last_daily_bar($journey) {
        $bars = $journey['daily_k'] ?? array();
        $last = is_array($bars) && $bars ? end($bars) : null;
        return is_array($last) && self::journey_date($last[0] ?? null) ? $last : array();
    }

    public static function market_close_date($post) {
        if (!self::managed($post) || (self::layout($post->post_content)['skill'] ?? '') !== 'market-analyst') return '';
        return self::last_daily_bar(self::saved_journey($post))[0] ?? '';
    }

    private static function stock_cover_layout($post) {
        if (!self::managed($post) || post_password_required($post)) return array();
        $layout = self::layout($post->post_content);
        if (($layout['skill'] ?? '') !== 'market-analyst'
            || !is_string($layout['symbol'] ?? null)
            || !preg_match('/^(?:SH|SZ|BJ)\d{6}$/D', $layout['symbol'])
            || (array_key_exists('stock_cover', $layout) && $layout['stock_cover'] !== true)) return array();
        return $layout;
    }

    public static function stock_mood($post) {
        $layout = self::stock_cover_layout($post);
        if (!$layout) return array();
        $trade = $layout['trade'] ?? null;
        if (!is_array($trade)) {
            // Legacy holding notes may only carry a frozen cost reference.
            if (array_key_exists('trade', $layout) || !empty($layout['sale_days'])
                || preg_match('/<!-- roliyal-sale:[a-f0-9]+ -->/', $post->post_content)
                || preg_match_all('/\[roliyal_market_journey data="([A-Za-z0-9+\/=]{8,9000})"\]/', $post->post_content, $legacy_tags) !== 1) return array();
            $legacy = self::journey_data($legacy_tags[1][0]);
            $trade = array('state' => 'holding', 'cost' => $legacy['cost_reference']['price'] ?? null,
                'entry' => $legacy['date_scope']['entry'] ?? $legacy['first'] ?? null);
        }
        $state = $trade['state'] ?? '';
        $cost = self::stock_mood_price($trade['cost'] ?? null);
        $entry = $trade['entry'] ?? null;
        if ($cost === null || !self::journey_date($entry)) return array();
        $cost_day = $entry;
        if (isset($trade['add_date'])) {
            if (!self::journey_date($trade['add_date']) || $trade['add_date'] < $entry) return array();
            $cost_day = $trade['add_date'];
        }

        if ($state === 'closed') {
            // A final sale does not summarize earlier reductions without a full P/L ledger.
            $sale_days = $layout['sale_days'] ?? array();
            if (!is_array($sale_days)) return array();
            foreach ($sale_days as $day) if (!self::journey_date($day)) return array();
            if (count(array_unique($sale_days)) > 1
                || preg_match_all('/<!-- roliyal-sale:[a-f0-9]+ -->/', $post->post_content) > 1) return array();
            // This is the recorded final sale vs current cost, NOT all-time net P/L.
            $price = self::stock_mood_price($trade['sale'] ?? null);
            $as_of = $trade['sale_date'] ?? null;
            if ($price === null || !self::journey_date($as_of) || $as_of < $cost_day) return array();
            $basis = 'sale_price_difference';
        } elseif ($state === 'holding') {
            // A sale with an inconsistent "holding" state is not safely classifiable.
            if (!empty($trade['sale_date']) || !empty($trade['sale'])) return array();
            if (preg_match_all('/\[roliyal_market_journey data="([A-Za-z0-9+\/=]{8,9000})"\]/',
                    $post->post_content, $tags) !== 1) return array();
            $journey = self::stock_chart_close_merge($post, self::journey_data($tags[1][0]));
            if (($journey['symbol'] ?? '') !== $layout['symbol']) return array();
            $series = $journey['daily_k'] ?? null;
            if (!is_array($series) || !$series || count($series) > 16) return array();
            $previous = '';
            $last = null;
            foreach ($series as $row) {
                if (!is_array($row) || count($row) !== 6) return array();
                $row = array_values($row);
                if (!self::journey_date($row[0]) || $row[0] <= $previous) return array();
                // Frozen daily_k is [date, open, high, low, close, volume].
                $open = self::stock_mood_price($row[1]);
                $high = self::stock_mood_price($row[2]);
                $low = self::stock_mood_price($row[3]);
                $close = self::stock_mood_price($row[4]);
                if ($open === null || $high === null || $low === null || $close === null
                    || $high < max($open, $close) || $low > min($open, $close)) return array();
                $last = array('date' => $row[0], 'close' => $close);
                $previous = $row[0];
            }
            $as_of = $last['date'];
            if ($as_of < $cost_day) return array();
            foreach (array($journey['last'] ?? null, $journey['date_scope']['market_as_of'] ?? null) as $declared) {
                if ($declared !== null && (!self::journey_date($declared) || $declared !== $as_of)) return array();
            }
            $reference = $journey['cost_reference'] ?? null;
            if ($reference !== null) {
                if (!is_array($reference) || ($reference['as_of'] ?? '') !== $as_of) return array();
                $reference_cost = self::stock_mood_price($reference['price'] ?? null);
                if ($reference_cost === null || round($reference_cost * 10000) !== round($cost * 10000)) return array();
            }
            $price = $last['close'];
            $basis = 'holding_price_difference';
        } else {
            // "reduced" and "sold" cannot imply the outcome of the entire trade.
            return array();
        }

        $article_stamp = $layout['article_timestamp'] ?? $post->post_date;
        $article_day = is_string($article_stamp) ? substr($article_stamp, 0, 10) : '';
        if (!self::journey_date($article_day)) return array();
        $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Shanghai')))->format('Y-m-d');
        $latest = $state === 'closed' ? $today : min($today, max($article_day, $cost_day));
        if ($as_of > $latest) return array();

        // PRICE in Crolord_Stock_Trade accepts four decimals. Avoid float sign noise.
        $difference = round($price * 10000) - round($cost * 10000);
        if ($difference == 0) return array();
        return array('state' => $difference > 0 ? 'profit' : 'loss', 'as_of' => $as_of,
            'basis' => $basis, 'cost' => $cost, 'price' => $price,
            'per_share' => $difference / 10000, 'fees_included' => false);
    }

    private static function stock_mood_price($value) {
        if (!is_numeric($value)) return null;
        $price = (float) $value;
        return is_finite($price) && $price > 0 && $price < 10000000 ? $price : null;
    }

    public static function stock_cover_variant($post) {
        return self::stock_mood($post)['state'] ?? '';
    }

    private static function stock_cover_presentation($post) {
        $mood = self::stock_mood($post);
        if ($mood) return $mood;

        $layout = self::stock_cover_layout($post);
        $trade = $layout['trade'] ?? array();
        $variant = $layout['stock_cover_fallback'] ?? '';
        // Retain the approved illustration after adding to an existing holding.
        if (is_array($trade) && ($trade['state'] ?? '') === 'holding'
            && self::journey_date($trade['add_date'] ?? null) && empty($trade['sale']) && empty($trade['sale_date'])
            && in_array($variant, array('profit', 'loss'), true)) {
            return array('state' => $variant);
        }
        return array();
    }

    public static function stock_cover_pending($post) {
        $layout = self::stock_cover_layout($post);
        return is_array($layout['trade'] ?? null) && !has_post_thumbnail($post)
            && !self::stock_cover_presentation($post);
    }

    private static function stock_cover_attachment($post, $variant) {
        $assets = apply_filters('crolord_stock_mood_assets', get_option('crolord_stock_mood_assets', array()), $post);
        if (is_array($assets) && array_key_exists($variant, $assets)) {
            $id = is_scalar($assets[$variant]) ? absint($assets[$variant]) : 0;
        } else {
            $attachment = get_page_by_path('roliyal-stock-mood-' . $variant, OBJECT, 'attachment');
            if (!$attachment instanceof WP_Post) return null;
            $id = (int) $attachment->ID;
        }
        return $id && wp_attachment_is_image($id) ? $id : 0;
    }

    private static function stock_cover_asset($variant, $width) {
        return FIELDNOTES_CHATGPT_URL . 'assets/images/stock-cover/' . $variant . '-' . $width . '.webp';
    }

    public static function stock_note_thumbnail($thumbnail, $post) {
        $variant = self::stock_cover_presentation($post)['state'] ?? '';
        if ($variant === '') return self::stock_cover_pending($post) ? '' : $thumbnail;
        $id = self::stock_cover_attachment($post, $variant);
        if ($id === null) return self::stock_cover_asset($variant, 640);
        return $id ? (wp_get_attachment_image_url($id, 'medium') ?: $thumbnail) : $thumbnail;
    }

    public static function stock_card_cover($image, $post, $size, $attributes) {
        if ($image) return $image;
        $variant = self::stock_cover_presentation($post)['state'] ?? '';
        if ($variant === '') return $image;
        $attributes = array_merge(array('alt' => '', 'loading' => 'lazy', 'decoding' => 'async'), $attributes);
        $size = $size === 'fieldnotes-card' ? 'large' : $size;
        return self::stock_cover_image($post, $variant, $size, $attributes) ?: $image;
    }

    private static function stock_cover_image($post, $variant, $size, $attributes) {
        $id = self::stock_cover_attachment($post, $variant);
        if ($id === 0) return '';
        $attributes['class'] = trim(($attributes['class'] ?? '') . ' roliyal-stock-cover-image');
        if ($id !== null) return wp_get_attachment_image($id, $size, false, $attributes);

        $large = esc_url(self::stock_cover_asset($variant, 1280));
        $small = esc_url(self::stock_cover_asset($variant, 640));
        $markup = '<img src="' . $large . '" srcset="' . $small . ' 640w, ' . $large . ' 1280w" width="1280" height="544"';
        foreach (array('alt', 'class', 'decoding', 'loading', 'fetchpriority', 'sizes') as $attribute) {
            if (isset($attributes[$attribute])) $markup .= ' ' . $attribute . '="' . esc_attr($attributes[$attribute]) . '"';
        }
        return $markup . '>';
    }

    private static function stock_cover_post() {
        if (!is_singular('post')) return null;
        $post = get_queried_object();
        return self::managed($post) && !post_password_required($post) && !has_post_thumbnail($post) ? $post : null;
    }

    public static function stock_cover_styles() {
        $market = function_exists('fieldnotes_market_board_request') && fieldnotes_market_board_request();
        if ($market || is_front_page() || is_singular('post')) {
            wp_enqueue_style('crolord-stock-cover', FIELDNOTES_CHATGPT_URL . 'assets/css/stock-cover.css', array(), FIELDNOTES_CHATGPT_VERSION);
            wp_add_inline_style('crolord-stock-cover', '.fn-market-note-thumbnail:not([src]){display:none}'
                . '.fn-market-note-link>div{grid-column:2;grid-row:1}'
                . '.post-card.post-card-text-only{grid-template-columns:minmax(0,1fr);padding-right:0}'
                . '.post-card.post-card-text-only .post-card-main{grid-row:1;grid-column:1}');
        }
    }

    public static function stock_cover($content) {
        if (!in_the_loop() || !is_main_query() || strpos($content, 'class="roliyal-stock-cover"') !== false) return $content;
        $post = self::stock_cover_post();
        if (!$post || (int) get_the_ID() !== (int) $post->ID) return $content;
        $mood = self::stock_cover_presentation($post);
        $variant = $mood['state'] ?? '';
        if ($variant === '') return $content;
        $alt = $variant === 'loss' ? '一个人坐在天台内侧抽烟，安静地望向远处' : '一个人坐在躺椅里泡脚，神态放松';
        $image = self::stock_cover_image($post, $variant, 'large', array('alt' => $alt,
            'loading' => 'eager', 'fetchpriority' => 'high', 'decoding' => 'async',
            'sizes' => '(max-width: 680px) calc(100vw - 44px), 720px'));
        if (!$image) return $content;
        $attributes = ' data-stock-cover="' . esc_attr($variant) . '"';
        if (isset($mood['as_of'], $mood['basis'])) {
            $attributes .= ' data-mood-as-of="' . esc_attr($mood['as_of'])
                . '" data-mood-basis="' . esc_attr($mood['basis']) . '"';
        }
        return '<figure class="roliyal-stock-cover"' . $attributes . '>' . $image . '</figure>' . "\n" . $content;
    }

    public static function market_journey($attributes) {
        $journey = self::journey_data($attributes['data'] ?? '');
        if (!$journey || !function_exists('fieldnotes_market_symbol')) return '';
        $symbol = fieldnotes_market_symbol($journey['symbol'] ?? '');
        if (is_wp_error($symbol)) return '';
        $url = function_exists('fieldnotes_boughs_url') ? fieldnotes_boughs_url('investing') : home_url('/markets/');
        $url = add_query_arg(array('stock' => $symbol['canonical'], 'period' => 'day', 'adjust' => 'none'), $url);
        $post = get_post();
        $journey = self::stock_chart_close_merge($post, $journey);
        $layout = $post ? self::layout($post->post_content) : array();
        $marks = ($layout['symbol'] ?? '') === $symbol['canonical'] ? Crolord_Stock_Trade::marks($layout) : array();
        $daily = self::market_daily_figure($journey['daily_k'] ?? array(), $url, $marks);
        if ($daily !== '') return $daily;
        $figure = self::journey_figure($journey, $url);
        $links = '';
        foreach (array_slice((array) ($journey['note_ids'] ?? array()), 0, 12) as $id) {
            $note = get_post(absint($id));
            if (!$note || $note->post_type !== 'post' || $note->post_status !== 'publish' || $note->post_password !== '' || get_post_meta($note->ID, '_fieldnotes_sample_key', true)) continue;
            if (!in_array(get_post_meta($note->ID, '_fieldnotes_stock_code', true), array($symbol['canonical'], $symbol['code']), true)) continue;
            $links .= '<li><time datetime="' . esc_attr(get_the_date('Y-m-d', $note)) . '">' . esc_html(get_the_date('Y.m.d', $note)) . '</time> '
                . '<a href="' . esc_url(get_permalink($note)) . '">' . esc_html(get_the_title($note)) . '</a></li>';
        }
        if ($figure === '' && $links === '') return '';
        return '<aside class="roliyal-market-journey" aria-label="Markets 拿捏历程">'
            . ($figure ? '<p class="roliyal-journey-label">持有期收盘价 <span>元</span></p>' . $figure : '')
            . ($links ? '<ul>' . $links . '</ul>' : '')
            . (!$figure ? '<a class="roliyal-journey-market" href="' . esc_url($url) . '">查看 Markets 历程</a>' : '') . '</aside>';
    }

    private static function journey_date($value) {
        return is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    private static function month_day($day) {
        return (int) substr($day, 5, 2) . ' 月 ' . (int) substr($day, 8, 2) . ' 日';
    }

    private static function market_daily_figure($series, $url, $marks) {
        if (!is_array($series) || !$series || count($series) > 16) return '';
        $bars = array();
        $previous = '';
        foreach ($series as $row) {
            if (!is_array($row) || count($row) !== 6) return '';
            $row = array_values($row);
            if (!self::journey_date($row[0]) || $row[0] <= $previous) return '';
            $prices = array_slice($row, 1, 4);
            foreach ($prices as $price) {
                if (!is_numeric($price) || !is_finite((float) $price) || (float) $price <= 0 || (float) $price >= 10000000) return '';
            }
            list($open, $high, $low, $close) = array_map('floatval', $prices);
            if ($high < max($open, $close) || $low > min($open, $close)) return '';
            $volume = is_numeric($row[5]) && is_finite((float) $row[5]) && (float) $row[5] >= 0 ? (float) $row[5] : null;
            $bars[] = array('date' => $row[0], 'open' => $open, 'high' => $high, 'low' => $low, 'close' => $close, 'volume' => $volume);
            $previous = $row[0];
        }
        $last = $bars[count($bars) - 1];
        $metrics = array('开盘' => $last['open'], '最高' => $last['high'], '最低' => $last['low'], '收盘' => $last['close']);
        $values = '';
        $words = array();
        foreach ($metrics as $label => $price) {
            $number = number_format($price, 2, '.', '');
            $values .= '<div><dt>' . $label . '</dt><dd>' . esc_html($number) . '</dd></div>';
            $words[] = $label . ' ' . $number . ' 元';
        }
        if ($last['volume'] !== null) {
            $value = $last['volume'] >= 10000 ? number_format($last['volume'] / 10000, 2, '.', '') . ' 万手' : number_format($last['volume'], 0, '.', ',') . ' 手';
            $values .= '<div><dt>成交量</dt><dd>' . esc_html($value) . '</dd></div>';
        }
        $marks_by_day = array();
        $labels = array();
        $off_chart = array();
        $available = array_fill_keys(array_column($bars, 'date'), true);
        foreach ($marks as $mark) {
            $label = $mark['side'] === 'B' ? 'B 买入／加仓' : 'S 卖出';
            if (!isset($available[$mark['date']])) {
                $off_chart[] = self::month_day($mark['date']) . ' ' . $label;
                continue;
            }
            $labels[$mark['side']] = $label;
            $marks_by_day[$mark['date']][$mark['side']] = $label;
        }
        $description = 'Markets 日 K，' . self::month_day($bars[0]['date']) . ' 至 ' . self::month_day($last['date']) . '。末日' . implode('，', $words) . '。';
        return '<figure class="roliyal-market-journey roliyal-market-daily">'
            . '<div class="roliyal-market-daily__head"><span>Markets 日 K</span><time datetime="' . esc_attr($last['date']) . '">' . esc_html(self::month_day($last['date'])) . ' 收盘</time></div>'
            . self::market_daily_plot($bars, $description, 720, $marks_by_day) . self::market_daily_plot($bars, $description, 360, $marks_by_day)
            . '<figcaption><dl class="roliyal-market-daily__values">' . $values . '</dl>'
            . ($off_chart ? '<p class="roliyal-market-daily__foot">' . esc_html(implode(' · ', $off_chart)) . '</p>' : '')
            . '<div class="roliyal-market-daily__foot">'
            . '<span>' . ($labels ? esc_html(implode(' · ', $labels)) . ' · ' : '') . '价格单位为元 · 未复权</span><a class="roliyal-journey-market" href="' . esc_url($url) . '">在 Markets 查看</a></div></figcaption></figure>';
    }

    private static function market_daily_plot($bars, $description, $width, $marks_by_day) {
        $count = count($bars);
        $low = min(array_column($bars, 'low'));
        $high = max(array_column($bars, 'high'));
        $padding = max(0.02, ($high - $low) * 0.06);
        $ceiling = $high + $padding;
        $floor = max(0, $low - $padding);
        $left = 4;
        $right = $width - 56;
        $step = ($right - $left) / $count;
        $body = min(15, $step * 0.54);
        $volume = max(array_column($bars, 'volume'));
        $height = $volume > 0 ? 190 : 151;
        $y = function ($price) use ($ceiling, $floor) { return 12 + ($ceiling - $price) / ($ceiling - $floor) * 109; };
        $class = $width === 360 ? 'roliyal-journey-mobile' : 'roliyal-journey-desktop';
        $svg = '<svg class="' . $class . '" viewBox="0 0 ' . $width . ' ' . $height . '" role="img" aria-label="' . esc_attr($description) . '">';
        $ticks = array_unique(array_map(function ($price) { return number_format($price, 2, '.', ''); }, array($high, ($high + $low) / 2, $low)));
        foreach ($ticks as $number) {
            $row = $y((float) $number);
            $svg .= sprintf('<path class="roliyal-market-daily__grid" d="M%d %.2FH%d"/><text class="roliyal-market-daily__axis" x="%d" y="%.2F" text-anchor="end">%s</text>',
                $left, $row, $right, $width - 2, $row + 4, esc_html($number));
        }
        $labels = array(0, (int) round(($count - 1) / 2), $count - 1);
        foreach ($bars as $i => $bar) {
            $x = $left + ($i + .5) * $step;
            $open = $y($bar['open']);
            $close = $y($bar['close']);
            $direction = $bar['close'] > $bar['open'] ? 'up' : ($bar['close'] < $bar['open'] ? 'down' : 'flat');
            $svg .= '<g class="roliyal-market-daily__candle is-' . $direction . '"><title>' . esc_html(sprintf('%s 开 %.2F · 高 %.2F · 低 %.2F · 收 %.2F', self::month_day($bar['date']), $bar['open'], $bar['high'], $bar['low'], $bar['close'])) . '</title>'
                . sprintf('<path d="M%.2F %.2FV%.2F"/><rect x="%.2F" y="%.2F" width="%.2F" height="%.2F" rx="1"/>',
                    $x, $y($bar['high']), $y($bar['low']), $x - $body / 2, min($open, $close), $body, max(1, abs($open - $close)));
            if ($volume > 0 && $bar['volume'] !== null) {
                $size = $bar['volume'] / $volume * 27;
                $svg .= sprintf('<rect class="roliyal-market-daily__volume" x="%.2F" y="%.2F" width="%.2F" height="%.2F" rx="1"/>', $x - $body / 2, 165 - $size, $body, $size);
            }
            $svg .= '</g>';
            foreach ($marks_by_day[$bar['date']] ?? array() as $side => $label) {
                $row = $side === 'B' ? $y($bar['low']) + 13 : max(9, $y($bar['high']) - 13);
                $svg .= sprintf('<g class="roliyal-market-daily__mark is-%s"><title>%s</title><circle cx="%.2F" cy="%.2F" r="8"/><text x="%.2F" y="%.2F" text-anchor="middle">%s</text></g>',
                    strtolower($side), esc_html(self::month_day($bar['date']) . ' ' . $label), $x, $row, $x, $row + 3, $side);
            }
            if (in_array($i, $labels, true)) {
                $svg .= sprintf('<text class="roliyal-market-daily__axis" x="%.2F" y="%d" text-anchor="middle">%s</text>',
                    $x, $height - 6, esc_html(str_replace('-', '/', substr($bar['date'], 5))));
            }
        }
        return $svg . '</svg>';
    }

    private static function journey_figure($journey, $url) {
        $series = array_values((array) ($journey['chart'] ?? array()));
        if (count($series) < 2 || count($series) > 64 || !self::journey_date($journey['first'] ?? null)
            || !self::journey_date($journey['last'] ?? null) || $journey['first'] > $journey['last']) return '';
        $prices = array_map(function ($value) { return is_numeric($value) ? (float) $value : 0; }, $series);
        if (min($prices) <= 0 || !is_finite(max($prices)) || max($prices) >= 10000000) return '';
        $dates = array_values((array) ($journey['dates'] ?? array()));
        if (count($dates) !== count($prices)) $dates = array();
        $previous = '';
        foreach ($dates as $day) {
            if (!self::journey_date($day) || $day <= $previous || $day < $journey['first'] || $day > $journey['last']) {
                $dates = array();
                break;
            }
            $previous = $day;
        }
        $reference = $journey['cost_reference'] ?? array();
        $costs = array();
        if (is_array($reference) && ($reference['as_of'] ?? null) === $journey['last'] && is_numeric($reference['price'] ?? null)) {
            $price = (float) $reference['price'];
            if (is_finite($price) && $price > 0 && $price < 10000000) $costs[] = array('price' => $price, 'date' => $reference['as_of'], 'current' => true);
        }
        $history = array();
        foreach (array_slice((array) ($journey['cost_history'] ?? array()), 0, 16) as $item) {
            if (!is_array($item) || !in_array($item['date'] ?? null, $dates, true) || !is_numeric($item['price'] ?? null)) continue;
            $price = (float) $item['price'];
            if (!is_finite($price) || $price <= 0 || $price >= 10000000 || ($history && $item['date'] <= $history[count($history) - 1]['date'])) continue;
            $history[] = array('date' => $item['date'], 'price' => $price, 'current' => false);
        }
        if ($history) $costs = $history;
        $events = array();
        $actions = array('buy' => '买入', 'add' => '加仓', 'reduce' => '减仓', 'sell' => '卖出');
        foreach (array_slice((array) ($journey['events'] ?? array()), 0, 16) as $event) {
            if (!is_array($event) || !self::journey_date($event['date'] ?? null) || !is_string($event['action'] ?? null) || !isset($actions[$event['action']])
                || $event['date'] < $journey['first'] || $event['date'] > $journey['last']) continue;
            $event['label'] = $actions[$event['action']];
            $events[] = $event;
        }
        $figure = '<figure>' . self::journey_plot($prices, $dates, $costs, $events, $journey, 720)
            . self::journey_plot($prices, $dates, $costs, $events, $journey, 360)
            . '<figcaption><span>截至 ' . esc_html($journey['last']) . ' · 未复权</span><a class="roliyal-journey-market" href="' . esc_url($url) . '">查看 Markets 历程</a></figcaption></figure>';
        $label_indices = array_unique(array(0, (int) round((count($prices) - 1) / 2), count($prices) - 1));
        $only_buy_date = count($events) === 1 && $events[0]['action'] === 'buy' && !isset($events[0]['price'])
            && in_array(array_search($events[0]['date'], $dates, true), $label_indices, true);
        if ($events && !$only_buy_date) {
            $figure .= '<ol class="roliyal-journey-events">';
            foreach ($events as $event) {
                $detail = $event['label'];
                if (is_numeric($event['price'] ?? null) && is_finite((float) $event['price']) && (float) $event['price'] > 0) $detail .= ' ' . number_format((float) $event['price'], 2, '.', '') . ' 元';
                $figure .= '<li><time datetime="' . esc_attr($event['date']) . '">' . esc_html(str_replace('-', '.', $event['date']))
                    . '</time><span>' . esc_html($detail) . '</span></li>';
            }
            $figure .= '</ol>';
        }
        return $figure;
    }

    private static function journey_plot($prices, $dates, $costs, $events, $journey, $width) {
        $count = count($prices);
        $bounds = array_merge($prices, array_column($costs, 'price'));
        $minimum = min($bounds);
        $range = max(0.5, max($bounds) - $minimum);
        $left = 34;
        $right = $width - 34;
        $x = function ($index) use ($count, $left, $right) { return $left + ($right - $left) * $index / ($count - 1); };
        $y = function ($price) use ($minimum, $range) { return 154 - 106 * ($price - $minimum) / $range; };
        $class = $width === 360 ? 'roliyal-journey-mobile' : 'roliyal-journey-desktop';
        $svg = '<svg class="' . $class . '" viewBox="0 0 ' . $width . ' 220" role="img" aria-label="' . esc_attr('持有期收盘价，' . $journey['first'] . '至' . $journey['last'] . '，首日' . $prices[0] . '元，末日' . $prices[$count - 1] . '元；成本线表示已注明的成本参照，操作标记仅来自真实记录。') . '">';
        if ($costs) {
            $latest = $costs[count($costs) - 1];
            $label = $latest['current'] ? '当前成本 ' : '记录成本 ';
            $label .= number_format($latest['price'], 2, '.', '');
            $svg .= '<text class="roliyal-journey-cost-label" x="' . $left . '" y="24">' . esc_html($label) . '</text>';
            if ($latest['current']) {
                $svg .= '<path class="roliyal-journey-cost" d="' . sprintf('M%d %.2FH%d', $left, $y($latest['price']), $right) . '"/>';
            } else {
                $path = '';
                foreach ($costs as $item) {
                    $index = array_search($item['date'], $dates, true);
                    $path .= $path === '' ? sprintf('M%.2F %.2F', $x($index), $y($item['price'])) : sprintf('H%.2FV%.2F', $x($index), $y($item['price']));
                }
                $svg .= '<path class="roliyal-journey-cost" d="' . $path . 'H' . $right . '"/>';
            }
        }
        $svg .= '<path d="M' . $left . ' 160H' . $right . '" class="roliyal-journey-axis"/>';
        $points = array();
        foreach ($prices as $index => $price) $points[] = sprintf('%.2F,%.2F', $x($index), $y($price));
        $svg .= '<path class="roliyal-journey-area" d="M' . $left . ' 160L' . esc_attr(str_replace(' ', 'L', implode(' ', $points))) . 'L' . $right . ' 160Z"/>';
        $svg .= '<polyline class="roliyal-journey-prices" points="' . esc_attr(implode(' ', $points)) . '"/>';
        $labels = array_unique(array_map(function ($i) use ($count) { return (int) round($i * ($count - 1) / 2); }, array(0, 1, 2)));
        foreach ($prices as $index => $price) {
            $svg .= '<circle class="roliyal-journey-point' . ($index === $count - 1 ? ' is-latest' : '') . '" cx="' . sprintf('%.2F', $x($index)) . '" cy="' . sprintf('%.2F', $y($price)) . '" r="' . ($index === $count - 1 ? 4 : 2.5) . '"/>';
            if (!in_array($index, $labels, true)) continue;
            $anchor = $index === 0 ? 'start' : ($index === $count - 1 ? 'end' : 'middle');
            $day = $dates[$index] ?? ($index === 0 ? $journey['first'] : ($index === $count - 1 ? $journey['last'] : ''));
            $svg .= '<text class="roliyal-journey-value" text-anchor="' . $anchor . '" x="' . sprintf('%.2F', $x($index)) . '" y="' . sprintf('%.2F', $y($price) - 12) . '">' . number_format($price, 2, '.', '') . '</text>';
            if ($day !== '') $svg .= '<text class="roliyal-journey-date" text-anchor="' . $anchor . '" x="' . sprintf('%.2F', $x($index)) . '" y="183">' . esc_html(str_replace('-', '/', substr($day, 5))) . '</text>';
        }
        $event_labels = array();
        foreach ($events as $event) {
            $index = array_search($event['date'], $dates, true);
            if ($index === false || !in_array($index, $labels, true)) continue;
            $event_labels[$index][] = $event['label'];
        }
        foreach ($event_labels as $index => $words) {
            $anchor = $index === 0 ? 'start' : ($index === $count - 1 ? 'end' : 'middle');
            $svg .= '<text class="roliyal-journey-event" text-anchor="' . $anchor . '" x="' . sprintf('%.2F', $x($index)) . '" y="207">' . esc_html(implode(' · ', array_unique($words))) . '</text>';
        }
        return $svg . '</svg>';
    }

    private static function signature($id, $page_id, $password_hash) {
        return hash_hmac('sha256', 'echoes-draft|' . Crolord_Personal_Agent::scope($page_id) . '|' . $id . '|' . $password_hash, wp_salt('auth'));
    }

    public static function draft_preview($agent, $page_id, $password_hash) {
        $id = absint($agent['draft_id'] ?? 0);
        if (!$id || !self::draft($id)) return null;
        return add_query_arg(array('p' => $id, self::PREVIEW => self::signature($id, $page_id, $password_hash)), home_url('/'));
    }

    public static function stock_publication_url($id, $revision, $page_id, $password_hash) {
        return add_query_arg(array('p' => $id, self::STOCK_REVISION => $revision, self::PREVIEW =>
            self::signature($id . ':' . $revision, $page_id, $password_hash)), home_url('/'));
    }

    public static function preview_id($page_id, $password_hash) {
        return self::validate_preview($_GET['p'] ?? null, $_GET[self::PREVIEW] ?? null, $page_id, $password_hash);
    }

    private static function validate_preview($id, $token, $page_id, $password_hash) {
        $id = self::signed_preview_id($id, $token, $page_id, $password_hash);
        return $id && self::draft($id) ? $id : 0;
    }

    private static function signed_preview_id($id, $token, $page_id, $password_hash) {
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token) || !is_string($id) || !ctype_digit($id) || !(int) $id) return 0;
        return hash_equals(self::signature((int) $id, $page_id, $password_hash), $token) ? (int) $id : 0;
    }

    public static function is_draft_publish_request($text) {
        return preg_match('/^(?:请\h*)?(?:直接发布|立即发布|确认发布|发布这篇(?:草稿|文章|手记)?|发布草稿|更新原手记|发布更新)[吧。！!\s]*$/uD', trim($text)) === 1;
    }

    private static function publication_server() {
        $policy = Crolord_Personal_Agent::config()['policy'];
        $tools = array('get_editable_content', 'update_content');
        foreach (Crolord_Echoes_Account::servers() as $server) {
            if (empty($server['wordpress_media']) || !preg_match('/^rlm_[a-f0-9]{64}$/D', $server['token'])
                || array_diff($tools, $server['tools'])) continue;
            $rules = $policy[$server['id']] ?? array();
            if (($rules['get_editable_content']['url'] ?? '') === $server['url']
                && ($rules['update_content']['url'] ?? '') === $server['url']) return $server;
        }
        return new WP_Error('publication_mcp_policy', 'Roliyal MCP 需要启用本篇草稿的读取和发布工具。');
    }

    private static function publication_mcp($server, $name, $arguments) {
        $request = new WP_REST_Request('POST', '/roliyal-mcp/v1/mcp');
        $request->set_header('Authorization', 'Bearer ' . $server['token']);
        $request->set_header('Content-Type', 'application/json');
        $request->set_header('Accept', 'application/json, text/event-stream');
        $request->set_header('MCP-Protocol-Version', '2025-06-18');
        $request->set_body(wp_json_encode(array('jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => array('name' => $name, 'arguments' => $arguments))));
        $user_id = get_current_user_id();
        try {
            $response = rest_do_request($request);
        } finally {
            // The MCP permission callback acts as the token's WordPress account.
            if ($user_id !== get_current_user_id()) wp_set_current_user($user_id);
        }
        if (is_wp_error($response)) return $response;
        $data = $response->get_data();
        $result = $data['result'] ?? array();
        if ($response->get_status() === 200 && ($result['isError'] ?? null) === false && is_array($result['structuredContent'] ?? null)) {
            return $result['structuredContent'];
        }
        $reason = $data['message'] ?? $data['error']['message'] ?? $result['content'][0]['text'] ?? '';
        return new WP_Error('publication_mcp_error', $reason ? sanitize_text_field($reason) : 'Roliyal MCP 暂未完成发布操作。');
    }

    private static function stock_note_has_first_person($post) {
        $layout = self::layout($post->post_content);
        if (($layout['skill'] ?? '') !== 'market-analyst') return false;
        $copy = implode("\n", array($post->post_title, $post->post_excerpt, wp_strip_all_tags($post->post_content), $layout['summary'] ?? ''));
        if (strpos(html_entity_decode($copy, ENT_QUOTES | ENT_HTML5, 'UTF-8'), '我') !== false) return true;
        $tags = new WP_HTML_Tag_Processor($post->post_content);
        while ($tags->next_tag()) {
            foreach (array('title', 'alt', 'aria-label') as $name) {
                $value = $tags->get_attribute($name);
                if (is_string($value) && strpos($value, '我') !== false) return true;
            }
        }
        return false;
    }

    public static function draft_publication($link, $page_id, $password_hash, $session, $confirm = null) {
        if (!Crolord_Personal_Agent::enabled() || $session === '') return new WP_Error('publication_forbidden', '请先解锁 Echoes。');
        $url = strlen($link) <= 800 ? wp_parse_url($link) : false;
        $home = wp_parse_url(home_url('/'));
        if (!$url || empty($url['query']) || ($url['host'] ?? '') !== ($home['host'] ?? '') ||
            ($url['scheme'] ?? '') !== ($home['scheme'] ?? '') || ($url['port'] ?? null) !== ($home['port'] ?? null)) {
            return new WP_Error('publication_target', '请从原对话打开可核验的 WordPress 草稿。');
        }
        parse_str($url['query'], $args);
        if (isset($args[self::STOCK_REVISION])) {
            $id = $args['p'] ?? null;
            $revision = $args[self::STOCK_REVISION];
            $token = $args[self::PREVIEW] ?? null;
            if (!is_string($id) || !ctype_digit($id) || !(int) $id || !is_string($revision)
                || !ctype_digit($revision) || !(int) $revision || !is_string($token)
                || !hash_equals(self::signature($id . ':' . $revision, $page_id, $password_hash), $token)) {
                return new WP_Error('publication_target', '请从原对话或交易记录打开待发布的修订。');
            }
            return self::publish_stock_revision((int) $id, (int) $revision, $page_id, $session, $confirm);
        }
        $id = self::signed_preview_id($args['p'] ?? null, $args[self::PREVIEW] ?? null, $page_id, $password_hash);
        $post = $id ? get_post($id) : null;
        if (!self::managed($post) || $post->post_password !== '' || !in_array($post->post_status, array('draft', 'publish'), true)) {
            return new WP_Error('publication_target', '这篇文章已不在可发布的草稿中，请核对原稿。');
        }
        if ($post->post_status === 'draft' && self::stock_note_has_first_person($post)) {
            return new WP_Error('publication_stock_voice', '这篇股票手记还含「我」。请先把相关句子改成省略主语的写法。');
        }
        $server = self::publication_server();
        if (is_wp_error($server)) return $server;
        $base = 'echoes-publication|' . $page_id . '|' . $id . '|' . hash('sha256', $session . '|' . $server['url'] . '|' . $server['token']) . '|';
        if ($confirm === null) {
            $current = self::publication_mcp($server, 'get_editable_content', array('id' => $id));
            if (is_wp_error($current)) return $current;
            if (($current['status'] ?? '') === 'publish' && (int) ($current['id'] ?? 0) === $id) return self::published_article($current);
            $version = $current['revision'] ?? '';
            if ((int) ($current['id'] ?? 0) !== $id || ($current['status'] ?? '') !== 'draft' ||
                !is_string($version) || !preg_match('/^[a-f0-9]{64}$/D', $version)) {
                return new WP_Error('publication_changed', '请重新核对原稿的状态。');
            }
            $title = trim(wp_strip_all_tags($current['title'] ?? ''));
            return array('status' => 'draft', 'title' => $title ?: '无标题草稿', 'version' => $version,
                'confirmation' => wp_create_nonce($base . $version));
        }
        $expected = $confirm['version'] ?? '';
        if (!preg_match('/^[a-f0-9]{64}$/D', $expected) || !wp_verify_nonce($confirm['nonce'] ?? '', $base . $expected)) {
            return new WP_Error('publication_confirmation', '请重新打开发布确认。');
        }
        $lock = self::post_write_lock($id);
        if (!$lock) return new WP_Error('publication_busy', '原稿正在保存，请稍后再确认发布。');
        try {
            $current = self::publication_mcp($server, 'get_editable_content', array('id' => $id));
            if (is_wp_error($current)) return $current;
            if ((int) ($current['id'] ?? 0) !== $id) return new WP_Error('publication_target', 'MCP 返回的原稿标识不一致。');
            if (($current['status'] ?? '') === 'publish') return self::published_article($current);
            if (($current['status'] ?? '') !== 'draft' || !hash_equals($expected, (string) ($current['revision'] ?? ''))) {
                return new WP_Error('publication_changed', '草稿有更新，请核对新版本后再次确认。');
            }
            $date = get_post_datetime(get_post($id));
            if ($date && $date->getTimestamp() > time()) return new WP_Error('publication_future', '这篇草稿的日期在未来，请先核对文章日期。');
            $saved = self::publication_mcp($server, 'update_content', array('id' => $id, 'revision' => $expected, 'status' => 'publish'));
            if (is_wp_error($saved)) return $saved;
            $published = self::publication_mcp($server, 'get_editable_content', array('id' => $id));
            if (is_wp_error($published) || (int) ($published['id'] ?? 0) !== $id || ($published['status'] ?? '') !== 'publish') {
                return new WP_Error('publication_readback', '未能读回已发布状态，请查看原稿。');
            }
            return self::published_article($published);
        } finally {
            delete_option($lock);
        }
    }

    private static function published_article($post) {
        return array('status' => 'publish', 'title' => trim(wp_strip_all_tags($post['title'] ?? '')),
            'url' => get_permalink((int) $post['id']));
    }

    private static function publish_stock_revision($id, $revision_id, $page_id, $session, $confirm) {
        $server = self::publication_server();
        if (is_wp_error($server)) return $server;
        $lock = $confirm === null ? '' : self::post_write_lock($id);
        if ($confirm !== null && !$lock) return new WP_Error('publication_busy', '原手记正在保存，请稍后再确认。');
        try {
            $post = get_post($id);
            $revision = wp_get_post_revision($revision_id);
            $pending = $post ? get_post_meta($id, '_crolord_stock_revision', true) : null;
            if (!self::managed($post) || $post->post_status !== 'publish' || $post->post_password !== ''
                || (int) $post->post_author !== (int) Crolord_Personal_Agent::config()['owner']
                || !is_array($pending) || (int) ($pending['id'] ?? 0) !== $revision_id
                || !$revision || (int) $revision->post_parent !== $id
                || (self::layout($revision->post_content)['skill'] ?? '') !== 'market-analyst') {
                return new WP_Error('publication_target', '这篇手记的待发布修订已变化，请重新打开交易记录。');
            }
            if (self::stock_note_has_first_person($revision)) {
                return new WP_Error('publication_stock_voice', '这篇股票手记还含「我」，请先改成省略主语的写法。');
            }
            $content = wp_kses_post($revision->post_content);
            $content_applied = $post->post_content === $content || $post->post_content === $revision->post_content;
            if (!$content_applied && !hash_equals((string) ($pending['base'] ?? ''), hash('sha256', $post->post_content))) {
                return new WP_Error('publication_changed', '原手记已有更新，请核对最新版后重新准备卖出记录。');
            }
            // An editor's later title takes precedence over the proposed stock revision title.
            $title = ($pending['title_base'] ?? null) === hash('sha256', $post->post_title) ? $revision->post_title : $post->post_title;
            $applied = $content_applied && $title === $post->post_title;
            $current = self::publication_mcp($server, 'get_editable_content', array('id' => $id));
            if (is_wp_error($current)) return $current;
            if ((int) ($current['id'] ?? 0) !== $id || ($current['status'] ?? '') !== 'publish'
                || !empty($current['truncated']) || ($current['content'] ?? null) !== $post->post_content
                || ($current['title'] ?? null) !== $post->post_title
                || !is_string($current['revision'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $current['revision'])) {
                return new WP_Error('publication_changed', '无法核对原手记的当前内容，请刷新后重试。');
            }
            $version = hash('sha256', $current['revision'] . '|' . $revision_id . '|' . hash('sha256', $content) . '|' . hash('sha256', $title));
            $nonce = 'echoes-stock-publication|' . $page_id . '|' . $id . '|' . hash('sha256', $session . '|' . $server['url'] . '|' . $server['token']) . '|';
            if ($confirm === null && !$applied) {
                return array('status' => 'revision', 'title' => wp_strip_all_tags($title), 'version' => $version,
                    'confirmation' => wp_create_nonce($nonce . $version), 'stock_update' => true);
            }
            if (!$applied) {
                if (!hash_equals($version, $confirm['version'] ?? '') || !wp_verify_nonce($confirm['nonce'] ?? '', $nonce . $version)) {
                    return new WP_Error('publication_confirmation', '原手记或修订已变化，请重新打开发布确认。');
                }
                $fields = array('id' => $id, 'revision' => $current['revision'], 'content' => $content, 'status' => 'publish');
                if ($title !== $post->post_title) $fields['title'] = $title;
                $saved = self::publication_mcp($server, 'update_content', $fields);
                if (is_wp_error($saved)) return $saved;
                $current = self::publication_mcp($server, 'get_editable_content', array('id' => $id));
                if (is_wp_error($current) || (int) ($current['id'] ?? 0) !== $id || ($current['status'] ?? '') !== 'publish'
                    || !empty($current['truncated']) || ($current['content'] ?? null) !== $content || ($current['title'] ?? null) !== $title) {
                    return new WP_Error('publication_readback', '暂未核对到公开手记的新版标题和正文，请重新核对发布结果。');
                }
            }
            if (!Crolord_Market_Red_Packet::restore($id, $revision_id)) {
                return new WP_Error('publication_packet', '原手记已更新，红包口令暂未保存。可重新核对，或在后台设置本篇红包。');
            }
            return self::published_article($current) + array('stock_update' => true);
        } finally {
            if ($lock) delete_option($lock);
        }
    }

    public static function market_draft_reference($message, $linked, $page_id, $password_hash) {
        $explicit = preg_match('/日期|截止日|行情|收盘|日\s*K/iu', $message)
            && preg_match('/(?:修正|校正|更新|刷新).{0,18}(?:WordPress\s*)?草稿\s*(?:ID\s*[:：]?\s*|#)\s*(\d{1,12})/iu', $message, $target);
        $id = 0;
        if ($explicit) {
            $id = (int) $target[1];
            if (!current_user_can('edit_post', $id) || !self::draft($id)) return new WP_Error('agent_market_draft', '请打开可编辑的 WordPress 股票草稿后再修正日期。');
        } elseif (is_string($linked) && strlen($linked) < 800 && !preg_match('/另写|另建|新写|新建|另一篇|新文章/u', $message)) {
            $query = wp_parse_url($linked, PHP_URL_QUERY);
            if (is_string($query)) {
                parse_str($query, $args);
                $id = self::validate_preview($args['p'] ?? null, $args[self::PREVIEW] ?? null, $page_id, $password_hash);
            }
        }
        if (!$id) return null;
        $post = get_post($id);
        $layout = self::layout($post->post_content);
        if (($layout['skill'] ?? '') === 'market-analyst' && !empty($layout['symbol'])) return array('post' => $post, 'explicit' => (bool) $explicit);
        return $explicit ? new WP_Error('agent_market_draft', '指定草稿缺少可核对的 Markets 标的。') : null;
    }

    private static function draft($id) {
        $post = get_post($id);
        return $post && $post->post_type === 'post' && $post->post_status === 'draft' && $post->post_password === '';
    }

    public static function diagram($attributes) {
        $encoded = $attributes['data'] ?? '';
        $caption = $attributes['caption'] ?? '';
        if ($encoded !== '' && function_exists('crolord_architecture_clean')) {
            $svg = strlen($encoded) <= 175000 ? base64_decode($encoded, true) : false;
            if (!is_string($svg) || !preg_match('/^<svg\s[^>]*\bviewBox\s*=/i', $svg)
                || preg_match('/url\s*\(/i', html_entity_decode($svg, ENT_QUOTES | ENT_HTML5, 'UTF-8'))) return '';
            $svg = preg_replace_callback('/^<svg\b[^>]*>/i', function ($opening) use ($caption) {
                $opening = preg_replace('/\s+(?:class|role|aria-label)\s*=\s*([\'"]).*?\1/is', '', $opening[0]);
                return substr($opening, 0, -1) . ' class="crolord-architecture-vector" role="img" aria-label="' . esc_attr($caption ?: '架构图') . '">';
            }, $svg, 1);
            $diagram = crolord_architecture_clean($svg);
            return $diagram === '' ? '' : self::figure($diagram, $caption);
        }
        if (!function_exists('crolord_architecture_svg')) return '';
        $source = $attributes['source'] ?? null;
        if (!is_string($source) || !preg_match('/^[a-z0-9-]{1,160}$/D', $source)) return '';
        $post = get_page_by_path($source, OBJECT, 'post');
        if (!$post || $post->post_status !== 'publish' || $post->post_password !== '') return '';
        $diagram = crolord_architecture_svg($post->ID);
        return $diagram === '' ? '' : self::figure($diagram, $caption ?: $post->post_title);
    }

    private static function figure($diagram, $caption) {
        return '<figure class="roliyal-article-diagram"><div>' . $diagram . '</div>'
            . ($caption ? '<figcaption>' . esc_html($caption) . '</figcaption>' : '') . '</figure>';
    }
}

add_action('wp_after_insert_post', array('Crolord_Article', 'schedule_stock_chart_close'), 20, 2);
add_action(Crolord_Article::STOCK_CHART_CLOSE_HOOK, array('Crolord_Article', 'settle_stock_chart_close'));
