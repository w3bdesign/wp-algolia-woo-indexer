<?php
/**
 * Exception thrown by the wp_safe_redirect() test stub.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Support;

/**
 * Stands in for the exit that follows a redirect, and carries the redirect location.
 */
final class Redirect_Exception extends \RuntimeException {

	/**
	 * Location passed to wp_safe_redirect().
	 *
	 * @var string
	 */
	public $location;

	/**
	 * Create the exception.
	 *
	 * @param string $location Location passed to wp_safe_redirect().
	 */
	public function __construct( $location ) {
		parent::__construct( 'Redirected to ' . $location );
		$this->location = $location;
	}
}
