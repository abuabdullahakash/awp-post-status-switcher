<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Taxonomy {

	public function __construct() {
		add_action( 'init', array( $this, 'register_status_taxonomy' ) );
	}

	public function register_status_taxonomy() {
		$active_post_types = Awpposts_Feature_Registry::get_active_post_types();
		if ( empty( $active_post_types ) ) {
			return;
		}

		$args = array(
			'label'                 => __( 'Status', 'awp-post-status-switcher' ),
			'public'                => false,
			'show_ui'               => false,
			'show_in_nav_menus'     => false,
			'show_admin_column'     => false,
			'hierarchical'          => true, // Hierarchical acts like categories
			'rewrite'               => false,
			'query_var'             => false,
			'show_in_rest'          => false,
		);

		register_taxonomy( 'awpposts_status', $active_post_types, $args );
	}


}

