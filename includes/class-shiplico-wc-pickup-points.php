<?php
/**
 * Pickup point of the buyer.
 *
 * @package Shiplico_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lets the buyer choose a pickup point after the order, on a map.
 */
class Shiplico_WC_Pickup_Points {

	/** Where the order keeps the choice of the buyer. */
	const META = '_shiplico_pickup_point';

	/**
	 * Shows the map in the page after the payment and in the account of the buyer.
	 */
	public static function init(): void {
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'show' ), 5 );
		add_action( 'woocommerce_view_order', array( __CLASS__, 'show' ), 5 );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', array( __CLASS__, 'show_choice' ) );
		add_action(
			'rest_api_init',
			static function () {
				$route = array(
					'permission_callback' => array( __CLASS__, 'is_buyer' ),
					'args'                => array(
						'postalCode' => array(
							'type'      => 'string',
							'maxLength' => 20,
						),
					),
				);
				register_rest_route(
					'shiplico/v1',
					'/orders/(?P<id>\d+)/pickup-points',
					array(
						array(
							'methods'  => 'GET',
							'callback' => array( __CLASS__, 'find' ),
						) + $route,
						array(
							'methods'  => 'POST',
							'callback' => array( __CLASS__, 'choose' ),
						) + $route,
					)
				);
			}
		);
	}

	/**
	 * Adds the map. The browser asks for the points, so the page does not wait for Shiplico.
	 *
	 * @param int $order_id The identifier of the order.
	 */
	public static function show( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || ! self::can_change( $order ) || ! Shiplico_WC_API::from_settings() ) {
			return;
		}

		$assets = plugins_url( 'assets/', __DIR__ );
		wp_enqueue_style( 'shiplico-leaflet', $assets . 'leaflet/leaflet.css', array(), '1.9.4' );
		wp_enqueue_style( 'shiplico-pickup-point', $assets . 'pickup-point.css', array( 'shiplico-leaflet' ), SHIPLICO_WC_VERSION );
		wp_enqueue_script( 'shiplico-leaflet', $assets . 'leaflet/leaflet.js', array(), '1.9.4', true );
		wp_enqueue_script( 'shiplico-pickup-point', $assets . 'pickup-point.js', array( 'shiplico-leaflet' ), SHIPLICO_WC_VERSION, true );

		/**
		 * Changes the map. The default one is the map of OpenStreetMap.
		 *
		 * @since 0.2.0
		 *
		 * @param array{tiles: string, attribution: string} $map The address of the images, and the text that names their author.
		 */
		$map = apply_filters(
			'shiplico_pickup_map',
			array(
				'tiles'       => '',
				'attribution' => '',
			)
		);
		printf(
			'<div hidden data-shiplico-pickup-point="%s" data-texts="%s" data-tiles="%s" data-attribution="%s"></div>',
			esc_url( add_query_arg( 'key', $order->get_order_key(), rest_url( 'shiplico/v1/orders/' . $order->get_id() . '/pickup-points' ) ) ),
			esc_attr( wp_json_encode( self::texts() ) ),
			esc_attr( $map['tiles'] ),
			esc_attr( $map['attribution'] )
		);
	}

	/**
	 * Shows the choice of the buyer to the merchant.
	 *
	 * @param WC_Order $order The order.
	 */
	public static function show_choice( $order ): void {
		$choice = self::choice( $order );
		if ( $choice ) {
			printf( '<p><strong>%s</strong><br>%s<br>%s</p>', esc_html__( 'Pickup point:', 'shiplico-woocommerce' ), esc_html( $choice['label'] ), esc_html( $choice['point'] ) );
		}
	}

	/**
	 * Gives the choice of the buyer.
	 *
	 * @param WC_Order $order The order.
	 *
	 * @return array{point: string, network: string, label: string}|null
	 */
	public static function choice( WC_Order $order ): ?array {
		$choice = $order->get_meta( self::META );

		return is_array( $choice ) && isset( $choice['point'], $choice['network'], $choice['label'] ) ? $choice : null;
	}

	/**
	 * Only the buyer and the merchant know the key of the order, so nobody can read the order of another buyer.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function is_buyer( WP_REST_Request $request ): bool {
		$order = wc_get_order( (int) $request['id'] );

		return $order instanceof WC_Order && '' !== $order->get_order_key() && hash_equals( $order->get_order_key(), (string) $request->get_param( 'key' ) );
	}

	/**
	 * Gives the points near the buyer.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function find( WP_REST_Request $request ): WP_REST_Response {
		$order = wc_get_order( (int) $request['id'] );
		$api   = Shiplico_WC_API::from_settings();
		if ( ! $api || ! self::can_change( $order ) ) {
			return new WP_REST_Response( array( 'status' => 'none' ) );
		}

		$postal_code = self::postal_code( $order, $request );
		try {
			$points = self::search( $api, $order, $postal_code );
		} catch ( Shiplico_WC_API_Exception $exception ) {
			// The delivery mode does not go to a pickup point.
			return 404 === $exception->getCode() ? new WP_REST_Response( array( 'status' => 'none' ) ) : new WP_REST_Response( null, 503 );
		}
		$choice = self::choice( $order );

		return new WP_REST_Response(
			array(
				'status'     => 'choice',
				'points'     => array_map(
					static function ( $point ) {
						return array(
							'id'        => $point['id'],
							'name'      => $point['name'],
							'address'   => self::address( $point ),
							'latitude'  => $point['latitude'] ?? null,
							'longitude' => $point['longitude'] ?? null,
						);
					},
					$points
				),
				'postalCode' => $postal_code,
				'chosen'     => $choice ? $choice['label'] : null,
			)
		);
	}

	/**
	 * Saves the point of the buyer, then sends it to Shiplico if the order is paid.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function choose( WP_REST_Request $request ): WP_REST_Response {
		$order = wc_get_order( (int) $request['id'] );
		$api   = Shiplico_WC_API::from_settings();
		if ( ! $api || ! self::can_change( $order ) ) {
			return new WP_REST_Response( null, 409 );
		}

		try {
			$points = self::search( $api, $order, self::postal_code( $order, $request ) );
		} catch ( Shiplico_WC_API_Exception $exception ) {
			return new WP_REST_Response( null, 503 );
		}
		// The browser of the buyer sends the number, so it must be one of the real points.
		$key = array_search( (string) $request->get_param( 'point' ), array_map( 'strval', array_column( $points, 'id' ) ), true );
		if ( false === $key ) {
			return new WP_REST_Response( null, 422 );
		}

		$previous = self::choice( $order );
		$point    = $points[ $key ];
		$choice   = array(
			'point'   => (string) $point['id'],
			'network' => (string) $point['network'],
			'label'   => $point['name'] . ', ' . self::address( $point ),
		);
		$order->update_meta_data( self::META, $choice );
		$order->save_meta_data();

		if ( ! Shiplico_WC_Sender::send_choice( $order, $api ) ) {
			// The label exists already, so the parcel goes to the previous point.
			if ( $previous ) {
				$order->update_meta_data( self::META, $previous );
			} else {
				$order->delete_meta_data( self::META );
			}
			$order->save_meta_data();

			return new WP_REST_Response( null, 409 );
		}

		return new WP_REST_Response( array( 'chosen' => $choice['label'] ) );
	}

	/**
	 * Tells whether the buyer can still choose a point here.
	 *
	 * @param WC_Order $order The order.
	 */
	private static function can_change( WC_Order $order ): bool {
		if ( ! $order->has_status( array( 'pending', 'on-hold', 'processing' ) ) || ! Shiplico_WC_Order_Data::must_ship( $order ) ) {
			return false;
		}

		// Another plugin can have its own map.
		return self::choice( $order ) || empty( Shiplico_WC_Order_Data::build( $order )['pickupPoint'] );
	}

	/**
	 * Asks Shiplico for the points.
	 *
	 * @param Shiplico_WC_API $api         The client.
	 * @param WC_Order        $order       The order.
	 * @param string          $postal_code Where the buyer wants the parcel.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws Shiplico_WC_API_Exception When Shiplico does not give the points.
	 */
	private static function search( Shiplico_WC_API $api, WC_Order $order, string $postal_code ): array {
		$data      = Shiplico_WC_Order_Data::build( $order );
		$recipient = $data['recipient'] ?? array();
		if ( '' === $postal_code || empty( $recipient['country'] ) || empty( $data['deliveryMode'] ) ) {
			return array();
		}

		return $api->pickup_points(
			array_filter(
				array(
					'deliveryMode' => $data['deliveryMode'],
					'country'      => $recipient['country'],
					'postalCode'   => $postal_code,
					// The city belongs to the postal code of the order only.
					'city'         => ( $recipient['postalCode'] ?? '' ) === $postal_code ? ( $recipient['city'] ?? null ) : null,
					'weight'       => isset( $data['weight'] ) ? min( 999999, (int) ceil( wc_get_weight( (float) $data['weight'], 'g', 'lb' === $data['weightUnit'] ? 'lbs' : $data['weightUnit'] ) ) ) : null,
				)
			)
		);
	}

	/**
	 * Gives the postal code that the buyer types, or the one of the order.
	 *
	 * @param WC_Order        $order   The order.
	 * @param WP_REST_Request $request The request.
	 */
	private static function postal_code( WC_Order $order, WP_REST_Request $request ): string {
		$postal_code = trim( (string) $request->get_param( 'postalCode' ) );
		if ( '' !== $postal_code ) {
			return $postal_code;
		}

		return (string) ( $order->has_shipping_address() ? $order->get_shipping_postcode() : $order->get_billing_postcode() );
	}

	/**
	 * Writes the address of a point on one line.
	 *
	 * @param array<string, mixed> $point The point.
	 */
	private static function address( array $point ): string {
		return $point['address'] . ', ' . $point['postalCode'] . ' ' . $point['city'];
	}

	/**
	 * Gives the texts of the map.
	 *
	 * @return array<string, string>
	 */
	private static function texts(): array {
		return array(
			'title'       => __( 'Your pickup point', 'shiplico-woocommerce' ),
			'explanation' => __( 'Choose where you want to collect your parcel.', 'shiplico-woocommerce' ),
			'postalCode'  => __( 'Postal code', 'shiplico-woocommerce' ),
			'search'      => __( 'Search', 'shiplico-woocommerce' ),
			'map'         => __( 'Map of the pickup points', 'shiplico-woocommerce' ),
			'points'      => __( 'Pickup points', 'shiplico-woocommerce' ),
			'empty'       => __( 'No pickup point is open here. Try another postal code.', 'shiplico-woocommerce' ),
			'save'        => __( 'Use this point', 'shiplico-woocommerce' ),
			'saved'       => __( 'Your parcel goes to this point', 'shiplico-woocommerce' ),
			'change'      => __( 'Change the point', 'shiplico-woocommerce' ),
			'late'        => __( 'Your parcel is already being prepared, so the point cannot change. Contact the shop.', 'shiplico-woocommerce' ),
			'failure'     => __( 'The pickup points are not available. Try again in a few minutes.', 'shiplico-woocommerce' ),
		);
	}
}
