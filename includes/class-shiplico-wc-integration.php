<?php
/**
 * Settings.
 *
 * @package Shiplico_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the page WooCommerce > Settings > Integration > Shiplico.
 */
class Shiplico_WC_Integration extends WC_Integration {

	/**
	 * Creates the page.
	 */
	public function __construct() {
		$this->id                 = 'shiplico';
		$this->method_title       = 'Shiplico';
		$this->method_description = __( 'Sends the paid orders to Shiplico, writes the tracking numbers in them and shows your delivery modes at the checkout. In Shiplico, choose the source "CSV file" for this shop, so the orders do not arrive twice.', 'shiplico-woocommerce' );
		$this->init_form_fields();
		$this->init_settings();

		add_action( 'woocommerce_update_options_integration_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Describes the fields.
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'api_key'      => array(
				'title'             => __( 'API key', 'shiplico-woocommerce' ),
				'type'              => 'password',
				'description'       => __( 'In Shiplico, open "API keys" and create a key for this shop only.', 'shiplico-woocommerce' ),
				'custom_attributes' => array( 'autocomplete' => 'off' ),
			),
			'notify_buyer' => array(
				'title'       => __( 'Tracking number', 'shiplico-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Send the tracking number to the buyer by email', 'shiplico-woocommerce' ),
				'description' => __( 'Without this option, the number goes in a private note of the order.', 'shiplico-woocommerce' ),
				'default'     => 'no',
			),
		);
	}

	/**
	 * Saves the settings, then connects the shop.
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		$is_saved = parent::process_admin_options();
		$this->connect();
		foreach ( $this->get_errors() as $error ) {
			WC_Admin_Settings::add_error( $error );
		}

		return $is_saved;
	}

	/**
	 * Checks the key and asks Shiplico to send the tracking numbers to this shop.
	 */
	private function connect(): void {
		$api = Shiplico_WC_API::from_settings();
		if ( ! $api ) {
			Shiplico_WC_Delivery_Modes::forget();

			return;
		}

		try {
			Shiplico_WC_Delivery_Modes::refresh( $api );
			$url = Shiplico_WC_Webhook::url();
			if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
				$this->add_error( __( 'The orders go to Shiplico, but the tracking numbers do not come back: the address of the shop must start with https://.', 'shiplico-woocommerce' ) );

				return;
			}
			$this->register_webhook( $api, $url );
		} catch ( Shiplico_WC_API_Exception $exception ) {
			/* translators: %s: explanation of the error. */
			$this->add_error( sprintf( __( 'The connection to Shiplico does not work. %s', 'shiplico-woocommerce' ), $exception->getMessage() ) );

			return;
		}

		WC_Admin_Settings::add_message( __( 'The shop is connected to Shiplico.', 'shiplico-woocommerce' ) );
	}

	/**
	 * Creates the address that receives the tracking numbers, or replaces the one that exists.
	 *
	 * @param Shiplico_WC_API $api The client.
	 * @param string          $url The address.
	 *
	 * @throws Shiplico_WC_API_Exception When Shiplico does not accept the address.
	 */
	private function register_webhook( Shiplico_WC_API $api, string $url ): void {
		$webhook = get_option( Shiplico_WC_Webhook::OPTION, array() );
		if ( ! empty( $webhook['id'] ) ) {
			try {
				$api->update_webhook( $webhook['id'], $url, Shiplico_WC_Webhook::EVENTS );

				return;
			} catch ( Shiplico_WC_API_Exception $exception ) {
				// The address was deleted in Shiplico, or the key opens another shop.
				if ( 404 !== $exception->getCode() ) {
					throw $exception;
				}
			}
		}

		$webhook = $api->create_webhook( $url, Shiplico_WC_Webhook::EVENTS );
		update_option(
			Shiplico_WC_Webhook::OPTION,
			array(
				'id'     => $webhook['id'] ?? '',
				'secret' => $webhook['secret'] ?? '',
			),
			false
		);
	}
}
