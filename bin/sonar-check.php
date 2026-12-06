<?php
/**
 * Check the SonarCloud rules that have fired on this project, before a push.
 *
 * SonarCloud only analyses code after it is pushed. This checks the working
 * tree for the same kinds of finding:
 *
 * - php:S1142, a function with more than three return statements
 * - php:S1192, a string literal repeated three or more times in one file
 * - php:S1848, an object that is created and then not used
 * - php:S127, a for loop counter that the loop body changes
 *
 * The rules follow their implementations in SonarSource/sonar-php, including
 * the exceptions. This only knows these four rules and works on tokens, not
 * a syntax tree, so SonarCloud can still report something it accepts.
 *
 * Usage: php bin/sonar-check.php <file or folder>...
 *
 * @package algolia-woo-indexer
 */

if ( 'cli' !== PHP_SAPI ) {
	return;
}

require_once __DIR__ . '/sonar/class-sonar-tokens.php';
require_once __DIR__ . '/sonar/class-sonar-classes.php';
require_once __DIR__ . '/sonar/class-sonar-return-rule.php';
require_once __DIR__ . '/sonar/class-sonar-literal-rule.php';
require_once __DIR__ . '/sonar/class-sonar-object-rule.php';
require_once __DIR__ . '/sonar/class-sonar-loop-rule.php';
require_once __DIR__ . '/sonar/class-sonar-check.php';

$algowoo_sonar_paths = array_slice( $argv, 1 );
if ( array() === $algowoo_sonar_paths ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Command-line output, WordPress is not loaded.
	fwrite( STDERR, "Usage: php bin/sonar-check.php <file or folder>...\n" );
	exit( 2 );
}

exit( (int) ( new Algowoo\Dev\Sonar_Check() )->run( $algowoo_sonar_paths ) );
