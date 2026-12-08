<?php
/**
 * JetEngine CPT Drafting Feature
 *
 * Allows drafting of JetEngine Custom Post Types so they are disabled.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Awpposts_Jet_CPT_Drafting {

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		if ( ! is_array( $enabled_features ) || ! in_array( 'jet_cpt_drafting', $enabled_features, true ) ) {
			return;
		}

		// Unregister drafted CPTs just in case JetEngine processed them
		add_action( 'wp_loaded', array( $this, 'unregister_drafted_cpts' ), 20 );
		
		// Filter out draft CPTs so JetEngine doesn't register them.
		add_filter( 'jet-engine/post-types/items-for-register', array( $this, 'filter_draft_cpts_from_registration' ) );
		add_filter( 'jet-engine/taxonomies/items-for-register', array( $this, 'filter_draft_cpts_from_registration' ) );
		
		// Render our native UI in the Settings page instead of hacking JetEngine's Vue UI
		add_action( 'awpposts_after_feature_settings_jet_cpt_drafting', array( $this, 'render_settings_ui' ) );
		
		// Handle saving our custom UI via the settings form
		add_action( 'admin_init', array( $this, 'save_drafted_cpts' ) );
 
		// Hide drafted CPTs from frontend queries explicitly
		if ( ! is_admin() || wp_doing_ajax() ) {
			add_action( 'pre_get_posts', array( $this, 'hide_drafted_cpts_frontend' ), 99 );
		}
	}

	public function unregister_drafted_cpts() {
		$drafted_cpts = awpposts_get_option( 'awpposts_jet_drafted_cpts', array() );
		if ( empty( $drafted_cpts ) || ! is_array( $drafted_cpts ) ) {
			return;
		}

		foreach ( $drafted_cpts as $slug => $data ) {
			if ( post_type_exists( $slug ) ) {
				unregister_post_type( $slug );
			}
			if ( taxonomy_exists( $slug ) ) {
				unregister_taxonomy( $slug );
			}
		}
	}

	public function hide_drafted_cpts_frontend( $query ) {
		$drafted_cpts = awpposts_get_option( 'awpposts_jet_drafted_cpts', array() );
		if ( empty( $drafted_cpts ) || ! is_array( $drafted_cpts ) ) {
			return;
		}

		$drafted_slugs = array_keys( $drafted_cpts );
		$requested_pt = $query->get( 'post_type' );

		if ( empty( $requested_pt ) ) {
			if ( $query->is_search() && $query->is_main_query() ) {
				$searchable_types = get_post_types( array( 'exclude_from_search' => false ) );
				$query->set( 'post_type', array_diff( $searchable_types, $drafted_slugs ) );
			}
		} elseif ( 'any' === $requested_pt ) {
			$all_types = get_post_types();
			$query->set( 'post_type', array_diff( $all_types, $drafted_slugs ) );
		} else {
			if ( is_string( $requested_pt ) && in_array( $requested_pt, $drafted_slugs, true ) ) {
				$query->set( 'post__in', array( 0 ) );
			} elseif ( is_array( $requested_pt ) ) {
				$new_pt = array_diff( $requested_pt, $drafted_slugs );
				if ( empty( $new_pt ) ) {
					$query->set( 'post__in', array( 0 ) );
				} else {
					$query->set( 'post_type', $new_pt );
				}
			}
		}
	}

	public function filter_draft_cpts_from_registration( $items ) {
		if ( ! is_array( $items ) ) {
			return $items;
		}

		$drafted_cpts = awpposts_get_option( 'awpposts_jet_drafted_cpts', array() );
		if ( empty( $drafted_cpts ) || ! is_array( $drafted_cpts ) ) {
			return $items;
		}

		$cleaned_items = array();
		foreach ( $items as $item ) {
			$id = isset( $item['id'] ) ? $item['id'] : 0;
			$slug = isset( $item['slug'] ) ? $item['slug'] : '';
			
			$is_draft = false;
			if ( ! empty( $slug ) && isset( $drafted_cpts[ $slug ] ) ) {
				$is_draft = true;
			} elseif ( $id ) {
				foreach ( $drafted_cpts as $d_slug => $data ) {
					if ( isset( $data['id'] ) && $data['id'] == $id ) {
						$is_draft = true;
						break;
					}
				}
			}

			if ( ! $is_draft ) {
				$cleaned_items[] = $item;
			}
		}

		return $cleaned_items;
	}

	/**
	 * Renders the custom JetEngine CPT selector in our plugin's dashboard
	 */
	public function render_settings_ui() {
		global $wpdb;
		
		$table = $wpdb->prefix . 'jet_post_types';
		$jet_cpts = array();
		
		if ( $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) ) === $table ) {
			$cache_key = 'awpposts_jet_post_types';
			$jet_cpts  = wp_cache_get( $cache_key, 'awpposts' );
			if ( false === $jet_cpts ) {
				$table_escaped = esc_sql( $table );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$jet_cpts = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT id, slug, labels FROM `{$table_escaped}` WHERE `status` = %s",
						'publish'
					),
					ARRAY_A
				);
				wp_cache_set( $cache_key, $jet_cpts, 'awpposts', HOUR_IN_SECONDS );
			}
		}
		
		$drafted_cpts = awpposts_get_option( 'awpposts_jet_drafted_cpts', array() );
		if ( ! is_array( $drafted_cpts ) ) $drafted_cpts = array();
		
		$drafted_slugs = array_keys( $drafted_cpts );

		// JS handler for confirmation popup is enqueued via wp_add_inline_script in class-settings.php
		?>
		<div class="awpposts-extra-settings-container" style="margin-top:20px; border-top:1px solid #e2e8f0; padding-top:15px; background: #fff; border-radius: 8px;">
			<h4 style="margin:0 0 10px 0; font-size:14px; font-weight:600; color:#1e293b; display:flex; align-items:center; gap:6px;">
				<span class="dashicons dashicons-database"></span> <?php esc_html_e( 'Select JetEngine CPTs to Draft:', 'awp-post-status-switcher' ); ?>
			</h4>
			<p style="font-size:13px; color:#64748b; margin-bottom: 15px;">
				<?php esc_html_e( 'Check the boxes below to instantly Draft/Disable specific JetEngine Custom Post Types. They will remain securely in your database but will be temporarily deactivated across your site.', 'awp-post-status-switcher' ); ?>
			</p>
			
			<input type="hidden" name="awpposts_jet_draft_selection_submitted" value="1">

			<?php if ( empty( $jet_cpts ) ) : ?>
				<p style="color:#ef4444; font-size:13px; font-weight:500;"><?php esc_html_e( 'No JetEngine Custom Post Types found in the database. Please create one in JetEngine first.', 'awp-post-status-switcher' ); ?></p>
			<?php else : ?>
				<div class="awpposts-pill-grid" style="display:grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap:10px;">
					<?php foreach ( $jet_cpts as $cpt ) : 
						$labels = maybe_unserialize( $cpt['labels'] );
						$name = ( is_array( $labels ) && ! empty( $labels['name'] ) ) ? $labels['name'] : $cpt['slug'];
						$is_checked = in_array( $cpt['slug'], $drafted_slugs, true );
					?>
						<label class="awpposts-pill-label" style="display:flex; align-items:center; gap:8px; padding:10px; border:1px solid <?php echo esc_attr( $is_checked ? '#ef4444' : '#e2e8f0' ); ?>; border-radius:6px; cursor:pointer; background: <?php echo esc_attr( $is_checked ? '#fef2f2' : '#f8fafc' ); ?>; transition: all 0.2s;">
							<input type="checkbox" name="awpposts_jet_draft_selection[<?php echo esc_attr( $cpt['slug'] ); ?>]" value="<?php echo absint( $cpt['id'] ); ?>" class="awpposts-je-draft-cb" data-name="<?php echo esc_attr($name); ?>" <?php checked( $is_checked, true ); ?>>
							<span style="font-size:13px; font-weight:500; color:#0f172a;">
								<?php echo esc_html( $name ); ?> 
								<em style="color:#94a3b8; font-size:11px; font-style:normal;">(<?php echo esc_html( $cpt['slug'] ); ?>)</em>
							</span>
							<?php if ( $is_checked ) : ?>
								<span style="margin-left:auto; background:#ef4444; color:#fff; font-size:10px; padding:2px 6px; border-radius:4px;">Drafted</span>
							<?php endif; ?>
						</label>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Hooked into admin_init to intercept 'awpposts_jet_draft_selection' from $_POST and save to options independently.
	 */
	public function save_drafted_cpts() {
		// Only run if the settings form is being submitted
		$option_page = isset( $_POST['option_page'] ) ? sanitize_text_field( wp_unslash( $_POST['option_page'] ) ) : '';
		if ( 'awpposts_options_group' === $option_page && isset( $_POST['awpposts_jet_draft_selection_submitted'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) return;
			check_admin_referer( 'awpposts_options_group-options' );

			$selections = isset( $_POST['awpposts_jet_draft_selection'] ) ? wp_unslash( $_POST['awpposts_jet_draft_selection'] ) : array();
			if ( is_array( $selections ) ) {
				$drafted_cpts = array();
				
				foreach ( $selections as $slug => $id ) {
					$clean_slug = sanitize_key( $slug );
					if ( '' === $clean_slug ) {
						continue;
					}
					$drafted_cpts[ $clean_slug ] = array(
						'id' => absint( $id ),
						'time' => current_time( 'mysql' )
					);
				}
				
				update_option( 'awpposts_jet_drafted_cpts', $drafted_cpts );
			} else {
				// If submitted but no selection, it means they unchecked all
				update_option( 'awpposts_jet_drafted_cpts', array() );
			}
		}
	}
}

