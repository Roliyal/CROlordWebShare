<?php
if (!defined('ABSPATH')) exit;
$today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Shanghai')))->format('Y-m-d');
$picker = function ($field, $label, $required = false) use ($icon) {
    $input = 'fnchat-stock-' . $field;
    ?>
    <div class="fnchat-article-field fnchat-stock-picker" data-stock-picker>
        <label for="<?php echo esc_attr($input); ?>"><?php echo esc_html($label); ?><?php if (!$required) : ?> <small>选填</small><?php endif; ?></label>
        <div class="fnchat-stock-control">
            <input id="<?php echo esc_attr($input); ?>" name="<?php echo esc_attr($field); ?>" data-label="<?php echo esc_attr($label); ?>" type="text" inputmode="numeric" autocomplete="off" placeholder="YYYY-MM-DD" maxlength="10" <?php if ($required) echo 'required'; ?>>
            <button type="button" class="fnchat-stock-picker-toggle" aria-label="<?php echo esc_attr('选择' . $label); ?>" aria-expanded="false" aria-controls="<?php echo esc_attr($input . '-picker'); ?>"><?php $icon('calendar', 17); ?></button>
        </div>
        <div class="fnchat-stock-popover" id="<?php echo esc_attr($input . '-picker'); ?>" hidden></div>
    </div>
    <?php
};
?>
<form class="fnchat-article-form fnchat-stock-form" data-article-form="market-analyst" data-title="股票手记" data-today="<?php echo esc_attr($today); ?>" novalidate hidden>
    <input type="hidden" name="operation" data-label="本次操作" value="买入">
    <div class="fnchat-stock-tabs" role="group" aria-label="股票手记类型">
        <button type="button" data-stock-view="buy" aria-pressed="true">买入</button>
        <button type="button" data-stock-view="sell" aria-pressed="false">卖出</button>
        <button type="button" data-stock-view="history" aria-pressed="false">交易记录</button>
    </div>
    <div class="fnchat-stock-body">
    <div class="fnchat-article-field fnchat-stock-buy-action" data-stock-buy-options>
        <label for="fnchat-stock-buy-action">买入动作</label>
        <div class="fnchat-stock-select">
            <select id="fnchat-stock-buy-action">
                <option value="buy">首次买入</option>
                <option value="add">加仓</option>
            </select>
            <?php $icon('chevron', 14); ?>
        </div>
    </div>
    <div class="fnchat-article-fields fnchat-stock-grid" data-stock-panel="buy">
        <label class="fnchat-article-field">
            <span>股票</span>
            <input type="text" name="stock" data-label="股票" placeholder="名称或六位代码" maxlength="80" autocomplete="off" required>
        </label>
        <?php $picker('entry', '首次买入日'); ?>
        <label class="fnchat-article-field">
            <span>实际买入均价 <small>选填</small></span>
            <input type="text" name="buy_price" data-label="实际买入均价" inputmode="decimal" maxlength="12" placeholder="元 / 股" autocomplete="off" data-stock-price>
        </label>
        <label class="fnchat-article-field">
            <span>每股成本 <small>选填</small></span>
            <input type="text" name="cost" data-label="每股成本" inputmode="decimal" maxlength="12" placeholder="元 / 股" autocomplete="off" data-stock-price>
        </label>
        <label class="fnchat-article-field is-wide">
            <span>这次想记下什么</span>
            <textarea name="notes" data-label="这次想记下什么" rows="3" maxlength="2000" placeholder="为什么买入？后来留意到了什么？" required></textarea>
        </label>
    </div>
    <div class="fnchat-stock-source-panel" data-stock-source-panel hidden>
        <div class="fnchat-article-field is-wide fnchat-stock-source">
            <label for="fnchat-stock-source">原手记</label>
            <div class="fnchat-stock-select">
                <select id="fnchat-stock-source" name="original" data-label="原手记编号" required disabled><option value="">选择一笔持仓</option></select>
                <?php $icon('chevron', 14); ?>
            </div>
            <p class="fnchat-stock-origin" hidden></p>
        </div>
        <input type="hidden" name="source_stock" data-label="股票" disabled>
        <input type="hidden" name="source_entry" data-label="首次买入日" disabled>
        <input type="hidden" name="source_cost" data-label="每股成本" disabled>
    </div>
    <div class="fnchat-article-fields fnchat-stock-grid" data-stock-panel="add" hidden>
        <?php $picker('added_date', '加仓日期', true); ?>
        <label class="fnchat-article-field">
            <span>加仓价</span>
            <input type="text" name="added_price" data-label="实际加仓价" inputmode="decimal" maxlength="12" placeholder="元 / 股" autocomplete="off" data-stock-price required disabled>
        </label>
        <label class="fnchat-article-field is-wide">
            <span>加仓后每股成本 <small>选填</small></span>
            <input type="text" name="adjusted_cost" data-label="加仓后每股成本" inputmode="decimal" maxlength="12" placeholder="填加仓后账户显示的成本" autocomplete="off" data-stock-price disabled>
        </label>
        <label class="fnchat-article-field is-wide">
            <span>这次想记下什么 <small>选填</small></span>
            <textarea name="add_notes" data-label="这次想记下什么" rows="2" maxlength="2000" placeholder="当时看到了什么，又为什么加仓？" disabled></textarea>
        </label>
    </div>
    <div class="fnchat-article-fields fnchat-stock-grid" data-stock-panel="sell" hidden>
        <label class="fnchat-article-field is-wide" data-stock-missing-cost hidden>
            <span>补记每股成本 <small>选填</small></span>
            <input type="text" name="missing_cost" data-label="每股成本" inputmode="decimal" maxlength="12" placeholder="元 / 股" autocomplete="off" data-stock-price disabled>
        </label>
        <?php $picker('sold_date', '卖出日期', true); ?>
        <label class="fnchat-article-field">
            <span>卖出价</span>
            <input type="text" name="sold_price" data-label="实际卖出均价" inputmode="decimal" maxlength="12" placeholder="元 / 股" autocomplete="off" data-stock-price required disabled>
        </label>
        <div class="fnchat-article-field is-wide">
            <label for="fnchat-stock-range">卖出范围</label>
            <div class="fnchat-stock-select">
                <select id="fnchat-stock-range" name="status" data-label="本次状态" required disabled>
                    <option value="">选择范围</option>
                    <option value="减仓">部分卖出</option>
                    <option value="清仓">全部卖出</option>
                </select>
                <?php $icon('chevron', 14); ?>
            </div>
        </div>
        <div class="fnchat-article-field is-wide fnchat-stock-red-packet" data-stock-red-packet hidden>
            <label for="fnchat-stock-red-packet">支付宝红包口令 <small>选填</small></label>
            <input id="fnchat-stock-red-packet" type="text" name="red_packet_phrase" inputmode="numeric"
                pattern="[0-9]{1,32}" maxlength="32" autocomplete="off" spellcheck="false" placeholder="输入数字口令" disabled>
            <details>
                <summary>发出时间</summary>
                <label for="fnchat-stock-red-issued" class="screen-reader-text">发出时间（北京时间）</label>
                <input id="fnchat-stock-red-issued" type="datetime-local" name="red_packet_issued" disabled>
                <p>北京时间。留空时从发布本次更新起计 24 小时。</p>
            </details>
        </div>
        <label class="fnchat-article-field is-wide">
            <span>这次想记下什么 <small>选填</small></span>
            <textarea name="sale_notes" data-label="这次想记下什么" rows="2" maxlength="2000" placeholder="为什么卖出？回头怎么看当时的买入？" disabled></textarea>
        </label>
    </div>
    <div class="fnchat-stock-history" data-stock-panel="history" hidden>
        <input class="fnchat-stock-search" type="search" aria-label="搜索交易记录" placeholder="找回一笔旧记录 · 名称或代码" autocomplete="off">
        <p class="fnchat-stock-history-status" role="status" hidden></p>
        <ul class="fnchat-stock-history-list" aria-label="股票交易记录"></ul>
        <button type="button" class="fnchat-stock-more" data-stock-more hidden>加载更早记录</button>
    </div>
    </div>
    <p class="fnchat-article-status" role="status" hidden></p>
    <footer class="fnchat-article-footer">
        <button type="submit" class="fnchat-article-submit">生成草稿</button>
    </footer>
</form>
