<?php
/**
 * Trending Database Migration & Admin Rebuild Tool
 * Handles chunked background processing to backfill trending scores and migrate postmeta views.
 *
 * @package AWP_Post_Status_Switcher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Trending_Migration {

	const ASYNC_HOOK = 'awpposts_trending_migration_batch';
	const BATCH_SIZE = 500;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_tools_page' ) );
		add_action( 'admin_post_awpposts_trigger_migration', array( __CLASS__, 'handle_manual_trigger' ) );
		add_action( self::ASYNC_HOOK, array( __CLASS__, 'process_batch' ) );
		
		// Auto trigger on update if not done
		add_action( 'admin_init', array( __CLASS__, 'auto_trigger_migration' ) );
	}

	/**
	 * Add Rebuild tool to the Tools menu.
	 */
	public static function add_tools_page() {
		add_management_page(
			__( 'AWP Trending Rebuild', 'awp-post-status-switcher' ),
			__( 'AWP Trending Rebuild', 'awp-post-status-switcher' ),
			'manage_options',
			'awpposts-trending-rebuild',
			array( __CLASS__, 'render_tools_page' )
		);
	}

	public static function render_tools_page() {
		$status = get_option( 'awpposts_trending_migration_status', 'not_started' );
		$offset = get_option( 'awpposts_trending_migration_offset', 0 );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'AWP Trending Database Rebuild', 'awp-post-status-switcher' ); ?></h1>
			<p><?php esc_html_e( 'This tool backfills trending scores and views from postmeta into the optimized custom table. This runs in the background and is safe for sites with 1,000,000+ posts.', 'awp-post-status-switcher' ); ?></p>
			
			<div class="card" style="max-width: 600px; margin-top: 20px;">
				<h3><?php esc_html_e( 'Migration Status', 'awp-post-status-switcher' ); ?></h3>
				<p><strong><?php esc_html_e( 'Status:', 'awp-post-status-switcher' ); ?></strong> <?php echo esc_html( strtoupper( $status ) ); ?></p>
				<p><strong><?php esc_html_e( 'Processed Posts:', 'awp-post-status-switcher' ); ?></strong> <?php echo esc_html( $offset ); ?></p>
				
				<?php if ( 'in_progress' === $status ) : ?>
					<p><em><?php esc_html_e( 'Migration is currently running in the background. Please wait...', 'awp-post-status-switcher' ); ?></em></p>
				<?php else : ?>
					<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
						<?php wp_nonce_field( 'awpposts_trigger_migration', 'awp_mig_nonce' ); ?>
						<input type="hidden" name="action" value="awpposts_trigger_migration">
						<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Start Background Rebuild', 'awp-post-status-switcher' ); ?></button></p>
					</form>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	public static function handle_manual_trigger() {
		$nonce = isset( $_POST['awp_mig_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['awp_mig_nonce'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || empty( $nonce ) || ! wp_verify_nonce( $nonce, 'awpposts_trigger_migration' ) ) {
			wp_die( 'Unauthorized' );
		}

		self::trigger_migration();
		
		wp_safe_redirect( admin_url( 'tools.php?page=awpposts-trending-rebuild&started=1' ) );
		exit;
	}

	public static function auto_trigger_migration() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		if ( ! is_array( $enabled_features ) || ! in_array( 'trending_posts', $enabled_features, true ) ) {
			return;
		}
		$assigned      = awpposts_get_option( 'awpposts_assigned_features', array() );
		$tracked_types = isset( $assigned['trending_posts'] ) ? array_filter( (array) $assigned['trending_posts'] ) : array();
		if ( empty( $tracked_types ) ) {
			return;
		}

		$status = get_option( 'awpposts_trending_migration_status', 'not_started' );
		if ( 'not_started' === $status ) {
			self::trigger_migration();
		}
	}

	private static function trigger_migration() {
		update_option( 'awpposts_trending_migration_status', 'in_progress' );
		update_option( 'awpposts_trending_migration_offset', 0 );
		update_option( 'awpposts_trending_migration_last_id', 0 );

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
		global $wpdb;
		$status = get_option( 'awpposts_trending_migration_status', 'not_started' );
		
		if ( 'in_progress' !== $status ) {
			return; // Migration stopped or finished
		}

		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		$assigned         = awpposts_get_option( 'awpposts_assigned_features', array() );
		$tracked_types    = isset( $assigned['trending_posts'] ) ? array_values( array_filter( array_map( 'sanitize_key', (array) $assigned['trending_posts'] ) ) ) : array();

		if ( ! is_array( $enabled_features ) || ! in_array( 'trending_posts', $enabled_features, true ) || empty( $tracked_types ) ) {
			update_option( 'awpposts_trending_migration_status', 'completed' );
			return;
		}

		$offset     = (int) get_option( 'awpposts_trending_migration_offset', 0 );
		$last_id    = (int) get_option( 'awpposts_trending_migration_last_id', 0 );
		$table_name = esc_sql( $wpdb->prefix . 'awpposts_trending' );

		$type_placeholders = implode( ',', array_fill( 0, count( $tracked_types ), '%s' ) );
		$query_params      = array_merge( $tracked_types, array( $last_id, self::BATCH_SIZE ) );

		// Indexed cursor pagination across only assigned post types
		$query = $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} 
			WHERE post_status = 'publish' 
			AND post_type IN ($type_placeholders)
			AND ID > %d
			ORDER BY ID ASC
			LIMIT %d",
			$query_params
		);
		$post_ids = $wpdb->get_col( $query );

		if ( empty( $post_ids ) ) {
			// Finished
			update_option( 'awpposts_trending_migration_status', 'completed' );
			return;
		}

		// Insert backfill data (NULL last_viewed_at for MySQL 8 strict mode compatibility)
		$placeholders   = array();
		$prepare_values = array();
		foreach ( $post_ids as $id ) {
			$old_views = (int) get_post_meta( $id, '_awpposts_views', true );
			$id        = (int) $id;
			$score     = $old_views > 0 ? (float) $old_views : 0.0;

			$placeholders[] = '(%d, %d, %d, %f, NULL)';
			array_push( $prepare_values, $id, $old_views, 0, $score );
		}

		if ( ! empty( $placeholders ) ) {
			$values_sql = implode( ', ', $placeholders );
			$query      = $wpdb->prepare( "INSERT IGNORE INTO `{$table_name}` (post_id, total_views, recent_views, trending_score, last_viewed_at) VALUES $values_sql", $prepare_values );
			$wpdb->query( $query );
		}

		// Update cursor and processed count
		update_option( 'awpposts_trending_migration_last_id', (int) end( $post_ids ) );
		update_option( 'awpposts_trending_migration_offset', $offset + count( $post_ids ) );

		// Schedule next batch
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::ASYNC_HOOK );
		} else {
			wp_schedule_single_event( time() + 5, self::ASYNC_HOOK );
		}
	}
}
