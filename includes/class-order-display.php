<?php
defined( 'ABSPATH' ) || exit;

class FCP_Order_Display {
	private static $instance;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'woocommerce_thankyou', array( $this, 'thankyou' ), 20 );
		add_action( 'woocommerce_email_order_meta', array( $this, 'email_meta' ), 10, 3 );
		add_action( 'add_meta_boxes', array( $this, 'add_admin_box' ) );
		add_filter( 'woocommerce_order_actions', array( $this, 'add_order_action' ) );
		add_action( 'woocommerce_order_action_fcp_mark_balance_collected', array( $this, 'mark_balance_collected' ) );
	}

	public function rows( $order ) {
		$mode = $order->get_meta( '_fcp_mode', true );
		if ( ! $mode ) {
			return array();
		}
		$labels = FCP_Checkout::labels();
		$rows = array(
			__( 'Payment mode', 'flexible-checkout-payments' ) => $labels[ $mode ] ?? ucfirst( $mode ),
			__( 'Paid now', 'flexible-checkout-payments' )     => wc_price( (float) $order->get_meta( '_fcp_payable_now', true ) ),
		);
		if ( $mode === 'split' ) {
			$rows[ __( 'Due on delivery', 'flexible-checkout-payments' ) ] = wc_price( (float) $order->get_meta( '_fcp_due', true ) );
		}
		return $rows;
	}

	public function thankyou( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		echo '<section class="woocommerce-fcp-details"><h2>' . esc_html__( 'Payment details', 'flexible-checkout-payments' ) . '</h2><table class="woocommerce-table shop_table"><tbody>';
		foreach ( $this->rows( $order ) as $label => $value ) {
			echo '<tr><th>' . esc_html( $label ) . '</th><td>' . wp_kses_post( $value ) . '</td></tr>';
		}
		echo '</tbody></table></section>';
	}

	public function email_meta( $order, $sent_to_admin, $plain_text ) {
		$rows = $this->rows( $order );
		if ( ! $rows ) {
			return;
		}
		if ( $plain_text ) {
			echo "\n" . __( 'Payment details', 'flexible-checkout-payments' ) . "\n";
			foreach ( $rows as $label => $value ) {
				echo wp_strip_all_tags( $label ) . ': ' . wp_strip_all_tags( $value ) . "\n";
			}
		} else {
			echo '<h2>' . esc_html__( 'Payment details', 'flexible-checkout-payments' ) . '</h2><ul>';
			foreach ( $rows as $label => $value ) {
				echo '<li><strong>' . esc_html( $label ) . ':</strong> ' . wp_kses_post( $value ) . '</li>';
			}
			echo '</ul>';
		}
	}

	public function add_admin_box() {
		add_meta_box( 'fcp_order_details', __( 'Flexible Payment Details', 'flexible-checkout-payments' ), array( $this, 'render_admin_box' ), 'shop_order', 'side', 'default' );
		add_meta_box( 'fcp_order_details', __( 'Flexible Payment Details', 'flexible-checkout-payments' ), array( $this, 'render_admin_box' ), 'woocommerce_page_wc-orders', 'side', 'default' );
	}

	public function render_admin_box( $post ) {
		$order = wc_get_order( $post->ID );
		if ( ! $order ) {
			return;
		}
		foreach ( $this->rows( $order ) as $label => $value ) {
			echo '<p><strong>' . esc_html( $label ) . ':</strong> ' . wp_kses_post( $value ) . '</p>';
		}
		$collected = $order->get_meta( '_fcp_balance_collected', true );
		echo '<p><strong>' . esc_html__( 'Delivery balance', 'flexible-checkout-payments' ) . ':</strong> ' . ( $collected === 'yes' ? esc_html__( 'Collected', 'flexible-checkout-payments' ) : esc_html__( 'Pending', 'flexible-checkout-payments' ) ) . '</p>';
	}

	public function add_order_action( $actions ) {
		$actions['fcp_mark_balance_collected'] = __( 'Mark delivery balance collected', 'flexible-checkout-payments' );
		return $actions;
	}

	public function mark_balance_collected( $order ) {
		$order->update_meta_data( '_fcp_balance_collected', 'yes' );
		$order->save();
		$order->add_order_note( __( 'Delivery balance marked as collected.', 'flexible-checkout-payments' ) );
	}
}
