<?php
/**
 * Reading Time Migration & Admin Rebuild Tool
 * Handles chunked background processing to backfill word counts for existing posts.
 *
 * @package AWP_Post_Status_Switcher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Reading_Time_Migration {

	const ASYNC_HOOK = 'awpposts_reading_time_migration_batch';
	const BATCH_SIZE = 500;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_tools_page' ) );
		add_action( 'admin_post_awpposts_trigger_rt_migration', array( __CLASS__, 'handle_manual_trigger' ) );
		add_action( self::ASYNC_HOOK, array( __CLASS__, 'process_batch' ) );
		
		// Auto trigger on update if not done
		add_action( 'admin_init', array( __CLASS__, 'auto_trigger_migration' ) );
	}

	/**
	 * Add Rebuild tool to the Tools menu.
	 */
	public static function add_tools_page() {
		add_management_page(
			__( 'AWP Reading Time Rebuild', 'awp-post-status-switcher' ),
			__( 'AWP Reading Time Rebuild', 'awp-post-status-switcher' ),
			'manage_options',
			'awpposts-rt-rebuild',
			array( __CLASS__, 'render_tools_page' )
		);
	}

	public static function render_tools_page() {
		$status = get_option( 'awpposts_rt_migration_status', 'not_started' );
		$offset = get_option( 'awpposts_rt_migration_offset', 0 );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'AWP Reading Time Rebuild', 'awp-post-status-switcher' ); ?></h1>
			<p><?php esc_html_e( 'This tool calculates and stores word counts for all existing posts to optimize frontend reading time performance. This runs in the background and is safe for sites with 1,000,000+ posts.', 'awp-post-status-switcher' ); ?></p>
			
			<div class="card" style="max-width: 600px; margin-top: 20px;">
				<h3><?php esc_html_e( 'Migration Status', 'awp-post-status-switcher' ); ?></h3>
				<p><strong><?php esc_html_e( 'Status:', 'awp-post-status-switcher' ); ?></strong> <?php echo esc_html( strtoupper( $status ) ); ?></p>
				<p><strong><?php esc_html_e( 'Processed Posts:', 'awp-post-status-switcher' ); ?></strong> <?php echo esc_html( $offset ); ?></p>
				
				<?php if ( 'in_progress' === $status ) : ?>
					<p><em><?php esc_html_e( 'Migration is currently running in the background. Please wait...', 'awp-post-status-switcher' ); ?></em></p>
				<?php else : ?>
					<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
						<?php wp_nonce_field( 'awpposts_trigger_rt_migration', 'awp_rt_mig_nonce' ); ?>
						<input type="hidden" name="action" value="awpposts_trigger_rt_migration">
						<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Start Background Rebuild', 'awp-post-status-switcher' ); ?></button></p>
					</form>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	public static function handle_manual_trigger() {
		$nonce = isset( $_POST['awp_rt_mig_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['awp_rt_mig_nonce'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || empty( $nonce ) || ! wp_verify_nonce( $nonce, 'awpposts_trigger_rt_migration' ) ) {
			wp_die( 'Unauthorized' );
		}

		self::trigger_migration();
		
		wp_safe_redirect( admin_url( 'tools.php?page=awpposts-rt-rebuild&started=1' ) );
		exit;
	}

	public static function auto_trigger_migration() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		if ( ! is_array( $enabled_features ) || ! in_array( 'reading_time', $enabled_features, true ) ) {
			return;
		}

		$assigned   = awpposts_get_option( 'awpposts_assigned_features', array() );
		$post_types = isset( $assigned['reading_time'] ) ? array_filter( (array) $assigned['reading_time'] ) : array();
		if ( empty( $post_types ) ) {
			return;
		}

		$status = get_option( 'awpposts_rt_migration_status', 'not_started' );
		if ( 'not_started' === $status ) {
			self::trigger_migration();
		}
	}

	private static function trigger_migration() {
		update_option( 'awpposts_rt_migration_status', 'in_progress' );
		update_option( 'awpposts_rt_migration_offset', 0 );

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::ASYNC_HOOK );
		} else {
			wp_schedule_single_event( time(), self::ASYNC_HOOK );
		}
	}

	/**
	 * Process a single batch of posts.
	 */
	public static function process_batch() {
		$status = get_option( 'awpposts_rt_migration_status', 'not_started' );
		if ( 'completed' === $status ) {
			return;
		}

		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		if ( ! is_array( $enabled_features ) || ! in_array( 'reading_time', $enabled_features, true ) ) {
			// If feature is not enabled, mark as complete to avoid looping
			update_option( 'awpposts_rt_migration_status', 'completed' );
			return;
		}

		$assigned   = awpposts_get_option( 'awpposts_assigned_features', array() );
		$post_types = isset( $assigned['reading_time'] ) ? array_values( array_filter( array_map( 'sanitize_key', (array) $assigned['reading_time'] ) ) ) : array();

		if ( empty( $post_types ) ) {
			update_option( 'awpposts_rt_migration_status', 'completed' );
			return;
		}

		$offset = (int) get_option( 'awpposts_rt_migration_offset', 0 );

		global $wpdb;

		// Get posts that do not have the meta key yet using LEFT JOIN + prepared placeholders
		$type_placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
		$query_params      = array_merge( $post_types, array( self::BATCH_SIZE ) );

		$query = $wpdb->prepare(
			"SELECT p.ID, p.post_content
			FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->postmeta} pm ON ( p.ID = pm.post_id AND pm.meta_key = '_awpposts_word_count' )
			WHERE p.post_type IN ($type_placeholders)
			AND p.post_status = 'publish'
			AND pm.post_id IS NULL
			ORDER BY p.ID ASC
			LIMIT %d",
			$query_params
		);

		$posts = $wpdb->get_results( $query );

		if ( empty( $posts ) ) {
			// All done
			update_option( 'awpposts_rt_migration_status', 'completed' );
			return;
		}

		foreach ( $posts as $p ) {
			$word_count = Awpposts_Reading_Time_Manager::count_words( $p->post_content );
			update_post_meta( $p->ID, '_awpposts_word_count', (int) $word_count );
		}

		// Update offset (not strictly needed since we filter out existing meta, but good for reporting progress)
		update_option( 'awpposts_rt_migration_offset', $offset + count( $posts ) );

		// Schedule next batch
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::ASYNC_HOOK );
		} else {
			wp_schedule_single_event( time() + 5, self::ASYNC_HOOK );
		}
	}
}
