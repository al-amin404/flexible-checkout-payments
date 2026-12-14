<?php
defined( 'ABSPATH' ) || exit;

class FCP_Discounts {
	private static $instance;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'woocommerce_cart_calculate_fees', array( $this, 'add_fee' ), 20 );
	}

	public function mode() {
		if ( ! empty( $_POST['fcp_mode'] ) ) {
			$mode = sanitize_key( wp_unslash( $_POST['fcp_mode'] ) );
			if ( in_array( $mode, array( 'cod', 'full', 'split' ), true ) ) {
				return $mode;
			}
		}
		return WC()->session ? WC()->session->get( 'fcp_mode', '' ) : '';
	}

	public function add_fee( $cart ) {
		if ( FCP_Settings::get()['enabled'] !== 'yes' ) {
			return;
		}
		$mode = $this->mode();
		if ( ! in_array( $mode, array( 'cod', 'full', 'split' ), true ) ) {
			return;
		}
		$discount = $this->discount_amount( $cart, $mode );
		if ( $discount <= 0 ) {
			return;
		}
		$labels = FCP_Checkout::labels();
		$cart->add_fee( $labels[ $mode ] . ' ' . __( 'discount', 'flexible-checkout-payments' ), -$discount );
	}

	public function discount_amount( $cart, $mode ) {
		$settings = FCP_Settings::get();
		$type = $settings[ $mode . '_discount_type' ] ?? 'none';
		$amount = (float) ( $settings[ $mode . '_discount_amount' ] ?? 0 );
		if ( $type === 'none' || $amount <= 0 ) {
			return 0;
		}

		$base = (float) $cart->subtotal_ex_tax + (float) $cart->get_shipping_total();
		$labels = FCP_Checkout::labels();
		$own_fee_name = $labels[ $mode ] . ' ' . __( 'discount', 'flexible-checkout-payments' );
		foreach ( $cart->get_fees() as $fee ) {
			if ( isset( $fee->name ) && $fee->name === $own_fee_name ) {
				continue;
			}
			$base += (float) $fee->total;
		}
		$discount = $type === 'percent' ? $base * $amount / 100 : $amount;
		return max( 0, min( $base, $discount ) );
	}
}
