<?php
/**
 * Data Sync Engine for Geo Database.
 * Hooks into save_post and deleted_post to keep the awpposts_geo_locations table perfectly in sync.
 *
 * @package AWP_Post_Status_Switcher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Geo_Sync {

	/**
	 * Initialize the sync hooks.
	 */
	public static function init() {
		// Hook late so we get the most up-to-date post meta from other plugins/ACF.
		add_action( 'save_post', array( __CLASS__, 'sync_post_location' ), 99, 3 );
		add_action( 'deleted_post', array( __CLASS__, 'remove_post_location' ) );

		// Extra hooks to ensure 100% sync reliability (Trash, Restore, Status Change, Bulk Imports)
		add_action( 'trashed_post', array( __CLASS__, 'remove_post_location' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'sync_post_location_by_id' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'handle_status_change' ), 10, 3 );
		add_action( 'pmxi_saved_post', array( __CLASS__, 'sync_post_location_by_id' ), 10, 1 );
	}

	/**
	 * Sync a post's location by just its ID (used for hooks that don't pass the full post object)
	 *
	 * @param int $post_id
	 */
	public static function sync_post_location_by_id( $post_id ) {
		$post = get_post( $post_id );
		if ( $post ) {
			self::sync_post_location( $post_id, $post, true );
		}
	}

	/**
	 * Handle post status change (e.g. from publish to draft, or vice versa)
	 */
	public static function handle_status_change( $new_status, $old_status, $post ) {
		if ( 'publish' === $new_status ) {
			self::sync_post_location( $post->ID, $post, true );
		} elseif ( 'publish' !== $new_status && 'publish' === $old_status ) {
			// If it's no longer published, remove it from geo index to keep table lean
			self::remove_post_location( $post->ID );
		}
	}

	/**
	 * Extract and validate coordinates from a post's meta fields.
	 * Supports separate numeric fields, JetEngine Map arrays, and "lat,lng" strings.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $lat_key Optional latitude meta key override.
	 * @param string $lng_key Optional longitude meta key override.
	 * @return array{lat:float,lng:float}|false
	 */
	public static function extract_coordinates( $post_id, $lat_key = '', $lng_key = '' ) {
		if ( '' === $lat_key || '' === $lng_key ) {
			$extra_settings = awpposts_get_option( 'awpposts_feature_extra_settings', array() );
			if ( '' === $lat_key ) {
				$lat_key = ! empty( $extra_settings['radius_search']['lat_meta_key'] ) ? sanitize_text_field( $extra_settings['radius_search']['lat_meta_key'] ) : 'latitude';
			}
			if ( '' === $lng_key ) {
				$lng_key = ! empty( $extra_settings['radius_search']['lng_meta_key'] ) ? sanitize_text_field( $extra_settings['radius_search']['lng_meta_key'] ) : 'longitude';
			}
		}

		$lat_val = get_post_meta( $post_id, $lat_key, true );
		$lng_val = get_post_meta( $post_id, $lng_key, true );

		$latitude  = null;
		$longitude = null;

		if ( is_array( $lat_val ) && isset( $lat_val['lat'], $lat_val['lng'] ) ) {
			$latitude  = $lat_val['lat'];
			$longitude = $lat_val['lng'];
		} elseif ( is_string( $lat_val ) && strpos( $lat_val, ',' ) !== false ) {
			$parts = explode( ',', $lat_val );
			if ( count( $parts ) >= 2 ) {
				$latitude  = trim( $parts[0] );
				$longitude = trim( $parts[1] );
			}
		} else {
			$latitude  = $lat_val;
			$longitude = $lng_val;
		}

		if ( ! is_numeric( $latitude ) || ! is_numeric( $longitude ) ) {
			return false;
		}

		$lat_f = (float) $latitude;
		$lng_f = (float) $longitude;

		if ( $lat_f < -90.0 || $lat_f > 90.0 || $lng_f < -180.0 || $lng_f > 180.0 ) {
			return false;
		}

		return array(
			'lat' => $lat_f,
			'lng' => $lng_f,
		);
	}

	/**
	 * Sync a post's location data to the custom Geo table upon save.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @param bool    $update  Whether this is an existing post being updated.
	 */
	public static function sync_post_location( $post_id, $post, $update ) {
		// Ignore revisions, autosaves, etc.
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Ensure we only index published posts to prevent draft/private location leakage
		if ( ! ( $post instanceof WP_Post ) || $post->post_status !== 'publish' ) {
			self::remove_post_location( $post_id );
			return;
		}

		// Only index when radius_search is enabled and assigned to this post type
		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		$assigned         = awpposts_get_option( 'awpposts_assigned_features', array() );
		$radius_pts       = isset( $assigned['radius_search'] ) ? (array) $assigned['radius_search'] : array();
		if ( ! is_array( $enabled_features ) || ! in_array( 'radius_search', $enabled_features, true ) || ! in_array( $post->post_type, $radius_pts, true ) ) {
			self::remove_post_location( $post_id );
			return;
		}

		$coords = self::extract_coordinates( $post_id );
		if ( false !== $coords ) {
			self::update_record( $post_id, $coords['lat'], $coords['lng'] );
		} else {
			// If meta keys are cleared out, remove from custom table.
			self::remove_post_location( $post_id );
		}
	}

	/**
	 * Update or Insert a record into the custom Geo table.
	 *
	 * @param int   $post_id          The post ID.
	 * @param float $latitude         The latitude.
	 * @param float $longitude        The longitude.
	 * @param bool  $invalidate_cache Whether to immediately bump the geo cache version.
	 */
	public static function update_record( $post_id, $latitude, $longitude, $invalidate_cache = true ) {
		global $wpdb;
		$table_name = esc_sql( Awpposts_Geo_Database::get_table_name() );

		// Use our Geohash generator
		$geohash = Awpposts_Geohash::encode( $latitude, $longitude, 12 );

		$wpdb->replace(
			$table_name,
			array(
				'post_id'   => (int) $post_id,
				'latitude'  => (float) $latitude,
				'longitude' => (float) $longitude,
				'geohash'   => sanitize_text_field( $geohash ),
			),
			array(
				'%d',
				'%f',
				'%f',
				'%s',
			)
		);

		// Fire hook so cache can be invalidated.
		if ( $invalidate_cache ) {
			do_action( 'awpposts_geo_record_updated', $post_id, $latitude, $longitude, $geohash );
		}
	}

	/**
	 * Remove a post's location data from the custom Geo table when deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function remove_post_location( $post_id ) {
		global $wpdb;
		$table_name = Awpposts_Geo_Database::get_table_name();

		// Use safe delete abstraction method
		$deleted = $wpdb->delete(
			$table_name,
			array( 'post_id' => (int) $post_id ),
			array( '%d' )
		);
		
		// Only bump cache version when a row actually existed and was removed.
		if ( $deleted ) {
			do_action( 'awpposts_geo_record_deleted', $post_id );
		}
	}
}

