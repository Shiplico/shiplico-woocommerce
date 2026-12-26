<?php
/**
 * Delivery modes of the checkout.
 *
 * @package Shiplico_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Keeps a copy of the delivery modes in the shop, so the checkout never waits for Shiplico.
 */
class Shiplico_WC_Delivery_Modes {

	const ACTION = 'shiplico_refresh_delivery_modes';

	const EVENT = 'delivery_modes.updated';

	/** The option that holds the modes. */
	const OPTION = 'shiplico_delivery_modes';

	/**
	 * Adds the modes to the checkout.
	 */
	public static function init(): void {
		add_action( self::ACTION, array( __CLASS__, 'refresh_later' ) );
		add_filter( 'woocommerce_shipping_methods', array( __CLASS__, 'add_method' ) );
		add_action( 'woocommerce_after_shipping_rate', array( __CLASS__, 'show_description' ) );
		// The currency decides which modes the buyers see.
		add_action( 'update_option_woocommerce_currency', array( __CLASS__, 'forget_rates' ) );
	}

	/**
	 * Declares the shipping method. It has no shipping zone, because each mode has its own countries.
	 *
	 * @param array<string, string|object> $methods The methods.
	 *
	 * @return array<string, string|object>
	 */
	public static function add_method( $methods ) {
		if ( self::all() ) {
			require_once __DIR__ . '/class-shiplico-wc-shipping-method.php';
			$methods['shiplico'] = 'Shiplico_WC_Shipping_Method';
		}

		return $methods;
	}

	/**
	 * Gives the modes that the buyers can choose.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		return array_values(
			array_filter(
				(array) get_option( self::OPTION, array() ),
				static function ( $mode ) {
					return get_woocommerce_currency() === $mode['currency'];
				}
			)
		);
	}

	/**
	 * Reads the modes again.
	 *
	 * @param Shiplico_WC_API $api The client.
	 *
	 * @throws Shiplico_WC_API_Exception When Shiplico does not give the modes. The old ones stay.
	 */
	public static function refresh( Shiplico_WC_API $api ): void {
		self::save( $api->delivery_modes() );
		if ( ! as_next_scheduled_action( self::ACTION, array(), 'shiplico' ) ) {
			as_schedule_recurring_action( time() + DAY_IN_SECONDS, DAY_IN_SECONDS, self::ACTION, array(), 'shiplico' );
		}
	}

	/**
	 * Reads the modes again in the queue. A failure is not serious: the old modes stay until the next day.
	 */
	public static function refresh_later(): void {
		$api = Shiplico_WC_API::from_settings();
		if ( ! $api ) {
			self::forget();

			return;
		}

		self::refresh( $api );
	}

	/**
	 * Removes the modes from the checkout.
	 */
	public static function forget(): void {
		as_unschedule_all_actions( self::ACTION, array(), 'shiplico' );
		self::save( array() );
	}

	/**
	 * Shows the delay under the name of the mode, in the checkout without blocks.
	 *
	 * @param WC_Shipping_Rate $rate The rate.
	 */
	public static function show_description( $rate ): void {
		if ( 'shiplico' !== $rate->get_method_id() ) {
			return;
		}
		foreach ( self::all() as $mode ) {
			if ( 'shiplico:' . $mode['id'] === $rate->get_id() && ! empty( $mode['description'] ) ) {
				echo '<br><small class="shiplico-delivery-description">' . esc_html( $mode['description'] ) . '</small>';
			}
		}
	}

	/**
	 * Saves the modes.
	 *
	 * @param array<int, array<string, mixed>> $modes The modes.
	 */
	private static function save( array $modes ): void {
		if ( update_option( self::OPTION, $modes, false ) ) {
			self::forget_rates();
		}
	}

	/**
	 * Makes WooCommerce calculate the prices of the open carts again.
	 */
	public static function forget_rates(): void {
		WC_Cache_Helper::get_transient_version( 'shipping', true );
	}
}
