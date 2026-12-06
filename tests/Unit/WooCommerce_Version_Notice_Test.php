<?php
/**
 * Tests for the WooCommerce version notice.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\Algolia_Check_Requirements;
use Algowoo\Tests\Support\Requirements_Test_Case;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Covers check_woocommerce_version(), which runs on admin_init.
 *
 * PHPMD suppression: the plugin's API is static, so it has to be called
 * statically until the production code is refactored.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
#[CoversClass( Algolia_Check_Requirements::class )]
final class WooCommerce_Version_Notice_Test extends Requirements_Test_Case {

	/**
	 * The minimum WooCommerce version matches the plugin header.
	 *
	 * @return void
	 */
	public function test_minimum_matches_plugin_header() {
		$header = implode( '', file( self::plugin_dir() . '/algolia-woo-indexer.php' ) );

		self::assertSame( '11.2.1', ALGOWOO_MIN_WC_VERSION );
		self::assertSame( '11.1', ALGOWOO_MIN_SUPPORTED_WC_VERSION );
		self::assertStringContainsString( 'WC requires at least: ' . ALGOWOO_MIN_WC_VERSION, $header );
	}

	/**
	 * Without WooCommerce loaded there is no version to check.
	 *
	 * @return void
	 */
	public function test_inactive_woocommerce_is_skipped() {
		$this->simulate_woocommerce( null );
		$notices = $this->capture_hook_callbacks( 'admin_notices' );

		Algolia_Check_Requirements::check_woocommerce_version();

		self::assertCount( 0, $notices );
	}

	/**
	 * WooCommerce versions with the notice type each should get.
	 *
	 * @return array<string, array{0: string, 1: string|null}>
	 */
	public static function versions() {
		return array(
			'exact minimum'  => array( '11.2.1', null ),
			'newer'          => array( '11.3.1', null ),
			'just below'     => array( '11.2.0', 'warning' ),
			'oldest warned'  => array( '11.1.0', 'warning' ),
			'previous minor' => array( '11.1.4', 'warning' ),
			'unsupported'    => array( '11.0.9', 'error' ),
			'previous major' => array( '10.4.0', 'error' ),
		);
	}

	/**
	 * Each WooCommerce version gets no notice, a warning or an error.
	 *
	 * @param string      $version  Simulated WooCommerce version.
	 * @param string|null $expected Expected notice type, or null for no notice.
	 * @return void
	 */
	#[DataProvider( 'versions' )]
	public function test_notice_type_for_version( $version, $expected ) {
		$this->simulate_woocommerce( $version );
		$notices = $this->capture_hook_callbacks( 'admin_notices' );

		Algolia_Check_Requirements::check_woocommerce_version();

		$rendered = $this->render_notices( $notices );
		if ( null === $expected ) {
			self::assertSame( array(), $rendered );
			return;
		}
		self::assertCount( 1, $rendered );
		self::assertStringStartsWith( '<div class="notice notice-' . $expected . '">', $rendered[0] );
	}

	/**
	 * The warning names both versions and says where to update.
	 *
	 * @return void
	 */
	public function test_warning_text() {
		$this->simulate_woocommerce( '11.1.4' );
		$notices = $this->capture_hook_callbacks( 'admin_notices' );

		Algolia_Check_Requirements::check_woocommerce_version();

		self::assertSame(
			array( '<div class="notice notice-warning"><p>Algolia Woo Indexer requires WooCommerce 11.2.1 or newer, but this site runs WooCommerce 11.1.4. It may keep working, but it is not tested on this version. Update WooCommerce on the Plugins screen.</p></div>' ),
			$this->render_notices( $notices )
		);
	}
}
