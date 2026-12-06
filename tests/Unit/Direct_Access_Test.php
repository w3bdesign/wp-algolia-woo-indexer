<?php
/**
 * Tests for the direct-access guards at the top of every plugin file.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Tests\Unit;

use Algowoo\Tests\Support\Test_Case;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Checks that each file stops when it is loaded outside WordPress.
 *
 * The test bootstrap defines ABSPATH, and an `exit` would end PHPUnit itself,
 * so each file is included by a fresh PHP process without ABSPATH (or, for
 * uninstall.php, without WP_UNINSTALL_PLUGIN). The guarded `exit` lines are
 * marked @codeCoverageIgnore, because coverage is not collected from that
 * process.
 */
#[CoversNothing]
final class Direct_Access_Test extends Test_Case {

	/**
	 * Text the child process prints only if the included file did not exit.
	 */
	private const CONTINUED = 'continued past the guard';

	/**
	 * Every PHP file that WordPress could load, relative to the plugin root.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function plugin_files() {
		$files = array( 'algolia-woo-indexer.php', 'uninstall.php' );
		foreach ( glob( self::plugin_dir() . '/classes/*.php' ) as $path ) {
			$files[] = 'classes/' . basename( $path );
		}

		$cases = array();
		foreach ( $files as $file ) {
			$cases[ $file ] = array( $file );
		}

		return $cases;
	}

	/**
	 * Loading a file directly stops it before it defines or prints anything.
	 *
	 * @param string $file File relative to the plugin root.
	 * @return void
	 */
	#[DataProvider( 'plugin_files' )]
	public function test_file_exits_without_wordpress( $file ) {
		$code    = sprintf(
			'include %s; echo %s;',
			var_export( self::plugin_dir() . '/' . $file, true ), // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Builds a PHP string literal for the child process.
			var_export( self::CONTINUED, true ) // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Builds a PHP string literal for the child process.
		);
		$command = escapeshellarg( PHP_BINARY ) . ' -n -r ' . escapeshellarg( $code ) . ' 2>&1';

		$output = array();
		exec( $command, $output, $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- Runs a trusted, fixed PHP command in a child process.

		self::assertSame( 0, $status, implode( "\n", $output ) );
		self::assertSame( array(), $output );
	}
}
