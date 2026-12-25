<?php
/**
 * Error of the API.
 *
 * @package Shiplico_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shiplico did not accept a call. The code is the HTTP status, or 0 when Shiplico did not answer.
 */
class Shiplico_WC_API_Exception extends Exception {

	/**
	 * The number of seconds to wait, given by the "Retry-After" header.
	 *
	 * @var int
	 */
	private $retry_after;

	/**
	 * Creates the error.
	 *
	 * @param string $message     The explanation.
	 * @param int    $status      The HTTP status, or 0.
	 * @param int    $retry_after The number of seconds to wait.
	 */
	public function __construct( string $message, int $status = 0, int $retry_after = 0 ) {
		parent::__construct( $message, $status );
		$this->retry_after = $retry_after;
	}

	/**
	 * Gives the number of seconds to wait before the next call.
	 */
	public function get_retry_after(): int {
		return $this->retry_after;
	}

	/**
	 * Tells whether the same call can succeed later.
	 */
	public function is_temporary(): bool {
		return 0 === $this->getCode() || 429 === $this->getCode() || $this->getCode() >= 500;
	}
}
