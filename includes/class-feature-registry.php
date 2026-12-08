<?php
/**
 * Feature Registry for AWP Post Status Switcher
 * A centralized registry to manage scaling to 1000+ features.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Feature_Registry {

	/**
	 * Get all action function categories
	 */
	public static function get_action_categories() {
		return apply_filters( 'awpposts_action_categories', array(
			'status_toggle'     => __( 'Status Toggles', 'awp-post-status-switcher' ),
			'badge_display'     => __( 'Badges & Display', 'awp-post-status-switcher' ),
			'sorting_filtering' => __( 'Sorting & Filtering', 'awp-post-status-switcher' ),
			'automation_time'   => __( 'Automation & Time', 'awp-post-status-switcher' ),
			'access_control'    => __( 'Access Control', 'awp-post-status-switcher' ),
			'geo_search'        => __( 'Geo & Search', 'awp-post-status-switcher' ),
			'admin_ui'          => __( 'Admin & UI', 'awp-post-status-switcher' ),
		) );
	}

	/**
	 * Get all categories
	 */
	public static function get_categories() {
		return apply_filters( 'awpposts_feature_categories', array(
			'custom'      => __( 'Custom Features', 'awp-post-status-switcher' ),
			'general'     => __( 'General Features', 'awp-post-status-switcher' ),
			'woocommerce' => __( 'E-commerce Features', 'awp-post-status-switcher' ),
			'realestate'  => __( 'Real Estate Features', 'awp-post-status-switcher' ),
			'jobs'        => __( 'Job Portal Features', 'awp-post-status-switcher' ),
			'automotive'  => __( 'Automotive Features', 'awp-post-status-switcher' ),
			'restaurant'  => __( 'Restaurant Features', 'awp-post-status-switcher' ),
			'directory'   => __( 'Directory Features', 'awp-post-status-switcher' ),
			'events'      => __( 'Event Features', 'awp-post-status-switcher' ),
			'education'   => __( 'Education Features', 'awp-post-status-switcher' ),
		) );
	}

	/**
	 * Get all features
	 */
	public static function get_features() {
		$hardcoded_features = array(
			// General
			'smart_related_posts' => array(
				'icon'     => 'dashicons-networking',
				'desc'     => __('Advanced related listings based on dynamic meta values (e.g. price range) and shared terms.', 'awp-post-status-switcher' ),
				'category' => 'general',
				'label'    => __( 'Smart Related Posts', 'awp-post-status-switcher' ),
				'short'    => __( 'Smart Related', 'awp-post-status-switcher' ),
				'elementor'=> __( 'General: Smart Related Posts Filter', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'supports' => array( 'filter' ),
			),
			'trending_posts' => array(
				'icon'     => 'dashicons-chart-line',
				'desc'     => __('Dynamic time-decay sorting to show trending posts (e.g., most popular in the last 7 days).', 'awp-post-status-switcher' ),
				'category' => 'general',
				'label'    => __( 'Dynamic Time-decay Sorting (Trending)', 'awp-post-status-switcher' ),
				'short'    => __( 'Trending', 'awp-post-status-switcher' ),
				'elementor'=> __( 'General: Trending Sorting', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'supports' => array( 'filter' ),
				'extra_settings' => array(
					'trending_source' => array(
						'label'       => __('How do you want to track popularity?', 'awp-post-status-switcher'),
						'description' => __('Select the tracking source for your trending sorting.', 'awp-post-status-switcher'),
						'type'        => 'select',
						'options'     => array(
							'auto'    => __('Recommended (Automatic)', 'awp-post-status-switcher'),
							'builtin' => __('Use AWP Built-in Counter', 'awp-post-status-switcher'),
							'custom'  => __('Use Existing View Counter Plugin', 'awp-post-status-switcher'),
						),
						'default'     => 'auto',
					),
					'auto_helper' => array(
						'label'       => __('Detection Status', 'awp-post-status-switcher'),
						'description' => __('Auto-detect will try to find existing post view keys. No extra queries or scripts will be loaded on the frontend.', 'awp-post-status-switcher'),
						'type'        => 'readonly',
						'default'     => __('Active: Waiting for query runtime...', 'awp-post-status-switcher'),
					),
					'custom_meta_key' => array(
						'label'       => __('Custom Meta Key', 'awp-post-status-switcher'),
						'description' => __('Enter the exact meta key used by your external counter plugin (e.g. post_views_count).', 'awp-post-status-switcher'),
						'type'        => 'text',
						'default'     => '',
					),
					'builtin_exclude_roles' => array(
						'label'       => __('Exclude Roles', 'awp-post-status-switcher'),
						'description' => __('Comma-separated list of user roles to ignore (e.g. administrator, editor) so internal views aren\'t counted.', 'awp-post-status-switcher'),
						'type'        => 'text',
						'default'     => 'administrator,editor',
					),
					'builtin_count_strategy' => array(
						'label'       => __('Tracking Strategy', 'awp-post-status-switcher'),
						'description' => __('Unique IP is recommended to prevent spam. Every Page Reload will count all refreshes.', 'awp-post-status-switcher'),
						'type'        => 'select',
						'options'     => array(
							'unique_ip' => __('Unique IP (Recommended)', 'awp-post-status-switcher'),
							'reload'    => __('Every Page Reload', 'awp-post-status-switcher'),
						),
						'default'     => 'unique_ip',
					),
					'sync_strategy' => array(
						'label'       => __('Update Strategy', 'awp-post-status-switcher'),
						'description' => __('Choose how views are synced to the database. Real-time disables object caching and writes to DB immediately.', 'awp-post-status-switcher'),
						'type'        => 'select',
						'options'     => array(
							'batch'    => __('1-Hour Batch Sync (Recommended)', 'awp-post-status-switcher'),
							'realtime' => __('Real-time (Developer / Testing Mode)', 'awp-post-status-switcher'),
						),
						'default'     => 'batch',
					),
				),
			),
			'event_expiration_logic' => array(
				'icon'     => 'dashicons-calendar',
				'desc'     => __('Time-based logic to filter events starting within 48 hours or deals ending today.', 'awp-post-status-switcher' ),
				'category' => 'general',
				'label'    => __( 'Event & Expiration Logic', 'awp-post-status-switcher' ),
				'short'    => __( 'Event Expiration', 'awp-post-status-switcher' ),
				'elementor'=> __( 'General: Event/Expiration Logic', 'awp-post-status-switcher' ),
				'single'   => __( 'Event Logic', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'supports' => array( 'filter' ),
				'extra_settings' => array(
					'update_strategy' => array(
						'label'       => __('Update Strategy', 'awp-post-status-switcher'),
						'description' => __('Choose how the expiration dates are processed. Background Cron is highly recommended for performance.', 'awp-post-status-switcher'),
						'type'        => 'select',
						'options'     => array(
							'batch'    => __('Background Cron (Best for Medium/Large Sites)', 'awp-post-status-switcher'),
							'realtime' => __('Real-time Query (Best for Small Sites)', 'awp-post-status-switcher'),
						),
						'default'     => 'batch',
					),
					'event_meta_key' => array(
						'label'       => __('Event Start Date', 'awp-post-status-switcher'),
						'description' => __('Enter the exact meta key where the event start date is saved.', 'awp-post-status-switcher'),
						'type'        => 'text',
						'placeholder' => 'e.g. event_date',
						'default'     => 'event_date',
					),
					'expiry_meta_key' => array(
						'label'       => __('Event Expiry Date', 'awp-post-status-switcher'),
						'description' => __('Enter the exact meta key where the event expiration date is saved.', 'awp-post-status-switcher'),
						'type'        => 'text',
						'placeholder' => 'e.g. expiry_date',
						'default'     => 'expiry_date',
					),
				),
			),
			'auto_state_transition' => array(
				'icon'     => 'dashicons-clock',
				'desc'     => __('Set a time limit or expiration date on posts/products to automatically transition to a target status when the time passes.', 'awp-post-status-switcher' ),
				'category' => 'general',
				'label'    => __( 'Auto State Transition', 'awp-post-status-switcher' ),
				'short'    => __( 'Auto Transition', 'awp-post-status-switcher' ),
				'single'   => __( 'Auto State Transition', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Auto State Transition', 'awp-post-status-switcher' ),
				'behavior' => 'standalone', // Behavior standalone acts as a toggle but can be singled out
				'supports' => array( 'date_tag' ), 
			),
			'reading_time' => array(
				'icon'     => 'dashicons-book-alt',
				'desc'     => __('Calculates and displays the estimated reading time of a post based on its content length (~200 words/min). Available purely as an Elementor Dynamic Tag.', 'awp-post-status-switcher' ),
				'category' => 'general',
				'label'    => __( 'Post Reading Time', 'awp-post-status-switcher' ),
				'short'    => __( 'Reading Time', 'awp-post-status-switcher' ),
				'elementor'=> __( 'General: Reading Time', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'supports' => array( 'dynamic_tag_only' ),
			),
			'jet_cpt_drafting' => array(
				'icon'     => 'dashicons-hidden',
				'desc'     => __('Draft and disable JetEngine Custom Post Types directly from the WP Admin interface.', 'awp-post-status-switcher' ),
				'category' => 'general',
				'label'    => __( 'Draft JetEngine Post Types', 'awp-post-status-switcher' ),
				'short'    => __( 'Draft CPTs', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Draft JetEngine Post Types', 'awp-post-status-switcher' ),
				'behavior' => 'column_only',
				'supports' => array(),
				'hide_pt_selector' => true,
			),
			'taxonomy_columns' => array(
				'icon'     => 'dashicons-category',
				'desc'     => __('Show associated categories/taxonomies as a column in the Post List table.', 'awp-post-status-switcher' ),
				'category' => 'general',
				'label'    => __( 'Show Taxonomy Columns', 'awp-post-status-switcher' ),
				'short'    => __( 'Taxonomy Column', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Taxonomy Column', 'awp-post-status-switcher' ),
				'behavior' => 'toggle',
				'supports' => array(), // Not a badge or frontend toggle
			),
			'members_only' => array(
				'icon'     => 'dashicons-groups',
				'desc'     => __('Mark content as restricted to members.', 'awp-post-status-switcher' ),
				'category' => 'general',
				'label'    => __( 'Members Only', 'awp-post-status-switcher' ),
				'short'    => __( 'Members Only', 'awp-post-status-switcher' ),
				'elementor'=> __( 'General: Members Only', 'awp-post-status-switcher' ),
				'single'   => __('Members Only', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
			'soft_archived' => array(
				'icon'     => 'dashicons-archive',
				'desc'     => __('Hide content by archiving it without deletion.', 'awp-post-status-switcher' ),
				'category' => 'general',
				'label'    => __( 'Soft Archived', 'awp-post-status-switcher' ),
				'short'    => __( 'Archived', 'awp-post-status-switcher' ),
				'elementor'=> __( 'General: Soft Archived', 'awp-post-status-switcher' ),
				'on'       => __( 'Status: Archived', 'awp-post-status-switcher' ),
				'off'      => __('Status: Published', 'awp-post-status-switcher' ),
				'behavior' => 'toggle',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),

			// WooCommerce
			'wc_out_of_stock' => array(
				'icon'     => 'dashicons-cart',
				'desc'     => __('Adds an "Out of Stock" state to WooCommerce products. Use the frontend filter to hide out of stock items.', 'awp-post-status-switcher' ),
				'category' => 'woocommerce',
				'label'    => __( 'In Stock / Out of Stock', 'awp-post-status-switcher' ),
				'short'    => __( 'Out of Stock', 'awp-post-status-switcher' ),
				'elementor'=> __( 'WC: Out of Stock', 'awp-post-status-switcher' ),
				'on'       => __( 'Stock: Out of Stock', 'awp-post-status-switcher' ),
				'off'      => __('Stock: In Stock', 'awp-post-status-switcher' ),
				'behavior' => 'toggle',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
			'wc_flash_sale' => array(
				'icon'     => 'dashicons-megaphone',
				'desc'     => __('Highlight products currently on a flash sale. Apply the "Standalone Badge" to the product loop.', 'awp-post-status-switcher' ),
				'category' => 'woocommerce',
				'label'    => __( 'Flash Sale / Deal of the Day', 'awp-post-status-switcher' ),
				'short'    => __( 'Flash Sale', 'awp-post-status-switcher' ),
				'elementor'=> __( 'WC: Flash Sale', 'awp-post-status-switcher' ),
				'single'   => __('Flash Sale / Deal of the Day', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
			'pre_order' => array(
				'icon'     => 'dashicons-clock',
				'desc'     => __('Show a pre-order badge or toggle for products before release.', 'awp-post-status-switcher' ),
				'category' => 'woocommerce',
				'label'    => __( 'Pre-order Available', 'awp-post-status-switcher' ),
				'short'    => __( 'Pre-order', 'awp-post-status-switcher' ),
				'elementor'=> __( 'WC: Pre-order', 'awp-post-status-switcher' ),
				'on'       => __( 'Status: Pre-order', 'awp-post-status-switcher' ),
				'off'      => __('Status: Available', 'awp-post-status-switcher' ),
				'behavior' => 'toggle',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
			'bestseller' => array(
				'icon'     => 'dashicons-awards',
				'desc'     => __('Highlight best selling or trending products.', 'awp-post-status-switcher' ),
				'category' => 'woocommerce',
				'label'    => __( 'Bestseller / Trending', 'awp-post-status-switcher' ),
				'short'    => __( 'Bestseller', 'awp-post-status-switcher' ),
				'elementor'=> __( 'WC: Bestseller', 'awp-post-status-switcher' ),
				'single'   => __('Bestseller', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
			'clearance_sale' => array(
				'icon'     => 'dashicons-tag',
				'desc'     => __('Special dynamic toggle for stock clearance items.', 'awp-post-status-switcher' ),
				'category' => 'woocommerce',
				'label'    => __( 'Clearance Sale', 'awp-post-status-switcher' ),
				'short'    => __( 'Clearance', 'awp-post-status-switcher' ),
				'elementor'=> __( 'WC: Clearance Sale', 'awp-post-status-switcher' ),
				'on'       => __( 'Sale: Clearance', 'awp-post-status-switcher' ),
				'off'      => __('Sale: Normal', 'awp-post-status-switcher' ),
				'behavior' => 'toggle',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),

			// Real Estate
			're_sold' => array(
				'icon'     => 'dashicons-admin-home',
				'desc'     => __('Toggle property status between Available and Sold/Rented. Archiving stops inquiries.', 'awp-post-status-switcher' ),
				'category' => 'realestate',
				'label'    => __( 'Available vs Sold/Rented', 'awp-post-status-switcher' ),
				'short'    => __( 'Sold/Rented', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Real Estate: Sold/Rented', 'awp-post-status-switcher' ),
				'on'       => __( 'Status: Sold/Rented', 'awp-post-status-switcher' ),
				'off'      => __('Status: Available', 'awp-post-status-switcher' ),
				'behavior' => 'toggle',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
			're_featured' => array(
				'icon'     => 'dashicons-star-half',
				'desc'     => __('Promote specific properties to the top of results. Works best with the Featured toggle in Custom Post Types.', 'awp-post-status-switcher' ),
				'category' => 'realestate',
				'label'    => __( 'Featured Properties', 'awp-post-status-switcher' ),
				'short'    => __( 'Featured', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Real Estate: Featured', 'awp-post-status-switcher' ),
				'single'   => __('Featured Property', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
			'price_dropped' => array(
				'icon'     => 'dashicons-arrow-down-alt',
				'desc'     => __('Highlight properties when the price has dropped.', 'awp-post-status-switcher' ),
				'category' => 'realestate',
				'label'    => __( 'Price Dropped', 'awp-post-status-switcher' ),
				'short'    => __( 'Price Dropped', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Real Estate: Price Dropped', 'awp-post-status-switcher' ),
				'single'   => __('Price Dropped', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
			'open_house' => array(
				'icon'     => 'dashicons-visibility',
				'desc'     => __('Toggle property availability for an Open House.', 'awp-post-status-switcher' ),
				'category' => 'realestate',
				'label'    => __( 'Open House', 'awp-post-status-switcher' ),
				'short'    => __( 'Open House', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Real Estate: Open House', 'awp-post-status-switcher' ),
				'on'       => __( 'Status: Open House', 'awp-post-status-switcher' ),
				'off'      => __('Status: No Open House', 'awp-post-status-switcher' ),
				'behavior' => 'toggle',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
			'under_offer' => array(
				'icon'     => 'dashicons-money-alt',
				'desc'     => __('Mark properties as under offer before they are fully sold.', 'awp-post-status-switcher' ),
				'category' => 'realestate',
				'label'    => __( 'Under Offer', 'awp-post-status-switcher' ),
				'short'    => __( 'Under Offer', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Real Estate: Under Offer', 'awp-post-status-switcher' ),
				'on'       => __( 'Status: Under Offer', 'awp-post-status-switcher' ),
				'off'      => __('Status: Available', 'awp-post-status-switcher' ),
				'behavior' => 'toggle',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),

			// Jobs
			'applicant_count' => array(
				'icon'     => 'dashicons-groups',
				'desc'     => __('Display an Applicant Count column in the WP Admin Post List based on the "awpposts_applicant_count" post meta.', 'awp-post-status-switcher' ),
				'category' => 'jobs',
				'label'    => __( 'Applicant Count Column', 'awp-post-status-switcher' ),
				'short'    => __( 'Applicant Count', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Applicant Count Column', 'awp-post-status-switcher' ),
				'behavior' => 'column_only',
				'supports' => array(),
			),
			'closed' => array(
				'icon'     => 'dashicons-lock',
				'desc'     => __('Switch job listings from Open to Closed. Closed jobs can be hidden using Dynamic Visibility.', 'awp-post-status-switcher' ),
				'category' => 'jobs',
				'label'    => __( 'Open vs Closed Status', 'awp-post-status-switcher' ),
				'short'    => __( 'Closed', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Status: Closed', 'awp-post-status-switcher' ),
				'on'       => __( 'Status: Closed', 'awp-post-status-switcher' ),
				'off'      => __('Status: Open', 'awp-post-status-switcher' ),
				'behavior' => 'toggle',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
			'job_urgent' => array(
				'icon'     => 'dashicons-warning',
				'desc'     => __('Highlight urgent hiring needs. Useful for drawing attention in job board loops.', 'awp-post-status-switcher' ),
				'category' => 'jobs',
				'label'    => __( 'Urgent Hiring', 'awp-post-status-switcher' ),
				'short'    => __( 'Urgent', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Job: Urgent Hiring', 'awp-post-status-switcher' ),
				'single'   => __('Urgent Hiring', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
			'job_remote' => array(
				'icon'     => 'dashicons-admin-site-alt3',
				'desc'     => __('Indicate that a role is 100% remote. Can be used as an Elementor filter.', 'awp-post-status-switcher' ),
				'category' => 'jobs',
				'label'    => __( 'Remote Only', 'awp-post-status-switcher' ),
				'short'    => __( 'Remote', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Job: Remote Only', 'awp-post-status-switcher' ),
				'single'   => __('Remote Position Only', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
			'internship' => array(
				'icon'     => 'dashicons-welcome-learn-more',
				'desc'     => __('Highlight internship opportunities for filtering.', 'awp-post-status-switcher' ),
				'category' => 'jobs',
				'label'    => __( 'Internship Opportunity', 'awp-post-status-switcher' ),
				'short'    => __( 'Internship', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Job: Internship', 'awp-post-status-switcher' ),
				'single'   => __('Internship', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
			'hiring_paused' => array(
				'icon'     => 'dashicons-controls-pause',
				'desc'     => __('Temporarily pause hiring without fully closing the role.', 'awp-post-status-switcher' ),
				'category' => 'jobs',
				'label'    => __( 'Hiring Paused', 'awp-post-status-switcher' ),
				'short'    => __( 'Paused', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Job: Hiring Paused', 'awp-post-status-switcher' ),
				'on'       => __( 'Status: Paused', 'awp-post-status-switcher' ),
				'off'      => __('Status: Active', 'awp-post-status-switcher' ),
				'behavior' => 'toggle',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),

			// Directory
			'dir_verified' => array(
				'icon'     => 'dashicons-yes-alt',
				'desc'     => __('Add a verified blue tick to claimed and verified listings.', 'awp-post-status-switcher' ),
				'category' => 'directory',
				'label'    => __( 'Verified Profiles (Blue Tick)', 'awp-post-status-switcher' ),
				'short'    => __( 'Verified', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Directory: Verified Profile', 'awp-post-status-switcher' ),
				'single'   => __('Verified Profile (Blue Tick)', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
			'dir_claimed' => array(
				'icon'     => 'dashicons-id',
				'desc'     => __('Toggle to indicate the business owner has taken over the listing.', 'awp-post-status-switcher' ),
				'category' => 'directory',
				'label'    => __( 'Claimed vs Unclaimed', 'awp-post-status-switcher' ),
				'short'    => __( 'Claimed', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Directory: Claimed', 'awp-post-status-switcher' ),
				'on'       => __( 'Listing: Claimed', 'awp-post-status-switcher' ),
				'off'      => __('Listing: Unclaimed', 'awp-post-status-switcher' ),
				'behavior' => 'toggle',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
			'radius_search' => array(
				'icon'     => 'dashicons-location-alt',
				'badge'    => 'PRO',
				'desc'     => __('Enable Geo-Location radius search. Filters listings within a default radius using latitude/longitude meta.', 'awp-post-status-switcher' ),
				'category' => 'directory',
				'label'    => __( 'Geo-Location / Radius Search', 'awp-post-status-switcher' ),
				'short'    => __( 'Radius Search', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Enable Radius Search', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'extra_settings' => array(
					'default_radius' => array(
						'label'   => __('Default Radius (KM)', 'awp-post-status-switcher'),
						'type'    => 'number',
						'default' => 5,
					),
					'lat_meta_key' => array(
						'label'       => __('Latitude', 'awp-post-status-switcher'),
						'description' => __('The meta key where the latitude value is stored.', 'awp-post-status-switcher'),
						'type'        => 'text',
						'placeholder' => 'e.g. latitude',
						'default'     => 'latitude',
					),
					'lng_meta_key' => array(
						'label'       => __('Longitude', 'awp-post-status-switcher'),
						'description' => __('The meta key where the longitude value is stored.', 'awp-post-status-switcher'),
						'type'        => 'text',
						'placeholder' => 'e.g. longitude',
						'default'     => 'longitude',
					),
					'google_api_key' => array(
						'label'       => __('Google Maps API Key', 'awp-post-status-switcher'),
						'description' => __('Required only if using Google Maps as the autocomplete provider.', 'awp-post-status-switcher'),
						'type'        => 'text',
						'placeholder' => 'Enter API Key',
						'default'     => '',
					),
					'mapbox_api_key' => array(
						'label'   => __('Mapbox Access Token', 'awp-post-status-switcher'),
						'type'    => 'text',
						'default' => '',
					),
					'autocomplete_api' => array(
						'label'   => __('Autocomplete API Provider (osm/google/mapbox)', 'awp-post-status-switcher'),
						'type'    => 'text',
						'default' => 'osm',
					),
				),
				'supports' => array( 'filter' ),
			),

			// Events
			'event_upcoming' => array(
				'icon'     => 'dashicons-calendar-alt',
				'desc'     => __('Mark an event as upcoming. Ensure your event date query checks against today.', 'awp-post-status-switcher' ),
				'category' => 'events',
				'label'    => __( 'Upcoming Events', 'awp-post-status-switcher' ),
				'short'    => __( 'Upcoming', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Events: Upcoming', 'awp-post-status-switcher' ),
				'single'   => __('Upcoming Event', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
			'event_sold_out' => array(
				'icon'     => 'dashicons-tickets-alt',
				'desc'     => __('Indicate that no more tickets are available. Stops further registrations.', 'awp-post-status-switcher' ),
				'category' => 'events',
				'label'    => __( 'Sold Out', 'awp-post-status-switcher' ),
				'short'    => __( 'Sold Out', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Events: Sold Out', 'awp-post-status-switcher' ),
				'single'   => __('Sold Out', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),

			// Education
			'edu_enrollment' => array(
				'icon'     => 'dashicons-welcome-learn-more',
				'desc'     => __('Open or close new enrollments for a specific course or cohort.', 'awp-post-status-switcher' ),
				'category' => 'education',
				'label'    => __( 'Enrollment Open/Closed', 'awp-post-status-switcher' ),
				'short'    => __( 'Enrollment Closed', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Education: Enrollment Closed', 'awp-post-status-switcher' ),
				'on'       => __( 'Enrollment: Closed', 'awp-post-status-switcher' ),
				'off'      => __('Enrollment: Open', 'awp-post-status-switcher' ),
				'behavior' => 'toggle',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
			'edu_certificate' => array(
				'icon'     => 'dashicons-media-document',
				'desc'     => __('Indicate whether this course provides a valid certificate upon completion.', 'awp-post-status-switcher' ),
				'category' => 'education',
				'label'    => __( 'Certificate Included', 'awp-post-status-switcher' ),
				'short'    => __( 'Certificate Included', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Education: Includes Certificate', 'awp-post-status-switcher' ),
				'single'   => __('Certificate Included', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),

			// Automotive
			'certified_pre_owned' => array(
				'icon'     => 'dashicons-shield',
				'desc'     => __('Highlight verified and checked used cars.', 'awp-post-status-switcher' ),
				'category' => 'automotive',
				'label'    => __( 'Certified Pre-Owned', 'awp-post-status-switcher' ),
				'short'    => __( 'CPO', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Auto: Certified Pre-Owned', 'awp-post-status-switcher' ),
				'single'   => __('Certified Pre-Owned', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
			'reserved' => array(
				'icon'     => 'dashicons-lock',
				'desc'     => __('Mark a car as booked or reserved with an advance.', 'awp-post-status-switcher' ),
				'category' => 'automotive',
				'label'    => __( 'Reserved', 'awp-post-status-switcher' ),
				'short'    => __( 'Reserved', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Auto: Reserved', 'awp-post-status-switcher' ),
				'on'       => __( 'Status: Reserved', 'awp-post-status-switcher' ),
				'off'      => __('Status: Available', 'awp-post-status-switcher' ),
				'behavior' => 'toggle',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),

			// Restaurant
			'chefs_special' => array(
				'icon'     => 'dashicons-star-filled',
				'desc'     => __('Highlight signature or special dishes from the chef.', 'awp-post-status-switcher' ),
				'category' => 'restaurant',
				'label'    => __( 'Chef\'s Special', 'awp-post-status-switcher' ),
				'short'    => __( 'Chef\'s Special', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Food: Chef\'s Special', 'awp-post-status-switcher' ),
				'single'   => __('Chef\'s Special', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
			'vegan' => array(
				'icon'     => 'dashicons-carrot',
				'desc'     => __('Mark a food item as Vegan.', 'awp-post-status-switcher' ),
				'category' => 'restaurant',
				'label'    => __( 'Vegan Menu Item', 'awp-post-status-switcher' ),
				'short'    => __( 'Vegan', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Food: Vegan', 'awp-post-status-switcher' ),
				'single'   => __('Vegan', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
			'spicy' => array(
				'icon'     => 'dashicons-warning',
				'desc'     => __('Mark a food item as Spicy.', 'awp-post-status-switcher' ),
				'category' => 'restaurant',
				'label'    => __( 'Spicy Menu Item', 'awp-post-status-switcher' ),
				'short'    => __( 'Spicy', 'awp-post-status-switcher' ),
				'elementor'=> __( 'Food: Spicy', 'awp-post-status-switcher' ),
				'single'   => __('Spicy', 'awp-post-status-switcher' ),
				'behavior' => 'standalone',
				'supports' => array( 'badge', 'filter', 'visibility' ),
			),
		);
		
		$custom_features = awpposts_get_option( 'awpposts_custom_features', array() );
		if ( ! is_array( $custom_features ) ) {
			$custom_features = array();
		}
		
		$all_features = array_merge( $hardcoded_features, $custom_features );

		// Dynamically assign functional action categories for UI grouping
		$action_map = array(
			'smart_related_posts' => 'sorting_filtering',
			'trending_posts'       => 'sorting_filtering',
			'event_expiration_logic'=> 'automation_time',
			'auto_state_transition'=> 'automation_time',
			'jet_cpt_drafting'     => 'admin_ui',
			'taxonomy_columns'     => 'admin_ui',
			'members_only'         => 'access_control',
			'applicant_count'      => 'admin_ui',
			'radius_search'        => 'geo_search',
			'auto_unpublish_directory' => 'automation_time',
			'early_bird'           => 'automation_time',
			'upcoming_events'      => 'automation_time',
			'happy_hour'           => 'automation_time',
		);
		foreach ($all_features as $key => &$data) {
			if (isset($action_map[$key])) {
				$data['action'] = $action_map[$key];
			} elseif (isset($data['behavior'])) {
				if ('toggle' === $data['behavior']) {
					$data['action'] = 'status_toggle';
				} elseif ('column_only' === $data['behavior']) {
					$data['action'] = 'admin_ui';
				} else {
					$data['action'] = 'badge_display';
				}
			} else {
				$data['action'] = 'status_toggle';
			}
		}
		unset($data);

		return apply_filters( 'awpposts_features', $all_features );
	}

	public static function get_enabled_features() {
		return awpposts_get_option( 'awpposts_enabled_features', array() );
	}

	public static function get_active_post_types() {
		$assigned_features = awpposts_get_option( 'awpposts_assigned_features', array() );
		$enabled_features = self::get_enabled_features();
		$active = array();
		if ( is_array( $assigned_features ) ) {
			foreach ( $assigned_features as $feature_key => $post_types ) {
				if ( ! in_array( $feature_key, $enabled_features ) ) continue;
				if ( is_array( $post_types ) ) {
					$active = array_merge( $active, $post_types );
				}
			}
		}
		return array_unique( $active );
	}

	/**
	 * Get features belonging to a particular category.
	 */
	public static function get_features_by_category( $category_slug ) {
		$all = self::get_features();
		$filtered = array();
		foreach ( $all as $key => $data ) {
			if ( isset( $data['category'] ) && $data['category'] === $category_slug ) {
				$filtered[ $key ] = $data;
			}
		}
		return $filtered;
	}

	/**
	 * Get just the active features as options (parent level)
	 */
	public static function get_elementor_feature_group_options() {
		$options = array();
		$enabled_features = self::get_enabled_features();
		$all_features     = self::get_features();

		foreach ( $enabled_features as $key ) {
			if ( ! isset( $all_features[ $key ] ) ) {
				continue;
			}
			$data = $all_features[ $key ];
			$options[ $key ] = $data['label'];
		}

		return $options;
	}

	/**
	 * Get dropdown options for Elementor/Dynamic settings formatted properly.
	 * Legacy keys 'open' and 'closed' are appended here manually to preserve backwards compat.
	 */
	public static function get_elementor_options() {
		$options = array();
		$enabled_features = self::get_enabled_features();
		$all_features     = self::get_features();

		foreach ( $enabled_features as $key ) {
			if ( ! isset( $all_features[ $key ] ) ) {
				continue;
			}
			$data = $all_features[ $key ];

			// Exclude specific features from frontend UI dropdowns
			if ( in_array( $key, array( 'taxonomy_columns', 'applicant_count', 'radius_search', 'reading_time', 'auto_state_transition', 'jet_cpt_drafting' ), true ) ) {
				continue;
			}

			// For the legacy 'closed' status, the off state is 'open'
			if ( 'closed' === $key ) {
				$options['open']   = isset( $data['off'] ) ? $data['off'] : __( 'Status: Open', 'awp-post-status-switcher' );
				$options['closed'] = isset( $data['on'] ) ? $data['on'] : __( 'Status: Closed', 'awp-post-status-switcher' );
			} else {
				// Standalone or Toggle On state
				if ( isset( $data['on'] ) ) {
					$options[ $key ] = $data['on'];
				} elseif ( ! empty( $data['elementor'] ) ) {
					$options[ $key ] = $data['elementor'];
				}

				// Toggle Off state
				if ( 'toggle' === $data['behavior'] && isset( $data['off'] ) ) {
					$options[ $key . '_off' ] = $data['off'];
				}
			}
		}

		return $options;
	}

	/**
	 * Get short labels (used for tag output)
	 */
	public static function get_short_labels() {
		$labels = array();
		
		foreach ( self::get_features() as $key => $data ) {
			if ( ! empty( $data['short'] ) ) {
				$labels[ $key ] = $data['short'];
			}
			
			// If it's a toggle, we might want a short label for the OFF state.
			// Default to 'off' label if available, otherwise just use 'open' logic.
			if ( 'toggle' === $data['behavior'] && isset( $data['off'] ) ) {
				if ( 'closed' === $key ) {
					$labels['open'] = $data['off'];
				} else {
					$labels[ $key . '_off' ] = $data['off'];
				}
			}
		}
		return $labels;
	}
}

