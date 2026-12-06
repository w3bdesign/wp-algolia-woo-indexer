<?php
/**
 * Find classes, and tell which ones are PHPUnit test cases.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Dev;

/**
 * Find classes, and tell which ones are PHPUnit test cases.
 *
 * SonarCloud leaves test cases out of php:S1192. A class counts when it
 * extends PHPUnit's TestCase directly or through other scanned classes.
 */
final class Sonar_Classes {

	/**
	 * Parent of every class seen so far, keyed by class name without namespace.
	 *
	 * @var array<string, string>
	 */
	private $parents = array();

	/**
	 * Remember the parent of every class in a file.
	 *
	 * @param Sonar_Tokens $tokens Tokens of one file.
	 * @return void
	 */
	public function learn( Sonar_Tokens $tokens ) {
		foreach ( $this->find( $tokens ) as $found ) {
			$this->parents[ $found['name'] ] = $found['parent'];
		}
	}

	/**
	 * Token ranges of the bodies of the test cases in a file.
	 *
	 * @param Sonar_Tokens $tokens Tokens of one file.
	 * @return list<array{0: int, 1: int}> First and last token of each body.
	 */
	public function test_case_ranges( Sonar_Tokens $tokens ) {
		$ranges = array();
		foreach ( $this->find( $tokens ) as $found ) {
			if ( $this->is_test_case( $found['name'] ) ) {
				$ranges[] = array( $found['from'], $found['to'] );
			}
		}

		return $ranges;
	}

	/**
	 * Whether a class extends TestCase, directly or through other classes.
	 *
	 * @param string $name Class name without its namespace.
	 * @return bool
	 */
	private function is_test_case( $name ) {
		for ( $steps = 0; $steps < 20 && '' !== $name; $steps++ ) {
			if ( in_array( $name, array( 'TestCase', 'PHPUnit_Framework_TestCase' ), true ) ) {
				return true;
			}
			$name = $this->parents[ $name ] ?? '';
		}

		return false;
	}

	/**
	 * List the classes of a file: name, parent, and the tokens of the body.
	 *
	 * @param Sonar_Tokens $tokens Tokens of one file.
	 * @return list<array{name: string, parent: string, from: int, to: int}>
	 */
	private function find( Sonar_Tokens $tokens ) {
		$classes     = array();
		$token_count = $tokens->count();
		for ( $index = 0; $index < $token_count; $index++ ) {
			if ( $tokens->matches( $index, array( T_CLASS ) ) && $tokens->matches( $index + 1, array( T_STRING ) ) ) {
				$classes[] = $this->read_class( $tokens, $index );
			}
		}

		return $classes;
	}

	/**
	 * Read the name, parent and body of the class declared at a position.
	 *
	 * @param Sonar_Tokens $tokens Tokens of one file.
	 * @param int          $index  Position of the "class" keyword.
	 * @return array{name: string, parent: string, from: int, to: int}
	 */
	private function read_class( Sonar_Tokens $tokens, $index ) {
		$parent      = '';
		$cursor      = $index + 2;
		$token_count = $tokens->count();
		while ( $cursor < $token_count && '{' !== $tokens->text( $cursor ) ) {
			if ( $tokens->matches( $cursor, array( T_EXTENDS ) ) ) {
				$segments = explode( '\\', $tokens->text( $cursor + 1 ) );
				$parent   = (string) end( $segments );
			}
			++$cursor;
		}

		$from  = $cursor;
		$depth = 0;
		do {
			$depth += $tokens->brace_change( $cursor );
			++$cursor;
		} while ( $depth > 0 && $cursor < $token_count );

		return array(
			'name'   => $tokens->text( $index + 1 ),
			'parent' => $parent,
			'from'   => $from,
			'to'     => $cursor - 1,
		);
	}
}
