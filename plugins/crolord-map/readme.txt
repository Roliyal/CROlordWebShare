=== crolord-map ===
Contributors: issac
Requires at least: 6.2
Requires PHP: 7.4
Stable tag: 1.6.17
License: GPL-2.0-or-later

Wayfarer travel map with place indexes, linked posts, search, clusters, optional detailed tiles and a local Canvas overview. The search field sits beside the map label on the right. Country/year dropdowns are removed; search still matches cities, regions, years and linked stories. Existing records and original Mac typography remain intact.

Deactivate fieldnotes-travel-map before enabling this replacement. Legacy fntm settings/content types and [fieldnotes_travel_map] / [fieldnotes_travel_countries] shortcodes remain compatible. New and old theme template directories are recognized. Existing Mapbox token and location data are retained. External basemaps require suitable network access.

Leaflet, MarkerCluster and Natural Earth assets retain their included licenses and attribution.
Source and versioned ZIP: https://github.com/Roliyal/CROlordWebShare

= 1.6.17 =
Remove the visible opening sentence above the Wayfarer map. Retain an accessible map heading, the statistics/search row, existing map view and footprint drawer.

= 1.6.15 =
Place the title above a separate statistics/search row; tighten the page spacing. Recalculate the map size before fitting visible places, use quarter-step overview zoom, and retain the geographic center when resizing. The footprint drawer stays hidden by default and opens when searching. Existing places, stories, settings and attribution are retained.

= 1.6.1 =
Remove the country/year dropdowns and align search beside the map label. Remove the long Leaflet attribution overlay; retain required data attribution in a compact source area adjacent to the map. Detailed Mapbox tiles retain the original Mapbox wordmark and required links only while active. Local overview, visited regions, real cached city outlines, points, clustering and search are preserved. Uploading the ZIP applies all changes without a server script or data migration.

= 1.5.1 =
Recognize crolord and its child themes when initializing the original ten labelled sample places. Initialize only during an administrator visit, preserve all existing places (including drafts, private records and trash), respect intentional empty sites, and do not mark blocked writes as complete. Existing real locations, relationships, map settings, layout and filters are retained.

= 1.4.3 =
Batch related post, term and attachment caches before rendering map data. Smaller fallback previews when used with crolord 2.2.0. Original map layout, controls and records are preserved.

== 在线授权 ==
本站组件支持域名绑定的在线授权。按仓库 docs/licensing.md 部署服务及设置发行公钥；后台「设置 → crolord 授权」可激活、验证与释放授权。现有站点默认兼容模式，开启授权限制后才控制受保护操作。

= 1.5.2 =
Background cache for real OpenStreetMap city Polygon/MultiPolygon boundaries via Nominatim. Existing places are queued once on an administrator visit; WordPress Cron and outbound HTTPS are required. Each lookup is serialized and cached, with simplified geometry capped at 3000 coordinates. Public rendering never calls a geocoder. Valid cached shapes highlight on the existing map and in city silhouette modules; unsupported or failed geometry leaves original points and covers intact. Saving a place retries an uncached boundary. Attribution is retained.

Article related-place links return to #place-ID on the actual Wayfarer page, selecting the matching map point and revealing its sidebar item. Cards link only to existing public, unprotected associated articles. Search, country/year filters, clusters, original map layout, coordinates and relationships are retained. Boundary caches are invalidated when coordinates change.

Default endpoint: https://nominatim.openstreetmap.org/reverse
To use an authorized alternate service, set CROLORD_MAP_GEOCODER_URL to its HTTPS reverse endpoint. Observe the service policy; the default implementation holds a 20-second global lease between lookups, identifies the site, and stores results. OpenStreetMap data: https://www.openstreetmap.org/copyright (ODbL). Nominatim policy: https://operations.osmfoundation.org/policies/nominatim/ . Cities without a suitable returned boundary do not receive an invented outline.

= 1.5.3 =
Remove only the duplicate place/travel-note card grid below the map. Preserve the original map, sidebar, points, city outlines, filters, articles and stored data. #place-ID selects the map point and corresponding sidebar item.
