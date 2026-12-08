<?php
/**
 * Existing Data Migration for Geo Database.
 * Handles background batch processing of geographic data sync.
 *
 * @package AWP_Post_Status_Switcher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Geo_Migration {

	/**
	 * Initialize hooks.
	 */
	public static function init() {
		add_action( 'awpposts_after_feature_settings_radius_search', array( __CLASS__, 'render_migration_ui' ) );
		add_action( 'wp_ajax_awpposts_sync_geo_data', array( __CLASS__, 'ajax_sync_data' ) );
		add_action( 'wp_ajax_awpposts_get_geo_sync_total', array( __CLASS__, 'ajax_get_sync_total' ) );
	}

	/**
	 * Render the Migration UI inside the settings tab.
	 */
	public static function render_migration_ui() {
		?>
		<div class="awpposts-geo-migration-container" style="margin-top:20px; border-top:1px solid #e2e8f0; padding-top:15px; background: #f8fafc; padding: 15px; border-radius: 6px; border: 1px solid #cbd5e1;">
			<h4 style="margin:0 0 10px 0; font-size:14px; font-weight:600; color:#1e293b; display:flex; align-items:center; gap:6px;">
				<span class="dashicons dashicons-database"></span>
				Database Sync & Migration
			</h4>
			<p style="font-size: 13px; color: #64748b; margin-top:0; margin-bottom: 12px;">If you have existing listings with latitude/longitude, you must sync them to the custom Geo Database for fast searching.</p>
			
			<div style="display:flex; align-items:center; gap: 15px;">
				<button type="button" class="button button-primary" id="awpposts-geo-sync-btn">
					Start Sync Process
				</button>
				<div class="awpposts-geo-sync-status" style="font-size: 13px; font-weight: 500; color: #334155; display:none;">
					<span class="dashicons dashicons-update-alt" style="animation: rotation 2s infinite linear; font-size: 16px; width: 16px; height: 16px;"></span>
					<span class="status-text" style="margin-left: 4px;">Syncing... 0%</span>
				</div>
			</div>
			
			<div class="awpposts-geo-sync-progress" style="width: 100%; height: 8px; background: #e2e8f0; border-radius: 4px; margin-top: 15px; overflow: hidden; display:none;">
				<div class="progress-bar" style="width: 0%; height: 100%; background: #3b82f6; transition: width 0.3s ease;"></div>
			</div>
			<!-- Styles and Scripts enqueued via admin-settings.css and class-settings.php -->
		</div>
		<?php
	}

	/**
	 * Get total number of posts that could potentially be synced.
	 */
	public static function ajax_get_sync_total() {
		check_ajax_referer( 'awpposts_geo_sync' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Permission denied.' );
		}

		$extra_settings = awpposts_get_option( 'awpposts_feature_extra_settings', array() );
		
		// Determine which post types are enabled for Radius Search
		$enabled_pts = awpposts_get_option('awpposts_assigned_features', array());
		$radius_pts  = ( is_array( $enabled_pts ) && ! empty( $enabled_pts['radius_search'] ) && is_array( $enabled_pts['radius_search'] ) )
			? $enabled_pts['radius_search']
			: array( 'post' );

		$lat_key = ! empty( $extra_settings['radius_search']['lat_meta_key'] ) ? sanitize_text_field( $extra_settings['radius_search']['lat_meta_key'] ) : 'latitude';
		
		$args = array(
			'post_type'      => $radius_pts,
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'     => $lat_key,
					'compare' => 'EXISTS',
				),
			),
		);

		$query = new WP_Query( $args );
		
		wp_send_json_success( array( 'total' => $query->found_posts ) );
	}

	/**
	 * Process a batch of records.
	 */
	public static function ajax_sync_data() {
		check_ajax_referer( 'awpposts_geo_sync' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Permission denied.' );
		}

		$offset = isset( $_POST['offset'] ) ? absint( wp_unslash( $_POST['offset'] ) ) : 0;
		$batch_size = 500; // Batch processing limit

		$extra_settings = awpposts_get_option( 'awpposts_feature_extra_settings', array() );

		$enabled_pts = awpposts_get_option('awpposts_assigned_features', array());
		$radius_pts  = ( is_array( $enabled_pts ) && ! empty( $enabled_pts['radius_search'] ) && is_array( $enabled_pts['radius_search'] ) )
			? $enabled_pts['radius_search']
			: array( 'post' );

		$lat_key = ! empty( $extra_settings['radius_search']['lat_meta_key'] ) ? sanitize_text_field( $extra_settings['radius_search']['lat_meta_key'] ) : 'latitude';
		$lng_key = ! empty( $extra_settings['radius_search']['lng_meta_key'] ) ? sanitize_text_field( $extra_settings['radius_search']['lng_meta_key'] ) : 'longitude';

		$args = array(
			'post_type'      => $radius_pts,
			'post_status'    => 'publish',
			'posts_per_page' => $batch_size,
			'offset'         => $offset,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'     => $lat_key,
					'compare' => 'EXISTS',
				),
			),
			// Optimize query
			'no_found_rows'  => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		$query = new WP_Query( $args );
		$post_ids = $query->posts;

		if ( empty( $post_ids ) ) {
			wp_send_json_success( array(
				'is_done'     => true,
				'next_offset' => $offset,
			) );
		}

		// Ensure Geohash logic exists
		if( ! class_exists('Awpposts_Geohash') ) {
			require_once Awpposts_PLUGIN_DIR . 'includes/class-geohash.php';
		}
		if ( ! class_exists('Awpposts_Geo_Sync') ) {
			require_once Awpposts_PLUGIN_DIR . 'includes/class-geo-sync.php';
		}

		$updated_any = false;
		foreach ( $post_ids as $post_id ) {
			$coords = Awpposts_Geo_Sync::extract_coordinates( $post_id, $lat_key, $lng_key );
			if ( false !== $coords ) {
				Awpposts_Geo_Sync::update_record( $post_id, $coords['lat'], $coords['lng'], false );
				$updated_any = true;
			}
		}

		if ( $updated_any && class_exists( 'Awpposts_Geo_Cache' ) ) {
			Awpposts_Geo_Cache::invalidate_cache();
		}

		$is_done = count( $post_ids ) < $batch_size;

		wp_send_json_success( array(
			'is_done'     => $is_done,
			'next_offset' => $offset + count( $post_ids ),
		) );
	}
}

