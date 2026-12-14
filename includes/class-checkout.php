<?php
defined( 'ABSPATH' ) || exit;

class FCP_Checkout {
	private static $instance;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public static function labels() {
		$settings = FCP_Settings::get();
		return array( 'cod' => $settings['label_cod'], 'full' => $settings['label_full'], 'split' => $settings['label_split'] );
	}

	private function discount_badge( $mode ) {
		$settings = FCP_Settings::get();
		$type = $settings[ $mode . '_discount_type' ];
		$amount = (float) $settings[ $mode . '_discount_amount' ];
		if ( $type === 'none' || $amount <= 0 ) {
			return '';
		}
		if ( $type === 'percent' ) {
			return esc_html( wc_format_decimal( $amount ) . '% ' . __( 'off', 'flexible-checkout-payments' ) );
		}
		$discount = WC()->cart ? FCP_Discounts::instance()->discount_amount( WC()->cart, $mode ) : $amount;
		return wp_kses_post( wc_price( $discount ) . ' ' . esc_html__( 'off', 'flexible-checkout-payments' ) );
	}

	private function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'woocommerce_review_order_before_payment', array( $this, 'render_modes' ) );
		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'save_review_selection' ), 10, 1 );
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'refresh_mode_fragment' ) );
		add_action( 'woocommerce_checkout_process', array( $this, 'validate_checkout' ) );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save_order_meta' ), 20, 2 );
	}

	public function refresh_mode_fragment( $fragments ) {
		if ( FCP_Settings::get()['enabled'] !== 'yes' ) {
			return $fragments;
		}

		ob_start();
		$this->render_modes();
		$markup = ob_get_clean();
		if ( $markup !== '' ) {
			$fragments['.fcp-payment-modes'] = $markup;
		}
		return $fragments;
	}

	public function assets() {
		if ( ! is_checkout() ) {
			return;
		}
		wp_enqueue_style( 'fcp-checkout', FCP_PLUGIN_URL . 'assets/checkout.css', array(), '1.0.0' );
		wp_enqueue_script( 'fcp-checkout', FCP_PLUGIN_URL . 'assets/checkout.js', array( 'jquery' ), '1.0.0', true );
		$settings = FCP_Settings::get();
		$session_mode = WC()->session ? WC()->session->get( 'fcp_mode', '' ) : '';
		$session_percent = WC()->session ? (int) WC()->session->get( 'fcp_split_percent', $settings['split_minimum'] ) : (int) $settings['split_minimum'];
		wp_localize_script( 'fcp-checkout', 'fcpCheckout', array(
			'mode'    => $session_mode,
			'percent' => $session_percent,
			'minimum' => (int) $settings['split_minimum'],
			'cash'    => FCP_Restrictions::instance()->available_cash_gateways(),
			'online'  => FCP_Restrictions::instance()->available_non_cash_gateways(),
		) );
	}

	public function save_review_selection( $posted_data ) {
		parse_str( $posted_data, $data );
		if ( ! empty( $data['fcp_mode'] ) ) {
			WC()->session->set( 'fcp_mode', sanitize_key( $data['fcp_mode'] ) );
		}
		if ( isset( $data['fcp_split_percent'] ) ) {
			WC()->session->set( 'fcp_split_percent', absint( $data['fcp_split_percent'] ) );
		}
	}

	public function render_modes() {
		if ( FCP_Settings::get()['enabled'] !== 'yes' ) {
			return;
		}
		$settings = FCP_Settings::get();
		$cash = FCP_Restrictions::instance()->available_cash_gateways();
		$online = FCP_Restrictions::instance()->available_non_cash_gateways();
		$labels = self::labels();
		$current_mode = WC()->session ? WC()->session->get( 'fcp_mode', 'cod' ) : 'cod';
		$current_percent = WC()->session ? (int) WC()->session->get( 'fcp_split_percent', $settings['split_minimum'] ) : (int) $settings['split_minimum'];
		$presets = array_filter( array_map( 'absint', explode( ',', (string) $settings['split_presets'] ) ) );
		if ( empty( $presets ) ) {
			$presets = array( 20, 30, 50, 75 );
		}
		if ( $current_percent < (int) $settings['split_minimum'] ) {
			$current_percent = (int) $settings['split_minimum'];
		}
		if ( ! in_array( $current_percent, $presets, true ) ) {
			foreach ( $presets as $preset ) {
				if ( $preset >= (int) $settings['split_minimum'] ) {
					$current_percent = $preset;
					break;
				}
			}
		}
		if ( $current_mode === 'cod' && empty( $cash ) ) {
			$current_mode = 'full';
		}
		if ( in_array( $current_mode, array( 'full', 'split' ), true ) && empty( $online ) ) {
			$current_mode = ! empty( $cash ) ? 'cod' : '';
		}
		?>
		<div class="fcp-payment-modes" data-fcp-modes data-cash-gateways="<?php echo esc_attr( implode( ',', $cash ) ); ?>" data-online-gateways="<?php echo esc_attr( implode( ',', $online ) ); ?>">
			<fieldset>
				<legend><?php esc_html_e( 'Choose Payment Option', 'flexible-checkout-payments' ); ?></legend>
				<div class="fcp-mode-options">
					<?php if ( $cash ) : ?>
						<label class="fcp-mode-card"><input type="radio" name="fcp_mode" value="cod" <?php checked( $current_mode, 'cod' ); ?>>
							<span><strong><?php echo esc_html( $labels['cod'] ); ?></strong><small><?php echo esc_html( $settings['description_cod'] ); ?></small><?php if ( $this->discount_badge( 'cod' ) ) : ?><small class="fcp-discount-badge"><?php echo wp_kses_post( $this->discount_badge( 'cod' ) ); ?></small><?php endif; ?></span>
						</label>
					<?php endif; ?>
					<?php if ( $online ) : ?>
						<label class="fcp-mode-card"><input type="radio" name="fcp_mode" value="split" <?php checked( $current_mode, 'split' ); ?>>
							<span><strong><?php echo esc_html( $labels['split'] ); ?></strong><small><?php echo esc_html( $settings['description_split'] ); ?></small><?php if ( $this->discount_badge( 'split' ) ) : ?><small class="fcp-discount-badge"><?php echo wp_kses_post( $this->discount_badge( 'split' ) ); ?></small><?php endif; ?></span>
						</label>
						<label class="fcp-mode-card"><input type="radio" name="fcp_mode" value="full" <?php checked( $current_mode, 'full' ); ?>>
							<span><strong><?php echo esc_html( $labels['full'] ); ?></strong><small><?php echo esc_html( $settings['description_full'] ); ?></small><?php if ( $this->discount_badge( 'full' ) ) : ?><small class="fcp-discount-badge"><?php echo wp_kses_post( $this->discount_badge( 'full' ) ); ?></small><?php endif; ?></span>
						</label>
					<?php endif; ?>
				</div>
			</fieldset>
			<div class="fcp-split-options" <?php echo $current_mode === 'split' ? '' : 'hidden'; ?>>
				<strong><?php esc_html_e( 'Pay now', 'flexible-checkout-payments' ); ?></strong>
				<div class="fcp-percent-buttons" role="radiogroup" aria-label="<?php esc_attr_e( 'Split percentage', 'flexible-checkout-payments' ); ?>">
					<?php foreach ( $presets as $percent ) : ?>
						<?php if ( $percent >= (int) $settings['split_minimum'] ) : ?>
							<label><input type="radio" name="fcp_split_percent" value="<?php echo esc_attr( $percent ); ?>" <?php checked( $current_percent, $percent ); ?>> <span><?php echo esc_html( $percent ); ?>%</span></label>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
				<p class="fcp-pay-summary"><span><?php esc_html_e( 'Pay now:', 'flexible-checkout-payments' ); ?> <strong class="fcp-pay-now" style="color: var(--color-emarald-700)"></strong></span><span><?php esc_html_e( 'Due on delivery:', 'flexible-checkout-payments' ); ?> <strong class="fcp-due" style="color: var(--color-amber-700)"></strong></span></p>
			</div>
		</div>
		<?php
	}

	public function validate_checkout() {
		if ( FCP_Settings::get()['enabled'] !== 'yes' ) {
			return;
		}
		$mode = isset( $_POST['fcp_mode'] ) ? sanitize_key( wp_unslash( $_POST['fcp_mode'] ) ) : '';
		if ( ! in_array( $mode, array( 'cod', 'full', 'split' ), true ) ) {
			wc_add_notice( __( 'Please select a payment option.', 'flexible-checkout-payments' ), 'error' );
			return;
		}
		$restrictions = FCP_Restrictions::instance();
		$cash = $restrictions->available_cash_gateways();
		$online = $restrictions->available_non_cash_gateways();
		if ( $mode === 'cod' && empty( $cash ) ) {
			wc_add_notice( __( 'Cash on Delivery is not available.', 'flexible-checkout-payments' ), 'error' );
		}
		if ( in_array( $mode, array( 'full', 'split' ), true ) && empty( $online ) ) {
			wc_add_notice( __( 'No online payment method is available.', 'flexible-checkout-payments' ), 'error' );
		}
		$gateway = isset( $_POST['payment_method'] ) ? sanitize_key( wp_unslash( $_POST['payment_method'] ) ) : '';
		if ( $mode === 'cod' && ! in_array( $gateway, $cash, true ) ) {
			wc_add_notice( __( 'The selected gateway is not available for Cash on Delivery.', 'flexible-checkout-payments' ), 'error' );
		}
		if ( in_array( $mode, array( 'full', 'split' ), true ) && ! in_array( $gateway, $online, true ) ) {
			wc_add_notice( __( 'The selected gateway is not available for this payment option.', 'flexible-checkout-payments' ), 'error' );
		}
		if ( $mode === 'split' ) {
			$percent = isset( $_POST['fcp_split_percent'] ) ? absint( $_POST['fcp_split_percent'] ) : 0;
			$minimum = (int) FCP_Settings::get()['split_minimum'];
			$presets = array_filter( array_map( 'absint', explode( ',', (string) FCP_Settings::get()['split_presets'] ) ) );
			if ( empty( $presets ) ) {
				$presets = array( 20, 30, 50, 75 );
			}
			if ( $percent < $minimum || ! in_array( $percent, $presets, true ) ) {
				wc_add_notice( __( 'Please select a valid split percentage.', 'flexible-checkout-payments' ), 'error' );
			}
		}
	}

	public function save_order_meta( $order, $data ) {
		$mode = isset( $data['fcp_mode'] ) ? sanitize_key( $data['fcp_mode'] ) : ( WC()->session ? WC()->session->get( 'fcp_mode', '' ) : '' );
		if ( ! in_array( $mode, array( 'cod', 'full', 'split' ), true ) ) {
			return;
		}
		$settings = FCP_Settings::get();
		$percent = isset( $data['fcp_split_percent'] ) ? absint( $data['fcp_split_percent'] ) : ( WC()->session ? (int) WC()->session->get( 'fcp_split_percent', $settings['split_minimum'] ) : (int) $settings['split_minimum'] );
		$discount = 0;
		foreach ( $order->get_items( 'fee' ) as $fee ) {
			if ( (float) $fee->get_total() < 0 ) {
				$discount += abs( (float) $fee->get_total() );
			}
		}
		$total = (float) $order->get_total();
		$payable = 0;
		$due = 0;
		if ( $mode === 'split' ) {
			$payable = wc_format_decimal( $total * $percent / 100, wc_get_price_decimals() );
			$due = wc_format_decimal( $total - $payable, wc_get_price_decimals() );
		} elseif ( $mode === 'full' ) {
			$payable = $total;
		}
		$order->update_meta_data( '_fcp_mode', $mode );
		$order->update_meta_data( '_fcp_split_percent', $mode === 'split' ? $percent : 0 );
		$order->update_meta_data( '_fcp_discount', wc_format_decimal( $discount, wc_get_price_decimals() ) );
		$order->update_meta_data( '_fcp_payable_now', wc_format_decimal( $payable, wc_get_price_decimals() ) );
		$order->update_meta_data( '_fcp_due', wc_format_decimal( $due, wc_get_price_decimals() ) );
		$order->update_meta_data( '_fcp_balance_collected', 'no' );
		$order->save_meta_data();
	}
}
