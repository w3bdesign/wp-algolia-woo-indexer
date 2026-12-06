<?php
/**
 * Base class for the requirement and version notice tests.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Support;

use Brain\Monkey\Functions;

/**
 * Simulates the PHP, WordPress and WooCommerce versions the plugin sees.
 */
abstract class Requirements_Test_Case extends Test_Case {

	/**
	 * Make the plugin see the given PHP version through the phpversion() shim.
	 *
	 * @param string $version Simulated PHP version.
	 * @return void
	 */
	protected function simulate_php( $version ) {
		$this->override_built_in(
			'phpversion',
			static function () use ( $version ) {
				return $version;
			}
		);
	}

	/**
	 * Set the global WordPress version. Test_Case restores it in tearDown().
	 *
	 * @param string $version Simulated WordPress version.
	 * @return void
	 */
	protected function simulate_wordpress( $version ) {
		global $wp_version;
		$wp_version = $version; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Test fixture, restored in tearDown().
	}

	/**
	 * Make WooCommerce look active with the given version, or inactive for null.
	 *
	 * @param string|null $version Simulated WooCommerce version, or null when WooCommerce is not loaded.
	 * @return void
	 */
	protected function simulate_woocommerce( $version ) {
		$this->override_built_in(
			'function_exists',
			static function ( $function_name ) use ( $version ) {
				return 'WC' === $function_name ? null !== $version : \function_exists( $function_name );
			}
		);
		Functions\when( 'WC' )->justReturn( (object) array( 'version' => $version ) );
	}
}
