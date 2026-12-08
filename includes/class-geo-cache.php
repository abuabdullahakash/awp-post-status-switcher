<?php
/**
 * Performance Layer: Geo Cache & Invalidation
 * Handles caching version salt to automatically invalidate radius search caches when listings change.
 *
 * @package AWP_Post_Status_Switcher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Geo_Cache {
	
	const VERSION_OPTION = 'awpposts_geo_cache_version';

	/**
	 * Initialize hooks.
	 */
	public static function init() {
		// Invalidate cache when a listing's geo data is mapped or removed
		add_action( 'awpposts_geo_record_updated', array( __CLASS__, 'invalidate_cache' ) );
		add_action( 'awpposts_geo_record_deleted', array( __CLASS__, 'invalidate_cache' ) );
	}

	/**
	 * Invalidate all geo search caches by updating the global version salt.
	 */
	public static function invalidate_cache() {
		update_option( self::VERSION_OPTION, time() );
	}

	/**
	 * Get current cache version salt.
	 *
	 * @return string
	 */
	public static function get_version() {
		$version = awpposts_get_option( self::VERSION_OPTION );
		if ( ! $version ) {
			$version = time();
			update_option( self::VERSION_OPTION, $version );
		}
		return (string) $version;
	}
}

