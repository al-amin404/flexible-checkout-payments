<?php
defined( 'ABSPATH' ) || exit;

class FCP_Split_Charge {
	private static $instance;
	private $order_id = 0;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'start_for_order' ), 10, 3 );
		add_action( 'woocommerce_before_pay_action', array( $this, 'start_for_order_pay' ), 10, 1 );
		add_action( 'woocommerce_pre_payment_complete', array( $this, 'stop_filter' ), 1, 1 );
	}

	public function start_for_order( $order_id, $posted_data = array(), $order = null ) {
		$this->activate( $order_id );
	}

	public function start_for_order_pay( $order ) {
		$order_id = is_a( $order, 'WC_Order' ) ? $order->get_id() : absint( $order );
		$this->activate( $order_id );
	}

	private function activate( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_fcp_mode', true ) !== 'split' ) {
			return;
		}
		$this->order_id = $order_id;
		add_filter( 'woocommerce_order_get_total', array( $this, 'filter_total' ), 20, 2 );
	}

	public function filter_total( $total, $order ) {
		if ( ! is_a( $order, 'WC_Order' ) || (int) $order->get_id() !== (int) $this->order_id ) {
			return $total;
		}
		$payable = $order->get_meta( '_fcp_payable_now', true );
		return $payable !== '' ? wc_format_decimal( $payable, wc_get_price_decimals() ) : $total;
	}

	public function stop_filter( $order_id ) {
		remove_filter( 'woocommerce_order_get_total', array( $this, 'filter_total' ), 20 );
		$this->order_id = 0;
	}
}
