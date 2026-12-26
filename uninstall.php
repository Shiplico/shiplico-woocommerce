<?php
/**
 * Removes the settings of the plugin. The notes and the tracking numbers stay in the orders.
 *
 * @package Shiplico_WooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

define( 'SHIPLICO_WC_VERSION', '0.1.0' );
require_once __DIR__ . '/includes/class-shiplico-wc-api-exception.php';
require_once __DIR__ . '/includes/class-shiplico-wc-api.php';

$shiplico_api     = Shiplico_WC_API::from_settings();
$shiplico_webhook = get_option( 'shiplico_webhook', array() );
if ( $shiplico_api && ! empty( $shiplico_webhook['id'] ) ) {
	try {
		$shiplico_api->delete_webhook( $shiplico_webhook['id'] );
	} catch ( Shiplico_WC_API_Exception $shiplico_exception ) {
		// Shiplico pauses an address that does not answer.
		unset( $shiplico_exception );
	}
}

delete_option( 'shiplico_delivery_modes' );
delete_option( 'shiplico_webhook' );
delete_option( 'woocommerce_shiplico_settings' );
