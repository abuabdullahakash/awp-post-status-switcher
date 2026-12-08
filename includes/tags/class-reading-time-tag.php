<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Reading_Time_Tag extends \Elementor\Core\DynamicTags\Tag {

	public function get_name() {
		return 'awpposts-reading-time';
	}

	public function get_title() {
		return __( 'Post Reading Time', 'awp-post-status-switcher' );
	}

	public function get_group() {
		return 'awpposts';
	}

	public function get_categories() {
		return array( \Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY );
	}

	protected function register_controls() {
		$this->add_control(
			'custom_label',
			array(
				'label'       => __( 'Custom Label', 'awp-post-status-switcher' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => __( 'min read', 'awp-post-status-switcher' ),
			)
		);

		$this->add_control(
			'label_position',
			array(
				'label'   => __( 'Label Position', 'awp-post-status-switcher' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => array(
					'before' => __( 'Before Time', 'awp-post-status-switcher' ),
					'after'  => __( 'After Time', 'awp-post-status-switcher' ),
				),
				'default' => 'after',
			)
		);

		$this->add_control(
			'words_per_minute',
			array(
				'label'       => __( 'Reading Speed (WPM)', 'awp-post-status-switcher' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'min'         => 1,
				'default'     => 200,
				'description' => __( 'Words per minute. Default is 200.', 'awp-post-status-switcher' ),
			)
		);
	}

	public function render() {
		$post_id = get_the_ID();
		if ( ! $post_id ) {
			return;
		}
        
		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}

		// Check if feature is enabled globally
		$enabled = Awpposts_Feature_Registry::get_enabled_features();
		if ( ! in_array( 'reading_time', $enabled ) ) {
			return;
		}

		// Check if assigned to this specific post type
		$assigned  = awpposts_get_option( 'awpposts_assigned_features', array() );
		$post_type = get_post_type( $post_id );

		if ( ! isset( $assigned['reading_time'] ) || ! in_array( $post_type, (array) $assigned['reading_time'], true ) ) {
			return;
		}

		// Apply Settings
		$settings = $this->get_settings_for_display();
		$label    = isset( $settings['custom_label'] ) ? $settings['custom_label'] : 'min read';
		$position = isset( $settings['label_position'] ) ? $settings['label_position'] : 'after';
		$wpm      = isset( $settings['words_per_minute'] ) && ! empty( $settings['words_per_minute'] ) ? absint( $settings['words_per_minute'] ) : 200;

		// Fetch cached word count (Fallback to 0 if not migrated yet)
		$word_count_meta = get_post_meta( $post_id, '_awpposts_word_count', true );
		if ( $word_count_meta === '' ) {
			// Fallback if migration hasn't processed this post yet
			// We assign a safe default to avoid any heavy regex on the frontend.
			$word_count = 200; 
		} else {
			$word_count = (int) $word_count_meta;
		}
		
		// Reading speed calculation using customized words per minute
		$reading_time_minutes = ceil( $word_count / $wpm );
		if ( $reading_time_minutes < 1 ) {
			$reading_time_minutes = 1;
		}

		if ( 'before' === $position ) {
			echo esc_html( trim( $label . ' ' . $reading_time_minutes ) );
		} else {
			echo esc_html( trim( $reading_time_minutes . ' ' . $label ) );
		}
	}
}

