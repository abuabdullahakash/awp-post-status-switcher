<?php
/**
 * Plugin Name: AWP Post Status Switcher
 * Description: Control advanced status/badges, and build custom workflows for dynamic listings.
 * Version: 1.0.8
 * Author: Abu Abdullah Akash
 * Author URI: https://www.linkedin.com/in/akash-wpexpert
 * Text Domain: awp-post-status-switcher
 * Requires at least: 5.8
 * Tested up to: 7.0
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}


/**
 * Backward compatibility function for reading settings.
 * Checks for the new key first, then falls back to the old key.
 */
function awpposts_get_option( $option, $default = false ) {
	return get_option( $option, $default );
}

/**
 * Backward compatibility function for reading post metadata.
 * Checks for the new key first, then falls back to the old key.
 */
function awpposts_get_post_meta( $post_id, $key, $single = false ) {
	if ( empty( $post_id ) || empty( $key ) ) {
		return $single ? '' : array();
	}
	return get_post_meta( $post_id, $key, $single );
}

define( 'Awpposts_VERSION', '1.0.8' );
define( 'Awpposts_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'Awpposts_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Include required files
require_once Awpposts_PLUGIN_DIR . 'includes/class-feature-registry.php';
require_once Awpposts_PLUGIN_DIR . 'includes/class-geohash.php';
require_once Awpposts_PLUGIN_DIR . 'includes/class-geo-database.php';
require_once Awpposts_PLUGIN_DIR . 'includes/class-geo-sync.php';
require_once Awpposts_PLUGIN_DIR . 'includes/class-geo-migration.php';
require_once Awpposts_PLUGIN_DIR . 'includes/class-geo-cache.php';
require_once Awpposts_PLUGIN_DIR . 'includes/class-cache-compat.php';
require_once Awpposts_PLUGIN_DIR . 'includes/class-settings.php';
require_once Awpposts_PLUGIN_DIR . 'includes/class-taxonomy.php';
require_once Awpposts_PLUGIN_DIR . 'includes/class-jet-cpt-drafting.php';
require_once Awpposts_PLUGIN_DIR . 'includes/class-list-table.php';
require_once Awpposts_PLUGIN_DIR . 'includes/class-ajax-handler.php';
require_once Awpposts_PLUGIN_DIR . 'includes/class-elementor-integration.php';
require_once Awpposts_PLUGIN_DIR . 'includes/class-elementor-dynamic-tags.php';
require_once Awpposts_PLUGIN_DIR . 'includes/class-frontend-shortcodes.php';
	require_once Awpposts_PLUGIN_DIR . 'includes/events/class-events-database.php';
	require_once Awpposts_PLUGIN_DIR . 'includes/events/class-events-sync.php';
	require_once Awpposts_PLUGIN_DIR . 'includes/events/class-frontend-injector.php';
	require_once Awpposts_PLUGIN_DIR . 'includes/events/class-events-rules-ui.php';
	require_once Awpposts_PLUGIN_DIR . 'includes/events/class-events-rule-resolver.php';
	require_once Awpposts_PLUGIN_DIR . 'includes/class-automation-manager.php';
	require_once Awpposts_PLUGIN_DIR . 'includes/class-view-tracker.php';
	
	// Reading Time Subsystem
	require_once Awpposts_PLUGIN_DIR . 'includes/class-reading-time-manager.php';
	require_once Awpposts_PLUGIN_DIR . 'includes/class-reading-time-migration.php';
	
	// Trending Subsystem
	require_once Awpposts_PLUGIN_DIR . 'includes/trending/class-trending-database.php';
	require_once Awpposts_PLUGIN_DIR . 'includes/trending/class-trending-tracker.php';
	require_once Awpposts_PLUGIN_DIR . 'includes/trending/class-trending-sync.php';
	require_once Awpposts_PLUGIN_DIR . 'includes/trending/class-trending-migration.php';
	require_once Awpposts_PLUGIN_DIR . 'includes/trending/class-trending-query.php';

	// Initialize the plugin
function awpposts_init() {
	new Awpposts_Settings();
	new Awpposts_Taxonomy();
	new Awpposts_List_Table();
	new Awpposts_Ajax_Handler();
	new Awpposts_Elementor_Integration();
	new Awpposts_Elementor_Tags_Integration();
	new Awpposts_Frontend_Shortcodes();
	Awpposts_Jet_CPT_Drafting::get_instance();
	new Awpposts_Events_Rules_UI();
	Awpposts_Frontend_Injector::init();
	Awpposts_Automation_Manager::init();
	Awpposts_Events_Sync::init();
	Awpposts_View_Tracker::init();
	
	// Initialize Reading Time
	Awpposts_Reading_Time_Manager::init();
	Awpposts_Reading_Time_Migration::init();
	
	// Initialize Trending Subsystem
	Awpposts_Trending_Tracker::init();
	Awpposts_Trending_Sync::init();
	Awpposts_Trending_Migration::init();
	Awpposts_Trending_Query::init();
	
	// Initialize Geo Sync Engine
	Awpposts_Geo_Sync::init();
	
	// Initialize Geo Migration Engine
	Awpposts_Geo_Migration::init();
	
	// Initialize Geo Cache Engine
	Awpposts_Geo_Cache::init();

	// Initialize Universal Cache Compatibility Layer
	Awpposts_Cache_Compat::init();
}
add_action( 'plugins_loaded', 'awpposts_init' );

// Activation Hook for custom tables and cron schedules
function awpposts_activate() {
	Awpposts_Geo_Database::init();
	Awpposts_Trending_Database::init();
	Awpposts_Events_Database::init();
	add_filter( 'cron_schedules', array( 'Awpposts_Automation_Manager', 'add_cron_interval' ) );
	Awpposts_Automation_Manager::schedule_cron();
}
register_activation_hook( __FILE__, 'awpposts_activate' );

// Deactivation Hook: clear scheduled cron jobs
register_deactivation_hook( __FILE__, 'awpposts_deactivate' );

function awpposts_deactivate() {
	$hooks = array(
		'awpposts_event_expiration_cron',
		'awpposts_auto_state_cron',
		'awpposts_trending_sync_cron',
		'awpposts_trending_decay_chunk',
		'awpposts_trending_migration_batch',
		'awpposts_reading_time_migration_batch',
	);

	foreach ( $hooks as $hook ) {
		wp_clear_scheduled_hook( $hook );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( $hook );
		}
	}
}

