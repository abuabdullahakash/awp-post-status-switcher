<?php
/**
 * Trending Sync Engine
 * Handles background syncing of object-cache views and calculates the Exponential Decay trending score.
 *
 * @package AWP_Post_Status_Switcher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Trending_Sync {

	const CRON_HOOK = 'awpposts_trending_sync_cron';
	const DECAY_CHUNK_HOOK = 'awpposts_trending_decay_chunk';

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'schedule_events' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'process_sync_and_decay' ) );
		add_action( self::DECAY_CHUNK_HOOK, array( __CLASS__, 'process_decay_chunk' ) );
	}

	/**
	 * Schedule background events using Action Scheduler or WP-Cron.
	 */
	public static function schedule_events() {
		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		if ( ! is_array( $enabled_features ) || ! in_array( 'trending_posts', $enabled_features, true ) ) {
			return;
		}

		// Action Scheduler Priority
		if ( function_exists( 'as_next_scheduled_action' ) ) {
			if ( false === as_next_scheduled_action( self::CRON_HOOK ) ) {
				as_schedule_recurring_action( time(), HOUR_IN_SECONDS, self::CRON_HOOK );
			}
			// Clear legacy wp-cron only if currently scheduled
			if ( wp_next_scheduled( self::CRON_HOOK ) ) {
				wp_clear_scheduled_hook( self::CRON_HOOK );
			}
			return;
		}

		// Fallback to WP-Cron
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time(), 'hourly', self::CRON_HOOK );
		}
	}

	/**
	 * Process the cache flush and apply Exponential Decay scoring.
	 */
	public static function process_sync_and_decay() {
		global $wpdb;
		$table_name = esc_sql( $wpdb->prefix . 'awpposts_trending' );

		// 1. Flush Pending Object Cache Views
		if ( wp_using_ext_object_cache() ) {
			$pending_ids = wp_cache_get( 'awp_trending_pending_ids', 'awpposts_trending' );
			
			if ( is_array( $pending_ids ) && ! empty( $pending_ids ) ) {
				// Clear the set so new views queue up fresh
				wp_cache_delete( 'awp_trending_pending_ids', 'awpposts_trending' );

				foreach ( $pending_ids as $post_id ) {
					$post_id   = absint( $post_id );
					$cache_key = 'awp_pending_trending_views_' . $post_id;
					$views     = absint( wp_cache_get( $cache_key, 'awpposts_trending' ) );
					
					if ( $post_id && $views > 0 ) {
						wp_cache_delete( $cache_key, 'awpposts_trending' );
						
						// Atomic update: add views to total_views, recent_views, and trending_score
						$wpdb->query( $wpdb->prepare(
							"INSERT INTO `{$table_name}` (post_id, total_views, recent_views, trending_score, last_viewed_at) 
							VALUES (%d, %d, %d, %d, %s)
							ON DUPLICATE KEY UPDATE 
							total_views = total_views + VALUES(total_views), 
							recent_views = recent_views + VALUES(recent_views), 
							trending_score = trending_score + VALUES(trending_score),
							last_viewed_at = VALUES(last_viewed_at)",
							$post_id,
							$views,
							$views,
							$views, // 1 view = +1 score
							current_time( 'mysql' )
						) );
					}
				}
			}
		}

		// 2. Initiate Exponential Decay Chunking
		// To avoid table locks on 1M+ posts, decay is processed in 5000-row chunks.
		update_option( 'awpposts_decay_last_id', 0 );
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::DECAY_CHUNK_HOOK );
		} else {
			wp_schedule_single_event( time(), self::DECAY_CHUNK_HOOK );
		}
	}

	/**
	 * Process decay in small chunks to prevent table locks and InnoDB ballooning.
	 */
	public static function process_decay_chunk() {
		global $wpdb;
		$table_name = esc_sql( $wpdb->prefix . 'awpposts_trending' );
		
		$last_id = (int) get_option( 'awpposts_decay_last_id', 0 );
		$chunk_size = 5000;

		// Fetch the next batch of IDs that need decaying or stale recent_views reset
		$query = $wpdb->prepare(
			"SELECT post_id FROM `{$table_name}` 
			WHERE post_id > %d AND ( trending_score > 0.001 OR recent_views > 0 )
			ORDER BY post_id ASC LIMIT %d",
			$last_id,
			$chunk_size
		);
		$post_ids = $wpdb->get_col( $query );

		if ( empty( $post_ids ) ) {
			// Finished
			delete_option( 'awpposts_decay_last_id' );
			return;
		}

		// Update only those specific IDs using their Primary Key to minimize gap locks
		$ids_sql       = implode( ',', array_map( 'absint', $post_ids ) );
		$seven_days_ago = wp_date( 'Y-m-d H:i:s', current_time( 'timestamp' ) - 7 * DAY_IN_SECONDS );
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE `{$table_name}` 
				SET trending_score = trending_score * 0.95,
				recent_views = CASE WHEN last_viewed_at IS NOT NULL AND last_viewed_at < %s THEN 0 ELSE recent_views END
				WHERE post_id IN ($ids_sql)",
				$seven_days_ago
			)
		);

		// Record the last processed ID
		$new_last_id = end( $post_ids );
		update_option( 'awpposts_decay_last_id', $new_last_id );

		// Schedule next chunk
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::DECAY_CHUNK_HOOK );
		} else {
			wp_schedule_single_event( time() + 5, self::DECAY_CHUNK_HOOK );
		}
	}
}
