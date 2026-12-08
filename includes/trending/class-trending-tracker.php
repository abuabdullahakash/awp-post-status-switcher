<?php
/**
 * Trending View Tracker
 * Handles REST API based view counting with cache-first batching and anti-fraud protection.
 *
 * @package AWP_Post_Status_Switcher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Trending_Tracker {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_route' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_tracker_script' ) );
	}

	/**
	 * Register the Nonceless REST API route.
	 */
	public static function register_rest_route() {
		register_rest_route( 'awp/v1', '/track-trending-view/(?P<id>\d+)', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'track_view' ),
			'permission_callback' => '__return_true', // Nonceless for guests. Security handled in callback.
			'args'                => array(
				'id' => array(
					'validate_callback' => function( $param, $request, $key ) {
						return is_numeric( $param ) && absint( $param ) > 0;
					}
				),
			),
		) );
	}

	/**
	 * Check if an IP belongs to Cloudflare's public ranges.
	 */
	private static function is_cloudflare_ip( $ip ) {
		$cf_ipv4 = array(
			'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
			'141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
			'197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
			'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		);
		$cf_ipv6 = array(
			'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
			'2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
		);

		if ( strpos( $ip, ':' ) === false ) {
			$ip_long = ip2long( $ip );
			if ( false !== $ip_long ) {
				foreach ( $cf_ipv4 as $cidr ) {
					list( $subnet, $mask ) = explode( '/', $cidr );
					if ( ( $ip_long & ~( ( 1 << ( 32 - $mask ) ) - 1 ) ) === ip2long( $subnet ) ) {
						return true;
					}
				}
			}
		} else {
			$ip_bin = inet_pton( $ip );
			if ( false !== $ip_bin ) {
				foreach ( $cf_ipv6 as $cidr ) {
					list( $subnet, $mask ) = explode( '/', $cidr );
					$subnet_bin = inet_pton( $subnet );
					$bytes = (int) ( $mask / 8 );
					$bits = (int) $mask % 8;
					
					if ( substr( $ip_bin, 0, $bytes ) === substr( $subnet_bin, 0, $bytes ) ) {
						if ( $bits === 0 ) return true;
						$ip_byte = ord( $ip_bin[$bytes] );
						$subnet_byte = ord( $subnet_bin[$bytes] );
						$mask_byte = ~( ( 1 << ( 8 - $bits ) ) - 1 ) & 0xFF;
						if ( ( $ip_byte & $mask_byte ) === ( $subnet_byte & $mask_byte ) ) return true;
					}
				}
			}
		}
		return false;
	}

	/**
	 * Accurately resolve IP address behind proxies like Cloudflare.
	 */
	private static function get_client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '127.0.0.1';

		// Security Hardening: Blindly trusting HTTP_X_FORWARDED_FOR allows an attacker to easily
		// bypass IP rate limits by sending a forged header. 
		// We securely auto-detect Cloudflare IPs using strict CIDR math.
		$trusted_proxies = apply_filters( 'awpposts_trusted_proxy_ips', array() );
		$is_trusted = ! empty( $trusted_proxies ) && in_array( $ip, $trusted_proxies, true );
		
		if ( ! $is_trusted ) {
			$is_trusted = self::is_cloudflare_ip( $ip );
		}
		
		if ( $is_trusted ) {
			if ( isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
				$ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
			} elseif ( isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
				$ips = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
				$ip = trim( $ips[0] );
			}
		}

		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			$ip = '127.0.0.1'; // Fallback
		}

		return $ip;
	}

	/**
	 * Check if request is from a known bot.
	 */
	private static function is_bot() {
		if ( ! isset( $_SERVER['HTTP_USER_AGENT'] ) ) {
			return true; // Empty UA is highly suspicious
		}
		
		// Heuristic: Browsers send Accept and Accept-Language. Simple headless curl scripts often do not.
		if ( ! isset( $_SERVER['HTTP_ACCEPT'] ) || ! isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ) {
			return true;
		}

		$ua = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) );
		if ( preg_match( '/bot|crawl|slurp|spider|mediapartners|apis-google|bingbot|yandex|duckduckgo|headless|phantomjs|puppeteer/i', $ua ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Main callback to track view.
	 */
	public static function track_view( WP_REST_Request $request ) {
		// 1. Bot Protection & Origin Validation
		if ( self::is_bot() ) {
			return new WP_Error( 'rest_bot_ignored', __( 'Bots are not tracked.', 'awp-post-status-switcher' ), array( 'status' => 200 ) );
		}

		$referer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$allowed_hosts = array_filter( array_unique( array(
			wp_parse_url( home_url(), PHP_URL_HOST ),
			wp_parse_url( site_url(), PHP_URL_HOST ),
		) ) );
		
		// Soft Referer Validation: Missing referer is allowed for privacy browsers.
		// Foreign referer is explicitly rejected as strong evidence of abuse/CSRF testing.
		if ( ! empty( $referer ) ) {
			$referer_host = wp_parse_url( $referer, PHP_URL_HOST );
			if ( $referer_host && ! in_array( $referer_host, $allowed_hosts, true ) ) {
				return new WP_Error( 'rest_invalid_referer', __( 'Invalid referer.', 'awp-post-status-switcher' ), array( 'status' => 200 ) );
			}
		}

		// 2. Post Existence & Feature Assignment Validation
		$post_id = absint( $request->get_param( 'id' ) );
		
		// Check if post actually exists and is published
		if ( get_post_status( $post_id ) !== 'publish' ) {
			return new WP_Error( 'rest_invalid_post', __( 'Post not found or not published.', 'awp-post-status-switcher' ), array( 'status' => 200 ) );
		}

		// Validate if feature is enabled globally and assigned to post type
		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		if ( ! in_array( 'trending_posts', $enabled_features, true ) ) {
			return rest_ensure_response( array( 'success' => false, 'status' => 'feature_disabled' ) );
		}
		$assigned_features = awpposts_get_option( 'awpposts_assigned_features', array() );
		$tracked_types = isset( $assigned_features['trending_posts'] ) ? (array) $assigned_features['trending_posts'] : array();
		if ( ! in_array( get_post_type( $post_id ), $tracked_types, true ) ) {
			return rest_ensure_response( array( 'success' => false, 'status' => 'type_not_tracked' ) );
		}

		$settings = awpposts_get_option( 'awpposts_feature_extra_settings', array() );
		$sync_strategy = isset( $settings['trending_posts']['sync_strategy'] ) ? $settings['trending_posts']['sync_strategy'] : 'batch';

		// Check role exclusions
		if ( is_user_logged_in() ) {
			$exclude_roles_raw = isset( $settings['trending_posts']['builtin_exclude_roles'] ) ? $settings['trending_posts']['builtin_exclude_roles'] : 'administrator,editor';
			$exclude_roles = array_map( 'trim', explode( ',', $exclude_roles_raw ) );
			
			$user = wp_get_current_user();
			$user_roles = (array) $user->roles;
			if ( array_intersect( $exclude_roles, $user_roles ) ) {
				return rest_ensure_response( array( 'success' => false, 'status' => 'role_excluded' ) );
			}
		}

		// 3. Rate Limiting via IP & User-Agent hash (respecting builtin_count_strategy)
		$count_strategy = isset( $settings['trending_posts']['builtin_count_strategy'] ) ? $settings['trending_posts']['builtin_count_strategy'] : 'unique_ip';
		$ip             = self::get_client_ip();
		$ua             = sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) );
		$hash           = md5( $post_id . '_' . $ip . '_' . $ua );
		$rate_limit_key = 'awp_view_rl_' . $hash;

		// Use object cache if available, else fast transient (Bypass if realtime testing or 'reload' strategy)
		if ( 'realtime' !== $sync_strategy && 'reload' !== $count_strategy ) {
			if ( wp_cache_get( $rate_limit_key, 'awpposts_trending' ) || get_transient( $rate_limit_key ) ) {
				return rest_ensure_response( array( 'success' => true, 'status' => 'already_viewed' ) );
			}

			// Block for 12 hours
			if ( wp_using_ext_object_cache() ) {
				wp_cache_set( $rate_limit_key, 1, 'awpposts_trending', 12 * HOUR_IN_SECONDS );
			} else {
				set_transient( $rate_limit_key, 1, 12 * HOUR_IN_SECONDS );
			}
		}

		// 4. Increment the count
		self::increment_views( $post_id, $sync_strategy );

		return rest_ensure_response( array( 'success' => true, 'status' => 'tracked' ) );
	}

	/**
	 * Increments the views. Memory-first batching if persistent object cache is active,
	 * otherwise atomic SQL fallback to prevent transient bloat.
	 */
	private static function increment_views( $post_id, $sync_strategy = 'batch' ) {
		global $wpdb;
		$table_name = esc_sql( $wpdb->prefix . 'awpposts_trending' );

		if ( 'realtime' !== $sync_strategy && wp_using_ext_object_cache() ) {
			// Memory batching via Object Cache (Redis/Memcached). Extremely fast.
			// Another background job will flush this to the database.
			$cache_key = 'awp_pending_trending_views_' . $post_id;
			
			// Initialize if not exists, then increment
			if ( false === wp_cache_get( $cache_key, 'awpposts_trending' ) ) {
				wp_cache_set( $cache_key, 1, 'awpposts_trending' );
				// Add to a tracked set of IDs so we know what to flush
				$pending_ids = wp_cache_get( 'awp_trending_pending_ids', 'awpposts_trending' );
				if ( ! is_array( $pending_ids ) ) {
					$pending_ids = array();
				}
				if ( ! in_array( $post_id, $pending_ids ) ) {
					$pending_ids[] = $post_id;
					wp_cache_set( 'awp_trending_pending_ids', $pending_ids, 'awpposts_trending' );
				}
			} else {
				wp_cache_incr( $cache_key, 1, 'awpposts_trending' );
			}
		} else {
			// No object cache. Direct atomic SQL update.
			// This completely avoids wp_options transient bloat on high traffic shared hosts.
			$wpdb->query( $wpdb->prepare(
				"INSERT INTO $table_name (post_id, total_views, recent_views, trending_score, last_viewed_at) 
				VALUES (%d, 1, 1, 1, %s)
				ON DUPLICATE KEY UPDATE 
				total_views = total_views + 1, 
				recent_views = recent_views + 1,
				trending_score = trending_score + 1,
				last_viewed_at = VALUES(last_viewed_at)",
				$post_id,
				current_time( 'mysql' )
			) );
		}
	}

	/**
	 * Enqueue the JS tracker script on singular pages.
	 */
	public static function enqueue_tracker_script() {
		if ( ! is_singular() ) {
			return;
		}

		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		if ( ! in_array( 'trending_posts', $enabled_features, true ) ) {
			return;
		}

		$settings = awpposts_get_option( 'awpposts_feature_extra_settings', array() );
		$source = isset( $settings['trending_posts']['trending_source'] ) ? $settings['trending_posts']['trending_source'] : 'auto';

		if ( 'builtin' !== $source ) {
			return;
		}

		$assigned_features = awpposts_get_option( 'awpposts_assigned_features', array() );
		$tracked_types = isset( $assigned_features['trending_posts'] ) ? (array) $assigned_features['trending_posts'] : array();

		if ( in_array( get_post_type(), $tracked_types, true ) ) {
			$plugin_url = defined( 'Awpposts_PLUGIN_URL' ) ? Awpposts_PLUGIN_URL : plugins_url( '/', dirname( dirname( __FILE__ ) ) );
			$js_url = $plugin_url . 'assets/js/trending-tracker.js';
			$version = defined( 'Awpposts_VERSION' ) ? Awpposts_VERSION : '1.0.7';
			
			wp_enqueue_script( 'awpposts-trending-tracker', $js_url, array(), $version, true );
			wp_localize_script( 'awpposts-trending-tracker', 'awpposts_trending_data', array(
				'rest_url' => esc_url_raw( rest_url( 'awp/v1/track-trending-view/' . get_the_ID() ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' )
			) );
		}
	}
}
