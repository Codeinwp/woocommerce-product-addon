<?php
/**
 * Server-side check of the hidden-field list a browser submits.
 *
 * @package ppom-pro
 */

require_once dirname( __DIR__, 2 ) . '/class-ppom-test-case.php';

use PPOM\Conditions\FieldVisibility;
use PPOM\WooCommerce\Cart\CartHandler;
use PPOM\WooCommerce\Order\OrderHandler;

class Test_Field_Visibility extends PPOM_Test_Case {

	/**
	 * Hidden list left after the server checked a claim on `target`.
	 *
	 * @param array<string, mixed>       $source     Source field definition.
	 * @param array<string, mixed>       $conditions Saved conditions of the target.
	 * @param array<string, mixed>       $submitted  Submitted fields.
	 * @param string                     $claimed    Submitted hidden list.
	 *
	 * @return string
	 */
	private function verified_list( array $source, array $conditions, array $submitted, string $claimed = 'target' ): string {
		$product = $this->create_simple_product();
		$this->insert_ppom_meta(
			array(
				$source,
				$this->build_text_field( 'target', 'Target', array( 'logic' => 'on', 'conditions' => $conditions ) ),
				$this->build_text_field( 'plain', 'Plain' ),
			),
			$product->get_id()
		);

		$payload = FieldVisibility::verify_payload(
			array( 'fields' => $submitted, 'conditionally_hidden' => $claimed ),
			$product->get_id(),
			0
		);

		return $payload['conditionally_hidden'];
	}

	/**
	 * @param array<string, mixed> $rule       Rule entries besides the source.
	 * @param string               $visibility Show or Hide.
	 *
	 * @return array<string, mixed>
	 */
	private function conditions( array $rule, string $visibility = 'Show' ): array {
		return array(
			'visibility' => $visibility,
			'bound'      => 'All',
			'rules'      => array( array_merge( array( 'elements' => 'source' ), $rule ) ),
		);
	}

	/**
	 * Each rule shows the target when it matches, so a match must drop the claim.
	 *
	 * @return array<string, array{string, array<string, mixed>, mixed, bool}>
	 */
	public function free_rule_cases(): array {
		$is  = array( 'operators' => 'is', 'element_values' => 'Yes' );
		$not = array( 'operators' => 'not', 'element_values' => 'Yes' );
		$gt  = array( 'operators' => 'greater than', 'element_values' => '10' );
		$lt  = array( 'operators' => 'less than', 'element_values' => '10' );
		$any = array( 'operators' => 'any' );

		return array(
			'select is'             => array( 'select', $is, 'Yes', true ),
			'select is other'       => array( 'select', $is, 'No', false ),
			'select missing'        => array( 'select', $is, null, false ),
			'select not'            => array( 'select', $not, 'No', true ),
			'select not missing'    => array( 'select', $not, null, true ),
			'checkbox is'           => array( 'checkbox', $is, array( 'No', 'Yes' ), true ),
			'checkbox is other'     => array( 'checkbox', $is, array( 'No' ), false ),
			'checkbox not'          => array( 'checkbox', $not, array( 'No' ), true ),
			'greater'               => array( 'number', $gt, '11', true ),
			'greater equal'         => array( 'number', $gt, '10', false ),
			'greater blank'         => array( 'number', $gt, '', false ),
			'less leading number'   => array( 'text', $lt, '9 cm', true ),
			'any filled'            => array( 'text', $any, '0', true ),
			'any blank'             => array( 'text', $any, '', false ),
			'empty blank'           => array( 'text', array( 'operators' => 'empty' ), '', true ),
			'even'                  => array( 'number', array( 'operators' => 'even-number' ), '4', true ),
			'odd'                   => array( 'number', array( 'operators' => 'odd-number' ), '4', false ),
			'odd blank'             => array( 'number', array( 'operators' => 'odd-number' ), '', true ),
			'unlicensed contains'   => array( 'text', array( 'operators' => 'contains', 'element_constant' => 'Yes' ), 'Yes', false ),
			'quote slashed'         => array( 'select', array( 'operators' => 'is', 'element_values' => '5" pipe' ), '5\" pipe', true ),
			'saved entity'          => array( 'select', array( 'operators' => 'is', 'element_values' => 'A &amp; B' ), 'A & B', true ),
			'typed entity stays'    => array( 'text', array( 'operators' => 'is', 'element_values' => "Larry's" ), 'Larry&#039;s', false ),
			'trailing space stays'  => array( 'text', $is, 'Yes ', false ),
		);
	}

