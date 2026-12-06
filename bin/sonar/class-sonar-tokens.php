<?php
/**
 * The tokens of one PHP file, without whitespace and comments.
 *
 * @package algolia-woo-indexer
 */

namespace Algowoo\Dev;

/**
 * The tokens of one PHP file, without whitespace and comments.
 *
 * Each token is an array with its id (null for single characters such as
 * "{"), its text and its line.
 */
final class Sonar_Tokens {

	/**
	 * Tokens that carry no code.
	 */
	const IGNORED = array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT );

	/**
	 * The tokens, in file order.
	 *
	 * @var list<array{id: int|null, text: string, line: int}>
	 */
	private $tokens = array();

	/**
	 * Tokenise PHP code.
	 *
	 * @param string $code PHP code.
	 */
	public function __construct( $code ) {
		$line = 1;
		foreach ( token_get_all( $code ) as $raw ) {
			$token = is_array( $raw )
				? array(
					'id'   => $raw[0],
					'text' => $raw[1],
					'line' => $raw[2],
				)
				: array(
					'id'   => null,
					'text' => $raw,
					'line' => $line,
				);
			$line  = $token['line'] + substr_count( $token['text'], "\n" );
			if ( ! in_array( $token['id'], self::IGNORED, true ) ) {
				$this->tokens[] = $token;
			}
		}
	}

	/**
	 * Number of tokens.
	 *
	 * @return int
	 */
	public function count() {
		return count( $this->tokens );
	}

	/**
	 * Text of a token, or '' past either end of the file.
	 *
	 * @param int $index Position.
	 * @return string
	 */
	public function text( $index ) {
		return $this->tokens[ $index ]['text'] ?? '';
	}

	/**
	 * Line of a token, or 0 past either end of the file.
	 *
	 * @param int $index Position.
	 * @return int
	 */
	public function line( $index ) {
		return $this->tokens[ $index ]['line'] ?? 0;
	}

	/**
	 * Whether a token is one of the given token ids or characters.
	 *
	 * @param int                    $index Position.
	 * @param array<int, int|string> $kinds Token ids, such as T_RETURN, or characters, such as "{".
	 * @return bool
	 */
	public function matches( $index, array $kinds ) {
		if ( ! isset( $this->tokens[ $index ] ) ) {
			return false;
		}

		$token = $this->tokens[ $index ];

		return in_array( null === $token['id'] ? $token['text'] : $token['id'], $kinds, true );
	}

	/**
	 * How much a token changes the nesting of curly braces.
	 *
	 * "${" and "{$" inside strings open a brace that a plain "}" closes.
	 *
	 * @param int $index Position.
	 * @return int 1, -1 or 0.
	 */
	public function brace_change( $index ) {
		if ( $this->matches( $index, array( '{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ) ) ) {
			return 1;
		}

		return '}' === $this->text( $index ) ? -1 : 0;
	}

	/**
	 * How much a token changes the nesting of parentheses.
	 *
	 * @param int $index Position.
	 * @return int 1, -1 or 0.
	 */
	public function paren_change( $index ) {
		$text = $this->text( $index );

		return (int) ( '(' === $text ) - (int) ( ')' === $text );
	}
}
