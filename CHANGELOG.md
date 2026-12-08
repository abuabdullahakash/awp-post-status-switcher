# Changelog

All notable changes to **AWP Post Status Switcher** are documented in this file.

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
