<?php
if (!defined('ABSPATH')) exit;

function crolord_holding_date($date) {
    return is_string($date) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
        && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $date : '';
}

function crolord_holding_price($value) {
    return is_numeric($value) && (float) $value > 0 && (float) $value < 10000000 ? (float) $value : null;
}

function crolord_article_holding($post) {
    if (!$post instanceof WP_Post || $post->post_type !== 'post' || $post->post_status !== 'publish'
        || $post->post_password !== '' || !class_exists('Crolord_Article') || !is_callable(array('Crolord_Article', 'layout'))) return null;

    $layout = Crolord_Article::layout($post->post_content);
    if (($layout['skill'] ?? '') !== 'market-analyst' || !is_array($layout['trade'] ?? null)) return null;
    $trade = $layout['trade'];
    $state = $trade['state'] ?? '';
    $cost = crolord_holding_price($trade['cost'] ?? null);
    $entry = crolord_holding_date($trade['entry'] ?? null);
    $symbol = fieldnotes_market_symbol($layout['symbol'] ?? '');
    if (!$entry || $cost === null || is_wp_error($symbol)) return null;

    $sale_date = crolord_holding_date($trade['sale_date'] ?? null);
    $add_date = crolord_holding_date($trade['add_date'] ?? null);
    $date = max($entry, $add_date, $sale_date);
    if ($state === 'closed') {
        $sale = crolord_holding_price($trade['sale'] ?? null);
        if (!$sale_date || $sale_date < max($entry, $add_date) || $sale === null) return null;
        return array('state' => 'closed', 'cost' => $cost, 'date' => $sale_date, 'price' => $sale);
    }
    // A sale of unknown size must not reopen an unconfirmed position.
    if (!in_array($state, array('holding', 'reduced'), true)) return null;
    return array('state' => 'open', 'cost' => $cost, 'date' => $date, 'symbol' => $symbol);
}

function crolord_holding_amount($number, $sign = false) {
    $number = round($number, 4);
    $decimals = max(2, strlen(rtrim(substr(number_format(abs($number), 4, '.', ''), -4), '0')));
    return ($sign && $number > 0 ? '+' : '') . number_format($number, $decimals, '.', '');
}

function crolord_holding_quote_valid($quote, $holding) {
    if (!is_array($quote)) return false;
    $timestamp = $quote['as_of'] ?? '';
    if (!is_string($timestamp) || !preg_match('/^\d{4}-\d{2}-\d{2}T(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d\+08:00$/D', $timestamp)) return false;
    $date = crolord_holding_date(substr($timestamp, 0, 10));
    return $date >= $holding['date'] && ($quote['symbol'] ?? '') === $holding['symbol']['canonical']
        && crolord_holding_price($quote['price'] ?? null) !== null;
}

function crolord_holding_url($id) {
    return add_query_arg(array('action' => 'crolord_article_holding', 'post_id' => $id), admin_url('admin-ajax.php', 'relative'));
}

