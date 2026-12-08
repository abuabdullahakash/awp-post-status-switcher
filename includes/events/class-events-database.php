<?php
/**
 * Events Database Architecture
 * Handles custom table creation, index setup, and versioning for Event Dates.
 *
 * @package AWP_Post_Status_Switcher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Events_Database {

	/**
	 * Current database schema version.
	 */
	const DB_VERSION = '1.0.0';
	
	/**
	 * Option key for storing the DB version.
	 */
	const VERSION_OPTION_KEY = 'awpposts_events_db_version';

	/**
	 * Table name without prefix.
	 */
	const TABLE_NAME = 'awpposts_events_index';

	/**
	 * Get the full table name including WordPress prefix.
	 *
	 * @return string
	 */
	public static function get_table_name() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_NAME;
	}

	/**
	 * Initialize database (Create table if not exists, upgrade if necessary).
	 */
	public static function init() {
		self::setup_table();
	}

	/**
	 * Check if an upgrade is needed according to the stored version.
	 */
	public static function check_upgrade() {
		$installed_version = awpposts_get_option( self::VERSION_OPTION_KEY );
		if ( $installed_version !== self::DB_VERSION ) {
			self::setup_table();
		}
	}

	/**
	 * Setup the custom complete table schema using dbDelta.
	 */
	private static function setup_table() {
		global $wpdb;

		$table_name = self::get_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $table_name (
			post_id bigint(20) unsigned NOT NULL,
			start_time datetime DEFAULT NULL,
			end_time datetime DEFAULT NULL,
			updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (post_id),
			KEY idx_start_time (start_time),
			KEY idx_end_time (end_time)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( self::VERSION_OPTION_KEY, self::DB_VERSION );
	}
}
