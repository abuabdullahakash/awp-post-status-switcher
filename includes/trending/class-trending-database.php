<?php
/**
 * Trending Database Architecture
 * Handles custom table creation, index setup, and versioning for Trending Posts.
 *
 * @package AWP_Post_Status_Switcher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Trending_Database {

	/**
	 * Current database schema version.
	 */
	const DB_VERSION = '1.0.2';
	
	/**
	 * Option key for storing the DB version.
	 */
	const VERSION_OPTION_KEY = 'awpposts_trending_db_version';

	/**
	 * Table name without prefix.
	 */
	const TABLE_NAME = 'awpposts_trending';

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
			total_views bigint(20) unsigned NOT NULL DEFAULT '0',
			recent_views bigint(20) unsigned NOT NULL DEFAULT '0',
			trending_score decimal(14,4) NOT NULL DEFAULT '0.0000',
			last_viewed_at datetime DEFAULT NULL,
			PRIMARY KEY  (post_id),
			KEY idx_trending_score (trending_score),
			KEY idx_total_views (total_views),
			KEY idx_recent_views (recent_views),
			KEY idx_last_viewed_at (last_viewed_at)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( self::VERSION_OPTION_KEY, self::DB_VERSION );
	}
}
