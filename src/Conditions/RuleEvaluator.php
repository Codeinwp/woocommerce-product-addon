<?php
/**
 * Server-side evaluation of one conditional-logic rule.
 *
 * @package PPOM
 */

namespace PPOM\Conditions;

use PPOM\Support\Helpers;

/**
 * Mirrors the rule operators of js/ppom-conditions-v2.js and js/ppom-conditions.js.
 *
 * A result that differs from the browser's rejects a valid cart, so change the
 * operators here and in those scripts together.
 *
 * @internal
 */
final class RuleEvaluator {

	/**
	 * Operators whose saved comparison data the storefront gets only with an active Pro license.
	 */
	private const LICENSED_OPERATORS = array( 'contains', 'not-contains', 'regex', 'between', 'number-multiplier' );

	/**
	 * Operators the legacy script also refuses without a license.
	 */
	private const LEGACY_LICENSED_OPERATORS = array( 'even-number', 'odd-number' );

	/**
	 * Operators that compare with a saved option, or with the Pro constant.
	 */
	private const COMPARISON_OPERATORS = array( 'is', 'not', 'greater than', 'less than' );

	/**
	 * Whether the legacy script runs on the storefront.
	 *
	 * @var bool
	 */
	private $legacy;

	/**
	 * Whether a Pro license is active.
	 *
	 * @var bool
	 */
	private $licensed;

	/**
	 * @param bool $legacy   Whether the legacy script runs on the storefront.
	 * @param bool $licensed Whether a Pro license is active.
	 */
	public function __construct( bool $legacy, bool $licensed ) {
		$this->legacy   = $legacy;
		$this->licensed = $licensed;
	}

	/**
	 * Whether a saved rule holds the data its operator needs.
	 *
	 * @param mixed $rule Saved rule.
	 *
	 * @return bool
	 */
	public static function is_usable( $rule ): bool {
		if ( ! is_array( $rule ) ) {
			return false;
		}

		$has_option   = ! empty( $rule['element_values'] );
		$has_constant = ! empty( $rule['element_constant'] );

		switch ( self::operator( $rule ) ) {
			case 'any':
			case 'empty':
			case 'even-number':
			case 'odd-number':
			case 'regex':
				return true;
			case 'between':
				return self::has_interval( $rule );
		}

		if ( in_array( self::operator( $rule ), self::LICENSED_OPERATORS, true ) ) {
			return $has_constant;
		}

		return $has_option || ( $has_constant && in_array( self::operator( $rule ), self::COMPARISON_OPERATORS, true ) );
	}

	/**
	 * Whether a rule matches the value of its source field.
	 *
	 * @param array<string, mixed>     $rule       Saved rule.
	 * @param list<string>|string|null $value      Source value; null when nothing is selected.
	 * @param bool                     $on_failure Result when the submitted value makes a regular expression fail.
	 *
	 * @return bool|null Null when the saved settings do not tell what the browser decides.
	 */
	public function matches( array $rule, $value, bool $on_failure ): ?bool {
		$operator = self::operator( $rule );

		if ( ! $this->is_available( $operator ) ) {
			return false;
		}

		if ( 'any' === $operator || 'empty' === $operator ) {
			return ( 'empty' === $operator ) === $this->is_blank( $value );
		}

		if ( ! is_array( $value ) ) {
			return $this->is_constant_withheld( $rule ) ? null : $this->compare( $operator, $value, $rule, $on_failure );
		}

		if ( 'is' === $operator || 'not' === $operator ) {
			return ( 'is' === $operator ) === in_array( $this->rule_text( $rule, 'element_values' ), $value, true );
		}

		return $this->legacy ? $this->matches_any_item( $rule, $value, $on_failure ) : null;
	}

	/**
	 * Text the browser reads from a saved value printed into an HTML attribute.
	 *
	 * @param mixed $value Saved value.
	 *
	 * @return string
	 */
	public static function rendered_text( $value ): string {
		return is_scalar( $value ) ? html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' ) : '';
	}

