<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Post_Count_Tag extends \Elementor\Core\DynamicTags\Tag {

	public function get_name() {
		return 'awpposts-post-count';
	}

	public function get_title() {
		return __( 'Post/Feature Count', 'awp-post-status-switcher' );
	}

	public function get_group() {
		return 'awpposts';
	}

	public function get_categories() {
		return array( 
			\Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY, 
			\Elementor\Modules\DynamicTags\Module::NUMBER_CATEGORY 
		);
	}

	protected function register_controls() {
		// 1. Post Type
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		$pt_options = array(
			'' => __( 'Any Post Type', 'awp-post-status-switcher' )
		);
		
		$exclude = array(
			'page', 'attachment', 'revision', 'nav_menu_item', 'custom_css',
			'customize_changeset', 'oembed_cache', 'user_request', 'wp_block',
			'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation',
			'elementor_library', 'e-floating-buttons', 'wcm_c_template',
			'jet-engine', 'jet-smart-filters', 'jet-woo-builder', 'jet-popup',
			'jet-theme-core', 'elementor_font', 'elementor_icons', 'elementor_snippet',
			'seedprod', 'oceanwp_library'
		);

		foreach ( $post_types as $pt ) {
			if ( in_array( $pt->name, $exclude ) ) continue;
			$pt_options[ $pt->name ] = $pt->labels->name;
		}

		$this->add_control(
			'target_post_type',
			array(
				'label'   => __( 'Target Post Type', 'awp-post-status-switcher' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => $pt_options,
				'default' => '',
			)
		);

		// 2. Feature / Status
		$features = Awpposts_Feature_Registry::get_features();
		$enabled  = Awpposts_Feature_Registry::get_enabled_features();

		$parent_options = array( '' => __( 'Select Feature...', 'awp-post-status-switcher' ) );
		foreach ( $enabled as $key ) {
			if ( isset( $features[ $key ] ) ) {
				// Skip backend-only features that don't support frontend implementation
				if ( isset( $features[ $key ]['supports'] ) && empty( $features[ $key ]['supports'] ) ) {
					continue;
				}
				// Skip specialized features that have their own tags or shouldn't be selectable as generic counts
				if ( in_array( $key, array( 'taxonomy_columns', 'applicant_count', 'radius_search', 'reading_time', 'auto_state_transition', 'jet_cpt_drafting' ), true ) ) {
					continue;
				}
				$parent_options[ $key ] = $features[ $key ]['label'];
			}
		}

		$this->add_control(
			'feature_parent',
			array(
				'label'       => __( 'Target Feature', 'awp-post-status-switcher' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'options'     => $parent_options,
				'default'     => '',
				'label_block' => true,
			)
		);

		foreach ( $enabled as $key ) {
			if ( ! isset( $features[ $key ] ) ) continue;
			$data = $features[ $key ];

			if ( 'toggle' === $data['behavior'] ) {
				$state_options = array();
				if ( 'closed' === $key ) {
					$state_options['open']   = isset( $data['off'] ) ? $data['off'] : __( 'Status: Open', 'awp-post-status-switcher' );
					$state_options['closed'] = isset( $data['on'] ) ? $data['on'] : __( 'Status: Closed', 'awp-post-status-switcher' );
				} else {
					$state_options[ $key ] = isset( $data['on'] ) ? $data['on'] : __( 'On', 'awp-post-status-switcher' );
					$state_options[ $key . '_off' ] = isset( $data['off'] ) ? $data['off'] : __( 'Off', 'awp-post-status-switcher' );
				}

				$this->add_control(
					'feature_state_' . $key,
					array(
						'label'     => __( 'Select State', 'awp-post-status-switcher' ),
						'type'      => \Elementor\Controls_Manager::SELECT,
						'options'   => $state_options,
						'default'   => 'closed' === $key ? 'open' : $key,
						'condition' => array(
							'feature_parent' => $key,
						),
					)
				);
			}
		}

		// 3. Taxonomy
		$taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
		$tax_options = array(
			'' => __( 'No Taxonomy Filter', 'awp-post-status-switcher' )
		);
		foreach ( $taxonomies as $tax ) {
			// Skip internal taxonomies
			if ( in_array( $tax->name, array( 'language', 'post_translations', 'awpposts_status', 'nav_menu', 'link_category' ) ) ) {
				continue;
			}
			$tax_options[ $tax->name ] = $tax->labels->name;
		}

		$this->add_control(
			'target_taxonomy',
			array(
				'label'   => __( 'Filter by Taxonomy', 'awp-post-status-switcher' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => $tax_options,
				'default' => '',
			)
		);

		// 4. Term ID or Slug
		$this->add_control(
			'target_term_id',
			array(
				'label'       => __( 'Term ID or Slug', 'awp-post-status-switcher' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'description' => __( 'Enter the Term ID or Slug to filter by the selected taxonomy. You can use dynamic tags here if needed, or leave empty to ignore.', 'awp-post-status-switcher' ),
				'condition'   => array(
					'target_taxonomy!' => '',
				),
			)
		);
	}

	public function render() {
		$settings = $this->get_settings_for_display();

		$post_type = isset( $settings['target_post_type'] ) ? $settings['target_post_type'] : '';
		$parent   = isset( $settings['feature_parent'] ) ? $settings['feature_parent'] : '';
		$taxonomy  = isset( $settings['target_taxonomy'] ) ? $settings['target_taxonomy'] : '';
		$term_id   = isset( $settings['target_term_id'] ) ? $settings['target_term_id'] : '';

		$feature = '';
		if ( ! empty( $parent ) ) {
			$all_features = Awpposts_Feature_Registry::get_features();
			if ( isset( $all_features[ $parent ] ) && 'toggle' === $all_features[ $parent ]['behavior'] ) {
				$state_key = 'feature_state_' . $parent;
				$feature = isset( $settings[ $state_key ] ) ? $settings[ $state_key ] : $parent;
			} else {
				$feature = $parent;
			}
		} elseif ( isset( $settings['target_feature'] ) && ! empty( $settings['target_feature'] ) ) {
			// Legacy
			$feature = $settings['target_feature'];
		}

		$args = array(
			'post_status'            => 'publish',
			'posts_per_page'         => 1, // Only need found_posts count
			'fields'                 => 'ids',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		if ( ! empty( $post_type ) ) {
			$args['post_type'] = $post_type;
		} else {
			$args['post_type'] = 'any';
		}

		// Taxonomy condition
		if ( ! empty( $taxonomy ) && ! empty( $term_id ) ) {
			$field = is_numeric( $term_id ) ? 'term_id' : 'slug';
			$args['tax_query'] = array(
				array(
					'taxonomy' => $taxonomy,
					'field'    => $field,
					'terms'    => $term_id,
				),
			);
		}

		// Feature/Status condition
		if ( ! empty( $feature ) ) {
			if ( ! isset( $args['tax_query'] ) ) {
				$args['tax_query'] = array();
			}
			if ( ! isset( $args['meta_query'] ) ) {
				$args['meta_query'] = array();
			}

			if ( 'open' === $feature ) {
				// Legacy "Open" means it does NOT have the "closed" status in awpposts_status
				$args['tax_query'][] = array(
					'taxonomy' => 'awpposts_status',
					'field'    => 'slug',
					'terms'    => 'closed',
					'operator' => 'NOT IN',
				);
			} elseif ( 'closed' === $feature ) {
				$args['tax_query'][] = array(
					'taxonomy' => 'awpposts_status',
					'field'    => 'slug',
					'terms'    => 'closed',
				);
			} elseif (
				in_array( $feature, array( 'wc_featured', 'wc_out_of_stock', 'wc_out_of_stock_off' ), true )
				&& class_exists( 'WooCommerce' )
				&& ( empty( $post_type ) || 'product' === $post_type )
			) {
				$args['post_type'] = 'product';
				if ( 'wc_featured' === $feature ) {
					$args['tax_query'][] = array(
						'taxonomy' => 'product_visibility',
						'field'    => 'name',
						'terms'    => 'featured',
						'operator' => 'IN',
					);
				} elseif ( 'wc_out_of_stock' === $feature ) {
					$args['meta_query'][] = array(
						'key'     => '_stock_status',
						'value'   => 'outofstock',
						'compare' => '=',
					);
				} elseif ( 'wc_out_of_stock_off' === $feature ) {
					$args['meta_query'][] = array(
						'key'     => '_stock_status',
						'value'   => 'outofstock',
						'compare' => '!=',
					);
				}
			} elseif ( strlen( $feature ) > 4 && '_off' === substr( $feature, -4 ) ) {
				$base_feature        = substr( $feature, 0, -4 );
				$args['tax_query'][] = array(
					'taxonomy' => 'awpposts_status',
					'field'    => 'slug',
					'terms'    => $base_feature,
					'operator' => 'NOT IN',
				);
			} else {
				// Custom trait via taxonomy setup (including wc_flash_sale, etc.)
				$args['tax_query'][] = array(
					'taxonomy' => 'awpposts_status',
					'field'    => 'slug',
					'terms'    => $feature,
				);
			}
		}

		$cache_key = 'awpposts_count_' . md5( wp_json_encode( $args ) );
		$count     = wp_cache_get( $cache_key, 'awpposts_counts' );
		if ( false === $count ) {
			$query = new \WP_Query( $args );
			$count = (int) $query->found_posts;
			wp_cache_set( $cache_key, $count, 'awpposts_counts', 5 * MINUTE_IN_SECONDS );
		}
		
		echo esc_html( $count );
	}
}

