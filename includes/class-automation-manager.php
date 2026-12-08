<?php
/**
 * Automation Manager
 * Replaces old cron logic with wp_schedule_single_event and custom table querying.
 *
 * @package AWP_Post_Status_Switcher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Automation_Manager {

	/**
	 * Initialize automation hooks.
	 */
	public static function init() {
		// Batch Processing Hook for Event Expirations (using custom table) & AST
		add_filter( 'cron_schedules', array( __CLASS__, 'add_cron_interval' ) );
		add_action( 'awpposts_event_expiration_cron', array( __CLASS__, 'process_event_expirations' ) );
		add_action( 'awpposts_event_expiration_cron', array( __CLASS__, 'process_ast_expirations' ) );
		add_action( 'admin_init', array( __CLASS__, 'schedule_cron' ) );
	}

	/**
	 * Ensure the 5-minute automation cron is scheduled without querying cron options on every frontend request.
	 */
	public static function schedule_cron() {
		if ( wp_get_schedule( 'awpposts_event_expiration_cron' ) !== 'awpposts_5min' ) {
			wp_clear_scheduled_hook( 'awpposts_event_expiration_cron' );
			wp_schedule_event( time(), 'awpposts_5min', 'awpposts_event_expiration_cron' );
		}
	}

	public static function add_cron_interval( $schedules ) {
		$schedules['awpposts_5min'] = array(
			'interval' => 300,
			'display'  => esc_html__( 'Every 5 Minutes', 'awp-post-status-switcher' ),
		);
		return $schedules;
	}

	/**
	 * Process Auto State Transitions in batch.
	 */
	public static function process_ast_expirations() {
		global $wpdb;

		// Query for posts where mode is switcher and time has expired
		$query = $wpdb->prepare( "
			SELECT pm1.post_id 
			FROM {$wpdb->postmeta} pm1
			INNER JOIN {$wpdb->postmeta} pm2 ON pm1.post_id = pm2.post_id
			WHERE pm1.meta_key = '_awpposts_ast_time' 
			AND CAST(pm1.meta_value AS UNSIGNED) <= %d
			AND pm2.meta_key = '_awpposts_ast_mode'
			AND pm2.meta_value = 'switcher'
			LIMIT 200
		", time() );

		$expired_posts = $wpdb->get_col( $query );

		if ( ! empty( $expired_posts ) ) {
			foreach ( $expired_posts as $post_id ) {
				self::process_single_post_transition( $post_id );
				
				// Clean up all AST meta to prevent infinite reprocessing
				delete_post_meta( $post_id, '_awpposts_ast_time' );
				delete_post_meta( $post_id, '_awpposts_ast_target' );
				delete_post_meta( $post_id, '_awpposts_ast_action' );
				delete_post_meta( $post_id, '_awpposts_ast_mode' );
				delete_post_meta( $post_id, '_awpposts_ast_token' );
				delete_post_meta( $post_id, '_awpposts_ast_url' ); // legacy
			}
		}
	}

	/**
	 * Process a single post transition precisely at its scheduled time.
	 */
	public static function process_single_post_transition( $post_id ) {
		$saved_target = awpposts_get_post_meta( $post_id, '_awpposts_ast_target', true );
		if ( empty( $saved_target ) ) {
			return false;
		}

		$feature_val = $saved_target;
		$action = 'add';

		if ( 'open' === $saved_target ) {
			$feature_val = 'closed';
			$action = 'remove';
		} elseif ( 'closed' === $saved_target ) {
			$feature_val = 'closed';
			$action = 'add';
		} elseif ( false !== strpos( $saved_target, '_off' ) && '_off' === substr( $saved_target, -4 ) ) {
			$feature_val = substr( $saved_target, 0, -4 );
			$action = 'remove';
		}

		if ( 'add' === $action ) {
			if ( ! term_exists( $feature_val, 'awpposts_status' ) ) {
				wp_insert_term( $feature_val, 'awpposts_status' );
			}
			wp_set_object_terms( $post_id, $feature_val, 'awpposts_status', true );
			update_post_meta( $post_id, '_awpposts_time_' . $feature_val, time() );
		} elseif ( 'remove' === $action ) {
			wp_remove_object_terms( $post_id, $feature_val, 'awpposts_status' );
			delete_post_meta( $post_id, '_awpposts_time_' . $feature_val );
		}
		
		clean_post_cache( $post_id );
		return true;
	}

	/**
	 * Process Event Expirations using the indexed custom table.
	 * This replaces the heavy meta_query WP_Query loop.
	 */
	public static function process_event_expirations() {
		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		if ( ! is_array( $enabled_features ) || ! in_array( 'event_expiration_logic', $enabled_features ) ) {
			return;
		}

		$global_settings = awpposts_get_option( 'awpposts_feature_extra_settings', array() );
		$strategy   = isset( $global_settings['event_expiration_logic']['update_strategy'] ) ? $global_settings['event_expiration_logic']['update_strategy'] : 'batch';
		
		$skip_warning_phase = ( 'realtime' === $strategy );

		global $wpdb;
		$table_name = esc_sql( Awpposts_Events_Database::get_table_name() );

		$current_utc           = gmdate( 'Y-m-d H:i:s' );
		$forty_eight_hours_utc = gmdate( 'Y-m-d H:i:s', strtotime( '+48 hours' ) );

		// Compute "today" boundaries in the WordPress site's configured timezone, then convert to UTC.
		$site_tz         = wp_timezone();
		$utc_tz          = new DateTimeZone( 'UTC' );
		$now_local       = new DateTimeImmutable( 'now', $site_tz );
		$today_start_utc = $now_local->setTime( 0, 0, 0 )->setTimezone( $utc_tz )->format( 'Y-m-d H:i:s' );
		$today_end_utc   = $now_local->setTime( 23, 59, 59 )->setTimezone( $utc_tz )->format( 'Y-m-d H:i:s' );

		// 1. WARNING PHASE (Active events in warning window) - ONLY IF BATCH STRATEGY
		if ( ! $skip_warning_phase ) {
			$warning_query = $wpdb->prepare(
				"SELECT post_id FROM `{$table_name}` 
				WHERE (start_time BETWEEN %s AND %s) 
				OR (end_time >= %s AND end_time <= %s)",
				$current_utc,
				$forty_eight_hours_utc,
				$today_start_utc,
				$today_end_utc
			);

			$warning_post_ids = $wpdb->get_col( $warning_query );
			$warning_post_ids = array_map( 'intval', $warning_post_ids );

			// Ensure taxonomy terms exist
			if ( ! term_exists( 'event_expiration_logic', 'awpposts_status' ) ) {
				wp_insert_term( 'event_expiration_logic', 'awpposts_status' );
			}

			// Apply badge to matched warning posts
			foreach ( $warning_post_ids as $post_id ) {
				if ( get_post_status( $post_id ) !== 'publish' ) {
					continue;
				}
				if ( ! has_term( 'event_expiration_logic', 'awpposts_status', $post_id ) ) {
					wp_set_object_terms( $post_id, 'event_expiration_logic', 'awpposts_status', true );
					clean_post_cache( $post_id );
				}
			}
		} else {
			$warning_post_ids = array();
		}

		// 2. EXPIRATION PHASE (Events that have completely ended)
		$expired_query = $wpdb->prepare(
			"SELECT post_id FROM `{$table_name}` 
			WHERE end_time < %s AND end_time IS NOT NULL
			LIMIT 200",
			$current_utc
		);

		$expired_post_ids = $wpdb->get_col( $expired_query );
		$expired_post_ids = array_map( 'intval', $expired_post_ids );

		if ( ! empty( $expired_post_ids ) ) {
			foreach ( $expired_post_ids as $post_id ) {
				// Execute the rule for this post
				$rule = Awpposts_Events_Rule_Resolver::get_rule_for_post( $post_id );
				Awpposts_Events_Rule_Resolver::execute_rule( $post_id, $rule );
				
				// Remove from custom table so it doesn't process again
				Awpposts_Events_Sync::remove_event_dates( $post_id );
				clean_post_cache( $post_id );
			}
		}

		// Remove badge terms from posts that no longer match warning window (and haven't expired yet)
		// ONLY if we are actively managing badges via the cron (batch strategy).
		if ( ! $skip_warning_phase ) {
			$active_post_types = Awpposts_Feature_Registry::get_active_post_types();
			if ( empty( $active_post_types ) ) return;

			$existing_args = array(
				'post_type'      => $active_post_types,
				'post_status'    => 'any',
				'posts_per_page' => 500,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'tax_query'      => array(
					array(
						'taxonomy' => 'awpposts_status',
						'field'    => 'slug',
						'terms'    => 'event_expiration_logic',
					),
				),
			);
			
			$existing_query = new WP_Query( $existing_args );
			if ( ! empty( $existing_query->posts ) ) {
				foreach ( $existing_query->posts as $post_id ) {
					// If not in warning phase and not processed as expired
					if ( ! in_array( $post_id, $warning_post_ids ) && ! in_array( $post_id, $expired_post_ids ) ) {
						wp_remove_object_terms( $post_id, 'event_expiration_logic', 'awpposts_status' );
						clean_post_cache( $post_id );
					}
				}
			}
		}
	}
}