	/**
	 * @param array<string, mixed> $rule Saved rule.
	 *
	 * @return string
	 */
	private static function operator( array $rule ): string {
		return isset( $rule['operators'] ) && is_string( $rule['operators'] ) ? $rule['operators'] : '';
	}

	/**
	 * @param array<string, mixed> $rule Saved rule.
	 *
	 * @return bool
	 */
	private static function has_interval( array $rule ): bool {
		$interval = $rule['cond-between-interval'] ?? null;

		return is_array( $interval ) && isset( $interval['from'], $interval['to'] );
	}

	/**
	 * Translated comparison text of a rule.
	 *
	 * @param array<string, mixed>                $rule Saved rule.
	 * @param 'element_values'|'element_constant' $key  Rule entry.
	 *
	 * @return string
	 */
	private function rule_text( array $rule, string $key ): string {
		$text = isset( $rule[ $key ] ) && is_scalar( $rule[ $key ] ) ? (string) $rule[ $key ] : '';
		if ( '' === $text ) {
			return '';
		}

		$text = (string) Helpers::wpml_translate( $text, 'PPOM' );

		// The legacy script gets its rules as script data, which keeps entities.
		return $this->legacy ? $text : self::rendered_text( $text );
	}

	/**
	 * @param string $operator Rule operator.
	 *
	 * @return bool
	 */
	private function is_available( string $operator ): bool {
		if ( $this->licensed ) {
			return true;
		}

		return ! in_array( $operator, self::LICENSED_OPERATORS, true )
			&& ! ( $this->legacy && in_array( $operator, self::LEGACY_LICENSED_OPERATORS, true ) );
	}

	/**
	 * Whether the page renders this rule without its comparison value.
	 *
	 * @param array<string, mixed> $rule Saved rule.
	 *
	 * @return bool
	 */
	private function is_constant_withheld( array $rule ): bool {
		return ! $this->legacy
			&& ! $this->licensed
			&& in_array( self::operator( $rule ), self::COMPARISON_OPERATORS, true )
			&& empty( $rule['element_values'] );
	}

	/**
	 * An empty selection counts as filled in js/ppom-conditions-v2.js.
	 *
	 * @param list<string>|string|null $value Source value.
	 *
	 * @return bool
	 */
	private function is_blank( $value ): bool {
		return null === $value || '' === $value || ( $this->legacy && array() === $value );
	}

	/**
	 * @param array<string, mixed> $rule       Saved rule.
	 * @param list<string>         $items      Selected values.
	 * @param bool                 $on_failure Result when a regular expression fails.
	 *
	 * @return bool|null Null when an item PHP cannot compare may decide the result.
	 */
	private function matches_any_item( array $rule, array $items, bool $on_failure ): ?bool {
		$operator = self::operator( $rule );
		$results  = array();

		foreach ( $items as $item ) {
			$results[] = $this->compare( $operator, $item, $rule, $on_failure );
		}

		// One miss settles "does not contain"; one match settles every other operator.
		$deciding = 'not-contains' !== $operator;
		if ( in_array( $deciding, $results, true ) ) {
			return $deciding;
		}

		return in_array( null, $results, true ) ? null : ! $deciding;
	}

	/**
	 * @param string               $operator   Rule operator.
	 * @param string|null          $value      Source value.
	 * @param array<string, mixed> $rule       Saved rule.
	 * @param bool                 $on_failure Result when a regular expression fails.
	 *
	 * @return bool|null Null for a regular expression PHP cannot run.
	 */
	private function compare( string $operator, ?string $value, array $rule, bool $on_failure ): ?bool {
		$constant = $this->rule_text( $rule, 'element_constant' );
		$option   = $this->rule_text( $rule, 'element_values' );
		$expected = '' !== $option ? $option : $constant;

		switch ( $operator ) {
			case 'is':
				return $value === $expected;
			case 'not':
				return $value !== $expected;
			case 'contains':
				return '' !== $constant && false !== strpos( (string) $value, $constant );
			case 'not-contains':
				// js/ppom-conditions-v2.js does not know the saved spelling, so it never matches.
				return $this->legacy && '' !== $constant && false === strpos( (string) $value, $constant );
			case 'regex':
				// JavaScript tests a missing value as this word.
				return $this->matches_pattern( $value ?? 'undefined', $constant, $on_failure );
			default:
				return $this->compare_number( $operator, self::number( $value ), $expected, $rule );
		}
	}

