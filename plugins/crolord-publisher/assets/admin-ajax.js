(() => {
    'use strict';
    const publisher = window.CrolordPublisher;
    if (!publisher) return;

    publisher.request = async data => {
        const body = new URLSearchParams({nonce: publisher.nonce, ...data});
        if (Object.hasOwn(data, 'code')) delete data.code;
        let response;
        try {
            response = await fetch(publisher.ajax, {method: 'POST', credentials: 'same-origin', body});
        } finally {
            body.delete('code');
            body.delete('key');
        }
        let result;
        try {
            result = await response.json();
        } catch {
            throw new Error('后台返回异常，请刷新页面后重试。');
        }
        if (!result.success) throw new Error(result.data?.message || '请求失败，请重试。');
        return result.data;
    };
})();
