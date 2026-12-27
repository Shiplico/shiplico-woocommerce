=== Shiplico for WooCommerce ===
Contributors: shiplico
Tags: shipping, shipping labels, tracking, orders, woocommerce
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Shows your carriers with their prices at the checkout, then sends the paid orders to Shiplico and writes the tracking numbers in them.

== Description ==

Shiplico gives the carriers and their prices to your checkout. After the payment, it checks the orders and creates the labels. This plugin connects your WooCommerce shop to Shiplico.

* The delivery modes that you create in Shiplico appear at the checkout, with a price for each country and each weight.
* An order goes to Shiplico when it is paid. The checkout never waits for Shiplico.
* If an order has a problem, such as a missing phone number, the plugin writes it in a private note.
* When the label is created, the tracking number arrives in the order. You choose whether the buyer receives it by email.
* For a delivery to a pickup point, the buyer chooses the point on a map after the payment.
* The pickup points of the official Colissimo plugin are sent. A filter adds the points of the other plugins.

You need a Shiplico account with the API. The Pro, Business and Scale plans include the API.

= External services =

The plugin sends data to Shiplico, at the address that you give in the settings.

* When an order is paid or changed: its number, its date, its delivery mode, its weight, its pickup point, its products with their prices, and the name, address, phone number and email address of the buyer.
* When you save the settings: the address of your shop that receives the tracking numbers.

* Once a day and after a change of the delivery modes: a request without any data of the shop or of the buyers, to read the modes.

* When a buyer opens the page of an order with a delivery to a pickup point: the delivery mode, the country, the postal code, the city and the weight.

Nothing is sent before you save an API key.

The map of the pickup points loads its images from OpenStreetMap, which receives the IP address of the buyer. See the [privacy policy](https://osmfoundation.org/wiki/Privacy_Policy) and the [terms of the images](https://operations.osmfoundation.org/policies/tiles/) of OpenStreetMap. A filter chooses another provider.

= Library =

The map uses [Leaflet](https://leafletjs.com) 1.9.4, under the BSD 2-Clause license.

== Installation ==

1. In Shiplico, click **Add a shop** and choose the source **CSV file**. This source receives the orders of the plugin.
2. Open **API keys** and create a key.
3. In WordPress, open **Plugins > Add New Plugin > Upload Plugin**, choose the archive, then activate the plugin.
4. Open **WooCommerce > Settings > Integration > Shiplico**, paste the key, then save.

The address of the shop must start with https:// to receive the tracking numbers.

== Frequently Asked Questions ==

= Do I need this plugin? =

No. Shiplico can also read the orders with a key of the REST API of WooCommerce, without a plugin. The plugin adds the carriers at the checkout, the automatic sending, the notes about the problems and the pickup points. Use one method only, or the orders arrive twice.

= Which orders are sent? =

The orders with the status Processing and a delivery method. Downloads and local pickups are not sent.

= Why is there no weight in Shiplico? =

A product of the order has no weight. The plugin never invents a weight.

= What happens if Shiplico does not answer? =

The checkout keeps the last delivery modes that it read. For an order, the plugin tries again five times during about nine hours, then writes a private note.

= Do the prices of the delivery modes include the tax? =

Yes. The plugin calculates the part without tax with the shipping tax rates of the shop.

== Changelog ==

The [page of the releases](https://github.com/Shiplico/shiplico-woocommerce/releases) lists the changes of each version.
