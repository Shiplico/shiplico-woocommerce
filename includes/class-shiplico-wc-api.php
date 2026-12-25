<?php
/**
 * Client of the API.
 *
 * @package Shiplico_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Calls the API of Shiplico with the HTTP functions of WordPress.
 */
class Shiplico_WC_API {

	/**
	 * The address of the API.
	 *
	 * @var string
	 */
	private $url;

	/**
	 * The key of the shop.
	 *
	 * @var string
	 */
	private $key;

	/**
	 * Creates the client.
	 *
	 * @param string $url The address of the API.
	 * @param string $key The key of the shop.
	 */
	public function __construct( string $url, string $key ) {
		$this->url = untrailingslashit( $url );
		$this->key = $key;
	}

	/**
	 * Creates the client with the saved settings, or nothing when the settings are empty.
	 */
	public static function from_settings(): ?self {
		$settings = get_option( 'woocommerce_shiplico_settings', array() );

		return empty( $settings['api_url'] ) || empty( $settings['api_key'] ) ? null : new self( $settings['api_url'], $settings['api_key'] );
	}

	/**
	 * Creates or updates an order.
	 *
	 * @param string               $id    The identifier of the order in the shop.
	 * @param array<string, mixed> $order The order.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws Shiplico_WC_API_Exception When Shiplico does not accept the order.
	 */
	public function send_order( string $id, array $order ): array {
		return $this->request( 'PUT', 'orders/' . rawurlencode( $id ), $order );
	}

	/**
	 * Calls the API.
	 *
	 * @param string                    $method The HTTP method.
	 * @param string                    $path   The path.
	 * @param array<string, mixed>|null $body   The body.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws Shiplico_WC_API_Exception When the answer is not a success.
	 */
	private function request( string $method, string $path, ?array $body = null ): array {
		$response = wp_remote_request(
			$this->url . '/' . $path,
			array(
				'method'      => $method,
				'timeout'     => 15,
				// The key must not follow a redirect to another site.
				'redirection' => 0,
				'user-agent'  => 'shiplico-woocommerce/' . SHIPLICO_WC_VERSION,
				'headers'     => array(
					'Authorization'   => 'Bearer ' . $this->key,
					'Accept'          => 'application/ld+json',
					'Accept-Language' => substr( get_locale(), 0, 2 ),
					'Content-Type'    => 'application/ld+json',
				),
				'body'        => null === $body ? null : wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			throw new Shiplico_WC_API_Exception( esc_html( $response->get_error_message() ) );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$answer = json_decode( wp_remote_retrieve_body( $response ), true );
		$answer = is_array( $answer ) ? $answer : array();
		if ( $status < 200 || $status >= 300 ) {
			throw new Shiplico_WC_API_Exception(
				esc_html( self::explain( $status, $answer ) ),
				(int) $status,
				(int) wp_remote_retrieve_header( $response, 'retry-after' )
			);
		}

		return $answer;
	}

	/**
	 * Explains an error to the merchant.
	 *
	 * @param int                  $status The HTTP status.
	 * @param array<string, mixed> $answer The body of the answer.
	 */
	private static function explain( int $status, array $answer ): string {
		switch ( $status ) {
			case 401:
				return __( 'The API key is missing, unknown or revoked.', 'shiplico-woocommerce' );
			case 403:
				return __( 'The plan of the shop does not include the API.', 'shiplico-woocommerce' );
		}

		/* translators: %d: HTTP status. */
		return (string) ( $answer['detail'] ?? $answer['description'] ?? sprintf( __( 'Shiplico answered with the status %d.', 'shiplico-woocommerce' ), $status ) );
	}
}
