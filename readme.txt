=== Shiplico for WooCommerce ===
Contributors: shiplico
Tags: shipping, shipping labels, tracking, orders, woocommerce
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sends the paid orders to Shiplico and writes the tracking numbers in them.

== Description ==

Shiplico checks your orders before you ship them, then creates the labels of your carriers. This plugin connects your WooCommerce shop to Shiplico.

* An order goes to Shiplico when it is paid. The checkout never waits for Shiplico.
* If an order has a problem, such as a missing phone number, the plugin writes it in a private note.
* When the label is created, the tracking number arrives in the order. You choose whether the buyer receives it by email.
* The pickup points of the official Colissimo plugin are sent. A filter adds the points of the other plugins.

You need a Shiplico account with the API. The Pro, Business and Scale plans include the API.

= External service =

The plugin sends data to Shiplico, at the address that you give in the settings.

* When an order is paid or changed: its number, its date, its delivery mode, its weight, its pickup point, and the name, address, phone number and email address of the buyer.
* When you save the settings: the address of your shop that receives the tracking numbers.

Nothing is sent before you save an API key.

== Installation ==

1. In Shiplico, click **Add a shop** and choose the source **CSV file**. This source receives the orders of the plugin.
2. Open **API keys** and create a key.
3. In WordPress, open **Plugins > Add New Plugin > Upload Plugin**, choose the archive, then activate the plugin.
4. Open **WooCommerce > Settings > Integrations > Shiplico**, give the address of the API and the key, then save.

The address of the shop must start with https:// to receive the tracking numbers.

== Frequently Asked Questions ==

= Do I need this plugin? =

No. Shiplico can also read the orders with a key of the REST API of WooCommerce, without a plugin. The plugin adds the automatic sending, the notes about the problems and the pickup points. Use one method only, or the orders arrive twice.

= Which orders are sent? =

The orders with the status Processing and a delivery method. Downloads and local pickups are not sent.

= Why is there no weight in Shiplico? =

A product of the order has no weight. The plugin never invents a weight.

= What happens if Shiplico does not answer? =

The plugin tries again five times during about nine hours. It then writes a private note in the order.

== Changelog ==

= 0.1.0 - 2026-12-25 =
* Add - Send the paid orders to Shiplico.
* Add - Write the problems of an order in a private note.
* Add - Write the tracking number in the order.
* Add - Send the pickup points of the official Colissimo plugin.
