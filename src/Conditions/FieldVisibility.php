<?php
/**
 * Server-side check of the fields a browser reports as conditionally hidden.
 *
 * @package PPOM
 */

namespace PPOM\Conditions;

use PPOM\Support\Helpers;
use PPOM\WooCommerce\Cart\CartHandler;
use PPOM_Meta;

/**
 * Removes hidden-field claims that the saved conditions contradict.
 *
 * Sources are read from the submitted fields only: the browser clears a field it
 * hides, so the submitted value is the one its conditions were decided on.
 *
 * @internal
 *
 * @see RuleEvaluator
 */
final class FieldVisibility {

	/**
	 * Separates a repeated field's data name from its repeat number.
	 */
	private const CLONE_MARKER = '__clone_';

	/**
	 * Separates a shared data name from the position of one of its price matrices.
	 *
	 * Data names are sanitized keys, so they never contain it.
	 */
	private const MATRIX_MARKER = '#';

	/**
	 * Source types that submit the value their conditions compare.
	 */
	private const VALUE_TYPES = array( 'select', 'radio', 'switcher', 'text', 'email', 'number', 'date', 'checkbox' );

	/**
	 * Source types whose conditions compare the label of the selected image.
	 */
	private const IMAGE_TYPES = array( 'image', 'imageselect', 'conditional_meta' );

	/**
	 * Types without an input, which may share the data name of an input.
	 *
	 * @see PPOM_Meta::has_unique_datanames()
	 */
	private const LAYOUT_TYPES = array( 'collapse', 'section', 'divider' );

	/**
	 * Applies of the price rows that select a price matrix.
	 */
	public const MATRIX_APPLIES = array( 'matrix', 'matrix_discount' );

	/**
	 * Saved definition of the field that each data name submits.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private $fields = array();

	/**
	 * Every saved definition that uses each data name, in form order.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private $definitions = array();

	/**
	 * Submitted `ppom[fields]`.
	 *
	 * @var array<array-key, mixed>
	 */
	private $submitted;

	/**
	 * Product being added.
	 *
	 * @var int
	 */
	private $product_id;

	/**
	 * Selected variation, or 0.
	 *
	 * @var int
	 */
	private $variation_id;

	/**
	 * Whether the legacy conditions script runs on the storefront.
	 *
	 * @var bool
	 */
	private $legacy;

	/**
	 * Rule evaluator for the active script.
	 *
	 * @var RuleEvaluator
	 */
	private $evaluator;

