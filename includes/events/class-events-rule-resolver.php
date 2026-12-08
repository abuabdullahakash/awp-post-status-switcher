<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Events_Rule_Resolver {

	private static $cached_rules = null;

	public static function get_rule_for_post( $post_id ) {
		// 1. Specific Post Override
		$specific_action = awpposts_get_post_meta( $post_id, '_awpposts_event_logic_action', true );
		if ( ! empty( $specific_action ) ) {
			return array(
				'action_type'           => $specific_action,
				'target_action'         => awpposts_get_post_meta( $post_id, '_awpposts_event_logic_target_action', true ),
				'target_mother_feature' => awpposts_get_post_meta( $post_id, '_awpposts_event_logic_target_mother_feature', true ),
				'target_state'          => awpposts_get_post_meta( $post_id, '_awpposts_event_logic_target_state', true ),
				'source'                => 'post',
			);
		}

		if ( self::$cached_rules === null ) {
			self::$cached_rules = get_option( 'awpposts_event_logic_rules', array() );
			if ( ! is_array( self::$cached_rules ) ) {
				self::$cached_rules = array();
			}
		}

		$rules = self::$cached_rules;

		// 2. Taxonomy Rule (Check if post belongs to any taxonomy specified)
		$taxonomies = isset( $rules['taxonomies'] ) ? $rules['taxonomies'] : array();
		if ( ! empty( $taxonomies ) && is_array( $taxonomies ) ) {
			// Get all terms for this post
			$post_terms = wp_get_post_terms( $post_id, get_post_taxonomies( $post_id ), array( 'fields' => 'slugs' ) );
			if ( ! is_wp_error( $post_terms ) && ! empty( $post_terms ) ) {
				foreach ( $taxonomies as $tax_key => $tax_rule ) {
					if ( ! is_array( $tax_rule ) ) {
						continue;
					}
					$rule_slug = ! empty( $tax_rule['slug'] ) ? $tax_rule['slug'] : ( is_string( $tax_key ) && ! is_numeric( $tax_key ) ? $tax_key : '' );
					if ( ! empty( $rule_slug ) && in_array( $rule_slug, $post_terms, true ) ) {
						return array(
							'action_type'           => isset( $tax_rule['action_type'] ) ? $tax_rule['action_type'] : 'show_badge',
							'target_action'         => isset( $tax_rule['target_action'] ) ? $tax_rule['target_action'] : 'trash',
							'target_mother_feature' => isset( $tax_rule['target_mother_feature'] ) ? $tax_rule['target_mother_feature'] : '',
							'target_state'          => isset( $tax_rule['target_state'] ) ? $tax_rule['target_state'] : '',
							'source'                => 'taxonomy_' . $rule_slug,
						);
					}
				}
			}
		}

		// 3. Global Rule
		$global_rule = isset( $rules['global'] ) ? $rules['global'] : array();
		return array(
			'action_type'           => isset( $global_rule['action_type'] ) ? $global_rule['action_type'] : 'show_badge',
			'target_action'         => isset( $global_rule['target_action'] ) ? $global_rule['target_action'] : 'trash',
			'target_mother_feature' => isset( $global_rule['target_mother_feature'] ) ? $global_rule['target_mother_feature'] : '',
			'target_state'          => isset( $global_rule['target_state'] ) ? $global_rule['target_state'] : '',
			'source'                => 'global',
		);
	}

	public static function execute_rule( $post_id, $rule ) {
		$action_type = isset( $rule['action_type'] ) ? $rule['action_type'] : 'show_badge';

		if ( 'change_status' === $action_type ) {
			$target_action = isset( $rule['target_action'] ) ? $rule['target_action'] : 'trash';

			if ( 'trash' === $target_action ) {
				wp_trash_post( $post_id );
			} elseif ( 'switch_status' === $target_action ) {
				$target_mother_feature = isset( $rule['target_mother_feature'] ) ? $rule['target_mother_feature'] : '';
				$target_state          = isset( $rule['target_state'] ) ? $rule['target_state'] : '';
				
				if ( ! empty( $target_mother_feature ) && ! empty( $target_state ) ) {
					// Apply canonical toggle semantics: ON states add the term; 'open' / '*_off' remove the base term.
					if ( 'open' === $target_state ) {
						wp_remove_object_terms( $post_id, array( 'closed', 'open' ), 'awpposts_status' );
						delete_post_meta( $post_id, '_awpposts_time_closed' );
					} elseif ( 'closed' === $target_state ) {
						wp_remove_object_terms( $post_id, 'open', 'awpposts_status' );
						if ( ! term_exists( 'closed', 'awpposts_status' ) ) {
							wp_insert_term( 'closed', 'awpposts_status' );
						}
						wp_set_object_terms( $post_id, 'closed', 'awpposts_status', true );
						update_post_meta( $post_id, '_awpposts_time_closed', time() );
					} elseif ( strlen( $target_state ) > 4 && '_off' === substr( $target_state, -4 ) ) {
						$base_feature = substr( $target_state, 0, -4 );
						wp_remove_object_terms( $post_id, array( $base_feature, $target_state ), 'awpposts_status' );
						delete_post_meta( $post_id, '_awpposts_time_' . $base_feature );
					} else {
						wp_remove_object_terms( $post_id, $target_state . '_off', 'awpposts_status' );
						if ( ! term_exists( $target_state, 'awpposts_status' ) ) {
							wp_insert_term( $target_state, 'awpposts_status' );
						}
						wp_set_object_terms( $post_id, $target_state, 'awpposts_status', true );
						update_post_meta( $post_id, '_awpposts_time_' . $target_state, time() );
					}
				}
			}

			// Clean up event_expiration_logic status if it's there
			wp_remove_object_terms( $post_id, 'event_expiration_logic', 'awpposts_status' );
		} else {
			// show_badge: Just add the `event_expiration_logic` status.
			// Handled by the database query or frontend injector, but we can do it here for batch CRON
			if ( ! term_exists( 'event_expiration_logic', 'awpposts_status' ) ) {
				wp_insert_term( 'event_expiration_logic', 'awpposts_status' );
			}
			wp_set_object_terms( $post_id, 'event_expiration_logic', 'awpposts_status', true );
		}
	}
}
