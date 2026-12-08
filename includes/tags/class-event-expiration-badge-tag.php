<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Event_Expiration_Badge_Tag extends \Elementor\Core\DynamicTags\Tag {

	public function get_name() {
		return 'awpposts-event-expiration-badge';
	}

	public function get_title() {
		return __( 'Event & Expiration Logic', 'awp-post-status-switcher' );
	}

	public function get_group() {
		return 'awpposts';
	}

	public function get_categories() {
		return array( \Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY );
	}

	protected function register_controls() {
		$this->add_control(
			'custom_state_label',
			array(
				'label'       => __( 'Custom Level', 'awp-post-status-switcher' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => __( 'Expiring Soon', 'awp-post-status-switcher' ),
				'placeholder' => __( 'E.g., Expiring Soon', 'awp-post-status-switcher' ),
				'description' => __( 'The text to show while the event is running.', 'awp-post-status-switcher' ),
			)
		);

		$this->add_control(
			'visibility_action',
			array(
				'label'       => __( 'Visibility Action', 'awp-post-status-switcher' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'options'     => array(
					''         => __( '-- Select Specific Override --', 'awp-post-status-switcher' ),
					'single'   => __( 'Single Post', 'awp-post-status-switcher' ),
					'taxonomy' => __( 'Category / Taxonomy', 'awp-post-status-switcher' ),
				),
				'default'     => '',
				'description' => __( 'Leave empty for All Posts (Default Fallback). Select Single or Category to only show this badge when a specific override rule is applied to the post.', 'awp-post-status-switcher' ),
				'label_block' => true,
			)
		);

		$this->add_control(
			'after_action_text',
			array(
				'label'       => __( 'After Action Text', 'awp-post-status-switcher' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => __( 'Expired', 'awp-post-status-switcher' ),
				'placeholder' => __( 'E.g., Expired', 'awp-post-status-switcher' ),
				'description' => __( 'Text to show when the time is up.', 'awp-post-status-switcher' ),
			)
		);

		$this->add_control(
			'hide_during_active',
			array(
				'label'        => __( 'Show Only After Action', 'awp-post-status-switcher' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'awp-post-status-switcher' ),
				'label_off'    => __( 'No', 'awp-post-status-switcher' ),
				'return_value' => 'yes',
				'default'      => '',
				'description'  => __( 'WARNING: If enabled, this badge will be completely hidden while the event is running. It will only appear after the action time has expired.', 'awp-post-status-switcher' ),
			)
		);
	}

	public function render() {
		// Ensure frontend assets are loaded
		wp_enqueue_style( 'awpposts-frontend-style' );
		wp_enqueue_script( 'awpposts-frontend-script' );

		$post_id = get_the_ID();
		if ( ! $post_id ) {
			return;
		}

		// Use the central logic resolver
		$rule = Awpposts_Events_Rule_Resolver::get_rule_for_post( $post_id );
		
		$settings = $this->get_settings_for_display();
		$visibility = isset( $settings['visibility_action'] ) ? $settings['visibility_action'] : '';

		// Visibility Checks
		$is_single = 'post' === $rule['source'];
		$is_taxonomy = strpos( $rule['source'], 'taxonomy_' ) === 0;

		if ( 'single' === $visibility && ! $is_single ) {
			return; // Post doesn't have a single override
		}
		if ( 'taxonomy' === $visibility && ! $is_taxonomy ) {
			return; // Post doesn't have a taxonomy override
		}

		$visibility_class = empty( $visibility ) ? 'global' : $visibility;
		
		$custom_state_label = ! empty( $settings['custom_state_label'] ) ? $settings['custom_state_label'] : '';
		$after_text = ! empty( $settings['after_action_text'] ) ? $settings['after_action_text'] : __( 'Expired', 'awp-post-status-switcher' );
		$hide_active = isset( $settings['hide_during_active'] ) && 'yes' === $settings['hide_during_active'] ? 'yes' : 'no';
		
		$classes = array(
			'awpposts-event-badge',
			'awpposts-event-badge-' . $visibility_class
		);

		$style = '';
		if ( 'yes' === $hide_active ) {
			$classes[] = 'awpposts-hide-active';
			$style = 'display:none;';
		}

		$class_string = implode( ' ', array_map( 'esc_attr', $classes ) );

		echo sprintf(
			'<span class="%s" style="%s" data-postid="%d" data-after-text="%s" data-hide-active="%s">%s</span>',
			$class_string,
			esc_attr( $style ),
			esc_attr( $post_id ),
			esc_attr( $after_text ),
			esc_attr( $hide_active ),
			esc_html( $custom_state_label )
		);
	}
}
