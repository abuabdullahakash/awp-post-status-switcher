<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
	return;
}

class Awpposts_Location_Radius_Widget extends \Elementor\Widget_Base {

	public function get_name() {
		return 'awpposts_location_radius';
	}

	public function get_title() {
		return __( 'Geo-Location / Radius Search', 'awp-post-status-switcher' );
	}

	public function get_icon() {
		return 'eicon-map-pin';
	}

	public function get_categories() {
		return array( 'awpposts-widgets' );
	}

	/**
	 * Returns the script handles this widget depends on.
	 *
	 * Elementor enqueues these registered handles automatically when the widget is
	 * rendered, so the frontend toggle and geolocation logic is always available.
	 *
	 * @return string[]
	 */
	public function get_script_depends() {
		return array( 'awpposts-frontend-script' );
	}

	/**
	 * Returns the style handles this widget depends on.
	 *
	 * @return string[]
	 */
	public function get_style_depends() {
		return array( 'awpposts-frontend-style' );
	}

	protected function register_controls() {
		// Content Tab: Field & Autocomplete Settings
		$this->start_controls_section(
			'section_field_settings',
			array(
				'label' => __( 'Search Options', 'awp-post-status-switcher' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'autocomplete_provider',
			array(
				'label'   => __( 'Autocomplete Provider', 'awp-post-status-switcher' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'osm',
				'options' => array(
					'osm'      => __( 'OpenStreetMap (Free / No Key)', 'awp-post-status-switcher' ),
					'mapbox'   => __( 'Mapbox API', 'awp-post-status-switcher' ),
					'google'   => __( 'Google Maps API', 'awp-post-status-switcher' ),
					'disabled' => __( 'No Autocomplete (Locate Me Button Only)', 'awp-post-status-switcher' ),
				),
			)
		);

		$this->add_control(
			'mapbox_api_key',
			array(
				'label'       => __( 'Mapbox Access Token', 'awp-post-status-switcher' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'description' => __( 'Required for Mapbox autocomplete.', 'awp-post-status-switcher' ),
				'condition'   => array(
					'autocomplete_provider' => 'mapbox',
				),
			)
		);

		$this->add_control(
			'google_api_key',
			array(
				'label'       => __( 'Google Maps API Key', 'awp-post-status-switcher' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'description' => __( 'Required for Google Maps autocomplete.', 'awp-post-status-switcher' ),
				'condition'   => array(
					'autocomplete_provider' => 'google',
				),
			)
		);

		$this->add_control(
			'layout_style',
			array(
				'label'   => __( 'Layout Style', 'awp-post-status-switcher' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'block',
				'options' => array(
					'block' => __( 'Block (Input & Button separate)', 'awp-post-status-switcher' ),
					'inline' => __( 'Inline (Button inside Input)', 'awp-post-status-switcher' ),
				),
			)
		);

		$this->add_control(
			'ajax_listing_refresh',
			array(
				'label'        => __( 'AJAX Listing Refresh', 'awp-post-status-switcher' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'awp-post-status-switcher' ),
				'label_off'    => __( 'No', 'awp-post-status-switcher' ),
				'return_value' => 'yes',
				'default'      => '',
				'description'  => __( 'Refresh JetEngine listing grid via AJAX instead of reloading the page.', 'awp-post-status-switcher' ),
			)
		);

		$this->add_control(
			'target_listing_grid_id',
			array(
				'label'       => __( 'Target Listing Grid ID', 'awp-post-status-switcher' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'e.g. my-places', 'awp-post-status-switcher' ),
				'description' => __( 'Enter the CSS ID (without #) of the Listing Grid you want to control. This ensures this widget only overrides the specific listing grid.', 'awp-post-status-switcher' ),
			)
		);

		$this->add_control(
			'input_placeholder',
			array(
				'label'       => __( 'Input Placeholder', 'awp-post-status-switcher' ),
				'type'       => \Elementor\Controls_Manager::TEXT,
				'default'     => __( 'Enter street address, city, or zip code...', 'awp-post-status-switcher' ),
				'placeholder' => __( 'Search location...', 'awp-post-status-switcher' ),
				'condition'   => array(
					'autocomplete_provider!' => 'disabled',
				),
			)
		);

		$this->add_control(
			'address_field_icon',
			array(
				'label' => __( 'Address Field Icon', 'awp-post-status-switcher' ),
				'type' => \Elementor\Controls_Manager::ICONS,
				'default' => array(
					'value' => 'fas fa-map-marker-alt',
					'library' => 'fa-solid',
				),
				'condition' => array(
					'autocomplete_provider!' => 'disabled',
				),
			)
		);

		$this->add_control(
			'address_field_icon_pos',
			array(
				'label'   => __( 'Icon Position', 'awp-post-status-switcher' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'left',
				'options' => array(
					'left'  => __( 'Before Text (Left)', 'awp-post-status-switcher' ),
					'right' => __( 'After Text (Right)', 'awp-post-status-switcher' ),
				),
				'condition' => array(
					'autocomplete_provider!' => 'disabled',
				),
			)
		);

		$this->end_controls_section();

		// Content Tab: Locate Button Settings
		$this->start_controls_section(
			'section_button_settings',
			array(
				'label' => __( 'Locate Button Settings', 'awp-post-status-switcher' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_locate_btn',
			array(
				'label'        => __( 'Show Locate Button', 'awp-post-status-switcher' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => __( 'Show', 'awp-post-status-switcher' ),
				'label_off'    => __( 'Hide', 'awp-post-status-switcher' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'btn_label_normal',
			array(
				'label'     => __( 'Normal Label', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => __( 'Find Near Me', 'awp-post-status-switcher' ),
				'condition' => array(
					'show_locate_btn' => 'yes',
				),
			)
		);

		$this->add_control(
			'btn_label_active',
			array(
				'label'     => __( 'Active/Reset Label', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => __( 'Location Active (Click to Reset)', 'awp-post-status-switcher' ),
				'condition' => array(
					'show_locate_btn' => 'yes',
				),
			)
		);

		$this->add_control(
			'btn_label_loading',
			array(
				'label'     => __( 'Loading Label', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => __( 'Locating...', 'awp-post-status-switcher' ),
				'condition' => array(
					'show_locate_btn' => 'yes',
				),
			)
		);

		$this->add_control(
			'btn_icon',
			array(
				'label' => __( 'Button Icon', 'awp-post-status-switcher' ),
				'type' => \Elementor\Controls_Manager::ICONS,
				'default' => array(
					'value' => 'fas fa-map-marker-alt',
					'library' => 'fa-solid',
				),
				'condition' => array(
					'show_locate_btn' => 'yes',
				),
			)
		);

		$this->add_control(
			'err_location_denied',
			array(
				'label'     => __( 'Permission Denied Error Msg', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => __( 'Location permission denied. Please allow location access in your browser settings.', 'awp-post-status-switcher' ),
				'condition' => array(
					'show_locate_btn' => 'yes',
				),
			)
		);

		$this->add_control(
			'err_location_unavail',
			array(
				'label'     => __( 'Location Unavailable Msg', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => __( 'Unable to retrieve your location. Please check browser permissions.', 'awp-post-status-switcher' ),
				'condition' => array(
					'show_locate_btn' => 'yes',
				),
			)
		);

		$this->end_controls_section();

		// Content Tab: Slider Settings
		$this->start_controls_section(
			'section_slider_settings',
			array(
				'label' => __( 'Slider Settings', 'awp-post-status-switcher' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_radius_slider',
			array(
				'label'        => __( 'Show Radius Slider', 'awp-post-status-switcher' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => __( 'Show', 'awp-post-status-switcher' ),
				'label_off'    => __( 'Hide', 'awp-post-status-switcher' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'radius_ui_mode',
			array(
				'label'   => __( 'Radius Control Style', 'awp-post-status-switcher' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'both',
				'options' => array(
					'slider'  => __( 'Slider with Text Value', 'awp-post-status-switcher' ),
					'number'  => __( 'Number Input Field', 'awp-post-status-switcher' ),
					'both'    => __( 'Both Slider & Number Input', 'awp-post-status-switcher' ),
					'popover' => __( 'Popover (Airbnb Style)', 'awp-post-status-switcher' ),
				),
				'condition' => array( 'show_radius_slider' => 'yes' ),
			)
		);

		$this->add_control(
			'min_radius',
			array(
				'label'   => __( 'Min Search Radius', 'awp-post-status-switcher' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 1,
				'min'     => 1,
				'condition' => array( 'show_radius_slider' => 'yes' ),
			)
		);

		$this->add_control(
			'max_radius',
			array(
				'label'   => __( 'Max Search Radius', 'awp-post-status-switcher' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 100,
				'min'     => 5,
				'condition' => array( 'show_radius_slider' => 'yes' ),
			)
		);

		$this->add_control(
			'radius_step',
			array(
				'label'   => __( 'Radius Step (Interval)', 'awp-post-status-switcher' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 1,
				'min'     => 1,
				'condition' => array( 'show_radius_slider' => 'yes' ),
			)
		);

		$this->add_control(
			'scale_unit',
			array(
				'label'   => __( 'Distance Unit', 'awp-post-status-switcher' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'km',
				'options' => array(
					'km'    => __( 'Kilometers (KM)', 'awp-post-status-switcher' ),
					'miles' => __( 'Miles', 'awp-post-status-switcher' ),
				),
				'condition' => array( 'show_radius_slider' => 'yes' ),
			)
		);

		$this->end_controls_section();

		// STYLE TAB: Wrapper/Container Styles
		$this->start_controls_section(
			'section_container_style',
			array(
				'label' => __( 'Container / Wrapper', 'awp-post-status-switcher' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'container_direction',
			array(
				'label'   => __( 'Layout Direction', 'awp-post-status-switcher' ),
				'type'    => \Elementor\Controls_Manager::CHOOSE,
				'options' => array(
					'column' => array(
						'title' => __( 'Vertical', 'awp-post-status-switcher' ),
						'icon'  => 'eicon-arrow-down',
					),
					'row'    => array(
						'title' => __( 'Horizontal', 'awp-post-status-switcher' ),
						'icon'  => 'eicon-arrow-right',
					),
				),
				'default' => 'column',
				'selectors' => array(
					'{{WRAPPER}} .awpposts-widget-outer-container' => 'flex-direction: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'container_align',
			array(
				'label'     => __( 'Alignment', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start' => array(
						'title' => __( 'Left', 'awp-post-status-switcher' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center'     => array(
						'title' => __( 'Center', 'awp-post-status-switcher' ),
						'icon'  => 'eicon-text-align-center',
					),
					'flex-end'   => array(
						'title' => __( 'Right', 'awp-post-status-switcher' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'   => 'center',
				'selectors' => array(
					'{{WRAPPER}} .awpposts-widget-outer-container' => 'align-items: {{VALUE}}; justify-content: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'container_gap',
			array(
				'label'      => __( 'Gap Between Elements', 'awp-post-status-switcher' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'default' => array(
					'size' => 15,
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .awpposts-widget-outer-container' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'container_bg',
			array(
				'label'     => __( 'Background Color', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .awpposts-widget-outer-container' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'container_padding',
			array(
				'label'      => __( 'Padding', 'awp-post-status-switcher' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .awpposts-widget-outer-container' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'container_margin',
			array(
				'label'      => __( 'Margin', 'awp-post-status-switcher' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .awpposts-widget-outer-container' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'container_border',
				'selector' => '{{WRAPPER}} .awpposts-widget-outer-container',
			)
		);

		$this->add_responsive_control(
			'container_border_radius',
			array(
				'label'      => __( 'Border Radius', 'awp-post-status-switcher' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' , 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .awpposts-widget-outer-container' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'container_box_shadow',
				'selector' => '{{WRAPPER}} .awpposts-widget-outer-container',
			)
		);

		$this->end_controls_section();

		// STYLE TAB: Input Autocomplete Styles
		$this->start_controls_section(
			'section_input_style',
			array(
				'label'     => __( 'Input Field Settings', 'awp-post-status-switcher' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array(
					'autocomplete_provider!' => 'disabled',
				),
			)
		);

		$this->add_control(
			'input_placeholder_color',
			array(
				'label'     => __( 'Placeholder Color', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .awpposts-addr-input::placeholder' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'input_bg',
				'label'    => __( 'Background / Gradient', 'awp-post-status-switcher' ),
				'types'    => [ 'classic', 'gradient' ],
				'exclude'  => [ 'image' ],
				'selector' => '{{WRAPPER}} .awpposts-addr-input',
			)
		);

		$this->add_responsive_control(
			'input_width',
			array(
				'label'      => __( 'Width', 'awp-post-status-switcher' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range'      => array(
					'px' => array(
						'min' => 100,
						'max' => 600,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .awpposts-autocomplete-container' => 'width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'input_padding',
			array(
				'label'      => __( 'Padding', 'awp-post-status-switcher' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .awpposts-addr-input' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'input_typography',
				'selector' => '{{WRAPPER}} .awpposts-addr-input',
			)
		);

		// Input Hover/Focus Styles
		$this->start_controls_tabs( 'tabs_input_states' );

		$this->start_controls_tab( 'tab_input_normal', array( 'label' => __( 'Normal', 'awp-post-status-switcher' ) ) );

		$this->add_control(
			'input_border_color',
			array(
				'label'     => __( 'Border Color', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .awpposts-addr-input' => 'border-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab( 'tab_input_focus', array( 'label' => __( 'Focus', 'awp-post-status-switcher' ) ) );

		$this->add_control(
			'input_border_color_focus',
			array(
				'label'     => __( 'Border Color', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .awpposts-addr-input:focus' => 'border-color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'input_box_shadow_focus',
				'selector' => '{{WRAPPER}} .awpposts-addr-input:focus',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'input_bg_focus',
				'label'    => __( 'Background / Gradient', 'awp-post-status-switcher' ),
				'types'    => [ 'classic', 'gradient' ],
				'exclude'  => [ 'image' ],
				'selector' => '{{WRAPPER}} .awpposts-addr-input:focus',
			)
		);

		$this->add_control(
			'input_bg_focus_classic_reset',
			array(
				'type'      => \Elementor\Controls_Manager::HIDDEN,
				'default'   => 'reset',
				'selectors' => array(
					'{{WRAPPER}} .awpposts-addr-input:focus' => 'background-image: none;',
				),
				'condition' => array(
					'input_bg_focus_background' => array( 'classic' ),
				),
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_responsive_control(
			'input_border_radius',
			array(
				'label'      => __( 'Border Radius', 'awp-post-status-switcher' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .awpposts-addr-input' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'input_box_shadow',
				'selector' => '{{WRAPPER}} .awpposts-addr-input',
			)
		);

		$this->add_control(
			'heading_icon_style',
			array(
				'label' => __( 'Icons Style', 'awp-post-status-switcher' ),
				'type' => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'input_icon_color',
			array(
				'label'     => __( 'Search Icon Color', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .awpposts-addr-icon' => 'color: {{VALUE}};',
					'{{WRAPPER}} .awpposts-addr-icon svg' => 'fill: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'input_icon_size',
			array(
				'label'      => __( 'Search Icon Size', 'awp-post-status-switcher' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .awpposts-addr-icon i' => 'font-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .awpposts-addr-icon svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'input_icon_position_offset',
			array(
				'label'      => __( 'Icon Spacing (Left/Right Gap)', 'awp-post-status-switcher' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'default' => array(
					'size' => 14,
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .awpposts-addr-icon.awpposts-icon-left' => 'left: {{SIZE}}{{UNIT}}; right: auto;',
					'{{WRAPPER}} .awpposts-addr-icon.awpposts-icon-right' => 'right: {{SIZE}}{{UNIT}}; left: auto;',
					'{{WRAPPER}} .awpposts-addr-input.has-icon-left' => 'padding-left: calc({{SIZE}}{{UNIT}} + 22px);',
					'{{WRAPPER}} .awpposts-addr-input.has-icon-right' => 'padding-right: calc({{SIZE}}{{UNIT}} + 22px);',
				),
			)
		);

		$this->add_control(
			'clear_icon_color',
			array(
				'label'     => __( 'Clear Button Color', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .awpposts-clear-input-btn' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'clear_icon_hover_color',
			array(
				'label'     => __( 'Clear Hover Color', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .awpposts-clear-input-btn:hover' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();

		// STYLE TAB: Button Styles
		$this->start_controls_section(
			'section_button_style',
			array(
				'label'     => __( 'Locate Button Styles', 'awp-post-status-switcher' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_locate_btn' => 'yes',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'btn_typography',
				'selector' => '{{WRAPPER}} .awpposts-location-widget-btn',
			)
		);

		$this->start_controls_tabs( 'tabs_button_style' );

		// Normal Status
		$this->start_controls_tab(
			'tab_button_normal',
			array(
				'label' => __( 'Normal', 'awp-post-status-switcher' ),
			)
		);

		$this->add_control(
			'btn_bg',
			array(
				'label'     => __( 'Background Color', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#3b82f6',
				'selectors' => array(
					'{{WRAPPER}} .awpposts-location-widget-btn:not(.has-location)' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'btn_text_color',
			array(
				'label'     => __( 'Text Color', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .awpposts-location-widget-btn:not(.has-location)' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		// Hover Status
		$this->start_controls_tab(
			'tab_button_hover',
			array(
				'label' => __( 'Hover', 'awp-post-status-switcher' ),
			)
		);

		$this->add_control(
			'btn_bg_hover',
			array(
				'label'     => __( 'Background Color', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#2563eb',
				'selectors' => array(
					'{{WRAPPER}} .awpposts-location-widget-btn:not(.has-location):hover' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'btn_text_color_hover',
			array(
				'label'     => __( 'Text Color', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .awpposts-location-widget-btn:not(.has-location):hover' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'btn_hover_animation',
			array(
				'label' => __( 'Hover Animation', 'awp-post-status-switcher' ),
				'type' => \Elementor\Controls_Manager::HOVER_ANIMATION,
			)
		);

		$this->end_controls_tab();

		// Active Status
		$this->start_controls_tab(
			'tab_button_active',
			array(
				'label' => __( 'Active', 'awp-post-status-switcher' ),
			)
		);

		$this->add_control(
			'btn_bg_active',
			array(
				'label'     => __( 'Background Color', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#10b981',
				'selectors' => array(
					'{{WRAPPER}} .awpposts-location-widget-btn.has-location' => 'background-color: {{VALUE}} !important;',
				),
			)
		);

		$this->add_control(
			'btn_text_color_active',
			array(
				'label'     => __( 'Text Color', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .awpposts-location-widget-btn.has-location' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_control(
			'btn_icon_position',
			array(
				'label'   => __( 'Icon Position', 'awp-post-status-switcher' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'left',
				'options' => array(
					'left'  => __( 'Before Text', 'awp-post-status-switcher' ),
					'right' => __( 'After Text', 'awp-post-status-switcher' ),
				),
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'btn_icon_size',
			array(
				'label'      => __( 'Button Icon Size', 'awp-post-status-switcher' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .awpposts-btn-icon i' => 'font-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .awpposts-btn-icon svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
				'separator'  => 'before',
			)
		);

		$this->add_responsive_control(
			'btn_icon_spacing',
			array(
				'label'      => __( 'Icon Spacing (Gap)', 'awp-post-status-switcher' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .awpposts-btn-icon.awpposts-icon-left' => 'margin-right: {{SIZE}}{{UNIT}}; margin-left: 0;',
					'{{WRAPPER}} .awpposts-btn-icon.awpposts-icon-right' => 'margin-left: {{SIZE}}{{UNIT}}; margin-right: 0;',
				),
			)
		);

		$this->add_responsive_control(
			'btn_width',
			array(
				'label'      => __( 'Button Width', 'awp-post-status-switcher' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'selectors'  => array(
					'{{WRAPPER}} .awpposts-location-widget-btn' => 'width: {{SIZE}}{{UNIT}};',
				),
				'separator'  => 'before',
			)
		);

		$this->add_responsive_control(
			'btn_padding',
			array(
				'label'      => __( 'Padding', 'awp-post-status-switcher' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .awpposts-location-widget-btn' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
				'separator'  => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'btn_border',
				'selector' => '{{WRAPPER}} .awpposts-location-widget-btn',
			)
		);

		$this->add_responsive_control(
			'btn_border_radius',
			array(
				'label'      => __( 'Border Radius', 'awp-post-status-switcher' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .awpposts-location-widget-btn' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'btn_box_shadow',
				'selector' => '{{WRAPPER}} .awpposts-location-widget-btn',
			)
		);

		$this->end_controls_section();

		// STYLE TAB: Autocomplete Dropdown Styles
		$this->start_controls_section(
			'section_autocomplete_style',
			array(
				'label' => __( 'Autocomplete Dropdown', 'awp-post-status-switcher' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array(
					'autocomplete_provider!' => 'disabled',
				),
			)
		);

		$this->add_control(
			'dropdown_bg_color',
			array(
				'label'     => __( 'Background Color', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .awpposts-addr-results' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'dropdown_text_color',
			array(
				'label'     => __( 'Text Color', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#334155',
				'selectors' => array(
					'{{WRAPPER}} .awpposts-addr-item' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'dropdown_hover_bg',
			array(
				'label'     => __( 'Hover Background Color', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#f1f5f9',
				'selectors' => array(
					'{{WRAPPER}} .awpposts-addr-item:hover' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'dropdown_typography',
				'selector' => '{{WRAPPER}} .awpposts-addr-item',
			)
		);

		$this->add_responsive_control(
			'dropdown_padding',
			array(
				'label'      => __( 'Item Padding', 'awp-post-status-switcher' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .awpposts-addr-item' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
				'separator'  => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'dropdown_border',
				'selector' => '{{WRAPPER}} .awpposts-addr-results',
			)
		);

		$this->add_responsive_control(
			'dropdown_border_radius',
			array(
				'label'      => __( 'Border Radius', 'awp-post-status-switcher' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .awpposts-addr-results' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'dropdown_box_shadow',
				'selector' => '{{WRAPPER}} .awpposts-addr-results',
			)
		);

		$this->end_controls_section();

		// STYLE TAB: Slider Styles
		$this->start_controls_section(
			'section_slider_style',
			array(
				'label' => __( 'Slider Styles', 'awp-post-status-switcher' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'slider_accent_color',
			array(
				'label'     => __( 'Accent Color (Thumb & Active Progress)', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#3b82f6',
				'selectors' => array(
					'{{WRAPPER}} .awpposts-radius-slider' => 'accent-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'slider_track_color',
			array(
				'label'     => __( 'Slider Base/Background Color', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .awpposts-radius-slider' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'slider_track_height',
			array(
				'label'      => __( 'Vertical Padding (Height)', 'awp-post-status-switcher' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .awpposts-radius-slider' => 'height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'slider_label_color',
			array(
				'label'     => __( 'Slider Label Color', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#334155',
				'selectors' => array(
					'{{WRAPPER}} .awpposts-radius-label-row' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'slider_label_typography',
				'selector' => '{{WRAPPER}} .awpposts-radius-label-row',
			)
		);

		$this->add_responsive_control(
			'slider_width',
			array(
				'label'      => __( 'Slider Box Width', 'awp-post-status-switcher' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range'      => array(
					'px' => array(
						'min' => 100,
						'max' => 600,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .awpposts-radius-slider-wrap' => 'width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();

		$autocomplete_provider = $settings['autocomplete_provider'];
		$placeholder           = ! empty( $settings['input_placeholder'] ) ? $settings['input_placeholder'] : __( 'Search location...', 'awp-post-status-switcher' );
		
		$show_locate_btn       = $settings['show_locate_btn'];
		$btn_label_normal      = ! empty( $settings['btn_label_normal'] ) ? $settings['btn_label_normal'] : __( 'Find Near Me', 'awp-post-status-switcher' );
		$btn_label_active      = ! empty( $settings['btn_label_active'] ) ? $settings['btn_label_active'] : __( 'Location Active (Click to Reset)', 'awp-post-status-switcher' );
		$btn_label_loading     = ! empty( $settings['btn_label_loading'] ) ? $settings['btn_label_loading'] : __( 'Locating...', 'awp-post-status-switcher' );

		$min_radius            = ! empty( $settings['min_radius'] ) ? intval( $settings['min_radius'] ) : 1;
		$max_radius            = ! empty( $settings['max_radius'] ) ? intval( $settings['max_radius'] ) : 100;
		$radius_step           = ! empty( $settings['radius_step'] ) ? intval( $settings['radius_step'] ) : 1;
		$scale_unit            = ! empty( $settings['scale_unit'] ) ? $settings['scale_unit'] : 'km';

		$extra_settings        = awpposts_get_option( 'awpposts_feature_extra_settings', array() );
		$global_default_radius = isset( $extra_settings['radius_search']['default_radius'] ) ? floatval( $extra_settings['radius_search']['default_radius'] ) : 5;
		$clamped_default       = max( $min_radius, min( $max_radius, $global_default_radius ) );

		$has_location          = isset( $_COOKIE['awpposts_user_lat'] ) && isset( $_COOKIE['awpposts_user_lng'] );
		$current_radius        = isset( $_COOKIE['awpposts_user_radius'] ) ? floatval( wp_unslash( $_COOKIE['awpposts_user_radius'] ) ) : $clamped_default;
		$current_address       = isset( $_COOKIE['awpposts_user_address'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['awpposts_user_address'] ) ) : '';
		$ajax_refresh_attr     = ! empty( $settings['ajax_listing_refresh'] ) ? $settings['ajax_listing_refresh'] : '';
		$target_grid_attr      = ! empty( $settings['target_listing_grid_id'] ) ? $settings['target_listing_grid_id'] : '';

		$show_radius_slider    = isset( $settings['show_radius_slider'] ) ? $settings['show_radius_slider'] : 'yes';
		$radius_ui_mode        = isset( $settings['radius_ui_mode'] ) ? $settings['radius_ui_mode'] : 'both';
		$layout_style          = isset( $settings['layout_style'] ) ? $settings['layout_style'] : 'block';
		$mapbox_api_key        = isset( $settings['mapbox_api_key'] ) ? $settings['mapbox_api_key'] : '';
		$err_location_denied   = ! empty( $settings['err_location_denied'] ) ? $settings['err_location_denied'] : __( 'Location permission denied. Please allow location access in your browser settings.', 'awp-post-status-switcher' );
		$err_location_unavail  = ! empty( $settings['err_location_unavail'] ) ? $settings['err_location_unavail'] : __( 'Unable to retrieve your location. Please check browser permissions.', 'awp-post-status-switcher' );

		$btn_class = $has_location ? 'awpposts-location-widget-btn has-location' : 'awpposts-location-widget-btn';
		if ( ! empty( $settings['btn_hover_animation'] ) ) {
			$btn_class .= ' elementor-animation-' . $settings['btn_hover_animation'];
		}
		
		$btn_label = $has_location ? $btn_label_active : $btn_label_normal;
		
		$unique_id = 'awpposts_widget_' . $this->get_id();
		?>

		<div class="awpposts-widget-outer-container awpposts-layout-<?php echo esc_attr( $layout_style ); ?> font-sans text-center">
			
			<?php if ( 'inline' === $layout_style && 'disabled' !== $autocomplete_provider ) : ?>
			<div class="awpposts-autocomplete-container awpposts-inline-container">
				<?php if ( ! empty( $settings['address_field_icon']['value'] ) ) : 
					$icon_pos = ! empty( $settings['address_field_icon_pos'] ) ? $settings['address_field_icon_pos'] : 'left';
					$icon_class = 'awpposts-addr-icon awpposts-icon-' . $icon_pos;
				?>
					<span class="<?php echo esc_attr( $icon_class ); ?>" style="pointer-events: none;">
						<?php \Elementor\Icons_Manager::render_icon( $settings['address_field_icon'], [ 'aria-hidden' => 'true' ] ); ?>
					</span>
				<?php endif; ?>
				<input type="text" 
					   id="awpposts-addr-input-<?php echo esc_attr( $unique_id ); ?>" 
					   class="awpposts-addr-input <?php echo ! empty( $settings['address_field_icon']['value'] ) ? 'has-icon-' . esc_attr($icon_pos) : ''; ?>" 
					   placeholder="<?php echo esc_attr( $placeholder ); ?>" 
					   value="<?php echo esc_attr( $current_address ); ?>" 
					   data-ajax-refresh="<?php echo esc_attr( ! empty( $settings['ajax_listing_refresh'] ) ? $settings['ajax_listing_refresh'] : '' ); ?>"
					   data-target-grid="<?php echo esc_attr( ! empty( $settings['target_listing_grid_id'] ) ? $settings['target_listing_grid_id'] : '' ); ?>"
					   data-provider="<?php echo esc_attr( $autocomplete_provider ); ?>"
					   data-google-key="<?php echo esc_attr( ! empty( $settings['google_api_key'] ) ? $settings['google_api_key'] : '' ); ?>"
					   data-mapbox-key="<?php echo esc_attr( ! empty( $settings['mapbox_api_key'] ) ? $settings['mapbox_api_key'] : '' ); ?>"
					   data-scale-unit="<?php echo esc_attr( $scale_unit ); ?>"
					   data-err-no-suggestions="<?php echo esc_attr__( 'No location suggestions found', 'awp-post-status-switcher' ); ?>"
					   autocomplete="off" />
					   
				<button type="button" id="awpposts-clear-btn-<?php echo esc_attr( $unique_id ); ?>" class="awpposts-clear-input-btn" onclick="awpPssClearLocationField('<?php echo esc_attr( $unique_id ); ?>')" style="<?php echo empty( $current_address ) ? 'display: none;' : ''; ?>">&times;</button>
				
				<?php if ( 'yes' === $show_locate_btn ) : ?>
				<button type="button" 
						id="awpposts-loc-btn-<?php echo esc_attr( $unique_id ); ?>"
						class="awpposts-inline-loc-btn <?php echo esc_attr( $has_location ? 'has-location' : '' ); ?>" 
						title="<?php echo esc_attr( $btn_label_normal ); ?>"
						onclick="awpPssWidgetToggleLocation(this, '<?php echo esc_attr( $unique_id ); ?>')" 
						data-default-label="<?php echo esc_attr( $btn_label_normal ); ?>" 
						data-active-label="<?php echo esc_attr( $btn_label_active ); ?>"
						data-loading-label="<?php echo esc_attr( $btn_label_loading ); ?>"
						data-err-denied="<?php echo esc_attr( $err_location_denied ); ?>"
						data-err-unavail="<?php echo esc_attr( $err_location_unavail ); ?>"
						data-provider="<?php echo esc_attr( $autocomplete_provider ); ?>"
						data-google-key="<?php echo esc_attr( ! empty( $settings['google_api_key'] ) ? $settings['google_api_key'] : '' ); ?>"
						data-mapbox-key="<?php echo esc_attr( ! empty( $settings['mapbox_api_key'] ) ? $settings['mapbox_api_key'] : '' ); ?>"
						data-ajax-refresh="<?php echo esc_attr( $ajax_refresh_attr ); ?>"
						data-target-grid="<?php echo esc_attr( $target_grid_attr ); ?>"
						data-scale-unit="<?php echo esc_attr( $scale_unit ); ?>">
					<?php if ( ! empty( $settings['btn_icon']['value'] ) ) : ?>
						<?php \Elementor\Icons_Manager::render_icon( $settings['btn_icon'], [ 'aria-hidden' => 'true' ] ); ?>
					<?php else: ?>
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="3 11 22 2 13 21 11 13 3 11"></polygon></svg>
					<?php endif; ?>
				</button>
				<?php endif; ?>
				
				<div id="awpposts-addr-results-<?php echo esc_attr( $unique_id ); ?>" class="awpposts-addr-results hidden"></div>
			</div>
			
			<?php else : ?>
			
			<?php if ( 'disabled' !== $autocomplete_provider ) : ?>
			<div class="awpposts-autocomplete-container">
				<?php if ( ! empty( $settings['address_field_icon']['value'] ) ) : 
					$icon_pos = ! empty( $settings['address_field_icon_pos'] ) ? $settings['address_field_icon_pos'] : 'left';
					$icon_class = 'awpposts-addr-icon awpposts-icon-' . $icon_pos;
				?>
					<span class="<?php echo esc_attr( $icon_class ); ?>" style="pointer-events: none;">
						<?php \Elementor\Icons_Manager::render_icon( $settings['address_field_icon'], [ 'aria-hidden' => 'true' ] ); ?>
					</span>
				<?php endif; ?>
				<input type="text" 
					   id="awpposts-addr-input-<?php echo esc_attr( $unique_id ); ?>" 
					   class="awpposts-addr-input <?php echo ! empty( $settings['address_field_icon']['value'] ) ? 'has-icon-' . esc_attr($icon_pos) : ''; ?>" 
					   placeholder="<?php echo esc_attr( $placeholder ); ?>" 
					   value="<?php echo esc_attr( $current_address ); ?>" 
					   data-ajax-refresh="<?php echo esc_attr( ! empty( $settings['ajax_listing_refresh'] ) ? $settings['ajax_listing_refresh'] : '' ); ?>"
					   data-target-grid="<?php echo esc_attr( ! empty( $settings['target_listing_grid_id'] ) ? $settings['target_listing_grid_id'] : '' ); ?>"
					   data-provider="<?php echo esc_attr( $autocomplete_provider ); ?>"
					   data-google-key="<?php echo esc_attr( ! empty( $settings['google_api_key'] ) ? $settings['google_api_key'] : '' ); ?>"
					   data-mapbox-key="<?php echo esc_attr( ! empty( $settings['mapbox_api_key'] ) ? $settings['mapbox_api_key'] : '' ); ?>"
					   data-scale-unit="<?php echo esc_attr( $scale_unit ); ?>"
					   data-err-no-suggestions="<?php echo esc_attr__( 'No location suggestions found', 'awp-post-status-switcher' ); ?>"
					   autocomplete="off" />
				<button type="button" id="awpposts-clear-btn-<?php echo esc_attr( $unique_id ); ?>" class="awpposts-clear-input-btn" onclick="awpPssClearLocationField('<?php echo esc_attr( $unique_id ); ?>')" style="<?php echo empty( $current_address ) ? 'display: none;' : ''; ?>">&times;</button>
				<div id="awpposts-addr-results-<?php echo esc_attr( $unique_id ); ?>" class="awpposts-addr-results hidden"></div>
			</div>
			<?php endif; ?>

			<?php if ( 'yes' === $show_locate_btn ) : ?>
			<div>
				<button type="button" 
						id="awpposts-loc-btn-<?php echo esc_attr( $unique_id ); ?>"
						class="<?php echo esc_attr( $btn_class ); ?>" 
						onclick="awpPssWidgetToggleLocation(this, '<?php echo esc_attr( $unique_id ); ?>')" 
						data-default-label="<?php echo esc_attr( $btn_label_normal ); ?>" 
						data-active-label="<?php echo esc_attr( $btn_label_active ); ?>"
						data-loading-label="<?php echo esc_attr( $btn_label_loading ); ?>"
						data-err-denied="<?php echo esc_attr( $err_location_denied ); ?>"
						data-err-unavail="<?php echo esc_attr( $err_location_unavail ); ?>"
						data-provider="<?php echo esc_attr( $autocomplete_provider ); ?>"
						data-google-key="<?php echo esc_attr( ! empty( $settings['google_api_key'] ) ? $settings['google_api_key'] : '' ); ?>"
						data-mapbox-key="<?php echo esc_attr( ! empty( $settings['mapbox_api_key'] ) ? $settings['mapbox_api_key'] : '' ); ?>"
						data-ajax-refresh="<?php echo esc_attr( ! empty( $settings['ajax_listing_refresh'] ) ? $settings['ajax_listing_refresh'] : '' ); ?>"
						data-target-grid="<?php echo esc_attr( ! empty( $settings['target_listing_grid_id'] ) ? $settings['target_listing_grid_id'] : '' ); ?>"
						data-scale-unit="<?php echo esc_attr( $scale_unit ); ?>">
					<?php if ( ! empty( $settings['btn_icon']['value'] ) && ( empty( $settings['btn_icon_position'] ) || 'left' === $settings['btn_icon_position'] ) ) : ?>
						<span class="awpposts-btn-icon awpposts-icon-left">
							<?php \Elementor\Icons_Manager::render_icon( $settings['btn_icon'], [ 'aria-hidden' => 'true' ] ); ?>
						</span>
					<?php endif; ?>
					<span class="awpposts-loc-btn-text"><?php echo esc_html( $btn_label ); ?></span>
					<?php if ( ! empty( $settings['btn_icon']['value'] ) && ! empty( $settings['btn_icon_position'] ) && 'right' === $settings['btn_icon_position'] ) : ?>
						<span class="awpposts-btn-icon awpposts-icon-right">
							<?php \Elementor\Icons_Manager::render_icon( $settings['btn_icon'], [ 'aria-hidden' => 'true' ] ); ?>
						</span>
					<?php endif; ?>
				</button>
			</div>
			<?php endif; ?>
			
			<?php endif; /* end layout check */ ?>

			<?php if ( 'yes' === $show_radius_slider ) : ?>
			<div class="awpposts-radius-slider-wrap" style="position: relative;">
				
				<?php if ( 'popover' === $radius_ui_mode ) : ?>
				<div class="awpposts-radius-popover-trigger" id="awpposts-radius-trigger-<?php echo esc_attr( $unique_id ); ?>" onclick="awpPssToggleRadiusPopover('<?php echo esc_attr( $unique_id ); ?>')">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right: 6px;"><circle cx="12" cy="12" r="10"></circle><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"></path><path d="M2 12h20"></path></svg>
					<span class="awpposts-slider-lbl-text"><?php echo esc_html__( 'Distance:', 'awp-post-status-switcher' ); ?></span>
					<span id="awpposts-radius-display-pop-<?php echo esc_attr( $unique_id ); ?>" class="awpposts-slider-lbl-val" style="font-weight: 600; margin-left: 4px;"><?php echo esc_html( $current_radius . ' ' . $scale_unit ); ?></span>
				</div>
				<div class="awpposts-radius-popover hidden" id="awpposts-radius-popover-content-<?php echo esc_attr( $unique_id ); ?>">
					<div class="awpposts-radius-label-row" style="margin-bottom: 12px; display: flex; justify-content: space-between; align-items: center;">
						<span style="font-size: 14px; font-weight: 500;"><?php echo esc_html__( 'Search within', 'awp-post-status-switcher' ); ?></span>
						<span id="awpposts-radius-display-<?php echo esc_attr( $unique_id ); ?>" class="awpposts-slider-lbl-val" style="font-weight: 700; color: #3b82f6;"><?php echo esc_html( $current_radius . ' ' . $scale_unit ); ?></span>
					</div>
					<div style="position: relative;" class="awpposts-slider-inner-wrap">
						<div id="awpposts-slider-tooltip-<?php echo esc_attr( $unique_id ); ?>" class="awpposts-slider-tooltip"><?php echo esc_html( $current_radius ); ?></div>
						<input type="range" 
							   id="awpposts-radius-slider-<?php echo esc_attr( $unique_id ); ?>" 
							   class="awpposts-radius-slider" 
							   min="<?php echo esc_attr( $min_radius ); ?>" 
							   max="<?php echo esc_attr( $max_radius ); ?>" 
							   step="<?php echo esc_attr( $radius_step ); ?>" 
							   value="<?php echo esc_attr( $current_radius ); ?>"
							   data-ajax-refresh="<?php echo esc_attr( $ajax_refresh_attr ); ?>"
							   data-target-grid="<?php echo esc_attr( $target_grid_attr ); ?>"
							   data-unit="<?php echo esc_attr( $scale_unit ); ?>" />
					</div>
				</div>
				<?php else : ?>
				
				<div class="awpposts-radius-label-row">
					<span class="awpposts-slider-lbl-text"><?php echo esc_html__( 'Search Distance', 'awp-post-status-switcher' ); ?></span>
					<div style="display:flex; align-items:center; gap:6px;">
						<?php if ( 'number' === $radius_ui_mode || 'both' === $radius_ui_mode ) : ?>
						<input type="number" 
							   id="awpposts-radius-number-<?php echo esc_attr( $unique_id ); ?>" 
							   class="awpposts-radius-number" 
							   min="<?php echo esc_attr( $min_radius ); ?>" 
							   max="<?php echo esc_attr( $max_radius ); ?>" 
							   step="<?php echo esc_attr( $radius_step ); ?>" 
							   value="<?php echo esc_attr( $current_radius ); ?>" 
							   data-ajax-refresh="<?php echo esc_attr( $ajax_refresh_attr ); ?>"
							   data-target-grid="<?php echo esc_attr( $target_grid_attr ); ?>"
							   style="width: 60px; padding: 2px 6px; border: 1px solid #cbd5e1; border-radius: 4px; text-align: center; font-size: 13px; color: #1e293b; background: #fff;" />
						<?php endif; ?>
						<?php if ( 'slider' === $radius_ui_mode || 'both' === $radius_ui_mode ) : ?>
						<span id="awpposts-radius-display-<?php echo esc_attr( $unique_id ); ?>" class="awpposts-slider-lbl-val"><?php echo esc_html( $current_radius . ' ' . $scale_unit ); ?></span>
						<?php endif; ?>
					</div>
				</div>
				<?php if ( 'slider' === $radius_ui_mode || 'both' === $radius_ui_mode ) : ?>
				<div style="position: relative;" class="awpposts-slider-inner-wrap">
					<div id="awpposts-slider-tooltip-<?php echo esc_attr( $unique_id ); ?>" class="awpposts-slider-tooltip"><?php echo esc_html( $current_radius ); ?></div>
					<input type="range" 
						   id="awpposts-radius-slider-<?php echo esc_attr( $unique_id ); ?>" 
						   class="awpposts-radius-slider" 
						   min="<?php echo esc_attr( $min_radius ); ?>" 
						   max="<?php echo esc_attr( $max_radius ); ?>" 
						   step="<?php echo esc_attr( $radius_step ); ?>" 
						   value="<?php echo esc_attr( $current_radius ); ?>"
						   data-ajax-refresh="<?php echo esc_attr( $ajax_refresh_attr ); ?>"
						   data-target-grid="<?php echo esc_attr( $target_grid_attr ); ?>"
						   data-unit="<?php echo esc_attr( $scale_unit ); ?>" />
				</div>
				<?php endif; ?>
				
				<?php endif; /* end popover check */ ?>
				
			</div>
			<?php endif; ?>
		</div>


		<?php
	}
}