function crolord_holding_card($holding, $quote = null, $url = '') {
    $closed = $holding['state'] === 'closed';
    $price = $closed ? $holding['price'] : ($quote['price'] ?? null);
    $day = $closed ? $holding['date'] : substr($quote['as_of'] ?? '', 0, 10);
    $stamp = $closed ? $day . ' · 已清仓' : ($day ? $day . ' ' . substr($quote['as_of'], 11, 5) . (!empty($quote['stale']) ? ' · 最近报价' : '') : '正在更新行情…');
    $cost = $holding['cost'];
    $change = $price !== null ? $price - $cost : null;
    $percentage = $change !== null ? round(100 * $change / $cost, 2) : null;
    $profit = $percentage !== null ? ($percentage > 0 ? '+' : '') . number_format($percentage, 2, '.', '') . '%' : '—';
    ob_start();
    ?>
    <section class="stock-card stock-card--holding stock-card--compact"<?php if ($day) echo ' data-market-date="' . esc_attr($day) . '"'; ?><?php if ($url) echo ' data-crolord-holding-url="' . esc_url($url) . '"'; ?>>
        <div class="stock-card__header">
            <div class="stock-card__title"><?php echo $closed ? '清仓快照' : '持仓'; ?></div>
            <div class="stock-card__meta" data-crolord-holding-time><?php echo esc_html($stamp); ?></div>
        </div>
        <dl class="stock-card__metrics">
            <div class="stock-card__metric"><dt>持仓成本</dt><dd><?php echo esc_html(crolord_holding_amount($cost)); ?> 元</dd></div>
            <div class="stock-card__metric"><dt><?php echo $closed ? '卖出价' : '最新价'; ?></dt><dd><?php echo $price !== null ? esc_html(crolord_holding_amount($price) . ' 元') : '—'; ?></dd></div>
            <div class="stock-card__metric"><dt><?php echo $closed ? '价差盈亏（未计费）' : '浮盈亏'; ?></dt><dd><?php echo esc_html($profit); ?><?php if ($change !== null) : ?> <small class="stock-card__meta"><?php echo esc_html(crolord_holding_amount($change, true)); ?> 元 / 股</small><?php endif; ?></dd></div>
        </dl>
    </section>
    <?php
    return trim(ob_get_clean());
}

function crolord_article_holding_content($content) {
    if (!is_singular('post') || !is_main_query() || !in_the_loop() || get_the_ID() !== get_queried_object_id()) return $content;
    $holding = crolord_article_holding(get_post());
    if (!$holding) return $content;

    // The primary holding card can be undated before the first completed session.
    $pattern = '~<section\b[^>]*\bclass="[^"]*(?<![\w-])stock-card--holding(?![\w-])[^"]*"[^>]*>(?:(?!</?section\b).)*</section\s*>~si';
    $replaced = false;
    return preg_replace_callback($pattern, function ($match) use ($holding, &$replaced) {
        if ($replaced || !preg_match('~<div class="stock-card__title">\s*(?:买入持仓|持仓|持仓快照)\s*</div>~u', $match[0])) return $match[0];
        $replaced = true;
        if ($holding['state'] === 'closed') return crolord_holding_card($holding);

        $path = '/assets/js/article-holdings.js';
        wp_enqueue_script('fieldnotes-article-holdings', get_template_directory_uri() . $path, array(), FIELDNOTES_VERSION, true);
        $quotes = fieldnotes_market_holdings_quotes(array($holding['symbol']), false);
        $cached = $quotes[$holding['symbol']['canonical']] ?? null;
        if (crolord_holding_quote_valid($cached, $holding)) $cached['stale'] = true;
        else $cached = null;
        return crolord_holding_card($holding, $cached, crolord_holding_url(get_the_ID()));
    }, $content) ?? $content;
}
add_filter('the_content', 'crolord_article_holding_content', 30);

function crolord_article_holding_ajax() {
    nocache_headers();
    $id = $_GET['post_id'] ?? '';
    $holding = is_string($id) && preg_match('/^[1-9][0-9]{0,14}$/D', $id) ? crolord_article_holding(get_post((int) $id)) : null;
    if (!$holding) wp_send_json_error(array('code' => 'holding_unavailable'), 404);
    if ($holding['state'] === 'closed') wp_send_json_success(array('card' => crolord_holding_card($holding)));

    $quote = fieldnotes_market_quote($holding['symbol']);
    if (is_wp_error($quote)) {
        $code = $quote->get_error_code();
        wp_send_json_error(array('code' => $code), $code === 'quote_pending' ? 503 : 502);
    }
    if (!crolord_holding_quote_valid($quote, $holding)) {
        wp_send_json_error(array('code' => 'quote_unavailable'), 502);
    }
    wp_send_json_success(array('card' => crolord_holding_card($holding, $quote, crolord_holding_url((int) $id))));
}
add_action('wp_ajax_crolord_article_holding', 'crolord_article_holding_ajax');
add_action('wp_ajax_nopriv_crolord_article_holding', 'crolord_article_holding_ajax');
