<?php
/**
 * Tests for the PHP and WordPress version notices.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\Algolia_Check_Requirements;
use Algowoo\Tests\Support\Requirements_Test_Case;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Covers check_versions(): an error below the oldest supported version, a
 * warning from there up to the minimum, and nothing from the minimum on.
 *
 * PHPMD suppression: the plugin's API is static, so it has to be called
 * statically until the production code is refactored.
 *
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
#[CoversClass( Algolia_Check_Requirements::class )]
final class Version_Notices_Test extends Requirements_Test_Case {

	/**
	 * Start every test on supported versions, so only the one under test differs.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->simulate_php( '8.5.0' );
		$this->simulate_wordpress( '7.1' );
	}

	/**
	 * PHP and WordPress versions with the notice type each should get.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string|null}>
	 */
	public static function versions() {
		return array(
			'PHP 8.6.0'       => array( 'PHP', '8.6.0', null ),
			'PHP 8.7.1'       => array( 'PHP', '8.7.1', null ),
			'PHP 8.5.0'       => array( 'PHP', '8.5.0', null ),
			'PHP 8.5.3'       => array( 'PHP', '8.5.3', null ),
			'PHP 8.4.12'      => array( 'PHP', '8.4.12', 'error' ),
			'PHP 8.0.30'      => array( 'PHP', '8.0.30', 'error' ),
			'WordPress 7.1'   => array( 'WordPress', '7.1', null ),
			'WordPress 7.2.1' => array( 'WordPress', '7.2.1', null ),
			'WordPress 7.0'   => array( 'WordPress', '7.0', 'warning' ),
			'WordPress 7.0.9' => array( 'WordPress', '7.0.9', 'warning' ),
			'WordPress 6.9.4' => array( 'WordPress', '6.9.4', 'error' ),
		);
	}

	/**
	 * Each version gets no notice, a warning or an error.
	 *
	 * @param string      $product  'PHP' or 'WordPress'.
	 * @param string      $version  Simulated version.
	 * @param string|null $expected Expected notice type, or null for no notice.
	 * @return void
	 */
	#[DataProvider( 'versions' )]
	public function test_notice_type_for_version( $product, $version, $expected ) {
		$simulate = 'PHP' === $product ? 'simulate_php' : 'simulate_wordpress';
		$this->$simulate( $version );
		$notices = $this->capture_hook_callbacks( 'admin_notices' );

		Algolia_Check_Requirements::check_versions();

		$rendered = $this->render_notices( $notices );
		if ( null === $expected ) {
			self::assertSame( array(), $rendered );
			return;
		}
		self::assertCount( 1, $rendered );
		self::assertStringStartsWith( '<div class="notice notice-' . $expected . '">', $rendered[0] );
	}

	/**
	 * The PHP error names both versions and tells the admin to ask their host.
	 *
	 * PHP has no warning tier: anything below the minimum is an error.
	 *
	 * @return void
	 */
	public function test_php_error_text() {
		$this->simulate_php( '8.4.12' );
		$notices = $this->capture_hook_callbacks( 'admin_notices' );

		Algolia_Check_Requirements::check_versions();

		self::assertSame(
			array( '<div class="notice notice-error"><p>Algolia Woo Indexer requires PHP 8.5 or newer, but this site runs PHP 8.4.12, which is not supported. Ask your hosting provider to upgrade PHP.</p></div>' ),
			$this->render_notices( $notices )
		);
	}

	/**
	 * The WordPress error names both versions and says where to update.
	 *
	 * @return void
	 */
	public function test_wordpress_error_text() {
		$this->simulate_wordpress( '6.9.4' );
		$notices = $this->capture_hook_callbacks( 'admin_notices' );

		Algolia_Check_Requirements::check_versions();

		self::assertSame(
			array( '<div class="notice notice-error"><p>Algolia Woo Indexer requires WordPress 7.1 or newer, but this site runs WordPress 6.9.4, which is not supported. Update WordPress under Dashboard &gt; Updates.</p></div>' ),
			$this->render_notices( $notices )
		);
	}

	/**
	 * An old PHP and an old WordPress each get their own notice.
	 *
	 * @return void
	 */
	public function test_both_outdated_get_two_notices() {
		$this->simulate_php( '8.4.12' );
		$this->simulate_wordpress( '7.0.9' );
		$notices = $this->capture_hook_callbacks( 'admin_notices' );

		Algolia_Check_Requirements::check_versions();

		$rendered = $this->render_notices( $notices );
		self::assertCount( 2, $rendered );
		self::assertStringContainsString( 'PHP 8.4.12, which is not supported', $rendered[0] );
		self::assertStringContainsString( 'WordPress 7.0.9. It may keep working', $rendered[1] );
	}
}
