<?php
/**
 * Formula metrics a store owner writes in the report editor (Pro), such as "a / b * 100" with a = profit
 * and b = ad spend. The same rules as the browser's catalogue/formula.ts: numbers, single-letter input
 * names, + - * / and brackets. Parsed here, never passed to eval. A missing input or a division by zero
 * gives null, which widgets show as no value.
 *
 * @package Alpha Insights
 * @since   6.0.0
 */
defined( 'ABSPATH' ) || exit;

class WPDAI_Formula {

	/** @var array Tokens being read. */
	private $tokens = array();

	/** @var int Next token. */
	private $at = 0;

	/** @var array Input values by name. */
	private $values = array();

	/**
	 * Evaluate an expression.
	 *
	 * @param string $expression Expression.
	 * @param array  $values     name => number|null.
	 * @return float|null
	 */
	public static function evaluate( $expression, array $values ) {
		$parser = new self();
		try {
			$parser->tokens = self::tokenize( (string) $expression );
			$parser->values = $values;
			if ( ! $parser->tokens ) {
				return null;
			}
			$result = $parser->sum();
			if ( $parser->at !== count( $parser->tokens ) ) {
				return null;
			}
			return null === $result || is_nan( $result ) || is_infinite( $result ) ? null : $result;
		} catch ( Exception $e ) {
			return null;
		}
	}

	/**
	 * Whether an expression can be read, and uses only these names.
	 *
	 * @param string $expression Expression.
	 * @param array  $names      Allowed names.
	 * @return bool
	 */
	public static function is_valid( $expression, array $names ) {
		try {
			$tokens = self::tokenize( (string) $expression );
		} catch ( Exception $e ) {
			return false;
		}
		foreach ( $tokens as $token ) {
			if ( 'name' === $token[0] && ! in_array( $token[1], $names, true ) ) {
				return false;
			}
		}
		$values = array_fill_keys( $names, 1.0 );
		$parser = new self();
		$parser->tokens = $tokens;
		$parser->values = $values;
		try {
			$parser->sum();
		} catch ( Exception $e ) {
			return false;
		}
		return $tokens && $parser->at === count( $tokens );
	}

	/**
	 * @param string $expression Expression.
	 * @return array Tokens: array( type, value ).
	 * @throws Exception On a character that cannot be used.
	 */
	private static function tokenize( $expression ) {
		$tokens = array();
		$length = strlen( $expression );
		$i      = 0;
		while ( $i < $length ) {
			$ch = $expression[ $i ];
			if ( ctype_space( $ch ) ) {
				$i++;
			} elseif ( ctype_digit( $ch ) || '.' === $ch ) {
				$j = $i;
				while ( $j < $length && ( ctype_digit( $expression[ $j ] ) || '.' === $expression[ $j ] ) ) {
					$j++;
				}
				$number = substr( $expression, $i, $j - $i );
				if ( ! is_numeric( $number ) ) {
					throw new Exception( 'number' );
				}
				$tokens[] = array( 'number', (float) $number );
				$i        = $j;
			} elseif ( ctype_alpha( $ch ) || '_' === $ch ) {
				$j = $i;
				while ( $j < $length && ( ctype_alnum( $expression[ $j ] ) || '_' === $expression[ $j ] ) ) {
					$j++;
				}
				$tokens[] = array( 'name', substr( $expression, $i, $j - $i ) );
				$i        = $j;
			} elseif ( false !== strpos( '+-*/()', $ch ) ) {
				$tokens[] = array( 'op', $ch );
				$i++;
			} else {
				throw new Exception( 'character' );
			}
		}
		return $tokens;
	}

	/** @return array|null The next token. */
	private function peek() {
		return isset( $this->tokens[ $this->at ] ) ? $this->tokens[ $this->at ] : null;
	}

	/**
	 * sum := product (('+'|'-') product)*
	 *
	 * @return float|null
	 */
	private function sum() {
		$left = $this->product();
		while ( ( $t = $this->peek() ) && 'op' === $t[0] && ( '+' === $t[1] || '-' === $t[1] ) ) {
			$this->at++;
			$right = $this->product();
			$left  = null === $left || null === $right ? null : ( '+' === $t[1] ? $left + $right : $left - $right );
		}
		return $left;
	}

	/**
	 * product := unary (('*'|'/') unary)*
	 *
	 * @return float|null
	 */
	private function product() {
		$left = $this->unary();
		while ( ( $t = $this->peek() ) && 'op' === $t[0] && ( '*' === $t[1] || '/' === $t[1] ) ) {
			$this->at++;
			$right = $this->unary();
			if ( null === $left || null === $right ) {
				$left = null;
			} elseif ( '*' === $t[1] ) {
				$left = $left * $right;
			} else {
				$left = 0.0 === (float) $right ? null : $left / $right;
			}
		}
		return $left;
	}

	/**
	 * unary := '-' unary | atom
	 *
	 * @return float|null
	 * @throws Exception On a bad expression.
	 */
	private function unary() {
		$t = $this->peek();
		if ( $t && 'op' === $t[0] && '-' === $t[1] ) {
			$this->at++;
			$value = $this->unary();
			return null === $value ? null : -$value;
		}
		return $this->atom();
	}

	/**
	 * atom := number | name | '(' sum ')'
	 *
	 * @return float|null
	 * @throws Exception On a bad expression.
	 */
	private function atom() {
		$t = $this->peek();
		if ( ! $t ) {
			throw new Exception( 'end' );
		}
		$this->at++;
		if ( 'number' === $t[0] ) {
			return $t[1];
		}
		if ( 'name' === $t[0] ) {
			if ( ! array_key_exists( $t[1], $this->values ) ) {
				throw new Exception( 'name' );
			}
			return is_numeric( $this->values[ $t[1] ] ) ? (float) $this->values[ $t[1] ] : null;
		}
		if ( '(' === $t[1] ) {
			$value = $this->sum();
			$close = $this->peek();
			if ( ! $close || ')' !== $close[1] ) {
				throw new Exception( 'bracket' );
			}
			$this->at++;
			return $value;
		}
		throw new Exception( 'token' );
	}
}