	/**
	 * @param array<array-key, mixed> $fields       Saved field definitions.
	 * @param array<array-key, mixed> $submitted    Submitted `ppom[fields]`, slashed.
	 * @param int                     $product_id   Product being added.
	 * @param int                     $variation_id Selected variation, or 0.
	 */
	private function __construct( array $fields, array $submitted, int $product_id, int $variation_id ) {
		$this->submitted    = $submitted;
		$this->product_id   = $product_id;
		$this->variation_id = $variation_id;

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) || empty( $field['data_name'] ) ) {
				continue;
			}

			$data_name = sanitize_key( $field['data_name'] );

			$this->definitions[ $data_name ][] = $field;
			if ( ! isset( $this->fields[ $data_name ] ) || $this->name_priority( $field ) >= $this->name_priority( $this->fields[ $data_name ] ) ) {
				$this->fields[ $data_name ] = $field;
			}
		}

		$this->legacy       = 'new' !== Helpers::get_conditions_mode();
		$this->evaluator    = new RuleEvaluator( $this->legacy, Helpers::pro_is_valid_license() );
	}

	/**
	 * Limits a payload's hidden list to fields the saved conditions can hide.
	 *
	 * A price matrix that shares its data name gets an entry of its own, which
	 * `shown_matrices()` reads.
	 *
	 * @param array<string, mixed> $ppom         PPOM payload, slashed as WordPress provides it.
	 * @param int                  $product_id   Product the payload belongs to.
	 * @param int                  $variation_id Selected variation, or 0.
	 *
	 * @return array<string, mixed>
	 */
	public static function verify_payload( array $ppom, int $product_id, int $variation_id ): array {
		if ( empty( $ppom['conditionally_hidden'] ) || ! is_string( $ppom['conditionally_hidden'] ) ) {
			return $ppom;
		}

		$meta       = new PPOM_Meta( $product_id );
		$submitted  = isset( $ppom['fields'] ) && is_array( $ppom['fields'] ) ? $ppom['fields'] : array();
		$visibility = new self( (array) $meta->fields, $submitted, $product_id, $variation_id );

		$verified = array();
		foreach ( explode( ',', $ppom['conditionally_hidden'] ) as $claim ) {
			$verified = array_merge( $verified, $visibility->verified_entries( explode( self::MATRIX_MARKER, $claim, 2 )[0] ) );
		}

		$ppom['conditionally_hidden'] = implode( ',', array_unique( $verified ) );

		return $ppom;
	}

	/**
	 * Price matrices a verified payload leaves visible.
	 *
	 * @param array<array-key, array<string, mixed>> $matrices   Saved price matrices of the product, in form order.
	 * @param array<string, mixed>                   $ppom       Verified PPOM payload.
	 * @param int                                    $product_id Product the payload belongs to.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function shown_matrices( array $matrices, array $ppom, int $product_id ): array {
		$shown     = array();
		$positions = array();

		foreach ( $matrices as $matrix ) {
			$data_name = (string) ( $matrix['data_name'] ?? '' );
			$key       = sanitize_key( $data_name );
			$position  = $positions[ $key ] ?? 0;

			$positions[ $key ] = $position + 1;

			if ( Helpers::is_field_hidden_in_payload( $key . self::MATRIX_MARKER . $position, $ppom ) ) {
				continue;
			}

			// The plain entry of a shared name is about the field that submits it.
			if ( ! Helpers::is_field_hidden_in_payload( $data_name, $ppom ) || self::is_shared_name( $key, $product_id ) ) {
				$shown[] = $matrix;
			}
		}

		return $shown;
	}

	/**
	 * Whether a verified payload hides every price matrix with a data name.
	 *
	 * @param string               $data_name  Data name of the matrix.
	 * @param array<string, mixed> $ppom       Verified PPOM payload.
	 * @param int                  $product_id Product the payload belongs to, or 0 when unknown.
	 *
	 * @return bool
	 */
	public static function is_matrix_hidden( string $data_name, array $ppom, int $product_id ): bool {
		$matrices = array();
		foreach ( $product_id ? (array) Helpers::has_field_by_type( $product_id, 'pricematrix' ) : array() as $matrix ) {
			if ( is_array( $matrix ) && ( $matrix['data_name'] ?? '' ) === $data_name ) {
				$matrices[] = $matrix;
			}
		}

		return array() === $matrices
			? Helpers::is_field_hidden_in_payload( $data_name, $ppom )
			: array() === self::shown_matrices( $matrices, $ppom, $product_id );
	}

	/**
	 * Whether a verified payload hides the field that a price row belongs to.
	 *
	 * @param mixed                $row        Posted row: a price matrix range has no `apply`.
	 * @param array<string, mixed> $ppom       Verified PPOM payload.
	 * @param int                  $product_id Product the payload belongs to.
	 *
	 * @return bool
	 */
	public static function is_price_row_hidden( $row, array $ppom, int $product_id ): bool {
		if ( ! is_array( $row ) || ! isset( $row['data_name'] ) || ! is_scalar( $row['data_name'] ) ) {
			return false;
		}

		$data_name = (string) $row['data_name'];

		return in_array( $row['apply'] ?? 'matrix', self::MATRIX_APPLIES, true )
			? self::is_matrix_hidden( $data_name, $ppom, $product_id )
			: Helpers::is_field_hidden_in_payload( $data_name, $ppom );
	}

	/**
	 * Whether several saved fields of a product use one data name.
	 *
	 * @param string $key        Sanitized data name.
	 * @param int    $product_id Product ID.
	 *
	 * @return bool
	 */
	private static function is_shared_name( string $key, int $product_id ): bool {
		$meta  = new PPOM_Meta( $product_id );
		$count = 0;
		foreach ( (array) $meta->fields as $field ) {
			if ( is_array( $field ) && ! empty( $field['data_name'] ) && sanitize_key( $field['data_name'] ) === $key ) {
				++$count;
			}
		}

		return $count > 1;
	}

	/**
	 * Hidden-list entries that stand for one reported data name.
	 *
	 * @param string $data_name Reported data name.
	 *
	 * @return list<string>
	 */
	private function verified_entries( string $data_name ): array {
		$parts   = explode( self::CLONE_MARKER, $data_name, 2 );
		$field   = $this->fields[ sanitize_key( $parts[0] ) ] ?? null;
		$entries = array();

		if ( null !== $field && $this->can_be_hidden( $field, isset( $parts[1] ) ? self::CLONE_MARKER . $parts[1] : '' ) ) {
			$entries[] = $data_name;
		}

		$key     = sanitize_key( $data_name );
		$sharing = $this->definitions[ $key ] ?? array();
		if ( count( $sharing ) < 2 ) {
			return $entries;
		}

		$position = 0;
		foreach ( $sharing as $definition ) {
			if ( 'pricematrix' !== ( $definition['type'] ?? '' ) ) {
				continue;
			}
			if ( $this->can_be_hidden( $definition, '' ) ) {
				$entries[] = $key . self::MATRIX_MARKER . $position;
			}
			++$position;
		}

		return $entries;
	}

	/**
	 * Whether a field reported as hidden may be hidden.
	 *
	 * Conditions the server cannot evaluate keep the browser's answer: refusing
	 * it would block every shopper of that product.
	 *
	 * @param array<string, mixed> $field        Saved field definition.
	 * @param string               $clone_suffix Suffix shared by the fields of one repeat, or empty.
	 *
	 * @return bool
	 */
	private function can_be_hidden( array $field, string $clone_suffix ): bool {
		if ( ! $this->is_on_form( $field ) ) {
			return true;
		}

		if ( ! isset( $field['logic'], $field['conditions'] ) || 'on' !== $field['logic'] || ! is_array( $field['conditions'] ) ) {
			return false;
		}

		return true !== $this->is_shown( $field['conditions'], $clone_suffix );
	}

	/**
	 * Whether a field submits a shopper's value under its data name.
	 *
	 * Price matrices and layout fields do not, so they may share the data name of one that does.
	 *
	 * @param array<string, mixed> $field Saved field definition.
	 *
	 * @return bool
	 */
	public static function is_input( array $field ): bool {
		return ! in_array( $field['type'] ?? '', array_merge( self::LAYOUT_TYPES, array( 'pricematrix' ) ), true );
	}

	/**
	 * Decides which of the fields sharing a data name submits its value.
	 *
	 * @param array<string, mixed> $field Saved field definition.
	 *
	 * @return array{bool, int<0, 2>} Whether the form offers the field, then the rank of its type.
	 */
	private function name_priority( array $field ): array {
		$type = $field['type'] ?? '';
		$rank = 'pricematrix' === $type ? 1 : 2;

		return array( $this->is_on_form( $field ), in_array( $type, self::LAYOUT_TYPES, true ) ? 0 : $rank );
	}

	/**
	 * Whether the form offers the field to this shopper and variation.
	 *
	 * @param array<string, mixed> $field Saved field definition.
	 *
	 * @return bool
	 */
	private function is_on_form( array $field ): bool {
		$group_id = isset( $field['ppom_id'] ) ? absint( $field['ppom_id'] ) : 0;

		return Helpers::is_field_visible( $field )
			&& ( 0 === $group_id || Helpers::is_meta_group_active_for_variation( $this->product_id, $group_id, $this->variation_id ) );
	}

	/**
	 * Whether saved conditions show their field for the submitted values.
	 *
	 * @param array<string, mixed> $conditions   Saved conditions.
	 * @param string               $clone_suffix Suffix shared by the fields of one repeat, or empty.
	 *
	 * @return bool|null Null when the server cannot tell.
	 */
	private function is_shown( array $conditions, string $clone_suffix ): ?bool {
		$shows = 'Show' === ( $conditions['visibility'] ?? '' );
		$rules = $this->active_rules( $conditions );

		// Without a source on the page nothing triggers the current script, so the field keeps its first state.
		if ( ! $this->legacy && ! $this->has_rendered_source( $rules ) ) {
			return ! $shows;
		}

		$results = array();
		foreach ( $rules as $rule ) {
			$results[] = $this->rule_result( $rule, $clone_suffix, $shows );
		}

		$matched = self::combine( $results, $conditions['bound'] ?? '' );

		return null === $matched ? null : $matched === $shows;
	}

	/**
	 * Saved rules the storefront evaluates.
	 *
	 * @param array<string, mixed> $conditions Saved conditions.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function active_rules( array $conditions ): array {
		$rules = isset( $conditions['rules'] ) && is_array( $conditions['rules'] ) ? array_filter( $conditions['rules'], 'is_array' ) : array();

		// Only the current script gets its rules through the filtered data attributes.
		return array_values( $this->legacy ? $rules : array_filter( $rules, array( RuleEvaluator::class, 'is_usable' ) ) );
	}

	/**
	 * @param list<array<string, mixed>> $rules Evaluated rules.
	 *
	 * @return bool
	 */
	private function has_rendered_source( array $rules ): bool {
		foreach ( $rules as $rule ) {
			$source = $this->source_field( $rule );
			if ( null !== $source && Helpers::is_field_visible( $source ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Combines rule results under the saved binding.
	 *
	 * @param list<bool|null> $results Result of each rule.
	 * @param mixed           $bound   Saved binding.
	 *
	 * @return bool|null Null when the results do not decide it.
	 */
	private static function combine( array $results, $bound ): ?bool {
		if ( 'Any' !== $bound && 'All' !== $bound ) {
			return null;
		}

		// One match settles "Any"; one miss settles "All".
		$deciding = 'Any' === $bound;
		if ( in_array( $deciding, $results, true ) ) {
			return $deciding;
		}

		return in_array( null, $results, true ) ? null : ! $deciding;
	}

	/**
	 * @param array<string, mixed> $rule         Saved rule.
	 * @param string               $clone_suffix Suffix shared by the fields of one repeat, or empty.
	 * @param bool                 $on_failure   Result that leads to a shown field.
	 *
	 * @return bool|null Null when the server cannot tell.
	 */
	private function rule_result( array $rule, string $clone_suffix, bool $on_failure ): ?bool {
		$source = $this->source_field( $rule );

		if ( null === $source ) {
			return $this->evaluator->matches( $rule, null, $on_failure );
		}

		return $this->is_readable( $source )
			? $this->evaluator->matches( $rule, $this->source_value( $source, $clone_suffix ), $on_failure )
			: null;
	}

	/**
	 * @param array<string, mixed> $rule Saved rule.
	 *
	 * @return array<string, mixed>|null
	 */
	private function source_field( array $rule ): ?array {
		$name = isset( $rule['elements'] ) && is_string( $rule['elements'] ) ? sanitize_key( $rule['elements'] ) : '';

		return $this->fields[ $name ] ?? null;
	}

	/**
	 * Whether the submission holds what the browser compares for this source.
	 *
	 * Decided from saved settings only, so a submission cannot switch the check off.
	 *
	 * @param array<string, mixed> $source Saved source field.
	 *
	 * @return bool
	 */
	private function is_readable( array $source ): bool {
		// Pro's conditional repeater renames the template input, so its value is not submitted.
		if ( 'on' === ( $source['cond_field_repeater_enable'] ?? '' ) || ! $this->submits_compared_value( $source ) ) {
			return false;
		}

		$type = $source['type'] ?? '';

		return in_array( $type, self::VALUE_TYPES, true )
			|| ( in_array( $type, self::IMAGE_TYPES, true ) && $this->has_readable_labels( $source ) );
	}

	/**
	 * Whether the value submitted under a source's name is the one the browser compares.
	 *
	 * @param array<string, mixed> $source Saved source field.
	 *
	 * @return bool
	 */
	private function submits_compared_value( array $source ): bool {
		$types = array_unique( array_column( $this->definitions[ sanitize_key( $source['data_name'] ) ], 'type' ) );

		// The legacy script reads a shared name as the type of its last field; a cached page or custom template can still submit a section's text.
		return $this->legacy ? 1 === count( $types ) : ! in_array( 'section', $types, true );
	}

	/**
	 * Whether image labels reach the comparison as text.
	 *
	 * @param array<string, mixed> $source Saved source field.
	 *
	 * @return bool
	 */
	private function has_readable_labels( array $source ): bool {
		if ( $this->legacy ) {
			return 'conditional_meta' !== $source['type'];
		}

		// jQuery's .data() turns these labels into other types, which never equal the rule's text.
		foreach ( CartHandler::saved_option_rows( $source ) as $image ) {
			$label = self::image_label( $image );
			if ( is_numeric( $label ) || in_array( $label, array( 'true', 'false', 'null' ), true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Submitted value of a source, in the shape the active script compares.
	 *
	 * @param array<string, mixed> $source       Saved source field.
	 * @param string               $clone_suffix Suffix shared by the fields of one repeat, or empty.
	 *
	 * @return list<string>|string|null
	 */
	private function source_value( array $source, string $clone_suffix ) {
		$type      = $source['type'];
		$submitted = $this->is_on_form( $source ) ? ( $this->submitted[ $source['data_name'] . $clone_suffix ] ?? null ) : null;

		if ( in_array( $type, self::IMAGE_TYPES, true ) ) {
			$labels = array_map( array( self::class, 'image_label' ), CartHandler::selected_option_rows( $source, $submitted ) );

			return $this->legacy && 'image' === $type ? $labels : ( $labels[0] ?? null );
		}

		$values = array_map( array( self::class, 'submitted_text' ), array_values( (array) $submitted ) );
		if ( 'checkbox' === $type ) {
			return $values;
		}

		return $values[0] ?? ( in_array( $type, array( 'select', 'radio', 'switcher' ), true ) ? null : '' );
	}

	/**
	 * Text of a submitted value, exactly as the browser compares it.
	 *
	 * @param mixed $value Slashed submitted value.
	 *
	 * @return string
	 */
	private static function submitted_text( $value ): string {
		return is_scalar( $value ) ? wp_unslash( (string) $value ) : '';
	}

	/**
	 * Label the page renders for a saved image.
	 *
	 * @param array<string, mixed> $image Saved image row.
	 *
	 * @return string
	 */
	private static function image_label( array $image ): string {
		$title = isset( $image['title'] ) && is_scalar( $image['title'] ) ? (string) $image['title'] : '';

		return RuleEvaluator::rendered_text( wp_unslash( '' !== $title ? $title : ( $image['id'] ?? '' ) ) );
	}
}
