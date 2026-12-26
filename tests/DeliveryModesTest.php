<?php
/**
 * Tests of the delivery modes.
 *
 * @package Shiplico_WooCommerce
 */

class DeliveryModesTest extends ShopTestCase {

	private const MODE = array(
		'id'          => '01a2b37d-e983-759f-9665-cf30719afbec',
		'name'        => 'Express delivery',
		'description' => '1 working day',
		'currency'    => 'EUR',
		'prices'      => array(
			array(
				'country'   => 'FR',
				'maxWeight' => 30000,
				'amount'    => 1200,
			),
			array(
				'country'   => 'FR',
				'maxWeight' => 1000,
				'amount'    => 549,
			),
			array(
				'country'   => 'BE',
				'maxWeight' => 5000,
				'amount'    => 900,
			),
		),
	);

	public function set_up() {
		parent::set_up();
		update_option( 'woocommerce_currency', 'EUR' );
		update_option( 'woocommerce_weight_unit', 'kg' );
		update_option( 'woocommerce_ship_to_countries', '' );
		// WooCommerce loads the methods once for each request.
		WC()->shipping()->unregister_shipping_methods();
	}

	public function tear_down() {
		WC()->cart->empty_cart();
		WC()->customer->set_is_vat_exempt( false );
		parent::tear_down();
	}

	/**
	 * @param array<int, array<string, mixed>> $modes
	 */
	private function offer( array ...$modes ): void {
		$this->will_answer( 200, array( 'member' => $modes ) );
		Shiplico_WC_Delivery_Modes::refresh_later();
	}

	/**
	 * @return array<string, WC_Shipping_Rate> by name
	 */
	private function rates( string $country, string $weight = '0.4', int $quantity = 1, string $postcode = '' ): array {
		WC()->cart->empty_cart();
		// WooCommerce 9.0 keeps the old rates when no shipping method is left.
		WC()->shipping()->reset_shipping();
		WC()->customer->set_shipping_location( $country, '', $postcode );
		WC()->customer->set_billing_location( $country );
		WC()->cart->add_to_cart( $this->create_product( $weight )->get_id(), $quantity );
		WC()->cart->calculate_totals();
		$packages = WC()->shipping()->get_packages();

		return array_column(
			array_map(
				static function ( $rate ) {
					return array(
						'name' => $rate->get_label(),
						'rate' => $rate,
					);
				},
				$packages[0]['rates'] ?? array()
			),
			'rate',
			'name'
		);
	}

	private function price( WC_Shipping_Rate $rate ): string {
		return wc_format_decimal( (float) $rate->get_cost() + $rate->get_shipping_tax(), 2 );
	}

	public function test_the_price_follows_the_country_and_the_weight() {
		$this->offer( self::MODE );

		$this->assertSame( '5.49', $this->price( $this->rates( 'FR' )['Express delivery'] ) );
		$this->assertTrue( WC()->cart->needs_shipping() );
		$this->assertSame( '15.49', wc_format_decimal( WC()->cart->get_total( 'edit' ), 2 ) );
		$this->assertSame( '12.00', $this->price( $this->rates( 'FR', '0.4', 3 )['Express delivery'] ) );
		$this->assertSame( '9.00', $this->price( $this->rates( 'BE' )['Express delivery'] ) );
		$this->assertSame( array(), $this->rates( 'BE', '6' ) );
		$this->assertSame( array(), $this->rates( 'DE' ) );
	}

	public function test_an_overseas_postcode_has_its_own_price() {
		$overseas = array(
			'country'   => 'RE',
			'maxWeight' => 30000,
			'amount'    => 1202,
		);
		$this->offer( array( 'prices' => array_merge( self::MODE['prices'], array( $overseas ) ) ) + self::MODE );

		$this->assertSame( '12.02', $this->price( $this->rates( 'FR', '0.4', 1, '97400' )['Express delivery'] ) );
		$this->assertSame( array(), $this->rates( 'FR', '0.4', 1, '97200' ) );
		$this->assertSame( '5.49', $this->price( $this->rates( 'FR', '0.4', 1, '75001' )['Express delivery'] ) );
	}

