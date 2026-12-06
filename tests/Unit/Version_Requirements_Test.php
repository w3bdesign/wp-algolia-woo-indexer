<?php
/**
 * Tests for the PHP and WordPress version checks.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\AlgoliaRequirements;
use Algowoo\Tests\Support\Requirements_Test_Case;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Covers the minimum versions and the checks against them.
 */
#[CoversClass( AlgoliaRequirements::class )]
final class Version_Requirements_Test extends Requirements_Test_Case {

	/**
	 * The headers name the oldest supported versions, so those sites can install the plugin.
	 *
	 * @return void
	 */
	public function test_minimums_match_plugin_header() {
		$header = implode( '', file( self::plugin_dir() . '/algolia-woo-indexer.php' ) );

		self::assertSame( '8.5', ALGOLIA_MIN_PHP_VERSION );
		self::assertSame( '7.1', ALGOLIA_MIN_WP_VERSION );
		self::assertStringContainsString( 'Requires PHP: ' . ALGOWOO_MIN_SUPPORTED_PHP_VERSION, $header );
		self::assertStringContainsString( 'Requires at least: ' . ALGOWOO_MIN_SUPPORTED_WP_VERSION, $header );
	}

	/**
	 * The readme and the plugin header agree on the name and version, and declare WooCommerce and the tested version.
	 *
	 * @return void
	 */
	public function test_readme_matches_plugin_header() {
		$header = implode( '', file( self::plugin_dir() . '/algolia-woo-indexer.php' ) );
		$readme = implode( '', file( self::plugin_dir() . '/readme.txt' ) );

		self::assertSame( 1, preg_match( '/^ \* Plugin Name: +(.+)$/m', $header, $name ) );
		self::assertSame( 1, preg_match( '/^ \* Version: +(\S+)$/m', $header, $version ) );
		self::assertStringStartsWith( '=== ' . $name[1] . ' ===', $readme );
		self::assertStringContainsString( "\nStable tag: " . $version[1] . "\n", $readme );
		self::assertMatchesRegularExpression( '/^Tested up to: \d+\.\d+$/m', $readme );
		self::assertStringContainsString( ' * Requires Plugins: woocommerce', $header );
	}
}
