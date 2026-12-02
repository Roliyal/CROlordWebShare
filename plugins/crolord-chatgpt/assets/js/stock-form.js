(function () {
  'use strict';

  function node(tag, className, text) {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (text) element.textContent = text;
    return element;
  }

  function button(text, click, className) {
    const element = node('button', className, text);
    element.type = 'button';
    element.addEventListener('click', click);
    return element;
  }

  function dateValue(text) {
    const parts = text.trim().match(/^(\d{4})[-/]?(\d{2})[-/]?(\d{2})$/);
    if (!parts) return '';
    const iso = parts.slice(1).join('-');
    const day = new Date(iso + 'T12:00:00Z');
    return !Number.isNaN(day.valueOf()) && day.toISOString().startsWith(iso) ? iso : '';
  }

  function displayDay(value) {
    const [, month, day] = value.split('-');
    return Number(month) + ' 月 ' + Number(day) + ' 日';
  }

  function money(value) {
    const [whole, fraction = ''] = String(value).split('.');
    return whole + '.' + fraction.padEnd(2, '0') + ' 元';
  }

  function dates(panel, selected, today, min, choose) {
    const iso = date => date.toISOString().slice(0, 10);
    const monthOf = (date, delta) => new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + delta, 1, 12));
    const start = selected || today;

    function render(date, focused) {
      const month = monthOf(date, 0);
      const previous = monthOf(month, -1), next = monthOf(month, 1);
      const header = node('div', 'fnchat-stock-calendar-head');
      const before = button('‹', () => render(previous, 'prev'));
      const after = button('›', () => render(next, 'next'));
      before.setAttribute('aria-label', '上个月');
      after.setAttribute('aria-label', '下个月');
      before.disabled = !!min && iso(month) <= min;
      after.disabled = iso(next) > today;
      header.append(before, node('strong', '', month.getUTCFullYear() + ' 年 ' + (month.getUTCMonth() + 1) + ' 月'), after);
      const grid = node('div', 'fnchat-stock-calendar-grid');
      ['一', '二', '三', '四', '五', '六', '日'].forEach(label => grid.append(node('span', '', label)));
      const blanks = (month.getUTCDay() + 6) % 7;
      for (let i = 0; i < blanks; i++) grid.append(node('span'));
      let target = null;
      for (const day = new Date(month); day < next; day.setUTCDate(day.getUTCDate() + 1)) {
        const value = iso(day);
        const item = button(String(day.getUTCDate()), () => choose(value));
        item.disabled = value > today || (!!min && value < min);
        item.dataset.date = value;
        item.setAttribute('aria-label', value);
        item.setAttribute('aria-pressed', String(value === selected));
        if (value === today) item.setAttribute('aria-current', 'date');
        item.tabIndex = -1;
        if (!item.disabled && (!target || value === iso(date))) target = item;
        item.addEventListener('keydown', event => {
          const step = {ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7}[event.key];
          if (!step) return;
          event.preventDefault();
          const cursor = new Date(value + 'T12:00:00Z');
          cursor.setUTCDate(cursor.getUTCDate() + step);
          if (iso(cursor) <= today && (!min || iso(cursor) >= min)) render(cursor, 'day');
        });
        grid.append(item);
      }
      while (grid.children.length < 49) grid.append(node('span'));
      if (target) target.tabIndex = 0;
      const footer = node('div', 'fnchat-stock-picker-footer');
      footer.append(button('今天', () => choose(today)));
      panel.replaceChildren(header, grid, footer);
      const focus = focused === 'prev' ? before : focused === 'next' ? after : target;
      if (focus && !focus.disabled) focus.focus({preventScroll: true});
      else if (target) target.focus({preventScroll: true});
    }

    render(new Date((start >= min && start <= today ? start : today) + 'T12:00:00Z'), 'day');
  }

  function mountPickers(form, today, minDate) {
    const dialog = form.closest('dialog');
    const body = form.querySelector('.fnchat-stock-body');
    let open = null;
    function dismiss(focus) {
      if (!open) return;
      open.panel.hidden = true;
      open.trigger.setAttribute('aria-expanded', 'false');
      if (focus) open.trigger.focus({preventScroll: true});
      open = null;
    }
    function position() {
      if (!open) return;
      const {panel, anchor} = open;
      const bounds = dialog.getBoundingClientRect();
      const input = anchor.getBoundingClientRect();
      const scrollArea = body.getBoundingClientRect();
      if (input.bottom <= scrollArea.top || input.top >= scrollArea.bottom) {
        dismiss(false);
        return;
      }
      const inset = 10, gap = 7;
      const height = panel.offsetHeight;
      const top = input.top - bounds.top - dialog.clientTop;
      const bottom = input.bottom - bounds.top - dialog.clientTop;
      const limit = dialog.clientHeight - height - inset;
      const preferred = bottom + gap <= limit ? bottom + gap : top - height - gap;
      const x = input.left - bounds.left - dialog.clientLeft;
      panel.style.top = Math.max(inset, Math.min(preferred >= inset ? preferred : bottom + gap, limit)) + 'px';
      panel.style.left = Math.max(inset, Math.min(x, dialog.clientWidth - panel.offsetWidth - inset)) + 'px';
    }
    form.querySelectorAll('[data-stock-picker]').forEach(wrapper => {
      const input = wrapper.querySelector('input'), trigger = wrapper.querySelector('button'), panel = wrapper.querySelector('.fnchat-stock-popover');
      const anchor = wrapper.querySelector('.fnchat-stock-control');
      form.appendChild(panel);
      const choose = value => {
        input.value = value;
        input.removeAttribute('aria-invalid');
        dismiss(true);
      };
      input.addEventListener('blur', () => { input.value = dateValue(input.value) || input.value.trim(); });
      trigger.addEventListener('click', () => {
        const same = open && open.panel === panel;
        dismiss(false);
        if (same) return;
        open = {wrapper, trigger, panel, anchor};
        panel.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        dates(panel, dateValue(input.value), today, minDate(input.name), choose);
        position();
      });
    });
    dialog.addEventListener('click', event => {
      if (!open) return;
      const path = event.composedPath();
      if (!path.includes(open.wrapper) && !path.includes(open.panel)) dismiss(false);
    });
    body.addEventListener('scroll', position);
    window.addEventListener('resize', position);
    form.addEventListener('keydown', event => {
      if (open && event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); dismiss(true); }
    });
    return dismiss;
  }

  window.EchoesStockForm = {
    mount: function (form, actions) {
      const operation = form.elements.namedItem('operation');
      const body = form.querySelector('.fnchat-stock-body');
      const buyOptions = form.querySelector('[data-stock-buy-options]');
      const buyAction = buyOptions.querySelector('select');
      const sourcePanel = form.querySelector('[data-stock-source-panel]');
      const source = form.elements.namedItem('original');
      const fields = form.elements;
      const today = form.dataset.today;
      const tabs = Array.from(form.querySelectorAll('[data-stock-view]'));
      const panels = Array.from(form.querySelectorAll('[data-stock-panel]'));
      const sourceNote = form.querySelector('.fnchat-stock-origin');
      const missingCost = form.querySelector('[data-stock-missing-cost]');
      const packetFields = form.querySelector('[data-stock-red-packet]');
      const packetPhrase = fields.namedItem('red_packet_phrase');
      const packetIssued = fields.namedItem('red_packet_issued');
      const saleRange = fields.namedItem('status');
      const list = form.querySelector('.fnchat-stock-history-list');
      const search = form.querySelector('.fnchat-stock-search');
      const status = form.querySelector('.fnchat-stock-history-status');
      const more = form.querySelector('[data-stock-more]');
      const footer = form.querySelector('.fnchat-article-footer');
      const records = new Map();
      let view = 'buy', wanted = '', legacy = null, page = 0, hasMore = false, loading = false, failure = '', generation = 0;
      const closePicker = mountPickers(form, today, earliestDate);

      function canUpdate(record) {
        return !record.revision && ['holding', 'reduced'].includes(record.trade.state);
      }

      function clearPacket() {
        if (!packetFields) return;
        packetPhrase.value = packetIssued.value = '';
        packetPhrase.removeAttribute('aria-invalid');
        packetIssued.removeAttribute('aria-invalid');
        packetFields.querySelector('details').open = false;
      }

      function syncPacket() {
        if (!packetFields) return;
        const show = view === 'sell' && saleRange.value === '清仓';
        packetFields.hidden = packetPhrase.disabled = packetIssued.disabled = !show;
        if (!show) clearPacket();
      }

      function earliestDate(name) {
        if (name !== 'added_date' && name !== 'sold_date') return '';
        const trade = records.get(source.value)?.trade || {};
        return [trade.entry, trade.add_date, trade.sale_date].filter(Boolean).sort().pop() || '';
      }

      function selectSource() {
        const record = records.get(source.value);
        const trade = record ? record.trade : {};
        fields.namedItem('source_stock').value = record ? record.symbol : '';
        fields.namedItem('source_entry').value = trade.entry || '';
        fields.namedItem('source_cost').value = trade.cost || '';
        missingCost.hidden = view !== 'sell' || !record || !!trade.cost;
        fields.namedItem('missing_cost').disabled = missingCost.hidden;
        const costLabel = view === 'add' ? '加仓前成本 ' : '成本 ';
        sourceNote.textContent = [trade.entry && displayDay(trade.entry) + ' 买入', trade.cost && costLabel + money(trade.cost)].filter(Boolean).join(' · ');
        sourceNote.hidden = !sourceNote.textContent;
      }

      function recordLink(raw, text) {
        if (!raw) return null;
        const url = new URL(raw, location.href);
        if (url.origin !== location.origin) return null;
        const link = node('a', 'fnchat-stock-open', text);
        link.href = url.href;
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        return link;
      }

      function renderRecords() {
        const query = search.value.trim().toLowerCase();
        list.replaceChildren();
        const items = [...records.values()];
        if (wanted && records.has(wanted)) {
          const index = items.indexOf(records.get(wanted));
          items.unshift(...items.splice(index, 1));
        }
        items.forEach(record => {
          if (query && !(record.title + ' ' + record.symbol).toLowerCase().includes(query)) return;
          const item = node('li', 'fnchat-stock-record');
          const trade = record.trade;
          const top = node('div', 'fnchat-stock-record-head');
          top.append(node('strong', '', record.title), node('span', '', record.symbol.replace(/^[A-Z]+/, '')));
          const details = node('div', 'fnchat-stock-record-times');
          const entryCost = trade.add_date ? trade.entry_cost : trade.cost;
          const buy = [trade.entry && displayDay(trade.entry), '买入', entryCost && money(entryCost)].filter(Boolean).join(' · ');
          details.append(node('span', '', buy));
          if (trade.add_date) {
            const add = [displayDay(trade.add_date), '加仓', trade.add_price && money(trade.add_price)].filter(Boolean).join(' · ');
            details.append(node('span', '', add));
          }
          if (trade.sale_date) {
            const sale = [displayDay(trade.sale_date), ['holding', 'reduced'].includes(trade.state) ? '部分卖出' : '卖出', trade.sale && money(trade.sale)].filter(Boolean).join(' · ');
            details.append(node('span', '', sale));
          }
          const controls = node('div', 'fnchat-stock-record-actions');
          const original = recordLink(record.url, '查看原手记');
          const revision = recordLink(record.revision, '查看待确认修订');
          if (original) controls.append(original);
          if (revision) controls.append(revision);
          if (record.publication) controls.append(button('直接发布', () => actions.publish(record.publication)));
          if (canUpdate(record)) controls.append(button('记卖出', () => {
            wanted = String(record.id);
            fields.namedItem('missing_cost').value = '';
            setView('sell');
            source.value = wanted;
            selectSource();
            fields.namedItem('sold_date').focus({preventScroll: true});
          }));
          item.append(top, details, controls);
          list.append(item);
        });
        status.textContent = failure || (loading ? '正在读取交易记录…' : (!list.children.length ? (query ? '没有匹配的记录。' : '还没有股票交易记录。') : ''));
        status.hidden = !status.textContent;
        more.hidden = !hasMore && !failure;
        more.disabled = loading;
        more.textContent = failure ? '重试' : '加载更早记录';
      }

      function renderSources() {
        const label = loading ? '正在读取持仓…' : failure ? '读取失败，可在交易记录重试' : '选择一笔持仓';
        source.replaceChildren(new Option(label, ''));
        const holdings = [...records.values()].filter(canUpdate);
        const titles = new Map();
        holdings.forEach(record => titles.set(record.title, (titles.get(record.title) || 0) + 1));
        holdings.forEach(record => {
          const trade = record.trade;
          const title = titles.get(record.title) > 1 ? [record.title, trade.entry && displayDay(trade.entry), trade.cost && money(trade.cost)].filter(Boolean).join(' · ') : record.title;
          source.add(new Option(title, record.id));
        });
        if (!wanted && legacy && legacy.stock) {
          const match = [...records.values()].filter(record => canUpdate(record) && (legacy.entry || legacy.cost) &&
            (record.title.includes(legacy.stock) || legacy.stock.includes(record.symbol.slice(-6))) &&
            (!legacy.entry || legacy.entry === record.trade.entry) && (!legacy.cost || Number(legacy.cost) === Number(record.trade.cost)));
          if (match.length === 1) wanted = String(match[0].id);
        }
        source.value = wanted;
        if (!source.value) source.value = '';
        selectSource();
      }

      function load() {
        if (loading) return;
        const current = generation;
        loading = true;
        failure = '';
        renderSources();
        renderRecords();
        actions.records(page, wanted).then(payload => {
          if (current !== generation) return;
          payload.records.forEach(record => records.set(String(record.id), record));
          hasMore = payload.more;
          page++;
        }).catch(() => {
          if (current === generation) failure = '交易记录暂时读不到。';
        }).finally(() => {
          if (current !== generation) return;
          loading = false;
          renderSources();
          renderRecords();
        });
      }

      function setView(next) {
        closePicker(false);
        body.scrollTop = 0;
        view = next;
        operation.value = {buy: '买入', add: '加仓', sell: '卖出'}[view] || '买入';
        const tabView = view === 'add' ? 'buy' : view;
        buyOptions.hidden = tabView !== 'buy';
        if (!buyOptions.hidden) buyAction.value = view;
        sourcePanel.hidden = view !== 'sell' && view !== 'add';
        sourcePanel.querySelectorAll('[data-label]').forEach(input => { input.disabled = sourcePanel.hidden; });
        tabs.forEach(tab => tab.setAttribute('aria-pressed', String(tab.dataset.stockView === tabView)));
        panels.forEach(panel => {
          panel.hidden = panel.dataset.stockPanel !== view;
          panel.querySelectorAll('[data-label]').forEach(input => { input.disabled = panel.hidden; });
        });
        footer.hidden = view === 'history';
        footer.querySelector('button').textContent = sourcePanel.hidden ? '生成草稿' : '更新原手记';
        selectSource();
        syncPacket();
        actions.notice('');
        if (view !== 'buy' && !page && !failure) load();
      }

      tabs.forEach(tab => tab.addEventListener('click', () => setView(tab.dataset.stockView === 'buy' ? buyAction.value : tab.dataset.stockView)));
      buyAction.addEventListener('change', () => setView(buyAction.value));
      source.addEventListener('change', () => { wanted = source.value; legacy = null; fields.namedItem('missing_cost').value = ''; clearPacket(); selectSource(); });
      saleRange.addEventListener('change', syncPacket);
      search.addEventListener('input', renderRecords);
      more.addEventListener('click', load);

      return {
        open: function (values, preset, pinned) {
          generation++;
          loading = false;
          page = 0;
          hasMore = false;
          failure = '';
          records.clear();
          const matchedView = values ? ({卖出: 'sell', 加仓: 'add'}[values.operation] || 'buy') : view;
          const next = preset || matchedView;
          if (values) {
            legacy = values;
            const name = {sell: 'sale_notes', add: 'add_notes'}[next] || 'notes';
            fields.namedItem(name).value = [values.trade, values[name] || values.notes].filter(Boolean).join('\n');
          }
          wanted = String(pinned || (values ? values.original || '' : wanted));
          search.value = '';
          setView(['buy', 'add', 'sell', 'history'].includes(next) ? next : 'buy');
          return tabs.find(tab => tab.dataset.stockView === (view === 'add' ? 'buy' : view));
        },
        close: function () { closePicker(false); clearPacket(); },
        reset: function () { wanted = ''; legacy = null; setView('buy'); },
        isHistory: () => view === 'history',
        packet: function () {
          const phrase = packetPhrase && !packetPhrase.disabled ? packetPhrase.value.trim() : '';
          return phrase ? {phrase, issued: packetIssued.value} : null;
        },
        validate: function () {
          const used = panels.find(panel => panel.dataset.stockPanel === view);
          const checks = used.querySelectorAll('[data-stock-picker] input, [data-stock-price]');
          for (const input of checks) {
            input.removeAttribute('aria-invalid');
            if (input.disabled || !input.value.trim()) continue;
            const isDate = !!input.closest('[data-stock-picker]');
            const value = isDate ? dateValue(input.value) : input.value.trim();
            const earliest = earliestDate(input.name);
            const invalid = isDate ? (!value || value > today || (!!earliest && value < earliest)) : (!/^\d{1,7}(?:\.\d{1,4})?$/.test(value) || Number(value) <= 0);
            if (invalid) {
              input.setAttribute('aria-invalid', 'true');
              const text = isDate ? '请选择有效交易日期。' : '请填写大于零的每股价格。';
              return {input, text};
            }
            input.value = value;
          }
          if (view === 'add') {
            const input = fields.namedItem('adjusted_cost');
            const priorCost = Number(fields.namedItem('source_cost').value);
            const addPrice = Number(fields.namedItem('added_price').value);
            const afterCost = Number(input.value);
            if (priorCost > 0 && addPrice > 0 && afterCost > 0) {
              const low = Math.min(priorCost, addPrice);
              const high = Math.max(priorCost, addPrice);
              if (afterCost < low || afterCost > high) {
                input.setAttribute('aria-invalid', 'true');
                return {input, text: `加仓后每股成本应在 ${low} 至 ${high} 元之间。请按同一口径核对。`};
              }
            }
          }
          if (packetFields) {
            packetPhrase.removeAttribute('aria-invalid');
            packetIssued.removeAttribute('aria-invalid');
          }
          if (packetPhrase && !packetPhrase.disabled && packetPhrase.value.trim()) {
            const cost = Number(fields.namedItem('source_cost').value || fields.namedItem('missing_cost').value);
            const sale = Number(fields.namedItem('sold_price').value);
            const prior = records.get(source.value)?.trade;
            let message = '';
            if (!/^\d{1,32}$/.test(packetPhrase.value.trim())) message = '请填写数字红包口令。';
            else if (cost <= 0 || sale <= cost || prior?.state === 'reduced' || prior?.sale_date) {
              message = '红包口令只用于能核算盈亏的盈利清仓。可以留空继续记录卖出。';
            }
            if (message) {
              packetPhrase.setAttribute('aria-invalid', 'true');
              return {input: packetPhrase, text: message};
            }
            if (packetIssued.value) {
              const stamp = Date.parse(packetIssued.value + ':00+08:00');
              if (!Number.isFinite(stamp) || stamp > Date.now() || stamp + 86400000 <= Date.now()) {
                packetIssued.setAttribute('aria-invalid', 'true');
                return {input: packetIssued, text: '请核对北京时间。红包从发出起有效 24 小时。'};
              }
            }
          }
          return null;
        }
      };
    }
  };
}());
