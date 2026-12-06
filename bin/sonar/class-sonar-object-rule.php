<?php
/**
 * Approximates SonarCloud php:S1848, a useless object instantiation.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Dev;

/**
 * Report "new Something( ... );" statements whose object is thrown away.
 *
 * Follows UselessObjectCreationCheck in SonarSource/sonar-php. Wrapping the
 * expression, as in "( new Something() )->method();", uses the object. The
 * only statement of a try block is accepted, because it tests that the
 * constructor throws.
 */
final class Sonar_Object_Rule {

	/**
	 * Tokens that can end the statement before a "new".
	 */
	const STATEMENT_STARTS = array( ';', '{', '}', T_OPEN_TAG );

	/**
	 * Tokens a class name can be made of.
	 */
	const NAME_PARTS = array( T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STATIC );

	/**
	 * Check one file.
	 *
	 * @param Sonar_Tokens $tokens Tokens of one file.
	 * @return list<array{0: int, 1: string, 2: string}> Line, rule and message of each finding.
	 */
	public function check( Sonar_Tokens $tokens ) {
		$findings    = array();
		$token_count = $tokens->count();
		for ( $index = 0; $index < $token_count; $index++ ) {
			if ( ! $this->starts_statement( $tokens, $index ) ) {
				continue;
			}

			$end = $this->expression_end( $tokens, $index );
			if ( ';' === $tokens->text( $end ) && ! $this->is_only_statement_of_try( $tokens, $index, $end ) ) {
				$findings[] = array( $tokens->line( $index ), 'S1848', sprintf( 'Either remove this useless object instantiation of class "%s" or use it.', $tokens->text( $index + 1 ) ) );
			}
		}

		return $findings;
	}

	/**
	 * Whether the token is a "new" that starts a statement.
	 *
	 * @param Sonar_Tokens $tokens Tokens of one file.
	 * @param int          $index  Position.
	 * @return bool
	 */
	private function starts_statement( Sonar_Tokens $tokens, $index ) {
		return $tokens->matches( $index, array( T_NEW ) ) && ( 0 === $index || $tokens->matches( $index - 1, self::STATEMENT_STARTS ) );
	}

	/**
	 * Find the first token after the class name and its arguments.
	 *
	 * @param Sonar_Tokens $tokens Tokens of one file.
	 * @param int          $index  Position of "new".
	 * @return int
	 */
	private function expression_end( Sonar_Tokens $tokens, $index ) {
		$parens      = 0;
		$token_count = $tokens->count();
		for ( $cursor = $index + 1; $cursor < $token_count; $cursor++ ) {
			$parens += $tokens->paren_change( $cursor );
			if ( 0 === $parens && ')' !== $tokens->text( $cursor ) && ! $tokens->matches( $cursor, self::NAME_PARTS ) ) {
				return $cursor;
			}
		}

		return $cursor;
	}

	/**
	 * Whether the statement is the only one in a try block.
	 *
	 * @param Sonar_Tokens $tokens Tokens of one file.
	 * @param int          $start  Position of "new".
	 * @param int          $end    Position of the ";" that ends the statement.
	 * @return bool
	 */
	private function is_only_statement_of_try( Sonar_Tokens $tokens, $start, $end ) {
		return '{' === $tokens->text( $start - 1 ) && $tokens->matches( $start - 2, array( T_TRY ) ) && '}' === $tokens->text( $end + 1 );
	}
}
