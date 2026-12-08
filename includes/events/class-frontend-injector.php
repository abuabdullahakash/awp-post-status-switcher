<?php
/**
 * Frontend Injector
 * 
 * Injects post expiration times into the frontend JS context for real-time visitor-local evaluation.
 * Also provides a lightweight AJAX endpoint for infinite-scroll/AJAX rehydration.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Awpposts_Frontend_Injector {

	/**
	 * Stores the post IDs rendered on the current page.
	 *
	 * @var array
	 */
	private static $rendered_posts = array();

	/**
	 * Check whether any real-time expiration feature is enabled.
	 *
	 * @return bool
	 */
	private static function is_realtime_feature_active() {
		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		if ( ! is_array( $enabled_features ) ) {
			return false;
		}
		return in_array( 'auto_state_transition', $enabled_features, true )
			|| in_array( 'event_expiration_logic', $enabled_features, true );
	}

	/**
	 * Initialize hooks.
	 */
	public static function init() {
		// AJAX Endpoint for JS Rehydration
		add_action( 'wp_ajax_awpposts_get_expirations', array( __CLASS__, 'ajax_get_expirations' ) );
		add_action( 'wp_ajax_nopriv_awpposts_get_expirations', array( __CLASS__, 'ajax_get_expirations' ) );

		// Only run collection on frontend
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}

		// Collect post IDs as they are rendered in any loop
		add_action( 'the_post', array( __CLASS__, 'collect_post_id' ) );

		// Inject the JSON data into the footer
		add_action( 'wp_footer', array( __CLASS__, 'inject_expiration_data' ), 99 );
	}

	/**
	 * Collect post ID when setup_postdata is called.
	 *
	 * @param WP_Post $post
	 */
	public static function collect_post_id( $post ) {
		if ( isset( $post->ID ) && self::is_realtime_feature_active() ) {
			self::$rendered_posts[ (int) $post->ID ] = true;
		}
	}

	/**
	 * Retrieve expirations for an array of post IDs.
	 *
	 * @param array $post_ids Array of integers.
	 * @return array Associative array of post_id => timestamp
	 */
	private static function get_expirations_for_posts( $post_ids ) {
		global $wpdb;
		$expirations = array();

		if ( empty( $post_ids ) || ! self::is_realtime_feature_active() ) {
			return $expirations;
		}

		$post_ids = array_values( array_unique( array_filter( array_map( 'absint', $post_ids ) ) ) );
		if ( empty( $post_ids ) ) {
			return $expirations;
		}

		$chunks = array_chunk( $post_ids, 500 );

		foreach ( $chunks as $chunk ) {
			if ( function_exists( '_prime_post_caches' ) ) {
				_prime_post_caches( $chunk, false, false );
			}

			// Security: Only expose expiration data/tokens for published, non-password-protected posts.
			$public_chunk = array();
			foreach ( $chunk as $pid ) {
				if ( 'publish' === get_post_status( $pid ) && ! post_password_required( $pid ) ) {
					$public_chunk[] = $pid;
				}
			}

			if ( empty( $public_chunk ) ) {
				continue;
			}

			$chunk = $public_chunk;

			// PRE-CACHE: Fix N+1 Query Issue
			// Load all post meta for this chunk into the WP Object Cache with 1 query.
			// This prevents `Awpposts_Events_Rule_Resolver::get_rule_for_post()` from triggering 4 queries per post.
			update_meta_cache( 'post', $chunk );
			
			// Load terms into cache if function exists (WP 6.1+)
			if ( function_exists('update_object_term_cache') ) {
				$post_types = get_post_types( array( 'public' => true ) );
				update_object_term_cache( $chunk, $post_types );
			}

			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			
			// Auto State Transition Time (_awpposts_ast_time)
			$meta_query = $wpdb->prepare(
				"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_awpposts_ast_time' AND post_id IN ($placeholders)",
				...$chunk
			);
			$meta_results = $wpdb->get_results( $meta_query );
			
			foreach ( $meta_results as $row ) {
				$val = $row->meta_value;
				$timestamp = false;
				if ( is_numeric( $val ) ) {
					$timestamp = (int) $val;
				} else {
					try {
						$dt = new DateTimeImmutable( $val, new DateTimeZone('UTC') );
						$timestamp = $dt->getTimestamp();
					} catch ( Exception $e ) {
						// Invalid date string
					}
				}
				
				if ( $timestamp ) {
					$token = get_post_meta( $row->post_id, '_awpposts_ast_token', true );
					$expirations[ $row->post_id ] = array(
						'time'  => $timestamp,
						'type'  => 'ast',
						'token' => $token
					);
				}
			}

			// Event Expiration Time from Index Table
			$table_name = esc_sql( $wpdb->prefix . 'awpposts_events_index' );
			// Check option instead of SHOW TABLES for performance
			if ( get_option( 'awpposts_events_db_version' ) ) {
				$event_query = $wpdb->prepare(
					"SELECT post_id, end_time FROM {$table_name} WHERE end_time IS NOT NULL AND post_id IN ($placeholders)",
					...$chunk
				);
				// Suppress errors just in case table creation is pending
				$suppress = $wpdb->suppress_errors();
				$event_results = $wpdb->get_results( $event_query );
				$wpdb->suppress_errors( $suppress );

				if ( $event_results ) {
					foreach ( $event_results as $row ) {
						try {
							$dt = new DateTimeImmutable( $row->end_time, new DateTimeZone('UTC') );
							
							// Only add if it's not already in expirations (AST takes precedence)
							if ( ! isset( $expirations[ $row->post_id ] ) ) {
								$rule = Awpposts_Events_Rule_Resolver::get_rule_for_post( $row->post_id );
								$expirations[ $row->post_id ] = array(
									'time' => $dt->getTimestamp(),
									'type' => 'event',
									'rule' => $rule
								);
							}
						} catch ( Exception $e ) {
							// Invalid date string
						}
					}
				}
			}
		}

		return $expirations;
	}

	/**
	 * Fetch expiration times for collected posts and inject into JS.
	 */
	public static function inject_expiration_data() {
		if ( empty( self::$rendered_posts ) || ! self::is_realtime_feature_active() ) {
			return;
		}

		$post_ids = array_keys( self::$rendered_posts );
		$expirations = self::get_expirations_for_posts( $post_ids );
		if ( empty( $expirations ) ) {
			return;
		}

		$inline_js = '/* AWP Posts Status Switcher Real-Time Expirations */' . "\n"
			. 'window.awpposts_realtime_expirations = ' . wp_json_encode( $expirations, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';';

		if ( function_exists( 'wp_print_inline_script_tag' ) ) {
			wp_print_inline_script_tag( $inline_js );
		} else {
			echo '<script type="text/javascript">' . $inline_js . '</script>';
		}
	}

	/**
	 * AJAX endpoint to fetch expirations for dynamically loaded posts.
	 */
	public static function ajax_get_expirations() {
		// Removed strict WP Nonce validation for this endpoint.
		// Rationale: Since this endpoint only fetches public timestamp data and does not modify the database,
		// strict nonces cause AJAX requests to fail when full-page caching (like WP Rocket) is used,
		// as the nonce expires in the HTML while the page remains cached.
		// Security is maintained by strictly typecasting post_ids and enforcing a maximum array length.

		if ( empty( $_POST['post_ids'] ) || ! is_array( $_POST['post_ids'] ) ) {
			wp_send_json_success( array() );
		}

		// Security: Hard limit to prevent Denial of Service (DoS) attacks
		if ( count( $_POST['post_ids'] ) > 200 ) {
			wp_send_json_error( 'Request exceeds maximum allowed IDs.' );
		}

		$raw_ids = array_map( 'intval', wp_unslash( $_POST['post_ids'] ) );
		$post_ids = array_filter( $raw_ids );

		$expirations = self::get_expirations_for_posts( $post_ids );

		wp_send_json_success( $expirations );
	}
}
