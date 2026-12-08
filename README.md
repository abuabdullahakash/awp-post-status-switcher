# AWP Post Status Switcher

Enterprise-grade WordPress status workflow engine for dynamic status badges, Elementor Dynamic Tags, JetEngine & Elementor Pro multi-filters, time-decay trending sorting, automated expirations, and Haversine geo-radius search.

[![Download Latest Plugin ZIP](https://img.shields.io/badge/%E2%AC%87%EF%B8%8F_Download_Plugin_ZIP-v1.0.8_(1--Click_Install)-2563eb?style=for-the-badge&logo=wordpress&logoColor=white)](https://github.com/abuabdullahakash/awp-post-status-switcher/releases/latest/download/awp-post-status-switcher.zip)

[![CI](https://github.com/abuabdullahakash/awp-post-status-switcher/actions/workflows/ci.yml/badge.svg)](https://github.com/abuabdullahakash/awp-post-status-switcher/actions/workflows/ci.yml)
[![Latest Release](https://img.shields.io/github/v/release/abuabdullahakash/awp-post-status-switcher?color=10b981)](https://github.com/abuabdullahakash/awp-post-status-switcher/releases/latest)
[![Total Downloads](https://img.shields.io/github/downloads/abuabdullahakash/awp-post-status-switcher/total?color=6366f1)](https://github.com/abuabdullahakash/awp-post-status-switcher/releases)
![WordPress 5.8 - 7.0](https://img.shields.io/badge/WordPress-5.8%20--%207.0-21759b?logo=wordpress&logoColor=white)
![PHP 7.4 - 8.3+](https://img.shields.io/badge/PHP-7.4%20--%208.3%2B-777bb4?logo=php&logoColor=white)
![MySQL 8.0 Compatible](https://img.shields.io/badge/MySQL-8.0%20Strict%20Ready-4479a1?logo=mysql&logoColor=white)
[![License: GPL v2+](https://img.shields.io/badge/License-GPLv2%2B-orange.svg)](./LICENSE)

---

## 1-Click Installation

1. Click the blue **[Download Plugin ZIP](https://github.com/abuabdullahakash/awp-post-status-switcher/releases/latest/download/awp-post-status-switcher.zip)** button above to download `awp-post-status-switcher.zip`.
2. In your WordPress dashboard, go to **Plugins → Add New → Upload Plugin**.
3. Choose `awp-post-status-switcher.zip`, click **Install Now**, and then **Activate**.

---

## Engineering & Architecture Highlights

- **Three Custom Indexed Database Tables:**
  - `awpposts_geo_locations` — Stores `latitude`, `longitude`, and 12-character Base32 `geohash` with composite bounding-box filtering (`BETWEEN`) and clamped Haversine distance sorting.
  - `awpposts_trending` — Powers $O(\log N)$ `posts_clauses` SQL `JOIN` sorting, persistent Object Cache (Redis/Memcached) batching, and hourly exponential decay (`* 0.95`) in `5,000`-row primary-key chunks.
  - `awpposts_events_index` — Stores UTC-normalized `start_time` and `end_time` indexes for fast cron warning/expiration sweeps without slow `wp_postmeta` range scans.
- **Scalable Background Migrations:** Action Scheduler and WP-Cron cursor-paginated batch processors (`500` posts/batch) for Trending backfills, Reading Time word counting, and Geo-Location indexing.
- **Defense-in-Depth WordPress Security:** Strict `current_user_can()` capability enforcement, `post_id + feature_key`-bound nonces, `hash_equals()` cryptographic tokens for timer transitions, `$wpdb->prepare()` parameterized queries, DOM-safe escaping, and Cloudflare CIDR-validated IP rate limiting.

---

## User Manual

### 1. Quick Start Guide
1. Open **Status Switcher** in the WordPress admin sidebar.
2. Under **Global Settings**, toggle on the features you need (you can search or filter by industry/action) and click **Save All Configurations**.
3. Open the corresponding category tab on the left (e.g., **General**, **WooCommerce**, **Real Estate**, **Jobs**) and select which **Post Types** each feature applies to.
4. Go to that Post Type's admin list table (`Posts`, `Products`, `Listings`, etc.) and use the **Features** column (**Manage Settings** modal) or **Bulk Actions** (`Set Feature` / `Remove Feature`) to toggle statuses per post.

---

### 2. Built-in Features (37 Workflows + Custom Feature Builder)

| Category | Features Included |
|---|---|
| **General** | Smart Related Posts, Dynamic Time-decay Sorting (Trending), Event & Expiration Logic, Auto State Transition, Post Reading Time, Draft JetEngine Post Types, Show Taxonomy Columns, Members Only, Soft Archived |
| **WooCommerce** | In Stock / Out of Stock, Flash Sale / Deal of the Day, Pre-order Available, Bestseller / Trending, Clearance Sale |
| **Real Estate** | Available vs Sold/Rented, Featured Properties, Price Dropped, Open House, Under Offer |
| **Job Portal** | Applicant Count Column (`awpposts_applicant_count` meta), Open vs Closed Status, Urgent Hiring, Remote Only, Internship Opportunity, Hiring Paused |
| **Directory** | Verified Profiles (Blue Tick), Claimed vs Unclaimed, Geo-Location / Radius Search (`PRO`) |
| **Events** | Upcoming Events, Sold Out |
| **Education** | Enrollment Open/Closed, Certificate Included |
| **Automotive** | Certified Pre-Owned, Reserved |
| **Restaurant** | Chef's Special, Vegan Menu Item, Spicy Menu Item |
| **Custom Builder** | Create unlimited site-specific **Standalone Badges** or **On/Off Status Toggles** with custom labels & Dashicons |

---

### 3. Elementor Pro & JetEngine Listing Grid Filtering
- **JetEngine Listing Grids:** Under your feature's settings, select the target JetEngine Listings. Then edit the Listing Grid in Elementor → **Multi-Filter Features (Custom Plugin)** to filter by one or multiple statuses simultaneously (including `*_off` and `open` states).
- **Elementor Pro Loop Grid / Posts / Portfolio:** Under **Query → Status Switcher Filter**, select any enabled statuses, **Smart Related Posts** (with popover controls for Taxonomy matching, `±20%` numeric meta range matching, Author, Post Type, and exclusions), or **Trending Sorting** (`Dynamic Trending`, `All-Time Popular`, or `Recent Top Views`).

---

### 4. Elementor Dynamic Tags Reference (8 Tags)

All tags appear under the **Status Switcher** group in Elementor Dynamic Tags:

| Dynamic Tag | Purpose |
|---|---|
| **Feature Badge** | Displays the short label (or custom renamed label) when the selected status/state is active on the post. |
| **Has Feature** *(Data Tag)* | Returns `"yes"` if the post matches the selected feature/state (including virtually evaluated AST expirations). Ideal for **JetEngine Dynamic Visibility**. |
| **Post/Feature Count** | Outputs live published post counts filtered by Post Type, Feature/State, and optional Taxonomy/Term. |
| **Status Changed Date** | Outputs the timestamp when a specific status was last toggled on the post. |
| **Status Timer / Expiration** | Renders a formatted expiration date, static countdown text, or live JavaScript countdown (`digital` / `text`) with optional auto-hide or instant transition. |
| **Event & Expiration Logic** | Displays active/expired event badges obeying Global → Taxonomy → Single Post override rules. |
| **Location: Live Distance** | Outputs the real-time Haversine distance (`km` or `mi`) between the visitor's active location cookie and the listing. |
| **Post Reading Time** | Outputs estimated reading time (`200 WPM` default, customizable) using pre-computed Unicode-aware word counts (supports English, Bangla, Arabic, etc.). |

---

### 5. Time & Automation Workflows
- **Auto State Transition (Per-Post Timer):** Click the clock badge (or **Manage Settings**) in the admin list table to schedule a post to switch states (`Status Switcher` mode) or show an expiration badge / fade out (`Display Badge` mode). Backed by both instant frontend AJAX transition and a 5-minute WP-Cron sweep.
- **Event & Expiration Rules Engine:** Configure `event_date` and `expiry_date` meta keys under **General Features → Event & Expiration Logic**, then define cascading rules (**Global Rule** → **Taxonomy Overrides** → **Per-Post Override**) to show badges, move expired posts to Trash, or automatically switch statuses.

---

### 6. Geo-Location & Radius Search
1. Enable **Geo-Location / Radius Search**, assign your listing Post Types, and set your latitude/longitude meta keys (supports separate `latitude`/`longitude` meta, JetEngine Map Field arrays, or `"lat,lng"` strings).
2. Click **Start Sync Process** under **Database Sync & Migration** to index existing listings into `awpposts_geo_locations`.
3. Drop the **Geo-Location / Radius Search** Elementor widget onto your archive/directory page and choose **OpenStreetMap Nominatim**, **Google Maps**, or **Mapbox** (with optional AJAX Listing Refresh and Target Grid ID scoping).
4. **Zero-Config Hosting & Full-Page Cache Compatibility:** Works out of the box on Hostinger (LiteSpeed), GoDaddy (Varnish), SiteGround, Bluehost, and WP Rocket without manual cookie exclusions. Live Distance tags compute Haversine distances client-side on cached HTML, and Radius Search grids silently sync in the background with clean URLs plus automatic `DONOTCACHEPAGE`, LiteSpeed `nocache`, `nocache_headers()`, and `X-Robots-Tag: noindex` headers. *(Note: On aggressive custom Cloudflare setups with "Cache Everything + Ignore Query Strings", enable **AJAX Listing Refresh** on JetEngine grids so updates bypass edge query-string stripping via `POST admin-ajax.php`.)*

---

### 7. Frontend Shortcodes & Admin Rebuild Tools

- **Frontend Toggle Button** *(visible to logged-in post authors and editors with permission)*:
  ```text
  [awpposts_toggle_button feature="closed" post_id="123"]
  ```
- **Radius Filter Button & Slider:**
  ```text
  [awpposts_radius_filter label_default="Use My Location" label_active="Location Active (Click to reset)" min_radius="1" max_radius="100"]
  ```
- **Admin Rebuild Utilities:**
  - **Tools → AWP Trending Rebuild** — Backfills existing published posts into `awpposts_trending`.
  - **Tools → AWP Reading Time Rebuild** — Backfills `_awpposts_word_count` meta for existing published posts.

---

## Author & License

Built by **Abu Abdullah Akash** — [LinkedIn](https://www.linkedin.com/in/akash-wpexpert)

Licensed under the **GNU General Public License v2.0 or later** ([LICENSE](./LICENSE)).
