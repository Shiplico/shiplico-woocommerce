<?php
/**
 * Tests of the order in the format of the API.
 *
 * @package Shiplico_WooCommerce
 */

class OrderDataTest extends ShopTestCase {

	public function test_describes_the_order() {
		update_option( 'woocommerce_weight_unit', 'lbs' );
		$order = $this->create_order( array( array( $this->create_product( '1.2' ), 2 ), array( $this->create_product( '0.4' ), 1 ) ) );

		$data = Shiplico_WC_Order_Data::build( $order );
		$this->assertSame( array( 2, 1 ), array_column( $data['articles'], 'quantity' ) );
		$this->assertSame( array( 544, 181 ), array_column( $data['articles'], 'weight' ) );
		unset( $data['articles'], $data['currency'], $data['shippingPrice'] );

		$this->assertSame(
			array(
				'reference'    => $order->get_order_number(),
				'deliveryMode' => 'Express delivery',
				'recipient'    => array(
					'name'       => 'Alix Example',
					'line1'      => '1 Test Street',
					'postalCode' => '78701',
					'city'       => 'Austin',
					'state'      => 'TX',
					'country'    => 'US',
					'phone'      => '+15125550100',
					'email'      => 'buyer@example.com',
				),
				'placedAt'     => $order->get_date_created()->date( DATE_ATOM ),
				'weight'       => '2.8',
				'weightUnit'   => 'lb',
			),
			$data
		);
	}

	public function test_describes_the_articles_for_customs() {
		$product = $this->create_product( '1' );
		$product->set_name( 'Soap' );
		$product->set_sku( 'SOAP' );
		$product->save();
		$order = $this->create_order( array( array( $product, 2 ), array( $this->create_product( '', true ), 1 ) ) );
		$item  = current( $order->get_items() );
		$item->set_subtotal( '15' );
		$item->set_total( '13' );
		$item->save();
		$order->set_currency( 'EUR' );
		$order->set_shipping_total( '12.9' );
		$data = Shiplico_WC_Order_Data::build( $order );

		$this->assertCount( 1, $data['articles'] );
		$this->assertSame( array( 'Soap', 2, 650, 'SOAP' ), array( $data['articles'][0]['name'], $data['articles'][0]['quantity'], $data['articles'][0]['unitPrice'], $data['articles'][0]['reference'] ) );
		$this->assertSame( array( 'EUR', 1290 ), array( $data['currency'], $data['shippingPrice'] ) );
	}

	public function test_never_invents_a_weight() {
		$order = $this->create_order( array( array( $this->create_product( '1' ), 1 ), array( $this->create_product( '' ), 1 ) ) );

		$this->assertArrayNotHasKey( 'weight', Shiplico_WC_Order_Data::build( $order ) );
	}

	public function test_does_not_weigh_a_download() {
		$order = $this->create_order( array( array( $this->create_product( '1' ), 1 ), array( $this->create_product( '', true ), 1 ) ) );

		$this->assertSame( '1', Shiplico_WC_Order_Data::build( $order )['weight'] );
	}

	public function test_does_not_weigh_a_refunded_product() {
		$order = $this->create_order( array( array( $this->create_product( '1.5' ), 3 ) ) );
		$order->calculate_totals();
		$item = current( $order->get_items() );
		wc_create_refund(
			array(
				'order_id'   => $order->get_id(),
				'amount'     => 10,
				'line_items' => array(
					$item->get_id() => array(
						'qty'          => 1,
						'refund_total' => 10,
					),
				),
			)
		);

		$this->assertSame( '3', Shiplico_WC_Order_Data::build( wc_get_order( $order->get_id() ) )['weight'] );
	}

	public function test_reads_the_point_of_the_colissimo_plugin() {
		$order = $this->create_order( array( array( $this->create_product( '1' ), 1 ) ) );
		$order->update_meta_data( '_lpc_meta_pickUpLocationId', '767600' );
		$data = Shiplico_WC_Order_Data::build( $order );

		$this->assertSame( array( '767600', 'colissimo' ), array( $data['pickupPoint'], $data['pickupNetwork'] ) );
	}

	public function test_another_plugin_can_add_a_point() {
		add_filter(
			'shiplico_order_data',
			static function ( $data, $order ) {
				return array(
					'pickupPoint'   => $order->get_meta( 'my_point' ),
					'pickupNetwork' => 'mondial_relay',
				) + $data;
			},
			10,
			2
		);
		$order = $this->create_order( array( array( $this->create_product( '1' ), 1 ) ) );
		$order->update_meta_data( 'my_point', '012345' );

		$this->assertSame( '012345', Shiplico_WC_Order_Data::build( $order )['pickupPoint'] );
	}

	public function test_does_not_send_the_region_of_other_countries() {
		$order = $this->create_order( array( array( $this->create_product( '1' ), 1 ) ) );
		$order->set_shipping_country( 'JP' );
		$order->set_shipping_state( 'JP13' );

		$this->assertArrayNotHasKey( 'state', Shiplico_WC_Order_Data::build( $order )['recipient'] );
	}

	/**
	 * @dataProvider methods
	 */
	public function test_skips_the_orders_without_a_parcel( string $method, bool $expected ) {
		$order = $this->create_order( array( array( $this->create_product( '1' ), 1 ) ), $method );

		$this->assertSame( $expected, Shiplico_WC_Order_Data::must_ship( $order ) );
	}

	public function methods(): array {
		return array(
			'delivery'                => array( 'flat_rate', true ),
			'download'                => array( '', false ),
			'local pickup'            => array( 'local_pickup', false ),
			'local pickup of a block' => array( 'pickup_location', false ),
		);
	}
}
