<?php
/**
 * Approximates SonarCloud php:S127, a for loop counter changed in the body.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Dev;

/**
 * Report a for loop whose body assigns, increments or decrements a counter.
 *
 * Follows ForLoopCounterChangedCheck in SonarSource/sonar-php: the counters
 * are the variables in the loop's update clause, the part after the second
 * ";" in the parentheses.
 */
final class Sonar_Loop_Rule {

	/**
	 * Tokens that change the variable before them.
	 */
	const CHANGES_BEFORE = array( '=', T_INC, T_DEC, T_PLUS_EQUAL, T_MINUS_EQUAL, T_MUL_EQUAL, T_DIV_EQUAL, T_CONCAT_EQUAL, T_MOD_EQUAL, T_AND_EQUAL, T_OR_EQUAL, T_XOR_EQUAL, T_SL_EQUAL, T_SR_EQUAL, T_POW_EQUAL, T_COALESCE_EQUAL );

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
			if ( ! $tokens->matches( $index, array( T_FOR ) ) ) {
				continue;
			}

			list( $counters, $body_start ) = $this->counters( $tokens, $index + 1 );
			foreach ( $this->changes( $tokens, $body_start, $counters ) as $change ) {
				$findings[] = array( $tokens->line( $change ), 'S127', sprintf( 'Refactor the code to avoid updating the loop counter "%s" within the loop body.', $tokens->text( $change ) ) );
			}
		}

		return $findings;
	}

	/**
	 * Read the variables of the update clause.
	 *
	 * @param Sonar_Tokens $tokens Tokens of one file.
	 * @param int          $open   Position of the "(" after "for".
	 * @return array{0: list<string>, 1: int} The counters, and the position after the ")".
	 */
	private function counters( Sonar_Tokens $tokens, $open ) {
		$counters    = array();
		$parens      = 0;
		$clause      = 0;
		$token_count = $tokens->count();
		for ( $cursor = $open; $cursor < $token_count; $cursor++ ) {
			$parens += $tokens->paren_change( $cursor );
			if ( 0 === $parens ) {
				break;
			}
			$clause += (int) ( 1 === $parens && ';' === $tokens->text( $cursor ) );
			if ( 2 === $clause && $tokens->matches( $cursor, array( T_VARIABLE ) ) ) {
				$counters[] = $tokens->text( $cursor );
			}
		}

		return array( $counters, $cursor + 1 );
	}

	/**
	 * Find the places in the loop body that change a counter.
	 *
	 * @param Sonar_Tokens $tokens   Tokens of one file.
	 * @param int          $start    Position of the first token of the body.
	 * @param string[]     $counters Counter variables, such as "$index".
	 * @return list<int> Positions of the changed variables.
	 */
	private function changes( Sonar_Tokens $tokens, $start, array $counters ) {
		$changes = array();
		$end     = $this->body_end( $tokens, $start );
		for ( $cursor = $start; $cursor <= $end; $cursor++ ) {
			if ( $this->is_change( $tokens, $cursor, $counters ) ) {
				$changes[] = $cursor;
			}
		}

		return $changes;
	}

	/**
	 * Find the last token of the loop body: a braced block, or one statement up to its ";".
	 *
	 * @param Sonar_Tokens $tokens Tokens of one file.
	 * @param int          $start  Position of the first token of the body.
	 * @return int
	 */
	private function body_end( Sonar_Tokens $tokens, $start ) {
		$depth       = 0;
		$token_count = $tokens->count();
		for ( $cursor = $start; $cursor < $token_count; $cursor++ ) {
			$depth += $tokens->brace_change( $cursor );
			if ( 0 === $depth && $tokens->matches( $cursor, array( ';', '}' ) ) ) {
				break;
			}
		}

		return $cursor;
	}

	/**
	 * Whether the token is a counter that is assigned, incremented or decremented.
	 *
	 * @param Sonar_Tokens $tokens   Tokens of one file.
	 * @param int          $cursor   Position.
	 * @param string[]     $counters Counter variables.
	 * @return bool
	 */
	private function is_change( Sonar_Tokens $tokens, $cursor, array $counters ) {
		return $tokens->matches( $cursor, array( T_VARIABLE ) )
			&& in_array( $tokens->text( $cursor ), $counters, true )
			&& ( $tokens->matches( $cursor + 1, self::CHANGES_BEFORE ) || $tokens->matches( $cursor - 1, array( T_INC, T_DEC ) ) );
	}
}
