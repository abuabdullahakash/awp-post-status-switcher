<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Feature_Badge_Tag extends \Elementor\Core\DynamicTags\Tag {

	public function get_name() {
		return 'awpposts-feature-badge';
	}

	public function get_title() {
		return __( 'Feature Badge', 'awp-post-status-switcher' );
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
				// Skip specialized features that have their own tags or shouldn't be selectable as generic badges
				if ( in_array( $key, array( 'taxonomy_columns', 'applicant_count', 'radius_search', 'reading_time', 'auto_state_transition', 'jet_cpt_drafting', 'event_expiration_logic' ), true ) ) {
					continue;
				}
				$parent_options[ $key ] = $features[ $key ]['label'];
			}
		}

		// Keep legacy control but hide it using condition that is never met, 
		// just in case we need settings backward compatibility. Actually just replacing it is cleaner.
		$this->add_control(
			'feature_parent',
			array(
				'label'       => __( 'Select Feature', 'awp-post-status-switcher' ),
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
		$this->add_control(
			'custom_state_label',
			array(
				'label'       => __( 'Rename State Label', 'awp-post-status-switcher' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'placeholder' => __( 'E.g., Fully Booked', 'awp-post-status-switcher' ),
				'description' => __( 'Leave empty to use the default state label. Output will be this exact text.', 'awp-post-status-switcher' ),
				'condition'   => array(
					'feature_parent!' => '',
				),
			)
		);
	}

	public function render() {
		$post_id = get_the_ID();
		if ( ! $post_id ) {
			return;
		}

		$post_type = get_post_type($post_id);
		$active_terms = array();

		// Custom Post Types (via our awpposts_status taxonomy)
		$terms_with_slugs = wp_get_post_terms( $post_id, 'awpposts_status' );
		if ( ! is_wp_error( $terms_with_slugs ) ) {
			foreach ( $terms_with_slugs as $term ) {
				$active_terms[ $term->slug ] = true;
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
				// Legacy check for wc_featured
				if ( $product->is_featured() ) {
					$final_active['wc_featured'] = true;
				}
				// If WooCommerce feature wc_out_of_stock is globally assigned somewhere (handled naturally if woocommerce is on)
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

		// Get selected feature from settings
		$settings = $this->get_settings_for_display();
		$parent = isset( $settings['feature_parent'] ) ? $settings['feature_parent'] : '';
		$selected = '';

		if ( ! empty( $parent ) ) {
			if ( isset( $all_features[ $parent ] ) && 'toggle' === $all_features[ $parent ]['behavior'] ) {
				$state_key = 'feature_state_' . $parent;
				$selected = isset( $settings[ $state_key ] ) ? $settings[ $state_key ] : $parent;
			} else {
				$selected = $parent;
			}
		} elseif ( isset( $settings['feature_type'] ) && ! empty( $settings['feature_type'] ) ) {
			// Legacy
			$selected = $settings['feature_type'];
		} elseif ( isset( $settings['feature_types'] ) && ! empty( $settings['feature_types'] ) ) {
			// Backwards compatibility with the old multiple select format
			$selected = is_array( $settings['feature_types'] ) ? $settings['feature_types'][0] : $settings['feature_types'];
		}

		if ( empty( $selected ) || ! isset( $final_active[ $selected ] ) ) {
			return;
		}

		if ( ! empty( $settings['custom_state_label'] ) ) {
			echo esc_html( $settings['custom_state_label'] );
			return;
		}

		// Map to short label
		$available_labels = Awpposts_Feature_Registry::get_short_labels();
		
		// Fallbacks just in case
		if ( ! isset( $available_labels['open'] ) )   $available_labels['open']   = __( 'Open', 'awp-post-status-switcher' );
		if ( ! isset( $available_labels['closed'] ) ) $available_labels['closed'] = __( 'Closed', 'awp-post-status-switcher' );
		if ( ! isset( $available_labels['wc_featured'] ) ) $available_labels['wc_featured'] = __( 'Featured', 'awp-post-status-switcher' );
		
		if ( isset( $available_labels[ $selected ] ) ) {
			echo esc_html( $available_labels[ $selected ] );
			return;
		}
		
		echo esc_html( $selected );
	}
}

