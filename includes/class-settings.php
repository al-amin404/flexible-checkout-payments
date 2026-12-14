<?php
defined( 'ABSPATH' ) || exit;

class FCP_Settings {
	private static $instance;

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public static function get() {
		return wp_parse_args(
			get_option( 'fcp_settings', array() ),
			array(
				'enabled'          => 'yes',
				'label_cod'        => __( 'Cash on Delivery', 'flexible-checkout-payments' ),
				'label_full'       => __( 'Full Pay', 'flexible-checkout-payments' ),
				'label_split'      => __( 'Split Payment', 'flexible-checkout-payments' ),
				'description_cod'  => __( 'Pay the full amount in cash when your order arrives.', 'flexible-checkout-payments' ),
				'description_split'=> __( 'Pay a preset percentage online now and settle the remainder on delivery.', 'flexible-checkout-payments' ),
				'description_full' => __( 'Pay 100% online now with your preferred digital method.', 'flexible-checkout-payments' ),
				'cash_gateways'    => "cod\n",
				'split_minimum'    => 30,
				'split_presets'    => '30,50,75',
				'cod_discount_type'=> 'none',
				'cod_discount_amount'=> '',
				'full_discount_type'=> 'none',
				'full_discount_amount'=> '',
				'split_discount_type'=> 'none',
				'split_discount_amount'=> '',
				'restrictions'     => array(),
			)
		);
	}

