<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Status_Date_Tag extends \Elementor\Core\DynamicTags\Tag {

	public function get_name() {
		return 'awpposts-status-date';
	}

	public function get_title() {
		return __( 'Status Changed Date', 'awp-post-status-switcher' );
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
				// Skip specialized features that have their own tags or shouldn't be selectable as generic status dates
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
				'description' => __( 'Select the status to show when it was last triggered.', 'awp-post-status-switcher' ),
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
			'date_format',
			array(
				'label'       => __( 'Date Format', 'awp-post-status-switcher' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'label_block' => true,
				'default'     => 'default',
				'options'     => array(
					'default' => __( 'Default (WordPress Settings)', 'awp-post-status-switcher' ),
					'custom'  => __( 'Custom', 'awp-post-status-switcher' ),
				),
			)
		);
		$this->add_control(
			'custom_date_format',
			array(
				'label'       => __( 'Custom Format', 'awp-post-status-switcher' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => 'F j, Y',
				'condition'   => array(
					'date_format' => 'custom',
				),
			)
		);
	}

	public function render() {
		$post_id = get_the_ID();
		if ( ! $post_id ) {
			return;
		}

		$settings = $this->get_settings_for_display();
		$parent = isset( $settings['feature_parent'] ) ? $settings['feature_parent'] : '';
		$feature = '';

		if ( ! empty( $parent ) ) {
			$all_features = Awpposts_Feature_Registry::get_features();
			if ( isset( $all_features[ $parent ] ) && 'toggle' === $all_features[ $parent ]['behavior'] ) {
				$state_key = 'feature_state_' . $parent;
				$feature = isset( $settings[ $state_key ] ) ? $settings[ $state_key ] : $parent;
			} else {
				$feature = $parent;
			}
		} elseif ( isset( $settings['feature_type'] ) && ! empty( $settings['feature_type'] ) ) {
			// Legacy
			$feature = $settings['feature_type'];
		}

		if ( empty( $feature ) ) {
			return;
		}

		$timestamp = awpposts_get_post_meta( $post_id, '_awpposts_time_' . $feature, true );

		if ( empty( $timestamp ) ) {
			return;
		}

		$date_format = get_option( 'date_format' );
		if ( isset( $settings['date_format'] ) && 'custom' === $settings['date_format'] && ! empty( $settings['custom_date_format'] ) ) {
			$date_format = $settings['custom_date_format'];
		}

		echo esc_html( wp_date( $date_format, $timestamp ) );
	}
}

