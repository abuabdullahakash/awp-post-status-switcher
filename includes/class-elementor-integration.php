<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Elementor_Integration {

	public function __construct() {
		// Hook into Elementor initialization
		add_action( 'elementor/init', array( $this, 'init_elementor_hooks' ) );
	}

	private $current_elementor_statuses = array();
	private $current_elementor_settings = array();

	public function init_elementor_hooks() {
		// Add setting to JetEngine Listing Grid in Elementor
		// We use two common hook points to ensure compatibility with different JetEngine versions
		add_action( 'elementor/element/jet-listing-grid/section_general/before_section_end', array( $this, 'add_elementor_controls' ), 10, 2 );
		add_action( 'elementor/element/jet-listing-grid/section_custom_query/before_section_end', array( $this, 'add_elementor_controls' ), 10, 2 );

		// Add setting to Elementor Pro Loop Grid and standard Posts widgets
		add_action( 'elementor/element/loop-grid/section_query/before_section_end', array( $this, 'add_elementor_pro_controls' ), 10, 2 );
		add_action( 'elementor/element/posts/section_query/before_section_end', array( $this, 'add_elementor_pro_controls' ), 10, 2 );
		add_action( 'elementor/element/portfolio/section_query/before_section_end', array( $this, 'add_elementor_pro_controls' ), 10, 2 );

		// Hook into before and after render for Elementor native dynamic query modifications
		add_action( 'elementor/frontend/widget/before_render', array( $this, 'before_elementor_widget_render' ) );
		add_action( 'elementor/frontend/widget/after_render', array( $this, 'after_elementor_widget_render' ) );

		// Modify JetEngine Post Query based on the custom Elementor setting
		add_filter( 'jet-engine/listing/grid/posts-query-args', array( $this, 'modify_listing_query' ), 10, 3 );
		add_filter( 'jet-engine/listing/grid/custom-query-args', array( $this, 'modify_custom_query' ), 10, 3 );

		// Register Custom Elementor Widgets and Categories
		add_action( 'elementor/widgets/register', array( $this, 'register_widgets' ) );
		add_action( 'elementor/elements/categories_registered', array( $this, 'add_elementor_widget_categories' ) );
	}

	public function add_elementor_widget_categories( $elements_manager ) {
		$elements_manager->add_category(
			'awpposts-widgets',
			[
				'title' => __( 'Status Switcher', 'awp-post-status-switcher' ),
				'icon'  => 'fa fa-plug',
			]
		);
	}

	public function add_elementor_pro_controls( $element, $args ) {
		$control_id = 'awpposts_status_filter';
		$controls = $element->get_controls();
		
		if ( isset( $controls[ $control_id ] ) ) {
			return;
		}

		$assigned_features = awpposts_get_option( 'awpposts_assigned_features', array() );
		$all_feature_options = Awpposts_Feature_Registry::get_elementor_options();

		$options = array();
		foreach ( $all_feature_options as $key => $label ) {
			if ( 'smart_related_posts' === $key ) {
				$document = \Elementor\Plugin::$instance->documents->get_current();
				if ( $document ) {
					$doc_type = $document->get_type();
					// Allow in single templates, posts, pages, and jet-single. Exclude archives.
					if ( strpos( $doc_type, 'archive' ) !== false ) {
						continue;
					}
				}
			}
			$base_key = ( strlen( $key ) > 4 && '_off' === substr( $key, -4 ) ) ? substr( $key, 0, -4 ) : $key;
			if ( 'open' === $key || 'closed' === $key || ! empty( $assigned_features[ $base_key ] ) ) {
				$options[ $key ] = $label;
			}
		}

		$element->add_control(
			$control_id,
			array(
				'label'       => __( 'Status Switcher Filter', 'awp-post-status-switcher' ),
				'type'        => \Elementor\Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'default'     => array(),
				'options'     => $options,
				'separator'   => 'before',
				'description' => __( 'Select one or more statuses. The grid will show posts that have ALL selected statuses.', 'awp-post-status-switcher' ),
			)
		);

		$this->register_smart_related_controls( $element, $control_id );
		$this->register_trending_controls( $element, $control_id );
	}

	private $current_ordered_ids = array();

	public function before_elementor_widget_render( $widget ) {
		$widget_name = $widget->get_name();
		if ( ! in_array( $widget_name, array( 'loop-grid', 'posts', 'portfolio', 'jet-listing-grid' ), true ) ) {
			return;
		}

		$settings  = $widget->get_settings_for_display();
		$is_radius = $this->is_radius_for_this_grid( $settings );

		if ( $is_radius ) {
			wp_enqueue_style( 'awpposts-frontend-style' );
			wp_enqueue_script( 'awpposts-frontend-script' );

			$my_css_id = isset( $settings['_element_id'] ) ? sanitize_html_class( $settings['_element_id'] ) : '';
			$geo_ctx   = class_exists( 'Awpposts_Cache_Compat' ) ? Awpposts_Cache_Compat::get_active_geo_context( true ) : false;
			$geo_sig   = '';

			if ( is_array( $geo_ctx ) ) {
				$matches_grid = empty( $geo_ctx['target_grid'] ) || ( '' !== $my_css_id && $geo_ctx['target_grid'] === $my_css_id );
				if ( $matches_grid ) {
					$geo_sig = Awpposts_Cache_Compat::compute_geo_signature(
						$geo_ctx['lat'],
						$geo_ctx['lng'],
						$geo_ctx['radius'],
						$geo_ctx['unit']
					);
				}
			}

			$widget->add_render_attribute( '_wrapper', 'data-awpposts-radius-grid', '1' );
			$widget->add_render_attribute( '_wrapper', 'data-awpposts-geo-sig', $geo_sig );
			if ( '' !== $my_css_id ) {
				$widget->add_render_attribute( '_wrapper', 'data-awpposts-grid-id', $my_css_id );
			}
		}

		if ( in_array( $widget_name, array( 'loop-grid', 'posts', 'portfolio' ), true ) ) {
			if ( ! empty( $settings['awpposts_status_filter'] ) || $is_radius ) {
				$this->current_elementor_statuses = ! empty( $settings['awpposts_status_filter'] ) ? $settings['awpposts_status_filter'] : array();
				$this->current_elementor_settings = $settings;
				add_action( 'pre_get_posts', array( $this, 'apply_elementor_pro_pre_get_posts' ), 99 );
			}
		}
	}

	public function after_elementor_widget_render( $widget ) {
		$widget_name = $widget->get_name();
		
		if ( in_array( $widget_name, array( 'loop-grid', 'posts', 'portfolio', 'jet-listing-grid' ), true ) ) {
			$settings = $widget->get_settings_for_display();
			if ( $this->is_radius_for_this_grid( $settings ) ) {
				$extra_settings = awpposts_get_option( 'awpposts_feature_extra_settings', array() );
				$radius = isset( $extra_settings['radius_search']['default_radius'] ) ? floatval( $extra_settings['radius_search']['default_radius'] ) : 5;
				$this->render_auto_locate_script( $radius );
			}
		}

		if ( in_array( $widget_name, array( 'loop-grid', 'posts', 'portfolio' ), true ) ) {
			if ( ! empty( $this->current_elementor_settings ) ) {
				remove_action( 'pre_get_posts', array( $this, 'apply_elementor_pro_pre_get_posts' ), 99 );
				$this->current_elementor_statuses = array();
				$this->current_elementor_settings = array();
			}
		}

		if ( ! empty( $this->current_ordered_ids ) ) {
			remove_filter( 'posts_orderby', array( $this, 'custom_distance_orderby' ), 99 );
			$this->current_ordered_ids = array();
		}
	}

	private function render_auto_locate_script( $default_radius = 5 ) {
		static $auto_locate_rendered = false;
		if ( $auto_locate_rendered ) {
			return;
		}
		$auto_locate_rendered = true;

		$extra_settings = awpposts_get_option( 'awpposts_feature_extra_settings', array() );
		$google_api_key = ! empty( $extra_settings['radius_search']['google_api_key'] ) ? $extra_settings['radius_search']['google_api_key'] : '';
		$mapbox_api_key = ! empty( $extra_settings['radius_search']['mapbox_api_key'] ) ? $extra_settings['radius_search']['mapbox_api_key'] : '';
		$provider       = ! empty( $extra_settings['radius_search']['autocomplete_api'] ) ? $extra_settings['radius_search']['autocomplete_api'] : 'osm';

		$config = array(
			'provider'      => $provider,
			'googleKey'     => $google_api_key,
			'mapboxKey'     => $mapbox_api_key,
			'defaultRadius' => $default_radius,
			'defaultLocMsg' => __( 'Current Location', 'awp-post-status-switcher' ),
		);

		wp_localize_script( 'awpposts-frontend-script', 'awpposts_geo_config', $config );
	}

	public function apply_elementor_pro_pre_get_posts( $query ) {
		$is_radius = $this->is_radius_for_this_grid( $this->current_elementor_settings );
		if ( empty( $this->current_elementor_statuses ) && ! $is_radius ) {
			return;
		}

		// Unhook immediately so nested queries inside loop item templates are never altered.
		remove_action( 'pre_get_posts', array( $this, 'apply_elementor_pro_pre_get_posts' ), 99 );

		$query_args = array(
			'tax_query'    => $query->get( 'tax_query' ),
			'meta_query'   => $query->get( 'meta_query' ),
			'post__in'     => $query->get( 'post__in' ),
			'post__not_in' => $query->get( 'post__not_in' ),
			'date_query'   => $query->get( 'date_query' ),
			'orderby'      => $query->get( 'orderby' ),
			'post_type'    => $query->get( 'post_type' ),
			'author'       => $query->get( 'author' ),
		);

		$query_args = $this->apply_distance_sorting( $query_args, $this->current_elementor_settings );

		if ( ! empty( $this->current_elementor_statuses ) ) {
			$query_args = $this->apply_status_tax_query( $query_args, $this->current_elementor_statuses, $this->current_elementor_settings );
		}

		$keys_to_sync = array(
			'tax_query',
			'meta_query',
			'post__in',
			'post__not_in',
			'date_query',
			'orderby',
			'post_type',
			'author',
			'awpposts_trending',
			'awpposts_trending_sort_mode',
			'suppress_filters',
		);

		foreach ( $keys_to_sync as $key ) {
			if ( 'post__in' === $key && empty( $query_args['post__in'] ) ) {
				continue;
			}
			if ( isset( $query_args[ $key ] ) && '' !== $query_args[ $key ] ) {
				$query->set( $key, $query_args[ $key ] );
			}
		}
	}

	public function add_elementor_controls( $element, $args ) {
		// Prevent adding the control multiple times if both hooks fire
		$control_id = 'awpposts_status_filter';
		$controls = $element->get_controls();
		
		if ( isset( $controls[ $control_id ] ) ) {
			return;
		}

		// Retrieve selected listings from settings
		$selected_listings = awpposts_get_option( 'awpposts_selected_listings', array() );
		if ( empty( $selected_listings ) || ! is_array( $selected_listings ) ) {
			$selected_listings = array( '-1' ); // Dummy value so it doesn't show anywhere
		} else {
			// Cast all IDs to strings so Elementor JS strict comparison (indexOf) works
			$selected_listings = array_map( 'strval', $selected_listings );
		}

		$assigned_features = awpposts_get_option( 'awpposts_assigned_features', array() );

		// Base features that are always available
		$all_feature_options = Awpposts_Feature_Registry::get_elementor_options();

		$options = array();
		foreach ( $all_feature_options as $key => $label ) {
			if ( 'smart_related_posts' === $key ) {
				$document = \Elementor\Plugin::$instance->documents->get_current();
				if ( $document ) {
					$doc_type = $document->get_type();
					// Allow in single templates, posts, pages, and jet-single. Exclude archives.
					if ( strpos( $doc_type, 'archive' ) !== false ) {
						continue;
					}
				}
			}
			$base_key = ( strlen( $key ) > 4 && '_off' === substr( $key, -4 ) ) ? substr( $key, 0, -4 ) : $key;
			if ( 'open' === $key || 'closed' === $key || ! empty( $assigned_features[ $base_key ] ) ) {
				$options[ $key ] = $label;
			}
		}

		// JetEngine listing control is sometimes named listing_id
		$listing_field = '';
		if ( isset( $controls['listing_id'] ) ) {
			$listing_field = 'listing_id';
		} elseif ( isset( $controls['lisitng_id'] ) ) {
			$listing_field = 'lisitng_id';
		}

		$condition = array();
		if ( ! empty( $listing_field ) ) {
			$condition[ $listing_field ] = $selected_listings;
		}

		$element->add_control(
			$control_id,
			array(
				'label'       => __( 'Multi-Filter Features (Custom Plugin)', 'awp-post-status-switcher' ),
				'type'        => \Elementor\Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'default'     => array(),
				'options'     => $options,
				'condition'   => $condition,
				'separator'   => 'before',
				'description' => __( 'Select one or more features. The listing will show posts that have ALL selected features.', 'awp-post-status-switcher' ),
			)
		);

		$this->register_smart_related_controls( $element, $control_id, $condition );
		$this->register_trending_controls( $element, $control_id, $condition );
	}

	private function register_smart_related_controls( $element, $control_id, $condition = array() ) {
		// Only show popover if 'smart_related_posts' is selected in the main multiselect
		$sr_condition = $condition;
		$sr_condition[ $control_id ] = 'smart_related_posts';

		$element->add_control(
			'awpposts_sr_configure',
			array(
				'label'        => __( 'Configure Related', 'awp-post-status-switcher' ),
				'type'         => \Elementor\Controls_Manager::POPOVER_TOGGLE,
				'label_off'    => __( 'Default', 'awp-post-status-switcher' ),
				'label_on'     => __( 'Custom', 'awp-post-status-switcher' ),
				'return_value' => 'yes',
				'condition'    => $sr_condition,
			)
		);

		$element->start_popover();
		$element->start_controls_tabs( 'awpposts_sr_tabs' );

		// -------------------------
		// INCLUDE TAB
		// -------------------------
		$element->start_controls_tab(
			'awpposts_sr_tab_include',
			array( 'label' => __( 'Include', 'awp-post-status-switcher' ) )
		);

		$public_taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
		$tax_options = array();
		foreach ( $public_taxonomies as $tax ) {
			$tax_options[ $tax->name ] = $tax->label . ' (' . $tax->name . ')';
		}

		$element->add_control(
			'awpposts_sr_include_tax',
			array(
				'label'       => __( 'Match Taxonomies', 'awp-post-status-switcher' ),
				'type'        => \Elementor\Controls_Manager::SELECT2,
				'multiple'    => true,
				'options'     => $tax_options,
				'description' => __( 'Select taxonomies to match terms with the current post.', 'awp-post-status-switcher' ),
			)
		);

		$element->add_control(
			'awpposts_sr_include_meta',
			array(
				'label'       => __( 'Custom Meta Slug', 'awp-post-status-switcher' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'placeholder' => '_price',
				'description' => __( 'Enter a numeric meta key to match nearby values (+/- 20%).', 'awp-post-status-switcher' ),
			)
		);

		$element->add_control(
			'awpposts_sr_include_author',
			array(
				'label'        => __( 'Match Author', 'awp-post-status-switcher' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$element->add_control(
			'awpposts_sr_include_post_type',
			array(
				'label'        => __( 'Match Post Type', 'awp-post-status-switcher' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$element->end_controls_tab();

		// -------------------------
		// EXCLUDE TAB
		// -------------------------
		$element->start_controls_tab(
			'awpposts_sr_tab_exclude',
			array( 'label' => __( 'Exclude', 'awp-post-status-switcher' ) )
		);

		$element->add_control(
			'awpposts_sr_exclude_current',
			array(
				'label'        => __( 'Exclude Current Post', 'awp-post-status-switcher' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$element->add_control(
			'awpposts_sr_exclude_ids',
			array(
				'label'       => __( 'Exclude Specific IDs', 'awp-post-status-switcher' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'placeholder' => '12, 34, 56',
				'description' => __( 'Comma separated post IDs to exclude.', 'awp-post-status-switcher' ),
			)
		);

		$element->end_controls_tab();
		$element->end_controls_tabs();
		$element->end_popover();
	}

	private function register_trending_controls( $element, $control_id, $condition = array() ) {
		// Only show popover if 'trending_posts' is selected in the main multiselect
		$tr_condition = $condition;
		$tr_condition[ $control_id ] = 'trending_posts';

		$element->add_control(
			'awpposts_trending_configure',
			array(
				'label'        => __( 'Configure Sorting Model', 'awp-post-status-switcher' ),
				'type'         => \Elementor\Controls_Manager::POPOVER_TOGGLE,
				'label_off'    => __( 'Default', 'awp-post-status-switcher' ),
				'label_on'     => __( 'Custom', 'awp-post-status-switcher' ),
				'return_value' => 'yes',
				'condition'    => $tr_condition,
			)
		);

		$element->start_popover();

		$element->add_control(
			'awpposts_trending_sort_mode',
			array(
				'label'   => __( 'Sorting Algorithm', 'awp-post-status-switcher' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'dynamic_decay',
				'options' => array(
					'dynamic_decay'  => __( 'Dynamic Trending (Time-Decay)', 'awp-post-status-switcher' ),
					'all_time_views' => __( 'All-Time Popular (Total Views)', 'awp-post-status-switcher' ),
					'recent_views'   => __( 'Recent Top Views', 'awp-post-status-switcher' ),
				),
				'description' => __( 'Choose how posts should be ordered when this filter is active.', 'awp-post-status-switcher' ),
			)
		);

		$element->end_popover();
	}

	public function modify_listing_query( $query_args, $widget, $settings ) {
		$query_args = $this->apply_distance_sorting( $query_args, $settings );

		if ( ! $this->is_listing_allowed( $settings ) ) {
			return $query_args;
		}

		if ( empty( $settings['awpposts_status_filter'] ) ) {
			return $query_args;
		}
		
		// If the array only contains empty values, skip
		if ( is_array( $settings['awpposts_status_filter'] ) && empty( array_filter( $settings['awpposts_status_filter'] ) ) ) {
			return $query_args;
		}

		return $this->apply_status_tax_query( $query_args, $settings['awpposts_status_filter'], $settings );
	}

	public function modify_custom_query( $query_args, $widget, $settings ) {
		$query_args = $this->apply_distance_sorting( $query_args, $settings );

		if ( ! $this->is_listing_allowed( $settings ) ) {
			return $query_args;
		}

		if ( empty( $settings['awpposts_status_filter'] ) ) {
			return $query_args;
		}

		// If the array only contains empty values, skip
		if ( is_array( $settings['awpposts_status_filter'] ) && empty( array_filter( $settings['awpposts_status_filter'] ) ) ) {
			return $query_args;
		}

		return $this->apply_status_tax_query( $query_args, $settings['awpposts_status_filter'], $settings );
	}

	private function is_listing_allowed( $settings ) {
		$selected_listings = awpposts_get_option( 'awpposts_selected_listings', array() );
		if ( empty( $selected_listings ) || ! is_array( $selected_listings ) ) {
			return false;
		}

		$listing_id = isset( $settings['listing_id'] ) ? $settings['listing_id'] : '';
		if ( empty( $listing_id ) ) {
			$listing_id = isset( $settings['lisitng_id'] ) ? $settings['lisitng_id'] : '';
		}

		// If no listing ID is found in settings, we fallback to false
		if ( empty( $listing_id ) ) {
			return false;
		}

		return in_array( (string) $listing_id, $selected_listings );
	}

	private function is_radius_for_this_grid( $settings ) {
		if ( ! empty( $settings['awpposts_status_filter'] ) ) {
			$selected_filters = is_array( $settings['awpposts_status_filter'] )
				? $settings['awpposts_status_filter']
				: explode( ',', (string) $settings['awpposts_status_filter'] );
			if ( in_array( 'radius_search', $selected_filters, true ) ) {
				return true;
			}
		}

		$listing_id = isset( $settings['listing_id'] ) ? $settings['listing_id'] : '';
		if ( empty( $listing_id ) ) {
			$listing_id = isset( $settings['lisitng_id'] ) ? $settings['lisitng_id'] : '';
		}

		if ( empty( $listing_id ) ) {
			return false;
		}

		$feature_listings = awpposts_get_option( 'awpposts_feature_listings', array() );
		return isset( $feature_listings['radius_search'] )
			&& is_array( $feature_listings['radius_search'] )
			&& in_array( (string) $listing_id, array_map( 'strval', $feature_listings['radius_search'] ), true );
	}

	private function apply_distance_sorting( $query_args, $settings ) {
		if ( ! $this->is_radius_for_this_grid( $settings ) ) {
			return $query_args;
		}

		$geo_ctx = class_exists( 'Awpposts_Cache_Compat' ) ? Awpposts_Cache_Compat::get_active_geo_context( true ) : false;
		if ( ! is_array( $geo_ctx ) ) {
			return $query_args;
		}

		$target_grid_val = isset( $geo_ctx['target_grid'] ) ? $geo_ctx['target_grid'] : '';
		$my_css_id       = isset( $settings['_element_id'] ) ? sanitize_html_class( $settings['_element_id'] ) : '';

		if ( '' === $target_grid_val || ( '' !== $my_css_id && $target_grid_val === $my_css_id ) ) {
			$ordered_ids = $this->get_distance_ordered_post_ids( $geo_ctx );
			if ( false !== $ordered_ids ) {
				if ( ! empty( $ordered_ids ) ) {
					if ( ! empty( $query_args['post__in'] ) && is_array( $query_args['post__in'] ) ) {
						$ordered_ids = array_values( array_intersect( $ordered_ids, array_map( 'intval', $query_args['post__in'] ) ) );
					}
					if ( ! empty( $ordered_ids ) ) {
						$this->current_ordered_ids = $ordered_ids;
						$query_args['post__in'] = $ordered_ids;
						add_filter( 'posts_orderby', array( $this, 'custom_distance_orderby' ), 99, 2 );
					} else {
						$query_args['post__in'] = array( 0 );
					}
				} else {
					$query_args['post__in'] = array( 0 ); // No results within radius
				}
			}
		}

		return $query_args;
	}

	private function get_distance_ordered_post_ids( $geo_ctx = null ) {
		if ( ! is_array( $geo_ctx ) ) {
			$geo_ctx = class_exists( 'Awpposts_Cache_Compat' ) ? Awpposts_Cache_Compat::get_active_geo_context( true ) : false;
		}

		if ( ! is_array( $geo_ctx ) ) {
			return false; // Not filtering because location is not provided
		}

		$user_lat    = $geo_ctx['lat'];
		$user_lng    = $geo_ctx['lng'];
		$user_radius = $geo_ctx['radius'];
		$user_unit   = $geo_ctx['unit'];

		$cache_lat = round( $user_lat, 3 );
		$cache_lng = round( $user_lng, 3 );
		
		$cache_version = '1';
		if( class_exists('Awpposts_Geo_Cache') ) {
			$cache_version = Awpposts_Geo_Cache::get_version();
		}

		$cache_key = 'awpposts_dist_sql_' . md5( $cache_lat . '_' . $cache_lng . '_' . $user_radius . '_' . $user_unit . '_' . $cache_version );
		
		$cached = wp_cache_get( $cache_key, 'awpposts_geo' );
		if ( false !== $cached ) {
			return $cached;
		}

		global $wpdb;
		$table_name = esc_sql( $wpdb->prefix . 'awpposts_geo_locations' );

		$earth_radius = ( 'miles' === $user_unit ) ? 3959 : 6371; // Miles or KM

		// Compute bounding box so MySQL uses the latitude/longitude indexes before Haversine evaluation
		$lat_delta = $user_radius / ( 'miles' === $user_unit ? 69.0 : 111.045 );
		$min_lat   = max( -90.0, $user_lat - $lat_delta );
		$max_lat   = min( 90.0, $user_lat + $lat_delta );
		$cos_lat   = abs( cos( deg2rad( $user_lat ) ) );

		$where_sql    = 'latitude BETWEEN %f AND %f';
		$where_params = array( $min_lat, $max_lat );

		if ( $cos_lat > 0.01 ) {
			$lng_delta = $lat_delta / $cos_lat;
			$min_lng   = $user_lng - $lng_delta;
			$max_lng   = $user_lng + $lng_delta;
			if ( $min_lng >= -180.0 && $max_lng <= 180.0 ) {
				$where_sql     .= ' AND longitude BETWEEN %f AND %f';
				$where_params[] = $min_lng;
				$where_params[] = $max_lng;
			}
		}

		$sql_params = array_merge(
			array( $earth_radius, $user_lat, $user_lng, $user_lat ),
			$where_params,
			array( $user_radius )
		);

		// Optimized Haversine SQL Query with clamped acos() to avoid NULL on exact coordinate matches
		$query = $wpdb->prepare(
			"SELECT post_id, 
			( %f * acos( LEAST( 1.0, GREATEST( -1.0, cos( radians(%f) ) * cos( radians( latitude ) ) * cos( radians( longitude ) - radians(%f) ) + sin( radians(%f) ) * sin( radians( latitude ) ) ) ) ) ) AS distance 
			FROM `{$table_name}` 
			WHERE {$where_sql}
			HAVING distance <= %f 
			ORDER BY distance ASC 
			LIMIT 10000",
			$sql_params
		);

		$results = $wpdb->get_results( $query );

		if ( empty( $results ) ) {
			wp_cache_set( $cache_key, array(), 'awpposts_geo', 15 * MINUTE_IN_SECONDS );
			return array();
		}

		$final_ids = array();
		foreach ( $results as $row ) {
			$final_ids[] = (int) $row->post_id;
		}

		wp_cache_set( $cache_key, $final_ids, 'awpposts_geo', 15 * MINUTE_IN_SECONDS );
		
		return $final_ids;
	}

	private function apply_status_tax_query( $query_args, $statuses, $settings = array() ) {
		if ( ! isset( $query_args['tax_query'] ) ) {
			$query_args['tax_query'] = array();
		}

		if ( ! is_array( $query_args['tax_query'] ) ) {
			$query_args['tax_query'] = array( $query_args['tax_query'] );
		}

		if ( ! isset( $query_args['meta_query'] ) ) {
			$query_args['meta_query'] = array();
		}

		if ( ! is_array( $query_args['meta_query'] ) ) {
			$query_args['meta_query'] = array( $query_args['meta_query'] );
		}

		// Because we're adding potentially multiple terms that need to be met simultaneously (e.g. Featured AND Urgent),
		// we should ensure relation is AND. If the user already had tax query, we want to append and use AND.
		$is_first_tax  = empty( $query_args['tax_query'] );
		$is_first_meta = empty( $query_args['meta_query'] );
		
		$new_tax_queries  = array();
		$new_meta_queries = array();
		
		// If it's a single string, convert to array for consistent handling
		if ( ! is_array( $statuses ) ) {
			$statuses = explode( ',', $statuses ); // fallback
		}

		foreach ( $statuses as $status ) {
			$status = trim( $status );
			if ( empty( $status ) ) continue;

			$q_post_type     = isset( $query_args['post_type'] ) ? $query_args['post_type'] : '';
			$assigned        = awpposts_get_option( 'awpposts_assigned_features', array() );
			$wc_assigned_pts = isset( $assigned['wc_out_of_stock'] ) ? (array) $assigned['wc_out_of_stock'] : array();
			$is_wc_product_q = class_exists( 'WooCommerce' ) && (
				'product' === $q_post_type
				|| ( is_array( $q_post_type ) && 1 === count( $q_post_type ) && in_array( 'product', $q_post_type, true ) )
				|| ( empty( $q_post_type ) && array( 'product' ) === $wc_assigned_pts )
			);
			
			if ( 'open' === $status ) {
				// "Open" implies it is NOT marked 'closed'.
				$new_tax_queries[] = array(
					'taxonomy' => 'awpposts_status',
					'field'    => 'slug',
					'terms'    => array( 'closed' ),
					'operator' => 'NOT IN',
				);
			} elseif ( 'wc_out_of_stock' === $status && $is_wc_product_q ) {
				// Use WooCommerce native meta for Stock on product queries
				$new_meta_queries[] = array(
					'key'     => '_stock_status',
					'value'   => 'outofstock',
					'compare' => '=',
				);
			} elseif ( 'wc_out_of_stock_off' === $status && $is_wc_product_q ) {
				$new_meta_queries[] = array(
					'key'     => '_stock_status',
					'value'   => 'outofstock',
					'compare' => '!=',
				);
			} elseif ( preg_match( '/_off$/', $status ) ) {
				// Handle any generic "Off" state dynamically by removing the suffix
				$base_status = substr( $status, 0, -4 );
				$new_tax_queries[] = array(
					'taxonomy' => 'awpposts_status',
					'field'    => 'slug',
					'terms'    => array( $base_status ),
					'operator' => 'NOT IN',
				);
			} elseif ( 'wc_featured' === $status ) {
				// Use WooCommerce native visibility for Featured Product
				$new_tax_queries[] = array(
					'taxonomy' => 'product_visibility',
					'field'    => 'name',
					'terms'    => 'featured',
					'operator' => 'IN',
				);
			} elseif ( 'trending_posts' === $status ) {
				$global_settings = awpposts_get_option( 'awpposts_feature_extra_settings', array() );
				$source = isset( $global_settings['trending_posts']['trending_source'] ) ? $global_settings['trending_posts']['trending_source'] : 'auto';
				
				if ( 'builtin' === $source ) {
					// Enterprise Architecture: Delegate to the dedicated posts_clauses hook
					// This triggers Awpposts_Trending_Query to perform an indexed O(log N) JOIN
					$query_args['awpposts_trending'] = true;
					$query_args['suppress_filters'] = false;
					
					if ( isset( $settings['awpposts_trending_sort_mode'] ) ) {
						$query_args['awpposts_trending_sort_mode'] = $settings['awpposts_trending_sort_mode'];
					}
				} else {
					// Legacy/External Meta Key fallback
					$meta_key = Awpposts_View_Tracker::get_view_meta_key();
					
					// We order by views in combination with a date query.
					$new_date_queries = isset( $query_args['date_query'] ) ? $query_args['date_query'] : array();
					$new_date_queries[] = array(
						'after' => '1 week ago',
					);
					$query_args['date_query'] = $new_date_queries;

					$new_meta_queries['trending_views'] = array(
						'relation' => 'OR',
						'has_views' => array(
							'key'     => $meta_key,
							'type'    => 'NUMERIC',
							'compare' => 'EXISTS',
						),
						'no_views'  => array(
							'key'     => $meta_key,
							'compare' => 'NOT EXISTS',
						)
					);
					$query_args['orderby'] = array(
						'has_views' => 'DESC',
						'date'      => 'DESC',
					);
				}
			} elseif ( 'event_expiration_logic' === $status ) {
				$global_settings = awpposts_get_option( 'awpposts_feature_extra_settings', array() );
				$strategy   = isset( $global_settings['event_expiration_logic']['update_strategy'] ) ? $global_settings['event_expiration_logic']['update_strategy'] : 'batch';
				
				if ( 'realtime' === $strategy ) {
					$raw_event_key = isset( $global_settings['event_expiration_logic']['event_meta_key'] ) && ! empty( $global_settings['event_expiration_logic']['event_meta_key'] ) ? $global_settings['event_expiration_logic']['event_meta_key'] : 'event_date';
					$raw_expiry_key = isset( $global_settings['event_expiration_logic']['expiry_meta_key'] ) && ! empty( $global_settings['event_expiration_logic']['expiry_meta_key'] ) ? $global_settings['event_expiration_logic']['expiry_meta_key'] : 'expiry_date';

					$event_key  = apply_filters( 'awpposts_event_date_meta_key', $raw_event_key );
					$expiry_key = apply_filters( 'awpposts_expiry_date_meta_key', $raw_expiry_key );

					$new_meta_queries[] = array(
						'relation' => 'OR',
						array(
							'key'     => $event_key,
							'value'   => array( current_datetime()->format( 'Y-m-d H:i:s' ), current_datetime()->modify( '+48 hours' )->format( 'Y-m-d H:i:s' ) ),
							'compare' => 'BETWEEN',
							'type'    => 'DATETIME',
						),
						array(
							'key'     => $expiry_key,
							'value'   => current_datetime()->format( 'Y-m-d' ),
							'compare' => '=',
							'type'    => 'DATE',
						)
					);
				} else {
					$new_tax_queries[] = array(
						'taxonomy' => 'awpposts_status',
						'field'    => 'slug',
						'terms'    => array( $status ),
						'operator' => 'IN',
					);
				}
			} elseif ( 'smart_related_posts' === $status ) {
				$current_id = get_the_ID();
				if ( ! $current_id ) {
					continue;
				}

				// Exclude logic
				if ( ! isset( $query_args['post__not_in'] ) ) {
					$query_args['post__not_in'] = array();
				}
				
				$exclude_current = isset( $settings['awpposts_sr_exclude_current'] ) ? $settings['awpposts_sr_exclude_current'] : 'yes';
				if ( 'yes' === $exclude_current ) {
					$query_args['post__not_in'][] = absint( $current_id );
				}

				$exclude_ids_raw = isset( $settings['awpposts_sr_exclude_ids'] ) ? $settings['awpposts_sr_exclude_ids'] : '';
				if ( ! empty( $exclude_ids_raw ) ) {
					$exclude_ids = array_map( 'absint', explode( ',', $exclude_ids_raw ) );
					$query_args['post__not_in'] = array_merge( $query_args['post__not_in'], $exclude_ids );
				}

				// Include logic - Taxonomies
				$include_tax = isset( $settings['awpposts_sr_include_tax'] ) ? $settings['awpposts_sr_include_tax'] : array();
				if ( ! empty( $include_tax ) && is_array( $include_tax ) ) {
					foreach ( $include_tax as $tax ) {
						$tax = sanitize_key( $tax );
						$terms = wp_get_object_terms( $current_id, $tax, array( 'fields' => 'ids' ) );
						if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
							$new_tax_queries[] = array(
								'taxonomy' => $tax,
								'field'    => 'term_id',
								'terms'    => $terms,
								'operator' => 'IN',
							);
						}
					}
				}

				// Include logic - Meta Key
				$raw_meta_key = isset( $settings['awpposts_sr_include_meta'] ) ? $settings['awpposts_sr_include_meta'] : '';
				if ( empty( $raw_meta_key ) ) {
					// Fallback to global setting if popover is not configured
					$extra_settings = awpposts_get_option( 'awpposts_feature_extra_settings', array() );
					$raw_meta_key   = isset( $extra_settings['smart_related_posts']['related_meta_key'] ) ? $extra_settings['smart_related_posts']['related_meta_key'] : '';
				}

				$meta_key = sanitize_key( apply_filters( 'awpposts_smart_related_meta_key', $raw_meta_key ? $raw_meta_key : '_price' ) );
				if ( ! empty( $meta_key ) ) {
					$meta_val = get_post_meta( $current_id, $meta_key, true );
					if ( ! empty( $meta_val ) && is_numeric( $meta_val ) ) {
						$min = (float) $meta_val * 0.8; // 20% lower
						$max = (float) $meta_val * 1.2; // 20% higher
						$new_meta_queries[] = array(
							'key'     => $meta_key,
							'value'   => array( $min, $max ),
							'compare' => 'BETWEEN',
							'type'    => 'NUMERIC',
						);
					}
				}

				// Include logic - Author
				$include_author = isset( $settings['awpposts_sr_include_author'] ) ? $settings['awpposts_sr_include_author'] : '';
				if ( 'yes' === $include_author ) {
					$query_args['author'] = get_post_field( 'post_author', $current_id );
				}

				// Include logic - Post Type
				$include_post_type = isset( $settings['awpposts_sr_include_post_type'] ) ? $settings['awpposts_sr_include_post_type'] : 'yes';
				if ( 'yes' === $include_post_type ) {
					$query_args['post_type'] = get_post_type( $current_id );
				}

			} elseif ( 'radius_search' === $status ) {
				// Handled via apply_distance_sorting(); do not inject an awpposts_status taxonomy filter.
				continue;
			} else {
				// Every other feature must exactly match the awpposts_status taxonomy slug
				$new_tax_queries[] = array(
					'taxonomy' => 'awpposts_status',
					'field'    => 'slug',
					'terms'    => array( $status ),
					'operator' => 'IN',
				);
			}
		}

		if ( ! empty( $new_tax_queries ) ) {
			if ( count( $new_tax_queries ) > 1 ) {
				$new_tax_queries['relation'] = 'AND';
			}

			if ( ! $is_first_tax ) {
				// If there's already tax queries, we wrap ours with the existing in an AND block
				$query_args['tax_query'] = array(
					'relation' => 'AND',
					$query_args['tax_query'],
					$new_tax_queries
				);
			} else {
				$query_args['tax_query'] = $new_tax_queries;
			}
		}

		if ( ! empty( $new_meta_queries ) ) {
			if ( count( $new_meta_queries ) > 1 ) {
				$new_meta_queries['relation'] = 'AND';
			}

			if ( ! $is_first_meta ) {
				$query_args['meta_query'] = array(
					'relation' => 'AND',
					$query_args['meta_query'],
					$new_meta_queries
				);
			} else {
				$query_args['meta_query'] = $new_meta_queries;
			}
		}

		return $query_args;
	}

	public function register_widgets( $widgets_manager ) {
		require_once Awpposts_PLUGIN_DIR . 'includes/class-location-radius-widget.php';
		$widgets_manager->register( new Awpposts_Location_Radius_Widget() );
	}

	public function custom_distance_orderby( $orderby, $query ) {
		remove_filter( 'posts_orderby', array( $this, 'custom_distance_orderby' ), 99 );
		if ( empty( $this->current_ordered_ids ) ) {
			return $orderby;
		}
		global $wpdb;
		$reversed = array_reverse( $this->current_ordered_ids );
		$ids_str = implode( ',', array_map( 'intval', $reversed ) );
		if ( empty( $ids_str ) ) {
			return $orderby;
		}

		$custom_order = "FIELD({$wpdb->posts}.ID, {$ids_str}) DESC";
		$this->current_ordered_ids = array(); // reset

		if ( ! empty( $orderby ) ) {
			return $custom_order . ', ' . $orderby;
		}
		return $custom_order;
	}
}

