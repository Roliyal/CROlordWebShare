<?php
if (!defined('ABSPATH')) exit;

final class Crolord_Stock_Trade {
    private const PRICE = '(\d{1,7}(?:\.\d{1,4})?)(?![\d.])';
    private const STATES = array('持有' => 'holding', '减仓' => 'reduced', '清仓' => 'closed');

    public static function material($text, DateTimeImmutable $article, $entry = null) {
        $origin = preg_match('/(?:模拟|测试)(?:买入|成交|交易|记录|手记|清仓)|这(?:笔|次)(?:是)?测试/u', $text) ? 'simulation' : null;
        if (preg_match('/^本次操作[：:]\h*加仓\h*$/mu', $text)) {
            return array_filter(array('operation' => 'add', 'state' => 'holding', 'entry' => $entry, 'origin' => $origin,
                'cost' => self::price($text, '^每股成本[：:]\h*'),
                'add_date' => Crolord_Stock_Data::material_date($text, '(?:^|\n)加仓日期[：:]\h*', '', $article),
                'add_price' => self::price($text, '^实际加仓价[：:]\h*'),
                'after_cost' => self::price($text, '^加仓后每股成本[：:]\h*')));
        }
        $state = '';
        if (preg_match('/^本次操作[：:]\h*买入\h*$/mu', $text)) $state = 'holding';
        if (preg_match('/^本次状态[：:]\h*(持有|减仓|清仓|部分卖出|全部卖出)\h*$/mu', $text, $field)) {
            $state = self::STATES[$field[1]] ?? ($field[1] === '部分卖出' ? 'reduced' : 'closed');
        }
        $clauses = preg_split('/[。！？；\n]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        $confirmed = array_filter($clauses, function ($clause) {
            return !preg_match('/如果|假如|打算|计划|准备|考虑|想要|还没|尚未|并未|没有|没|未来|若|(?:未|不)(?:买入|卖出|减仓|清仓)/u', $clause);
        });
        $facts = implode("\n", $confirmed);
        if ($state === '') {
            if (preg_match('/(?:清仓|全部卖出|卖完|已离场|卖出.{0,8}离场)/u', $facts)) $state = 'closed';
            elseif (preg_match('/(?:减仓|部分卖出|卖出(?:一半|部分)|卖了(?:一半|部分))/u', $facts)) $state = 'reduced';
            elseif (preg_match('/(?:已(?:经)?卖出|卖出了|卖出\h*\d|(?:日|号)\h*(?:我\h*)?(?:卖出|卖了))/u', $facts)) $state = 'sold';
            elseif ($entry || preg_match('/买入|建仓|加仓|继续持有|仍(?:然|在)?持有|持仓中|格局中/u', $facts) || preg_match('/还没卖|目前没卖|尚未卖出/u', $text)) $state = 'holding';
        }
        $buy_price = self::price($text, '^实际买入均价[：:]\h*') ?: self::price($facts, '(?:实际)?买入(?:均价|价)\h*(?:为|是|[：:])?\h*');
        if (!$buy_price && preg_match('/(?:以|按)\h*' . self::PRICE . '\h*元\h*(?:首次)?买入/u', $facts, $buy)) $buy_price = self::positive($buy[1]);
        $cost = self::price($text, '^每股成本[：:]\h*') ?: self::price($facts, '(?:持仓成本|成本(?:价)?)\h*(?:为|是|[：:])?\h*') ?: $buy_price;
        $position = preg_match('/(?:半仓|满仓|全仓|[一二三四五六七八九1-9]成仓)/u', $facts, $match) ? $match[0] : null;
        $data = array_filter(array('state' => $state, 'entry' => $entry, 'buy_price' => $buy_price, 'cost' => $cost, 'position' => $position, 'origin' => $origin));
        if ($state && $state !== 'holding') {
            $sale = self::price($facts, '(?:实际卖出均价|卖出均价|卖出价|卖价)\h*(?:为|是|[：:])?\h*');
            if (!$sale && preg_match('/(?:以|按)\h*' . self::PRICE . '\h*元[^。\n；]{0,14}(?:卖出|清仓|减仓)/u', $facts, $price)) $sale = self::positive($price[1]);
            if (!$sale) $sale = self::price($facts, '(?:卖出|清仓)(?:均价|价)?[：:]\h*');
            $sale_day = Crolord_Stock_Data::material_date($facts, '(?:卖出日|卖出日期|清仓日)[：:]\h*', '', $article)
                ?: Crolord_Stock_Data::material_date($facts, '(?<![\d/.-])', '\h*[，,]?\h*(?:我\h*)?(?:(?:按|以)\h*[\d.]+\h*元\h*)?(?:卖出|减仓|清仓|离场)', $article);
            $sale_time = preg_match('/^成交时间[：:]\h*((?:[01]\d|2[0-3]):[0-5]\d)\h*$/mu', $facts, $clock) ? $clock[1] : null;
            $data += array_filter(array('sale' => $sale, 'sale_date' => $sale_day, 'sale_time' => $sale_time));
        }
        return $data;
    }

    private static function price($text, $prefix) {
        return preg_match('~(?:' . $prefix . ')' . self::PRICE . '~mu', $text, $match) ? self::positive($match[1]) : null;
    }

    private static function positive($value) {
        return is_numeric($value) && (float) $value > 0 && (float) $value < 10000000 ? rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.') : null;
    }

    public static function session_checks($trade, $bars) {
        $checks = array();
        $events = array('buy' => array($trade['entry'] ?? '', $trade['buy_price'] ?? null));
        if (!empty($trade['add_date'])) $events['add'] = array($trade['add_date'], $trade['add_price'] ?? null);
        if (!empty($trade['sale_date'])) $events['sale'] = array($trade['sale_date'], $trade['sale'] ?? null);
        $days = array_column($bars, null, 0);
        foreach ($events as $type => $event) {
            list($day, $price) = $event;
            $bar = $days[$day] ?? array();
            $price = self::positive($price);
            $status = $day === '' ? 'date_missing' : 'session_missing';
            $high = self::positive($bar[2] ?? null);
            $low = self::positive($bar[3] ?? null);
            if ($high !== null && $low !== null && $low <= $high) {
                $status = $price === null ? 'price_missing' : ($price >= $low && $price <= $high ? 'in_range' : 'outside_range');
            }
            $checks[$type] = array('day' => $day, 'price' => $price, 'status' => $status, 'low' => $low, 'high' => $high);
        }
        return $checks;
    }

    public static function review_text($checks) {
        $lines = array();
        foreach (array('buy' => '买入', 'add' => '加仓', 'sale' => '卖出') as $type => $label) {
            $check = $checks[$type] ?? array();
            switch ($check['status'] ?? '') {
                case 'date_missing': $lines[] = $label . '日期待补。'; break;
                case 'session_missing': $lines[] = $label . '日行情暂未核对。'; break;
                case 'price_missing': $lines[] = $label . '日行情已核对，实际成交价待补。'; break;
                case 'in_range': $lines[] = $label . '记录价在对应交易日的价格范围内。'; break;
                case 'outside_range': $lines[] = $label . '记录价超出当日价格范围，请核对成交记录。'; break;
            }
        }
        return implode('', $lines);
    }

    public static function add_cost_error($prior_cost, $add_price, $after_cost) {
        $prior_cost = self::positive($prior_cost);
        $add_price = self::positive($add_price);
        $after_cost = self::positive($after_cost);
        if ($prior_cost === null || $add_price === null || $after_cost === null) return '';

        // The weighted average is bounded by both prices, including rounded endpoints.
        $low = min($prior_cost, $add_price);
        $high = max($prior_cost, $add_price);
        if ($after_cost >= $low && $after_cost <= $high) return '';
        return sprintf('加仓后每股成本应在 %s 至 %s 元之间。请按同一口径核对。', $low, $high);
    }

    public static function published_holdings($author) {
        $author = (int) $author;
        if ($author < 1 || !function_exists('fieldnotes_market_symbol')) return array();
        $cache_key = 'crolord_published_holdings_' . $author;
        $cached = get_transient($cache_key);
        if (is_array($cached)) return $cached;

        $posts = get_posts(array('post_type' => 'post', 'author' => $author, 'has_password' => false,
            'post_status' => 'publish', 'numberposts' => -1, 'meta_key' => '_fieldnotes_stock_code',
            'update_post_term_cache' => false));
        $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Shanghai')))->format('Y-m-d');
        $latest = array();
        foreach ($posts as $post) {
            if ($post->post_type !== 'post' || $post->post_status !== 'publish' || $post->post_password !== '' || (int) $post->post_author !== $author
                || get_post_meta($post->ID, '_fieldnotes_sample_key', true)) continue;
            $layout = Crolord_Article::layout($post->post_content);
            $trade = $layout['trade'] ?? null;
            if (($layout['skill'] ?? '') !== 'market-analyst' || !empty($layout['demo']) || !is_array($trade)
                || ($trade['origin'] ?? '') === 'simulation'
                || !in_array($trade['state'] ?? '', array('holding', 'reduced', 'sold', 'closed'), true)) continue;
            $symbol = fieldnotes_market_symbol($layout['symbol'] ?? '');
            if (is_wp_error($symbol) || $symbol['canonical'] === 'SH000001') continue;

            $entry = self::holding_day($trade['entry'] ?? '');
            if ($entry === '' || $entry > $today) continue;
            $day = max($entry, self::holding_day($trade['add_date'] ?? ''), self::holding_day($trade['sale_date'] ?? ''));
            if ($day > $today) continue;
            $key = array($entry, $day, (int) $post->ID);
            $code = $symbol['canonical'];
            if (isset($latest[$code]) && $latest[$code]['key'] >= $key) continue;
            $cost = self::positive($trade['cost'] ?? null);
            if ($cost === null && empty($trade['add_date'])) $cost = self::positive($trade['buy_price'] ?? null);
            // A close must be selected before excluding inactive rows, even if its cost is missing.
            $latest[$code] = array('key' => $key, 'state' => $trade['state'], 'cost' => $cost);
        }
        uasort($latest, static function ($left, $right) { return $right['key'] <=> $left['key']; });
        $positions = array();
        foreach ($latest as $symbol => $row) {
            if ($row['state'] === 'closed') continue;
            $positions[] = array('symbol' => $symbol, 'cost' => $row['cost'] === null ? null : (float) $row['cost']);
            if (count($positions) === 3) break;
        }
        set_transient($cache_key, $positions, 30);
        return $positions;
    }

    private static function holding_day($value) {
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) return '';
        return $value;
    }

    public static function invalidate_published_holdings($post_id, $post, $update = false, $before = null) {
        if (wp_is_post_revision($post_id)) return;
        $authors = array();
        foreach (array($post, $before) as $record) {
            if (!$record instanceof WP_Post || $record->post_type !== 'post' || $record->post_status !== 'publish') continue;
            if ((Crolord_Article::layout($record->post_content)['skill'] ?? '') === 'market-analyst') {
                $authors[(int) $record->post_author] = true;
            }
        }
        foreach (array_keys($authors) as $author) delete_transient('crolord_published_holdings_' . $author);
        if ($authors && function_exists('crolord_public_cache_sections')) crolord_public_cache_sections(array('archive'), true);
    }

    private static function record($post, $author, $symbol = null) {
        if (!$post || $post->post_type !== 'post' || (int) $post->post_author !== (int) $author || $post->post_password !== ''
            || !in_array($post->post_status, array('draft', 'publish'), true) || get_post_meta($post->ID, '_fieldnotes_sample_key', true)) return null;
        $layout = Crolord_Article::layout($post->post_content);
        if (!empty($layout['demo'])) return null;
        $series = $layout['symbol'] ?? get_post_meta($post->ID, '_fieldnotes_stock_code', true);
        if (!$symbol && function_exists('fieldnotes_market_symbol')) $symbol = fieldnotes_market_symbol($series);
        if (!is_array($symbol) || !in_array($series, array($symbol['canonical'], $symbol['code']), true)) return null;
        $date = get_post_datetime($post);
        if (!$date) return null;
        $trade = $layout['trade'] ?? null;
        if (!is_array($trade)) {
            $text = wp_strip_all_tags(preg_replace('~</(?:p|li|dd)>~i', "\n", strip_shortcodes($post->post_content)));
            $entry = Crolord_Stock_Data::date_scope($text, $date, $date)['entry'];
            $trade = self::material($text, $date, $entry);
        }
        if (!in_array($trade['state'] ?? '', array('holding', 'reduced', 'sold', 'closed'), true)) return null;
        return array('post' => $post, 'trade' => $trade, 'symbol' => $symbol['canonical']);
    }

    public static function records($author, $page_id, $password_hash, $page, $pinned) {
        $size = 24;
        $posts = get_posts(array('post_type' => 'post', 'author' => $author, 'has_password' => false,
            'post_status' => array('draft', 'publish'), 'numberposts' => $size + 1, 'offset' => $size * $page,
            'orderby' => array('modified' => 'DESC', 'ID' => 'DESC'), 'meta_key' => '_fieldnotes_stock_code'));
        $more = count($posts) > $size;
        $posts = array_slice($posts, 0, $size);
        if ($pinned && !in_array($pinned, array_map('intval', array_column($posts, 'ID')), true)) {
            $posts[] = get_post($pinned);
        }
        $rows = array();
        foreach ($posts as $post) {
            $record = self::record($post, $author);
            if (!$record) continue;
            $trade = $record['trade'];
            $pending = self::pending_revision($post);
            if ($pending) $trade = $pending['trade'];
            $url = $post->post_status === 'draft' ? Crolord_Article::draft_preview(array('draft_id' => (int) $post->ID), $page_id, $password_hash) : get_permalink($post);
            $rows[] = array('id' => (int) $post->ID, 'title' => wp_strip_all_tags(get_the_title($post)), 'symbol' => $record['symbol'],
                'url' => $url, 'trade' => array_intersect_key($trade, array_flip(array('state', 'entry', 'cost', 'entry_cost', 'add_date', 'add_price', 'sale', 'sale_date'))),
                'revision' => $pending ? add_query_arg('revision', $pending['id'], admin_url('revision.php')) : null,
                'publication' => $pending ? Crolord_Article::stock_publication_url((int) $post->ID, $pending['id'], $page_id, $password_hash) : null);
        }
        return array('records' => $rows, 'more' => $more);
    }

    public static function pending_revision($post) {
        $saved = get_post_meta($post->ID, '_crolord_stock_revision', true);
        if ($post->post_status !== 'publish' || !is_array($saved) || ($saved['base'] ?? '') !== hash('sha256', $post->post_content)) return null;
        $revision = wp_get_post_revision((int) ($saved['id'] ?? 0));
        if (!$revision || (int) $revision->post_parent !== (int) $post->ID) return null;
        $trade = Crolord_Article::layout($revision->post_content)['trade'] ?? null;
        return is_array($trade) && (!empty($trade['sale_date']) || !empty($trade['add_date']))
            ? array('id' => (int) $saved['id'], 'trade' => $trade) : null;
    }

    public static function marks($layout) {
        if (($layout['skill'] ?? '') !== 'market-analyst' || !is_array($layout['trade'] ?? null)) return array();
        $trade = $layout['trade'];
        $sides = array('B' => array_merge(array($trade['entry'] ?? null), array_slice((array) ($layout['add_days'] ?? array()), -23), array($trade['add_date'] ?? null)),
            'S' => array_merge((array) ($layout['sale_days'] ?? array()), array($trade['sale_date'] ?? null)));
        $marks = array();
        foreach ($sides as $side => $days) {
            foreach (array_slice($days, -25) as $day) {
                if (!is_string($day) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $day, $parts)
                    || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) continue;
                $marks[$day . $side] = array('date' => $day, 'side' => $side);
            }
        }
        ksort($marks);
        return array_values($marks);
    }

    public static function market_marks($marks, $symbol) {
        $author = (int) Crolord_Personal_Agent::config()['owner'];
        if (!$author) return $marks;
        $statuses = Crolord_Personal_Agent::is_owner() ? array('publish', 'draft') : 'publish';
        $posts = get_posts(array('post_type' => 'post', 'author' => $author, 'post_status' => $statuses, 'has_password' => false,
            'numberposts' => 40, 'meta_query' => array(array('key' => '_fieldnotes_stock_code',
                'value' => array($symbol['canonical'], $symbol['code']), 'compare' => 'IN'))));
        $dates = array();
        foreach ($posts as $post) {
            if (!in_array($post->post_status, (array) $statuses, true) || !($record = self::record($post, $author, $symbol))) continue;
            $layout = Crolord_Article::layout($post->post_content);
            $layout['skill'] = 'market-analyst';
            $layout['trade'] = $record['trade'];
            foreach (self::marks($layout) as $mark) $dates[$mark['date'] . $mark['side']] = $mark;
        }
        ksort($dates);
        return array_merge($marks, array_values($dates));
    }

    public static function update_source($text, $trade, $author, $symbol, $linked = null) {
        if (!$author || (($trade['operation'] ?? '') !== 'add' && !in_array($trade['state'] ?? '', array('reduced', 'sold', 'closed'), true))) return array();
        $hint = 0;
        if (preg_match('/(?:原手记编号|原买入手记|买入原稿)[：:]\h*(?:#|ID\h*)?(\d{1,12})(?!\d)/iu', $text, $explicit)) $hint = (int) $explicit[1];
        elseif ($linked) $hint = (int) $linked->ID;
        if ($hint) {
            $record = self::record(get_post($hint), $author, $symbol);
            if (!$record || !self::matches($trade, $record)) return array('status' => 'unmatched');
            return self::pending_revision($record['post']) ? array('status' => 'pending') : $record;
        }
        $posts = get_posts(array('post_type' => 'post', 'author' => (int) $author, 'has_password' => false,
            'post_status' => array('draft', 'publish'), 'numberposts' => 40, 'orderby' => array('date' => 'DESC', 'ID' => 'DESC'),
            'meta_query' => array(array('key' => '_fieldnotes_stock_code', 'value' => array($symbol['canonical'], $symbol['code']), 'compare' => 'IN'))));
        $candidates = array();
        foreach ($posts as $post) {
            $record = self::record($post, $author, $symbol);
            if ($record && $record['trade']['state'] !== 'closed' && self::matches($trade, $record)) $candidates[] = $record;
        }
        if (count($candidates) !== 1) return array('status' => $candidates ? 'ambiguous' : 'unmatched');
        return self::pending_revision($candidates[0]['post']) ? array('status' => 'pending') : $candidates[0];
    }

    private static function matches($trade, $record) {
        $original = $record['trade'];
        $entry = $original['entry'] ?? null;
        if (!empty($trade['entry']) && $trade['entry'] !== $entry) return false;
        if (!empty($trade['buy_price']) && !empty($original['buy_price']) && self::positive($trade['buy_price']) !== self::positive($original['buy_price'])) return false;
        if (!empty($trade['cost']) && !empty($original['cost']) && self::positive($trade['cost']) !== self::positive($original['cost'])) return false;
        $adding = ($trade['operation'] ?? '') === 'add';
        if ($adding && !in_array($original['state'], array('holding', 'reduced'), true)) return false;
        if ($original['state'] === 'closed') {
            foreach (array('state', 'sale_date', 'sale_time') as $key) {
                if (($trade[$key] ?? null) !== ($original[$key] ?? null)) return false;
            }
            if (self::positive($trade['sale'] ?? null) !== self::positive($original['sale'] ?? null)) return false;
        }
        $day = $adding ? ($trade['add_date'] ?? '') : ($trade['sale_date'] ?? '');
        $latest = max($entry ?? '', $original['add_date'] ?? '', $original['sale_date'] ?? '');
        return $day === '' || $latest <= $day;
    }
}
