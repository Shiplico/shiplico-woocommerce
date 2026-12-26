# Shiplico for WooCommerce

[![CI](https://github.com/Shiplico/shiplico-woocommerce/actions/workflows/ci.yml/badge.svg)](https://github.com/Shiplico/shiplico-woocommerce/actions/workflows/ci.yml)

This WordPress plugin sends the paid orders of a WooCommerce shop to [Shiplico](https://github.com/Shiplico), writes the tracking numbers in them and shows the delivery modes of Shiplico at the checkout.

## Do I need this plugin?

Shiplico can read the orders of a WooCommerce shop without a plugin, with a key of the REST API. Use the plugin when you need one of these functions:

| | Without the plugin | With the plugin |
|---|---|---|
| Orders | You click **Read the orders** | They arrive when they are paid |
| Problems of an order | In Shiplico | In Shiplico and in a note of the order |
| Pickup points | Not read | Colissimo, and the other plugins with a filter |
| Tracking number | In a note of the order | In a note of the order |
| Delivery modes at the checkout | You create them in WooCommerce | They come from Shiplico, with their prices |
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

## How it works

1. An order gets the status **Processing**. The plugin puts it in the queue of WooCommerce, so the checkout never waits for Shiplico.
2. The queue sends the order to Shiplico. If Shiplico does not answer, the plugin tries again five times during about nine hours, then writes a private note.
3. If Shiplico finds a problem, such as a missing phone number, the plugin writes it in a private note.
4. You correct the order and save it: the plugin sends it again. **Send to Shiplico** in the actions of the order does the same.
5. You create the label in Shiplico. The tracking number arrives in a note of the order.

Downloads and local pickups are not sent. If a product has no weight, the order goes without a weight: the plugin never invents a weight. The number of a specimen label never arrives in the shop.

For a parcel that needs a customs declaration, the plugin also sends the products and their prices without the taxes. You type the customs code and the country of origin once for each product in Shiplico.

## Delivery modes

In Shiplico, open **Delivery modes**, create a mode and offer it to the buyers. The plugin shows it at the checkout:

- The buyer sees the modes that go to the country of the address, with the price for the weight of the cart.
- The prices of Shiplico include the tax. The plugin calculates the part without tax with your shipping tax rates.
- A product without a weight counts for 0 g. Give a weight to each product, or the price is too low.
- A mode in another currency than the shop does not appear.
- The modes do not use the shipping zones of WooCommerce. Your other shipping methods stay, so delete the ones that a mode replaces.

The shop keeps a copy of the modes, so the checkout works when Shiplico does not answer. The plugin reads them again after each change in Shiplico, and once a day.

## Pickup points

The plugin reads the points of the official Colissimo plugin. For another plugin, add the point with the `shiplico_order_data` filter:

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
