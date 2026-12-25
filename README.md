# Shiplico for WooCommerce

[![CI](https://github.com/Shiplico/shiplico-woocommerce/actions/workflows/ci.yml/badge.svg)](https://github.com/Shiplico/shiplico-woocommerce/actions/workflows/ci.yml)

This WordPress plugin sends the paid orders of a WooCommerce shop to [Shiplico](https://github.com/Shiplico) and writes the tracking numbers in them.

## Do I need this plugin?

Shiplico can read the orders of a WooCommerce shop without a plugin, with a key of the REST API. Use the plugin when you need one of these functions:

| | Without the plugin | With the plugin |
|---|---|---|
| Orders | You click **Read the orders** | They arrive when they are paid |
| Problems of an order | In Shiplico | In Shiplico and in a note of the order |
| Pickup points | Not read | Colissimo, and the other plugins with a filter |
| Tracking number | In a note of the order | In a note of the order |
| Plan | All the plans | Pro, Business or Scale, because the plugin uses the API |

Use one method only, or the orders arrive twice.

## Requirements

- WordPress 6.6 or later
- WooCommerce 9.0 or later
- PHP 7.4 or later
- A shop in `https://`, to receive the tracking numbers

The plugin works with the order tables of WooCommerce (HPOS) and with the block checkout.