	/**
	 * @dataProvider free_rule_cases
	 *
	 * @param string               $type    Source type.
	 * @param array<string, mixed> $rule    Rule entries.
	 * @param mixed                $value   Submitted source value.
	 * @param bool                 $matches Whether the browser's rule matches.
	 *
	 * @return void
	 */
	public function test_claim_survives_only_when_the_rule_hides_the_field( string $type, array $rule, $value, bool $matches ): void {
		$source    = $this->build_text_field( 'source', 'Source', array( 'type' => $type ) );
		$submitted = null === $value ? array() : array( 'source' => $value );

		$this->assertSame( $matches ? '' : 'target', $this->verified_list( $source, $this->conditions( $rule ), $submitted ), 'Show' );
		$this->assertSame( $matches ? 'target' : '', $this->verified_list( $source, $this->conditions( $rule, 'Hide' ), $submitted ), 'Hide' );
	}

	/**
	 * @return array<string, array{array<string, mixed>, string, bool}>
	 */
	public function licensed_rule_cases(): array {
		$between = array( 'operators' => 'between', 'cond-between-interval' => array( 'from' => '2', 'to' => '4' ) );

		return array(
			'constant is'          => array( array( 'operators' => 'is', 'element_constant' => 'Yes' ), 'Yes', true ),
			'contains'             => array( array( 'operators' => 'contains', 'element_constant' => 'es' ), 'Yes', true ),
			'contains case'        => array( array( 'operators' => 'contains', 'element_constant' => 'ES' ), 'Yes', false ),
			'does not contain'     => array( array( 'operators' => 'not-contains', 'element_constant' => 'x' ), 'Yes', false ),
			'between edge'         => array( $between, '4', true ),
			'between outside'      => array( $between, '4.5', false ),
			'multiple'             => array( array( 'operators' => 'number-multiplier', 'element_constant' => '3' ), '9', true ),
			'multiple of zero'     => array( array( 'operators' => 'number-multiplier', 'element_constant' => '0.0' ), '9', false ),
			'regex flags'          => array( array( 'operators' => 'regex', 'element_constant' => '/^yes$/i' ), 'YES', true ),
			'regex bare'           => array( array( 'operators' => 'regex', 'element_constant' => '^\d+$' ), 'x1', false ),
		);
	}

	/**
	 * @dataProvider licensed_rule_cases
	 *
	 * @param array<string, mixed> $rule    Rule entries.
	 * @param string               $value   Submitted source value.
	 * @param bool                 $matches Whether the browser's rule matches.
	 *
	 * @return void
	 */
	public function test_licensed_rules_decide_the_claim( array $rule, string $value, bool $matches ): void {
		$evaluator = new \PPOM\Conditions\RuleEvaluator( false, true );

		$this->assertSame( $matches, $evaluator->matches( $rule, $value, false ) );
	}

	/**
	 * @return void
	 */
	public function test_regex_failures_do_not_help_a_submission(): void {
		$evaluator = new \PPOM\Conditions\RuleEvaluator( false, true );

		$this->assertNull( $evaluator->matches( array( 'operators' => 'regex', 'element_constant' => '(' ), 'x', true ), 'Unsupported pattern' );
		$this->assertTrue( $evaluator->matches( array( 'operators' => 'regex', 'element_constant' => '^a$' ), "\xff", true ), 'Invalid text' );
	}