	/**
	 * @param string               $operator Rule operator.
	 * @param float                $number   Source value, NAN when it is not numeric.
	 * @param string               $expected Comparison text.
	 * @param array<string, mixed> $rule     Saved rule.
	 *
	 * @return bool
	 */
	private function compare_number( string $operator, float $number, string $expected, array $rule ): bool {
		if ( $this->legacy && is_nan( $number ) ) {
			return false;
		}

		switch ( $operator ) {
			case 'greater than':
				return $number > self::number( $expected );
			case 'less than':
				return $number < self::number( $expected );
			case 'between':
				return self::is_between( $number, $rule );
			case 'number-multiplier':
				return 0.0 === fmod( $number, self::number( $this->rule_text( $rule, 'element_constant' ) ) );
			case 'even-number':
				return 0.0 === fmod( $number, 2 );
			case 'odd-number':
				return 0.0 !== fmod( $number, 2 );
			default:
				return false;
		}
	}

	/**
	 * @param float                $number Source value.
	 * @param array<string, mixed> $rule   Saved rule.
	 *
	 * @return bool
	 */
	private static function is_between( float $number, array $rule ): bool {
		$interval = is_array( $rule['cond-between-interval'] ?? null ) ? $rule['cond-between-interval'] : array();

		return $number >= self::number( self::rendered_text( $interval['from'] ?? '' ) )
			&& $number <= self::number( self::rendered_text( $interval['to'] ?? '' ) );
	}

	/**
	 * Reads a leading number the way JavaScript's parseFloat() does.
	 *
	 * @param string|null $value Text to read.
	 *
	 * @return float NAN when the text does not start with a number.
	 */
	private static function number( ?string $value ): float {
		return 1 === preg_match( '/^\s*([+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?)/i', (string) $value, $found ) ? (float) $found[1] : NAN;
	}

	/**
	 * Tests a value against a saved JavaScript regular expression.
	 *
	 * @param string $value      Source value.
	 * @param string $saved      Bare pattern, or `/pattern/flags`.
	 * @param bool   $on_failure Result when the submitted value makes the pattern fail.
	 *
	 * @return bool|null Null when PHP cannot run the pattern on any value.
	 */
	private function matches_pattern( string $value, string $saved, bool $on_failure ): ?bool {
		if ( '' === $saved ) {
			return false;
		}

		list( $pattern, $flags ) = $this->pattern_parts( $saved );
		if ( 1 !== preg_match( '/^[gimsu]*$/D', $flags ) ) {
			return null;
		}

		$regex = '~' . str_replace( '~', '\~', $pattern ) . '~uD' . str_replace( array( 'g', 'u' ), '', $flags );
		// Silenced: this only tests whether the saved pattern compiles.
		if ( false === @preg_match( $regex, '' ) ) {
			return null;
		}

		$result = preg_match( $regex, $value );

		return false === $result ? $on_failure : 1 === $result;
	}

	/**
	 * Splits a saved expression the way the active script does.
	 *
	 * @param string $saved Bare pattern, or `/pattern/flags`.
	 *
	 * @return array{string, string} Pattern and flags.
	 */
	private function pattern_parts( string $saved ): array {
		if ( $this->legacy ) {
			return 1 === preg_match( '~^/(.*)/([a-z]*)$~D', $saved, $found ) ? array( $found[1], $found[2] ) : array( $saved, '' );
		}

		$parts = explode( '/', $saved );

		return array( empty( $parts[1] ) ? $saved : $parts[1], $parts[2] ?? '' );
	}
}
