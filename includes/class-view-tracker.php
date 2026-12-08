<?php
/**
 * AWP View Tracker
 * Handles REST API based view counting with Hybrid Transient/Cache Batching.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_View_Tracker {

	/**
	 * Legacy meta key for database storage
	 */
	const META_KEY = '_awpposts_views';

	/**
	 * Initialize hooks (retained for backward compatibility; view tracking is handled by Awpposts_Trending_Tracker).
	 */
	public static function init() {
	}

	/**
	 * Get the currently active view meta key based on settings.
	 *
	 * @return string The meta key
	 */
	public static function get_view_meta_key() {
		$settings = awpposts_get_option( 'awpposts_feature_extra_settings', array() );
		$source = isset( $settings['trending_posts']['trending_source'] ) ? $settings['trending_posts']['trending_source'] : 'auto';
		$custom_key = isset( $settings['trending_posts']['custom_meta_key'] ) ? $settings['trending_posts']['custom_meta_key'] : 'post_views_count';
		
		if ( 'builtin' === $source ) {
			return self::META_KEY;
		} elseif ( 'custom' === $source ) {
			return sanitize_key( $custom_key ) ? sanitize_key( $custom_key ) : 'post_views_count';
		} else {
			return apply_filters( 'awpposts_auto_detect_trending_meta', 'post_views_count' );
		}
	}
}
