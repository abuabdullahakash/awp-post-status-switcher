<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Ajax_Handler {

	public function __construct() {
		add_action( 'wp_ajax_awpposts_get_features_modal', array( $this, 'get_features_modal' ) );
		add_action( 'wp_ajax_awpposts_toggle_feature', array( $this, 'handle_feature_toggle' ) );
		add_action( 'wp_ajax_awpposts_save_auto_state_transition', array( $this, 'handle_save_ast' ) );
		add_action( 'wp_ajax_awpposts_get_ast_modal', array( $this, 'get_ast_modal' ) );
		add_action( 'wp_ajax_awpposts_get_event_logic_modal', array( $this, 'get_event_logic_modal' ) );
		add_action( 'wp_ajax_awpposts_save_event_logic_modal', array( $this, 'save_event_logic_modal' ) );
		add_action( 'wp_ajax_awpposts_get_features_column', array( $this, 'get_features_column_html' ) );
		
		// Frontend instant transition
		add_action( 'wp_ajax_awpposts_frontend_instant_transition', array( $this, 'handle_frontend_instant_transition' ) );
		add_action( 'wp_ajax_nopriv_awpposts_frontend_instant_transition', array( $this, 'handle_frontend_instant_transition' ) );
	}

	/**
	 * Handle instant transition from frontend timer expiration
	 */
	public function handle_frontend_instant_transition() {
		// Nonce check ensures basic origin validation (helps against simple CSRF)
		$nonce = isset( $_POST['security'] ) ? sanitize_text_field( wp_unslash( $_POST['security'] ) ) : '';
		if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'awpposts_frontend_nonce' ) ) {
			wp_send_json_error( __( 'Security check failed.', 'awp-post-status-switcher' ) );
		}

		// Referer validation
		if ( empty( $_SERVER['HTTP_REFERER'] ) ) {
			wp_send_json_error( __( 'Direct requests are not allowed.', 'awp-post-status-switcher' ) );
		}
		
		$referer      = esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
		$referer_host = wp_parse_url( $referer, PHP_URL_HOST );
		$allowed_hosts = array_filter( array_unique( array(
			wp_parse_url( home_url(), PHP_URL_HOST ),
			wp_parse_url( site_url(), PHP_URL_HOST ),
		) ) );
		if ( empty( $referer_host ) || ! in_array( $referer_host, $allowed_hosts, true ) ) {
			wp_send_json_error( __( 'External requests are not allowed.', 'awp-post-status-switcher' ) );
		}

		$post_id         = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$target_val      = isset( $_POST['target_val'] ) ? sanitize_text_field( wp_unslash( $_POST['target_val'] ) ) : '';
		$submitted_token = isset( $_POST['ast_token'] ) ? sanitize_text_field( wp_unslash( $_POST['ast_token'] ) ) : '';

		if ( ! $post_id || empty( $target_val ) || ! get_post( $post_id ) ) {
			wp_send_json_error( __( 'Invalid request.', 'awp-post-status-switcher' ) );
		}

		$saved_target = awpposts_get_post_meta( $post_id, '_awpposts_ast_target', true );
		$saved_mode   = awpposts_get_post_meta( $post_id, '_awpposts_ast_mode', true );
		$saved_time   = awpposts_get_post_meta( $post_id, '_awpposts_ast_time', true );
		$saved_token  = awpposts_get_post_meta( $post_id, '_awpposts_ast_token', true );

		// Security: Validate cryptographic token for guest actions
		if ( empty( $saved_token ) || ! hash_equals( $saved_token, $submitted_token ) ) {
			wp_send_json_error( __( 'Security token mismatch. Action not authorized.', 'awp-post-status-switcher' ) );
		}

		if ( $saved_mode !== 'switcher' || $saved_target !== $target_val || empty( $saved_time ) ) {
			wp_send_json_error( __( 'Transition not authorized.', 'awp-post-status-switcher' ) );
		}

		$saved_ts = 0;
		if ( is_numeric( $saved_time ) ) {
			$saved_ts = (int) $saved_time;
		} else {
			try {
				$saved_dt = new DateTimeImmutable( (string) $saved_time, wp_timezone() );
				$saved_ts = $saved_dt->getTimestamp();
			} catch ( Exception $e ) {
				wp_send_json_error( __( 'Invalid transition schedule.', 'awp-post-status-switcher' ) );
			}
		}

		$current_time = current_datetime()->getTimestamp();
		// Allow a small 30s clock-skew window, strictly requiring expiration or near-expiration
		if ( $saved_ts <= 0 || $current_time < ( $saved_ts - 30 ) ) {
			wp_send_json_error( __( 'Timer not expired yet.', 'awp-post-status-switcher' ) );
		}

		// Validated. Perform the transition.
		$is_off           = ( strlen( $target_val ) > 4 && '_off' === substr( $target_val, -4 ) );
		$base_feature     = $is_off ? substr( $target_val, 0, -4 ) : $target_val;
		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();

		if ( $target_val !== 'closed' && $target_val !== 'open' && ! in_array( $base_feature, $enabled_features, true ) ) {
			wp_send_json_error( __( 'Feature not enabled.', 'awp-post-status-switcher' ) );
		}

		$current_terms = wp_get_object_terms( $post_id, 'awpposts_status', array( 'fields' => 'slugs' ) );
		if ( is_wp_error( $current_terms ) ) {
			$current_terms = array();
		}

		$new_terms = $current_terms;

		if ( $target_val === 'open' ) {
			$new_terms = array_diff( $new_terms, array( 'closed' ) );
			delete_post_meta( $post_id, '_awpposts_time_closed' );
		} elseif ( $target_val === 'closed' ) {
			if ( ! in_array( 'closed', $new_terms, true ) ) {
				$new_terms[] = 'closed';
			}
			update_post_meta( $post_id, '_awpposts_time_closed', time() );
		} elseif ( $is_off ) {
			$new_terms = array_diff( $new_terms, array( $base_feature ) );
			delete_post_meta( $post_id, '_awpposts_time_' . $base_feature );
		} else {
			if ( ! term_exists( $target_val, 'awpposts_status' ) ) {
				wp_insert_term( $target_val, 'awpposts_status' );
			}
			if ( ! in_array( $target_val, $new_terms, true ) ) {
				$new_terms[] = $target_val;
			}
			update_post_meta( $post_id, '_awpposts_time_' . $target_val, time() );
		}

		wp_set_object_terms( $post_id, $new_terms, 'awpposts_status', false );

		// Clear the AST meta since it's executed
		delete_post_meta( $post_id, '_awpposts_ast_time' );
		delete_post_meta( $post_id, '_awpposts_ast_target' );
		delete_post_meta( $post_id, '_awpposts_ast_action' );
		delete_post_meta( $post_id, '_awpposts_ast_url' );
		delete_post_meta( $post_id, '_awpposts_ast_mode' );
		delete_post_meta( $post_id, '_awpposts_ast_token' );
		clean_post_cache( $post_id );

		wp_send_json_success( array( 'message' => 'Transitioned successfully' ) );
	}

	public function get_features_column_html() {
		if ( ! isset( $_POST['post_id'] ) || ! isset( $_POST['security'] ) ) {
			wp_send_json_error( __( 'Missing parameters.', 'awp-post-status-switcher' ) );
		}

		$post_id = intval( wp_unslash( $_POST['post_id'] ) );
		$nonce   = sanitize_text_field( wp_unslash( $_POST['security'] ) );

		if ( ! wp_verify_nonce( $nonce, 'awpposts_features_' . $post_id ) ) {
			wp_send_json_error( __( 'Security check failed.', 'awp-post-status-switcher' ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( __( 'You do not have permission to view this post.', 'awp-post-status-switcher' ) );
		}

		// Re-render the column content
		ob_start();
		$list_table = new Awpposts_List_Table();
		$list_table->render_status_column_content( 'awpposts_features', $post_id );
		$html = ob_get_clean();

		wp_send_json_success( array( 'html' => $html ) );
	}

	public function get_features_modal() {
		if ( ! isset( $_POST['post_id'] ) || ! isset( $_POST['security'] ) ) {
			wp_send_json_error( __( 'Missing parameters.', 'awp-post-status-switcher' ) );
		}

		$post_id = intval( wp_unslash( $_POST['post_id'] ) );
		$nonce   = sanitize_text_field( wp_unslash( $_POST['security'] ) );

		if ( ! wp_verify_nonce( $nonce, 'awpposts_features_' . $post_id ) ) {
			wp_send_json_error( __( 'Security check failed.', 'awp-post-status-switcher' ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( __( 'You do not have permission to edit this post.', 'awp-post-status-switcher' ) );
		}
		
		$post_type = get_post_type( $post_id );
		$assigned_features = awpposts_get_option( 'awpposts_assigned_features', array() );
		
		$available_features = Awpposts_Feature_Registry::get_features();

		// Find which features are assigned to THIS post type
		$features_for_this_post = array();
		if ( is_array( $assigned_features ) ) {
			foreach ( $assigned_features as $feature_key => $post_types ) {
				if ( is_array( $post_types ) && in_array( $post_type, $post_types ) ) {
					$feature_data = isset( $available_features[ $feature_key ] ) ? $available_features[ $feature_key ] : array( 'single' => $feature_key );
					
					// Include features that are toggles, standalone, or settings_only
					$behavior = isset( $feature_data['behavior'] ) ? $feature_data['behavior'] : 'toggle';
					$is_modal_feature = in_array( $behavior, array( 'toggle', 'standalone', 'settings_only' ) );
					$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
					// exclude taxonomy_columns, radius_search, reading_time, smart_related_posts, trending_posts, etc and ONLY include actually enabled features
					if ( $is_modal_feature && ! in_array( $feature_key, array('taxonomy_columns', 'applicant_count', 'radius_search', 'reading_time', 'smart_related_posts', 'trending_posts') ) && in_array( $feature_key, $enabled_features ) ) {
						$features_for_this_post[ $feature_key ] = $feature_data;
					}
				}
			}
		}

		// CONDITIONAL LOGIC: WooCommerce Products Integration
		if ( 'product' === $post_type ) {
			// WooCommerce natively handles Featured Products via the "Star" column. No need for manual toggle.
			if ( isset( $features_for_this_post['wc_featured'] ) ) {
				unset( $features_for_this_post['wc_featured'] );
			}
			// WooCommerce automatically determines Stock status dynamically. No need for manual toggle.
			if ( isset( $features_for_this_post['wc_out_of_stock'] ) ) {
				unset( $features_for_this_post['wc_out_of_stock'] );
			}
		}

		if ( empty( $features_for_this_post ) ) {
			wp_send_json_success( array(
				'html' => '<div class="awpposts-modal-empty"><p>' . __( 'No features are assigned to this Post Type.', 'awp-post-status-switcher' ) . '</p></div>'
			) );
		}

		// Get current features for this post (from awpposts_status taxonomy)
		$post_terms = wp_get_object_terms( $post_id, 'awpposts_status', array( 'fields' => 'slugs' ) );
		if ( is_wp_error( $post_terms ) ) {
			$post_terms = array();
		}

		ob_start();
		?>
		<div class="awpposts-modal-features-list">
			<?php foreach ( $features_for_this_post as $key => $data ) : 
				$is_active = in_array( $key, $post_terms );
				
				$behavior = isset( $data['behavior'] ) ? $data['behavior'] : 'toggle';
				if ( 'settings_only' === $behavior ) {
					// We no longer render AST here, we render it as a normal toggle instead.
					continue;
				}
				$is_dynamic = isset( $data['on'] ) && isset( $data['off'] );
				
				if ( $is_dynamic ) {
					$display_label = $is_active ? $data['on'] : $data['off'];
					$attr_on  = $data['on'];
					$attr_off = $data['off'];
				} else {
					$display_label = isset( $data['single'] ) ? $data['single'] : $key;
					$attr_on  = '';
					$attr_off = '';
				}
			?>
				<div class="awpposts-feature-item">
					<div class="awpposts-feature-info">
						<span class="awpposts-feature-name" id="awpposts-label-<?php echo esc_attr( $key ); ?>" <?php if ( $is_dynamic ) { echo 'data-label-on="' . esc_attr( $attr_on ) . '" data-label-off="' . esc_attr( $attr_off ) . '"'; } ?>><?php echo esc_html( $display_label ); ?></span>
					</div>
					<div style="display:flex; align-items:center; gap:8px;">

						<button type="button" class="awpposts-toggle-switch <?php echo $is_active ? 'is-active' : ''; ?>" 
						        data-feature="<?php echo esc_attr( $key ); ?>"
								data-post-id="<?php echo esc_attr( $post_id ); ?>"
								data-nonce="<?php echo esc_attr( wp_create_nonce('awpposts_toggle_feature_' . $post_id) ); ?>">
							<span class="awpposts-toggle-knob"></span>
						</button>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
		$html = ob_get_clean();

		wp_send_json_success( array(
			'html' => $html
		) );
	}

	public function handle_feature_toggle() {
		if ( ! isset( $_POST['post_id'] ) || ! isset( $_POST['feature_key'] ) || ! isset( $_POST['security'] ) ) {
			wp_send_json_error( __( 'Missing parameters.', 'awp-post-status-switcher' ) );
		}

		$post_id     = intval( wp_unslash( $_POST['post_id'] ) );
		$feature_key = sanitize_text_field( wp_unslash( $_POST['feature_key'] ) );
		$nonce       = sanitize_text_field( wp_unslash( $_POST['security'] ) );

		if ( ! wp_verify_nonce( $nonce, 'awpposts_toggle_feature_' . $post_id ) ) {
			wp_send_json_error( __( 'Security check failed.', 'awp-post-status-switcher' ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( __( 'You do not have permission to edit this post.', 'awp-post-status-switcher' ) );
		}

		// WordPress Security Guidelines: Validate input strictly.
		// Only allow toggling features that are currently enabled in the registry.
		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		if ( ! in_array( $feature_key, $enabled_features, true ) ) {
			wp_send_json_error( __( 'Invalid feature key.', 'awp-post-status-switcher' ) );
		}

		// Check if term exists, if not create it
		if ( ! term_exists( $feature_key, 'awpposts_status' ) ) {
			wp_insert_term( $feature_key, 'awpposts_status' );
		}

		$post_terms = wp_get_object_terms( $post_id, 'awpposts_status', array( 'fields' => 'slugs' ) );
		if ( is_wp_error( $post_terms ) ) {
			$post_terms = array();
		}

		// Toggle Logic
		if ( in_array( $feature_key, $post_terms ) ) {
			// Remove it
			wp_remove_object_terms( $post_id, $feature_key, 'awpposts_status' );
			delete_post_meta( $post_id, '_awpposts_time_' . $feature_key );
			$new_state = false;
		} else {
			// Add it
			wp_set_object_terms( $post_id, $feature_key, 'awpposts_status', true );
			update_post_meta( $post_id, '_awpposts_time_' . $feature_key, time() );
			$new_state = true;
		}

		// Clear object cache to ensure JetEngine and page caches are refreshed without firing a false new-post save_post event
		clean_post_cache( $post_id );
		do_action( 'awpposts_feature_toggled', $post_id, $feature_key, $new_state );

		wp_send_json_success( array(
			'message'   => __( 'Feature updated successfully.', 'awp-post-status-switcher' ),
			'feature'   => $feature_key,
			'new_state' => $new_state
		) );
	}

	public function get_ast_modal() {
		if ( ! isset( $_POST['post_id'] ) || ! isset( $_POST['security'] ) ) {
			wp_send_json_error( __( 'Missing parameters.', 'awp-post-status-switcher' ) );
		}

		$post_id = intval( wp_unslash( $_POST['post_id'] ) );

		if ( ! check_ajax_referer( 'awpposts_features_' . $post_id, 'security', false ) ) {
			wp_send_json_error( __( 'Security check failed.', 'awp-post-status-switcher' ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( __( 'You do not have permission to edit this post.', 'awp-post-status-switcher' ) );
		}

		$saved_time   = awpposts_get_post_meta( $post_id, '_awpposts_ast_time', true );
		if ( $saved_time ) {
			try {
				$site_timezone = wp_timezone();
				$saved_date = new DateTime( '@' . $saved_time );
				$saved_date->setTimezone( $site_timezone );
				$saved_time = $saved_date->format( 'Y-m-d\TH:i' );
			} catch ( Exception $e ) {
				$saved_time = '';
			}
		}

		$saved_target = awpposts_get_post_meta( $post_id, '_awpposts_ast_target', true );
		$saved_mode   = awpposts_get_post_meta( $post_id, '_awpposts_ast_mode', true );
		if ( empty( $saved_mode ) ) {
			$saved_mode = 'switcher'; // backward compat default
		}
		
		$saved_action = awpposts_get_post_meta( $post_id, '_awpposts_ast_action', true );
		if ( empty( $saved_action ) ) {
			$saved_action = 'none';
		}

		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		$all_features     = Awpposts_Feature_Registry::get_features();

		$ast_feature_options = array();
		$pre_selected_feature = '';

		foreach ( $enabled_features as $key ) {
			if ( ! isset( $all_features[ $key ] ) ) {
				continue;
			}
			if ( 'auto_state_transition' === $key || 'taxonomy_columns' === $key ) {
				continue;
			}

			$data = $all_features[ $key ];
			if ( 'column_only' === $data['behavior'] || 'settings_only' === $data['behavior'] ) {
				continue;
			}
			
			$states = array();
			
			if ( 'closed' === $key ) {
				$states[] = array( 'value' => 'closed', 'label' => isset( $data['on'] ) ? $data['on'] : __( 'Status: Closed', 'awp-post-status-switcher' ) );
				$states[] = array( 'value' => 'open', 'label' => isset( $data['off'] ) ? $data['off'] : __( 'Status: Open', 'awp-post-status-switcher' ) );
			} else {
				if ( isset( $data['on'] ) ) {
					$states[] = array( 'value' => $key, 'label' => $data['on'] );
				} elseif ( ! empty( $data['elementor'] ) ) {
					$states[] = array( 'value' => $key, 'label' => $data['elementor'] );
				}
				
				if ( 'toggle' === $data['behavior'] && isset( $data['off'] ) ) {
					$states[] = array( 'value' => $key . '_off', 'label' => $data['off'] );
				}
			}
			
			if ( ! empty( $states ) ) {
				$ast_feature_options[ $key ] = array(
					'label'  => $data['label'],
					'states' => $states
				);
				
				foreach ( $states as $state ) {
					if ( $state['value'] === $saved_target ) {
						$pre_selected_feature = $key;
						break;
					}
				}
			}
		}

		$post_terms = wp_get_object_terms( $post_id, 'awpposts_status', array( 'fields' => 'slugs' ) );
		if ( is_wp_error( $post_terms ) ) {
			$post_terms = array();
		}

		ob_start();
		?>
		<div class="awpposts-ast-settings" style="width: 100%; display: flex; flex-direction: column; gap: 15px; padding: 15px; box-sizing: border-box;" data-feature-options="<?php echo esc_attr( wp_json_encode( $ast_feature_options ) ); ?>" data-current-terms="<?php echo esc_attr( wp_json_encode( $post_terms ) ); ?>">
			<h3 style="margin-top:0; margin-bottom:5px;"><?php esc_html_e('Auto State Transition Options', 'awp-post-status-switcher'); ?></h3>
			<p style="font-size:12px; color:#666; margin-top:0;">
				<?php esc_html_e('Set a time to automatically change this post\'s state.', 'awp-post-status-switcher'); ?>
			</p>
			<label>
				<span style="display:block; font-size:13px; font-weight:600; margin-bottom:4px;"><?php esc_html_e( 'Expiration Date/Time:', 'awp-post-status-switcher' ); ?></span>
				<input type="datetime-local" class="awpposts-ast-time-input" value="<?php echo esc_attr( $saved_time ); ?>" data-saved-timestamp="<?php echo esc_attr( $saved_time ); ?>" style="width: 100%; padding: 6px;">
			</label>
			
			<label>
				<span style="display:block; font-size:13px; font-weight:600; margin-bottom:4px;"><?php esc_html_e( 'Timer Mode:', 'awp-post-status-switcher' ); ?></span>
				<select class="awpposts-ast-mode-input" style="width: 100%; padding: 6px;">
					<option value="badge" <?php selected( $saved_mode, 'badge' ); ?>><?php esc_html_e( 'Display Badge (Visual Only)', 'awp-post-status-switcher' ); ?></option>
					<option value="switcher" <?php selected( $saved_mode, 'switcher' ); ?>><?php esc_html_e( 'Status Switcher (Auto Transition)', 'awp-post-status-switcher' ); ?></option>
				</select>
			</label>

			<div class="awpposts-ast-badge-options" style="<?php echo ( $saved_mode === 'badge' ) ? 'display:block;' : 'display:none;'; ?>">
				<label>
					<span style="display:block; font-size:13px; font-weight:600; margin-bottom:4px;"><?php esc_html_e( 'Badge Action:', 'awp-post-status-switcher' ); ?></span>
					<select class="awpposts-ast-action-input" style="width: 100%; padding: 6px;">
						<option value="none" <?php selected( $saved_action, 'none' ); ?>><?php esc_html_e( 'Badge Only (Show expired text)', 'awp-post-status-switcher' ); ?></option>
						<option value="hide" <?php selected( $saved_action, 'hide' ); ?>><?php esc_html_e( 'Hide from Grid (Fade out on expiry)', 'awp-post-status-switcher' ); ?></option>
					</select>
				</label>
			</div>

			<div class="awpposts-ast-switcher-options" style="<?php echo ( $saved_mode === 'switcher' ) ? 'display:block;' : 'display:none;'; ?>">
				<label>
					<span style="display:block; font-size:13px; font-weight:600; margin-bottom:4px;"><?php esc_html_e( 'Target Feature:', 'awp-post-status-switcher' ); ?></span>
					<select class="awpposts-ast-feature-input" style="width: 100%; padding: 6px;">
						<option value=""><?php esc_html_e( '-- Select Feature --', 'awp-post-status-switcher' ); ?></option>
						<?php foreach ( $ast_feature_options as $f_key => $f_data ) : ?>
							<option value="<?php echo esc_attr( $f_key ); ?>" <?php selected( $pre_selected_feature, $f_key ); ?>><?php echo esc_html( $f_data['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="awpposts-ast-target-wrapper" style="<?php echo empty( $pre_selected_feature ) ? 'display:none;' : 'display:block;'; ?> margin-top:15px;">
					<span style="display:block; font-size:13px; font-weight:600; margin-bottom:4px;"><?php esc_html_e( 'Target State:', 'awp-post-status-switcher' ); ?></span>
					<select class="awpposts-ast-target-input" style="width: 100%; padding: 6px;">
						<option value=""><?php esc_html_e( '-- Select Target State --', 'awp-post-status-switcher' ); ?></option>
						<?php if ( ! empty( $pre_selected_feature ) ) : ?>
							<?php foreach ( $ast_feature_options[ $pre_selected_feature ]['states'] as $st ) : 
                            $is_current = false;
                            if ( $st['value'] === 'open' && ! in_array( 'closed', $post_terms ) ) {
                                $is_current = true;
                            } elseif ( $st['value'] === 'closed' && in_array( 'closed', $post_terms ) ) {
                                $is_current = true;
                            } elseif ( strpos( $st['value'], '_off' ) !== false ) {
                                $base = str_replace( '_off', '', $st['value'] );
                                if ( ! in_array( $base, $post_terms ) ) {
                                    $is_current = true;
                                }
                            } elseif ( in_array( $st['value'], $post_terms ) ) {
                                $is_current = true;
                            }
                            if ( $is_current ) {
                                continue;
                            }
                        ?>
							<option value="<?php echo esc_attr( $st['value'] ); ?>" <?php selected( $saved_target, $st['value'] ); ?>><?php echo esc_html( $st['label'] ); ?></option>
						<?php endforeach; ?>
					<?php endif; ?>
					</select>
				</label>
			</div>
			<div style="margin-top: 10px;">
				<button type="button" class="button button-primary awpposts-ast-save-btn" data-post-id="<?php echo esc_attr( $post_id ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce('awpposts_save_ast_' . $post_id) ); ?>">Save Timer</button>
				<span class="awpposts-ast-save-feedback" style="font-size: 12px; color: green; display: none; margin-left:10px;">Saved!</span>
			</div>
		</div>
		<?php
		$html = ob_get_clean();

		wp_send_json_success( array( 'html' => $html ) );
	}

	public function handle_save_ast() {
		if ( ! isset( $_POST['post_id'] ) || ! isset( $_POST['security'] ) ) {
			wp_send_json_error( __( 'Missing parameters.', 'awp-post-status-switcher' ) );
		}

		$post_id = intval( wp_unslash( $_POST['post_id'] ) );

		if ( ! check_ajax_referer( 'awpposts_save_ast_' . $post_id, 'security', false ) ) {
			wp_send_json_error( __( 'Security check failed.', 'awp-post-status-switcher' ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( __( 'You do not have permission to edit this post.', 'awp-post-status-switcher' ) );
		}

		// Validate and normalize timestamp in WordPress Site Timezone
		$time_val = '';
		if ( isset( $_POST['ast_time'] ) && '' !== trim( (string) $_POST['ast_time'] ) ) {
			$raw_time = sanitize_text_field( wp_unslash( $_POST['ast_time'] ) );
			if ( is_numeric( $raw_time ) ) {
				$time_val = absint( $raw_time );
			} else {
				try {
					$dt       = new DateTimeImmutable( $raw_time, wp_timezone() );
					$time_val = $dt->getTimestamp();
				} catch ( Exception $e ) {
					$time_val = 0;
				}
			}
			if ( $time_val <= 0 ) {
				wp_send_json_error( __( 'Invalid expiration date/time.', 'awp-post-status-switcher' ) );
			}
		}

		// Whitelist validation for mode
		$raw_mode = isset( $_POST['ast_mode'] ) ? sanitize_text_field( wp_unslash( $_POST['ast_mode'] ) ) : 'badge';
		$mode_val = in_array( $raw_mode, array( 'badge', 'switcher' ), true ) ? $raw_mode : 'badge';

		$target_val = isset( $_POST['ast_target'] ) ? sanitize_text_field( wp_unslash( $_POST['ast_target'] ) ) : '';

		// Whitelist validation for action
		$raw_action = isset( $_POST['ast_action'] ) ? sanitize_text_field( wp_unslash( $_POST['ast_action'] ) ) : 'none';
		$action_val = in_array( $raw_action, array( 'none', 'hide' ), true ) ? $raw_action : 'none';

		// If badge mode, target is empty
		if ( $mode_val === 'badge' ) {
			$target_val = '';
		}

		// WordPress Security Guidelines: Input Validation. Ensure target state is valid and enabled.
		if ( $mode_val === 'switcher' && ! empty( $target_val ) ) {
			$is_off           = ( strlen( $target_val ) > 4 && '_off' === substr( $target_val, -4 ) );
			$base_feature     = $is_off ? substr( $target_val, 0, -4 ) : $target_val;
			$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
			if ( $target_val !== 'closed' && $target_val !== 'open' && ! in_array( $base_feature, $enabled_features, true ) ) {
				wp_send_json_error( __( 'Invalid target feature.', 'awp-post-status-switcher' ) );
			}
		}

		if ( empty( $time_val ) || ( $mode_val === 'switcher' && empty( $target_val ) ) ) {
			delete_post_meta( $post_id, '_awpposts_ast_time' );
			delete_post_meta( $post_id, '_awpposts_ast_target' );
			delete_post_meta( $post_id, '_awpposts_ast_action' );
			delete_post_meta( $post_id, '_awpposts_ast_mode' );
			delete_post_meta( $post_id, '_awpposts_ast_url' ); // cleanup legacy url
			delete_post_meta( $post_id, '_awpposts_ast_token' );
		} else {
			$token = wp_generate_password( 20, false );
			update_post_meta( $post_id, '_awpposts_ast_time', $time_val );
			update_post_meta( $post_id, '_awpposts_ast_target', $target_val );
			update_post_meta( $post_id, '_awpposts_ast_action', $action_val );
			update_post_meta( $post_id, '_awpposts_ast_mode', $mode_val );
			update_post_meta( $post_id, '_awpposts_ast_token', $token );
			delete_post_meta( $post_id, '_awpposts_ast_url' ); // cleanup legacy url
		}
		
		wp_send_json_success( array( 'message' => 'Saved' ) );
	}

	public function get_event_logic_modal() {
		if ( ! isset( $_POST['post_id'] ) || ! isset( $_POST['security'] ) ) {
			wp_send_json_error( __( 'Missing parameters.', 'awp-post-status-switcher' ) );
		}

		$post_id = intval( wp_unslash( $_POST['post_id'] ) );

		if ( ! check_ajax_referer( 'awpposts_features_' . $post_id, 'security', false ) ) {
			wp_send_json_error( __( 'Security check failed.', 'awp-post-status-switcher' ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( __( 'You do not have permission to edit this post.', 'awp-post-status-switcher' ) );
		}

		$saved_action = awpposts_get_post_meta( $post_id, '_awpposts_event_logic_action', true );
		if ( empty( $saved_action ) ) {
			$saved_action = 'show_badge';
		}
		
		$saved_target_action = awpposts_get_post_meta( $post_id, '_awpposts_event_logic_target_action', true );
		if ( empty( $saved_target_action ) ) {
			$saved_target_action = 'trash';
		}

		$target_mother_feature = awpposts_get_post_meta( $post_id, '_awpposts_event_logic_target_mother_feature', true );
		$target_state          = awpposts_get_post_meta( $post_id, '_awpposts_event_logic_target_state', true );
		
		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		$all_features     = Awpposts_Feature_Registry::get_features();
		$mother_features  = array();
		$states_map       = array();

		foreach ( $enabled_features as $key ) {
			if ( ! isset( $all_features[ $key ] ) ) {
				continue;
			}
			$data = $all_features[ $key ];
			if ( isset( $data['behavior'] ) && 'toggle' === $data['behavior'] ) {
				$mother_features[ $key ] = $data['label'];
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

		ob_start();
		?>
		<div class="awpposts-event-logic-settings" data-states-map="<?php echo esc_attr( wp_json_encode( $states_map ) ); ?>" style="width: 100%; display: flex; flex-direction: column; gap: 15px; padding: 15px; box-sizing: border-box;">
			<h3 style="margin-top:0; margin-bottom:5px;"><?php esc_html_e('Event Logic Specific Override', 'awp-post-status-switcher'); ?></h3>
			<p style="font-size:12px; color:#666; margin-top:0;">
				<?php esc_html_e('Override the global or taxonomy event expiration rules specifically for this post.', 'awp-post-status-switcher'); ?>
			</p>
			
			<div class="awpposts-logic-chain">
				<label>
					<span style="display:block; font-size:13px; font-weight:600; margin-bottom:4px;"><?php esc_html_e( 'Action Type:', 'awp-post-status-switcher' ); ?></span>
					<select class="awpposts-event-logic-action-type" style="width: 100%; padding: 6px;">
						<option value="show_badge" <?php selected( $saved_action, 'show_badge' ); ?>><?php esc_html_e( 'Show Only Badge', 'awp-post-status-switcher' ); ?></option>
						<option value="change_status" <?php selected( $saved_action, 'change_status' ); ?>><?php esc_html_e( 'Change Status / Action', 'awp-post-status-switcher' ); ?></option>
					</select>
				</label>

				<label class="awpposts-event-logic-target-action-wrap" style="<?php echo ( 'change_status' === $saved_action ) ? 'display:block;' : 'display:none;'; ?> margin-top:15px;">
					<span style="display:block; font-size:13px; font-weight:600; margin-bottom:4px;"><?php esc_html_e( 'Target Action:', 'awp-post-status-switcher' ); ?></span>
					<select class="awpposts-event-logic-target-action" style="width: 100%; padding: 6px;">
						<option value="trash" <?php selected( $saved_target_action, 'trash' ); ?>><?php esc_html_e( 'Move to Trash', 'awp-post-status-switcher' ); ?></option>
						<option value="switch_status" <?php selected( $saved_target_action, 'switch_status' ); ?>><?php esc_html_e( 'Switch Status', 'awp-post-status-switcher' ); ?></option>
					</select>
				</label>

				<label class="awpposts-event-logic-target-mother-feature-wrap" style="<?php echo ( 'change_status' === $saved_action && 'switch_status' === $saved_target_action ) ? 'display:block;' : 'display:none;'; ?> margin-top:15px;">
					<span style="display:block; font-size:13px; font-weight:600; margin-bottom:4px;"><?php esc_html_e( 'Select Target Feature:', 'awp-post-status-switcher' ); ?></span>
					<select class="awpposts-event-logic-target-mother-feature" style="width: 100%; padding: 6px;">
						<option value=""><?php esc_html_e( '-- Select Feature --', 'awp-post-status-switcher' ); ?></option>
						<?php foreach ( $mother_features as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $target_mother_feature, $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>

				<label class="awpposts-event-logic-target-state-wrap" style="<?php echo ( 'change_status' === $saved_action && 'switch_status' === $saved_target_action && !empty($target_mother_feature) ) ? 'display:block;' : 'display:none;'; ?> margin-top:15px;">
					<span style="display:block; font-size:13px; font-weight:600; margin-bottom:4px;"><?php esc_html_e( 'Select Target State:', 'awp-post-status-switcher' ); ?></span>
					<select class="awpposts-event-logic-target-state" data-current-val="<?php echo esc_attr($target_state); ?>" style="width: 100%; padding: 6px;">
						<!-- Options dynamically generated by JS in admin-script.js -->
						<?php if ( !empty($target_mother_feature) && !empty($target_state) ): ?>
							<option value="<?php echo esc_attr($target_state); ?>" selected="selected"><?php echo esc_html($target_state); ?></option>
						<?php endif; ?>
					</select>
				</label>
			</div>
			
			<div style="margin-top: 10px;">
				<button type="button" class="button button-primary awpposts-event-logic-save-btn" data-post-id="<?php echo esc_attr( $post_id ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce('awpposts_save_event_logic_' . $post_id) ); ?>"><?php esc_html_e( 'Save Override', 'awp-post-status-switcher' ); ?></button>
				<button type="button" class="button button-secondary awpposts-event-logic-clear-btn" data-post-id="<?php echo esc_attr( $post_id ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce('awpposts_save_event_logic_' . $post_id) ); ?>"><?php esc_html_e( 'Clear Override', 'awp-post-status-switcher' ); ?></button>
				<span class="awpposts-event-logic-save-feedback" style="font-size: 12px; color: green; display: none; margin-left:10px;"><?php esc_html_e( 'Saved!', 'awp-post-status-switcher' ); ?></span>
			</div>
		</div>
		<?php
		$html = ob_get_clean();

		wp_send_json_success( array( 'html' => $html ) );
	}

	public function save_event_logic_modal() {
		if ( ! isset( $_POST['post_id'] ) || ! isset( $_POST['security'] ) ) {
			wp_send_json_error( __( 'Missing parameters.', 'awp-post-status-switcher' ) );
		}

		$post_id = absint( wp_unslash( $_POST['post_id'] ) );

		if ( ! check_ajax_referer( 'awpposts_save_event_logic_' . $post_id, 'security', false ) ) {
			wp_send_json_error( __( 'Security check failed.', 'awp-post-status-switcher' ) );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( __( 'You do not have permission to edit this post.', 'awp-post-status-switcher' ) );
		}

		$clear = isset( $_POST['clear_override'] ) && $_POST['clear_override'] === 'yes';

		if ( $clear ) {
			delete_post_meta( $post_id, '_awpposts_event_logic_action' );
			delete_post_meta( $post_id, '_awpposts_event_logic_target_action' );
			delete_post_meta( $post_id, '_awpposts_event_logic_target_mother_feature' );
			delete_post_meta( $post_id, '_awpposts_event_logic_target_state' );
			delete_post_meta( $post_id, '_awpposts_event_logic_target_feature' ); // legacy cleanup
		} else {
			$raw_action_type = isset( $_POST['action_type'] ) ? sanitize_text_field( wp_unslash( $_POST['action_type'] ) ) : 'show_badge';
			$action_type     = in_array( $raw_action_type, array( 'show_badge', 'change_status' ), true ) ? $raw_action_type : 'show_badge';

			$raw_target_action = isset( $_POST['target_action'] ) ? sanitize_text_field( wp_unslash( $_POST['target_action'] ) ) : 'trash';
			$target_action     = in_array( $raw_target_action, array( 'trash', 'switch_status' ), true ) ? $raw_target_action : 'trash';

			$target_mother_feature = isset( $_POST['target_mother_feature'] ) ? sanitize_text_field( wp_unslash( $_POST['target_mother_feature'] ) ) : '';
			$target_state          = isset( $_POST['target_state'] ) ? sanitize_text_field( wp_unslash( $_POST['target_state'] ) ) : '';

			if ( 'change_status' === $action_type && 'switch_status' === $target_action ) {
				$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
				$all_features     = Awpposts_Feature_Registry::get_features();

				if (
					! is_array( $enabled_features )
					|| ! in_array( $target_mother_feature, $enabled_features, true )
					|| ! isset( $all_features[ $target_mother_feature ]['behavior'] )
					|| 'toggle' !== $all_features[ $target_mother_feature ]['behavior']
				) {
					wp_send_json_error( __( 'Invalid target feature.', 'awp-post-status-switcher' ) );
				}

				$allowed_states = ( 'closed' === $target_mother_feature )
					? array( 'closed', 'open' )
					: array( $target_mother_feature, $target_mother_feature . '_off' );

				if ( ! in_array( $target_state, $allowed_states, true ) ) {
					wp_send_json_error( __( 'Invalid target state.', 'awp-post-status-switcher' ) );
				}
			} else {
				$target_mother_feature = '';
				$target_state          = '';
			}

			update_post_meta( $post_id, '_awpposts_event_logic_action', $action_type );
			update_post_meta( $post_id, '_awpposts_event_logic_target_action', $target_action );
			update_post_meta( $post_id, '_awpposts_event_logic_target_mother_feature', $target_mother_feature );
			update_post_meta( $post_id, '_awpposts_event_logic_target_state', $target_state );
		}
		
		wp_send_json_success( array( 'message' => 'Saved' ) );
	}
}