	public function add_menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Flexible Checkout Payments', 'flexible-checkout-payments' ),
			__( 'Flexible Checkout Payments', 'flexible-checkout-payments' ),
			'manage_woocommerce',
			'flexible-checkout-payments',
			array( $this, 'render_page' )
		);
	}

	public function register_settings() {
		register_setting( 'fcp_settings_group', 'fcp_settings', array( $this, 'sanitize' ) );
	}

	public function sanitize( $input ) {
		$output = array();
		$output['enabled'] = isset( $input['enabled'] ) ? 'yes' : 'no';
		foreach ( array( 'label_cod', 'label_full', 'label_split', 'description_cod', 'description_split', 'description_full' ) as $key ) {
			$output[ $key ] = sanitize_text_field( $input[ $key ] ?? '' );
		}
		$output['cash_gateways'] = sanitize_textarea_field( $input['cash_gateways'] ?? "cod\n" );
		$output['split_minimum'] = max( 1, min( 99, absint( $input['split_minimum'] ?? 30 ) ) );
		$preset_values = array();
		foreach ( array_filter( array_map( 'absint', explode( ',', (string) ( $input['split_presets'] ?? '20,30,50,75' ) ) ) ) as $preset ) {
			if ( $preset >= 1 && $preset <= 100 ) {
				$preset_values[] = $preset;
			}
		}
		$output['split_presets'] = implode( ',', array_unique( $preset_values ) );

		foreach ( array( 'cod', 'full', 'split' ) as $mode ) {
			$discount_type = $input[ $mode . '_discount_type' ] ?? 'none';
			$output[ $mode . '_discount_type' ] = in_array( $discount_type, array( 'none', 'percent', 'fixed' ), true ) ? $discount_type : 'none';
			$output[ $mode . '_discount_amount' ] = wc_format_decimal( $input[ $mode . '_discount_amount' ] ?? 0 );
		}

		$output['restrictions'] = array();
		if ( ! empty( $input['restrictions'] ) && is_array( $input['restrictions'] ) ) {
			foreach ( $input['restrictions'] as $rule ) {
				$categories = isset( $rule['categories'] ) ? ( is_array( $rule['categories'] ) ? $rule['categories'] : explode( ',', (string) $rule['categories'] ) ) : array();
				$tags = isset( $rule['tags'] ) ? ( is_array( $rule['tags'] ) ? $rule['tags'] : explode( ',', (string) $rule['tags'] ) ) : array();
				$shipping = isset( $rule['shipping'] ) ? ( is_array( $rule['shipping'] ) ? $rule['shipping'] : explode( ',', (string) $rule['shipping'] ) ) : array();
				$clean_rule = array(
					'gateway'        => sanitize_text_field( $rule['gateway'] ?? '' ),
					'categories'     => array_filter( array_map( 'sanitize_title', $categories ) ),
					'tags'           => array_filter( array_map( 'sanitize_title', $tags ) ),
					'shipping'       => array_filter( array_map( array( $this, 'sanitize_shipping_method_id' ), $shipping ) ),
					'category_match' => ( $rule['category_match'] ?? 'any' ) === 'all' ? 'all' : 'any',
					'tag_match'      => ( $rule['tag_match'] ?? 'any' ) === 'all' ? 'all' : 'any',
				);
				if ( $clean_rule['gateway'] || $clean_rule['categories'] || $clean_rule['tags'] || $clean_rule['shipping'] ) {
					$output['restrictions'][] = $clean_rule;
				}
			}
		}
		return $output;
	}

	public function sanitize_shipping_method_id( $method_id ) {
		$method_id = strtolower( trim( (string) $method_id ) );
		return preg_match( '/^[a-z0-9_-]+(?::[0-9]+)?$/', $method_id ) ? $method_id : '';
	}

	public function enqueue_assets( $hook ) {
		if ( strpos( (string) $hook, 'flexible-checkout-payments' ) === false ) {
			return;
		}
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_script( 'selectWoo' );
		wp_enqueue_style( 'fcp-admin', FCP_PLUGIN_URL . 'assets/admin.css', array( 'woocommerce_admin_styles' ), '1.0.0' );
		wp_enqueue_script( 'fcp-admin', FCP_PLUGIN_URL . 'assets/admin.js', array( 'jquery', 'selectWoo' ), '1.0.0', true );
	}

	private function split_rule_values( $value ) {
		if ( is_array( $value ) ) {
			return array_filter( array_map( 'sanitize_text_field', $value ) );
		}
		return array_filter( array_map( 'trim', preg_split( '/[,]+/', (string) $value ) ) );
	}

	private function term_options( $taxonomy ) {
		$options = array();
		$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false, 'orderby' => 'name', 'order' => 'ASC' ) );
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$options[ $term->slug ] = $term->name;
			}
		}
		return $options;
	}

	private function shipping_options() {
		$options = array();
		if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
			return $options;
		}
		foreach ( WC_Shipping_Zones::get_zones() as $zone ) {
			foreach ( (array) ( $zone['shipping_methods'] ?? array() ) as $method ) {
				if ( empty( $method->enabled ) || $method->enabled !== 'yes' ) {
					continue;
				}
				$instance_id = $method->get_instance_id();
				$ids = $instance_id ? array( $method->id . ':' . $instance_id, $method->id ) : array( $method->id );
				foreach ( $ids as $id ) {
					$options[ $id ] = $zone['zone_name'] . ' — ' . $method->get_title() . ' (' . $id . ')';
				}
			}
		}
		$zone = new WC_Shipping_Zone( 0 );
		foreach ( $zone->get_shipping_methods( true ) as $method ) {
			$instance_id = $method->get_instance_id();
			$ids = $instance_id ? array( $method->id . ':' . $instance_id, $method->id ) : array( $method->id );
			foreach ( $ids as $id ) {
				$options[ $id ] = __( 'Locations not covered', 'woocommerce' ) . ' — ' . $method->get_title() . ' (' . $id . ')';
			}
		}
		return $options;
	}

	public function render_page() {
		$settings = self::get();
		$gateways = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Flexible Checkout Payments', 'flexible-checkout-payments' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'fcp_settings_group' ); ?>
				<table class="form-table fcp-general-settings" role="presentation">
					<tr>
						<th><?php esc_html_e( 'Enable Plugin', 'flexible-checkout-payments' ); ?></th>
						<td><label><input type="checkbox" name="fcp_settings[enabled]" value="yes" <?php checked( $settings['enabled'], 'yes' ); ?>> <?php esc_html_e( 'Replace default checkout payment list with COD / Split / Full Pay modes', 'flexible-checkout-payments' ); ?></label></td>
					</tr>
					<tr>
						<th><label for="fcp_cash_gateways"><?php esc_html_e( 'Cash Gateway IDs', 'flexible-checkout-payments' ); ?></label></th>
						<td><input id="fcp_cash_gateways" class="regular-text" name="fcp_settings[cash_gateways]" value="<?php echo esc_attr( implode( ', ', array_filter( preg_split( '/[\r\n,]+/', (string) $settings['cash_gateways'] ) ) ) ); ?>"></td>
					</tr>
					<tr>
						<th><label for="fcp_split_minimum"><?php esc_html_e( 'Minimum Split %', 'flexible-checkout-payments' ); ?></label></th>
						<td><input id="fcp_split_minimum" type="number" min="1" max="99" name="fcp_settings[split_minimum]" value="<?php echo esc_attr( $settings['split_minimum'] ); ?>"></td>
					</tr>
					<tr>
						<th><label for="fcp_split_presets"><?php esc_html_e( 'Split Preset Buttons (%)', 'flexible-checkout-payments' ); ?></label></th>
						<td><input id="fcp_split_presets" class="regular-text" name="fcp_settings[split_presets]" value="<?php echo esc_attr( $settings['split_presets'] ); ?>"><p class="description"><?php esc_html_e( 'Comma-separated preset buttons shown at checkout. Values below Minimum Split % are automatically hidden.', 'flexible-checkout-payments' ); ?></p></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Payment Modes & Discounts', 'flexible-checkout-payments' ); ?></h2>
				<table class="widefat striped fcp-mode-discounts">
					<thead><tr>
						<th><?php esc_html_e( 'Mode', 'flexible-checkout-payments' ); ?></th>
						<th><?php esc_html_e( 'Label', 'flexible-checkout-payments' ); ?></th>
						<th><?php esc_html_e( 'Description', 'flexible-checkout-payments' ); ?></th>
						<th><?php esc_html_e( 'Discount Type', 'flexible-checkout-payments' ); ?></th>
						<th><?php esc_html_e( 'Amount', 'flexible-checkout-payments' ); ?></th>
					</tr></thead>
					<tbody>
						<?php foreach ( array( 'cod' => 'COD', 'split' => 'SPLIT', 'full' => 'FULL' ) as $mode => $title ) : ?>
							<tr>
								<td><code><?php echo esc_html( $title ); ?></code></td>
								<td><input class="regular-text" name="fcp_settings[label_<?php echo esc_attr( $mode ); ?>]" value="<?php echo esc_attr( $settings[ 'label_' . $mode ] ); ?>"></td>
								<td><input class="regular-text" name="fcp_settings[description_<?php echo esc_attr( $mode ); ?>]" value="<?php echo esc_attr( $settings[ 'description_' . $mode ] ); ?>"></td>
								<td>
									<select name="fcp_settings[<?php echo esc_attr( $mode ); ?>_discount_type]">
										<?php foreach ( array( 'none' => __( 'None', 'flexible-checkout-payments' ), 'percent' => __( 'Percentage (%)', 'flexible-checkout-payments' ), 'fixed' => __( 'Fixed amount', 'flexible-checkout-payments' ) ) as $value => $label ) : ?>
											<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings[ $mode . '_discount_type' ], $value ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								</td>
								<td><input type="number" step="0.01" min="0" name="fcp_settings[<?php echo esc_attr( $mode ); ?>_discount_amount]" value="<?php echo esc_attr( $settings[ $mode . '_discount_amount' ] ); ?>"></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<h2><?php esc_html_e( 'Category & Tag Gateway Restrictions', 'flexible-checkout-payments' ); ?></h2>
				<p><?php esc_html_e( 'Search and select categories, tags, and configured shipping methods.', 'flexible-checkout-payments' ); ?></p>
				<table class="widefat fcp-restrictions-table"><thead><tr><th><?php esc_html_e( 'Gateway', 'flexible-checkout-payments' ); ?></th><th><?php esc_html_e( 'Match Mode', 'flexible-checkout-payments' ); ?></th><th><?php esc_html_e( 'Categories (slug)', 'flexible-checkout-payments' ); ?></th><th><?php esc_html_e( 'Tags (slug)', 'flexible-checkout-payments' ); ?></th><th><?php esc_html_e( 'Shipping methods', 'flexible-checkout-payments' ); ?></th></tr></thead><tbody>
					<?php
					$rules = ! empty( $settings['restrictions'] ) ? $settings['restrictions'] : array( array() );
					$category_options = $this->term_options( 'product_cat' );
					$tag_options = $this->term_options( 'product_tag' );
					$shipping_options = $this->shipping_options();
					foreach ( $rules as $index => $rule ) :
					?>
						<tr>
							<td>
								<select class="fcp-enhanced-select" name="fcp_settings[restrictions][<?php echo esc_attr( $index ); ?>][gateway]" data-placeholder="<?php esc_attr_e( 'Select gateway', 'flexible-checkout-payments' ); ?>">
									<option value=""></option>
									<?php foreach ( $gateways as $gateway_id => $gateway ) : ?>
										<option value="<?php echo esc_attr( $gateway_id ); ?>" <?php selected( $rule['gateway'] ?? '', $gateway_id ); ?>><?php echo esc_html( $gateway->get_title() . ' (' . $gateway_id . ')' ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
							<td>
								<label class="fcp-match-label"><?php esc_html_e( 'Categories', 'flexible-checkout-payments' ); ?>
									<select class="fcp-enhanced-select" name="fcp_settings[restrictions][<?php echo esc_attr( $index ); ?>][category_match]">
										<option value="any" <?php selected( $rule['category_match'] ?? 'any', 'any' ); ?>><?php esc_html_e( 'Any item in cart matches', 'flexible-checkout-payments' ); ?></option>
										<option value="all" <?php selected( $rule['category_match'] ?? 'any', 'all' ); ?>><?php esc_html_e( 'All selected match', 'flexible-checkout-payments' ); ?></option>
									</select>
								</label>
								<label class="fcp-match-label"><?php esc_html_e( 'Tags', 'flexible-checkout-payments' ); ?>
									<select class="fcp-enhanced-select" name="fcp_settings[restrictions][<?php echo esc_attr( $index ); ?>][tag_match]">
										<option value="any" <?php selected( $rule['tag_match'] ?? 'any', 'any' ); ?>><?php esc_html_e( 'Any item in cart matches', 'flexible-checkout-payments' ); ?></option>
										<option value="all" <?php selected( $rule['tag_match'] ?? 'any', 'all' ); ?>><?php esc_html_e( 'All selected match', 'flexible-checkout-payments' ); ?></option>
									</select>
								</label>
							</td>
							<td>
								<select class="fcp-enhanced-select" multiple="multiple" name="fcp_settings[restrictions][<?php echo esc_attr( $index ); ?>][categories][]" data-placeholder="<?php esc_attr_e( 'Search categories...', 'flexible-checkout-payments' ); ?>">
									<?php foreach ( $category_options as $slug => $name ) : ?>
										<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( in_array( $slug, $this->split_rule_values( $rule['categories'] ?? array() ), true ), true ); ?>><?php echo esc_html( $name ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
							<td>
								<select class="fcp-enhanced-select" multiple="multiple" name="fcp_settings[restrictions][<?php echo esc_attr( $index ); ?>][tags][]" data-placeholder="<?php esc_attr_e( 'Search tags...', 'flexible-checkout-payments' ); ?>">
									<?php foreach ( $tag_options as $slug => $name ) : ?>
										<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( in_array( $slug, $this->split_rule_values( $rule['tags'] ?? array() ), true ), true ); ?>><?php echo esc_html( $name ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
							<td>
								<select class="fcp-enhanced-select" multiple="multiple" name="fcp_settings[restrictions][<?php echo esc_attr( $index ); ?>][shipping][]" data-placeholder="<?php esc_attr_e( 'Search shipping methods...', 'flexible-checkout-payments' ); ?>">
									<?php foreach ( $shipping_options as $id => $name ) : ?>
										<option value="<?php echo esc_attr( $id ); ?>" <?php selected( in_array( $id, $this->split_rule_values( $rule['shipping'] ?? array() ), true ), true ); ?>><?php echo esc_html( $name ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody></table>
				<p><button type="button" class="button button-secondary" id="fcp-add-rule"><?php esc_html_e( 'Add Rule', 'flexible-checkout-payments' ); ?></button></p>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
