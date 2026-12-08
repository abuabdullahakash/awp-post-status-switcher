=== AWP Post Status Switcher ===
Contributors: abuabdullahakash
Tags: post status, elementor, jetengine, custom status, dynamic tags
Requires at least: 5.8
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.0.9
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add configurable status workflows, badges, filters, Elementor dynamic tags, and radius search tools for WordPress listings.

== Description ==

AWP Post Status Switcher helps site owners create configurable status workflows for posts, products, directories, jobs, events, courses, vehicles, restaurant items, and other listing-based content.

The plugin stores status data in WordPress and can expose that data through admin list-table tools, frontend toggle buttons, Elementor query controls, Elementor dynamic tags, and optional location/radius search tools.

= Main Features =

* 37 built-in workflow features across general, WooCommerce, real estate, jobs, directory, events, education, automotive, and restaurant use cases.
* Custom feature builder for creating site-specific badges or status toggles.
* Admin list-table column with per-post status management modal.
* Bulk actions to add or remove configured features from multiple posts.
* Elementor and JetEngine listing query controls for status-based filtering.
* Elementor dynamic tags for badges, status dates, feature conditions, post counts, timers, and live distance output.
* Frontend shortcodes for author/admin status toggles and location radius filtering.
* Optional auto state transitions using WP-Cron.
* Optional geo-location indexing, caching, and distance sorting for directory-style listings.

= Built-In Feature Groups =

* General: smart related posts, trending posts, event/expiration logic, auto state transition, post reading time, JetEngine CPT drafting, taxonomy columns, members only, soft archive.
* WooCommerce: stock status, flash sale, pre-order, bestseller, clearance sale.
* Real Estate: sold/rented, featured property, price dropped, open house, under offer.
* Jobs: applicant count, open/closed, urgent hiring, remote only, internship, hiring paused.
* Directory: verified profile, claimed listing, radius search.
* Events: upcoming event, sold out.
* Education: enrollment open/closed, certificate included.
* Automotive: certified pre-owned, reserved.
* Restaurant: chef's special, vegan, spicy.

== Installation ==

1. Upload the `awp-post-status-switcher` folder to `/wp-content/plugins/`, or install the plugin ZIP through the WordPress Plugins screen.
2. Activate the plugin from the Plugins screen.
3. Open Status Switcher in the WordPress admin menu.
4. Enable the features you need and assign them to the relevant post types.
5. Use the available admin tools, shortcodes, or Elementor controls to display and filter status data.

== Frequently Asked Questions ==

= Does it work without JetEngine? =

Yes. Status toggles and several admin/listing features can work with standard WordPress post types. JetEngine and Elementor are only required for the JetEngine/Elementor-specific controls, widgets, and dynamic tags.

= Does the plugin create custom database tables? =

Yes. Depending on the features you enable, the plugin creates custom tables for optional radius search (`awpposts_geo_locations`), built-in trending view tracking (`awpposts_trending`), and event expiration indexing (`awpposts_events_index`).

= Does the plugin contact external services? =

Only when location features are used. The browser may contact OpenStreetMap Nominatim, Google Maps, or Mapbox for address autocomplete or reverse geocoding, depending on the provider selected in the widget/settings and any configured API keys.

= Does the plugin track users? =

The plugin does not contact any external analytics or third-party tracking servers. If you explicitly enable the optional Built-in Trending View Counter, a lightweight local script sends view events to your own site's REST API and uses a temporary 12-hour MD5 hash of visitor IP and User-Agent solely for anti-spam rate limiting. Location features can also store temporary browser cookies for latitude, longitude, radius, target grid, and address so listing filters can work.

== Privacy ==

AWP Post Status Switcher stores plugin settings, enabled feature assignments, status terms, transition timer metadata, optional view counts/trending scores, and optional geo-location indexes in the local WordPress database. When the optional Built-in Trending View Counter is active, visitor IP and User-Agent are temporarily hashed (MD5) in memory/transients for 12 hours to prevent duplicate view inflation and are never sent externally.

If site owners enable location autocomplete, reverse geocoding, browser geolocation, or radius filtering, visitor address or coordinate data may be sent from the visitor browser to the configured location provider. Supported providers include:

* OpenStreetMap Nominatim: https://nominatim.org/
* Google Maps Platform: https://mapsplatform.google.com/
* Mapbox: https://www.mapbox.com/

Provider policies and terms:

* OpenStreetMap Nominatim Usage Policy: https://operations.osmfoundation.org/policies/nominatim/
* Google Maps Platform Terms: https://cloud.google.com/maps-platform/terms
* Mapbox Terms: https://www.mapbox.com/legal/tos/

Site owners should disclose any enabled location provider in their own privacy policy.

== Changelog ==

= 1.0.9 =
* Fixed frontend Elementor 3.26+ Optimized Markup grid swapping and JetEngine Listing Grid AJAX/radius re-initialization.
* Fixed JetEngine Listing Grid radius sorting when listings are assigned to Radius Search independently of Multi-Filter status listings.
* Hardened legacy Auto State Transition expiration string parsing, unified wp_timezone() interpretation in Frontend Injector, and added split home_url()/site_url() host support on referer checks.
* Hardened geo migration offset validation/deterministic ID ordering and strict JetEngine CPT drafting key sanitization.

= 1.0.8 =
* Added zero-config 3-layer full-page cache and universal hosting compatibility (Hostinger LiteSpeed, GoDaddy Varnish, SiteGround, WP Rocket, Bluehost, Cloudflare) for Geo-Location / Radius Search and Live Distance.
* Moved Location: Live Distance calculation to client-side Haversine hydration with cache-safe listing coordinate attributes so cached pages always show each visitor's exact distance.
* Added automatic background listing-grid synchronization with opaque FNV-1a geo signatures, DONOTCACHEPAGE / LiteSpeed nocache / HTTP no-cache headers, and X-Robots-Tag: noindex on geo query requests.
* Eliminated server-side visitor cookie baking in Geo Widget and Radius Filter shortcode HTML, plus added Elementor Pro Loop Grid / Posts radius sorting support.

= 1.0.7 =
* Hardened REST, AJAX, shortcode, and bulk action endpoints with strict capability, nonce, and feature whitelist validation.
* Fixed cross-tab settings preservation for Event Logic rules and per-feature extra settings.
* Fixed Elementor Pro loop queries, Dynamic Tag counts, Unicode reading time word counting, and MySQL 8 strict mode compatibility.
* Eliminated duplicate view-tracker requests, frontend AJAX hydration storms, and DOM/stored XSS vectors.

= 1.0.5 =
* Resolved AJAX listing and bulk action security vulnerabilities by implementing capability check validations.
* Completed full submission-readiness security audit.
 
= 1.0.4 =
* Updated text domain and metadata for WordPress.org compatibility.
* Expanded readme feature and privacy documentation.
* Added nonce verification for JetEngine CPT drafting settings.
* Reduced promotional admin content and clarified external service usage.

= 1.0.3 =
* Refactored for WordPress.org submission.
* Included standard readme.txt.
* Required WordPress and PHP versioning added.

= 1.0.0 =
* Initial internal release.
