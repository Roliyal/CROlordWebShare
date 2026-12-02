(function () {
    'use strict';

    async function refresh(card) {
        if (card.dataset.crolordHoldingBusy) return;
        card.dataset.crolordHoldingBusy = 'true';
        const controller = new AbortController();
        const timeout = window.setTimeout(() => controller.abort(), 12000);
        const options = {credentials: 'same-origin', cache: 'no-store', signal: controller.signal};
        try {
            const url = new URL(card.dataset.crolordHoldingUrl, location.href);
            if (url.origin !== location.origin) return;
            let result = await fetch(url, options).then(response => response.json());
            if (result.data?.code === 'quote_pending') {
                await new Promise(resolve => window.setTimeout(resolve, 700));
                result = await fetch(url, options).then(response => response.json());
            }
            if (result.success !== true || typeof result.data?.card !== 'string') throw new Error('holding');
            card.outerHTML = result.data.card;
        } catch {
            const stamp = card.querySelector('[data-crolord-holding-time]');
            if (stamp && !card.hasAttribute('data-market-date')) stamp.textContent = '最新行情暂不可用';
        } finally {
            window.clearTimeout(timeout);
            delete card.dataset.crolordHoldingBusy;
        }
    }

    function refreshPage() {
        document.querySelectorAll('[data-crolord-holding-url]').forEach(refresh);
    }
    refreshPage();
    window.addEventListener('pageshow', event => { if (event.persisted) refreshPage(); });
})();
