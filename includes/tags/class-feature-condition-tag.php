<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Feature_Condition_Tag extends \Elementor\Core\DynamicTags\Data_Tag {

	public function get_name() {
		return 'awpposts-feature-condition';
	}

	public function get_title() {
		return __( 'Has Feature', 'awp-post-status-switcher' );
	}

	public function get_group() {
		return 'awpposts';
	}

	public function get_categories() {
		return array( \Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY );
	}

	protected function register_controls() {
		$features = Awpposts_Feature_Registry::get_features();
		$enabled  = Awpposts_Feature_Registry::get_enabled_features();

		$parent_options = array( '' => __( 'Select Feature...', 'awp-post-status-switcher' ) );
		foreach ( $enabled as $key ) {
			if ( isset( $features[ $key ] ) ) {
				// Skip backend-only features that don't support frontend implementation
				if ( isset( $features[ $key ]['supports'] ) && empty( $features[ $key ]['supports'] ) ) {
					continue;
				}
				// Skip specialized features that have their own tags or shouldn't be selectable as generic conditions
				if ( in_array( $key, array( 'taxonomy_columns', 'applicant_count', 'radius_search', 'reading_time', 'auto_state_transition', 'jet_cpt_drafting' ), true ) ) {
					continue;
				}
				$parent_options[ $key ] = $features[ $key ]['label'];
			}
		}

		$this->add_control(
			'feature_parent',
			array(
				'label'       => __( 'Select Feature', 'awp-post-status-switcher' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'options'     => $parent_options,
				'default'     => '',
				'label_block' => true,
				'description' => __( 'Returns "yes" if the post has this feature. Useful for JetEngine Dynamic Visibility.', 'awp-post-status-switcher' ),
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
	}

	public function get_value( array $options = array() ) {
		$post_id = get_the_ID();
		if ( ! $post_id ) {
			return '';
		}

		// Important: Force-evaluate any pending AST transitions for this post dynamically 
		// before we check terms! This ensures Dynamic Visibility connects seamlessly with AST.
		$settings = $this->get_settings_for_display();
		$parent = isset( $settings['feature_parent'] ) ? $settings['feature_parent'] : '';
		$feature_type = '';

		if ( ! empty( $parent ) ) {
			$all_features = Awpposts_Feature_Registry::get_features();
			if ( isset( $all_features[ $parent ] ) && 'toggle' === $all_features[ $parent ]['behavior'] ) {
				$state_key = 'feature_state_' . $parent;
				$feature_type = isset( $settings[ $state_key ] ) ? $settings[ $state_key ] : $parent;
			} else {
				$feature_type = $parent;
			}
		} elseif ( isset( $settings['feature_type'] ) && ! empty( $settings['feature_type'] ) ) {
			// Legacy
			$feature_type = $settings['feature_type'];
		}

		if ( empty( $feature_type ) ) {
			return '';
		}

		$post_type = get_post_type( $post_id );
		$active_terms = array();

		// Custom Post Types
		$terms_with_slugs = wp_get_post_terms( $post_id, 'awpposts_status' );
		if ( ! is_wp_error( $terms_with_slugs ) ) {
			foreach ( $terms_with_slugs as $term ) {
				$active_terms[ $term->slug ] = true;
			}
		}

		// Virtually evaluate any pending AST transitions that are due, 
		// without performing database writes on frontend rendering.
		$saved_time   = awpposts_get_post_meta( $post_id, '_awpposts_ast_time', true );
		$saved_target = awpposts_get_post_meta( $post_id, '_awpposts_ast_target', true );
		if ( ! empty( $saved_time ) && ! empty( $saved_target ) ) {
			if ( is_numeric( $saved_time ) ) {
				$saved_timestamp = (int) $saved_time;
			} else {
				try {
					$site_timezone = wp_timezone();
					$saved_date = new DateTime( $saved_time, $site_timezone );
					$saved_timestamp = $saved_date->getTimestamp();
				} catch ( Exception $e ) {
					$saved_timestamp = strtotime( $saved_time );
				}
			}
			
			if ( $saved_timestamp <= time() ) {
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
					$active_terms[ $feature_val ] = true;
				} elseif ( 'remove' === $action ) {
					unset( $active_terms[ $feature_val ] );
				}
			}
		}

		$final_active = array();

		// Assigned Features config
		$assigned     = awpposts_get_option( 'awpposts_assigned_features', array() );
		$all_features = Awpposts_Feature_Registry::get_features();

		// Check WooCommerce natively
		if ( 'product' === $post_type && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post_id );
			if ( $product ) {
				if ( $product->is_featured() ) {
					$final_active['wc_featured'] = true;
				}
				if ( ! $product->is_in_stock() ) {
					$final_active['wc_out_of_stock'] = true;
				} else {
					$final_active['wc_out_of_stock_off'] = true;
				}
			}
		}

		// Merge all our custom taxonomy features based on behavior
		foreach ( $assigned as $feature_key => $assigned_post_types ) {
			if ( in_array( $post_type, (array) $assigned_post_types, true ) ) {
				if ( ! isset( $all_features[ $feature_key ] ) ) {
					continue;
				}
				$data      = $all_features[ $feature_key ];
				$is_active = isset( $active_terms[ $feature_key ] );

				if ( $is_active ) {
					$final_active[ $feature_key ] = true;
				} else {
					if ( 'toggle' === $data['behavior'] ) {
						if ( 'closed' === $feature_key ) {
							$final_active['open'] = true;
						} else {
							$final_active[ $feature_key . '_off' ] = true;
						}
					}
				}
			}
		}

		if ( isset( $final_active[ $feature_type ] ) ) {
			return 'yes';
		}

		return '';
	}
}

