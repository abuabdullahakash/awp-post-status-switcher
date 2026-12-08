<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Elementor_Tags_Integration {

	public function __construct() {
		add_action( 'elementor/dynamic_tags/register', array( $this, 'register_tags' ) );
		add_action( 'elementor/dynamic_tags/register', array( $this, 'register_group' ), 1 );
	}

	public function register_group( $dynamic_tags ) {
		$dynamic_tags->register_group( 'awpposts', array(
			'title' => __( 'Status Switcher', 'awp-post-status-switcher' ),
		) );
	}

	public function register_tags( $dynamic_tags ) {
		require_once Awpposts_PLUGIN_DIR . 'includes/tags/class-feature-badge-tag.php';
		require_once Awpposts_PLUGIN_DIR . 'includes/tags/class-event-expiration-badge-tag.php';
		require_once Awpposts_PLUGIN_DIR . 'includes/tags/class-status-date-tag.php';
		require_once Awpposts_PLUGIN_DIR . 'includes/tags/class-feature-condition-tag.php';
		require_once Awpposts_PLUGIN_DIR . 'includes/tags/class-post-count-tag.php';
		require_once Awpposts_PLUGIN_DIR . 'includes/tags/class-status-timer-tag.php';
		require_once Awpposts_PLUGIN_DIR . 'includes/tags/class-live-distance-tag.php';
		require_once Awpposts_PLUGIN_DIR . 'includes/tags/class-reading-time-tag.php';

		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();

		$dynamic_tags->register( new Awpposts_Feature_Badge_Tag() );
		$dynamic_tags->register( new Awpposts_Status_Date_Tag() );
		$dynamic_tags->register( new Awpposts_Feature_Condition_Tag() );
		$dynamic_tags->register( new Awpposts_Post_Count_Tag() );
		
		if ( in_array( 'event_expiration_logic', $enabled_features, true ) ) {
			$dynamic_tags->register( new Awpposts_Event_Expiration_Badge_Tag() );
		}
		
		if ( in_array( 'auto_state_transition', $enabled_features, true ) ) {
			$dynamic_tags->register( new Awpposts_Status_Timer_Tag() );
		}
		if ( in_array( 'radius_search', $enabled_features, true ) ) {
			$dynamic_tags->register( new Awpposts_Live_Distance_Tag() );
		}
		if ( in_array( 'reading_time', $enabled_features, true ) ) {
			$dynamic_tags->register( new Awpposts_Reading_Time_Tag() );
		}
	}
}

