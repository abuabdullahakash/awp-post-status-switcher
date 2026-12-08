<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Live_Distance_Tag extends \Elementor\Core\DynamicTags\Tag {

	public function get_name() {
		return 'awpposts-live-distance';
	}

	public function get_title() {
		return __( 'Location: Live Distance', 'awp-post-status-switcher' );
	}

	public function get_group() {
		return 'awpposts';
	}

	public function get_categories() {
		return array( \Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY );
	}

	protected function register_controls() {
		$this->add_control(
			'scale_unit',
			array(
				'label'   => __( 'Distance Unit', 'awp-post-status-switcher' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'km',
				'options' => array(
					'km'    => __( 'Kilometers (KM)', 'awp-post-status-switcher' ),
					'miles' => __( 'Miles (Mi)', 'awp-post-status-switcher' ),
				),
			)
		);

		$this->add_control(
			'no_location_text',
			array(
				'label' => __( 'Fallback Text', 'awp-post-status-switcher' ),
				'type' => \Elementor\Controls_Manager::TEXT,
				'default' => '',
				'description' => __( 'Text when user location is unknown, e.g. "Distance hidden". Leave empty to show nothing.', 'awp-post-status-switcher' ),
			)
		);
		
		$this->add_control(
			'append_suffix',
			array(
				'label' => __( 'Append Text (e.g. away)', 'awp-post-status-switcher' ),
				'type' => \Elementor\Controls_Manager::TEXT,
				'default' => 'away',
			)
		);
	}

	public function render() {
		wp_enqueue_script( 'awpposts-frontend-script' );

		$post_id = get_the_ID();
		if ( ! $post_id ) {
			return;
		}

		$settings = $this->get_settings_for_display();
		$unit     = isset( $settings['scale_unit'] ) && 'miles' === $settings['scale_unit'] ? 'miles' : 'km';
		$fallback = isset( $settings['no_location_text'] ) ? $settings['no_location_text'] : '';
		$suffix   = isset( $settings['append_suffix'] ) && ! empty( $settings['append_suffix'] ) ? ' ' . trim( $settings['append_suffix'] ) : '';

		// Batch-warm coordinates across current loop posts to avoid N+1 SQL queries
		static $geo_rows_cache = array();
		if ( ! array_key_exists( $post_id, $geo_rows_cache ) ) {
			global $wpdb, $wp_query;
			$table_name = esc_sql( $wpdb->prefix . 'awpposts_geo_locations' );
			$post_ids   = array( absint( $post_id ) );

			if ( ! empty( $wp_query->posts ) && is_array( $wp_query->posts ) ) {
				$loop_ids = array_map( 'absint', wp_list_pluck( $wp_query->posts, 'ID' ) );
				$post_ids = array_values( array_unique( array_filter( array_merge( $post_ids, $loop_ids ) ) ) );
			}

			$placeholders = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT post_id, latitude, longitude FROM `{$table_name}` WHERE post_id IN ($placeholders)",
					$post_ids
				)
			);

			if ( is_array( $rows ) ) {
				foreach ( $rows as $r ) {
					$geo_rows_cache[ (int) $r->post_id ] = $r;
				}
			}

			foreach ( $post_ids as $pid ) {
				if ( ! array_key_exists( $pid, $geo_rows_cache ) ) {
					$geo_rows_cache[ $pid ] = null;
				}
			}
		}

		$row = isset( $geo_rows_cache[ $post_id ] ) ? $geo_rows_cache[ $post_id ] : null;

		if ( ! $row ) {
			echo esc_html( $fallback );
			return;
		}

		$prop_lat = floatval( $row->latitude );
		$prop_lng = floatval( $row->longitude );

		$initial_text = $fallback;
		$geo_context  = class_exists( 'Awpposts_Cache_Compat' ) ? Awpposts_Cache_Compat::get_active_geo_context( false ) : false;

		if ( is_array( $geo_context ) && isset( $geo_context['source'] ) && 'get' === $geo_context['source'] ) {
			$user_lat     = $geo_context['lat'];
			$user_lng     = $geo_context['lng'];
			$earth_radius = ( 'miles' === $unit ) ? 3959 : 6371;

			$d_lat = deg2rad( $prop_lat - $user_lat );
			$d_lon = deg2rad( $prop_lng - $user_lng );

			$a = sin( $d_lat / 2 ) * sin( $d_lat / 2 ) +
				 cos( deg2rad( $user_lat ) ) * cos( deg2rad( $prop_lat ) ) *
				 sin( $d_lon / 2 ) * sin( $d_lon / 2 );
			$a = min( 1.0, max( 0.0, $a ) );

			$distance     = $earth_radius * ( 2 * asin( sqrt( $a ) ) );
			$formatted    = round( $distance, 1 );
			$unit_label   = ( 'miles' === $unit ) ? 'mi' : 'km';
			$initial_text = $formatted . ' ' . $unit_label . $suffix;
		}

		printf(
			'<span class="awpposts-live-distance" data-lat="%s" data-lng="%s" data-unit="%s" data-suffix="%s" data-fallback="%s">%s</span>',
			esc_attr( sprintf( '%.6F', $prop_lat ) ),
			esc_attr( sprintf( '%.6F', $prop_lng ) ),
			esc_attr( $unit ),
			esc_attr( $suffix ),
			esc_attr( $fallback ),
			esc_html( $initial_text )
		);
	}
}

