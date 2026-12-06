<?php
/**
 * Approximates SonarCloud php:S1192, a duplicated string literal.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Dev;

/**
 * Report string literals repeated three or more times in one file.
 *
 * Follows StringLiteralDuplicatedCheck in SonarSource/sonar-php. Like it,
 * this leaves out literals shorter than five characters, array keys,
 * arguments of translation functions, everything inside a PHPUnit test case,
 * and literals that look like an identifier or an HTML fragment.
 */
final class Sonar_Literal_Rule {

	/**
	 * Number of repeats from which a literal is reported (the rule's "threshold").
	 */
	const THRESHOLD = 3;

	/**
	 * Shortest literal that is counted (the rule's "minimal_literal_length").
	 */
	const MIN_LENGTH = 5;

	/**
	 * Functions whose literal arguments are translatable text, not duplication.
	 */
	const TRANSLATION_FUNCTIONS = array( '__', '_e', 't', 'esc_html__', 'esc_html_e', 'esc_attr__', 'esc_attr_e', '_n', '_x', '_nx', '_ex' );

	/**
	 * Tokens before a function name that make it a method call or a declaration.
	 */
	const NOT_A_FUNCTION_CALL = array( T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION );

	/**
	 * Check one file.
	 *
	 * @param Sonar_Tokens                $tokens     Tokens of one file.
	 * @param list<array{0: int, 1: int}> $test_cases Token ranges of the test cases in the file, which are skipped.
	 * @return list<array{0: int, 1: string, 2: string}> Line, rule and message of each finding.
	 */
	public function check( Sonar_Tokens $tokens, array $test_cases ) {
		return $this->report( $this->collect( $tokens, $test_cases ) );
	}

	/**
	 * Collect the lines of every counted literal, by its value.
	 *
	 * @param Sonar_Tokens                $tokens     Tokens of one file.
	 * @param list<array{0: int, 1: int}> $test_cases Token ranges to skip.
	 * @return array<string, list<int>>
	 */
	private function collect( Sonar_Tokens $tokens, array $test_cases ) {
		$seen        = array();
		$token_count = $tokens->count();
		for ( $index = 0; $index < $token_count; $index++ ) {
			if ( $this->counts( $tokens, $index, $test_cases ) ) {
				$text                      = $tokens->text( $index );
				$value                     = str_replace( '\\' . $text[0], $text[0], substr( $text, 1, -1 ) );
				$seen[ (string) $value ][] = $tokens->line( $index );
			}
		}

		return $seen;
	}

	/**
	 * Report the literals that are repeated too often.
	 *
	 * @param array<string, list<int>> $seen Lines of every counted literal, by its value.
	 * @return list<array{0: int, 1: string, 2: string}>
	 */
	private function report( array $seen ) {
		$findings = array();
		$allowed  = $this->allowed_pattern();
		foreach ( $seen as $value => $lines ) {
			$value = (string) $value;
			if ( count( $lines ) >= self::THRESHOLD && strlen( $value ) >= self::MIN_LENGTH && 1 !== preg_match( $allowed, $value ) ) {
				$findings[] = array( $lines[0], 'S1192', sprintf( 'Define a constant instead of duplicating the literal "%s" %d times.', $value, count( $lines ) ) );
			}
		}

		return $findings;
	}

	/**
	 * Whether the token is a string literal the rule counts.
	 *
	 * @param Sonar_Tokens                $tokens     Tokens of one file.
	 * @param int                         $index      Position.
	 * @param list<array{0: int, 1: int}> $test_cases Token ranges to skip.
	 * @return bool
	 */
	private function counts( Sonar_Tokens $tokens, $index, array $test_cases ) {
		if ( ! $tokens->matches( $index, array( T_CONSTANT_ENCAPSED_STRING ) ) ) {
			return false;
		}
		foreach ( $test_cases as $range ) {
			if ( $index > $range[0] && $index < $range[1] ) {
				return false;
			}
		}

		return ! $this->is_array_key( $tokens, $index ) && ! $this->is_translation_argument( $tokens, $index );
	}

