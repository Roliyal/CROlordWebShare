/* Local reactions and user-initiated native sharing. */
(function () {
    'use strict';
    var root = document.querySelector('[data-article-actions]');
    var config = window.crolordArticleConfig;
    if (!root || !config) return;
    var like = root.querySelector('[data-like]');
    var likeStatus = root.querySelector('[data-like-status]');
    var state = null, pendingState = null, voting = false, sharing = false;
    var wechat = root.querySelector('[data-wechat]');
    var feedback = root.querySelector('[data-share-feedback]');
    var shareUrl = root.dataset.shareUrl;

    function request(method, values) {
        var data = new URLSearchParams(Object.assign({action:'crolord_like', post_id:root.dataset.postId}, values || {}));
        var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
        var timer = controller ? window.setTimeout(function () { controller.abort(); }, 15000) : null;
        return fetch(config.ajaxUrl + (method === 'GET' ? '?' + data.toString() : ''), {
            method:method, credentials:'same-origin', cache:'no-store',
            headers:method === 'POST' ? {'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'} : {},
            body:method === 'POST' ? data.toString() : undefined,
            signal:controller ? controller.signal : undefined
        }).then(function (response) {
            return response.json().then(function (result) {
                if (!response.ok || !result.success) {
                    var error = new Error(result.data && result.data.message || config.error);
                    error.status = response.status;
                    throw error;
                }
                if (!result.data || !Number.isInteger(result.data.count) || result.data.count < 0 || typeof result.data.liked !== 'boolean' || typeof result.data.nonce !== 'string') throw new Error(config.error);
                return result.data;
            });
        }).finally(function () { if (timer) window.clearTimeout(timer); });
    }

    function renderState(value) {
        state = value;
        like.setAttribute('aria-pressed', String(value.liked));
        like.setAttribute('aria-label', value.liked ? config.liked : config.like);
        like.title = value.liked ? config.liked : config.like;
        root.querySelector('.crolord-like-wrap').classList.remove('has-error');
    }

    function ensureState(refresh) {
        if (pendingState) return pendingState;
        if (state && !refresh) return Promise.resolve(state);
        pendingState = request('GET').then(function (value) { renderState(value); return value; }).finally(function () { pendingState = null; });
        return pendingState;
    }

    like.addEventListener('click', function () {
        if (voting) return;
        voting = true;
        like.disabled = true;
        like.setAttribute('aria-busy', 'true');
        likeStatus.textContent = '';
        ensureState().then(function (value) {
            if (value.liked) return value;
            return request('POST', {nonce:value.nonce}).catch(function (error) {
                if (error.status !== 403) throw error;
                return ensureState(true).then(function (current) { return request('POST', {nonce:current.nonce}); });
            });
        }).then(function (value) {
            renderState(value);
            likeStatus.textContent = config.thanks;
        }).catch(function (error) {
            root.querySelector('.crolord-like-wrap').classList.add('has-error');
            likeStatus.textContent = error.name === 'AbortError' ? config.error : error.message || config.error;
        }).finally(function () {
            voting = false;
            like.disabled = false;
            like.removeAttribute('aria-busy');
        });
    });

    if ('IntersectionObserver' in window) {
        var observer = new IntersectionObserver(function (entries) {
            if (entries.some(function (entry) { return entry.isIntersecting; })) {
                observer.disconnect();
                ensureState().catch(function () {});
            }
        });
        observer.observe(root);
    }

    var shareData = { title: root.dataset.shareTitle || document.title, url: shareUrl };
    var inWechat = /MicroMessenger/i.test(navigator.userAgent || '');
    // A WeChat webview must use WeChat's own menu. Re-entering its iOS share
    // extension through navigator.share can close the sheet without opening a recipient.
    var shareLabel = inWechat ? '用微信右上角菜单分享' : (window.isSecureContext && typeof navigator.share === 'function' ? config.nativeShareLabel : config.shareHelpLabel);
    if (shareLabel) { wechat.title = shareLabel; wechat.setAttribute('aria-label', shareLabel); }

    function shareNotice(text) {
        feedback.textContent = text || '';
        feedback.hidden = !text;
    }

    function shareFinished(error) {
        sharing = false;
        wechat.removeAttribute('aria-busy');
        wechat.disabled = false;
        if (!error) {
            // Web Share only reports OS handoff, never a sent message or saved favorite.
            shareNotice('分享面板已关闭，发送或收藏结果请在微信中确认。如未完成，可从浏览器自带分享菜单重试。');
            return;
        }
        if (error.name === 'AbortError') {
            shareNotice('分享已取消或未进入微信，可从浏览器自带分享菜单重试。');
            return;
        }
        shareNotice(config.shareError);
    }

    wechat.addEventListener('click', function () {
        if (sharing) return;
        shareNotice('');
        if (inWechat) {
            shareNotice('请点微信右上角「···」，选择「发送给朋友」「分享到朋友圈」或「收藏」。');
            return;
        }
        if (!window.isSecureContext || typeof navigator.share !== 'function') {
            shareNotice(config.shareUnavailable);
            return;
        }
        try {
            if (typeof navigator.canShare === 'function' && !navigator.canShare(shareData)) {
                shareNotice(config.shareUnavailable);
                return;
            }
            sharing = true;
            wechat.disabled = true;
            wechat.setAttribute('aria-busy', 'true');
            // Keep the OS share call in the click task; no fetch or await consumes activation.
            var nativeShare = navigator.share(shareData);
            Promise.resolve(nativeShare).then(function () { shareFinished(); }, shareFinished);
        } catch (error) { shareFinished(error); }
    });
}());
