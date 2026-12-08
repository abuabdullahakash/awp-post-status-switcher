<?php
/**
 * Trending Query Integration
 * Hooks into posts_clauses to perform an optimized JOIN and ORDER BY on the custom trending table.
 *
 * @package AWP_Post_Status_Switcher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Trending_Query {

	public static function init() {
		add_filter( 'posts_clauses', array( __CLASS__, 'modify_trending_query' ), 10, 2 );
	}

	/**
	 * Securely modify the WP_Query clauses to use the custom table.
	 */
	public static function modify_trending_query( $clauses, $wp_query ) {
		// Strict guard: ONLY execute if the query explicitly asks for trending posts.
		// This prevents breaking WooCommerce, Search, Admin screens, or third-party plugins.
		if ( true !== $wp_query->get( 'awpposts_trending' ) && true !== $wp_query->get( 'awpposts_admin_trending_sort' ) ) {
			return $clauses;
		}

		global $wpdb;
		$trending_table = $wpdb->prefix . 'awpposts_trending';

		if ( true === $wp_query->get( 'awpposts_trending' ) ) {
			// Frontend: INNER JOIN ensures we only get posts that actually exist in the trending table.
			$clauses['join'] .= " INNER JOIN $trending_table awp_trend ON ({$wpdb->posts}.ID = awp_trend.post_id)";
			
			// Determine the orderby column based on the selected Sorting Model
			$sort_mode = $wp_query->get( 'awpposts_trending_sort_mode', 'dynamic_decay' );
			
			if ( 'all_time_views' === $sort_mode ) {
				$order_col = 'awp_trend.total_views DESC';
			} elseif ( 'recent_views' === $sort_mode ) {
				$order_col = 'awp_trend.recent_views DESC';
			} else {
				// Default: dynamic_decay
				$order_col = 'awp_trend.trending_score DESC';
			}

			$current_orderby = trim( $clauses['orderby'] );
			if ( empty( $current_orderby ) ) {
				$clauses['orderby'] = $order_col;
			} else {
				$clauses['orderby'] = $order_col . ", " . $current_orderby;
			}
		} elseif ( true === $wp_query->get( 'awpposts_admin_trending_sort' ) ) {
			// Admin Dashboard: LEFT JOIN so posts with 0 views still show up.
			$clauses['join'] .= " LEFT JOIN $trending_table awp_trend ON ({$wpdb->posts}.ID = awp_trend.post_id)";
			
			// Order by actual total views in the admin dashboard (ignoring decay)
			$order = strtoupper( $wp_query->get( 'order' ) );
			$order = ( 'ASC' === $order ) ? 'ASC' : 'DESC';
			$clauses['orderby'] = "awp_trend.total_views {$order}";
		}

		return $clauses;
	}
}
