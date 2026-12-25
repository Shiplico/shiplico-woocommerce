<?php
/**
 * Common part of the tests.
 *
 * @package Shiplico_WooCommerce
 */

/**
 * Replaces the API of Shiplico with prepared answers.
 */
abstract class ShopTestCase extends WP_UnitTestCase {

	/** @var array<int, array{method: string, url: string, headers: array, body: mixed}> */
	protected $calls = array();

	/** @var array<int, array|WP_Error> */
	private $answers = array();

	public function set_up() {
		parent::set_up();
		update_option(
			'woocommerce_shiplico_settings',
			array(
				'api_url'      => 'https://api.example.com',
				'api_key'      => 'test-key',
				'notify_buyer' => 'no',
			)
		);
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
	}

	protected function will_answer( int $status, array $body = array(), array $headers = array() ): void {
		$this->answers[] = array(
			'headers'  => $headers,
			'body'     => wp_json_encode( $body ),
			'response' => array(
				'code'    => $status,
				'message' => '',
			),
			'cookies'  => array(),
		);
	}

	protected function will_not_answer(): void {
		$this->answers[] = new WP_Error( 'http_request_failed', 'Connection refused' );
	}

	public function answer( $answer, $options, $url ) {
		if ( 0 !== strpos( $url, 'https://api.example.com/' ) ) {
			return new WP_Error( 'network', 'The tests do not use the network.' );
		}
		$this->calls[] = array(
			'method'  => $options['method'],
			'url'     => $url,
			'headers' => $options['headers'],
			'body'    => json_decode( (string) $options['body'], true ),
		);

		return array_shift( $this->answers );
	}

	protected function create_product( string $weight, bool $is_virtual = false ): WC_Product {
		$product = new WC_Product_Simple();
		$product->set_name( 'Product' );
		$product->set_regular_price( '10' );
		$product->set_weight( $weight );
		$product->set_virtual( $is_virtual );
		$product->save();

		return $product;
	}

	/**
	 * @param array<int, array{WC_Product, int}> $lines
	 */
	protected function create_order( array $lines, string $method = 'flat_rate' ): WC_Order {
		$order = wc_create_order();
		foreach ( $lines as list( $product, $quantity ) ) {
			$order->add_product( $product, $quantity );
		}
		if ( $method ) {
			$shipping = new WC_Order_Item_Shipping();
			$shipping->set_method_id( $method );
			$shipping->set_method_title( 'Express delivery' );
			$order->add_item( $shipping );
		}
		$order->set_address(
			array(
				'first_name' => 'Alix',
				'last_name'  => 'Example',
				'address_1'  => '1 Test Street',
				'city'       => 'Austin',
				'state'      => 'TX',
				'postcode'   => '78701',
				'country'    => 'US',
			),
			'shipping'
		);
		$order->set_billing_email( 'buyer@example.com' );
		$order->set_billing_phone( '+15125550100' );
		$order->save();

		return $order;
	}

	/**
	 * @return array<int, ActionScheduler_Action>
	 */
	protected function pending( string $action ): array {
		return array_values(
			as_get_scheduled_actions(
				array(
					'hook'   => $action,
					'status' => ActionScheduler_Store::STATUS_PENDING,
				)
			)
		);
	}

	/**
	 * @return string[]
	 */
	protected function notes( WC_Order $order, string $type = '' ): array {
		return wp_list_pluck(
			wc_get_order_notes(
				array(
					'order_id' => $order->get_id(),
					'type'     => $type,
				)
			),
			'content'
		);
	}
}
