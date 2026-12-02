Crolord 2.4.228 — WordPress journal theme
Requires WordPress 6.2+, PHP 7.4+.

Install or update
Upload crolord-2.4.228.zip in Appearance > Themes > Add New > Upload Theme and replace the installed Crolord theme. Keep the database, wp-content/uploads and existing settings. Companion plugins and external execution services are installed separately.

Current performance behavior
- With WP Super Cache enabled, cache cleanup or invalidation queues an anonymous warmup for the homepage and public section entry pages. Echoes and parameterized pages continue to bypass shared cache.
- Mobile input fields use shared keyboard-aware positioning.
- Comment sections use spacing between the discussion and reply form. Pair this theme with Comment-tools 1.9.12 for matching styles.
- The public package uses native system fonts. Installations with the locally licensed webfont set load fonts by character range.
- Article and column stylesheets are reusable across navigation. Theme-owned columns with empty page content use the smaller section stylesheet. Custom content, password forms, child themes and the full-style switch retain their fallback styles.
- The homepage and eligible Echoes pages include critical styles in the document. Wayfarer loads the map stylesheet from the map plugin.
- Wayfarer displays its map, toolbar and decorative walking scene. Both responsive sizes of the walking scene are bundled.
- First-visit script delivery preserves WordPress before/after inline companions and their order. Scripts with custom loading, CSP or integrity attributes keep their external tag.
- Markets renders the last available holdings quotes and checks for new snapshots every second during trading while the panel is visible. Intraday and historical charts update independently. The display includes the provider's quote timestamp.
- The homepage preloads the responsive cover of the latest public Wayfarer post and links to that post.
- Public navigation prepares a single destination on pointer or keyboard intent. Browsers that support prerendering can prepare the first view of About, Wayfarer, and Boughs. Touch and fallback browsers retain native navigation. Shared section styles can warm after home loads. Reduced-data connections and private pages skip background work. CSS and JavaScript versions are based on file content. Run node tools/build-asset-versions.cjs after rebuilding the assets.

Columns and integrations
Boughs uses its original photo and responsive WebP illustrations with current project descriptions. The detail views reuse public previews where available.
Wayfarer and Boughs articles use the Markets support dialog and its configured Alipay and WeChat Pay images. Each section has its own invitation and dialog title in the article actions row.
Market notes display support while a position remains open. Confirmed closing results select the loss support dialog or the Echoes red-packet dialog.
About, Wayfarer, Boughs, Markets and Keepsakes retain their existing pages, slugs and content. Markets displays real provider data with source and as-of information; it may be delayed. Keepsakes supports configured product links and the separate companion plugin. No simulated prices, purchase success or external publishing success is generated.
Architecture thumbnails keep their original proportions in the home feed, category lists and search. Image holders use the page surface and photographs retain their existing crop.

Site identity and contacts
Configure the footer registration number and optional bundled mark in Appearance > Customize > Site Identity. Add About links in Appearance > Customize > About and the WeChat media attachment or Douyin share URL in Appearance > Boughs. These settings have empty contact defaults in the public package.

Logo and sharing
The original page Logo is distinct from its opaque 300px JPEG share thumbnail and PNG favicon fallback. Derivatives are generated once on an administrator visit. Public columns and articles can pass metadata to an independently configured WeChat JS-SDK. The theme does not supply SDK authorization or a valid wx.config signature. Native Web Share destinations belong to the browser and operating system; handing content to a share sheet does not prove a Moments post. Validate WeChat cards on the actual phone.

Article actions preserve native text selection, copy indentation, accessible focus, voting and platform sharing. Existing authentication, private pages, comment moderation and plugin data remain in place. The theme does not change the site's permalink setting or manage its gateway, DNS, server cache headers or TLS configuration.

Source and companion components
https://github.com/Roliyal/CROlordWebShare
Licenses and third-party attribution remain in their component directories.

About films
The films in template-parts/about-films.php link to their title pages on MUBI. The public package displays the titles on the carousel background. Installations with licensed stills can supply them at the paths listed in the template. The current title stays in place while it is focused or hovered.
The Twilight forest still is from the high-resolution press photo published by HeyUGuys. The Flipped still is from the IMDb photo gallery. The Shawshank rain still is from the 4K UHD gallery published by High Def Disc News.

Theme text and the editor use native SF and PingFang font stacks in the public package. Installations with permission to host the complete webfont set can supply the font files as described in assets/fonts/README.txt.
