Crolord 2.4.97 — WordPress journal theme by issac
Requires WordPress 6.2+, PHP 7.4+.

Install or update
Upload crolord-2.4.97.zip in Appearance > Themes > Add New > Upload Theme and replace the installed Crolord theme. Keep the database, wp-content/uploads and existing settings. This package updates the theme only. Companion plugins and external execution services are installed separately.

Current performance behavior
- Public home and theme-owned columns include their critical styles and small navigation script in the document. Empty columns use a smaller section stylesheet. Custom page content, password forms, child themes, Customizer and CROLORD_FULL_STYLES retain full stylesheet fallbacks.
- Wayfarer's bundled map stylesheet is inlined with its Leaflet icon URLs rebased to the plugin directory. Unknown or customized stylesheet sources stay external.
- First-visit script delivery preserves WordPress before/after inline companions and their order. Scripts with custom loading, CSP or integrity attributes keep their external tag.
- Markets stops automatic polling and chart rebuilding while the quote panel is offscreen or the page is hidden. Closed markets check the clock once per minute. Manual refresh, chosen intervals, data timestamps, stale labels and back/forward restoration remain available.
- Above-fold column logos receive high fetch priority while retaining the selected image, transparent appearance and 35px size. Homepage hero priority is retained.
- Native cross-page navigation is never delayed or replaced. Explicit public menu destinations use bounded resource warming; slow connections and save-data preferences are respected. Initial content remains visible.

Columns and integrations
About, Wayfarer, Boughs, Markets and Keepsakes retain their existing pages, slugs and content. About's carousel pauses offscreen and in background. Markets displays real provider data with source and as-of information; it may be delayed. Keepsakes supports configured product links and the separate companion plugin. No simulated prices, purchase success or external publishing success is generated.

Logo and sharing
The original page Logo is distinct from its opaque 300px JPEG share thumbnail and PNG favicon fallback. Derivatives are generated once on an administrator visit. Public columns and articles can pass metadata to an independently configured WeChat JS-SDK. The theme does not supply SDK authorization or a valid wx.config signature. Native Web Share destinations belong to the browser and operating system; handing content to a share sheet does not prove a Moments post. Validate WeChat cards on the actual phone.

Article actions preserve native text selection, copy indentation, accessible focus, voting and platform sharing. Existing authentication, private pages, comment moderation and plugin data remain in place. The theme does not change the site's permalink setting or manage its gateway, DNS, server cache headers or TLS configuration.

Source and companion components
https://github.com/Roliyal/CROlordWebShare
Licenses and third-party attribution remain in their component directories.
