<?php
if (!defined('ABSPATH')) exit;
$symbol_input = isset($_GET['stock']) && is_string($_GET['stock']) ? wp_unslash($_GET['stock']) : '';
$symbol = fieldnotes_market_symbol($symbol_input !== '' ? $symbol_input : 'SH000001');
if (is_wp_error($symbol)) $symbol = fieldnotes_market_symbol('SH000001');
$notes = fieldnotes_market_notes_data(null, 1);
$market_page_url = fieldnotes_boughs_url('investing');
$holdings = fieldnotes_market_holdings_rows();
$format_holding_price = static function ($value) {
    $price = number_format((float) $value, 4, '.', '');
    return str_pad(rtrim($price, '0'), strpos($price, '.') + 3, '0');
};
$render_holding = static function ($row = array()) use ($market_page_url, $format_holding_price) {
    $code = $row['symbol'] ?? '';
    $cost = $row['cost'] ?? null;
    $price = $row['price'] ?? null;
    $has_cost = $cost > 0;
    $has_price = $price > 0;
    $has_return = $has_price && $has_cost;
    $percent = $has_return ? ($price / $cost - 1) * 100 : 0;
    $formatted_percent = number_format(abs($percent), 2, '.', '');
    $direction = $formatted_percent === '0.00' ? '' : ($percent > 0 ? 'up' : 'down');
    $sign = $direction === 'up' ? '+' : ($direction === 'down' ? '−' : '');
    $as_of = str_replace('T', ' ', substr($row['as_of'] ?? '', 0, 19));
    $url = $code ? add_query_arg('stock', $code, $market_page_url) . '#fn-market-panel' : '#fn-market-panel';
    ?>
    <li class="fn-market-holding<?php if (!empty($row['stale'])) echo ' is-stale'; ?>">
        <a class="fn-market-holding-link" href="<?php echo esc_url($url); ?>" data-symbol="<?php echo esc_attr($code); ?>" aria-controls="fn-market-panel">
            <strong class="fn-market-holding-name"><?php echo esc_html($row['name'] ?? $code); ?></strong>
            <span class="fn-market-holding-prices">
                <span class="screen-reader-text">现价</span><span class="fn-market-holding-price" title="<?php echo esc_attr($as_of ? '最近报价 ' . $as_of : '暂未取得报价'); ?>"><?php echo esc_html($has_price ? $format_holding_price($price) : '—'); ?></span>
                <span aria-hidden="true" class="fn-market-holding-slash">/</span>
                <span class="screen-reader-text">成本</span><span class="fn-market-holding-cost"><?php echo esc_html($has_cost ? $format_holding_price($cost) : '—'); ?></span>
            </span>
            <span class="fn-market-live-change fn-market-holding-change" data-direction="<?php echo esc_attr($direction); ?>"><?php echo esc_html($has_return ? $sign . $formatted_percent . '%' : '—'); ?></span>
        </a>
    </li>
    <?php
};
?>
<section class="fn-market<?php echo $symbol ? ' has-stock' : ''; ?>" data-crolord-seo-description="<?php echo esc_attr(fieldnotes_boughs_sections()['investing']['intro']); ?>" data-symbol="<?php echo esc_attr($symbol ? $symbol['canonical'] : ''); ?>" aria-label="股票分时、历史 K 线与观察记录">
    <div class="fn-market-intro">
        <div class="fn-market-intro-main">
        <header class="boughs-heading"><div><h1><label for="fn-market-code">从一只股票开始回本之路。</label></h1></div></header>
    <form class="fn-market-search" method="get" action="<?php echo esc_url($market_page_url); ?>">
        <?php $market_url = wp_parse_url($market_page_url); parse_str($market_url['query'] ?? '', $market_query); foreach ($market_query as $key => $value) : if (is_scalar($value) && !in_array($key, array('stock', 'period', 'adjust', 'notes_page'), true)) : ?><input type="hidden" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($value); ?>"><?php endif; endforeach; ?>
        <div class="fn-market-search-wrap"><div class="fn-market-search-field"><input id="fn-market-code" name="stock" value="<?php echo esc_attr($symbol ? $symbol['canonical'] : ''); ?>" placeholder="股票名称或代码，如 贵州茅台" maxlength="32" autocomplete="off" spellcheck="false" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="fn-market-matches" aria-describedby="fn-market-search-hint"><button type="submit">展开行情 <span aria-hidden="true">↗</span></button></div><div class="fn-market-matches" id="fn-market-matches" role="listbox" aria-label="匹配的股票" hidden></div></div>
        <p id="fn-market-search-hint" role="status">沪深北 A 股、上证指数 · 名称、简拼或代码</p>
    </form>
        </div>
        <aside class="fn-market-holdings" aria-label="持仓" data-market-holdings="<?php echo esc_url(add_query_arg('action', 'fieldnotes_market_holdings', admin_url('admin-ajax.php', 'relative'))); ?>"<?php if (!$holdings) echo ' hidden'; ?>>
            <ul role="list"><?php foreach ($holdings as $holding) $render_holding($holding); ?></ul>
            <template><?php $render_holding(); ?></template>
        </aside>
    </div>
    <div class="fn-market-panel" id="fn-market-panel" role="region" aria-labelledby="fn-market-stock-title" tabindex="-1" data-nosnippet>
        <header class="fn-market-panel-heading">
            <div><h2 class="fn-market-stock-title" id="fn-market-stock-title"><?php echo esc_html($symbol['canonical'] === 'SH000001' ? '上证指数 · SH000001' : $symbol['canonical']); ?></h2><p class="fn-market-stock-subtitle">分时行情</p></div>
            <div class="fn-market-periods" role="group" aria-label="行情视图"><button type="button" data-period="minute" aria-pressed="true">分时</button><button type="button" data-period="day" aria-pressed="false">日</button><button type="button" data-period="week" aria-pressed="false">周</button><button type="button" data-period="month" aria-pressed="false">月</button></div>
        </header>
        <div class="fn-market-live" hidden><div><strong class="fn-market-live-price"></strong><span class="fn-market-live-change"></span></div><p class="fn-market-live-time"></p></div>
        <div class="fn-market-toolbar">
            <div class="fn-market-chart-actions">
                <label class="screen-reader-text" for="fn-market-adjust">复权方式</label>
                <select id="fn-market-adjust" hidden><option value="qfq">前复权</option><option value="none">不复权</option></select>
                <div class="fn-market-zoom-controls" role="group" aria-label="K 线缩放" hidden>
                    <button class="fn-market-zoom-out" type="button" aria-label="显示更多 K 线">−</button>
                    <button class="fn-market-zoom-in" type="button" aria-label="放大 K 线">＋</button>
                    <button class="fn-market-zoom-reset" type="button">重置</button>
                </div>
                <button class="fn-market-refresh" type="button" aria-label="刷新当前股票行情">刷新</button>
            </div>
        </div>
        <div class="fn-market-ma-legend" hidden></div>
        <div class="fn-market-chart" tabindex="0" role="group" aria-label="股票 K 线图，使用左右方向键查看数据">
            <svg class="fn-market-svg" viewBox="0 0 1000 500" role="img" aria-label="等待查询股票历史行情"></svg>
            <div class="fn-market-chart-empty"><span aria-hidden="true">／</span><p>输入名称或代码，展开一段价格记录。</p></div>
            <div class="fn-market-tooltip" hidden></div>
        </div>
        <div class="fn-market-provenance">
            <span class="fn-market-source">等待读取行情</span>
        </div>
        <p class="fn-market-status" role="status" aria-live="polite"></p>
        <div class="fn-market-analysis">
            <details class="fn-market-indicator-chooser" hidden>
                <summary>技术指标</summary>
                <div class="fn-market-indicator-options">
                    <label for="fn-market-overlay">主图<select id="fn-market-overlay"><option value="">无</option></select></label>
                    <label for="fn-market-subchart">副图<select id="fn-market-subchart"><option value="">无</option></select></label>
                    <button class="fn-market-indicator-day" type="button">查看日线</button>
                </div>
                <div class="fn-market-indicators"></div>
                <details class="fn-market-indicator-values" hidden>
                    <summary>数值与公式</summary>
                    <div class="fn-market-indicator-table"></div>
                    <div class="fn-market-indicator-formulas"></div>
                </details>
            </details>
            <details class="fn-market-data-table" hidden>
                <summary>近期数据</summary>
                <div><table><thead><tr><th>日期</th><th>开盘</th><th>收盘</th><th>最高</th><th>最低</th><th>成交量（手）</th></tr></thead><tbody></tbody></table></div>
            </details>
        </div>
        <noscript><p class="fn-market-status">启用 JavaScript 后可显示交互 K 线。下方文章仍可直接阅读。</p></noscript>
    </div>
    <section class="fn-market-observations" aria-labelledby="fn-market-notes-title">
        <div class="boughs-section-heading"><div><h2 id="fn-market-notes-title">市场手记</h2></div></div>
        <div class="fn-market-note-list" aria-live="polite">
            <?php foreach ($notes['posts'] as $note) : ?>
                <article class="fn-market-note">
                    <a class="fn-market-note-link" href="<?php echo esc_url($note['url']); ?>"<?php if ($note['prefetch']) echo ' data-crolord-article="true"'; ?>>
                        <?php if (!empty($note['thumbnail'])) : ?>
                            <img class="fn-market-note-thumbnail" src="<?php echo esc_url($note['thumbnail']); ?>" alt="" loading="lazy" decoding="async">
                        <?php endif; ?>
                        <div>
                            <?php if (!empty($note['sample'])) : ?><span class="fn-sample-label">示例笔记</span><?php endif; ?>
                            <h3><?php echo esc_html($note['title']); ?></h3>
                            <p><?php echo esc_html($note['excerpt']); ?></p>
                        </div>
                    </a>
                </article>
            <?php endforeach; ?>
            <?php if (!$notes['posts']) : ?><div class="fn-market-empty"><p>暂无市场手记。</p></div><?php endif; ?>
        </div>
        <?php if ($notes['has_more']) : ?>
            <details class="fn-market-more-notes">
                <summary class="load-more">
                    <span class="fn-market-more-closed">更多手记</span>
                    <span class="fn-market-more-open">收起手记</span>
                </summary>
                <div class="fn-market-older-list" aria-live="polite"></div>
                <p class="fn-market-notes-status" role="status" hidden></p>
                <button class="load-more fn-market-notes-more" type="button" hidden>继续展开</button>
            </details>
        <?php endif; ?>
    </section>
    <section class="fn-market-board" aria-labelledby="fn-market-board-title">
        <div class="boughs-section-heading"><div><h2 id="fn-market-board-title" class="crolord-comments-heading"><?php esc_html_e('对话', 'crolord'); ?></h2></div></div>
        <?php comments_template('/template-parts/market-comments.php'); ?>
    </section>
</section>
