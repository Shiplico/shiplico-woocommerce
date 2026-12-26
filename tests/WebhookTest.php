<?php
/**
 * Tests of the messages of Shiplico.
 *
 * @package Shiplico_WooCommerce
 */

class WebhookTest extends ShopTestCase {

	private const SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';

	public function set_up() {
		parent::set_up();
		update_option(
			Shiplico_WC_Webhook::OPTION,
			array(
				'id'     => 'endpoint',
				'secret' => self::SECRET,
			)
		);
	}

	private function receive( string $body, ?int $timestamp = null, string $secret = self::SECRET ): WP_REST_Response {
		$timestamp = $timestamp ?? time();
		$request   = new WP_REST_Request( 'POST', '/shiplico/v1/webhook' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_header( 'Webhook-Id', 'msg_1' );
		$request->set_header( 'Webhook-Timestamp', (string) $timestamp );
		$request->set_header( 'Webhook-Signature', 'v1,' . base64_encode( hash_hmac( 'sha256', "msg_1.$timestamp.$body", base64_decode( substr( $secret, 6 ) ), true ) ) );
		$request->set_body( $body );

		return rest_do_request( $request );
	}

	private function message( WC_Order $order, string $event = 'label.created', array $parcel = array() ): string {
		return wp_json_encode(
			array(
				'type' => $event,
				'data' => $parcel + array(
					'order'          => array(
						'id'        => (string) $order->get_id(),
						'reference' => $order->get_order_number(),
					),
					'parcel'         => 'K7M2PQ9XWA',
					'carrier'        => 'ups',
					'carrierName'    => 'UPS',
					'trackingNumber' => '1Z999AA10123456784',
					'trackingUrl'    => 'https://www.ups.com/track?tracknum=1Z999AA10123456784',
					'trackingPage'   => null,
					'isReturn'       => false,
					'simulated'      => false,
				),
			)
		);
	}

	private function run_queue(): void {
		foreach ( $this->pending( Shiplico_WC_Tracking::ACTION ) as $action ) {
			$action->execute();
		}
		as_unschedule_all_actions( Shiplico_WC_Tracking::ACTION );
	}

	private function order(): WC_Order {
		return $this->create_order( array( array( $this->create_product( '1' ), 1 ) ) );
	}

	private function numbers( WC_Order $order ): array {
		return array_column( array_map( static fn( $meta ) => $meta->get_data(), wc_get_order( $order->get_id() )->get_meta( Shiplico_WC_Tracking::NUMBER, false ) ), 'value' );
	}

	public function test_writes_the_number_in_a_private_note() {
		$order = $this->order();

		$this->assertSame( 204, $this->receive( $this->message( $order ) )->get_status() );
		$this->run_queue();

		$this->assertSame( array( '1Z999AA10123456784' ), $this->numbers( $order ) );
		$this->assertSame( array(), $this->notes( $order, 'customer' ) );
		$this->assertSame( array( 'Your parcel leaves with UPS. Tracking number: 1Z999AA10123456784. https://www.ups.com/track?tracknum=1Z999AA10123456784' ), $this->notes( $order, 'internal' ) );
	}

	public function test_sends_the_number_to_the_buyer_when_the_merchant_chose_it() {
		update_option( 'woocommerce_shiplico_settings', array( 'notify_buyer' => 'yes' ) );
		$order = $this->order();
		$this->receive( $this->message( $order ) );
		$this->run_queue();

		$this->assertCount( 1, $this->notes( $order, 'customer' ) );
	}

	public function test_a_repeated_message_adds_nothing() {
		$order = $this->order();
		$this->receive( $this->message( $order ) );
		$this->receive( $this->message( $order ) );
		$this->run_queue();

		$this->assertCount( 1, $this->numbers( $order ) );
		$this->assertCount( 1, $this->notes( $order, 'internal' ) );
	}

	public function test_removes_the_number_of_a_cancelled_label() {
		$order = $this->order();
		$this->receive( $this->message( $order ) );
		$this->run_queue();
		$this->receive( $this->message( $order, 'label.cancelled' ) );
		$this->run_queue();

		$this->assertSame( array(), $this->numbers( $order ) );
		$this->assertNotEmpty( preg_grep( '/was cancelled/', $this->notes( $order, 'internal' ) ) );
	}

	/**
	 * @dataProvider ignored
	 */
	public function test_ignores_the_parcels_that_do_not_go_to_the_buyer( string $event, array $parcel ) {
		$order = $this->order();
		$this->assertSame( 204, $this->receive( $this->message( $order, $event, $parcel ) )->get_status() );
		$this->run_queue();

		$this->assertSame( array(), $this->numbers( $order ) );
	}

	public function ignored(): array {
		return array(
			'specimen'     => array( 'label.created', array( 'simulated' => true ) ),
			'return'       => array( 'return.created', array( 'isReturn' => true ) ),
			'another shop' => array(
				'label.created',
				array(
					'order' => array(
						'id'        => '1',
						'reference' => 'OTHER-1',
					),
				),
			),
			'test'         => array( 'ping', array() ),
		);
	}

	public function test_refuses_a_wrong_signature() {
		$order = $this->order();

		$this->assertSame( 401, $this->receive( $this->message( $order ), null, 'whsec_' . base64_encode( 'another secret' ) )->get_status() );
		$this->assertSame( 401, $this->receive( $this->message( $order ), time() - 301 )->get_status() );
		$this->assertSame( array(), $this->pending( Shiplico_WC_Tracking::ACTION ) );
	}

	public function test_refuses_everything_without_a_secret() {
		delete_option( Shiplico_WC_Webhook::OPTION );

		$this->assertSame( 401, $this->receive( $this->message( $this->order() ), null, 'whsec_' )->get_status() );
	}
}
