<?php
/**
 * Run the local SonarCloud rules over files and folders.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Dev;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Run the local SonarCloud rules over files and folders and print the findings.
 */
final class Sonar_Check {

	/**
	 * Class index shared by every file, so test cases are found across files.
	 *
	 * @var Sonar_Classes
	 */
	private $classes;

	/**
	 * Create the check.
	 */
	public function __construct() {
		$this->classes = new Sonar_Classes();
	}

	/**
	 * Check every PHP file in the given files and folders.
	 *
	 * @param string[] $paths Files and folders.
	 * @return int Exit status: 0 without findings, 1 with findings.
	 */
	public function run( array $paths ) {
		$files = array();
		foreach ( $this->files( $paths ) as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Command-line tool, WordPress is not loaded.
			$files[ $file ] = new Sonar_Tokens( (string) file_get_contents( $file ) );
			$this->classes->learn( $files[ $file ] );
		}

		$lines = array();
		foreach ( $files as $file => $tokens ) {
			foreach ( $this->findings( $tokens ) as $finding ) {
				$lines[] = sprintf( '%s:%d  php:%s  %s', $file, $finding[0], $finding[1], $finding[2] );
			}
		}
		$lines[] = array() === $lines ? 'sonar-check: no findings' : sprintf( 'sonar-check: %d findings', count( $lines ) );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Command-line output, WordPress is not loaded.
		fwrite( STDOUT, implode( "\n", $lines ) . "\n" );

		return 1 === count( $lines ) ? 0 : 1;
	}

	/**
	 * All findings of one file, in line order.
	 *
	 * @param Sonar_Tokens $tokens Tokens of one file.
	 * @return list<array{0: int, 1: string, 2: string}>
	 */
	private function findings( Sonar_Tokens $tokens ) {
		$findings = array_merge(
			( new Sonar_Return_Rule() )->check( $tokens ),
			( new Sonar_Literal_Rule() )->check( $tokens, $this->classes->test_case_ranges( $tokens ) ),
			( new Sonar_Object_Rule() )->check( $tokens ),
			( new Sonar_Loop_Rule() )->check( $tokens )
		);
		sort( $findings );

		return $findings;
	}

	/**
	 * List the PHP files in the given files and folders, skipping vendor/.
	 *
	 * @param string[] $paths Files and folders.
	 * @return list<string>
	 */
	private function files( array $paths ) {
		$files = array();
		foreach ( $paths as $path ) {
			if ( is_file( $path ) ) {
				$files[] = $path;
				continue;
			}
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
				if ( 'php' === $file->getExtension() && ! str_contains( $file->getPathname(), '/vendor/' ) ) {
					$files[] = $file->getPathname();
				}
			}
		}
		sort( $files );

		return $files;
	}
}
