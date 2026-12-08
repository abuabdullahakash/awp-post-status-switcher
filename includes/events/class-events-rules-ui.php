<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

class Awpposts_Events_Rules_UI {

	public function __construct() {
		add_action( 'awpposts_after_feature_settings_event_expiration_logic', array( $this, 'render_rules_ui' ) );
		// Removed admin_footer action as per WordPress.org guidelines to use enqueueing
	}

	public function render_rules_ui() {
		$rules = get_option( 'awpposts_event_logic_rules', array() );
		if ( ! is_array( $rules ) ) {
			$rules = array();
		}

		$global_rule = isset( $rules['global'] ) ? $rules['global'] : array( 'action_type' => 'show_badge' );
		$taxonomies  = isset( $rules['taxonomies'] ) ? $rules['taxonomies'] : array();

		// Fetch features for the UI dropdowns
		$enabled_features = Awpposts_Feature_Registry::get_enabled_features();
		$all_features     = Awpposts_Feature_Registry::get_features();
		$mother_features  = array();

		if ( is_array( $enabled_features ) ) {
			foreach ( $enabled_features as $key ) {
				if ( ! isset( $all_features[ $key ] ) ) {
					continue;
				}
				$data = $all_features[ $key ];
				if ( isset( $data['behavior'] ) && 'toggle' === $data['behavior'] ) {
					$mother_features[ $key ] = $data['label'];
				}
			}
		}

		?>
		<div class="awpposts-event-rules-container">
			<h4 class="awpposts-event-rules-title">
				<span class="dashicons dashicons-networking"></span>
				<?php esc_html_e( 'Event Rules Engine', 'awp-post-status-switcher' ); ?>
			</h4>
			
			<p class="awpposts-event-rules-desc">
				<?php esc_html_e( 'Define what happens when an event expires or reaches its target time. You can set a global rule for all posts, and exclude specific categories by adding specific targets.', 'awp-post-status-switcher' ); ?>
			</p>

			<!-- Global Rule -->
			<div class="awpposts-rule-block awpposts-global-rule-block">
				<h5>🌐 Global Rule (All Posts Default)</h5>
				<?php $this->render_rule_fields( 'awpposts_event_logic_rules[global]', $global_rule, $mother_features, false ); ?>
			</div>

			<!-- Taxonomy Exclusions -->
			<div class="awpposts-taxonomy-rules">
				<h5>🎯 Specific Targets (Category / Taxonomy Overrides)</h5>
				<div id="awpposts-taxonomy-rules-list">
					<?php 
					$index = 0;
					if ( is_array( $taxonomies ) ) :
						foreach ( $taxonomies as $key => $rule_data ) : 
							if ( ! is_array( $rule_data ) ) continue;
							$rule_slug = ! empty( $rule_data['slug'] ) ? $rule_data['slug'] : ( is_string( $key ) && ! is_numeric( $key ) ? $key : '' );
							if ( empty( $rule_slug ) ) continue;
					?>
						<div class="awpposts-rule-block awpposts-tax-rule-block">
							<button type="button" class="awpposts-remove-rule" aria-label="<?php esc_attr_e( 'Remove Rule', 'awp-post-status-switcher' ); ?>">
								<span class="dashicons dashicons-trash"></span>
							</button>
							<div style="margin-bottom: 15px;">
								<label class="awpposts-tax-rule-label"><?php esc_html_e( 'Taxonomy Slug (e.g. category-name)', 'awp-post-status-switcher' ); ?></label>
								<input type="text" name="awpposts_event_logic_rules[taxonomies][<?php echo esc_attr( $index ); ?>][slug]" value="<?php echo esc_attr( $rule_slug ); ?>" placeholder="e.g. featured-jobs" class="awpposts-tax-rule-input" required>
							</div>
							<?php $this->render_rule_fields( 'awpposts_event_logic_rules[taxonomies][' . $index . ']', $rule_data, $mother_features, true ); ?>
						</div>
					<?php 
							$index++;
						endforeach;
					endif;
					?>
				</div>
				<button type="button" id="awpposts-add-target-btn" class="button button-secondary" style="margin-top: 10px;">
					<span class="dashicons dashicons-plus-alt2" style="margin-top: 3px;"></span> <?php esc_html_e( 'Add Specific Target', 'awp-post-status-switcher' ); ?>
				</button>
			</div>

			<!-- Hidden Template for New Taxonomy Rule (inputs disabled to prevent submission of empty row) -->
			<div id="awpposts-tax-rule-template" style="display: none;">
				<div class="awpposts-rule-block awpposts-tax-rule-block">
					<button type="button" class="awpposts-remove-rule" aria-label="<?php esc_attr_e( 'Remove Rule', 'awp-post-status-switcher' ); ?>">
						<span class="dashicons dashicons-trash"></span>
					</button>
					<div style="margin-bottom: 15px;">
						<label class="awpposts-tax-rule-label"><?php esc_html_e( 'Taxonomy Slug', 'awp-post-status-switcher' ); ?></label>
						<input type="text" name="awpposts_event_logic_rules[taxonomies][__INDEX__][slug]" value="" placeholder="e.g. featured-jobs" class="awpposts-tax-rule-input" disabled>
					</div>
					<?php $this->render_rule_fields( 'awpposts_event_logic_rules[taxonomies][__INDEX__]', array( 'action_type' => 'show_badge' ), $mother_features, true, true ); ?>
				</div>
			</div>
		</div>
		<?php
	}

