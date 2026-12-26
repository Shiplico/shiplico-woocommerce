<?php
/**
 * Tests of the pickup point of the buyer.
 *
 * @package Shiplico_WooCommerce
 */

class PickupPointsTest extends ShopTestCase {

	private const POINT = array(
		'id'         => '066974',
		'network'    => 'mondial_relay',
		'name'       => 'Tabac de la Gare',
		'address'    => '8 rue du Depart',
		'postalCode' => '75014',
		'city'       => 'Paris',
		'latitude'   => 48.8421,
		'longitude'  => 2.3219,
	);

	private function buy( string $status = 'processing' ): WC_Order {
		$order = $this->create_order( array( array( $this->create_product( '0.5' ), 2 ) ) );
		$order->set_shipping_country( 'FR' );
		$order->set_shipping_postcode( '75014' );
		$order->set_shipping_city( 'Paris' );
		$order->set_status( $status );
		$order->save();

		return $order;
	}

	private function ask( WC_Order $order, string $method = 'GET', array $values = array(), ?string $key = null ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/shiplico/v1/orders/' . $order->get_id() . '/pickup-points' );
		$request->set_query_params( array( 'key' => $key ?? $order->get_order_key() ) + ( 'GET' === $method ? $values : array() ) );
		if ( 'POST' === $method ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( $values ) );
		}

		return rest_do_request( $request );
	}

	public function set_up() {
		parent::set_up();
		update_option( 'woocommerce_weight_unit', 'kg' );
	}

	public function test_the_buyer_sees_the_points_of_the_delivery_mode() {
		$this->will_answer( 200, array( 'member' => array( self::POINT ) ) );

		$answer = $this->ask( $this->buy() )->get_data();

		$this->assertSame( 'choice', $answer['status'] );
		$this->assertSame( '8 rue du Depart, 75014 Paris', $answer['points'][0]['address'] );
		$this->assertNull( $answer['chosen'] );
		$this->assertStringEndsWith( '/pickup-points?deliveryMode=Express%20delivery&country=FR&postalCode=75014&city=Paris&weight=1000', $this->calls[0]['url'] );
	}

	public function test_a_search_elsewhere_forgets_the_city_of_the_order() {
		$this->will_answer( 200, array( 'member' => array() ) );

		$this->assertSame( '69001', $this->ask( $this->buy(), 'GET', array( 'postalCode' => '69001' ) )->get_data()['postalCode'] );
		$this->assertStringNotContainsString( 'city=', $this->calls[0]['url'] );
	}

	public function test_a_home_delivery_shows_nothing() {
		$this->will_answer( 404 );

		$this->assertSame( array( 'status' => 'none' ), $this->ask( $this->buy() )->get_data() );
	}

	public function test_another_person_cannot_read_the_order() {
		$order = $this->buy();

		$this->assertSame( 401, $this->ask( $order, 'GET', array(), 'wc_order_wrong' )->get_status() );
		$this->assertSame( 401, $this->ask( $order, 'POST', array( 'point' => '066974' ), '' )->get_status() );
		$this->assertCount( 0, $this->calls );
	}

	public function test_the_choice_goes_to_shiplico() {
		$order = $this->buy();
		$this->will_answer( 200, array( 'member' => array( self::POINT ) ) );
		$this->will_answer( 200 );

		$answer = $this->ask( $order, 'POST', array( 'point' => '066974' ) );

		$this->assertSame( array( 'chosen' => 'Tabac de la Gare, 8 rue du Depart, 75014 Paris' ), $answer->get_data() );
		$this->assertSame( 'PUT', $this->calls[1]['method'] );
		$this->assertSame( array( '066974', 'mondial_relay' ), array( $this->calls[1]['body']['pickupPoint'], $this->calls[1]['body']['pickupNetwork'] ) );
	}

	public function test_an_unpaid_order_keeps_the_choice_for_later() {
		$order = $this->buy( 'on-hold' );
		$this->will_answer( 200, array( 'member' => array( self::POINT ) ) );

		$this->assertSame( 200, $this->ask( $order, 'POST', array( 'point' => '066974' ) )->get_status() );
		$this->assertCount( 1, $this->calls );
		$this->assertSame( '066974', Shiplico_WC_Order_Data::build( wc_get_order( $order->get_id() ) )['pickupPoint'] );
	}

	public function test_an_unknown_point_is_refused() {
		$order = $this->buy();
		$this->will_answer( 200, array( 'member' => array( self::POINT ) ) );

		$this->assertSame( 422, $this->ask( $order, 'POST', array( 'point' => '000001' ) )->get_status() );
		$this->assertNull( Shiplico_WC_Pickup_Points::choice( wc_get_order( $order->get_id() ) ) );
	}

	public function test_the_point_does_not_change_after_the_label() {
		$order = $this->buy();
		$this->will_answer( 200, array( 'member' => array( self::POINT ) ) );
		$this->will_answer( 409 );

		$this->assertSame( 409, $this->ask( $order, 'POST', array( 'point' => '066974' ) )->get_status() );
		$this->assertNull( Shiplico_WC_Pickup_Points::choice( wc_get_order( $order->get_id() ) ) );
	}

	public function test_a_failure_of_shiplico_keeps_the_choice_and_tries_again() {
		$order = $this->buy();
		$this->will_answer( 200, array( 'member' => array( self::POINT ) ) );
		$this->will_not_answer();

		$this->assertSame( 200, $this->ask( $order, 'POST', array( 'point' => '066974' ) )->get_status() );
		$this->assertNotEmpty( $this->pending( Shiplico_WC_Sender::ACTION ) );
	}

	public function test_the_page_of_the_order_has_the_map() {
		$order = $this->buy();

		ob_start();
		do_action( 'woocommerce_thankyou', $order->get_id() );
		$this->assertStringContainsString( 'data-shiplico-pickup-point="', ob_get_clean() );
		$this->assertTrue( wp_script_is( 'shiplico-pickup-point' ) );

		$order->set_status( 'completed' );
		$order->save();
		ob_start();
		do_action( 'woocommerce_view_order', $order->get_id() );
		$this->assertStringNotContainsString( 'data-shiplico-pickup-point', ob_get_clean() );
	}
}
