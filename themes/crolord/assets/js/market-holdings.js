(() => {
  'use strict';

  const card = document.querySelector('[data-market-holdings]');
  if (!card || card.dataset.mounted) return;
  card.dataset.mounted = 'true';

  const list = card.querySelector('ul');
  const template = card.querySelector('template');
  const marketURL = card.closest('.fn-market').querySelector('.fn-market-search').action;
  const priceFormat = new Intl.NumberFormat('zh-CN', {minimumFractionDigits: 2, maximumFractionDigits: 4, useGrouping: false});
  const percentFormat = new Intl.NumberFormat('zh-CN', {minimumFractionDigits: 2, maximumFractionDigits: 2, useGrouping: false});
  let timer = null;
  let pending = null;
  let running = false;
  let symbols = Array.from(list.querySelectorAll('.fn-market-holding-link'), link => link.dataset.symbol).join(',');
  let inView = typeof IntersectionObserver === 'undefined';

  function render(holdings) {
    const rows = holdings.slice(0, 3);
    const order = rows.map(row => row.symbol).join(',');
    if (order !== symbols) {
      list.replaceChildren(...rows.map(row => {
        const fragment = template.content.cloneNode(true);
        const link = fragment.querySelector('.fn-market-holding-link');
        const url = new URL(marketURL, window.location.href);
        url.searchParams.set('stock', row.symbol);
        url.hash = 'fn-market-panel';
        link.href = url.href;
        link.dataset.symbol = row.symbol;
        return fragment;
      }));
      symbols = order;
    }
    card.hidden = !rows.length;
    rows.forEach((row, index) => {
      const item = list.children[index];
      const current = item.querySelector('.fn-market-holding-price');
      const change = item.querySelector('.fn-market-holding-change');
      const hasPrice = Number.isFinite(row.price) && row.price > 0;
      const hasCost = Number.isFinite(row.cost) && row.cost > 0;
      const hasReturn = hasPrice && hasCost;
      const percent = hasReturn ? (row.price / row.cost - 1) * 100 : 0;
      const value = percentFormat.format(Math.abs(percent));
      const direction = value === '0.00' ? '' : percent > 0 ? 'up' : 'down';
      item.classList.toggle('is-stale', row.stale === true);
      item.querySelector('.fn-market-holding-name').textContent = row.name || row.symbol;
      item.querySelector('.fn-market-holding-cost').textContent = hasCost ? priceFormat.format(row.cost) : '—';
      current.textContent = hasPrice ? priceFormat.format(row.price) : '—';
      current.title = row.as_of ? (row.stale ? '最近报价 ' : '腾讯证券 · ') + row.as_of.slice(0, 19).replace('T', ' ') : '暂未取得报价';
      change.dataset.direction = direction;
      change.textContent = hasReturn ? (direction === 'up' ? '+' : direction === 'down' ? '−' : '') + value + '%' : '—';
    });
  }

  async function refresh() {
    if (!running || pending || !canRefresh()) return;
    const controller = new AbortController();
    const request = {controller, cancelled: false};
    pending = request;
    const started = Date.now();
    const timeout = window.setTimeout(() => controller.abort(), 3000);
    try {
      const response = await fetch(card.dataset.marketHoldings, {cache: 'no-store', credentials: 'same-origin', signal: controller.signal});
      if (!response.ok) throw new Error('Market quote request failed');
      const payload = await response.json();
      const holdings = payload.data?.holdings;
      if (!payload.success || !Array.isArray(holdings)) throw new Error('Market quote response is invalid');
      if (!controller.signal.aborted) render(holdings);
    } catch (error) {
      if (!request.cancelled) {
        list.querySelectorAll('.fn-market-holding').forEach(item => item.classList.add('is-stale'));
      }
    } finally {
      window.clearTimeout(timeout);
      pending = null;
      if (running && canRefresh()) {
        const delay = request.cancelled ? 0 : Math.max(0, started + (card.hidden ? 10000 : 1000) - Date.now());
        timer = window.setTimeout(() => {
          timer = null;
          refresh();
        }, delay);
      }
    }
  }

  function canRefresh() {
    return inView && !document.hidden && card.isConnected;
  }

  function stop() {
    running = false;
    window.clearTimeout(timer);
    timer = null;
    if (pending) {
      pending.cancelled = true;
      pending.controller.abort();
    }
  }

  function start() {
    if (running || !canRefresh()) return;
    running = true;
    refresh();
  }

  window.addEventListener('pagehide', stop);
  window.addEventListener('pageshow', event => { if (event.persisted) start(); });
  document.addEventListener('visibilitychange', () => { if (document.hidden) stop(); else start(); });
  document.addEventListener('crolord:view-leave', stop);
  document.addEventListener('crolord:view-ready', start);
  if (inView) {
    start();
  } else {
    // The intro can be observed before the holdings card has quote data.
    new IntersectionObserver(([entry]) => {
      if (entry.isIntersecting === inView) return;
      inView = entry.isIntersecting;
      if (inView) start();
      else stop();
    }).observe(card.parentElement);
  }
})();