	/**
	 * Whether a literal is an array key: 'key' => value, or $array['key'].
	 *
	 * @param Sonar_Tokens $tokens Tokens of one file.
	 * @param int          $index  Position of the literal.
	 * @return bool
	 */
	private function is_array_key( Sonar_Tokens $tokens, $index ) {
		if ( $tokens->matches( $index + 1, array( T_DOUBLE_ARROW ) ) ) {
			return true;
		}

		return '[' === $tokens->text( $index - 1 ) && ']' === $tokens->text( $index + 1 )
			&& $tokens->matches( $index - 2, array( T_VARIABLE, T_STRING, ']', ')', '}' ) );
	}

	/**
	 * Whether a literal is, by itself, an argument of a translation function.
	 *
	 * @param Sonar_Tokens $tokens Tokens of one file.
	 * @param int          $index  Position of the literal.
	 * @return bool
	 */
	private function is_translation_argument( Sonar_Tokens $tokens, $index ) {
		if ( ! $tokens->matches( $index - 1, array( '(', ',' ) ) || ! $tokens->matches( $index + 1, array( ',', ')' ) ) ) {
			return false;
		}

		$open = $this->opening_parenthesis( $tokens, $index );

		return $open > 0
			&& $tokens->matches( $open - 1, array( T_STRING ) )
			&& in_array( strtolower( $tokens->text( $open - 1 ) ), self::TRANSLATION_FUNCTIONS, true )
			&& ! $tokens->matches( $open - 2, self::NOT_A_FUNCTION_CALL );
	}

	/**
	 * Find the "(" of the call an argument belongs to.
	 *
	 * @param Sonar_Tokens $tokens Tokens of one file.
	 * @param int          $index  Position of the argument.
	 * @return int The position, or -1 when the argument is not inside parentheses.
	 */
	private function opening_parenthesis( Sonar_Tokens $tokens, $index ) {
		$depth = 0;
		for ( $cursor = $index - 1; $cursor >= 0; $cursor-- ) {
			$text   = $tokens->text( $cursor );
			$depth += (int) in_array( $text, array( ')', ']' ), true ) - (int) in_array( $text, array( '(', '[' ), true );
			if ( $depth < 0 ) {
				return '(' === $text ? $cursor : -1;
			}
		}

		return -1;
	}

	/**
	 * The literals SonarCloud allows to repeat, as one pattern.
	 *
	 * A port of ALLOWED_DUPLICATED_LITERALS in sonar-php: text that looks like
	 * an identifier, such as a text domain or an option name, and HTML
	 * fragments.
	 *
	 * @return string A PCRE pattern.
	 */
	private function allowed_pattern() {
		$identifier = '[a-zA-Z][a-zA-Z0-9\-_:.]*+';
		$spacing    = '\s*+';
		$text       = '[^<>]*+';
		$unquoted   = '[a-zA-Z0-9\-_:.\/]++';
		$quoted     = '"(?:\\\\.|[^"])*+"|\'(?:\\\\.|[^\'])*+\'';
		$open_quote = '"(?:\\\\.|[^"])*+|\'(?:\\\\.|[^\'])*+';

		$attribute       = $identifier . $spacing . '(?:=' . $spacing . '(?:' . $quoted . '|' . $unquoted . '))?';
		$attribute_start = $spacing . '(?:=' . $spacing . '(?:' . $open_quote . '|' . $unquoted . ')?)?';
		$attributes      = '(?:' . $attribute . $spacing . ')*';
		$tag             = '<\/?' . $spacing . $identifier . $spacing . $attributes . '\/?+>';
		$tag_start       = $spacing . '<\/?+' . $spacing . '(?:' . $identifier . $spacing . $attributes . '(?:' . $attribute_start . ')?)?';
		$tag_end         = '["\']?+' . $spacing . $attributes . '\/?+>';

		$allowed = array(
			'(?:' . $tag_end . ')?(?:' . $text . $tag . ')+' . $text . '(?:' . $tag_start . ')?',
			$text . $tag_start,
			$tag_end . $text,
			$tag_end . $text . $tag_start,
			'[a-zA-Z_][.:,|\-\w]+',
		);

		return '/\A(?:' . implode( '|', $allowed ) . ')\z/';
	}
}
