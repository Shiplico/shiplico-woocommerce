<?php
/**
 * Plugin Name: Shiplico for WooCommerce
 * Plugin URI: https://github.com/Shiplico/shiplico-woocommerce
 * Description: Shows your carriers with their prices at the checkout, then sends the paid orders to Shiplico and writes the tracking numbers in them.
 * Author: Shiplico
 * Author URI: https://github.com/Shiplico
 * Version: 0.1.0
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 9.0
 * WC tested up to: 11.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: shiplico-woocommerce
 * Domain Path: /languages
 *
 * @package Shiplico_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'SHIPLICO_WC_VERSION', '0.1.0' );

add_action(
	'before_woocommerce_init',
	static function () {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__ );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__ );
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		require_once __DIR__ . '/includes/class-shiplico-wc-api-exception.php';
		require_once __DIR__ . '/includes/class-shiplico-wc-api.php';
		require_once __DIR__ . '/includes/class-shiplico-wc-delivery-modes.php';
		require_once __DIR__ . '/includes/class-shiplico-wc-order-data.php';
		require_once __DIR__ . '/includes/class-shiplico-wc-pickup-points.php';
		require_once __DIR__ . '/includes/class-shiplico-wc-sender.php';
		require_once __DIR__ . '/includes/class-shiplico-wc-tracking.php';
		require_once __DIR__ . '/includes/class-shiplico-wc-webhook.php';

		Shiplico_WC_Delivery_Modes::init();
		Shiplico_WC_Pickup_Points::init();
		Shiplico_WC_Sender::init();
		Shiplico_WC_Tracking::init();
		Shiplico_WC_Webhook::init();

		add_filter(
			'woocommerce_integrations',
			static function ( $integrations ) {
				require_once __DIR__ . '/includes/class-shiplico-wc-integration.php';
				$integrations[] = 'Shiplico_WC_Integration';

				return $integrations;
			}
		);
	}
);

add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'shiplico-woocommerce', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		$url = admin_url( 'admin.php?page=wc-settings&tab=integration&section=shiplico' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'shiplico-woocommerce' ) . '</a>' );

		return $links;
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), 'shiplico' );
		}
	}
);
