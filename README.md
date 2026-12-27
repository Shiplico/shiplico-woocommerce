# Shiplico for WooCommerce

[![CI](https://github.com/Shiplico/shiplico-woocommerce/actions/workflows/ci.yml/badge.svg)](https://github.com/Shiplico/shiplico-woocommerce/actions/workflows/ci.yml)

This plugin connects a WooCommerce shop to [Shiplico](https://github.com/Shiplico). It covers the two parts of a delivery:

- **At the checkout**: your buyers see the carriers of the shop, with the price for their address and the weight of their cart.
- **After the payment**: Shiplico gets the order, checks the address and makes the label. The tracking number arrives in the order. The buyer can choose a pickup point on a map.

## Do I need this plugin?

Shiplico can read the orders of a WooCommerce shop without a plugin, with a key of the REST API. Use the plugin when you need one of these functions:

| | Without the plugin | With the plugin |
|---|---|---|
| Carriers at the checkout | You create them in WooCommerce | They come from Shiplico, with their prices |
| Orders | You click **Read the orders** | They arrive when they are paid |
| Problems of an order | In Shiplico | In Shiplico and in a note of the order |
| Pickup points | Not read | The buyer chooses the point on a map after the payment |
| Tracking number | In a note of the order | In a note of the order |
| Plan | All the plans | Pro, Business or Scale, because the plugin uses the API |

Use one method only, or the orders arrive twice.

## Requirements

- WordPress 6.6 or later
- WooCommerce 9.0 or later
- PHP 7.4 or later
- A shop in `https://`, to receive the tracking numbers

The plugin works with the order tables of WooCommerce (HPOS) and with the block checkout.

## Installation

1. In Shiplico, click **Add a shop** and choose the source **CSV file**. This source receives the orders of the plugin.
2. Open **API keys** and create a key.
3. Download `shiplico-woocommerce.zip` from the [last release](https://github.com/Shiplico/shiplico-woocommerce/releases).
4. In WordPress, open **Plugins > Add New Plugin > Upload Plugin**, choose the archive, then activate the plugin.
5. Open **WooCommerce > Settings > Integration > Shiplico**, paste the key, then save.

The plugin checks the key. It then asks Shiplico to send the tracking numbers to the shop.

## Carriers at the checkout

In Shiplico, open **Delivery modes**, create a mode and offer it to the buyers. The plugin shows it at the checkout:

- The buyer sees the modes that go to the country of the address, with the price for the weight of the cart.
- The prices of Shiplico include the tax. The plugin calculates the part without tax with your shipping tax rates.
- A product without a weight counts for 0 g. Give a weight to each product, or the price is too low.
- A mode in another currency than the shop does not appear.
- The modes do not use the shipping zones of WooCommerce. Your other shipping methods stay, so delete the ones that a mode replaces.

The shop keeps a copy of the modes, so the checkout works when Shiplico does not answer. The plugin reads them again after each change in Shiplico, and once a day.

## After the payment

1. An order gets the status **Processing**. The plugin puts it in the queue of WooCommerce, so the checkout never waits for Shiplico.
2. The queue sends the order to Shiplico. If Shiplico does not answer, the plugin tries again five times during about nine hours, then writes a private note.
3. If Shiplico finds a problem, such as a missing phone number, the plugin writes it in a private note.
4. You correct the order and save it: the plugin sends it again. **Send to Shiplico** in the actions of the order does the same.
5. You create the label in Shiplico. The tracking number arrives in a note of the order.

Downloads and local pickups are not sent. If a product has no weight, the order goes without a weight: the plugin never invents a weight. The number of a specimen label never arrives in the shop.

For a parcel that needs a customs declaration, the plugin also sends the products and their prices without the taxes. You type the customs code and the country of origin once for each product in Shiplico.

## Pickup points

The buyer chooses the point after the payment, in a list and on a map. The block appears in the page that thanks the buyer and in the page of the order in the account. To use it:

1. In Shiplico, select a carrier with pickup points under **Carriers**: Mondial Relay, Chronopost or GLS.
2. In WooCommerce, create a shipping method, for example "Pickup point".
3. In Shiplico, create a delivery rule that links the name of this method to the service with pickup points.

The block appears only for the orders whose rule goes to a pickup point. The buyer can search with another postal code, and can change the point until you create the label or put the order in a batch. The merchant sees the point in the order.

The map comes from [OpenStreetMap](https://www.openstreetmap.org/copyright) and needs no key. OpenStreetMap receives the IP address of the buyer, so name it in the privacy policy of the shop. OpenStreetMap can block a shop with a lot of visits: such a shop chooses another provider with a filter:

```php
add_filter( 'shiplico_pickup_map', function (): array {
	return array(
		'tiles'       => 'https://maps.example.com/{z}/{x}/{y}.png',
		'attribution' => '&copy; My provider',
	);
} );
```

The plugin also reads the points of the official Colissimo plugin, and the block does not appear for them. For another plugin, add the point with the `shiplico_order_data` filter:

```php
add_filter( 'shiplico_order_data', function ( array $data, WC_Order $order ): array {
	$data['pickupPoint']   = $order->get_meta( '_my_pickup_point' );
	$data['pickupNetwork'] = 'mondial_relay';

	return $data;
}, 10, 2 );
```

`pickupPoint` is the complete number, with its letters and leading zeros. `pickupNetwork` is `colissimo`, `mondial_relay`, `gls`, `dpd` or `chronopost`. The filter can change every field of the order. The page "API" of the Shiplico documentation lists the fields.

## Uninstallation

Delete the plugin in WordPress. The plugin deletes its settings and its address in Shiplico. The notes and the tracking numbers stay in the orders.

## Development

Install the tools, then check the coding standard:

```bash
composer install
composer lint
```

The tests run in a real WordPress with WooCommerce. They need a database, which they empty:

```bash
docker run -d --name shiplico-tests -p 3306:3306 -e MARIADB_ROOT_PASSWORD=root -e MARIADB_DATABASE=wordpress_test mariadb:10.6
bin/install-shop.sh 7.2 11.4.1
composer test
```

The variables `WP_TESTS_DB_HOST`, `WP_TESTS_DB_NAME`, `WP_TESTS_DB_USER` and `WP_TESTS_DB_PASSWORD` choose another database.

Build the archive that WordPress imports:

```bash
make zip
```

### Release

The commits follow [Conventional Commits](https://www.conventionalcommits.org/). To publish a version, merge `main` into `stable`:

```bash
git switch stable
git merge main
git push
```

GitHub runs the tests, then chooses the number from the commits: `fix` changes `0.0.1`, `feat` changes `0.1.0`, and `feat!` changes `1.0.0`. It writes the changelog and creates the release.

## License

This plugin is released under the [GNU General Public License, version 2 or later](license.txt).