	private function render_rule_fields( $name_prefix, $data, $mother_features, $is_taxonomy = false, $is_template = false ) {
		$action_type = isset( $data['action_type'] ) ? $data['action_type'] : 'show_badge';
		$target_action = isset( $data['target_action'] ) ? $data['target_action'] : 'trash';
		$target_mother_feature = isset( $data['target_mother_feature'] ) ? $data['target_mother_feature'] : '';
		$target_state = isset( $data['target_state'] ) ? $data['target_state'] : '';
		
		$disabled_attr = $is_template ? 'disabled' : '';
		
		?>
		<div class="awpposts-logic-chain">
			<!-- 1. Action Type -->
			<div class="awpposts-field-group">
				<label><?php esc_html_e( 'Action Type', 'awp-post-status-switcher' ); ?></label>
				<select name="<?php echo esc_attr( $name_prefix ); ?>[action_type]" class="awpposts-logic-select awpposts-action-type-select" <?php echo esc_attr( $disabled_attr ); ?>>
					<option value="show_badge" <?php selected( $action_type, 'show_badge' ); ?>><?php esc_html_e( 'Show Only Badge', 'awp-post-status-switcher' ); ?></option>
					<option value="change_status" <?php selected( $action_type, 'change_status' ); ?>><?php esc_html_e( 'Change Status / Action', 'awp-post-status-switcher' ); ?></option>
				</select>
			</div>

			<!-- 2. Target Action (Appears if Change Status) -->
			<div class="awpposts-field-group awpposts-target-action-wrap" style="display: <?php echo ( 'change_status' === $action_type ) ? 'block' : 'none'; ?>;">
				<label><?php esc_html_e( 'Target Action', 'awp-post-status-switcher' ); ?></label>
				<select name="<?php echo esc_attr( $name_prefix ); ?>[target_action]" class="awpposts-logic-select awpposts-target-action-select" <?php echo esc_attr( $disabled_attr ); ?>>
					<option value="trash" <?php selected( $target_action, 'trash' ); ?>><?php esc_html_e( 'Move to Trash', 'awp-post-status-switcher' ); ?></option>
					<option value="switch_status" <?php selected( $target_action, 'switch_status' ); ?>><?php esc_html_e( 'Switch Status', 'awp-post-status-switcher' ); ?></option>
				</select>
			</div>

			<!-- 3. Target Feature (Appears if Switch Status) -->
			<div class="awpposts-field-group awpposts-target-mother-feature-wrap" style="display: <?php echo ( 'change_status' === $action_type && 'switch_status' === $target_action ) ? 'block' : 'none'; ?>;">
				<label><?php esc_html_e( 'Select Target Feature', 'awp-post-status-switcher' ); ?></label>
				<select name="<?php echo esc_attr( $name_prefix ); ?>[target_mother_feature]" class="awpposts-logic-select awpposts-target-mother-feature-select" <?php echo esc_attr( $disabled_attr ); ?>>
					<option value=""><?php esc_html_e( '-- Select Feature --', 'awp-post-status-switcher' ); ?></option>
					<?php foreach ( $mother_features as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $target_mother_feature, $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			
			<!-- 4. Target State (Appears if Feature Selected) -->
			<div class="awpposts-field-group awpposts-target-state-wrap" style="display: <?php echo ( 'change_status' === $action_type && 'switch_status' === $target_action && !empty($target_mother_feature) ) ? 'block' : 'none'; ?>;">
				<label><?php esc_html_e( 'Select Target State', 'awp-post-status-switcher' ); ?></label>
				<select name="<?php echo esc_attr( $name_prefix ); ?>[target_state]" class="awpposts-logic-select awpposts-target-state-select" data-current-val="<?php echo esc_attr($target_state); ?>" <?php echo esc_attr( $disabled_attr ); ?>>
					<!-- Options populated dynamically via JS -->
					<?php if ( !empty($target_mother_feature) && !empty($target_state) ): ?>
						<option value="<?php echo esc_attr($target_state); ?>" selected="selected"><?php echo esc_html($target_state); ?></option>
					<?php endif; ?>
				</select>
			</div>
		</div>
		<?php
	}
}
