<?php
/**
 * Frontend Shortcodes & Toggles
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Awpposts_Frontend_Shortcodes {

	public function __construct() {
		add_shortcode( 'awpposts_toggle_button', array( $this, 'render_toggle_button' ) );
		add_shortcode( 'awpposts_radius_filter', array( $this, 'render_radius_filter_button' ) );
		add_action( 'wp_ajax_awpposts_frontend_toggle', array( $this, 'handle_frontend_toggle' ) );
		
		// Enqueue simple styles for the frontend button
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_styles' ) );
	}

	public function enqueue_frontend_styles() {
		// Styles are now enqueued globally via awpposts_enqueue_frontend_assets.
	}

	public function render_radius_filter_button( $atts ) {
		$atts = shortcode_atts( array(
			'label_default' => __( 'Use My Location', 'awp-post-status-switcher' ),
			'label_active'  => __( 'Location Active (Click to reset)', 'awp-post-status-switcher' ),
			'min_radius'    => 1,
			'max_radius'    => 100,
		), $atts, 'awpposts_radius_filter' );

		// Ensure frontend assets are loaded even if the shortcode appears on a page
		// that is not a singular / archive of an active post type (e.g. a 'page' CPT).
		wp_enqueue_style( 'awpposts-frontend-style' );
		wp_enqueue_script( 'awpposts-frontend-script' );

		$has_location = isset( $_COOKIE['awpposts_user_lat'] ) && isset( $_COOKIE['awpposts_user_lng'] );
		$class = $has_location ? 'awpposts-location-btn has-location' : 'awpposts-location-btn';
		$label = $has_location ? $atts['label_active'] : $atts['label_default'];
		
		$cookie_radius = isset( $_COOKIE['awpposts_user_radius'] ) ? floatval( wp_unslash( $_COOKIE['awpposts_user_radius'] ) ) : 5;

		ob_start();
		?>
		<div class="awpposts-location-filter-wrapper">
			<button type="button" class="<?php echo esc_attr( $class ); ?>" onclick="awpPssToggleLocation(this)" data-default-label="<?php echo esc_attr( $atts['label_default'] ); ?>" data-active-label="<?php echo esc_attr( $atts['label_active'] ); ?>">
				<span class="dashicons dashicons-location-alt" style="margin-right: 6px; margin-top:2px;"></span>
				<span class="awpposts-loc-btn-text"><?php echo esc_html( $label ); ?></span>
			</button>

			<?php if ( $has_location ) : ?>
			<div class="awpposts-radius-slider-wrap">
				<label>
					<span>Search Radius</span>
					<span id="awpposts-radius-display"><?php echo esc_html( $cookie_radius ); ?> km</span>
				</label>
				<input type="range" id="awpposts-radius-slider" min="<?php echo esc_attr( $atts['min_radius'] ); ?>" max="<?php echo esc_attr( $atts['max_radius'] ); ?>" value="<?php echo esc_attr( $cookie_radius ); ?>" />
			</div>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Verify whether the current user is logged in and allowed to toggle the post.
	 *
	 * @param WP_Post|null $post Post object.
	 * @return bool
	 */
	private function can_user_toggle_post( $post ) {
		if ( ! ( $post instanceof WP_Post ) || ! is_user_logged_in() ) {
			return false;
		}

		$user_id = get_current_user_id();
		if ( current_user_can( 'edit_post', $post->ID ) ) {
			return true;
		}

		return $user_id > 0 && absint( $post->post_author ) === $user_id;
	}

	/**
	 * Verify that a feature key is enabled, assignable, and valid for the given post type.
	 *
	 * @param string $feature_key Feature slug.
	 * @param string $post_type   Post type slug.
	 * @return bool
	 */
	private function is_allowed_frontend_feature( $feature_key, $post_type ) {
		if ( empty( $feature_key ) || empty( $post_type ) ) {
			return false;
		}

		$excluded = array(
			'taxonomy_columns',
			'applicant_count',
			'radius_search',
			'reading_time',
			'smart_related_posts',
			'trending_posts',
			'auto_state_transition',
			'jet_cpt_drafting',
			'event_expiration_logic',
		);
		if ( in_array( $feature_key, $excluded, true ) ) {
			return false;
		}

		$available_features = Awpposts_Feature_Registry::get_features();
		$enabled_features   = Awpposts_Feature_Registry::get_enabled_features();
		if ( ! isset( $available_features[ $feature_key ] ) || ! is_array( $enabled_features ) || ! in_array( $feature_key, $enabled_features, true ) ) {
			return false;
		}

		$behavior = isset( $available_features[ $feature_key ]['behavior'] ) ? $available_features[ $feature_key ]['behavior'] : 'toggle';
		if ( ! in_array( $behavior, array( 'toggle', 'standalone' ), true ) ) {
			return false;
		}

		$assigned_features = awpposts_get_option( 'awpposts_assigned_features', array() );
		if ( ! is_array( $assigned_features ) || empty( $assigned_features[ $feature_key ] ) || ! is_array( $assigned_features[ $feature_key ] ) ) {
			return false;
		}

		return in_array( $post_type, $assigned_features[ $feature_key ], true );
	}

	public function render_toggle_button( $atts ) {
		$atts = shortcode_atts( array(
			'feature' => '',
			'post_id' => '',
		), $atts, 'awpposts_toggle_button' );

		// Ensure frontend assets are loaded even when the shortcode is rendered
		// outside of a singular / archive page for an active post type.
		wp_enqueue_style( 'awpposts-frontend-style' );
		wp_enqueue_script( 'awpposts-frontend-script' );

		$feature_key = sanitize_text_field( trim( $atts['feature'] ) );
		if ( empty( $feature_key ) ) {
			return '<!-- awpposts: Feature key missing -->';
		}

		$post_id = ! empty( $atts['post_id'] ) ? absint( $atts['post_id'] ) : get_the_ID();
		if ( ! $post_id ) {
			return '<!-- awpposts: Invalid post ID -->';
		}

		// Security: Only logged-in post author or editor/admin can see/toggle
		$post = get_post( $post_id );
		if ( ! $this->can_user_toggle_post( $post ) ) {
			return '';
		}

		if ( ! $this->is_allowed_frontend_feature( $feature_key, $post->post_type ) ) {
			return '<!-- awpposts: Invalid or unassigned feature -->';
		}

		$available_features = Awpposts_Feature_Registry::get_features();
		$feature_data       = $available_features[ $feature_key ];
		
		$post_terms = wp_get_object_terms( $post_id, 'awpposts_status', array( 'fields' => 'slugs' ) );
		if ( is_wp_error( $post_terms ) ) {
			$post_terms = array();
		}
		
		$is_active = in_array( $feature_key, $post_terms, true );
		
		if ( isset( $feature_data['on'] ) && isset( $feature_data['off'] ) ) {
			$label = $is_active ? $feature_data['on'] : $feature_data['off'];
			$label_on = $feature_data['on'];
			$label_off = $feature_data['off'];
		} else {
			$label = isset( $feature_data['short'] ) ? $feature_data['short'] : $feature_key;
			$label_on = $label;
			$label_off = $label;
		}

		// Bind nonce to both post ID and feature key so post authors cannot swap features.
		$nonce = wp_create_nonce( 'awpposts_frontend_toggle_' . $post_id . '_' . $feature_key );
		$class = $is_active ? 'awpposts-frontend-btn is-active' : 'awpposts-frontend-btn';

		ob_start();
		?>
		<button type="button" class="<?php echo esc_attr( $class ); ?>" 
				data-feature="<?php echo esc_attr( $feature_key ); ?>" 
				data-post-id="<?php echo esc_attr( $post_id ); ?>" 
				data-nonce="<?php echo esc_attr( $nonce ); ?>"
				data-label-on="<?php echo esc_attr( $label_on ); ?>"
				data-label-off="<?php echo esc_attr( $label_off ); ?>"
				onclick="awpPssFrontendToggle(this)">
			<span class="awpposts-btn-text"><?php echo esc_html( $label ); ?></span>
		</button>
		<?php
		return ob_get_clean();
	}

	public function handle_frontend_toggle() {
		if ( ! isset( $_POST['post_id'] ) || ! isset( $_POST['feature_key'] ) || ! isset( $_POST['security'] ) ) {
			wp_send_json_error( __( 'Missing parameters.', 'awp-post-status-switcher' ) );
		}

		$post_id     = absint( wp_unslash( $_POST['post_id'] ) );
		$feature_key = sanitize_text_field( wp_unslash( $_POST['feature_key'] ) );
		$nonce       = sanitize_text_field( wp_unslash( $_POST['security'] ) );

		if ( ! $post_id || empty( $feature_key ) || ! wp_verify_nonce( $nonce, 'awpposts_frontend_toggle_' . $post_id . '_' . $feature_key ) ) {
			wp_send_json_error( __( 'Security check failed.', 'awp-post-status-switcher' ) );
		}

		$post = get_post( $post_id );
		if ( ! $this->can_user_toggle_post( $post ) ) {
			wp_send_json_error( __( 'You do not have permission to edit this post.', 'awp-post-status-switcher' ) );
		}

		if ( ! $this->is_allowed_frontend_feature( $feature_key, $post->post_type ) ) {
			wp_send_json_error( __( 'Invalid or disabled feature.', 'awp-post-status-switcher' ) );
		}

		if ( ! term_exists( $feature_key, 'awpposts_status' ) ) {
			wp_insert_term( $feature_key, 'awpposts_status' );
		}

		$post_terms = wp_get_object_terms( $post_id, 'awpposts_status', array( 'fields' => 'slugs' ) );
		if ( is_wp_error( $post_terms ) ) {
			$post_terms = array();
		}

		if ( in_array( $feature_key, $post_terms, true ) ) {
			wp_remove_object_terms( $post_id, $feature_key, 'awpposts_status' );
			delete_post_meta( $post_id, '_awpposts_time_' . $feature_key );
			$new_state = false;
		} else {
			wp_set_object_terms( $post_id, $feature_key, 'awpposts_status', true );
			update_post_meta( $post_id, '_awpposts_time_' . $feature_key, time() );
			$new_state = true;
		}

		clean_post_cache( $post_id );
		do_action( 'awpposts_feature_toggled', $post_id, $feature_key, $new_state );

		wp_send_json_success( array(
			'message'   => __( 'Feature updated successfully.', 'awp-post-status-switcher' ),
			'feature'   => $feature_key,
			'new_state' => $new_state
		) );
	}
}

