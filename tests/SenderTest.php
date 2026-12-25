<?php
/**
 * Tests of the sending of the orders.
 *
 * @package Shiplico_WooCommerce
 */

class SenderTest extends ShopTestCase {

	private function order(): WC_Order {
		$order = $this->create_order( array( array( $this->create_product( '1' ), 1 ) ) );
		$order->set_status( 'processing' );
		$order->save();

		return $order;
	}

	public function test_a_paid_order_goes_to_the_queue() {
		$order = $this->order();

		$actions = $this->pending( Shiplico_WC_Sender::ACTION );
		$this->assertCount( 1, $actions );
		$this->assertSame( array( $order->get_id() ), $actions[0]->get_args() );
		$this->assertSame( array(), $this->calls );
	}

	public function test_an_order_stays_in_the_shop_without_a_key() {
		delete_option( 'woocommerce_shiplico_settings' );
		$this->order();

		$this->assertSame( array(), $this->pending( Shiplico_WC_Sender::ACTION ) );
	}

	public function test_sends_the_order() {
		$order = $this->order();
		$this->will_answer( 201, array( 'problems' => array() ) );
		Shiplico_WC_Sender::send( $order->get_id() );

		$this->assertSame( 'PUT', $this->calls[0]['method'] );
		$this->assertSame( 'https://api.example.com/orders/' . $order->get_id(), $this->calls[0]['url'] );
		$this->assertSame( 'Bearer test-key', $this->calls[0]['headers']['Authorization'] );
		$this->assertSame( $order->get_order_number(), $this->calls[0]['body']['reference'] );
	}

	public function test_does_not_send_an_order_that_was_cancelled_since() {
		$order = $this->order();
		$order->set_status( 'cancelled' );
		$order->save();
		Shiplico_WC_Sender::send( $order->get_id() );

		$this->assertSame( array(), $this->calls );
	}

	public function test_writes_the_problems_once() {
		$order  = $this->order();
		$answer = array(
			'problems' => array(
				array(
					'code'     => 'phone_missing',
					'field'    => 'Phone',
					'action'   => 'Ask the buyer for the number.',
					'blocking' => true,
				),
				array(
					'code'     => 'city_case',
					'field'    => 'City',
					'action'   => 'Nothing to do.',
					'blocking' => false,
				),
			),
		);
		$this->will_answer( 200, $answer );
		$this->will_answer( 200, $answer );
		Shiplico_WC_Sender::send( $order->get_id() );
		Shiplico_WC_Sender::send( $order->get_id() );

		$notes = array_values( preg_grep( '/correction/', $this->notes( $order, 'internal' ) ) );
		$this->assertCount( 1, $notes );
		$this->assertStringContainsString( 'Phone: Ask the buyer for the number.', $notes[0] );
		$this->assertStringNotContainsString( 'City', $notes[0] );
	}

	public function test_tries_again_when_shiplico_does_not_answer() {
		$order = $this->order();
		as_unschedule_all_actions( Shiplico_WC_Sender::ACTION );
		$this->will_not_answer();
		Shiplico_WC_Sender::send( $order->get_id() );

		$actions = $this->pending( Shiplico_WC_Sender::ACTION );
		$this->assertCount( 1, $actions );
		$this->assertSame( array( $order->get_id(), 2 ), $actions[0]->get_args() );
	}

	public function test_waits_as_long_as_shiplico_asks() {
		$order = $this->order();
		as_unschedule_all_actions( Shiplico_WC_Sender::ACTION );
		$this->will_answer( 429, array(), array( 'retry-after' => '600' ) );
		Shiplico_WC_Sender::send( $order->get_id() );

		$date = $this->pending( Shiplico_WC_Sender::ACTION )[0]->get_schedule()->get_date();
		$this->assertGreaterThan( time() + 590, $date->getTimestamp() );
	}

	public function test_tells_the_merchant_after_the_last_attempt() {
		$order = $this->order();
		as_unschedule_all_actions( Shiplico_WC_Sender::ACTION );
		$this->will_answer( 503 );
		Shiplico_WC_Sender::send( $order->get_id(), 6 );

		$this->assertSame( array(), $this->pending( Shiplico_WC_Sender::ACTION ) );
		$this->assertNotEmpty( preg_grep( '/did not reach Shiplico/', $this->notes( $order, 'internal' ) ) );
	}

	public function test_tells_the_merchant_when_the_order_is_refused() {
		$order = $this->order();
		$this->will_answer( 422, array( 'detail' => 'reference: This value is too long.' ) );
		Shiplico_WC_Sender::send( $order->get_id() );

		$this->assertNotEmpty( preg_grep( '/reference: This value is too long\./', $this->notes( $order, 'internal' ) ) );
	}

	public function test_says_nothing_when_the_order_already_has_a_label() {
		$order = $this->order();
		$this->will_answer( 409 );
		Shiplico_WC_Sender::send( $order->get_id() );

		$this->assertSame( array(), preg_grep( '/Shiplico/', $this->notes( $order, 'internal' ) ) );
	}

	public function test_adds_an_action_to_the_waiting_orders() {
		$order = $this->order();
		$this->assertArrayHasKey( 'shiplico_send', apply_filters( 'woocommerce_order_actions', array(), $order ) );

		$order->set_status( 'completed' );
		$this->assertArrayNotHasKey( 'shiplico_send', apply_filters( 'woocommerce_order_actions', array(), $order ) );
	}
}
