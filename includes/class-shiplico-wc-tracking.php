<?php
/**
 * Tracking numbers.
 *
 * @package Shiplico_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Writes the tracking numbers of Shiplico in the orders.
 */
class Shiplico_WC_Tracking {

	const ACTION = 'shiplico_parcel_changed';

	/** One row for each parcel, so two messages at the same time do not erase each other. */
	const NUMBER = '_shiplico_tracking_number';

	/**
	 * Listens to the queue.
	 */
	public static function init(): void {
		add_action( self::ACTION, array( __CLASS__, 'apply' ), 10, 2 );
	}

	/**
	 * Writes the change of a parcel in its order.
	 *
	 * @param string               $event  The event.
	 * @param array<string, mixed> $parcel The parcel.
	 */
	public static function apply( $event, $parcel ): void {
		$order  = wc_get_order( (int) ( $parcel['order']['id'] ?? 0 ) );
		$number = (string) ( $parcel['trackingNumber'] ?? '' );
		// Another shop can use the same key, so the identifier alone does not prove that the order is here.
		if ( ! $order instanceof WC_Order || '' === $number || (string) $order->get_order_number() !== ( $parcel['order']['reference'] ?? null ) ) {
			return;
		}

		$known = in_array( $number, wp_list_pluck( $order->get_meta( self::NUMBER, false ), 'value' ), true );
		if ( 'label.created' === $event && ! $known ) {
			$order->add_meta_data( self::NUMBER, $number );
			$order->save_meta_data();
			self::announce( $order, $number, $parcel );
		} elseif ( 'label.cancelled' === $event && $known ) {
			$order->delete_meta_data_value( self::NUMBER, $number );
			$order->save_meta_data();
			/* translators: %s: tracking number. */
			$order->add_order_note( sprintf( __( 'The label with the tracking number %s was cancelled in Shiplico.', 'shiplico-woocommerce' ), esc_html( $number ) ) );
		}
	}

	/**
	 * Adds a note to the order. WooCommerce sends the note to the buyer by email when the merchant chose it.
	 *
	 * @param WC_Order             $order  The order.
	 * @param string               $number The tracking number.
	 * @param array<string, mixed> $parcel The parcel.
	 */
	private static function announce( WC_Order $order, string $number, array $parcel ): void {
		$carriers = array(
			'chronopost'    => 'Chronopost',
			'colissimo'     => 'Colissimo',
			'dhl_express'   => 'DHL Express',
			'dpd'           => 'DPD',
			'fedex'         => 'FedEx',
			'gls'           => 'GLS',
			'mondial_relay' => 'Mondial Relay',
			'ups'           => 'UPS',
		);
		$carrier  = (string) ( $parcel['carrier'] ?? '' );
		$url      = (string) ( $parcel['trackingPage'] ?? $parcel['trackingUrl'] ?? '' );
		$note     = sprintf(
			/* translators: 1: carrier, 2: tracking number, 3: address of the tracking page. */
			__( 'Your parcel leaves with %1$s. Tracking number: %2$s. %3$s', 'shiplico-woocommerce' ),
			esc_html( $carriers[ $carrier ] ?? $carrier ),
			esc_html( $number ),
			esc_url( $url )
		);
		$settings = get_option( 'woocommerce_shiplico_settings', array() );

		$order->add_order_note( trim( $note ), 'yes' === ( $settings['notify_buyer'] ?? 'no' ) ? 1 : 0 );
	}
}
