#!/bin/sh
# Downloads WordPress and WooCommerce for the tests: bin/install-shop.sh <wordpress version> <woocommerce version>
set -eu
wordpress=$1
woocommerce=$2
cd "$(dirname "$0")/.."

rm -rf .cache/wordpress
mkdir -p .cache
curl -sfL "https://wordpress.org/wordpress-$wordpress.tar.gz" | tar -xz -C .cache
curl -sfL -o .cache/woocommerce.zip "https://downloads.wordpress.org/plugin/woocommerce.$woocommerce.zip"
unzip -q .cache/woocommerce.zip -d .cache/wordpress/wp-content/plugins
rm .cache/woocommerce.zip
