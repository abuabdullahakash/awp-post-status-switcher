<?php
/**
 * Events Synchronization
 * Syncs event start and end dates from post meta into the custom indexed table.
 *
 * @package AWP_Post_Status_Switcher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Events_Sync {

	/**
	 * Initialize hooks.
	 */
	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'sync_event_dates' ), 99, 2 );
		add_action( 'deleted_post', array( __CLASS__, 'remove_event_dates' ) );
		add_action( 'trashed_post', array( __CLASS__, 'remove_event_dates' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'sync_event_dates_by_id' ) );
	}

	/**
	 * Sync event dates by post ID (used on untrash).
	 *
	 * @param int $post_id Post ID.
	 */
	public static function sync_event_dates_by_id( $post_id ) {
		$post = get_post( $post_id );
		if ( $post ) {
			self::sync_event_dates( $post_id, $post );
		}
	}

	/**
	 * Sync event dates to the custom table when a post is saved.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public static function sync_event_dates( $post_id, $post ) {
		// Ignore autosaves, revisions, etc.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( ! ( $post instanceof WP_Post ) || 'publish' !== $post->post_status ) {
			self::remove_event_dates( $post_id );
			return;
		}

		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		if ( ! is_array( $enabled_features ) || ! in_array( 'event_expiration_logic', $enabled_features ) ) {
			return;
		}

		$active_post_types = Awpposts_Feature_Registry::get_active_post_types();
		if ( ! in_array( $post->post_type, $active_post_types, true ) ) {
			return;
		}

		$global_settings = awpposts_get_option( 'awpposts_feature_extra_settings', array() );
		$raw_event_key = isset( $global_settings['event_expiration_logic']['event_meta_key'] ) && ! empty( $global_settings['event_expiration_logic']['event_meta_key'] ) ? $global_settings['event_expiration_logic']['event_meta_key'] : 'event_date';
		$raw_expiry_key = isset( $global_settings['event_expiration_logic']['expiry_meta_key'] ) && ! empty( $global_settings['event_expiration_logic']['expiry_meta_key'] ) ? $global_settings['event_expiration_logic']['expiry_meta_key'] : 'expiry_date';

		$event_key  = apply_filters( 'awpposts_event_date_meta_key', $raw_event_key );
		$expiry_key = apply_filters( 'awpposts_expiry_date_meta_key', $raw_expiry_key );

		$start_date_meta = get_post_meta( $post_id, $event_key, true );
		$end_date_meta   = get_post_meta( $post_id, $expiry_key, true );

		if ( empty( $start_date_meta ) && empty( $end_date_meta ) ) {
			self::remove_event_dates( $post_id );
			return;
		}

		global $wpdb;
		$table_name = Awpposts_Events_Database::get_table_name();

		$start_datetime = self::parse_datetime( $start_date_meta );
		$end_datetime   = self::parse_datetime( $end_date_meta );

		$wpdb->replace(
			$table_name,
			array(
				'post_id'    => $post_id,
				'start_time' => $start_datetime ? $start_datetime->format( 'Y-m-d H:i:s' ) : null,
				'end_time'   => $end_datetime ? $end_datetime->format( 'Y-m-d H:i:s' ) : null,
			),
			array( '%d', '%s', '%s' )
		);
	}

	/**
	 * Remove event dates when a post is deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function remove_event_dates( $post_id ) {
		global $wpdb;
		$table_name = Awpposts_Events_Database::get_table_name();
		$wpdb->delete( $table_name, array( 'post_id' => $post_id ), array( '%d' ) );
	}

	/**
	 * Parse a datetime string or timestamp into a DateTime object.
	 * Returns in UTC.
	 *
	 * @param string|int $datetime Datetime string or timestamp.
	 * @return DateTime|false
	 */
	private static function parse_datetime( $datetime ) {
		if ( empty( $datetime ) ) {
			return false;
		}

		try {
			$timezone = wp_timezone();
			if ( is_numeric( $datetime ) ) {
				$date = new DateTime( '@' . $datetime );
				$date->setTimezone( $timezone );
			} else {
				$date = new DateTime( $datetime, $timezone );
			}
			// Always convert to UTC for consistent database storage
			$date->setTimezone( new DateTimeZone( 'UTC' ) );
			return $date;
		} catch ( Exception $e ) {
			return false;
		}
	}
}
