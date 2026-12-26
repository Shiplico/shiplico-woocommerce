<?php
/**
 * Receives the messages of Shiplico.
 *
 * @package Shiplico_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Checks the signature of the messages, then puts them in the queue.
 *
 * @see https://www.standardwebhooks.com/
 */
class Shiplico_WC_Webhook {

	const EVENTS = array( 'label.created', 'label.cancelled', Shiplico_WC_Delivery_Modes::EVENT );

	/** The option that holds the identifier and the secret of the address. */
	const OPTION = 'shiplico_webhook';

	/** The largest age of a message, in seconds. */
	const TOLERANCE = 300;

	/**
	 * Adds the route.
	 */
	public static function init(): void {
		add_action(
			'rest_api_init',
			static function () {
				register_rest_route(
					'shiplico/v1',
					'/webhook',
					array(
						'methods'             => 'POST',
						'callback'            => array( __CLASS__, 'receive' ),
						// The signature proves who sends the message.
						'permission_callback' => array( __CLASS__, 'is_signed' ),
					)
				);
			}
		);
	}

	/**
	 * Gives the address that receives the messages.
	 */
	public static function url(): string {
		return rest_url( 'shiplico/v1/webhook' );
	}

	/**
	 * Checks the signature and the age of a message.
	 *
	 * @param WP_REST_Request $request The message.
	 *
	 * @return true|WP_Error
	 */
	public static function is_signed( WP_REST_Request $request ) {
		$webhook   = get_option( self::OPTION, array() );
		$secret    = (string) ( $webhook['secret'] ?? '' );
		$id        = (string) $request->get_header( 'webhook-id' );
		$timestamp = (string) $request->get_header( 'webhook-timestamp' );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The specification encodes the key.
		$key = base64_decode( substr( $secret, strlen( 'whsec_' ) ), true );
		if ( $key && ctype_digit( $timestamp ) && abs( time() - (int) $timestamp ) <= self::TOLERANCE ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The specification encodes the signature.
			$expected = 'v1,' . base64_encode( hash_hmac( 'sha256', $id . '.' . $timestamp . '.' . $request->get_body(), $key, true ) );
			foreach ( explode( ' ', (string) $request->get_header( 'webhook-signature' ) ) as $signature ) {
				if ( hash_equals( $expected, $signature ) ) {
					return true;
				}
			}
		}

		return new WP_Error( 'shiplico_signature', 'The signature is not valid.', array( 'status' => 401 ) );
	}

	/**
	 * Puts a message in the queue, because Shiplico waits for the answer for 5 seconds only.
	 *
	 * @param WP_REST_Request $request The message.
	 */
	public static function receive( WP_REST_Request $request ): WP_REST_Response {
		$message = json_decode( $request->get_body(), true );
		$event   = $message['type'] ?? null;
		$parcel  = $message['data'] ?? array();
		if ( Shiplico_WC_Delivery_Modes::EVENT === $event ) {
			as_enqueue_async_action( Shiplico_WC_Delivery_Modes::ACTION, array(), 'shiplico' );
			// The number of a specimen does not exist at the carrier.
		} elseif ( in_array( $event, self::EVENTS, true ) && empty( $parcel['simulated'] ) && empty( $parcel['isReturn'] ) ) {
			as_enqueue_async_action( Shiplico_WC_Tracking::ACTION, array( $event, $parcel ), 'shiplico' );
		}

		return new WP_REST_Response( null, 204 );
	}
}
