<?php
/**
 * Uninstall Script for AWP Post Status Switcher
 *
 * This file runs when the plugin is deleted from the WordPress admin.
 * It removes all plugin-related data from the database.
 *
 * @package AWP_Post_Status_Switcher
 */

// If uninstall is not called from WordPress, exit immediately.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// --- Remove Plugin Options ---
$options_to_delete = array(
	// New Options
	'awpposts_enabled_features',
	'awpposts_assigned_features',
	'awpposts_selected_cpts',
	'awpposts_selected_listings',
	'awpposts_feature_listings',
	'awpposts_feature_extra_settings',
	'awpposts_multi_filter_enabled',
	'awpposts_custom_features',
	'awpposts_jet_drafted_cpts',
	'awpposts_migrated_to_taxonomy',
	'awpposts_all_locations_index',
	'awpposts_geo_db_version',
	'awpposts_geo_cache_version',
	'awpposts_settings',
	'awpposts_trending_db_version',
	'awpposts_trending_migration_status',
	'awpposts_trending_migration_offset',
	'awpposts_trending_migration_last_id',
	'awpposts_decay_last_id',
	'awpposts_events_db_version',
	'awpposts_event_logic_rules',
	'awpposts_rt_migration_status',
	'awpposts_rt_migration_offset',
);

foreach ( $options_to_delete as $option ) {
	delete_option( $option );
}

// --- Remove Custom Database Table ---
global $wpdb;
$tables_to_drop = array(
	$wpdb->prefix . 'awpposts_geo_locations',
	$wpdb->prefix . 'awpposts_trending',
	$wpdb->prefix . 'awpposts_events_index',
);
foreach ( $tables_to_drop as $table_name ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( sprintf( 'DROP TABLE IF EXISTS `%s`', esc_sql( $table_name ) ) );
}

// --- Remove Post Meta ---
$meta_keys_to_delete = array(
	'_awpposts_ast_time',
	'_awpposts_ast_target',
	'_awpposts_ast_mode',
	'_awpposts_ast_action',
	'_awpposts_ast_url',
	'_awpposts_ast_token',
	'_awpposts_views',
	'_awpposts_word_count',
	'_awpposts_event_logic_action',
	'_awpposts_event_logic_target_action',
	'_awpposts_event_logic_target_mother_feature',
	'_awpposts_event_logic_target_state',
	'_awpposts_event_logic_target_feature',
	'awpposts_applicant_count',
);

$meta_prefixes = array(
	'_awpposts_time_',
);
foreach ( $meta_prefixes as $meta_prefix ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( $meta_prefix ) . '%'
		)
	);
}

foreach ( $meta_keys_to_delete as $meta_key ) {
	// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
	delete_post_meta_by_key( $meta_key );
}

// --- Remove Taxonomy Terms ---
$taxonomies = array( 'awpposts_status' );
foreach ( $taxonomies as $taxonomy ) {
	if ( ! taxonomy_exists( $taxonomy ) ) {
		register_taxonomy( $taxonomy, 'post', array( 'public' => false ) );
	}
	$terms = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'fields'     => 'ids',
		)
	);

	if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
		foreach ( $terms as $term_id ) {
			wp_delete_term( $term_id, $taxonomy );
		}
	}
}

// --- Clear Scheduled Cron Events ---
$awpposts_cron_hooks = array(
	'awpposts_auto_state_cron',
	'awpposts_event_expiration_cron',
	'awpposts_trending_sync_cron',
	'awpposts_trending_decay_chunk',
	'awpposts_trending_migration_batch',
	'awpposts_reading_time_migration_batch',
);

foreach ( $awpposts_cron_hooks as $hook ) {
	wp_clear_scheduled_hook( $hook );
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( $hook );
	}
}


// --- Clear Transients ---
$transient_prefixes = array(
	'_transient_awpposts_dist_sql_',
	'_transient_timeout_awpposts_dist_sql_',
	'_transient_awp_view_rl_',
	'_transient_timeout_awp_view_rl_',
	'_transient_awp_viewed_',
	'_transient_timeout_awp_viewed_',
);
foreach ( $transient_prefixes as $transient_prefix ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			$wpdb->esc_like( $transient_prefix ) . '%'
		)
	);
}

