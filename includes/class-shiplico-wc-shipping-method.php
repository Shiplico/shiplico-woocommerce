<?php
/**
 * Shipping method.
 *
 * @package Shiplico_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Gives one rate for each delivery mode of Shiplico that goes to the country of the buyer.
 */
class Shiplico_WC_Shipping_Method extends WC_Shipping_Method {

	/**
	 * Creates the method.
	 *
	 * @param int $instance_id Not used, because the method has no shipping zone.
	 */
	public function __construct( $instance_id = 0 ) {
		parent::__construct( $instance_id );
		$this->id                 = 'shiplico';
		$this->title              = 'Shiplico';
		$this->method_title       = 'Shiplico';
		$this->method_description = __( 'The delivery modes that you offer in Shiplico.', 'shiplico-woocommerce' );
		$this->supports           = array();
	}

	/**
	 * Adds the rates.
	 *
	 * @param array<string, mixed> $package The articles and the address.
	 */
	public function calculate_shipping( $package = array() ) {
		$weight  = 0.0;
		$amount  = 0.0;
		$has_tax = 'incl' === get_option( 'woocommerce_tax_display_cart' );
		foreach ( $package['contents'] ?? array() as $item ) {
			if ( $item['data']->needs_shipping() ) {
				$weight += (float) $item['data']->get_weight() * $item['quantity'];
			}
			$amount += (float) ( $item['line_total'] ?? 0 ) + ( $has_tax ? (float) ( $item['line_tax'] ?? 0 ) : 0.0 );
		}
		$weight = wc_get_weight( $weight, 'g' );

		$country = self::territory( (string) ( $package['destination']['country'] ?? '' ), (string) ( $package['destination']['postcode'] ?? '' ) );
		foreach ( Shiplico_WC_Delivery_Modes::all() as $mode ) {
			$price = self::price( $mode, $country, $weight );
			if ( null === $price ) {
				continue;
			}
			if ( null !== ( $mode['freeFrom'] ?? null ) && round( $amount * 100 ) >= $mode['freeFrom'] ) {
				$price = 0;
			}
			$this->add_mode( $mode, $price / 100, $package );
		}
	}

	/**
	 * Finds the French overseas territory of an address, because a buyer can choose the country France for it.
	 *
	 * @param string $country  The country of the buyer.
	 * @param string $postcode The postal code of the buyer.
	 */
	private static function territory( string $country, string $postcode ): string {
		if ( 'FR' !== $country || ! preg_match( '/^(97133|97150|97[1-6]|98[678])\d*$/', $postcode, $match ) ) {
			return $country;
		}
		$territories = array(
			'97133' => 'BL',
			'97150' => 'MF',
			'971'   => 'GP',
			'972'   => 'MQ',
			'973'   => 'GF',
			'974'   => 'RE',
			'975'   => 'PM',
			'976'   => 'YT',
			'986'   => 'WF',
			'987'   => 'PF',
			'988'   => 'NC',
		);

		return $territories[ $match[1] ];
	}

	/**
	 * Finds the price of a mode, in cents.
	 *
	 * @param array<string, mixed> $mode    The mode.
	 * @param string               $country The country of the buyer.
	 * @param float                $weight  The weight in grams.
	 *
	 * @return int|null Nothing when the mode does not go to this country, or when the parcel is too heavy.
	 */
	private static function price( array $mode, string $country, float $weight ): ?int {
		$price = null;
		$limit = INF;
		foreach ( $mode['prices'] ?? array() as $row ) {
			if ( $country === $row['country'] && $weight <= $row['maxWeight'] && $row['maxWeight'] < $limit ) {
				$price = (int) $row['amount'];
				$limit = $row['maxWeight'];
			}
		}

		return $price;
	}

	/**
	 * Adds a rate. The prices of Shiplico include the tax, and WooCommerce wants them without it.
	 *
	 * @param array<string, mixed> $mode    The mode.
	 * @param float                $price   What the buyer pays.
	 * @param array<string, mixed> $package The articles and the address.
	 */
	private function add_mode( array $mode, float $price, array $package ): void {
		$taxes = wc_tax_enabled() ? WC_Tax::calc_tax( $price, WC_Tax::get_shipping_tax_rates(), true ) : array();
		$cost  = $price - array_sum( $taxes );
		$id    = $this->id . ':' . $mode['id'];
		$this->add_rate(
			array(
				'id'             => $id,
				// Shiplico finds the service of the contract with this name.
				'label'          => $mode['name'],
				'cost'           => $cost,
				'taxes'          => $this->is_taxable() ? $taxes : false,
				'package'        => $package,
				'price_decimals' => 4,
			)
		);
		// The block checkout shows it. WooCommerce 9.2 added this function.
		if ( isset( $this->rates[ $id ] ) && ! empty( $mode['description'] ) && is_callable( array( $this->rates[ $id ], 'set_description' ) ) ) {
			$this->rates[ $id ]->set_description( $mode['description'] );
		}
	}
}