	public function test_the_delivery_is_free_from_an_amount() {
		$this->offer( array( 'freeFrom' => 2000 ) + self::MODE );

		$this->assertSame( '5.49', $this->price( $this->rates( 'FR', '0.1' )['Express delivery'] ) );
		$this->assertSame( '0.00', $this->price( $this->rates( 'FR', '0.1', 2 )['Express delivery'] ) );
	}

	public function test_the_price_already_includes_the_tax() {
		update_option( 'woocommerce_calc_taxes', 'yes' );
		WC_Tax::_insert_tax_rate(
			array(
				'tax_rate_country'  => 'FR',
				'tax_rate_state'    => '',
				'tax_rate'          => '20.0000',
				'tax_rate_name'     => 'VAT',
				'tax_rate_priority' => '1',
				'tax_rate_compound' => '0',
				'tax_rate_shipping' => '1',
				'tax_rate_order'    => '1',
				'tax_rate_class'    => '',
			)
		);
		$this->offer( self::MODE );

		$rate = $this->rates( 'FR' )['Express delivery'];
		$this->assertSame( '5.49', $this->price( $rate ) );
		$this->assertEqualsWithDelta( 0.915, $rate->get_shipping_tax(), 0.001 );
		$this->assertEqualsWithDelta( 12 + 5.49, (float) WC()->cart->get_total( 'edit' ), 0.011 );

		WC()->customer->set_is_vat_exempt( true );
		WC_Cache_Helper::get_transient_version( 'shipping', true );
		$rate = $this->rates( 'FR' )['Express delivery'];
		$this->assertEqualsWithDelta( 4.575, (float) $rate->get_cost(), 0.001 );
		$this->assertEqualsWithDelta( 0, $rate->get_shipping_tax(), 0.001 );
	}

	public function test_another_currency_hides_the_mode() {
		$this->offer( array( 'currency' => 'USD' ) + self::MODE );

		$this->assertSame( array(), $this->rates( 'FR' ) );
	}

	public function test_the_buyer_reads_the_delay() {
		$this->offer( self::MODE );
		$rate = $this->rates( 'FR' )['Express delivery'];

		if ( is_callable( array( $rate, 'get_description' ) ) ) {
			$this->assertSame( '1 working day', $rate->get_description() );
		}
		ob_start();
		do_action( 'woocommerce_after_shipping_rate', $rate, 0 );
		$this->assertStringContainsString( '1 working day', ob_get_clean() );
	}

	public function test_a_message_of_shiplico_reads_the_modes_again() {
		update_option( Shiplico_WC_Webhook::OPTION, array( 'secret' => 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw' ) );
		$request = new WP_REST_Request( 'POST', '/shiplico/v1/webhook' );
		$request->set_body( '{"type":"delivery_modes.updated","data":{"shop":"Test"}}' );
		$this->assertSame( 204, Shiplico_WC_Webhook::receive( $request )->get_status() );
		$this->assertCount( 1, $this->pending( Shiplico_WC_Delivery_Modes::ACTION ) );
	}

	public function test_a_failure_keeps_the_old_modes() {
		$this->offer( self::MODE );
		$this->will_not_answer();

		try {
			Shiplico_WC_Delivery_Modes::refresh_later();
			$this->fail( 'The queue must record the failure.' );
		} catch ( Shiplico_WC_API_Exception $exception ) {
			$this->assertCount( 1, Shiplico_WC_Delivery_Modes::all() );
		}
	}

	public function test_a_shop_without_a_key_forgets_the_modes() {
		$this->offer( self::MODE );
		delete_option( 'woocommerce_shiplico_settings' );
		Shiplico_WC_Delivery_Modes::refresh_later();

		$this->assertSame( array(), Shiplico_WC_Delivery_Modes::all() );
		$this->assertSame( array(), $this->pending( Shiplico_WC_Delivery_Modes::ACTION ) );
		$this->assertArrayNotHasKey( 'shiplico', apply_filters( 'woocommerce_shipping_methods', array() ) );
	}
}
