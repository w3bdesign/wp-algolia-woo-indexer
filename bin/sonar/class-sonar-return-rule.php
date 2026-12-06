<?php
/**
 * Approximates SonarCloud php:S1142, too many return statements.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Dev;

/**
 * Report functions, methods and closures with more than three return statements.
 *
 * Follows TooManyReturnCheck in SonarSource/sonar-php: each closure is
 * counted by itself, not as part of the function around it.
 */
final class Sonar_Return_Rule {

	/**
	 * Most return statements allowed in one function (the rule's "max").
	 */
	const MAX_RETURNS = 3;

	/**
	 * Open function bodies, innermost last.
	 *
	 * @var list<array{name: string, line: int, depth: int, returns: int}>
	 */
	private $scopes = array();

	/**
	 * Check one file.
	 *
	 * @param Sonar_Tokens $tokens Tokens of one file.
	 * @return list<array{0: int, 1: string, 2: string}> Line, rule and message of each finding.
	 */
	public function check( Sonar_Tokens $tokens ) {
		$this->scopes = array();
		$findings     = array();
		$depth        = 0;

		$token_count = $tokens->count();
		$index       = 0;
		while ( $index < $token_count ) {
			if ( $tokens->matches( $index, array( T_FUNCTION, T_FN ) ) ) {
				// Skip the declaration; the "{" of the body is already counted.
				$index = $this->open_scope( $tokens, $index, $depth ) + 1;
				continue;
			}
			if ( $tokens->matches( $index, array( T_RETURN ) ) && array() !== $this->scopes ) {
				++$this->scopes[ array_key_last( $this->scopes ) ]['returns'];
			}

			$depth += $tokens->brace_change( $index );
			$scope  = end( $this->scopes );
			if ( '}' === $tokens->text( $index ) && false !== $scope && $scope['depth'] === $depth ) {
				array_pop( $this->scopes );
				$findings = array_merge( $findings, $this->judge( $scope ) );
			}
			++$index;
		}

		return $findings;
	}

	/**
	 * Start counting a function, method or closure whose body opens after its parameters.
	 *
	 * Arrow functions and abstract methods have no braced body and are skipped.
	 *
	 * @param Sonar_Tokens $tokens Tokens of one file.
	 * @param int          $index  Position of "function".
	 * @param int          $depth  Brace depth before the body.
	 * @return int Position to continue from: the "{" that opens the body, or the token that ends the declaration.
	 */
	private function open_scope( Sonar_Tokens $tokens, $index, &$depth ) {
		$name_at = $tokens->matches( $index + 1, array( '&' ) ) ? $index + 2 : $index + 1;
		$name    = $tokens->matches( $name_at, array( T_STRING ) ) ? $tokens->text( $name_at ) . '()' : 'closure';
		$parens  = 0;

		$token_count = $tokens->count();
		for ( $cursor = $index + 1; $cursor < $token_count; $cursor++ ) {
			$parens += $tokens->paren_change( $cursor );
			if ( 0 === $parens && $tokens->matches( $cursor, array( ';', T_DOUBLE_ARROW ) ) ) {
				return $cursor;
			}
			if ( 0 === $parens && '{' === $tokens->text( $cursor ) ) {
				$this->scopes[] = array(
					'name'    => $name,
					'line'    => $tokens->line( $index ),
					'depth'   => $depth,
					'returns' => 0,
				);
				++$depth;

				return $cursor;
			}
		}

		return $cursor;
	}

	/**
	 * Report a finished function when it has too many returns.
	 *
	 * @param array{name: string, line: int, depth: int, returns: int} $scope The function.
	 * @return list<array{0: int, 1: string, 2: string}>
	 */
	private function judge( array $scope ) {
		if ( $scope['returns'] <= self::MAX_RETURNS ) {
			return array();
		}

		return array( array( $scope['line'], 'S1142', sprintf( '%s has %d returns, which is more than the %d allowed.', $scope['name'], $scope['returns'], self::MAX_RETURNS ) ) );
	}
}