	/**
	 * @return void
	 */
	public function test_scripts_differ_on_blank_and_negated_values(): void {
		$current = new \PPOM\Conditions\RuleEvaluator( false, true );
		$legacy  = new \PPOM\Conditions\RuleEvaluator( true, true );
		$without = array( 'operators' => 'not-contains', 'element_constant' => 'x' );

		$this->assertTrue( $current->matches( array( 'operators' => 'any' ), array(), false ) );
		$this->assertFalse( $legacy->matches( array( 'operators' => 'any' ), array(), false ) );
		$this->assertTrue( $current->matches( array( 'operators' => 'odd-number' ), '', false ) );
		$this->assertFalse( $legacy->matches( array( 'operators' => 'odd-number' ), '', false ) );
		$this->assertFalse( $current->matches( $without, 'Yes', false ) );
		$this->assertTrue( $legacy->matches( $without, 'Yes', false ) );
		$this->assertTrue( $legacy->matches( $without, array( 'Yes', 'No' ), false ) );
		$this->assertFalse( $legacy->matches( $without, array( 'Yes', 'x' ), false ) );
	}

	/**
	 * @return void
	 */
	public function test_binding_combines_rules(): void {
		$source     = $this->build_select_field( 'source', 'Source', array( array( 'option' => 'A' ), array( 'option' => 'B' ) ) );
		$conditions = array(
			'visibility' => 'Show',
			'bound'      => 'Any',
			'rules'      => array(
				array( 'elements' => 'source', 'operators' => 'is', 'element_values' => 'A' ),
				array( 'elements' => 'source', 'operators' => 'is', 'element_values' => 'B' ),
			),
		);

		$this->assertSame( '', $this->verified_list( $source, $conditions, array( 'source' => 'B' ) ) );
		$conditions['bound'] = 'All';
		$this->assertSame( 'target', $this->verified_list( $source, $conditions, array( 'source' => 'B' ) ) );
		$conditions['bound'] = '';
		$this->assertSame( 'target', $this->verified_list( $source, $conditions, array( 'source' => 'B' ) ), 'Unknown binding' );
	}

	/**
	 * @return void
	 */
	public function test_unconditional_and_unknown_fields_cannot_be_claimed(): void {
		$source = $this->build_text_field( 'source', 'Source' );
		$rule   = $this->conditions( array( 'operators' => 'is', 'element_values' => 'Yes' ) );

		$this->assertSame( 'target', $this->verified_list( $source, $rule, array( 'source' => 'No' ), 'plain,target,unknown' ) );
	}

	/**
	 * @return void
	 */
	public function test_repeated_fields_use_the_sources_of_their_own_repeat(): void {
		$source    = $this->build_select_field( 'source', 'Source', array( array( 'option' => 'Yes' ) ) );
		$rule      = $this->conditions( array( 'operators' => 'is', 'element_values' => 'Yes' ) );
		$submitted = array( 'source' => 'No', 'source__clone_1' => 'Yes', 'source__clone_2' => 'No' );

		$this->assertSame( 'target,target__clone_2', $this->verified_list( $source, $rule, $submitted, 'target,target__clone_1,target__clone_2' ) );
	}

	/**
	 * @return void
	 */
	public function test_image_source_uses_the_saved_label(): void {
		$source  = array(
			'type'      => 'image',
			'title'     => 'Source',
			'data_name' => 'source',
			'images'    => array( array( 'id' => '7', 'title' => 'Gold' ), array( 'id' => '8', 'title' => 'Plain' ) ),
		);
		$rule    = $this->conditions( array( 'operators' => 'is', 'element_values' => 'Gold' ) );
		$forged  = array( 'source' => array( wp_slash( (string) wp_json_encode( array( 'image_id' => '7', 'option_id' => 'gold', 'raw' => 'Plain' ) ) ) ) );
		$genuine = array( 'source' => array( wp_slash( (string) wp_json_encode( array( 'image_id' => '8', 'option_id' => 'plain', 'raw' => 'Plain' ) ) ) ) );

		$this->assertSame( '', $this->verified_list( $source, $rule, $forged ) );
		$this->assertSame( 'target', $this->verified_list( $source, $rule, $genuine ) );
	}

