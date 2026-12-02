=== crolord-map ===
Contributors: issac
Requires at least: 6.2
Requires PHP: 7.4
Stable tag: 1.6.25
License: GPL-2.0-or-later

Wayfarer travel map with a local Canvas overview, place indexes, linked posts, search, and marker clusters. Search matches cities, regions, years, and linked stories.

Deactivate fieldnotes-travel-map before enabling this replacement. Legacy fntm settings/content types and [fieldnotes_travel_map] / [fieldnotes_travel_countries] shortcodes remain compatible. The Mapbox public token is used for place searches in the editor.

Leaflet, MarkerCluster and Natural Earth assets retain their included licenses and attribution.
The TW flag image uses the public domain artwork at https://commons.wikimedia.org/wiki/File:Flag_of_the_Republic_of_China.svg
Source and versioned ZIP: https://github.com/Roliyal/CROlordWebShare

= 1.6.25 =
Remove unused tile and dropdown code, reduce editor asset loading, and update only the location relationships that changed.

= 1.6.24 =
Use a local Taipei flag image in related places and the country list.

= 1.6.23 =
Pack the same Natural Earth coordinates into a smaller atlas. Build the place index when it opens or is needed for search. The map scales on wide screens.

= 1.6.22 =
Remove the decorative arrow from each place card in the Wayfarer index. Place selection and related story links remain available.

= 1.6.21 =
Show the footprint button on the map overview. Opening the place index or a place detail hides the button until that panel closes. The map and keyboard can dismiss the index.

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

= 1.5.2 =
Background cache for real OpenStreetMap city Polygon/MultiPolygon boundaries via Nominatim. Existing places are queued once on an administrator visit; WordPress Cron and outbound HTTPS are required. Each lookup is serialized and cached, with simplified geometry capped at 3000 coordinates. Public rendering never calls a geocoder. Valid cached shapes highlight on the existing map and in city silhouette modules; unsupported or failed geometry leaves original points and covers intact. Saving a place retries an uncached boundary. Attribution is retained.

Article related-place links return to #place-ID on the actual Wayfarer page, selecting the matching map point and revealing its sidebar item. Cards link only to existing public, unprotected associated articles. Search, country/year filters, clusters, original map layout, coordinates and relationships are retained. Boundary caches are invalidated when coordinates change.

Default endpoint: https://nominatim.openstreetmap.org/reverse
To use an authorized alternate service, set CROLORD_MAP_GEOCODER_URL to its HTTPS reverse endpoint. Observe the service policy; the default implementation holds a 20-second global lease between lookups, identifies the site, and stores results. OpenStreetMap data: https://www.openstreetmap.org/copyright (ODbL). Nominatim policy: https://operations.osmfoundation.org/policies/nominatim/ . Cities without a suitable returned boundary do not receive an invented outline.

= 1.5.3 =
Remove only the duplicate place/travel-note card grid below the map. Preserve the original map, sidebar, points, city outlines, filters, articles and stored data. #place-ID selects the map point and corresponding sidebar item.
