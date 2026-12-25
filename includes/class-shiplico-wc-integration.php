<?php
/**
 * Settings.
 *
 * @package Shiplico_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the page WooCommerce > Settings > Integrations > Shiplico.
 */
class Shiplico_WC_Integration extends WC_Integration {

	/**
	 * Creates the page.
	 */
	public function __construct() {
		$this->id                 = 'shiplico';
		$this->method_title       = 'Shiplico';
		$this->method_description = __( 'Sends the paid orders to Shiplico and writes the tracking numbers in them. In Shiplico, choose the source "CSV file" for this shop, so the orders do not arrive twice.', 'shiplico-woocommerce' );
		$this->init_form_fields();
		$this->init_settings();

		add_action( 'woocommerce_update_options_integration_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Describes the fields.
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'api_url'      => array(
				'title'       => __( 'Address of the API', 'shiplico-woocommerce' ),
				'type'        => 'url',
				'description' => __( 'The address of Shiplico with "api." in front of its name.', 'shiplico-woocommerce' ),
				'placeholder' => 'https://api.example.com',
			),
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
	 * Refuses an address that would carry the key without encryption.
	 *
	 * @param string $key   The name of the field.
	 * @param string $value The address.
	 *
	 * @return string
	 *
	 * @throws Exception When the address is not valid.
	 */
	public function validate_api_url_field( $key, $value ) {
		$value     = untrailingslashit( esc_url_raw( trim( (string) $value ) ) );
		$protocols = in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ? array( 'http', 'https' ) : array( 'https' );
		if ( '' !== $value && ! in_array( wp_parse_url( $value, PHP_URL_SCHEME ), $protocols, true ) ) {
			throw new Exception( esc_html__( 'The address of the API must start with https://.', 'shiplico-woocommerce' ) );
		}

		return $value;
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
	 * Checks the key.
	 */
	private function connect(): void {
		$api = Shiplico_WC_API::from_settings();
		if ( ! $api ) {
			return;
		}

		try {
			$api->check();
		} catch ( Shiplico_WC_API_Exception $exception ) {
			/* translators: %s: explanation of the error. */
			$this->add_error( sprintf( __( 'The connection to Shiplico does not work. %s', 'shiplico-woocommerce' ), $exception->getMessage() ) );

			return;
		}

		WC_Admin_Settings::add_message( __( 'The shop is connected to Shiplico.', 'shiplico-woocommerce' ) );
	}
}
