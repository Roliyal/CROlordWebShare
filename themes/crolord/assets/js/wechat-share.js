/* Public-page metadata only. The SDK's owner remains responsible for wx.config. */
(function () {
    'use strict';
    if (!/MicroMessenger/i.test(navigator.userAgent || '')) return;
    var robots = document.querySelector('meta[name="robots"]');
    if (robots && /(?:^|[,\s])noindex(?:$|[,\s])/i.test(robots.content)) return;
    var registered = null;
    function meta(name) {
        var tag = document.querySelector('meta[property="' + name + '"]');
        return tag ? tag.content : '';
    }
    function absolute(value) {
        try {
            var url = new URL(value, location.href);
            return value && /^https?:$/.test(url.protocol) && !url.username && !url.password ? url.href : '';
        } catch (error) { return ''; }
    }
    function prepare() {
        var wx = window.wx;
        if (!wx || wx === registered || typeof wx.ready !== 'function') return;
        var canonical = document.querySelector('link[rel="canonical"]');
        var link = absolute(meta('og:url') || (canonical && canonical.href));
        var image = absolute(meta('og:image'));
        var title = meta('og:title') || document.title;
        if (!link || !image || !title) return;
        registered = wx;
        try {
            wx.ready(function () {
                // One unsupported API must not prevent the other destination.
                try {
                    if (typeof wx.updateTimelineShareData === 'function') wx.updateTimelineShareData({title:title, link:link, imgUrl:image});
                } catch (error) {}
                try {
                    if (typeof wx.updateAppMessageShareData === 'function') wx.updateAppMessageShareData({title:title, desc:meta('og:description'), link:link, imgUrl:image});
                } catch (error) {}
            });
        } catch (error) { registered = null; }
    }
    prepare();
    // Cover an existing integration loading its SDK after the theme, without polling.
    document.addEventListener('load', function (event) {
        if (event.target && event.target.tagName === 'SCRIPT') prepare();
    }, true);
    window.addEventListener('load', prepare, {once:true});
    window.addEventListener('pageshow', prepare);
}());
