<?php
defined( 'ABSPATH' ) || exit;

class FCP_Restrictions {
	private static $instance;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'woocommerce_available_payment_gateways', array( $this, 'filter_gateways' ) );
	}

	public function cash_gateway_ids() {
		$settings = FCP_Settings::get();
		$ids = preg_split( '/[\r\n,]+/', (string) $settings['cash_gateways'] );
		$ids[] = 'cod';
		return array_unique( array_filter( array_map( 'sanitize_key', $ids ) ) );
	}

	private function split_list( $value ) {
		if ( is_array( $value ) ) {
			return array_filter( array_map( 'trim', $value ) );
		}
		return array_filter( array_map( 'trim', preg_split( '/[,]+/', (string) $value ) ) );
	}

	private function cart_ids( $taxonomy ) {
		$result = array();
		if ( ! WC()->cart ) {
			return $result;
		}
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product = $cart_item['data'];
			$product_id = $product ? $product->get_id() : 0;
			if ( $product instanceof WC_Product_Variation ) {
				$product_id = $product->get_parent_id();
			}
			if ( $taxonomy === 'shipping' ) {
				continue;
			}
			$terms = wp_get_object_terms( $product_id, $taxonomy, array( 'fields' => 'slugs' ) );
			if ( ! is_wp_error( $terms ) ) {
				$result = array_merge( $result, $terms );
			}
		}
		return array_unique( $result );
	}

	private function match_rule( $rule ) {
		$cart_categories = $this->cart_ids( 'product_cat' );
		$cart_tags = $this->cart_ids( 'product_tag' );

		$category_restricted = false;
		$categories = $this->split_list( $rule['categories'] ?? '' );
		if ( $categories ) {
			$matches = array_intersect( $categories, $cart_categories );
			$category_restricted = ( ( $rule['category_match'] ?? 'any' ) === 'all' ) ? count( $categories ) === count( array_intersect( $categories, $cart_categories ) ) : ! empty( $matches );
		}

		$tag_restricted = false;
		$tags = $this->split_list( $rule['tags'] ?? '' );
		if ( $tags ) {
			$matches = array_intersect( $tags, $cart_tags );
			$tag_restricted = ( ( $rule['tag_match'] ?? 'any' ) === 'all' ) ? count( $tags ) === count( array_intersect( $tags, $cart_tags ) ) : ! empty( $matches );
		}

		$shipping_restricted = false;
		$shipping_methods = $this->split_list( $rule['shipping'] ?? '' );
		if ( $shipping_methods && WC()->session ) {
			$chosen = WC()->session->get( 'chosen_shipping_methods', array() );
			foreach ( (array) $chosen as $method ) {
				$base = strstr( $method, ':', true );
				$base = $base ? $base : $method;
				if ( in_array( $method, $shipping_methods, true ) || in_array( $base, $shipping_methods, true ) ) {
					$shipping_restricted = true;
					break;
				}
			}
		}

		return $category_restricted || $tag_restricted || $shipping_restricted;
	}

	public function gateway_is_restricted( $gateway_id ) {
		foreach ( (array) FCP_Settings::get()['restrictions'] as $rule ) {
			if ( sanitize_key( $rule['gateway'] ?? '' ) === $gateway_id && $this->match_rule( $rule ) ) {
				return true;
			}
		}
		return false;
	}

	public function filter_gateways( $gateways ) {
		if ( FCP_Settings::get()['enabled'] !== 'yes' ) {
			return $gateways;
		}
		foreach ( array_keys( $gateways ) as $gateway_id ) {
			if ( $this->gateway_is_restricted( $gateway_id ) ) {
				unset( $gateways[ $gateway_id ] );
			}
		}
		return $gateways;
	}

	public function available_cash_gateways() {
		$result = array();
		$available = WC()->payment_gateways() ? WC()->payment_gateways()->get_available_payment_gateways() : array();
		foreach ( $this->cash_gateway_ids() as $id ) {
			if ( isset( $available[ $id ] ) ) {
				$result[] = $id;
			}
		}
		return $result;
	}

	public function available_non_cash_gateways() {
		$result = array();
		$cash = $this->cash_gateway_ids();
		$available = WC()->payment_gateways() ? WC()->payment_gateways()->get_available_payment_gateways() : array();
		foreach ( $available as $id => $gateway ) {
			if ( ! in_array( $id, $cash, true ) ) {
				$result[] = $id;
			}
		}
		return $result;
	}
}
