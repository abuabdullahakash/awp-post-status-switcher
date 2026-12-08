<?php
/**
 * Reading Time Manager
 * Calculates and caches the word count of a post on save to prevent frontend performance bottlenecks.
 *
 * @package AWP_Post_Status_Switcher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Reading_Time_Manager {

	public static function init() {
		// Hook into save_post with a low priority to ensure other plugins have modified content if needed.
		add_action( 'save_post', array( __CLASS__, 'calculate_and_save_word_count' ), 99, 2 );
	}

	/**
	 * Count words accurately across Latin, Bangla, Arabic, and other Unicode scripts.
	 *
	 * @param string $raw_content Raw post content.
	 * @return int
	 */
	public static function count_words( $raw_content ) {
		if ( empty( $raw_content ) ) {
			return 0;
		}

		$content = trim( wp_strip_all_tags( strip_shortcodes( (string) $raw_content ) ) );
		if ( '' === $content ) {
			return 0;
		}

		if ( preg_match_all( '/[\p{L}\p{M}\p{N}\'-]+/u', $content, $matches ) ) {
			return count( $matches[0] );
		}

		return count( preg_split( '/\s+/u', $content, -1, PREG_SPLIT_NO_EMPTY ) );
	}

	/**
	 * Calculate word count and save to post meta.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public static function calculate_and_save_word_count( $post_id, $post ) {
		// Skip autosaves and revisions
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		// Ensure user has permission to edit the post
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Check if feature is enabled globally
		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		if ( ! is_array( $enabled_features ) || ! in_array( 'reading_time', $enabled_features, true ) ) {
			return;
		}

		// Check if assigned to this specific post type
		$assigned  = awpposts_get_option( 'awpposts_assigned_features', array() );
		$post_type = $post->post_type;

		if ( ! isset( $assigned['reading_time'] ) || ! in_array( $post_type, (array) $assigned['reading_time'], true ) ) {
			return;
		}

		// Heavy processing happens here ONCE during save, rather than on every frontend render
		$word_count = self::count_words( $post->post_content );

		// Avoid unnecessary database writes by checking existing value
		$existing_word_count = get_post_meta( $post_id, '_awpposts_word_count', true );

		if ( $existing_word_count === '' || (int) $existing_word_count !== (int) $word_count ) {
			update_post_meta( $post_id, '_awpposts_word_count', (int) $word_count );
		}
	}
}
