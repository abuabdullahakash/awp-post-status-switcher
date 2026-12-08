# Changelog

All notable changes to **AWP Post Status Switcher** are documented in this file.

## [1.0.9] - 2026-12-08
### Fixed
- Fixed Elementor 3.26+ Optimized Markup detection (`findDirectWidgetContainer`) and selector escaping during background radius grid swaps, plus re-initialization for `elementor-widget-jet-listing-grid`.
- Fixed JetEngine Listing Grid radius distance sorting so listings enabled under `radius_search` work even when not explicitly listed in `awpposts_selected_listings`.
- Fixed legacy non-numeric AST expiration string comparison in `handle_frontend_instant_transition()` and aligned `Awpposts_Frontend_Injector` datetime parsing with `wp_timezone()`.
- Allowed split `home_url()` / `site_url()` hosts during AJAX transition and Trending REST referer validation.

### Security
- Enforced `absint()` non-negative offset bounds and deterministic `ID ASC` ordering in Geo Migration batch queries.
- Enforced strict array comparison (`true`) and `sanitize_key()` validation when saving drafted JetEngine CPT slugs.

## [1.0.8] - 2026-12-08
### Added
- **Universal Hosting & Full-Page Cache Compatibility (`Awpposts_Cache_Compat`):** Plug-and-play Radius Search and Live Distance support across Hostinger (LiteSpeed Cache), GoDaddy (Varnish), SiteGround, WP Rocket, Bluehost, and Cloudflare without manual cookie-exclusion configuration.
- **Elementor Pro Loop Grid / Posts Radius Support:** Selecting `Enable Radius Search` in Elementor Pro Loop Grid, Posts, or Portfolio query controls now applies indexed bounding-box Haversine sorting and background grid sync.

### Fixed
- Converted `Location: Live Distance` Dynamic Tag to output cache-safe listing coordinates (`data-lat`/`data-lng`) and hydrate exact Haversine distance client-side in `frontend.js` with `0` extra server load.
- Prevented full-page caches from leaking or freezing visitor location cookies inside Radius Widget and `[awpposts_radius_filter]` shortcode HTML by hydrating controls cleanly on load and syncing mismatched grids silently via clean-URL background fetch.

### Security
- Added strict GET/POST/COOKIE geo context precedence validation (`-90..90` / `-180..180`, clamped radius `0.1..5000`), zero-PII FNV-1a grid signatures, and automatic `DONOTCACHEPAGE` / LiteSpeed / `nocache_headers()` + `X-Robots-Tag: noindex, nofollow` headers scoped exclusively to valid geo query requests.

## [1.0.7] - 2026-12-08
### Security
- Hardened REST, AJAX, frontend shortcode, and bulk action endpoints with strict capability checks, feature whitelisting, and `post_id + feature_key`-bound nonces.
- Prevented unauthenticated exposure of `_awpposts_ast_token` and rule metadata for unpublished or password-protected posts.
- Fixed DOM and stored XSS vectors in admin modals, dynamic listing pills, toast notifications, and geocoding autocomplete suggestions.
- Enforced `SameSite=Lax` (and `Secure` over HTTPS) on location filter cookies and fixed strict referer host validation.

### Fixed
- Fixed cross-tab settings preservation so saving any category tab never wipes `awpposts_event_logic_rules` or unassigned feature `extra_settings`.
- Fixed Event Rules UI taxonomy rendering and canonical `_off` / `open` status transitions.
- Implemented missing `awpPssFrontendToggle` JavaScript handler for `[awpposts_toggle_button]` and eliminated redundant AJAX expiration hydration storms.
- Fixed Elementor Pro Loop Grid / Posts query integration, `_off` filter options, `Post Count` Dynamic Tag (`wc_flash_sale` and `*_off` states), Unicode/Bangla `Reading Time` word counting, and MySQL 8 strict-mode schema compatibility.
- Fixed Haversine `acos()` domain clamping for exact-location matches, added indexed bounding-box filtering, and enabled AJAX refresh on slider/number radius controls.
- Removed duplicate frontend view tracker script requests and cleaned up legacy dead files.

## [1.0.5] - 2026-01-01
- Resolved AJAX listing and bulk action security validations with capability checks.
- Completed submission-readiness security audit.

## [1.0.4] - 2025-12-01
- Updated text domain and metadata for WordPress.org compatibility.
- Expanded readme feature and privacy documentation.
- Added nonce verification for JetEngine CPT drafting settings.

## [1.0.3] - 2025-11-01
- Refactored for WordPress.org submission with standard `readme.txt` and version requirements.

## [1.0.0] - 2025-10-01
- Initial internal release.
