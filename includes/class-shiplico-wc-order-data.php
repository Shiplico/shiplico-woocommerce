<?php
/**
 * Order in the format of the API.
 *
 * @package Shiplico_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Describes an order of WooCommerce in the format of the API of Shiplico.
 */
class Shiplico_WC_Order_Data {

	/**
	 * Tells whether a parcel must leave for this order.
	 *
	 * @param WC_Order $order The order.
	 */
	public static function must_ship( WC_Order $order ): bool {
		foreach ( $order->get_shipping_methods() as $method ) {
			if ( ! in_array( $method->get_method_id(), array( 'local_pickup', 'pickup_location' ), true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Gives the body of the call that sends the order.
	 *
	 * @param WC_Order $order The order.
	 *
	 * @return array<string, mixed>
	 */
	public static function build( WC_Order $order ): array {
		$methods = $order->get_shipping_methods();
		$method  = reset( $methods );
		$weight  = self::weight( $order );
		$date    = $order->get_date_created();
		$data    = array(
			'reference'     => (string) $order->get_order_number(),
			'deliveryMode'  => $method ? $method->get_method_title() : '',
			'recipient'     => self::recipient( $order ),
			'placedAt'      => $date ? $date->date( DATE_ATOM ) : null,
			'articles'      => self::articles( $order ),
			'currency'      => $order->get_currency(),
			'shippingPrice' => self::cents( (float) $order->get_shipping_total() ),
		);

		if ( null !== $weight ) {
			$unit               = get_option( 'woocommerce_weight_unit' );
			$data['weight']     = $weight;
			$data['weightUnit'] = 'lbs' === $unit ? 'lb' : $unit;
		}

		// The official Colissimo plugin saves the point here.
		$point = (string) $order->get_meta( '_lpc_meta_pickUpLocationId' );
		if ( preg_match( '/^\d{6}$/', $point ) ) {
			$data['pickupPoint']   = $point;
			$data['pickupNetwork'] = 'colissimo';
		}
		$choice = Shiplico_WC_Pickup_Points::choice( $order );
		if ( $choice ) {
			$data['pickupPoint']   = $choice['point'];
			$data['pickupNetwork'] = $choice['network'];
		}

		/**
		 * Changes the order before it goes to Shiplico, for example to add the pickup point of another plugin.
		 *
		 * @since 0.1.0
		 *
		 * @param array<string, mixed> $data  The order in the format of the API.
		 * @param WC_Order             $order The order.
		 */
		return array_filter( (array) apply_filters( 'shiplico_order_data', $data, $order ), array( __CLASS__, 'is_filled' ) );
	}

	/**
	 * Gives the address of the buyer.
	 *
	 * @param WC_Order $order The order.
	 *
	 * @return array<string, string>
	 */
	private static function recipient( WC_Order $order ): array {
		$address = $order->get_address( $order->has_shipping_address() ? 'shipping' : 'billing' );
		$country = $address['country'] ?? '';

		return array_filter(
			array(
				'name'       => trim( ( $address['first_name'] ?? '' ) . ' ' . ( $address['last_name'] ?? '' ) ),
				'company'    => $address['company'] ?? '',
				'line1'      => $address['address_1'] ?? '',
				'line2'      => $address['address_2'] ?? '',
				'postalCode' => $address['postcode'] ?? '',
				'city'       => $address['city'] ?? '',
				// WooCommerce writes longer codes for the regions of the other countries.
				'state'      => in_array( $country, array( 'US', 'CA' ), true ) ? ( $address['state'] ?? '' ) : '',
				'country'    => $country,
				'phone'      => ( $address['phone'] ?? '' ) ? $address['phone'] : $order->get_billing_phone(),
				'email'      => $order->get_billing_email(),
			),
			array( __CLASS__, 'is_filled' )
		);
	}

	/**
	 * Describes the articles for the customs declaration, with their price after the discounts and without the taxes.
	 *
	 * @param WC_Order $order The order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function articles( WC_Order $order ): array {
		$articles = array();
		foreach ( $order->get_items() as $id => $item ) {
			$product  = $item instanceof WC_Order_Item_Product ? $item->get_product() : null;
			$quantity = $item->get_quantity() + $order->get_qty_refunded_for_item( $id );
			if ( $quantity <= 0 || ( $product && ! $product->needs_shipping() ) ) {
				continue;
			}
			$articles[] = array_filter(
				array(
					'name'      => mb_substr( $item->get_name(), 0, 255 ),
					'quantity'  => $quantity,
					'unitPrice' => self::cents( (float) $order->get_item_total( $item, false, false ) ),
					'reference' => $product ? mb_substr( $product->get_sku(), 0, 190 ) : '',
					'weight'    => $product && (float) $product->get_weight() > 0 ? max( 1, (int) round( wc_get_weight( (float) $product->get_weight(), 'g' ) ) ) : null,
				),
				array( __CLASS__, 'is_filled' )
			);
		}

		return $articles;
	}

	/**
	 * Gives a price in cents.
	 *
	 * @param float $amount The price.
	 */
	private static function cents( float $amount ): int {
		return max( 0, (int) round( $amount * 100 ) );
	}

	/**
	 * Adds the weights of the products. One unknown weight makes the total unknown, never too low.
	 *
	 * @param WC_Order $order The order.
	 */
	private static function weight( WC_Order $order ): ?string {
		$total = 0.0;
		foreach ( $order->get_items() as $id => $item ) {
			$product = $item instanceof WC_Order_Item_Product ? $item->get_product() : null;
			if ( $product && ! $product->needs_shipping() ) {
				continue;
			}
			// The refunded quantity is negative.
			$quantity = $item->get_quantity() + $order->get_qty_refunded_for_item( $id );
			if ( $quantity <= 0 ) {
				continue;
			}
			$weight = $product ? (float) $product->get_weight() : 0.0;
			if ( $weight <= 0 ) {
				return null;
			}
			$total += $weight * $quantity;
		}

		return $total > 0 ? rtrim( rtrim( number_format( $total, 6, '.', '' ), '0' ), '.' ) : null;
	}

	/**
	 * Tells whether a field has a value.
	 *
	 * @param mixed $value The value.
	 */
	private static function is_filled( $value ): bool {
		return null !== $value && '' !== $value && array() !== $value;
	}
}