	/**
	 * @return array<string, array{array<string, mixed>, array<string, mixed>}>
	 */
	public function undecidable_cases(): array {
		$is = array( 'operators' => 'is', 'element_values' => 'Yes' );

		return array(
			'unsupported source'  => array( array( 'type' => 'color' ), $is ),
			'textarea source'     => array( array( 'type' => 'textarea' ), $is ),
			'repeated template'   => array( array( 'cond_field_repeater_enable' => 'on' ), $is ),
			'numeric image label' => array( array( 'type' => 'image', 'images' => array( array( 'id' => '7', 'title' => '5' ) ) ), $is ),
			'withheld constant'   => array( array(), array( 'operators' => 'is', 'element_constant' => 'Yes' ) ),
		);
	}

	/**
	 * @dataProvider undecidable_cases
	 *
	 * @param array<string, mixed> $source Source field overrides.
	 * @param array<string, mixed> $rule   Rule entries.
	 *
	 * @return void
	 */
	public function test_browser_answer_stands_when_settings_do_not_decide( array $source, array $rule ): void {
		$field = $this->build_text_field( 'source', 'Source', $source );

		foreach ( array( 'Yes', 'No' ) as $value ) {
			$this->assertSame( 'target', $this->verified_list( $field, $this->conditions( $rule ), array( 'source' => $value ) ), $value );
			$this->assertSame( 'target', $this->verified_list( $field, $this->conditions( $rule, 'Hide' ), array( 'source' => $value ) ), $value );
		}
	}

	/**
	 * @return void
	 */
	public function test_field_keeps_its_first_state_without_a_source(): void {
		$other = $this->build_text_field( 'other', 'Other' );
		$rule  = array( 'operators' => 'not', 'element_values' => 'Yes' );

		$this->assertSame( 'target', $this->verified_list( $other, $this->conditions( $rule ), array() ) );
		$this->assertSame( '', $this->verified_list( $other, $this->conditions( $rule, 'Hide' ), array() ) );
	}

	/**
	 * Price matrix lookup skips another variation's matrix only through this list.
	 *
	 * @return void
	 */
	public function test_field_of_another_variation_stays_hidden(): void {
		$products = $this->create_variable_product_with_variation( array(), array( 'regular_price' => '10' ) );
		$product  = $products['product'];
		$meta_id  = $this->insert_ppom_meta( array( $this->build_text_field( 'plain', 'Plain' ) ), $product->get_id() );
		update_post_meta( $product->get_id(), PPOM_VARIATION_META_KEY, array( $meta_id => array( $products['variation']->get_id() ) ) );
		$payload = array( 'fields' => array(), 'conditionally_hidden' => 'plain' );

		$this->assertSame( $payload, FieldVisibility::verify_payload( $payload, $product->get_id(), 0 ) );
		$this->assertSame( '', FieldVisibility::verify_payload( $payload, $product->get_id(), $products['variation']->get_id() )['conditionally_hidden'] );
	}

	/**
	 * @return void
	 */
	public function test_legacy_script_reads_its_own_sources(): void {
		$this->set_ppom_option( 'ppom_new_conditions', 'yes' );
		$is     = $this->conditions( array( 'operators' => 'is', 'element_values' => 'Gold' ) );
		$images = array( array( 'id' => '7', 'title' => 'Plain' ), array( 'id' => '8', 'title' => 'Gold' ) );
		$image  = array( 'type' => 'image', 'title' => 'Source', 'data_name' => 'source', 'images' => $images );
		$both   = array();
		foreach ( array( '7', '8' ) as $id ) {
			$both[] = wp_slash( (string) wp_json_encode( array( 'image_id' => $id ) ) );
		}

		$this->assertSame( '', $this->verified_list( $image, $is, array( 'source' => $both ) ), 'Every selected label counts' );
		$this->assertSame( 'target', $this->verified_list( $image, $is, array( 'source' => array( $both[0] ) ) ) );
		$this->assertSame( 'target', $this->verified_list( array_merge( $image, array( 'type' => 'conditional_meta' ) ), $is, array( 'source' => $both ) ), 'Unreadable source' );
	}

