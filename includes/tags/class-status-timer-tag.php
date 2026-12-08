<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Awpposts_Status_Timer_Tag extends \Elementor\Core\DynamicTags\Tag {

	public function get_name() {
		return 'awpposts-status-timer';
	}

	public function get_title() {
		return __( 'Status Timer / Expiration', 'awp-post-status-switcher' );
	}

	public function get_group() {
		return 'awpposts';
	}

	public function get_categories() {
		return array( \Elementor\Modules\DynamicTags\Module::TEXT_CATEGORY );
	}

	protected function register_controls() {
		$this->add_control(
			'output_format',
			array(
				'label'   => __( 'Output Format', 'awp-post-status-switcher' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'date',
				'options' => array(
					'date'      => __( 'Date & Time', 'awp-post-status-switcher' ),
					'countdown' => __( 'Days/Hours Left (Text)', 'awp-post-status-switcher' ),
					'realtime'  => __( 'Real-time Live Timer', 'awp-post-status-switcher' ),
				),
			)
		);
		$this->add_control(
			'realtime_format',
			array(
				'label'     => __( 'Live Timer Format', 'awp-post-status-switcher' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'digital',
				'options'   => array(
					'digital' => __( 'Digital (03:09:03)', 'awp-post-status-switcher' ),
					'text'    => __( 'Text (1d 2h 3m 4s)', 'awp-post-status-switcher' ),
				),
				'condition' => array(
					'output_format' => 'realtime',
				),
			)
		);
		$this->add_control(
			'before_text',
			array(
				'label'   => __( 'Before Text (Prefix)', 'awp-post-status-switcher' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '',
				'placeholder' => __( 'E.g., Expires in:', 'awp-post-status-switcher' ),
			)
		);
		$this->add_control(
			'after_text',
			array(
				'label'   => __( 'After Text (Suffix)', 'awp-post-status-switcher' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '',
				'placeholder' => __( 'E.g., left', 'awp-post-status-switcher' ),
			)
		);
		$this->add_control(
			'expired_text',
			array(
				'label'   => __( 'Expired Text', 'awp-post-status-switcher' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => __( 'Expired', 'awp-post-status-switcher' ),
				'description' => __( 'Text shown instead of the timer when it hits 0.', 'awp-post-status-switcher' ),
			)
		);
	}

	public function render() {
		// Ensure frontend assets are loaded when this tag is used
		wp_enqueue_style( 'awpposts-frontend-style' );
		wp_enqueue_script( 'awpposts-frontend-script' );

		$post_id = get_the_ID();
		if ( ! $post_id ) return;

		$saved_time = awpposts_get_post_meta( $post_id, '_awpposts_ast_time', true );
		
		$target_time = null;

		// If WooCommerce product, and no AST time, fallback to sale dates? Optional.
		if ( empty( $saved_time ) && 'product' === get_post_type( $post_id ) ) {
			$sale_end = get_post_meta( $post_id, '_sale_price_dates_to', true );
			if ( ! empty( $sale_end ) ) {
				$target_time = (int) $sale_end;
			}
		}

		if ( empty( $saved_time ) && ! $target_time ) return;

		if ( ! $target_time ) {
			if ( is_numeric( $saved_time ) ) {
				$target_time = (int) $saved_time;
			} else {
				try {
					$site_timezone = wp_timezone();
					$saved_date = new DateTime( $saved_time, $site_timezone );
					$target_time = $saved_date->getTimestamp();
				} catch ( Exception $e ) {
					$target_time = strtotime( $saved_time );
				}
			}
		}

		$current_time = current_datetime()->getTimestamp(); // UTC timestamp of current moment
		$format = $this->get_settings( 'output_format' );

		if ( $current_time >= $target_time ) {
			echo wp_kses_post( $this->get_settings( 'expired_text' ) );
			return;
		}

		$before = $this->get_settings( 'before_text' );
		$after  = $this->get_settings( 'after_text' );

		if ( ! empty( $before ) ) {
			echo wp_kses_post( $before ) . ' ';
		}

		if ( 'realtime' === $format ) {
			$rt_format = $this->get_settings( 'realtime_format' );
			$expired_text = $this->get_settings( 'expired_text' );
			
			$mode = awpposts_get_post_meta( $post_id, '_awpposts_ast_mode', true );
			if ( empty( $mode ) ) $mode = 'switcher'; // backward compat

			$action = awpposts_get_post_meta( $post_id, '_awpposts_ast_action', true );
			if ( empty( $action ) ) $action = 'none';

			$target = awpposts_get_post_meta( $post_id, '_awpposts_ast_target', true );

			echo sprintf(
				'<span class="awpposts-live-timer" data-endtime="%d" data-format="%s" data-expiredtext="%s" data-mode="%s" data-action="%s" data-target="%s" data-postid="%d"></span>',
				esc_attr( $target_time ),
				esc_attr( $rt_format ),
				esc_attr( $expired_text ),
				esc_attr( $mode ),
				esc_attr( $action ),
				esc_attr( $target ),
				esc_attr( $post_id )
			);
		} elseif ( 'countdown' === $format ) {
			$diff = $target_time - $current_time;
			$days = floor( $diff / ( 60 * 60 * 24 ) );
			$hours = floor( ($diff % ( 60 * 60 * 24 )) / ( 60 * 60 ) );
			$minutes = floor( ($diff % ( 60 * 60 )) / 60 );
			
			if ( $days > 0 ) {
				echo esc_html( sprintf( _n( '%s day left', '%s days left', $days, 'awp-post-status-switcher' ), $days ) );
			} elseif ( $hours > 0 ) {
				echo esc_html( sprintf( _n( '%s hour left', '%s hours left', $hours, 'awp-post-status-switcher' ), $hours ) );
			} else {
				echo esc_html( sprintf( _n( '%s min left', '%s mins left', $minutes, 'awp-post-status-switcher' ), $minutes ) );
			}
		} else {
			echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $target_time ) );
		}

		if ( ! empty( $after ) ) {
			echo ' ' . wp_kses_post( $after );
		}
	}
}

