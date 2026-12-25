<?php
/**
 * Tests of the settings.
 *
 * @package Shiplico_WooCommerce
 */

class IntegrationTest extends ShopTestCase {

	private const ENDPOINT = array(
		'id'     => '0199f0c5-7d3e-7b1a-9c1d-2f4e6a8b0c1d',
		'secret' => 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw',
	);

	public function set_up() {
		parent::set_up();
		include_once WC_ABSPATH . 'includes/admin/class-wc-admin-settings.php';
		require_once dirname( __DIR__ ) . '/includes/class-shiplico-wc-integration.php';
		$_SERVER['HTTPS'] = 'on';
	}

	public function tear_down() {
		unset( $_SERVER['HTTPS'] );
		parent::tear_down();
	}

	private function save( string $url = 'https://api.example.com/' ): Shiplico_WC_Integration {
		$integration = new Shiplico_WC_Integration();
		$integration->set_post_data(
			array(
				'woocommerce_shiplico_api_url' => $url,
				'woocommerce_shiplico_api_key' => 'test-key',
			)
		);
		$integration->process_admin_options();

		return $integration;
	}

	public function test_woocommerce_shows_the_page() {
		$this->assertContains( 'Shiplico_WC_Integration', apply_filters( 'woocommerce_integrations', array() ) );
	}

	public function test_connects_the_shop() {
		$this->will_answer( 201, self::ENDPOINT );
		$integration = $this->save();

		$this->assertSame( array(), $integration->get_errors() );
		$this->assertSame( 'https://api.example.com/webhook-endpoints', $this->calls[0]['url'] );
		$this->assertSame(
			array(
				'url'    => Shiplico_WC_Webhook::url(),
				'events' => array( 'label.created', 'label.cancelled' ),
			),
			$this->calls[0]['body']
		);
		$this->assertSame( self::ENDPOINT, get_option( Shiplico_WC_Webhook::OPTION ) );
	}

	public function test_keeps_the_address_that_exists() {
		update_option( Shiplico_WC_Webhook::OPTION, self::ENDPOINT );
		$this->will_answer( 200, array( 'id' => self::ENDPOINT['id'] ) );
		$this->save();

		$this->assertSame( array( 'PUT' ), array_column( $this->calls, 'method' ) );
		$this->assertSame( self::ENDPOINT, get_option( Shiplico_WC_Webhook::OPTION ) );
	}

	public function test_creates_the_address_again_when_it_was_deleted() {
		update_option(
			Shiplico_WC_Webhook::OPTION,
			array(
				'id'     => 'old',
				'secret' => 'whsec_old',
			)
		);
		$this->will_answer( 404 );
		$this->will_answer( 201, self::ENDPOINT );
		$this->save();

		$this->assertSame( array( 'PUT', 'POST' ), array_column( $this->calls, 'method' ) );
		$this->assertSame( self::ENDPOINT, get_option( Shiplico_WC_Webhook::OPTION ) );
	}

	public function test_explains_a_wrong_key() {
		$this->will_answer( 401 );

		$this->assertStringContainsString( 'The API key is missing, unknown or revoked.', implode( $this->save()->get_errors() ) );
	}

	public function test_refuses_an_address_without_encryption() {
		$integration = $this->save( 'http://api.example.com' );

		$this->assertStringContainsString( 'must start with https://', implode( $integration->get_errors() ) );
		$this->assertSame( 'https://api.example.com', get_option( 'woocommerce_shiplico_settings' )['api_url'] );
	}

	public function test_warns_when_the_shop_has_no_encryption() {
		unset( $_SERVER['HTTPS'] );
		$this->will_answer( 200 );
		$integration = $this->save();

		$this->assertSame( array( 'GET' ), array_column( $this->calls, 'method' ) );
		$this->assertStringContainsString( 'the tracking numbers do not come back', implode( $integration->get_errors() ) );
	}
}