	/**
	 * The current script ignores an incomplete rule and keeps the first state; the legacy script evaluates it.
	 *
	 * @return void
	 */
	public function test_legacy_script_evaluates_incomplete_and_sourceless_rules(): void {
		$source     = $this->build_text_field( 'source', 'Source' );
		$other      = $this->build_text_field( 'other', 'Other' );
		$incomplete = $this->conditions( array( 'operators' => 'not', 'element_values' => '' ) );
		$sourceless = $this->conditions( array( 'operators' => 'not', 'element_values' => 'Yes' ) );

		$this->assertSame( 'target', $this->verified_list( $source, $incomplete, array( 'source' => 'Yes' ) ) );
		$this->set_ppom_option( 'ppom_new_conditions', 'yes' );
		$this->assertSame( '', $this->verified_list( $source, $incomplete, array( 'source' => 'Yes' ) ) );
		$this->assertSame( '', $this->verified_list( $other, $sourceless, array() ) );
	}

	/**
	 * Legacy rules reach the script as data, not through an HTML attribute.
	 *
	 * @return void
	 */
	public function test_legacy_script_compares_saved_entities_as_written(): void {
		$this->set_ppom_option( 'ppom_new_conditions', 'yes' );
		$source = $this->build_select_field( 'source', 'Source', array( array( 'option' => 'A &amp; B' ) ) );
		$rule   = $this->conditions( array( 'operators' => 'is', 'element_values' => 'A &amp; B' ) );

		$this->assertSame( 'target', $this->verified_list( $source, $rule, array( 'source' => 'A & B' ) ) );
	}

	/**
	 * @return array<string, array{string, string, string, string}>
	 */
	public function chained_claims(): array {
		return array(
			'hidden source, shown dependent'   => array( '', 'n', 'last,middle', 'middle' ),
			'hidden source, no dependent'      => array( '', 'n', 'middle', 'middle' ),
			'refused source, shown dependent'  => array( '', 'y', 'last,middle', '' ),
			'shown source, hidden dependent'   => array( 'x', 'y', 'last', 'last' ),
		);
	}