// Check for schema updates
add_action( 'admin_init', array( 'Awpposts_Geo_Database', 'check_upgrade' ) );
add_action( 'admin_init', array( 'Awpposts_Trending_Database', 'check_upgrade' ) );
add_action( 'admin_init', array( 'Awpposts_Events_Database', 'check_upgrade' ) );

// Enqueue Admin Scripts and Styles
function awpposts_enqueue_admin_assets( $hook_suffix ) {
	// Only load on edit.php (list tables)
	if ( 'edit.php' !== $hook_suffix ) {
		return;
	}

	$current_screen = get_current_screen();
	$active_post_types = Awpposts_Feature_Registry::get_active_post_types();

	// Only enqueue if we are on a list table of an active CPT
	if ( $current_screen && in_array( $current_screen->post_type, $active_post_types, true ) ) {
		$admin_css_ver = file_exists( Awpposts_PLUGIN_DIR . 'assets/css/admin-script.css' ) ? filemtime( Awpposts_PLUGIN_DIR . 'assets/css/admin-script.css' ) : Awpposts_VERSION;
		wp_enqueue_style( 
			'awpposts-admin-style', 
			Awpposts_PLUGIN_URL . 'assets/css/admin-script.css', 
			array(), 
			$admin_css_ver 
		);

		$admin_js_ver = file_exists( Awpposts_PLUGIN_DIR . 'assets/js/admin-script.js' ) ? filemtime( Awpposts_PLUGIN_DIR . 'assets/js/admin-script.js' ) : Awpposts_VERSION;
		wp_enqueue_script( 
			'awpposts-admin-script', 
			Awpposts_PLUGIN_URL . 'assets/js/admin-script.js', 
			array( 'jquery' ), 
			$admin_js_ver, 
			true 
		);

		wp_localize_script( 'awpposts-admin-script', 'awpposts_ajax', array(
			'ajax_url' => admin_url( 'admin-ajax.php' )
		));
	}
}
add_action( 'admin_enqueue_scripts', 'awpposts_enqueue_admin_assets' );

function awpposts_enqueue_frontend_assets() {
	/*
	 * Register scripts and styles globally so that:
	 *   - Elementor widgets can declare them via get_script_depends() / get_style_depends().
	 *   - Shortcode renderers can call wp_enqueue_* at render time.
	 *   - wp_localize_script() data is attached once and travels with the handle.
	 */
	$frontend_css_ver = file_exists( Awpposts_PLUGIN_DIR . 'assets/css/frontend.css' ) ? filemtime( Awpposts_PLUGIN_DIR . 'assets/css/frontend.css' ) : Awpposts_VERSION;
	wp_register_style(
		'awpposts-frontend-style',
		Awpposts_PLUGIN_URL . 'assets/css/frontend.css',
		array(),
		$frontend_css_ver
	);

	$frontend_js_ver = file_exists( Awpposts_PLUGIN_DIR . 'assets/js/frontend.js' ) ? filemtime( Awpposts_PLUGIN_DIR . 'assets/js/frontend.js' ) : Awpposts_VERSION;
	wp_register_script(
		'awpposts-frontend-script',
		Awpposts_PLUGIN_URL . 'assets/js/frontend.js',
		array( 'jquery' ),
		$frontend_js_ver,
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);

	// Attach AJAX data once; it is included whenever the script handle is output.
	wp_localize_script( 'awpposts-frontend-script', 'awpposts_frontend_ajax', array(
		'ajax_url' => admin_url( 'admin-ajax.php' ),
		'nonce'    => wp_create_nonce( 'awpposts_frontend_nonce' ),
	) );

	$active_post_types = Awpposts_Feature_Registry::get_active_post_types();

	/*
	 * Automatically enqueue on pages that display active-post-type content.
	 * Shortcodes and Elementor widgets handle their own enqueue at render time,
	 * so this covers archive and singular list-table pages.
	 */
	$should_enqueue = ! empty( $active_post_types ) && ( is_singular( $active_post_types ) || is_post_type_archive( $active_post_types ) );

	// Also enqueue when the current post's content contains a plugin shortcode.
	if ( ! $should_enqueue ) {
		global $post;
		if ( $post instanceof WP_Post ) {
			$should_enqueue = has_shortcode( $post->post_content, 'awpposts_toggle_button' )
			               || has_shortcode( $post->post_content, 'awpposts_radius_filter' );
		}
	}

	/**
	 * Filters whether AWP PSS frontend assets should be enqueued on the current page.
	 *
	 * Use this filter to force-load assets on Elementor pages or other contexts where
	 * plugin shortcodes / widgets are placed outside of the active post-type pages.
	 *
	 * @since 1.0.6
	 * @param bool $should_enqueue Whether to enqueue frontend assets on the current page.
	 */
	if ( apply_filters( 'awpposts_load_frontend_assets', $should_enqueue ) ) {
		wp_enqueue_style( 'awpposts-frontend-style' );
		wp_enqueue_script( 'awpposts-frontend-script' );
	}
}
add_action( 'wp_enqueue_scripts', 'awpposts_enqueue_frontend_assets' );
