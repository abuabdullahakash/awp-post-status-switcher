<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Settings {

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_settings_assets' ) );
		add_action( 'wp_ajax_awpposts_get_listings', array( $this, 'ajax_get_listings' ) );
		add_action( 'wp_ajax_awpposts_add_custom_feature', array( $this, 'ajax_add_custom_feature' ) );
		add_action( 'wp_ajax_awpposts_delete_custom_feature', array( $this, 'ajax_delete_custom_feature' ) );

		/*
		 * Keep awpposts_selected_listings in sync whenever awpposts_feature_listings is
		 * persisted.  Doing this on the option hooks (rather than inside the sanitize
		 * callback) is the correct WordPress pattern: sanitize callbacks must be
		 * side-effect-free and only return the cleaned value.
		 */
		add_action( 'update_option_awpposts_feature_listings', array( $this, 'sync_feature_listings_on_save' ), 10, 2 );
		add_action( 'add_option_awpposts_feature_listings', array( $this, 'sync_feature_listings_on_add' ), 10, 2 );
	}

	public function add_settings_page() {
		// Adds a top-level menu
		add_menu_page(
			__( 'Status Switcher', 'awp-post-status-switcher' ),
			__( 'Status Switcher', 'awp-post-status-switcher' ),
			'manage_options',
			'awp-post-status-switcher',
			array( $this, 'render_settings_page' ),
			'dashicons-admin-generic', // Icon
			58 // Position
		);
	}

	/**
	 * Enqueue styles and scripts for the settings page.
	 *
	 * All JavaScript logic lives in assets/js/admin-settings.js.
	 * Data is passed via wp_localize_script bound to that file's handle,
	 * never to a WordPress core handle such as 'jquery'.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_settings_assets( $hook_suffix ) {
		if ( 'toplevel_page_awp-post-status-switcher' !== $hook_suffix ) {
			return;
		}

		// Stylesheet
		wp_enqueue_style(
			'awpposts-admin-settings',
			Awpposts_PLUGIN_URL . 'assets/css/admin-settings.css',
			array(),
			Awpposts_VERSION
		);

		// Dedicated settings-page script (replaces inline script on jQuery handle)
		wp_enqueue_script(
			'awpposts-admin-settings-script',
			Awpposts_PLUGIN_URL . 'assets/js/admin-settings.js',
			array( 'jquery' ),
			Awpposts_VERSION,
			true
		);

		// Localise data to OUR handle — never to the 'jquery' core handle.
		wp_localize_script(
			'awpposts-admin-settings-script',
			'awpposts_vars',
			array(
				'nonce'                  => wp_create_nonce( 'awpposts_ajax_nonce' ),
				'listings'               => $this->fetch_listings_for_localize(),
				'saved_feature_listings' => awpposts_get_option( 'awpposts_feature_listings', array() ),
				'geo_sync_nonce'         => wp_create_nonce( 'awpposts_geo_sync' ),
			)
		);

		wp_localize_script(
			'awpposts-admin-settings-script',
			'awpposts_events_data',
			$this->get_events_localize_data()
		);
	}

	/**
	 * Build localized state mapping and strings for the Event Rules Engine UI.
	 *
	 * @return array
	 */
	private function get_events_localize_data() {
		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		$all_features     = Awpposts_Feature_Registry::get_features();
		$states_map       = array();

		if ( is_array( $enabled_features ) ) {
			foreach ( $enabled_features as $key ) {
				if ( ! isset( $all_features[ $key ] ) ) {
					continue;
				}
				$data = $all_features[ $key ];
				if ( isset( $data['behavior'] ) && 'toggle' === $data['behavior'] ) {
					$states_map[ $key ] = array();
					if ( 'closed' === $key ) {
						$states_map[ $key ][] = array( 'value' => 'closed', 'label' => isset( $data['on'] ) ? $data['on'] : __( 'Status: Closed', 'awp-post-status-switcher' ) );
						$states_map[ $key ][] = array( 'value' => 'open', 'label' => isset( $data['off'] ) ? $data['off'] : __( 'Status: Open', 'awp-post-status-switcher' ) );
					} else {
						$states_map[ $key ][] = array( 'value' => $key, 'label' => isset( $data['on'] ) ? $data['on'] : $data['label'] );
						$states_map[ $key ][] = array( 'value' => $key . '_off', 'label' => isset( $data['off'] ) ? $data['off'] : $data['label'] . ' (Off)' );
					}
				}
			}
		}

		return array(
			'states_map' => $states_map,
			'i18n'       => array(
				'select_state'   => __( '-- Select State --', 'awp-post-status-switcher' ),
				'confirm_delete' => __( 'Are you sure you want to remove this specific target?', 'awp-post-status-switcher' ),
			),
		);
	}

	/**
	 * Fetch JetEngine listing data for the settings-page localization object.
	 *
	 * Separated from enqueue_settings_assets() so that the enqueue callback
	 * stays lean and the query logic is reusable and easily testable.
	 *
	 * @return array<int, array{id:int,title:string,post_type:string}>
	 */
	private function fetch_listings_for_localize() {
		$listings_query = new WP_Query(
			array(
				'post_type'              => 'jet-engine',
				'posts_per_page'         => -1, // Fetch all listings
				'post_status'            => 'publish',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'ignore_sticky_posts'    => true,
			)
		);

		$all_listings = array();

		if ( $listings_query->have_posts() ) {
			while ( $listings_query->have_posts() ) {
				$listings_query->the_post();
				$post_id = get_the_ID();

				$elementor_settings = get_post_meta( $post_id, '_elementor_page_settings', true );
				$listing_post_type  = '';

				if ( is_array( $elementor_settings ) ) {
					$listing_post_type = isset( $elementor_settings['listing_post_type'] ) ? $elementor_settings['listing_post_type'] : '';
				}

				if ( empty( $listing_post_type ) ) {
					$listing_settings = get_post_meta( $post_id, '_listing_data', true );
					if ( is_array( $listing_settings ) && isset( $listing_settings['post_type'] ) ) {
						$listing_post_type = $listing_settings['post_type'];
					}
				}

				if ( ! empty( $listing_post_type ) ) {
					$all_listings[] = array(
						'id'        => $post_id,
						'title'     => get_the_title(),
						'post_type' => $listing_post_type,
					);
				}
			}
			wp_reset_postdata();
		}

		return $all_listings;
	}

	public function ajax_get_listings() {
		check_ajax_referer( 'awpposts_ajax_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Permission denied.', 'awp-post-status-switcher' ) );
		}
		
		$assigned_features = awpposts_get_option('awpposts_assigned_features', array());
		$all_selected_cpts = array();
		if (is_array($assigned_features)) {
			foreach ($assigned_features as $key => $cpts) {
				if (is_array($cpts)) {
					$all_selected_cpts = array_merge($all_selected_cpts, $cpts);
				}
			}
		}
		$all_selected_cpts = array_unique($all_selected_cpts);


		$selected_cpts = $all_selected_cpts;
		$saved_listings = awpposts_get_option( 'awpposts_selected_listings', array() );
		if ( ! is_array( $saved_listings ) ) {
			$saved_listings = array();
		}

		$listings_query = new WP_Query( array(
			'post_type'              => 'jet-engine',
			'posts_per_page'         => -1, // Fetch all listings safely using no_found_rows
			'post_status'            => 'publish',
			'no_found_rows'          => true,  // Optimize count query
			'update_post_term_cache' => false, // No terms needed
			'ignore_sticky_posts'    => true,  // Optimize sorting
		) );

		$html = '';

		if ( $listings_query->have_posts() ) {
			$html .= '<div class="awpposts-grid awpposts-grid-1-col">';
			while ( $listings_query->have_posts() ) {
				$listings_query->the_post();
				$post_id = get_the_ID();
				
				// Try to get source from elementor meta or JetEngine meta
				$elementor_settings = get_post_meta( $post_id, '_elementor_page_settings', true );
				$listing_post_type = '';

				if ( is_array( $elementor_settings ) ) {
					$listing_post_type = isset( $elementor_settings['listing_post_type'] ) ? $elementor_settings['listing_post_type'] : '';
				}

				if ( empty( $listing_post_type ) ) {
					$listing_settings = get_post_meta( $post_id, '_listing_data', true );
					if ( is_array( $listing_settings ) && isset( $listing_settings['post_type'] ) ) {
						$listing_post_type = $listing_settings['post_type'];
					}
				}

				// If we selected CPTs, filter by them
				if ( ! empty( $selected_cpts ) ) {
					if ( ! empty( $listing_post_type ) && ! in_array( $listing_post_type, $selected_cpts ) ) {
						continue; // skip if it has a source but it doesnt match our selection
					}
				}

				$is_checked = in_array( (string)$post_id, $saved_listings );

				$html .= '<label class="awpposts-checkbox-card ' . ( $is_checked ? 'is-checked' : '' ) . '">';
				$html .= '<input type="checkbox" name="awpposts_selected_listings[]" value="' . esc_attr( $post_id ) . '" ' . checked( $is_checked, true, false ) . ' />';
				$html .= '<div class="awpposts-cpt-info">';
				$html .= '<span class="awpposts-cpt-name">' . esc_html( get_the_title() ) . '</span>';
				
				if ( ! empty( $listing_post_type ) ) {
					$html .= '<span class="awpposts-cpt-slug">Source: ' . esc_html( $listing_post_type ) . '</span>';
				} else {
					$html .= '<span class="awpposts-cpt-slug">Custom JetEngine Listing</span>';
				}

				$html .= '</div></label>';
			}
			$html .= '</div>';
			wp_reset_postdata();
			
			if ( false === strpos( $html, 'awpposts-checkbox-card' ) ) {
				$html = '<p class="awpposts-loading-text">' . esc_html__( 'No matching listings found for the selected post types.', 'awp-post-status-switcher' ) . '</p>';
			}
		} else {
			$html .= '<p class="awpposts-loading-text">' . esc_html__( 'No JetEngine listings found on this site.', 'awp-post-status-switcher' ) . '</p>';
		}

		wp_send_json_success( array( 'html' => $html ) );
	}

	public function ajax_add_custom_feature() {
		check_ajax_referer( 'awpposts_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();

		$label        = isset( $_POST['feature_label'] ) ? sanitize_text_field( wp_unslash( $_POST['feature_label'] ) ) : '';
		$raw_icon     = isset( $_POST['feature_icon'] ) ? sanitize_text_field( wp_unslash( $_POST['feature_icon'] ) ) : 'dashicons-star-filled';
		$icon         = preg_match( '/^dashicons-[a-z0-9-]+$/', $raw_icon ) ? $raw_icon : 'dashicons-star-filled';
		$raw_behavior = isset( $_POST['feature_behavior'] ) ? sanitize_text_field( wp_unslash( $_POST['feature_behavior'] ) ) : 'standalone';
		$behavior     = in_array( $raw_behavior, array( 'standalone', 'toggle' ), true ) ? $raw_behavior : 'standalone';
		
		if ( empty( $label ) ) wp_send_json_error( array( 'message' => 'Label is required.' ) );

		$key = 'custom_' . sanitize_title( $label ) . '_' . strtolower( wp_generate_password( 6, false, false ) );

		$feature = array(
			'icon'     => $icon,
			'desc'     => __('Custom feature added via builder.', 'awp-post-status-switcher' ),
			'category' => 'custom',
			'label'    => $label,
			'short'    => $label,
			'elementor'=> 'Custom: ' . $label,
			'single'   => $label,
			'behavior' => $behavior,
			'supports' => array( 'badge', 'filter', 'visibility' ),
		);
		
		if ( 'toggle' === $behavior ) {
			$feature['on'] = $label . ' (On)';
			$feature['off'] = $label . ' (Off)';
		}

		$custom_features = awpposts_get_option( 'awpposts_custom_features', array() );
		if ( ! is_array( $custom_features ) ) $custom_features = array();
		$custom_features[ $key ] = $feature;
		update_option( 'awpposts_custom_features', $custom_features );

		wp_send_json_success();
	}

	public function ajax_delete_custom_feature() {
		check_ajax_referer( 'awpposts_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error();

		$key = isset( $_POST['feature_key'] ) ? sanitize_text_field( wp_unslash( $_POST['feature_key'] ) ) : '';
		if ( empty( $key ) ) wp_send_json_error();

		$custom_features = awpposts_get_option( 'awpposts_custom_features', array() );
		if ( isset( $custom_features[ $key ] ) ) {
			unset( $custom_features[ $key ] );
			update_option( 'awpposts_custom_features', $custom_features );
		}

		// Clean up orphaned references across feature options
		$enabled = awpposts_get_option( 'awpposts_enabled_features', array() );
		if ( is_array( $enabled ) && in_array( $key, $enabled, true ) ) {
			update_option( 'awpposts_enabled_features', array_values( array_diff( $enabled, array( $key ) ) ) );
		}

		$assigned = awpposts_get_option( 'awpposts_assigned_features', array() );
		if ( is_array( $assigned ) && isset( $assigned[ $key ] ) ) {
			unset( $assigned[ $key ] );
			update_option( 'awpposts_assigned_features', $assigned );
		}

		$feature_listings = awpposts_get_option( 'awpposts_feature_listings', array() );
		if ( is_array( $feature_listings ) && isset( $feature_listings[ $key ] ) ) {
			unset( $feature_listings[ $key ] );
			update_option( 'awpposts_feature_listings', $feature_listings );
		}

		$extra_settings = awpposts_get_option( 'awpposts_feature_extra_settings', array() );
		if ( is_array( $extra_settings ) && isset( $extra_settings[ $key ] ) ) {
			unset( $extra_settings[ $key ] );
			update_option( 'awpposts_feature_extra_settings', $extra_settings );
		}

		$multi_filter = awpposts_get_option( 'awpposts_multi_filter_enabled', array() );
		if ( is_array( $multi_filter ) && in_array( $key, $multi_filter, true ) ) {
			update_option( 'awpposts_multi_filter_enabled', array_values( array_diff( $multi_filter, array( $key ) ) ) );
		}

		wp_send_json_success();
	}

	public function register_settings() {
		// Migration logic
		$legacy_cpts = awpposts_get_option( 'awpposts_selected_cpts', false );
		if ( $legacy_cpts !== false ) {
			$assigned = awpposts_get_option( 'awpposts_assigned_features', array() );
			// If closed isn't already set, and legacy is an array, map it.
			if ( ! isset( $assigned['closed'] ) && is_array( $legacy_cpts ) ) {
				$assigned['closed'] = $legacy_cpts;
				update_option( 'awpposts_assigned_features', $assigned );
			}
			delete_option( 'awpposts_selected_cpts' ); // Drop old schema
		}

		register_setting( 'awpposts_options_group', 'awpposts_selected_listings', array(
			'type'              => 'array',
			'sanitize_callback' => array( $this, 'sanitize_listing_ids' )
		) );
		register_setting( 'awpposts_options_group', 'awpposts_feature_listings', array(
			'type'              => 'array',
			'sanitize_callback' => array( $this, 'sanitize_feature_listings_data' ),
			'default'           => array(),
		) );
		register_setting( 'awpposts_options_group', 'awpposts_feature_extra_settings', array(
			'type'              => 'array',
			'sanitize_callback' => array( $this, 'sanitize_extra_settings' ),
			'default'           => array(),
		) );
		register_setting( 'awpposts_options_group', 'awpposts_multi_filter_enabled', array(
			'type'              => 'array',
			'sanitize_callback' => array( $this, 'sanitize_array_data' )
		) );
		register_setting( 'awpposts_options_group', 'awpposts_enabled_features', array(
			'type'              => 'array',
			'sanitize_callback' => array( $this, 'sanitize_enabled_features_data' ),
			'default'           => array(),
		) );

		register_setting( 'awpposts_options_group', 'awpposts_assigned_features', array(
			'type'              => 'array',
			'sanitize_callback' => array( $this, 'sanitize_features_data' )
		) );
		
		register_setting( 'awpposts_options_group', 'awpposts_event_logic_rules', array(
			'type'              => 'array',
			'sanitize_callback' => array( $this, 'sanitize_event_logic_rules' )
		) );
	}

	public function sanitize_event_logic_rules( $input ) {
		// Preserve existing Event Logic rules when saving from a non-General tab where its UI is absent.
		$submitted_tab = isset( $_POST['awpposts_active_tab'] ) ? sanitize_text_field( wp_unslash( $_POST['awpposts_active_tab'] ) ) : '';
		if ( '' !== $submitted_tab && 'general' !== $submitted_tab && ! is_array( $input ) ) {
			$existing = get_option( 'awpposts_event_logic_rules', array() );
			return is_array( $existing ) ? $existing : array();
		}

		if ( ! is_array( $input ) ) {
			return array();
		}

		$sanitize_single_rule = function( $rule ) {
			if ( ! is_array( $rule ) ) {
				return array();
			}
			$raw_action_type = isset( $rule['action_type'] ) ? sanitize_text_field( $rule['action_type'] ) : 'show_badge';
			$action_type     = in_array( $raw_action_type, array( 'show_badge', 'change_status' ), true ) ? $raw_action_type : 'show_badge';

			$raw_target_action = isset( $rule['target_action'] ) ? sanitize_text_field( $rule['target_action'] ) : 'trash';
			$target_action     = in_array( $raw_target_action, array( 'trash', 'switch_status' ), true ) ? $raw_target_action : 'trash';

			return array(
				'action_type'           => $action_type,
				'target_action'         => $target_action,
				'target_mother_feature' => isset( $rule['target_mother_feature'] ) ? sanitize_key( $rule['target_mother_feature'] ) : '',
				'target_state'          => isset( $rule['target_state'] ) ? sanitize_key( $rule['target_state'] ) : '',
			);
		};

		$sanitized = array();
		if ( isset( $input['global'] ) && is_array( $input['global'] ) ) {
			$sanitized['global'] = $sanitize_single_rule( $input['global'] );
		}

		$sanitized['taxonomies'] = array();
		if ( isset( $input['taxonomies'] ) && is_array( $input['taxonomies'] ) ) {
			foreach ( $input['taxonomies'] as $key => $rule ) {
				if ( ! is_array( $rule ) ) {
					continue;
				}
				$slug = ! empty( $rule['slug'] )
					? sanitize_title( $rule['slug'] )
					: ( is_string( $key ) && ! is_numeric( $key ) ? sanitize_title( $key ) : '' );

				if ( empty( $slug ) ) {
					continue;
				}

				$cleaned          = $sanitize_single_rule( $rule );
				$cleaned['slug']  = $slug;
				$sanitized['taxonomies'][] = $cleaned;
			}
		}

		return $sanitized;
	}

	public function sanitize_array_data( $input ) {
		if ( ! is_array( $input ) ) {
			return array();
		}
		return array_map( 'sanitize_text_field', $input );
	}

	public function sanitize_listing_ids( $input ) {
		if ( ! is_array( $input ) ) {
			return array();
		}
		return array_values( array_unique( array_map( 'absint', $input ) ) );
	}

	public function sanitize_enabled_features_data( $input ) {
		if ( ! is_array( $input ) ) {
			return array();
		}
		return array_values( array_unique( array_map( 'sanitize_text_field', $input ) ) );
	}

	public function sanitize_features_data( $input ) {
		if ( ! is_array( $input ) ) {
			return array();
		}
		$sanitized = array();
		foreach ( $input as $key => $values ) {
			if ( is_array( $values ) ) {
				$sanitized[ sanitize_key( $key ) ] = array_map( 'sanitize_text_field', $values );
			}
		}
		return $sanitized;
	}

	public function sanitize_feature_listings_data( $input ) {
		if ( ! is_array( $input ) ) {
			return array();
		}
		$sanitized = array();
		foreach ( $input as $key => $values ) {
			if ( is_array( $values ) ) {
				$sanitized[ sanitize_key( $key ) ] = array_map( 'absint', $values );
			}
		}
		// NOTE: The sync of awpposts_selected_listings is handled by
		// sync_feature_listings_on_save() / sync_feature_listings_on_add(), which fire
		// on the option hooks after WordPress has already saved this sanitized value.
		// This keeps the sanitize callback side-effect-free per WordPress standards.
		return $sanitized;
	}

	/**
	 * Fires on the update_option_awpposts_feature_listings action.
	 *
	 * WordPress passes the old and new (sanitized) values.  We use the new value to
	 * derive the flat list of all listing IDs and persist it to awpposts_selected_listings.
	 *
	 * @param mixed $old_value Previous option value.
	 * @param mixed $new_value New sanitized option value.
	 */
	public function sync_feature_listings_on_save( $old_value, $new_value ) {
		$this->do_sync_feature_listings_to_selected( $new_value );
	}

	/**
	 * Fires on the add_option_awpposts_feature_listings action (first-time save).
	 *
	 * @param string $option Option name (unused).
	 * @param mixed  $value  The option value that was just added.
	 */
	public function sync_feature_listings_on_add( $option, $value ) {
		$this->do_sync_feature_listings_to_selected( $value );
	}

	/**
	 * Extracts all unique listing IDs from the feature_listings map and writes
	 * them to awpposts_selected_listings.
	 *
	 * @param mixed $feature_listings The sanitized feature_listings array.
	 */
	private function do_sync_feature_listings_to_selected( $feature_listings ) {
		if ( ! is_array( $feature_listings ) ) {
			return;
		}
		$all_listings = array();
		foreach ( $feature_listings as $values ) {
			if ( is_array( $values ) ) {
				$all_listings = array_merge( $all_listings, array_map( 'absint', $values ) );
			}
		}
		update_option( 'awpposts_selected_listings', array_values( array_unique( $all_listings ) ) );
	}

	public function sanitize_extra_settings( $input ) {
		if ( ! is_array( $input ) ) {
			return array();
		}
		$sanitized = array();
		foreach ( $input as $feature_key => $settings ) {
			if ( is_array( $settings ) ) {
				$sanitized[ sanitize_key( $feature_key ) ] = array_map( 'sanitize_text_field', $settings );
			}
		}
		return $sanitized;
	}

	public function render_settings_page() {
		// Security check
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Get all public post types
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		
		// List of useless post types to filter out
		$exclude = array(
			// Core
			'page', 'attachment', 'revision', 'nav_menu_item', 'custom_css',
			'customize_changeset', 'oembed_cache', 'user_request', 'wp_block',
			'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation',
			// Elementor
			'elementor_library', 'elementor-hf', 'elementor_font', 'elementor_icons', 'elementor_snippet', 'e-floating-buttons',
			// ElementsKit
			'elementskit_content', 'elementskit_widget', 'elementskit_template',
			// JetPlugins
			'jet-engine', 'jet-smart-filters', 'jet-woo-builder', 'jet-popup',
			'jet-theme-core', 'jet-menu', 'jet-woo-templates',
			// Others
			'wcm_c_template', 'seedprod', 'oceanwp_library'
		);
		foreach ( $exclude as $e ) {
			if ( isset( $post_types[ $e ] ) ) {
				unset( $post_types[ $e ] );
			}
		}
		
		// Show settings success message if saved
		$settings_updated = isset( $_GET['settings-updated'] ) ? sanitize_text_field( wp_unslash( $_GET['settings-updated'] ) ) : '';
		if ( ! empty( $settings_updated ) ) {
			add_settings_error( 'awpposts_messages', 'awpposts_message', __( 'Settings Saved Successfully', 'awp-post-status-switcher' ), 'updated' );
		}

		$active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'global-settings';
		$tabs = array(
			'global-settings' => __( 'Global Settings', 'awp-post-status-switcher' )
		);
		$tabs = array_merge( $tabs, Awpposts_Feature_Registry::get_categories() );
		$tabs['support'] = __( 'Resources & Privacy', 'awp-post-status-switcher' );

		if ( ! isset( $tabs[ $active_tab ] ) ) {
			$active_tab = 'global-settings';
		}
		?>
		<div class="wrap awpposts-wrap">
			<?php settings_errors( 'awpposts_messages' ); ?>
			
			<div class="awpposts-header">
				<div class="awpposts-header-left">
					<div class="awpposts-logo">
						<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="10" rx="5" ry="5"></rect><circle cx="16" cy="12" r="3"></circle></svg>
					</div>
					<div class="awpposts-title">
						<h1><?php esc_html_e( 'Status Switcher Configuration', 'awp-post-status-switcher' ); ?></h1>
						<p><?php esc_html_e( 'Configure which CPTs and JetEngine Listings support the status toggle feature.', 'awp-post-status-switcher' ); ?></p>
					</div>
				</div>
				<div class="awpposts-header-right">
					<a href="?page=awp-post-status-switcher&tab=custom" class="awpposts-header-link awpposts-header-link-teal awpposts-flex-link">
						<span class="dashicons dashicons-admin-customizer awpposts-header-icon"></span>
						<?php esc_html_e( 'Custom Features', 'awp-post-status-switcher' ); ?>
					</a>
					<a href="?page=awp-post-status-switcher&tab=support" class="awpposts-header-link awpposts-header-link-pink awpposts-flex-link">
						<span class="dashicons dashicons-privacy awpposts-header-icon"></span>
						<?php esc_html_e( 'Resources & Privacy', 'awp-post-status-switcher' ); ?>
					</a>
				</div>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'awpposts_options_group' ); ?>
				<input type="hidden" name="awpposts_active_tab" value="<?php echo esc_attr( $active_tab ); ?>">
				
				<div class="awpposts-container">
					<div class="awpposts-sidebar" style="width: 250px;">
						<?php
							// Pre-calculate counts
							$all_features_reg = Awpposts_Feature_Registry::get_features();
							$enabled_f_reg = awpposts_get_option( 'awpposts_enabled_features', array() );
							if ( ! is_array( $enabled_f_reg ) ) {
								$enabled_f_reg = array();
							}
							
							$category_counts = array();
							foreach ( $all_features_reg as $key => $data ) {
								$cat = isset( $data['category'] ) ? $data['category'] : 'custom';
								if ( ! isset( $category_counts[ $cat ] ) ) {
									$category_counts[ $cat ] = 0;
								}
								$category_counts[ $cat ]++;
							}
						?>
						<ul class="awpposts-menu">
							<?php foreach ( $tabs as $tab_key => $tab_name ) : ?>
								<?php
									$icon = 'dashicons-tag';
									$icon_color = '#94a3b8'; // Default
									$count_text = '';

									if ( 'global-settings' === $tab_key ) {
										$icon = 'dashicons-admin-generic';
										$icon_color = '#3b82f6';
										$count_text = count( $enabled_f_reg ) . ' / ' . count( $all_features_reg );
									} elseif ( 'custom' === $tab_key ) {
										$icon = 'dashicons-admin-customizer';
										$icon_color = '#ec4899';
										$count_text = isset( $category_counts['custom'] ) ? $category_counts['custom'] : 0;
									} elseif ( 'support' === $tab_key ) {
										$icon = 'dashicons-megaphone';
										$icon_color = '#eab308';
									} elseif ( 'general' === $tab_key ) {
										$icon = 'dashicons-layout';
										$icon_color = '#6366f1';
										$count_text = isset( $category_counts['general'] ) ? $category_counts['general'] : 0;
									} elseif ( 'woocommerce' === $tab_key ) {
										$icon = 'dashicons-cart';
										$icon_color = '#8b5cf6';
										$count_text = isset( $category_counts['woocommerce'] ) ? $category_counts['woocommerce'] : 0;
									} elseif ( 'realestate' === $tab_key ) {
										$icon = 'dashicons-admin-home';
										$icon_color = '#10b981';
										$count_text = isset( $category_counts['realestate'] ) ? $category_counts['realestate'] : 0;
									} elseif ( 'jobs' === $tab_key ) {
										$icon = 'dashicons-portfolio';
										$icon_color = '#f59e0b';
										$count_text = isset( $category_counts['jobs'] ) ? $category_counts['jobs'] : 0;
									} elseif ( 'automotive' === $tab_key ) {
										$icon = 'dashicons-car'; // Note: Will fallback nicely if not exist
										$icon_color = '#ef4444';
										$count_text = isset( $category_counts['automotive'] ) ? $category_counts['automotive'] : 0;
									} elseif ( 'restaurant' === $tab_key ) {
										$icon = 'dashicons-store'; // Wait, store/food
										$icon_color = '#f43f5e';
										$count_text = isset( $category_counts['restaurant'] ) ? $category_counts['restaurant'] : 0;
									} elseif ( 'directory' === $tab_key ) {
										$icon = 'dashicons-book';
										$icon_color = '#14b8a6';
										$count_text = isset( $category_counts['directory'] ) ? $category_counts['directory'] : 0;
									} elseif ( 'events' === $tab_key ) {
										$icon = 'dashicons-calendar-alt';
										$icon_color = '#84cc16';
										$count_text = isset( $category_counts['events'] ) ? $category_counts['events'] : 0;
									} elseif ( 'education' === $tab_key ) {
										$icon = 'dashicons-welcome-learn-more';
										$icon_color = '#06b6d4';
										$count_text = isset( $category_counts['education'] ) ? $category_counts['education'] : 0;
									}
								?>
								<li>
									<a href="?page=awp-post-status-switcher&tab=<?php echo esc_attr( $tab_key ); ?>" class="awpposts-menu-link <?php echo esc_attr( $active_tab === $tab_key ? 'is-active' : '' ); ?>">
										<div class="awpposts-menu-link-inner">
											<span class="dashicons <?php echo esc_attr( $icon ); ?> awpposts-menu-icon" style="color: <?php echo esc_attr( $icon_color ); ?>;"></span>
											<span class="awpposts-menu-text <?php echo esc_attr( $active_tab === $tab_key ? 'is-active' : '' ); ?>">
												<?php echo esc_html( $tab_name ); ?>
											</span>
										</div>
										<?php if ( $count_text !== '' ) : ?>
											<span class="awpposts-menu-count <?php echo esc_attr( $active_tab === $tab_key ? 'is-active' : 'is-inactive' ); ?>">
												<?php echo esc_html( $count_text ); ?>
											</span>
										<?php endif; ?>
									</a>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
					
					<div class="awpposts-main-content">
						<?php if ( 'global-settings' === $active_tab ) : ?>
							<?php
							// Preserve assigned features when on global settings
							$saved_features = awpposts_get_option( 'awpposts_assigned_features', array() );
							$enabled_f = awpposts_get_option( 'awpposts_enabled_features', array() );
							$saved_listings = awpposts_get_option( 'awpposts_selected_listings', array() );
							$saved_feature_listings = awpposts_get_option( 'awpposts_feature_listings', array() );
							$saved_multi_filter = awpposts_get_option( 'awpposts_multi_filter_enabled', array() );
							$saved_extra_settings = awpposts_get_option( 'awpposts_feature_extra_settings', array() );
							
							if ( is_array( $saved_features ) ) {
								foreach ( $saved_features as $saved_feature_key => $saved_feature_pts ) {
									if ( is_array( $saved_feature_pts ) ) {
										foreach ( $saved_feature_pts as $pt ) {
											printf( '<input type="hidden" name="awpposts_assigned_features[%1$s][]" value="%2$s">', esc_attr( $saved_feature_key ), esc_attr( $pt ) );
										}
									}
								}
							}
							if ( is_array( $saved_listings ) ) {
								foreach ( $saved_listings as $listing ) {
									printf( '<input type="hidden" name="awpposts_selected_listings[]" value="%s">', esc_attr( $listing ) );
								}
							}
							if ( is_array( $saved_feature_listings ) ) {
								foreach ( $saved_feature_listings as $fkey => $flistings ) {
									if ( is_array( $flistings ) ) {
										foreach ( $flistings as $flst ) {
											printf( '<input type="hidden" name="awpposts_feature_listings[%1$s][]" value="%2$s">', esc_attr( $fkey ), esc_attr( $flst ) );
										}
									}
								}
							}
							if ( is_array( $saved_multi_filter ) ) {
								foreach ( $saved_multi_filter as $mf_val ) {
									printf( '<input type="hidden" name="awpposts_multi_filter_enabled[]" value="%s">', esc_attr( $mf_val ) );
								}
							}
							if ( is_array( $saved_extra_settings ) ) {
								foreach ( $saved_extra_settings as $fkey => $fsettings ) {
									if ( is_array( $fsettings ) ) {
										foreach ( $fsettings as $ekey => $eval ) {
											printf( '<input type="hidden" name="awpposts_feature_extra_settings[%1$s][%2$s]" value="%3$s">', esc_attr( $fkey ), esc_attr( $ekey ), esc_attr( $eval ) );
										}
									}
								}
							}
							?>
							<div class="awpposts-search-header">
								<h2><?php echo esc_html( $tabs[ $active_tab ] ); ?></h2>
								<div class="awpposts-search-wrapper awpposts-search-bar-wrapper">
									<select id="awpposts-website-filter" class="awpposts-search-select-1">
										<option value=""><?php esc_attr_e('All Websites', 'awp-post-status-switcher'); ?></option>
										<?php foreach( Awpposts_Feature_Registry::get_categories() as $cat_k => $cat_label ) : ?>
											<option value="<?php echo esc_attr( $cat_k ); ?>"><?php echo esc_html( $cat_label ); ?></option>
										<?php endforeach; ?>
									</select>
									<select id="awpposts-action-filter" class="awpposts-search-select-2">
										<option value=""><?php esc_attr_e('All Actions', 'awp-post-status-switcher'); ?></option>
										<?php foreach( Awpposts_Feature_Registry::get_action_categories() as $act_k => $act_label ) : ?>
											<option value="<?php echo esc_attr( $act_k ); ?>"><?php echo esc_html( $act_label ); ?></option>
										<?php endforeach; ?>
									</select>
									<div class="awpposts-search-input-wrapper">
										<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="awpposts-search-icon"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
										<input type="text" id="awpposts-feature-search" placeholder="<?php esc_attr_e('Search features...', 'awp-post-status-switcher'); ?>">
									</div>
								</div>
							</div>

							<div class="awpposts-layout awpposts-grid-1-col">
								<!-- Listings Column -->
								<div class="awpposts-column awpposts-full-column">
								
									<?php if ( ! empty( $enabled_f ) && is_array( $enabled_f ) ) : ?>
									<!-- Active Features Dashboard -->
									<div class="awpposts-card awpposts-active-card">
										<div class="awpposts-card-header awpposts-flex-between awpposts-active-card-header">
											<h2 class="awpposts-active-card-title">
												<span class="dashicons dashicons-yes-alt awpposts-active-card-title-icon"></span>
												<?php esc_html_e( 'Currently Active Features', 'awp-post-status-switcher' ); ?>
											</h2>
											<span class="awpposts-badge awpposts-badge-dynamic awpposts-active-card-badge"><?php echo esc_html( is_array( $enabled_f ) ? count( $enabled_f ) : 0 ); ?> ACTIVE</span>
										</div>
										<div class="awpposts-card-body">
											<p class="awpposts-desc awpposts-active-card-desc">
												<?php esc_html_e( 'These are the features currently enabled on your site. You can monitor and quickly disable them from here.', 'awp-post-status-switcher' ); ?>
											</p>
											<div class="awpposts-enabled-features-grid awpposts-features-grid">
												<?php 
												$all_f = Awpposts_Feature_Registry::get_features();
												foreach ( $enabled_f as $f_key ) : 
													if ( ! isset( $all_f[$f_key] ) ) continue;
													$f_data = $all_f[$f_key];
												?>
													<div class="awpposts-feature-box awpposts-active-feature-box is-enabled awpposts-feature-box-no-margin" data-behavior="<?php echo esc_attr( $f_data['behavior'] ); ?>" data-website="<?php echo esc_attr( isset($f_data['category']) ? $f_data['category'] : 'custom' ); ?>" data-action="<?php echo esc_attr( isset($f_data['action']) ? $f_data['action'] : 'status_toggle' ); ?>">
														<?php if ( ! empty( $f_data['badge'] ) ) : ?>
															<?php $ribbon_class = 'new' === esc_attr( strtolower( $f_data['badge'] ) ) ? 'awpposts-premium-ribbon-new' : ( 'pro' === esc_attr( strtolower( $f_data['badge'] ) ) ? 'awpposts-premium-ribbon-pro' : '' ); ?>
															<div class="awpposts-premium-ribbon <?php echo esc_attr( $ribbon_class ); ?>">
																<span><?php echo esc_html($f_data['badge']); ?></span>
															</div>
														<?php endif; ?>
														<div class="awpposts-feature-header">
															<div class="awpposts-feature-icon awpposts-feature-icon-wrapper">
																<span class="dashicons <?php echo esc_attr( isset( $f_data['icon'] ) ? $f_data['icon'] : 'dashicons-admin-generic' ); ?> awpposts-feature-icon-inner"></span>
															</div>
															<div class="awpposts-feature-content">
																<h3 class="awpposts-feature-title awpposts-feature-title-flex">
																	<?php echo esc_html($f_data['label']); ?>
																	<?php if ( ! empty( $f_data['desc'] ) ) : ?>
																		<span class="awpposts-info-tooltip awpposts-tooltip-icon-wrapper" title="<?php echo esc_attr( $f_data['desc'] ); ?>">
																			<span class="dashicons dashicons-info-outline awpposts-tooltip-icon"></span>
																		</span>
																	<?php endif; ?>
																</h3>
																<div class="awpposts-meta-tag is-behavior-<?php echo esc_attr( $f_data['behavior'] ); ?> awpposts-meta-tag-small">
																	<?php echo esc_html( 'toggle' === $f_data['behavior'] ? '🔄 Status Toggle' : '📌 Standalone Badge' ); ?>
																</div>
															</div>
															<div class="awpposts-enable-toggle-wrap awpposts-toggle-wrapper">
																<label class="awpposts-toggle-switch">
																	<input type="checkbox" name="awpposts_enabled_features[]" value="<?php echo esc_attr($f_key); ?>" checked="checked" class="awpposts-enable-feature-toggle" data-category="<?php echo esc_attr( isset($f_data['category']) ? $f_data['category'] : 'custom' ); ?>" data-is-global="false" />
																	<span class="awpposts-toggle-slider"></span>
																</label>
															</div>
														</div>
													</div>
												<?php endforeach; ?>
											</div>
										</div>
									</div>
									<?php endif; ?>

									<!-- Dashboard / Active Features -->
									<div class="awpposts-card awpposts-card-margin">
										<div class="awpposts-card-header awpposts-flex-between">
											<h2><?php esc_html_e( 'Feature Manager', 'awp-post-status-switcher' ); ?></h2>
											<span class="awpposts-badge"><?php echo esc_html( count( Awpposts_Feature_Registry::get_features() ) ); ?> TOTAL</span>
										</div>
										
										<div class="awpposts-card-body">
											<p class="awpposts-desc awpposts-desc-margin">
												<?php esc_html_e('Enable or disable features for your site below. Once enabled, configure their assigned post types in the category tabs on the left.', 'awp-post-status-switcher'); ?>
											</p>
											
											<div class="awpposts-enabled-features-grid awpposts-features-grid" id="awpposts-all-features-grid">
												<?php 
												$all_f = Awpposts_Feature_Registry::get_features();
												foreach ($all_f as $f_key => $f_data) : 
													$is_enabled = is_array($enabled_f) && in_array( $f_key, $enabled_f );
												?>
													<div class="awpposts-feature-box <?php echo esc_attr( $is_enabled ? 'is-enabled' : '' ); ?> awpposts-feature-box-no-margin" data-behavior="<?php echo esc_attr( $f_data['behavior'] ); ?>" data-website="<?php echo esc_attr( isset($f_data['category']) ? $f_data['category'] : 'custom' ); ?>" data-action="<?php echo esc_attr( isset($f_data['action']) ? $f_data['action'] : 'status_toggle' ); ?>">
														<?php if ( ! empty( $f_data['badge'] ) ) : ?>
															<?php $ribbon_class = 'new' === esc_attr( strtolower( $f_data['badge'] ) ) ? 'awpposts-premium-ribbon-new' : ( 'pro' === esc_attr( strtolower( $f_data['badge'] ) ) ? 'awpposts-premium-ribbon-pro' : '' ); ?>
															<div class="awpposts-premium-ribbon <?php echo esc_attr( $ribbon_class ); ?>">
																<span><?php echo esc_html($f_data['badge']); ?></span>
															</div>
														<?php endif; ?>
														<div class="awpposts-feature-header">
															<div class="awpposts-feature-icon awpposts-feature-icon-wrapper">
																<span class="dashicons <?php echo esc_attr( isset( $f_data['icon'] ) ? $f_data['icon'] : 'dashicons-admin-generic' ); ?> awpposts-feature-icon-inner"></span>
															</div>
															<div class="awpposts-feature-content">
																<h3 class="awpposts-feature-title awpposts-feature-title-flex">
																	<?php echo esc_html($f_data['label']); ?>
																	<?php if ( ! empty( $f_data['desc'] ) ) : ?>
																		<span class="awpposts-info-tooltip awpposts-tooltip-icon-wrapper" title="<?php echo esc_attr( $f_data['desc'] ); ?>">
																			<span class="dashicons dashicons-info-outline awpposts-tooltip-icon"></span>
																		</span>
																	<?php endif; ?>
																</h3>
																<div class="awpposts-meta-tag is-behavior-<?php echo esc_attr( $f_data['behavior'] ); ?> awpposts-meta-tag-small">
																	<?php echo esc_html( 'toggle' === $f_data['behavior'] ? '🔄 Status Toggle' : '📌 Standalone Badge' ); ?>
																</div>
															</div>
															<div class="awpposts-enable-toggle-wrap awpposts-toggle-wrapper">
																<label class="awpposts-toggle-switch">
																	<input type="checkbox" name="awpposts_enabled_features[]" value="<?php echo esc_attr($f_key); ?>" <?php checked($is_enabled); ?> class="awpposts-enable-feature-toggle" data-category="<?php echo esc_attr( isset($f_data['category']) ? $f_data['category'] : 'custom' ); ?>" data-is-global="true" />
																	<span class="awpposts-toggle-slider"></span>
																</label>
															</div>
														</div>
													</div>
												<?php endforeach; ?>
											</div>
											
											<!-- Pagination Container -->
											<div id="awpposts-features-pagination" class="awpposts-pagination" style="margin-top: 24px; display: flex; justify-content: center; gap: 8px;"></div>
										</div>
									</div>
								</div>
							</div>
						<?php elseif ( 'support' === $active_tab ) : ?>
							<div class="awpposts-layout" style="grid-template-columns: 1fr;">
								<div class="awpposts-column">
									<div class="awpposts-card" style="margin-bottom: 24px;">
										<div class="awpposts-card-header">
											<h2><?php esc_html_e( 'How to Use', 'awp-post-status-switcher' ); ?></h2>
										</div>
										<div class="awpposts-card-body">
											<ul style="margin: 0; padding-left: 16px; color: #64748b; font-size: 13px; line-height: 1.6;">
												<li><strong><?php esc_html_e( 'Enable Features:', 'awp-post-status-switcher' ); ?></strong> <?php esc_html_e( 'Browse the feature categories and enable the workflows you need.', 'awp-post-status-switcher' ); ?></li>
												<li><strong><?php esc_html_e( 'Assign Post Types:', 'awp-post-status-switcher' ); ?></strong> <?php esc_html_e( 'Select which post types can use each enabled feature.', 'awp-post-status-switcher' ); ?></li>
												<li><strong><?php esc_html_e( 'Configure Listings:', 'awp-post-status-switcher' ); ?></strong> <?php esc_html_e( 'Choose the JetEngine listings that should receive frontend filters.', 'awp-post-status-switcher' ); ?></li>
												<li><strong><?php esc_html_e( 'Use Dynamic Tags:', 'awp-post-status-switcher' ); ?></strong> <?php esc_html_e( 'Output badges, status dates, counts, timers, conditions, and distances in Elementor.', 'awp-post-status-switcher' ); ?></li>
											</ul>
										</div>
									</div>

									<div class="awpposts-card">
										<div class="awpposts-card-header">
											<h2><?php esc_html_e( 'Privacy & External Services', 'awp-post-status-switcher' ); ?></h2>
										</div>
										<div class="awpposts-card-body">
											<p class="awpposts-desc"><?php esc_html_e( 'Status data, feature settings, optional trending view scores, and indexed coordinates are stored in your WordPress database. When location autocomplete, reverse geocoding, or browser geolocation features are used, the visitor address or coordinates may be sent from the browser to the selected provider: OpenStreetMap Nominatim, Google Maps, or Mapbox.', 'awp-post-status-switcher' ); ?></p>
											<p class="awpposts-desc"><?php esc_html_e( 'The plugin does not contact any external analytics or third-party tracking servers. If you enable the optional Built-in Trending View Counter, a local first-party script counts post views and temporarily hashes visitor IP and User-Agent for 12-hour anti-spam rate limiting. Site owners should document any enabled location provider or view counting in their site privacy policy.', 'awp-post-status-switcher' ); ?></p>
										</div>
									</div>

								</div>
							</div><?php else : ?>
							<?php if ( 'custom' === $active_tab ) : ?>
								<div class="awpposts-card" style="margin-bottom: 32px;">
									<div class="awpposts-card-header">
										<h2><?php esc_html_e( 'Create New Custom Feature', 'awp-post-status-switcher' ); ?></h2>
									</div>
									<div class="awpposts-card-body" style="display:flex; gap: 20px; align-items: flex-end; flex-wrap: wrap;">
										<div style="flex:1; min-width: 200px;">
											<label style="display:block; margin-bottom: 8px; font-weight:600; color:#1e293b; font-size: 13px;"><?php esc_html_e('Feature Name', 'awp-post-status-switcher'); ?></label>
											<input type="text" id="awpposts_feature_label" placeholder="e.g. Needs Review" style="width:100%; border:1px solid #cbd5e1; border-radius:10px; padding:10px 14px; font-size: 14px; height: 42px; box-sizing: border-box;">
										</div>
										<div style="flex:1; min-width: 200px;">
											<label style="display:block; margin-bottom: 8px; font-weight:600; color:#1e293b; font-size: 13px; display: flex; justify-content: space-between; align-items: center;">
												<span><?php esc_html_e('Dashicon Class', 'awp-post-status-switcher'); ?></span>
												<a href="https://developer.wordpress.org/resource/dashicons/" target="_blank" rel="noopener noreferrer" style="font-weight: normal; font-size: 11px; color: #3b82f6; text-decoration: none;"><?php esc_html_e('Browse Icons', 'awp-post-status-switcher'); ?></a>
											</label>
											<input type="text" id="awpposts_feature_icon" placeholder="dashicons-star-filled" value="dashicons-star-filled" style="width:100%; border:1px solid #cbd5e1; border-radius:10px; padding:10px 14px; font-size: 14px; height: 42px; box-sizing: border-box;">
										</div>
										<div style="flex:1; min-width: 200px;">
											<label style="display:block; margin-bottom: 8px; font-weight:600; color:#1e293b; font-size: 13px;"><?php esc_html_e('Behavior', 'awp-post-status-switcher'); ?></label>
											<select id="awpposts_feature_behavior" style="width:100%; border:1px solid #cbd5e1; border-radius:10px; padding:10px 14px; font-size: 14px; height: 42px; box-sizing: border-box; background-color: #f8fafc;">
												<option value="standalone">Standalone Badge (On/Off)</option>
												<option value="toggle">Status Toggle (Replaces Default Status)</option>
											</select>
										</div>
										<div>
											<button type="button" id="awpposts-add-custom-feature" class="awpposts-btn-save" style="padding: 10px 24px; height: 42px;">
												<?php esc_html_e('Add Feature', 'awp-post-status-switcher'); ?>
											</button>
										</div>
									</div>
								</div>
							<?php endif; ?>

							<div class="awpposts-search-header">
								<h2><?php echo esc_html( $tabs[ $active_tab ] ); ?></h2>
								<div class="awpposts-search-wrapper" style="width: 50% !important; min-width: 400px; display: flex; gap: 12px;">
									<select id="awpposts-website-filter" style="max-width: 150px;">
										<option value=""><?php esc_attr_e('All Websites', 'awp-post-status-switcher'); ?></option>
										<?php foreach( Awpposts_Feature_Registry::get_categories() as $cat_k => $cat_label ) : ?>
											<option value="<?php echo esc_attr( $cat_k ); ?>"><?php echo esc_html( $cat_label ); ?></option>
										<?php endforeach; ?>
									</select>
									<select id="awpposts-action-filter" style="max-width: 160px;">
										<option value=""><?php esc_attr_e('All Actions', 'awp-post-status-switcher'); ?></option>
										<?php foreach( Awpposts_Feature_Registry::get_action_categories() as $act_k => $act_label ) : ?>
											<option value="<?php echo esc_attr( $act_k ); ?>"><?php echo esc_html( $act_label ); ?></option>
										<?php endforeach; ?>
									</select>
									<div style="position:relative; flex-grow:1;">
										<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="position:absolute; left:14px; top:50%; transform:translateY(-50%); color:#94a3b8;"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
										<input type="text" id="awpposts-feature-search" placeholder="<?php esc_attr_e('Search features...', 'awp-post-status-switcher'); ?>">
									</div>
								</div>
							</div>

							<div class="awpposts-layout awpposts-grid-1-col">
								<div class="awpposts-column">
									<div class="awpposts-card" style="border:none; box-shadow:none; background:transparent;">
										<div class="awpposts-card-body" style="padding:0;">
											<?php
											// Preserve dashboard settings when on feature tabs
											
											$saved_listings = awpposts_get_option( 'awpposts_selected_listings', array() );
											if ( is_array( $saved_listings ) ) {
												foreach ( $saved_listings as $listing ) {
													echo '<input type="hidden" name="awpposts_selected_listings[]" value="' . esc_attr( $listing ) . '">';
												}
											}
											?>
											
											<?php
											// Retrieve features dynamically from the registry
											$category_features = Awpposts_Feature_Registry::get_features_by_category( $active_tab );
											$saved_features = awpposts_get_option( 'awpposts_assigned_features', array() );
											$saved_feature_listings = awpposts_get_option( 'awpposts_feature_listings', array() );
											$saved_multi_filter = awpposts_get_option( 'awpposts_multi_filter_enabled', array() );
											
											// window.awpposts_saved_feature_listings is now localized via wp_localize_script in enqueue_settings_assets
											
											if ( ! is_array( $saved_features ) ) {
												$saved_features = array();
											}

											$enabled_f = awpposts_get_option( 'awpposts_enabled_features', array() );
											if ( is_array( $enabled_f ) ) {
												foreach ( $enabled_f as $f_key ) {
													if ( ! array_key_exists( $f_key, $category_features ) ) {
														echo '<input type="hidden" name="awpposts_enabled_features[]" value="' . esc_attr( $f_key ) . '">';
													}
												}
											}

											// Output hidden inputs for features NOT in the current tab independently so no settings are lost on save
											$saved_feature_listings = awpposts_get_option( 'awpposts_feature_listings', array() );
											$saved_multi_filter     = awpposts_get_option( 'awpposts_multi_filter_enabled', array() );
											$saved_extra_settings   = awpposts_get_option( 'awpposts_feature_extra_settings', array() );

											foreach ( $saved_features as $saved_feature_key => $saved_feature_pts ) {
												if ( ! array_key_exists( $saved_feature_key, $category_features ) && is_array( $saved_feature_pts ) ) {
													foreach ( $saved_feature_pts as $pt ) {
														printf( '<input type="hidden" name="awpposts_assigned_features[%1$s][]" value="%2$s">', esc_attr( $saved_feature_key ), esc_attr( $pt ) );
													}
												}
											}

											if ( is_array( $saved_feature_listings ) ) {
												foreach ( $saved_feature_listings as $fkey => $flistings ) {
													if ( ! array_key_exists( $fkey, $category_features ) && is_array( $flistings ) ) {
														foreach ( $flistings as $lst ) {
															printf( '<input type="hidden" name="awpposts_feature_listings[%1$s][]" value="%2$s">', esc_attr( $fkey ), esc_attr( $lst ) );
														}
													}
												}
											}

											if ( is_array( $saved_multi_filter ) ) {
												foreach ( $saved_multi_filter as $mf_key ) {
													if ( ! array_key_exists( $mf_key, $category_features ) ) {
														printf( '<input type="hidden" name="awpposts_multi_filter_enabled[]" value="%s">', esc_attr( $mf_key ) );
													}
												}
											}

											if ( is_array( $saved_extra_settings ) ) {
												foreach ( $saved_extra_settings as $fkey => $fsettings ) {
													if ( ! array_key_exists( $fkey, $category_features ) && is_array( $fsettings ) ) {
														foreach ( $fsettings as $extra_key => $extra_val ) {
															printf( '<input type="hidden" name="awpposts_feature_extra_settings[%1$s][%2$s]" value="%3$s">', esc_attr( $fkey ), esc_attr( $extra_key ), esc_attr( $extra_val ) );
														}
													}
												}
											}

											$all_post_types = $post_types;
											?>

											<?php if ( empty( $category_features ) ) : ?>
												<p><?php esc_html_e( 'No features registered for this category yet.', 'awp-post-status-switcher' ); ?></p>
											<?php else : ?>
												<div class="awpposts-features-list">
													<?php $enabled_features = awpposts_get_option( 'awpposts_enabled_features', array() ); ?>
													<?php foreach ( $category_features as $feature_key => $feature_data ) : ?>
														<?php $is_enabled = is_array($enabled_features) && in_array( $feature_key, $enabled_features ); ?>
														<div class="awpposts-feature-box <?php echo esc_attr( $is_enabled ? 'is-enabled' : '' ); ?>" data-behavior="<?php echo esc_attr( isset($feature_data['behavior']) ? $feature_data['behavior'] : '' ); ?>" data-website="<?php echo esc_attr( isset($feature_data['category']) ? $feature_data['category'] : 'custom' ); ?>" data-action="<?php echo esc_attr( isset($feature_data['action']) ? $feature_data['action'] : 'status_toggle' ); ?>">
															<?php if ( ! empty( $feature_data['badge'] ) ) : ?>
																<?php $ribbon_class = 'new' === esc_attr( strtolower( $feature_data['badge'] ) ) ? 'awpposts-premium-ribbon-new' : ( 'pro' === esc_attr( strtolower( $feature_data['badge'] ) ) ? 'awpposts-premium-ribbon-pro' : '' ); ?>
																<div class="awpposts-premium-ribbon <?php echo esc_attr( $ribbon_class ); ?>">
																	<span><?php echo esc_html($feature_data['badge']); ?></span>
																</div>
															<?php endif; ?>
															<div class="awpposts-feature-header">
																<div class="awpposts-feature-icon" style="flex-shrink: 0;">
																	<span class="dashicons <?php echo esc_attr( isset( $feature_data['icon'] ) ? $feature_data['icon'] : 'dashicons-admin-generic' ); ?>" style="font-size: 24px; width: 24px; height: 24px;"></span>
																</div>
																<div style="flex-grow: 1;">
																	<h3 class="awpposts-feature-title" style="display: flex; align-items: center; margin-bottom: 4px;">
																		<?php echo esc_html( $feature_data['label'] ); ?>
																		<?php if ( ! empty( $feature_data['desc'] ) ) : ?>
																			<span class="awpposts-info-tooltip" title="<?php echo esc_attr( $feature_data['desc'] ); ?>" style="margin-left: 5px; cursor: help; color: #94a3b8; display: inline-flex; align-items: center;">
																				<span class="dashicons dashicons-info-outline" style="font-size: 16px; width: 16px; height: 16px;"></span>
																			</span>
																		<?php endif; ?>
																	</h3>
																	<div class="awpposts-feature-meta">
																		<?php if ( isset( $feature_data['behavior'] ) ) : ?>
																			<span class="awpposts-meta-tag is-behavior-<?php echo esc_attr( $feature_data['behavior'] ); ?>">
																				<?php echo esc_html( 'toggle' === $feature_data['behavior'] ? '🔄 Status Toggle' : '📌 Standalone Badge' ); ?>
																			</span>
																		<?php endif; ?>
																		<?php if ( isset( $feature_data['supports'] ) && is_array( $feature_data['supports'] ) ) : ?>
																			<?php foreach ( $feature_data['supports'] as $support ) : ?>
																				<span class="awpposts-meta-tag is-support-<?php echo esc_attr( $support ); ?>">
																					<?php 
																					if ( 'badge' === $support ) echo '🏷️ Display Badge';
																					if ( 'filter' === $support ) echo '🔍 Frontend Filter';
																					if ( 'visibility' === $support ) echo '👁️ Dynamic Visibility';
																					?>
																				</span>
																			<?php endforeach; ?>
																		<?php endif; ?>
																	</div>
																	<?php if ( ! isset( $feature_data['hide_pt_selector'] ) || ! $feature_data['hide_pt_selector'] ) : ?>
																	<p class="awpposts-feature-desc" style="margin-bottom:0 !important;"><?php esc_html_e( 'Select Post Types this feature applies to:', 'awp-post-status-switcher' ); ?></p>
																	<?php else : ?>
																	<p class="awpposts-feature-desc" style="margin-bottom:0 !important; color:#2563eb; font-weight:500; font-size:12px; margin-top:6px !important;"><?php echo esc_html__( 'Note: This feature applies globally to the JetEngine framework.', 'awp-post-status-switcher' ); ?></p>
																	<?php endif; ?>
																	</div>
																<div class="awpposts-enable-toggle-wrap" style="flex-shrink: 0; display:flex; align-items:center; gap:10px;">
																	<?php if ( 0 === strpos( $feature_key, 'custom_' ) ) : ?>
																		<button type="button" class="button button-link-delete awpposts-delete-custom-feature" data-key="<?php echo esc_attr( $feature_key ); ?>" style="color:#dc2626;">
																			<span class="dashicons dashicons-trash"></span>
																		</button>
																	<?php endif; ?>
																	<label class="awpposts-toggle-switch">
																		<input type="checkbox" name="awpposts_enabled_features[]" value="<?php echo esc_attr($feature_key); ?>" <?php checked($is_enabled); ?> class="awpposts-enable-feature-toggle" />
																		<span class="awpposts-toggle-slider"></span>
																	</label>
																</div>
															</div>
															<div class="awpposts-feature-settings" style="display: <?php echo esc_attr( $is_enabled ? 'block' : 'none' ); ?>">
																<?php if ( ! isset( $feature_data['hide_pt_selector'] ) || ! $feature_data['hide_pt_selector'] ) : ?>
																<div class="awpposts-pill-grid">
																<?php foreach ( $all_post_types as $pt ) : 
																	if ( in_array( $pt->name, $exclude ) ) continue;
																	
																	$pt_assigned = isset( $saved_features[ $feature_key ] ) && in_array( $pt->name, $saved_features[ $feature_key ] );
																?>
																	<label class="awpposts-pill-card <?php echo esc_attr( $pt_assigned ? 'is-checked' : '' ); ?>">
																		<input type="checkbox" name="awpposts_assigned_features[<?php echo esc_attr( $feature_key ); ?>][]" value="<?php echo esc_attr( $pt->name ); ?>" <?php checked( $pt_assigned ); ?> />
																		<span class="awpposts-pill-name"><?php echo esc_html( $pt->labels->name ); ?></span>
																	</label>
																<?php endforeach; ?>
															</div>
															<?php endif; ?>
															
															<?php if ( isset( $feature_data['extra_settings'] ) && is_array( $feature_data['extra_settings'] ) ) : ?>
																<div class="awpposts-extra-settings-container" style="margin-top:20px; border-top:1px solid #e2e8f0; padding-top:15px;">
																	<h4 style="margin:0 0 10px 0; font-size:14px; font-weight:600; color:#1e293b; display:flex; align-items:center; gap:6px;">⚙️ Feature Settings</h4>
																	<?php if ( in_array( $feature_key, array( 'event_expiration_logic', 'auto_state_transition' ) ) ) : ?>
																	<div style="background-color: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px; margin-bottom: 15px; font-size: 12px; color: #475569; display: flex; align-items: center; gap: 8px;">
																		<span class="dashicons dashicons-clock" style="color: #3b82f6; font-size: 16px; width: 16px; height: 16px;"></span>
																		<span>
																			<strong>Timezone Info:</strong> 
																			Current Server UTC: <code><?php echo esc_html( gmdate('Y-m-d H:i:s') ); ?></code> | 
																			Your WP Timezone: <code><?php echo esc_html( wp_timezone_string() ); ?> (<?php echo esc_html( current_datetime()->format('H:i') ); ?>)</code>
																		</span>
																	</div>
																	<?php endif; ?>
																	<div style="display:flex; flex-direction:column; gap:15px;">
																		<?php 
																		$saved_extra = awpposts_get_option('awpposts_feature_extra_settings', array());
																		foreach ( $feature_data['extra_settings'] as $opt_key => $opt_data ) : 
																			$val = isset($saved_extra[$feature_key][$opt_key]) ? $saved_extra[$feature_key][$opt_key] : (isset($opt_data['default']) ? $opt_data['default'] : '');
																		?>
																		<div class="awpposts-setting-wrapper awpposts-setting-<?php echo esc_attr($opt_key); ?>" style="width: 100%;">
																			<label style="display:flex; align-items:center; gap:5px; margin-bottom:5px; font-size:13px; font-weight:600; color:#475569;">
																				<?php echo esc_html($opt_data['label']); ?>
																				<?php if ( isset( $opt_data['description'] ) ) : ?>
																					<span class="awpposts-info-tooltip" title="<?php echo esc_attr( $opt_data['description'] ); ?>" style="cursor: help; color: #94a3b8; display: inline-flex; align-items: center;">
																						<span class="dashicons dashicons-info-outline" style="font-size: 14px; width: 14px; height: 14px;"></span>
																					</span>
																				<?php endif; ?>
																			</label>
																			
																			<?php if ( isset( $opt_data['type'] ) && 'select' === $opt_data['type'] && isset( $opt_data['options'] ) && is_array( $opt_data['options'] ) ) : ?>
																				<select name="awpposts_feature_extra_settings[<?php echo esc_attr($feature_key); ?>][<?php echo esc_attr($opt_key); ?>]" style="width:100%; max-width:400px; border:1px solid #cbd5e1; border-radius:6px; padding:6px 10px; background-color: #f8fafc;" class="awpposts-setting-input">
																					<?php foreach ( $opt_data['options'] as $s_val => $s_label ) : ?>
																						<option value="<?php echo esc_attr($s_val); ?>" <?php selected($val, $s_val); ?>><?php echo esc_html($s_label); ?></option>
																					<?php endforeach; ?>
																				</select>
																			<?php elseif ( isset( $opt_data['type'] ) && 'readonly' === $opt_data['type'] ) : ?>
																				<input type="text" value="<?php echo esc_attr($val); ?>" style="width:100%; max-width:400px; border:1px dashed #cbd5e1; border-radius:6px; padding:6px 10px; background-color:#f1f5f9; color:#475569;" readonly>
																			<?php else : ?>
																				<input type="<?php echo esc_attr( isset($opt_data['type']) ? $opt_data['type'] : 'text' ); ?>" name="awpposts_feature_extra_settings[<?php echo esc_attr($feature_key); ?>][<?php echo esc_attr($opt_key); ?>]" value="<?php echo esc_attr($val); ?>" <?php if ( isset( $opt_data['placeholder'] ) ) { echo 'placeholder="' . esc_attr( $opt_data['placeholder'] ) . '"'; } ?> style="width:100%; max-width:400px; border:1px solid #cbd5e1; border-radius:6px; padding:6px 10px;" class="awpposts-setting-input">
																			<?php endif; ?>
																		</div>
																		<?php endforeach; ?>
																	</div>
																</div>
															<?php endif; ?>
															
															<?php do_action( 'awpposts_after_feature_settings_' . $feature_key ); ?>
															
															<?php if ( isset( $feature_data['supports'] ) && in_array( 'filter', $feature_data['supports'] ) ) : ?>
																<div class="awpposts-multi-filter-container" data-feature="<?php echo esc_attr($feature_key); ?>" style="margin-top:20px; border-top:1px solid #e2e8f0; padding-top:15px; display:none;">
																	<div class="awpposts-flex-between" style="margin-bottom:10px;">
																		<div>
																			<h4 style="margin:0; font-size:14px; font-weight:600; color:#1e293b; display:flex; align-items:center; gap:6px;">
																				🎯 JetEngine Dynamic Listings (Multi-Filter Target)
																				<span class="dashicons dashicons-editor-help" title="To use this status as a frontend Multi-Filter, select the corresponding JetEngine listings below. When you select post types above, their related listings will dynamically appear here." style="color:#94a3b8; font-size:16px; width:16px; height:16px; cursor:help;"></span>
																			</h4>
																		</div>
																	</div>
																	
																	<div class="awpposts-dynamic-listings-wrap" style="padding:15px; background:#fff; border-radius:8px; border:1px solid #e2e8f0; margin-top:10px; box-shadow: 0 1px 2px rgba(0,0,0,0.05);">
																		<p class="awpposts-loading-text" style="margin:0; font-size:13px; color:#64748b;">Loading listings...</p>
																	</div>
																</div>
															<?php endif; ?>

															</div>
														</div>
													<?php endforeach; ?>
												</div>
											<?php endif; ?>

										</div>
									</div>
								</div>
							</div>
						<?php endif; ?>

						<?php if ( 'support' !== $active_tab ) : ?>
						<div class="awpposts-bottom-actions">
							<button type="submit" class="awpposts-save-btn">
								<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
								<?php esc_html_e( 'Save All Configurations', 'awp-post-status-switcher' ); ?>
							</button>
						</div>
						<?php endif; ?>
					</div>
				</div>
				
			</form>
		</div>

		<?php
	}
}