	/**
	 * `last` precedes its source `middle`, which depends on `first`.
	 *
	 * @dataProvider chained_claims
	 *
	 * @param string $middle   Submitted value of `middle`.
	 * @param string $first    Submitted value of `first`.
	 * @param string $claimed  Submitted hidden list.
	 * @param string $verified Hidden list the server accepts.
	 *
	 * @return void
	 */
	public function test_legacy_chain_decides_each_claim_from_the_submitted_values( string $middle, string $first, string $claimed, string $verified ): void {
		$this->set_ppom_option( 'ppom_new_conditions', 'yes' );
		$product = $this->create_simple_product();
		$last    = $this->conditions( array( 'elements' => 'middle', 'operators' => 'is', 'element_values' => 'x' ), 'Hide' );
		$chained = $this->conditions( array( 'elements' => 'first', 'operators' => 'is', 'element_values' => 'y' ) );
		$this->insert_ppom_meta(
			array(
				$this->build_text_field( 'last', 'Last', array( 'logic' => 'on', 'conditions' => $last ) ),
				$this->build_text_field( 'middle', 'Middle', array( 'logic' => 'on', 'conditions' => $chained ) ),
				$this->build_text_field( 'first', 'First' ),
			),
			$product->get_id()
		);

		$payload = array( 'fields' => array( 'middle' => $middle, 'first' => $first ), 'conditionally_hidden' => $claimed );
		$this->assertSame( $verified, FieldVisibility::verify_payload( $payload, $product->get_id(), 0 )['conditionally_hidden'] );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function shared_name_types(): array {
		return array( 'collapse' => array( 'collapse' ), 'section' => array( 'section' ), 'divider' => array( 'divider' ), 'price matrix' => array( 'pricematrix' ) );
	}

	/**
	 * @dataProvider shared_name_types
	 *
	 * @param string $type Type allowed to repeat the data name of an input.
	 *
	 * @return void
	 */
	public function test_field_of_another_group_does_not_replace_the_input_sharing_its_name( string $type ): void {
		$product = $this->create_simple_product();
		$other   = $this->build_text_field( 'note', 'Other', array( 'type' => $type ) );
		$groups  = array(
			$this->insert_ppom_meta( array( $this->build_reveal_field(), $this->revealed_by_yes( $this->build_text_field( 'note', 'Note' ) ) ), $product->get_id() ),
			$this->insert_ppom_meta( array( $other ), $product->get_id() ),
		);
		update_post_meta( $product->get_id(), PPOM_PRODUCT_META_KEY, $groups );

		$payload = array( 'fields' => array( 'reveal' => 'No' ), 'conditionally_hidden' => 'note' );
		$this->assertSame( 'note', FieldVisibility::verify_payload( $payload, $product->get_id(), 0 )['conditionally_hidden'] );
		$payload['fields']['reveal'] = 'Yes';
		$this->assertSame( '', FieldVisibility::verify_payload( $payload, $product->get_id(), 0 )['conditionally_hidden'] );
	}

	/**
	 * @return void
	 */
	public function test_matrix_of_another_variation_does_not_excuse_the_shown_matrix(): void {
		$products = $this->create_variable_product_with_variation( array(), array( 'regular_price' => '10' ) );
		$product  = $products['product'];
		$matrix   = $this->build_price_matrix_field( 'matrix', array( array( 'option' => '1-10', 'price' => '5' ) ) );
		$groups   = array( $this->insert_ppom_meta( array( $matrix ), $product->get_id() ), $this->insert_ppom_meta( array( $matrix ), $product->get_id() ) );
		update_post_meta( $product->get_id(), PPOM_PRODUCT_META_KEY, $groups );
		update_post_meta( $product->get_id(), PPOM_VARIATION_META_KEY, array( $groups[1] => array( $products['variation']->get_id() + 1000 ) ) );

		$payload = array( 'fields' => array(), 'conditionally_hidden' => 'matrix' );
		$payload = FieldVisibility::verify_payload( $payload, $product->get_id(), $products['variation']->get_id() );
		$fields  = \PPOM\Support\Helpers::has_field_by_type( $product->get_id(), 'pricematrix' );
		$this->assertSame( array( $fields[0] ), FieldVisibility::shown_matrices( $fields, $payload, $product->get_id() ) );
	}

	/**
	 * Fields sharing the data name `size`, the submitted `reveal` value and the matrix price of one item.
	 *
	 * @return array<string, array{list<array<string, mixed>>, string, float}>
	 */
	public function shared_matrix_groups(): array {
		$cheap      = $this->build_price_matrix_field( 'size', array( array( 'option' => '1-10', 'price' => '5' ) ) );
		$dear       = $this->build_price_matrix_field( 'size', array( array( 'option' => '1-10', 'price' => '8' ) ) );
		$quantities = $this->build_quantities_field( 'size', 'Size', array( array( 'option' => 'Small', 'price' => '' ) ), array( 'unlink_order_qty' => 'on' ) );

		return array(
			'hidden matrix, shown quantities' => array( array( $this->revealed_by_yes( $cheap ), $quantities ), 'No', 10.0 ),
			'shown matrix, shown quantities'  => array( array( $this->revealed_by_yes( $cheap ), $quantities ), 'Yes', 5.0 ),
			'shown matrix, hidden quantities' => array( array( $cheap, $this->revealed_by_yes( $quantities ) ), 'No', 5.0 ),
			'hidden matrix saved first'       => array( array( $this->revealed_by_yes( $cheap ), $dear ), 'No', 8.0 ),
			'hidden matrix saved last'        => array( array( $dear, $this->revealed_by_yes( $cheap ) ), 'No', 8.0 ),
		);
	}

	/**
	 * @dataProvider shared_matrix_groups
	 *
	 * @param list<array<string, mixed>> $fields Fields sharing a data name.
	 * @param string                     $reveal Submitted value the conditions read.
	 * @param float                      $price  Expected line price.
	 *
	 * @return void
	 */
	public function test_only_a_shown_matrix_prices_a_shared_data_name( array $fields, string $reveal, float $price ): void {
		$product = $this->create_simple_product( array( 'regular_price' => '10', 'virtual' => true ) );
		$this->insert_ppom_meta( array_merge( array( $this->build_reveal_field() ), $fields ), $product->get_id() );
		$this->initialize_woocommerce_checkout_context();

		$payload = array( 'fields' => array( 'reveal' => $reveal ), 'conditionally_hidden' => 'size' );
		$key     = $this->add_product_to_real_cart( $product->get_id(), $payload );
		$this->assertNotFalse( $key );
		$this->reload_real_cart_from_session();
		WC()->cart->calculate_totals();
		$line = WC()->cart->get_cart_item( $key );

		$this->assertSame( $price, (float) $line['data']->get_price() );
		$this->assertSame( $line['ppom'], FieldVisibility::verify_payload( $line['ppom'], $product->get_id(), 0 ) );
	}

	/**
	 * @dataProvider shared_matrix_groups
	 *
	 * @param list<array<string, mixed>> $fields Fields sharing a data name.
	 * @param string                     $reveal Submitted value the conditions read.
	 * @param float                      $price  Expected line price.
	 *
	 * @return void
	 */
	public function test_legacy_pricing_selects_only_a_shown_matrix_of_a_shared_data_name( array $fields, string $reveal, float $price ): void {
		$this->set_ppom_option( 'ppom_legacy_price', 'yes' );
		$product = $this->create_simple_product( array( 'regular_price' => '10', 'virtual' => true ) );
		$meta_id = $this->insert_ppom_meta( array_merge( array( $this->build_reveal_field() ), $fields ), $product->get_id() );
		$this->initialize_woocommerce_checkout_context();

		$payload = array(
			'fields'               => array( 'id' => $meta_id, 'reveal' => $reveal ),
			'conditionally_hidden' => 'size',
			'ppom_option_price'    => wp_json_encode( array( array( 'apply' => 'matrix', 'data_name' => 'size', 'price' => '1' ) ) ),
		);
		$key     = $this->add_product_to_real_cart( $product->get_id(), $payload );
		$this->assertNotFalse( $key );
		$line         = WC()->cart->get_cart_item( $key );
		$line['data'] = wc_get_product( $product->get_id() );
		$line         = CartHandler::update_cart_fees( $line, $line );

		$this->assertSame( $price, (float) $line['data']->get_price() );
	}

	/**
	 * @dataProvider shared_matrix_groups
	 *
	 * @param list<array<string, mixed>> $fields Fields sharing a data name.
	 * @param string                     $reveal Submitted value the conditions read.
	 * @param float                      $price  Expected line price; the base price means no shown matrix.
	 *
	 * @return void
	 */
	public function test_quantity_limit_and_order_follow_the_shown_matrix_of_a_shared_data_name( array $fields, string $reveal, float $price ): void {
		$product = $this->create_simple_product();
		$this->insert_ppom_meta( array_merge( array( $this->build_reveal_field() ), $fields ), $product->get_id() );

		$payload = array(
			'fields'               => array( 'reveal' => $reveal ),
			'conditionally_hidden' => 'size',
			'ppom_pricematrix'     => wp_json_encode( array( '1-10' => array( 'raw' => '1-10', 'data_name' => 'size' ) ) ),
		);
		$line    = array( 'product_id' => $product->get_id(), 'ppom' => FieldVisibility::verify_payload( $payload, $product->get_id(), 0 ) );

		$this->assertSame( 10.0 === $price ? null : '10', ppom_get_cart_item_max_quantity( $line ) );

		$item = new WC_Order_Item_Product();
		$item->set_product( $product );
		OrderHandler::order_item_meta( $item, 'key', $line, new WC_Order() );
		$this->assertSame( 10.0 !== $price, isset( $item->get_meta( '_ppom_fields' )['ppom_pricematrix'] ) );
	}

	/**
	 * @return void
	 */
	public function test_required_quantities_stay_required_beside_a_hidden_matrix(): void {
		$product = $this->create_simple_product( array( 'virtual' => true ) );
		$this->insert_ppom_meta(
			array(
				$this->build_reveal_field(),
				$this->revealed_by_yes( $this->build_price_matrix_field( 'size', array( array( 'option' => '1-10', 'price' => '5' ) ) ) ),
				$this->build_quantities_field( 'size', 'Size', array( array( 'option' => 'Small', 'price' => '2' ) ), array( 'required' => 'on' ) ),
			),
			$product->get_id()
		);
		$this->initialize_woocommerce_checkout_context();

		$payload = array( 'fields' => array( 'reveal' => 'No' ), 'conditionally_hidden' => 'size' );
		$this->assertFalse( $this->add_product_to_real_cart( $product->get_id(), $payload ) );
	}

	/**
	 * Fields sharing the source's data name, the script in use and the list left by the check.
	 *
	 * @return array<string, array{string, bool, string}>
	 */
	public function shared_source_types(): array {
		return array(
			'section submits its text'          => array( 'section', false, 'target' ),
			'divider submits nothing'           => array( 'divider', false, '' ),
			'legacy script reads the last type' => array( 'divider', true, 'target' ),
		);
	}

	/**
	 * @dataProvider shared_source_types
	 *
	 * @param string $type     Type of the field sharing the source's data name.
	 * @param bool   $legacy   Whether the legacy conditions script is active.
	 * @param string $verified Expected hidden list.
	 *
	 * @return void
	 */
	public function test_source_is_read_only_when_its_own_value_is_submitted( string $type, bool $legacy, string $verified ): void {
		if ( $legacy ) {
			$this->set_ppom_option( 'ppom_new_conditions', 'yes' );
		}
		$product = $this->create_simple_product();
		$this->insert_ppom_meta(
			array(
				$this->build_reveal_field(),
				$this->build_text_field( 'reveal', 'Heading', array( 'type' => $type ) ),
				$this->revealed_by_yes( $this->build_text_field( 'target', 'Target' ) ),
			),
			$product->get_id()
		);

		$payload = array( 'fields' => array( 'reveal' => 'Yes' ), 'conditionally_hidden' => 'target' );
		$this->assertSame( $verified, FieldVisibility::verify_payload( $payload, $product->get_id(), 0 )['conditionally_hidden'] );
	}

	/**
	 * Saved pattern, ticked options and the legacy result.
	 *
	 * @return array<string, array{array<string, mixed>, list<string>, bool|null}>
	 */
	public function legacy_checkbox_rules(): array {
		return array(
			'flag PHP cannot run'   => array( array( 'operators' => 'regex', 'element_constant' => '/^x$/y' ), array( 'x' ), null ),
			'escape PHP cannot run' => array( array( 'operators' => 'regex', 'element_constant' => str_repeat( chr( 92 ), 2 ) . 'u0078' ), array( 'a', 'x' ), null ),
			'nothing ticked'        => array( array( 'operators' => 'regex', 'element_constant' => '/^x$/y' ), array(), false ),
			'one match'             => array( array( 'operators' => 'regex', 'element_constant' => '^x$' ), array( 'a', 'x' ), true ),
			'no match'              => array( array( 'operators' => 'regex', 'element_constant' => '^x$' ), array( 'a' ), false ),
			'contained once'        => array( array( 'operators' => 'not-contains', 'element_constant' => 'x' ), array( 'a', 'x' ), false ),
			'never contained'       => array( array( 'operators' => 'not-contains', 'element_constant' => 'x' ), array( 'a', 'b' ), true ),
		);
	}

	/**
	 * @dataProvider legacy_checkbox_rules
	 *
	 * @param array<string, mixed> $rule    Rule entries.
	 * @param list<string>         $ticked  Ticked options.
	 * @param bool|null            $matches Expected result.
	 *
	 * @return void
	 */
	public function test_legacy_checkbox_rule_is_undecided_when_an_option_cannot_be_compared( array $rule, array $ticked, ?bool $matches ): void {
		$evaluator = new \PPOM\Conditions\RuleEvaluator( true, true );

		$this->assertSame( $matches, $evaluator->matches( $rule, $ticked, true ) );
	}

	/**
	 * @return void
	 */
	public function test_malformed_saved_rule_is_left_out_of_the_page(): void {
		$conditions = $this->conditions( array( 'operators' => 'is', 'element_values' => 'Yes' ) );

		$conditions['rules'][] = 'broken';
		$field                 = $this->build_text_field( 'target', 'Target', array( 'logic' => 'on', 'conditions' => $conditions ) );
		$this->assertStringContainsString( 'data-cond-total="1"', ppom_get_conditional_data_attributes( $field ) );
	}
}
