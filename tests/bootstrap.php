<?php
/**
 * Starts WordPress with WooCommerce and the plugin.
 *
 * @package Shiplico_WooCommerce
 */

require dirname( __DIR__ ) . '/vendor/autoload.php';

$shiplico_wp_phpunit = getenv( 'WP_PHPUNIT__DIR' );
require_once $shiplico_wp_phpunit . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require_once WP_PLUGIN_DIR . '/woocommerce/woocommerce.php';
		require_once dirname( __DIR__ ) . '/shiplico-woocommerce.php';
	}
);

tests_add_filter(
	'setup_theme',
	static function () {
		WC_Install::install();
	}
);

require $shiplico_wp_phpunit . '/includes/bootstrap.php';
require_once __DIR__ . '/ShopTestCase.php';
