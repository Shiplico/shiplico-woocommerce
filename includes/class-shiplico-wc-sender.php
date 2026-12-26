<?php
/**
 * Sends the orders.
 *
 * @package Shiplico_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends the paid orders to Shiplico in the queue of WooCommerce, so the checkout never waits for Shiplico.
 */
class Shiplico_WC_Sender {

	const ACTION = 'shiplico_send_order';

	/** The number of seconds before each new attempt. */
	const DELAYS = array( 60, 300, 1800, 7200, 21600 );

	/** The problems that the merchant already knows. */
	const PROBLEMS = '_shiplico_problems';

	/**
	 * Listens to the orders.
	 */
	public static function init(): void {
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'schedule' ) );
		// WooCommerce saves the address with the priority 40.
		add_action( 'woocommerce_process_shop_order_meta', array( __CLASS__, 'schedule' ), 60 );
		add_action( self::ACTION, array( __CLASS__, 'send' ), 10, 2 );
		add_filter( 'woocommerce_order_actions', array( __CLASS__, 'add_order_action' ), 10, 2 );
		add_action( 'woocommerce_order_action_shiplico_send', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * Puts an order in the queue. Sending the same order twice only updates it in Shiplico.
	 *
	 * @param int|WC_Order $order The order or its identifier.
	 */
	public static function schedule( $order ): void {
		$order = wc_get_order( $order );
		if ( $order instanceof WC_Order && self::is_waiting( $order ) && Shiplico_WC_API::from_settings() ) {
			as_enqueue_async_action( self::ACTION, array( $order->get_id() ), 'shiplico' );
		}
	}

	/**
	 * Sends an order.
	 *
	 * @param int $order_id The identifier of the order.
	 * @param int $attempt  The number of the attempt.
	 */
	public static function send( $order_id, $attempt = 1 ): void {
		$order = wc_get_order( $order_id );
		$api   = Shiplico_WC_API::from_settings();
		if ( ! $order instanceof WC_Order || ! self::is_waiting( $order ) || ! $api ) {
			return;
		}

		try {
			$answer = $api->send_order( (string) $order->get_id(), Shiplico_WC_Order_Data::build( $order ) );
		} catch ( Shiplico_WC_API_Exception $exception ) {
			self::fail( $order, $exception, (int) $attempt );

			return;
		}

		self::tell_problems( $order, $answer['problems'] ?? array() );
	}

	/**
	 * Sends the pickup point that the buyer just chose, because the buyer must know when it is too late.
	 *
	 * @param WC_Order        $order The order.
	 * @param Shiplico_WC_API $api   The client.
	 *
	 * @return bool False when the parcel is already in a batch or has a label.
	 */
	public static function send_choice( WC_Order $order, Shiplico_WC_API $api ): bool {
		// An order without a payment leaves later, with its point.
		if ( ! self::is_waiting( $order ) ) {
			return true;
		}

		try {
			$answer = $api->send_order( (string) $order->get_id(), Shiplico_WC_Order_Data::build( $order ) );
		} catch ( Shiplico_WC_API_Exception $exception ) {
			if ( 409 === $exception->getCode() ) {
				return false;
			}
			self::fail( $order, $exception, 1 );

			return true;
		}
		self::tell_problems( $order, $answer['problems'] ?? array() );

		return true;
	}

	/**
	 * Adds "Send to Shiplico" to the actions of an order.
	 *
	 * @param array<string, string> $actions The actions.
	 * @param WC_Order|null         $order   The order.
	 *
	 * @return array<string, string>
	 */
	public static function add_order_action( $actions, $order = null ) {
		if ( $order instanceof WC_Order && self::is_waiting( $order ) ) {
			$actions['shiplico_send'] = __( 'Send to Shiplico', 'shiplico-woocommerce' );
		}

		return $actions;
	}

	/**
	 * Tells whether the order is paid and waits for its parcel.
	 *
	 * @param WC_Order $order The order.
	 */
	private static function is_waiting( WC_Order $order ): bool {
		return $order->has_status( 'processing' ) && Shiplico_WC_Order_Data::must_ship( $order );
	}

	/**
	 * Tries again later, or tells the merchant why the order did not leave.
	 *
	 * @param WC_Order                  $order     The order.
	 * @param Shiplico_WC_API_Exception $exception The error.
	 * @param int                       $attempt   The number of the attempt.
	 */
	private static function fail( WC_Order $order, Shiplico_WC_API_Exception $exception, int $attempt ): void {
		// The order is in a batch or has a label in Shiplico, so the changes come too late.
		if ( 409 === $exception->getCode() ) {
			return;
		}

		if ( $exception->is_temporary() && isset( self::DELAYS[ $attempt - 1 ] ) ) {
			$delay = max( self::DELAYS[ $attempt - 1 ], $exception->get_retry_after() );
			as_schedule_single_action( time() + $delay, self::ACTION, array( $order->get_id(), $attempt + 1 ), 'shiplico' );

			return;
		}

		/* translators: %s: explanation of the error. */
		$order->add_order_note( sprintf( __( 'The order did not reach Shiplico. %s', 'shiplico-woocommerce' ), $exception->getMessage() ) );
	}

	/**
	 * Writes what stops the order in a private note, once for each list of problems.
	 *
	 * @param WC_Order                 $order    The order.
	 * @param array<int, array<mixed>> $problems The problems given by Shiplico.
	 */
	private static function tell_problems( WC_Order $order, array $problems ): void {
		$problems = array_filter(
			$problems,
			static function ( $problem ) {
				return ! empty( $problem['blocking'] );
			}
		);
		$codes    = implode( ',', array_column( $problems, 'code' ) );
		if ( $codes === $order->get_meta( self::PROBLEMS ) ) {
			return;
		}

		$order->update_meta_data( self::PROBLEMS, $codes );
		$order->save_meta_data();
		if ( $problems ) {
			$lines = array( __( 'Shiplico needs a correction before the shipment:', 'shiplico-woocommerce' ) );
			foreach ( $problems as $problem ) {
				/* translators: 1: name of the field, 2: what the merchant must do. */
				$lines[] = sprintf( __( '- %1$s: %2$s', 'shiplico-woocommerce' ), $problem['field'] ?? '', $problem['action'] ?? '' );
			}
			$order->add_order_note( esc_html( implode( "\n", $lines ) ) );
		}
	}
}
