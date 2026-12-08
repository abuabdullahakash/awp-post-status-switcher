<?php
/**
 * Universal Hosting & Full-Page Cache Compatibility Layer
 *
 * Provides validated geo context resolution, zero-PII FNV-1a cache signatures,
 * and automatic full-page cache bypass headers/hooks when geo query params are active.
 *
 * @package AWP_Post_Status_Switcher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Cache_Compat {

	/**
	 * Initialize frontend cache compatibility hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_bypass_geo_query_cache' ), 1 );
		add_action( 'send_headers', array( __CLASS__, 'maybe_send_geo_headers' ), 1 );
	}

	/**
	 * Check whether the Radius Search feature is enabled and assigned to at least one post type.
	 *
	 * @return bool
	 */
	public static function is_radius_search_enabled() {
		if ( ! class_exists( 'Awpposts_Feature_Registry' ) ) {
			return false;
		}

		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		if ( ! is_array( $enabled_features ) || ! in_array( 'radius_search', $enabled_features, true ) ) {
			return false;
		}

		$assigned = awpposts_get_option( 'awpposts_assigned_features', array() );
		return is_array( $assigned ) && ! empty( $assigned['radius_search'] ) && is_array( $assigned['radius_search'] );
	}

	/**
	 * Parse and validate latitude/longitude pair (allowing 0.0 equator/prime meridian).
	 *
	 * @param mixed $raw_lat Raw latitude value.
	 * @param mixed $raw_lng Raw longitude value.
	 * @return array|false Associative array with float 'lat' and 'lng', or false if invalid.
	 */
	public static function parse_valid_coords( $raw_lat, $raw_lng ) {
		if ( is_array( $raw_lat ) || is_array( $raw_lng ) ) {
			return false;
		}

		$lat_str = trim( (string) $raw_lat );
		$lng_str = trim( (string) $raw_lng );

		if ( '' === $lat_str || '' === $lng_str || ! is_numeric( $lat_str ) || ! is_numeric( $lng_str ) ) {
			return false;
		}

		$lat = floatval( $lat_str );
		$lng = floatval( $lng_str );

		if ( ! is_finite( $lat ) || ! is_finite( $lng ) ) {
			return false;
		}

		if ( $lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0 ) {
			return false;
		}

		return array(
			'lat' => $lat,
			'lng' => $lng,
		);
	}

	/**
	 * Resolve active geo context in strict source precedence: GET -> POST -> COOKIE.
	 *
	 * @param bool $allow_cookie Whether to fall back to visitor cookies when GET/POST are absent.
	 * @return array|false Normalized context array or false if no valid coordinates are active.
	 */
	public static function get_active_geo_context( $allow_cookie = true ) {
		$source = '';
		$coords = false;

		if ( isset( $_GET['awpposts_lat'], $_GET['awpposts_lng'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$coords = self::parse_valid_coords( wp_unslash( $_GET['awpposts_lat'] ), wp_unslash( $_GET['awpposts_lng'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( false !== $coords ) {
				$source = 'get';
			}
		}

		if ( false === $coords && isset( $_POST['awpposts_lat'], $_POST['awpposts_lng'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$coords = self::parse_valid_coords( wp_unslash( $_POST['awpposts_lat'] ), wp_unslash( $_POST['awpposts_lng'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( false !== $coords ) {
				$source = 'post';
			}
		}

		if ( false === $coords && $allow_cookie && isset( $_COOKIE['awpposts_user_lat'], $_COOKIE['awpposts_user_lng'] ) ) {
			$coords = self::parse_valid_coords( wp_unslash( $_COOKIE['awpposts_user_lat'] ), wp_unslash( $_COOKIE['awpposts_user_lng'] ) );
			if ( false !== $coords ) {
				$source = 'cookie';
			}
		}

		if ( false === $coords || '' === $source ) {
			return false;
		}

		$extra_settings = awpposts_get_option( 'awpposts_feature_extra_settings', array() );
		$default_radius = isset( $extra_settings['radius_search']['default_radius'] ) && is_numeric( $extra_settings['radius_search']['default_radius'] )
			? floatval( $extra_settings['radius_search']['default_radius'] )
			: 5.0;

		$raw_radius = '';
		if ( 'get' === $source && isset( $_GET['awpposts_radius'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$raw_radius = sanitize_text_field( wp_unslash( $_GET['awpposts_radius'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} elseif ( 'post' === $source && isset( $_POST['awpposts_radius'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$raw_radius = sanitize_text_field( wp_unslash( $_POST['awpposts_radius'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}

		if ( '' === $raw_radius && isset( $_COOKIE['awpposts_user_radius'] ) ) {
			$raw_radius = sanitize_text_field( wp_unslash( $_COOKIE['awpposts_user_radius'] ) );
		}

		$radius = ( '' !== $raw_radius && is_numeric( $raw_radius ) && floatval( $raw_radius ) > 0 )
			? floatval( $raw_radius )
			: $default_radius;
		$radius = max( 0.1, min( 5000.0, $radius ) );

		$raw_unit = '';
		if ( 'get' === $source && isset( $_GET['awpposts_unit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$raw_unit = sanitize_key( wp_unslash( $_GET['awpposts_unit'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} elseif ( 'post' === $source && isset( $_POST['awpposts_unit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$raw_unit = sanitize_key( wp_unslash( $_POST['awpposts_unit'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		} elseif ( isset( $_COOKIE['awpposts_user_unit'] ) ) {
			$raw_unit = sanitize_key( wp_unslash( $_COOKIE['awpposts_user_unit'] ) );
		}
		$unit = ( 'miles' === $raw_unit ) ? 'miles' : 'km';

		$target_grid = '';
		if ( 'get' === $source ) {
			if ( isset( $_GET['awpposts_target_grid'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$target_grid = sanitize_html_class( wp_unslash( $_GET['awpposts_target_grid'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}
		} elseif ( 'post' === $source ) {
			if ( isset( $_POST['awpposts_target_grid'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$target_grid = sanitize_html_class( wp_unslash( $_POST['awpposts_target_grid'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			}
		} elseif ( 'cookie' === $source && isset( $_COOKIE['awpposts_target_grid'] ) ) {
			$target_grid = sanitize_html_class( wp_unslash( $_COOKIE['awpposts_target_grid'] ) );
		}

		return array(
			'lat'         => $coords['lat'],
			'lng'         => $coords['lng'],
			'radius'      => $radius,
			'unit'        => $unit,
			'target_grid' => $target_grid,
			'source'      => $source,
		);
	}

	/**
	 * Compute an opaque 8-character FNV-1a signature for quantized geo parameters.
	 * Avoids exposing plaintext visitor coordinates in rendered HTML.
	 *
	 * @param float  $lat    Latitude.
	 * @param float  $lng    Longitude.
	 * @param float  $radius Search radius.
	 * @param string $unit   Distance unit ('km' or 'miles').
	 * @return string
	 */
	public static function compute_geo_signature( $lat, $lng, $radius, $unit ) {
		$r_lat = round( floatval( $lat ), 3, PHP_ROUND_HALF_UP );
		$r_lng = round( floatval( $lng ), 3, PHP_ROUND_HALF_UP );
		$r_rad = round( floatval( $radius ), 1, PHP_ROUND_HALF_UP );

		if ( abs( $r_lat ) < 0.0005 ) {
			$r_lat = 0.0;
		}
		if ( abs( $r_lng ) < 0.0005 ) {
			$r_lng = 0.0;
		}
		if ( abs( $r_rad ) < 0.05 ) {
			$r_rad = 0.0;
		}

		$norm_unit = ( 'miles' === $unit ) ? 'miles' : 'km';
		$canonical = sprintf( '%.3F|%.3F|%.1F|%s', $r_lat, $r_lng, $r_rad, $norm_unit );

		return hash( 'fnv1a32', $canonical );
	}

	/**
	 * Determine whether the current frontend request carries valid geo query parameters.
	 *
	 * @return bool
	 */
	public static function has_valid_geo_query() {
		if ( is_admin() || ! self::is_radius_search_enabled() ) {
			return false;
		}

		if ( ! isset( $_GET['awpposts_lat'], $_GET['awpposts_lng'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}

		return false !== self::parse_valid_coords( wp_unslash( $_GET['awpposts_lat'] ), wp_unslash( $_GET['awpposts_lng'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Signal WordPress page cache plugins (WP Rocket, LiteSpeed, W3TC, etc.) to bypass caching
	 * only on requests with valid geo query parameters.
	 */
	public static function maybe_bypass_geo_query_cache() {
		if ( ! self::has_valid_geo_query() ) {
			return;
		}

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
		}

		do_action( 'litespeed_control_set_nocache', 'AWP Geo Radius Search' );
	}

	/**
	 * Emit no-cache headers and X-Robots-Tag noindex on geo query requests.
	 */
	public static function maybe_send_geo_headers() {
		if ( ! self::has_valid_geo_query() || headers_sent() ) {
			return;
		}

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
	}
}
