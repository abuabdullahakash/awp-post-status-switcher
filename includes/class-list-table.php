<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_List_Table {

	public function __construct() {
		// Only run in admin when managing posts
		add_action( 'admin_init', array( $this, 'init_columns' ) );
		add_action( 'admin_footer', array( $this, 'render_modal_template' ) );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
	}

	public function init_columns() {
		$active_post_types = Awpposts_Feature_Registry::get_active_post_types();

		// Get post types that have the taxonomy_columns feature assigned to them.
		$assigned_features = awpposts_get_option( 'awpposts_assigned_features', array() );
		$taxonomy_post_types = isset( $assigned_features['taxonomy_columns'] ) && is_array( $assigned_features['taxonomy_columns'] ) ? $assigned_features['taxonomy_columns'] : array();

		// Get post types that have the applicant_count feature assigned to them.
		$applicant_count_post_types = isset( $assigned_features['applicant_count'] ) && is_array( $assigned_features['applicant_count'] ) ? $assigned_features['applicant_count'] : array();

		// Get post types that have trending_posts feature assigned
		$trending_post_types = isset( $assigned_features['trending_posts'] ) && is_array( $assigned_features['trending_posts'] ) ? $assigned_features['trending_posts'] : array();

		// Get post types that have toggles. We will only add the "Features" column for these.
		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		$available_features = Awpposts_Feature_Registry::get_features();
		
		$post_types_with_toggles = array();
		if ( is_array( $assigned_features ) ) {
			foreach ( $assigned_features as $feature_key => $post_types ) {
				if ( ! in_array( $feature_key, $enabled_features ) ) continue;
				if ( in_array( $feature_key, array( 'taxonomy_columns', 'applicant_count', 'radius_search', 'reading_time' ) ) ) continue; // explicitly exclude
				
				$feature_data = isset( $available_features[ $feature_key ] ) ? $available_features[ $feature_key ] : array();
				if ( isset( $feature_data['behavior'] ) && in_array( $feature_data['behavior'], array( 'toggle', 'standalone', 'settings_only' ) ) && is_array( $post_types ) ) {
					$post_types_with_toggles = array_merge( $post_types_with_toggles, $post_types );
				}
			}
		}
		$post_types_with_toggles = array_unique( $post_types_with_toggles );

		foreach ( $post_types_with_toggles as $post_type ) {
			// Add Column Header
			add_filter( "manage_{$post_type}_posts_columns", array( $this, 'add_status_column' ) );
			// Add Column Content
			add_action( "manage_{$post_type}_posts_custom_column", array( $this, 'render_status_column_content' ), 10, 2 );

			// Add Bulk Actions
			add_filter( "bulk_actions-edit-{$post_type}", array( $this, 'register_bulk_actions' ) );
			add_filter( "handle_bulk_actions-edit-{$post_type}", array( $this, 'handle_bulk_actions' ), 10, 3 );
		}

		// Only if taxonomy_columns feature is actually enabled globally
		if ( in_array( 'taxonomy_columns', $enabled_features ) ) {
			foreach ( $taxonomy_post_types as $post_type ) {
				add_filter( "manage_{$post_type}_posts_columns", array( $this, 'add_taxonomy_columns' ) );
				add_action( "manage_{$post_type}_posts_custom_column", array( $this, 'render_taxonomy_columns_content' ), 10, 2 );
			}
		}

		// Only if trending_posts feature is actually enabled globally
		if ( in_array( 'trending_posts', $enabled_features ) ) {
			foreach ( $trending_post_types as $post_type ) {
				add_filter( "manage_{$post_type}_posts_columns", array( $this, 'add_views_column' ) );
				add_action( "manage_{$post_type}_posts_custom_column", array( $this, 'render_views_column_content' ), 10, 2 );
				add_filter( "manage_edit-{$post_type}_sortable_columns", array( $this, 'make_views_column_sortable' ) );
			}
			add_action( 'pre_get_posts', array( $this, 'sort_by_views_column' ) );
		}

		// Only if applicant_count feature is actually enabled globally
		if ( in_array( 'applicant_count', $enabled_features ) ) {
			foreach ( $applicant_count_post_types as $post_type ) {
				add_filter( "manage_{$post_type}_posts_columns", array( $this, 'add_applicant_count_column' ) );
				add_action( "manage_{$post_type}_posts_custom_column", array( $this, 'render_applicant_count_column_content' ), 10, 2 );
			}
		}
	}

	public function add_taxonomy_columns( $columns ) {
		$screen = get_current_screen();
		if ( ! $screen || empty( $screen->post_type ) ) {
			return $columns;
		}

		$post_type = $screen->post_type;
		$taxonomies = get_object_taxonomies( $post_type, 'objects' );

		foreach ( $taxonomies as $taxonomy_slug => $taxonomy ) {
			if ( ! $taxonomy->show_ui || 'awpposts_status' === $taxonomy_slug ) {
				continue;
			}
			// Only add if not already present
			if ( ! isset( $columns[ "taxonomy-{$taxonomy_slug}" ] ) ) {
				$columns[ "taxonomy-{$taxonomy_slug}" ] = $taxonomy->label;
			}
		}

		return $columns;
	}

	public function render_taxonomy_columns_content( $column_name, $post_id ) {
		if ( strpos( $column_name, 'taxonomy-' ) !== 0 ) {
			return;
		}

		$taxonomy_slug = str_replace( 'taxonomy-', '', $column_name );
		
		if ( ! taxonomy_exists( $taxonomy_slug ) ) {
			return;
		}

		// WP Core function auto-fetches from cache and builds the comma-separated link list
		$terms_list = get_the_term_list( $post_id, $taxonomy_slug, '', ', ', '' );

		if ( ! $terms_list || is_wp_error( $terms_list ) ) {
			echo '—';
		} else {
			echo wp_kses_post( $terms_list );
		}
	}

	public function add_applicant_count_column( $columns ) {
		// Insert 'awpposts_applicant_count' column before the 'date' column if it exists
		$new_columns = array();
		foreach ( $columns as $key => $title ) {
			if ( 'date' === $key ) {
				$new_columns['awpposts_applicant_count'] = __( 'Applicants', 'awp-post-status-switcher' );
			}
			$new_columns[ $key ] = $title;
		}

		// Fallback if 'date' column wasn't there
		if ( ! isset( $new_columns['awpposts_applicant_count'] ) ) {
			$new_columns['awpposts_applicant_count'] = __( 'Applicants', 'awp-post-status-switcher' );
		}

		return $new_columns;
	}

	public function render_applicant_count_column_content( $column_name, $post_id ) {
		if ( 'awpposts_applicant_count' !== $column_name ) {
			return;
		}

		$count = awpposts_get_post_meta( $post_id, 'awpposts_applicant_count', true );
		if ( '' === $count ) {
			$count = '0';
		}

		echo sprintf(
			'<span class="awpposts-applicant-count-badge" style="display:inline-flex; align-items:center; justify-content:center; gap:4px; font-weight:600; color:#475569; background:#f1f5f9; padding:4px 8px; border-radius:6px;"><span class="dashicons dashicons-groups" style="font-size:16px; width:16px; height:16px; color:#64748b;"></span> %s</span>',
			esc_html( $count )
		);
	}

	public function add_status_column( $columns ) {
		// Insert 'awpposts_features' column before the 'date' column if it exists
		$new_columns = array();
		foreach ( $columns as $key => $title ) {
			if ( 'date' === $key ) {
				$new_columns['awpposts_features'] = __( 'Features', 'awp-post-status-switcher' );
			}
			$new_columns[ $key ] = $title;
		}

		// Fallback if 'date' column wasn't there
		if ( ! isset( $new_columns['awpposts_features'] ) ) {
			$new_columns['awpposts_features'] = __( 'Features', 'awp-post-status-switcher' );
		}

		return $new_columns;
	}

	public function render_status_column_content( $column_name, $post_id ) {
		if ( 'awpposts_features' !== $column_name ) {
			return;
		}

		$nonce = wp_create_nonce( 'awpposts_features_' . $post_id );
		
		$post_type = get_post_type( $post_id );
		$available_features = Awpposts_Feature_Registry::get_features();
		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		$assigned_features = awpposts_get_option( 'awpposts_assigned_features', array() );

		// Find features available for this post type
		$features_for_this_post = array();
		if ( is_array( $assigned_features ) ) {
			foreach ( $assigned_features as $feature_key => $post_types ) {
				// Must be assigned, enabled, and a toggle feature
				if ( in_array( $feature_key, $enabled_features ) && is_array( $post_types ) && in_array( $post_type, $post_types ) ) {
					$feature_data = isset( $available_features[ $feature_key ] ) ? $available_features[ $feature_key ] : null;
					// Exclude taxonomy_columns, radius_search, reading_time, etc
					if ( in_array( $feature_key, array( 'taxonomy_columns', 'applicant_count', 'radius_search', 'reading_time' ) ) ) continue;

					if ( $feature_data && isset( $feature_data['behavior'] ) && in_array( $feature_data['behavior'], array( 'toggle', 'standalone', 'settings_only' ) ) ) {
						$features_for_this_post[ $feature_key ] = $feature_data;
					}
				}
			}
		}

		$active_terms = wp_get_post_terms( $post_id, 'awpposts_status', array( 'fields' => 'slugs' ) );
		if ( is_wp_error( $active_terms ) ) {
			$active_terms = array();
		}

		$displayed_icons = 0;
		foreach ( $features_for_this_post as $key => $data ) {
			if ( in_array( $key, $active_terms ) ) {
				$displayed_icons++;
			}
		}

		$has_features_class = ( $displayed_icons > 0 ) ? 'has-features' : 'has-no-features';
		?>
		<div class="awpposts-column-wrapper <?php echo esc_attr( $has_features_class ); ?>">
			
			<button type="button" class="awpposts-open-modal-btn" 
					data-post-id="<?php echo esc_attr( $post_id ); ?>" 
					data-nonce="<?php echo esc_attr( $nonce ); ?>"
					title="<?php esc_attr_e( 'Manage Features', 'awp-post-status-switcher' ); ?>">
				<span class="dashicons dashicons-screenoptions"></span>
				<?php esc_html_e( 'Manage Settings', 'awp-post-status-switcher' ); ?>
			</button>

			<div class="awpposts-icons">
				<?php
				if ( $displayed_icons > 0 ) {
					$category_colors = array(
						'general'     => '#646970',
						'woocommerce' => '#96588a',
						'realestate'  => '#00a0d2',
						'jobs'        => '#2271b1',
						'directory'   => '#46b450',
						'events'      => '#f56e28',
						'education'   => '#d54e21',
					);

					$active_feature_keys = array();
					foreach ( $features_for_this_post as $key => $data ) {
						if ( in_array( $key, $active_terms ) ) {
							$active_feature_keys[] = $key;
						}
					}

					$max_icons = 4;
					$total_active = count( $active_feature_keys );
					$to_show = array_slice( $active_feature_keys, 0, $max_icons );
					$has_more = $total_active > $max_icons;

					foreach ( $to_show as $key ) {
						$data = $features_for_this_post[ $key ];
						$icon = isset( $data['icon'] ) ? $data['icon'] : 'dashicons-star-filled';
						$label = isset( $data['on'] ) ? $data['on'] : ( isset( $data['single'] ) ? $data['single'] : $key );
						$cat = isset( $data['category'] ) ? $data['category'] : 'general';
						$bg_color = isset( $category_colors[ $cat ] ) ? $category_colors[ $cat ] : '#646970';
						
						$cursor_style = ( 'auto_state_transition' === $key ) ? 'cursor: pointer;' : '';

						echo sprintf( 
							'<span class="awpposts-icon-badge awpposts-badge-%s" data-feature="%s" data-post-id="%d" style="background-color: %s; %s" title="%s"><span class="dashicons %s"></span></span>',
							esc_attr( $key ),
							esc_attr( $key ),
							$post_id,
							esc_attr( $bg_color ),
							esc_attr( $cursor_style ),
							esc_attr( $label ),
							esc_attr( $icon )
						);
					}

					if ( $has_more ) {
						$more_count = $total_active - $max_icons;
						echo sprintf(
							'<span class="awpposts-plus-badge" title="%s">+%d</span>',
							esc_attr( sprintf( __( '%d more features active', 'awp-post-status-switcher' ), $more_count ) ),
							$more_count
						);
					}
				}
				?>
			</div>
			
		</div>
		<?php
	}

	public function render_modal_template() {
		$screen = get_current_screen();
		// Only render modal if we're on an edit screen
		if ( ! $screen || 'edit' !== $screen->base ) {
			return;
		}
		?>
		<div id="awpposts-features-modal" class="awpposts-modal-overlay" style="display: none;">
			<div class="awpposts-modal-container">
				<div class="awpposts-modal-header">
					<h2 class="awpposts-modal-title"><?php esc_html_e( 'Manage Post Features', 'awp-post-status-switcher' ); ?></h2>
					<button type="button" class="awpposts-modal-close" aria-label="<?php esc_attr_e( 'Close', 'awp-post-status-switcher' ); ?>">
						<span class="dashicons dashicons-no-alt"></span>
					</button>
				</div>
				<div class="awpposts-modal-body" id="awpposts-modal-content">
					<!-- Content loaded via AJAX -->
					<div class="awpposts-modal-loading">
						<span class="spinner is-active"></span>
						<p><?php esc_html_e( 'Loading features...', 'awp-post-status-switcher' ); ?></p>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	public function register_bulk_actions( $bulk_actions ) {
		$screen = get_current_screen();
		if ( ! $screen || empty( $screen->post_type ) ) {
			return $bulk_actions;
		}
		
		$post_type = $screen->post_type;
		$available_features = Awpposts_Feature_Registry::get_features();
		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		$assigned_features = awpposts_get_option( 'awpposts_assigned_features', array() );
		
		if ( isset( $assigned_features ) && is_array( $assigned_features ) ) {
			foreach ( $assigned_features as $feature_key => $post_types ) {
				if ( in_array( $feature_key, $enabled_features ) && is_array( $post_types ) && in_array( $post_type, $post_types ) ) {
					// Exclude non-status features from bulk actions
					if ( in_array( $feature_key, array( 'taxonomy_columns', 'applicant_count', 'radius_search', 'reading_time', 'trending_posts' ) ) ) {
						continue;
					}

					$feature_data = isset( $available_features[ $feature_key ] ) ? $available_features[ $feature_key ] : null;
					if ( $feature_data && isset( $feature_data['behavior'] ) && in_array( $feature_data['behavior'], array( 'toggle', 'standalone' ) ) ) {
						$label = isset( $feature_data['short'] ) ? $feature_data['short'] : $feature_key;
						$bulk_actions[ 'awpposts_add_' . $feature_key ] = sprintf( __( 'Set Feature: %s', 'awp-post-status-switcher' ), $label );
						$bulk_actions[ 'awpposts_remove_' . $feature_key ] = sprintf( __( 'Remove Feature: %s', 'awp-post-status-switcher' ), $label );
					}
				}
			}
		}

		return $bulk_actions;
	}

	public function handle_bulk_actions( $redirect_to, $doaction, $post_ids ) {
		if ( 0 === strpos( $doaction, 'awpposts_add_' ) || 0 === strpos( $doaction, 'awpposts_remove_' ) ) {
			$action_type = ( 0 === strpos( $doaction, 'awpposts_add_' ) ) ? 'add' : 'remove';
			$feature_key = sanitize_text_field( str_replace( array( 'awpposts_add_', 'awpposts_remove_' ), '', $doaction ) );

			$excluded = array(
				'taxonomy_columns',
				'applicant_count',
				'radius_search',
				'reading_time',
				'trending_posts',
				'smart_related_posts',
				'auto_state_transition',
				'jet_cpt_drafting',
				'event_expiration_logic',
			);
			$available_features = Awpposts_Feature_Registry::get_features();
			$enabled_features   = Awpposts_Feature_Registry::get_enabled_features();
			if (
				in_array( $feature_key, $excluded, true )
				|| ! is_array( $enabled_features )
				|| ! in_array( $feature_key, $enabled_features, true )
				|| ! isset( $available_features[ $feature_key ]['behavior'] )
				|| ! in_array( $available_features[ $feature_key ]['behavior'], array( 'toggle', 'standalone' ), true )
			) {
				return $redirect_to;
			}

			$editable_ids = array();
			foreach ( (array) $post_ids as $post_id ) {
				$post_id = absint( $post_id );
				if ( $post_id && current_user_can( 'edit_post', $post_id ) ) {
					$editable_ids[] = $post_id;
				}
			}

			if ( empty( $editable_ids ) ) {
				return $redirect_to;
			}

			if ( 'add' === $action_type && ! term_exists( $feature_key, 'awpposts_status' ) ) {
				wp_insert_term( $feature_key, 'awpposts_status' );
			}

			$modified_count = 0;
			foreach ( $editable_ids as $post_id ) {
				if ( 'add' === $action_type ) {
					wp_set_object_terms( $post_id, $feature_key, 'awpposts_status', true );
					update_post_meta( $post_id, '_awpposts_time_' . $feature_key, time() );
				} else {
					wp_remove_object_terms( $post_id, $feature_key, 'awpposts_status' );
					delete_post_meta( $post_id, '_awpposts_time_' . $feature_key );
				}
				clean_post_cache( $post_id );
				do_action( 'awpposts_feature_toggled', $post_id, $feature_key, 'add' === $action_type );
				$modified_count++;
			}
			
			$redirect_to = add_query_arg(
				array(
					'awpposts_bulk_action_done' => $modified_count,
					'awpposts_bulk_type'        => $action_type,
					'awpposts_bulk_feature'     => $feature_key
				),
				$redirect_to 
			);
		}
		
		return $redirect_to;
	}

	public function add_views_column( $columns ) {
		$columns['awpposts_views'] = __( 'Views 👁️', 'awp-post-status-switcher' );
		return $columns;
	}

	public function render_views_column_content( $column_name, $post_id ) {
		if ( 'awpposts_views' === $column_name ) {
			$settings = awpposts_get_option( 'awpposts_feature_extra_settings', array() );
			$source = isset( $settings['trending_posts']['trending_source'] ) ? $settings['trending_posts']['trending_source'] : 'auto';

			if ( 'builtin' === $source ) {
				global $wpdb;
				$table_name = esc_sql( $wpdb->prefix . 'awpposts_trending' );
				
				// Bulletproof Bulk Cache: Fetches all posts in the current loop without falling into early-execution traps
				static $bulk_views = array();
				
				if ( ! isset( $bulk_views[ $post_id ] ) ) {
					global $wp_query;
					$post_ids = array();
					
					if ( ! empty( $wp_query->posts ) ) {
						$post_ids = array_map( 'absint', wp_list_pluck( $wp_query->posts, 'ID' ) );
					}
					
					// Fallback: If global query is missing or post isn't in it, fetch just this one post
					if ( empty( $post_ids ) || ! in_array( (int) $post_id, $post_ids, true ) ) {
						$post_ids = array( absint( $post_id ) );
					}
					
					$placeholders = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );
					$query = $wpdb->prepare( "SELECT post_id, total_views FROM `{$table_name}` WHERE post_id IN ($placeholders)", $post_ids );
					$results = $wpdb->get_results( $query );
					
					if ( is_array( $results ) ) {
						foreach ( $results as $row ) {
							$bulk_views[ $row->post_id ] = absint( $row->total_views );
						}
					}
					
					// Mark missing posts as 0 so we don't re-query them
					foreach ( $post_ids as $pid ) {
						if ( ! isset( $bulk_views[ $pid ] ) ) {
							$bulk_views[ $pid ] = 0;
						}
					}
				}
				
				$views = $bulk_views[ $post_id ];
				
				// Real-time Object Cache Resolution: Show pending views instantly before the 1-hour cron runs
				if ( wp_using_ext_object_cache() ) {
					$pending = wp_cache_get( 'awp_pending_trending_views_' . $post_id, 'awpposts_trending' );
					if ( false !== $pending ) {
						$views += absint( $pending );
					}
				}

				$views = empty( $views ) ? '' : $views;
			} else {
				$meta_key = Awpposts_View_Tracker::get_view_meta_key();
				$views = get_post_meta( $post_id, $meta_key, true );
			}
			
			if ( '' === $views || 0 === (int) $views ) {
				echo '<span style="color:#94a3b8; font-size:12px;">' . esc_html__( '0', 'awp-post-status-switcher' ) . '</span>';
			} else {
				echo '<strong>' . esc_html( number_format_i18n( absint( $views ) ) ) . '</strong>';
			}
		}
	}

	public function make_views_column_sortable( $columns ) {
		$columns['awpposts_views'] = 'awpposts_views';
		return $columns;
	}

	public function sort_by_views_column( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		$orderby = $query->get( 'orderby' );

		if ( 'awpposts_views' === $orderby ) {
			$settings = awpposts_get_option( 'awpposts_feature_extra_settings', array() );
			$source = isset( $settings['trending_posts']['trending_source'] ) ? $settings['trending_posts']['trending_source'] : 'auto';

			if ( 'builtin' === $source ) {
				$query->set( 'awpposts_admin_trending_sort', true );
			} else {
				$meta_key = Awpposts_View_Tracker::get_view_meta_key();
				$query->set( 'meta_key', $meta_key );
				$query->set( 'orderby', 'meta_value_num' );
			}
		}
	}

	public function admin_notices() {
		$bulk_action_done = isset( $_REQUEST['awpposts_bulk_action_done'] ) ? intval( wp_unslash( $_REQUEST['awpposts_bulk_action_done'] ) ) : 0;
		if ( ! empty( $bulk_action_done ) ) {
			$count = $bulk_action_done;
			$type  = isset( $_REQUEST['awpposts_bulk_type'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['awpposts_bulk_type'] ) ) : '';
			$feat  = isset( $_REQUEST['awpposts_bulk_feature'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['awpposts_bulk_feature'] ) ) : '';
			
			$available = Awpposts_Feature_Registry::get_features();
			$label = isset( $available[ $feat ]['short'] ) ? $available[ $feat ]['short'] : $feat;

			$action_text = ( 'add' === $type ) ? 'added' : 'removed';

			echo '<div id="message" class="updated notice notice-success is-dismissible"><p>' .
				esc_html(
					sprintf(
						/* translators: 1: action (added/removed), 2: feature label, 3: post count */
						__( 'Successfully %1$s the "%2$s" feature for %3$d posts.', 'awp-post-status-switcher' ),
						$action_text,
						$label,
						$count
					)
				) . '</p></div>';
		}
	}
}

