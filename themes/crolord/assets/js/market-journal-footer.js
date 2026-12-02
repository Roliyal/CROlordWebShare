(function () {
    'use strict';

    function packetDialog(footer, dialog) {
        const state = dialog.querySelector('[data-reward-state]');
        const unconfigured = state.textContent;
        const expired = '这份红包已过期。按支付宝规则，发出后 24 小时内可领取。';
        const panel = dialog.querySelector('[data-reward-packet]');
        const phrase = dialog.querySelector('[data-reward-phrase]');
        const expiry = dialog.querySelector('[data-reward-expiry]');
        const status = dialog.querySelector('[data-reward-status]');
        const copyButton = dialog.querySelector('[data-reward-copy]');
        const copyText = copyButton.querySelector('[data-reward-copy-label]') || copyButton;
        const copyLabel = copyText.textContent;
        const url = footer.dataset.rewardUrl;
        let current = null;
        let expiresAt = 0;
        let expiryTimer = 0;

        function showState(text = unconfigured) {
            window.clearTimeout(expiryTimer);
            expiresAt = 0;
            panel.hidden = true;
            phrase.textContent = expiry.textContent = status.textContent = '';
            expiry.removeAttribute('datetime');
            copyText.textContent = copyLabel;
            status.classList.add('screen-reader-text');
            state.textContent = text;
            state.hidden = false;
        }

        async function load() {
            if (!url) return;
            current?.abort();
            showState('正在读取…');
            const started = performance.now();
            const request = new AbortController();
            current = request;
            const wait = window.setTimeout(() => request.abort(), 8000);
            try {
                const response = await fetch(url, {cache: 'no-store', credentials: 'same-origin', signal: request.signal});
                if (!response.ok) throw new Error('packet');
                const result = await response.json();
                if (current !== request || !dialog.open) return;
                if (!result.success) throw new Error('packet');
                const data = result.data;
                const deadline = started + Number(data?.seconds) * 1000;
                if (data?.available === false) {
                    showState(data.status === 'expired' ? expired : unconfigured);
                    return;
                }
                if (data?.available !== true || typeof data.phrase !== 'string' || !/^\d{1,32}$/.test(data.phrase)
                    || !Number.isFinite(deadline)) throw new Error('packet');
                if (deadline <= performance.now()) { showState(expired); return; }
                expiresAt = deadline;
                phrase.textContent = data.phrase;
                expiry.textContent = data.expires || '';
                expiry.dateTime = data.expires_at || '';
                state.hidden = true;
                panel.hidden = false;
                expiryTimer = window.setTimeout(() => showState(expired), Math.max(0, deadline - performance.now()));
            } catch {
                if (current === request && dialog.open) showState('暂时读不到口令，可以关掉再打开。');
            } finally {
                window.clearTimeout(wait);
                if (current === request) current = null;
            }
        }

        async function copy() {
            if (!expiresAt || expiresAt <= performance.now()) {
                showState(expired);
                return;
            }
            const deadline = expiresAt;
            try {
                await navigator.clipboard.writeText(phrase.textContent);
                if (deadline !== expiresAt || !dialog.open) return;
                copyText.textContent = '已复制';
                status.classList.add('screen-reader-text');
                status.textContent = '口令已复制';
            } catch {
                if (deadline !== expiresAt || !dialog.open) return;
                copyText.textContent = copyLabel;
                const selection = window.getSelection();
                const range = document.createRange();
                range.selectNodeContents(phrase);
                selection.removeAllRanges();
                selection.addRange(range);
                status.classList.remove('screen-reader-text');
                status.textContent = '口令已选中，请手动复制。';
            }
        }

        dialog.addEventListener('close', function () {
            if (dialog.open) return;
            current?.abort();
            current = null;
            showState();
        });
        copyButton.addEventListener('click', copy);
        return load;
    }

    document.querySelectorAll('[data-market-journal-footer]').forEach(function (footer) {
        const trigger = footer.querySelector('.crolord-market-footer-trigger');
        const dialog = footer.querySelector('dialog');
        const content = dialog.querySelector('[data-reward-content]');
        const template = footer.querySelector('template');
        const profit = footer.dataset.outcome === 'profit';
        if (typeof dialog.showModal !== 'function' || (profit && !dialog.querySelector('[data-reward-state]'))) return;
        const actions = footer.closest('.reading-story')?.querySelector('[data-article-actions]');
        const like = actions?.querySelector('.crolord-like-wrap');
        if (like) {
            like.after(footer);
            actions.classList.add('has-market-reward');
        }
        footer.hidden = false;
        const loadPacket = profit ? packetDialog(footer, dialog) : null;
        trigger.addEventListener('click', function () {
            if (!profit && !content.childElementCount) {
                content.append(template.content.cloneNode(true));
            }
            dialog.showModal();
            if (loadPacket) loadPacket();
        });
        dialog.addEventListener('click', function (event) {
            if (event.target === dialog || event.target.closest('[data-reward-close]')) {
                dialog.close();
            }
        });
    });

    let mediaPicker;
    let selectedField;
    document.querySelectorAll('[data-reward-media]').forEach(function (field) {
        const choose = field.querySelector('[data-reward-choose]');
        const remove = field.querySelector('[data-reward-remove]');
        const input = field.querySelector('input');
        const name = field.querySelector('[data-reward-file]');
        choose.addEventListener('click', function () {
            selectedField = {input, name, remove};
            if (!mediaPicker) {
                mediaPicker = wp.media({
                    title: '选择收款码图片',
                    button: {text: '使用图片'},
                    library: {type: 'image'},
                    multiple: false
                });
                mediaPicker.on('open', function () {
                    mediaPicker.state().get('selection').reset();
                });
                mediaPicker.on('select', function () {
                    const image = mediaPicker.state().get('selection').first();
                    if (!image) return;
                    selectedField.input.value = image.id;
                    selectedField.name.textContent = image.get('title') || image.get('filename');
                    selectedField.remove.hidden = false;
                });
            }
            mediaPicker.open();
        });
        remove.addEventListener('click', function () {
            input.value = '';
            name.textContent = '未设置';
            remove.hidden = true;
            choose.focus();
        });
    });
})();
