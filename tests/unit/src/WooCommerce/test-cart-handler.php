<?php
/**
 * Unit tests for PPOM\WooCommerce\Cart\CartHandler helpers.
 *
 * @package ppom-pro
 */

use PPOM\Support\Helpers;
use PPOM\WooCommerce\Cart\CartHandler;

/**
 * @covers \PPOM\WooCommerce\Cart\CartHandler
 */
class Test_Cart_Handler extends PPOM_Test_Case {

	/**
	 * @return void
	 */
	public function test_legacy_option_prices_aggregate_display_quantity_sums_when_include_empty() {
		$qty = CartHandler::legacy_option_prices_aggregate_display_quantity(
			array(
				array( 'include' => '', 'quantity' => 2 ),
				array( 'include' => '', 'quantity' => 3 ),
			)
		);

		$this->assertSame( 5, $qty );
	}

	/**
	 * @return void
	 */
	public function test_legacy_option_prices_aggregate_display_quantity_resets_to_one_when_include_on() {
		$qty = CartHandler::legacy_option_prices_aggregate_display_quantity(
			array(
				array( 'include' => '', 'quantity' => 4 ),
				array( 'include' => 'on', 'quantity' => 99 ),
			)
		);

		$this->assertSame( 1, $qty );
	}

	/**
	 * @return void
	 */
	public function test_should_skip_cart_meta_for_empty_display_text_types_only_strict_empty_string() {
		$this->assertTrue( CartHandler::should_skip_cart_meta_for_empty_display( 'text', '' ) );
		$this->assertFalse( CartHandler::should_skip_cart_meta_for_empty_display( 'text', '0' ) );
		$this->assertFalse( CartHandler::should_skip_cart_meta_for_empty_display( 'number', 0 ) );
	}

	/**
	 * @return void
	 */
	public function test_should_skip_cart_meta_for_empty_display_other_types_keep_zero() {
		$this->assertTrue( CartHandler::should_skip_cart_meta_for_empty_display( 'select', '' ) );
		$this->assertTrue( CartHandler::should_skip_cart_meta_for_empty_display( 'select', null ) );
		$this->assertTrue( CartHandler::should_skip_cart_meta_for_empty_display( 'checkbox', array() ) );
		$this->assertFalse( CartHandler::should_skip_cart_meta_for_empty_display( 'select', '0' ) );
		$this->assertFalse( CartHandler::should_skip_cart_meta_for_empty_display( 'select', 'ok' ) );
	}

	/**
	 * @return void
	 */
	public function test_legacy_option_prices_matrix_context_starts_from_cart_quantity() {
		$ctx = CartHandler::legacy_option_prices_matrix_context( array(), 3 );

		$this->assertSame( 0, $ctx['total_quantities'] );
		$this->assertSame( 3.0, $ctx['matrix_order_qty'] );
	}

	/**
	 * @return void
	 */
	public function test_legacy_option_prices_matrix_context_accumulates_quantities_apply_rows() {
		$ctx = CartHandler::legacy_option_prices_matrix_context(
			array(
				array( 'apply' => 'quantities', 'quantity' => 2 ),
				array( 'apply' => 'quantities', 'quantity' => 5 ),
			),
			1
		);

		$this->assertSame( 7, $ctx['total_quantities'] );
		$this->assertSame( 7, $ctx['matrix_order_qty'] );
	}

	/**
	 * @return void
	 */
	public function test_legacy_option_prices_matrix_context_ignores_a_non_string_apply(): void {
		$ctx = CartHandler::legacy_option_prices_matrix_context(
			array( array( 'apply' => true, 'quantity' => 50 ) ),
			3
		);

		$this->assertSame( 0, $ctx['total_quantities'] );
		$this->assertSame( 3.0, $ctx['matrix_order_qty'] );
	}

	/**
	 * @return void
	 */
	public function test_apply_price_matrix_chunk_replaces_org_when_not_discount_matrix() {
		$out = CartHandler::apply_price_matrix_chunk_to_line_components(
			array( 'price' => '42.00' ),
			100,
			0,
			0,
			0,
			false,
			2
		);

		$this->assertTrue( $out['replace_org_price'] );
		$this->assertSame( '42.00', $out['org_price'] );
		$this->assertSame( 0, $out['discount_delta'] );
	}

	/**
	 * @return void
	 */
	public function test_apply_price_matrix_chunk_percent_discount_on_base_only() {
		$out = CartHandler::apply_price_matrix_chunk_to_line_components(
			array(
				'discount' => 'base',
				'percent'  => '10%',
			),
			100,
			50,
			0,
			25,
			false,
			1
		);

		$this->assertFalse( $out['replace_org_price'] );
		$this->assertEqualsWithDelta( 12.5, (float) $out['discount_delta'], 0.0001 );
	}

	/**
	 * @return void
	 */
	public function test_apply_price_matrix_chunk_percent_discount_on_both_includes_options_and_quantities() {
		$out = CartHandler::apply_price_matrix_chunk_to_line_components(
			array(
				'discount' => 'both',
				'percent'  => '10%',
			),
			100,
			20,
			5,
			15,
			false,
			1
		);

		$this->assertFalse( $out['replace_org_price'] );
		$this->assertEqualsWithDelta( 14.0, (float) $out['discount_delta'], 0.0001 );
	}

	/**
	 * @return void
	 */
	public function test_apply_price_matrix_chunk_fixed_discount_without_usebaseprice() {
		$out = CartHandler::apply_price_matrix_chunk_to_line_components(
			array(
				'discount' => 'yes',
				'price'    => 8,
			),
			100,
			0,
			0,
			0,
			false,
			4
		);

		$this->assertFalse( $out['replace_org_price'] );
		$this->assertSame( 8, $out['discount_delta'] );
	}

	/**
	 * @return void
	 */
	public function test_apply_price_matrix_chunk_fixed_discount_divides_by_order_qty_with_usebaseprice() {
		$out = CartHandler::apply_price_matrix_chunk_to_line_components(
			array(
				'discount' => 'yes',
				'price'    => 10,
			),
			100,
			0,
			0,
			0,
			true,
			2
		);

		$this->assertFalse( $out['replace_org_price'] );
		$this->assertSame( 5.0, (float) $out['discount_delta'] );
	}

	/**
	 * @return void
	 */
	public function test_apply_legacy_quantities_exclude_base_adjustment_zeros_base_keeps_options() {
		$adj = CartHandler::apply_legacy_quantities_exclude_base_adjustment( 10, false, 50, 3, 4 );

		$this->assertSame( 0, $adj['ppom_item_org_price'] );
		$this->assertSame( 3, $adj['total_option_price'] );
	}

	/**
	 * @return void
	 */
	public function test_apply_legacy_quantities_exclude_base_adjustment_noop_when_base_included() {
		$adj = CartHandler::apply_legacy_quantities_exclude_base_adjustment( 10, true, 50, 3, 4 );

		$this->assertSame( 50, $adj['ppom_item_org_price'] );
		$this->assertSame( 3, $adj['total_option_price'] );
	}

	/**
	 * @return void
	 */
	public function test_apply_legacy_measure_multiplier_to_org_price() {
		$this->assertSame( 20, CartHandler::apply_legacy_measure_multiplier_to_org_price( 10, 2 ) );
		$this->assertSame( 10, CartHandler::apply_legacy_measure_multiplier_to_org_price( 10, 1 ) );
	}

	/**
	 * @return void
	 */
	public function test_legacy_cart_line_total_from_components() {
		$this->assertEquals(
			115,
			CartHandler::legacy_cart_line_total_from_components( 100, 20, 5, 10 )
		);
	}

	/**
	 * @param array<string, mixed> $overrides State overrides.
	 *
	 * @return array<string, mixed>
	 */
	private function legacy_pricing_state( array $overrides = array() ) {
		return array_merge(
			array(
				'ppom_item_org_price'          => 100,
				'ppom_item_order_qty'          => 2,
				'total_option_price'           => 0,
				'ppon_onetime_cost'            => 0,
				'ppom_quantities_price'        => 0,
				'ppom_quantities_usebaseprice' => false,
				'ppom_quantities_include_base' => false,
				'ppomm_measures'               => 1,
			),
			$overrides
		);
	}

	/**
	 * @return void
	 */
	public function test_accumulate_legacy_option_price_row_variable_adds_resolved_price() {
		$ctx = array(
			'matrix_found'        => array(),
			'option_prices'       => array(),
			'resolved_line_price' => 4.5,
		);

		$next = CartHandler::accumulate_legacy_option_price_row(
			array( 'apply' => 'variable', 'price' => 999 ),
			$this->legacy_pricing_state(),
			$ctx
		);

		$this->assertEqualsWithDelta( 4.5, (float) $next['total_option_price'], 0.0001 );
	}

	/**
	 * @return void
	 */
	public function test_accumulate_legacy_option_price_row_onetime_adds_resolved_price() {
		$next = CartHandler::accumulate_legacy_option_price_row(
			array( 'apply' => 'onetime', 'price' => 0 ),
			$this->legacy_pricing_state(),
			array(
				'option_prices'       => array(),
				'resolved_line_price' => 12,
			)
		);

		$this->assertEqualsWithDelta( 12.0, (float) $next['ppon_onetime_cost'], 0.0001 );
	}

	/**
	 * @return void
	 */
	public function test_accumulate_legacy_option_price_row_quantities_uses_matrix_price_when_non_discount_matrix() {
		$next = CartHandler::accumulate_legacy_option_price_row(
			array(
				'apply'    => 'quantities',
				'price'    => 1,
				'quantity' => 3,
			),
			$this->legacy_pricing_state(),
			array(
				'matrix_found'  => array( 'price' => 10 ),
				'option_prices' => array(),
			)
		);

		$this->assertEqualsWithDelta( 30.0, (float) $next['ppom_quantities_price'], 0.0001 );
	}

	/**
	 * @return void
	 */
	public function test_accumulate_legacy_option_price_row_quantities_ignores_matrix_when_discount_matrix() {
		$next = CartHandler::accumulate_legacy_option_price_row(
			array(
				'apply'    => 'quantities',
				'price'    => 4,
				'quantity' => 2,
			),
			$this->legacy_pricing_state(),
			array(
				'matrix_found'  => array(
					'price'    => 99,
					'discount' => 'both',
				),
				'option_prices' => array(),
			)
		);

		$this->assertEqualsWithDelta( 8.0, (float) $next['ppom_quantities_price'], 0.0001 );
	}

	/**
	 * @return void
	 */
	public function test_accumulate_legacy_option_price_row_quantities_respects_filter_to_skip_option_price() {
		add_filter( 'ppom_quantities_use_option_price', '__return_false' );

		$next = CartHandler::accumulate_legacy_option_price_row(
			array(
				'apply'    => 'quantities',
				'price'    => 99,
				'quantity' => 5,
			),
			$this->legacy_pricing_state(),
			array(
				'matrix_found'  => array(),
				'option_prices' => array( array( 'apply' => 'quantities' ) ),
			)
		);

		remove_filter( 'ppom_quantities_use_option_price', '__return_false' );

		$this->assertSame( 0, (int) $next['ppom_quantities_price'] );
	}

	/**
	 * @return void
	 */
	public function test_accumulate_legacy_option_price_row_quantities_sets_include_base_flag() {
		$next = CartHandler::accumulate_legacy_option_price_row(
			array(
				'apply'    => 'quantities',
				'price'    => 1,
				'quantity' => 1,
				'include'  => 'on',
			),
			$this->legacy_pricing_state(),
			array(
				'option_prices' => array(),
			)
		);

		$this->assertTrue( $next['ppom_quantities_include_base'] );
	}

	/**
	 * @return void
	 */
	public function test_accumulate_legacy_option_price_row_bulkquantity_adds_base_and_usebase_flag() {
		$next = CartHandler::accumulate_legacy_option_price_row(
			array(
				'apply'          => 'bulkquantity',
				'price'          => 2,
				'quantity'       => 3,
				'base'           => 1.5,
				'usebase_price'  => 'yes',
			),
			$this->legacy_pricing_state(),
			array( 'option_prices' => array() )
		);

		$this->assertEqualsWithDelta( 7.5, (float) $next['ppom_quantities_price'], 0.0001 );
		$this->assertTrue( $next['ppom_quantities_usebaseprice'] );
	}

	/**
	 * @return void
	 */
	public function test_accumulate_legacy_option_price_row_fixedprice_overrides_org_and_order_qty() {
		$next = CartHandler::accumulate_legacy_option_price_row(
			array(
				'apply'      => 'fixedprice',
				'unitprice'  => 55,
			),
			$this->legacy_pricing_state( array( 'ppom_item_org_price' => 20 ) ),
			array( 'option_prices' => array() )
		);

		$this->assertSame( 55, (int) $next['ppom_item_org_price'] );
		$this->assertSame( 1, (int) $next['ppom_item_order_qty'] );
	}

	/**
	 * @return void
	 */
	public function test_accumulate_legacy_option_price_row_measure_multiplies_accumulator() {
		$next = CartHandler::accumulate_legacy_option_price_row(
			array(
				'apply'             => 'measure',
				'qty'               => 2,
				'price_multiplier'  => 3,
			),
			$this->legacy_pricing_state(),
			array( 'option_prices' => array() )
		);

		$this->assertSame( 6.0, (float) $next['ppomm_measures'] );
	}

	/**
	 * @return void
	 */
	public function test_accumulate_legacy_option_price_row_noop_for_unknown_apply() {
		$before = $this->legacy_pricing_state( array( 'total_option_price' => 9 ) );
		$next   = CartHandler::accumulate_legacy_option_price_row(
			array( 'apply' => 'custom_future_type' ),
			$before,
			array( 'option_prices' => array() )
		);

		$this->assertSame( $before, $next );
	}

	/**
	 * @return void
	 */
	public function test_accumulate_legacy_option_price_row_noop_for_a_non_string_apply(): void {
		$before = $this->legacy_pricing_state();
		$next   = CartHandler::accumulate_legacy_option_price_row(
			array( 'apply' => true, 'price' => -50 ),
			$before,
			array(
				'option_prices'       => array(),
				'resolved_line_price' => null,
			)
		);

		$this->assertSame( $before, $next );
	}

	/**
	 * @return void
	 */
	public function test_accumulate_legacy_option_price_row_noop_when_apply_missing() {
		$before = $this->legacy_pricing_state();
		$next   = CartHandler::accumulate_legacy_option_price_row(
			array( 'price' => 5 ),
			$before,
			array( 'option_prices' => array() )
		);

		$this->assertSame( $before, $next );
	}

	/**
	 * Regression: `Helpers::generate_cart_meta()` writes `ppom_has_quantities`
	 * as a scalar int alongside the regular meta arrays. The conversion helper
	 * must treat that sentinel as a hidden row instead of dereferencing it like
	 * an array (which previously raised "Trying to access array offset on int"
	 * via `$meta['type']` in CartHandler::add_item_meta).
	 *
	 * @return void
	 */
	public function test_convert_ppom_meta_entry_to_item_meta_row_handles_scalar_quantities_sentinel() {
		$row = CartHandler::convert_ppom_meta_entry_to_item_meta_row( 'ppom_has_quantities', 5 );

		$this->assertIsArray( $row );
		$this->assertSame( 'ppom_has_quantities', $row['name'] );
		$this->assertSame( 5, $row['value'] );
		$this->assertTrue( $row['hidden'] );
	}

	/**
	 * @return void
	 */
	public function test_convert_ppom_meta_entry_to_item_meta_row_skips_empty_display_for_text_field() {
		$row = CartHandler::convert_ppom_meta_entry_to_item_meta_row(
			'engraving',
			array(
				'name'    => 'Engraving',
				'value'   => '',
				'display' => '',
				'type'    => 'text',
			)
		);

		$this->assertNull( $row );
	}

	/**
	 * @return void
	 */
	public function test_convert_ppom_meta_entry_to_item_meta_row_keeps_named_value_row() {
		$row = CartHandler::convert_ppom_meta_entry_to_item_meta_row(
			'engraving',
			array(
				'name'    => 'Engraving',
				'value'   => 'Hello',
				'display' => 'Hello',
				'type'    => 'text',
			)
		);

		$this->assertIsArray( $row );
		$this->assertSame( 'Engraving', $row['name'] );
		$this->assertSame( 'Hello', $row['value'] );
		$this->assertFalse( $row['hidden'] );
	}

	/**
	 * Defensive: `make_meta_data()` doesn't set `type` on every branch
	 * (e.g. cropper variants). Missing `type` must not crash the loop.
	 *
	 * @return void
	 */
	public function test_convert_ppom_meta_entry_to_item_meta_row_tolerates_missing_type_key() {
		$row = CartHandler::convert_ppom_meta_entry_to_item_meta_row(
			'cropper_field',
			array(
				'name'  => 'Cropper',
				'value' => 'somefile.jpg',
			)
		);

		$this->assertIsArray( $row );
		$this->assertSame( 'Cropper', $row['name'] );
	}

	/**
	 * Edge case: when nothing is filled, `$total_qty` is 0. We still want a
	 * hidden row keyed by `ppom_has_quantities`, not a crash and not a null
	 * skip — downstream code reads this sentinel via `$cart_item meta`.
	 *
	 * @return void
	 */
	public function test_convert_ppom_meta_entry_to_item_meta_row_handles_scalar_zero_sentinel() {
		$row = CartHandler::convert_ppom_meta_entry_to_item_meta_row( 'ppom_has_quantities', 0 );

		$this->assertIsArray( $row );
		$this->assertSame( 'ppom_has_quantities', $row['name'] );
		$this->assertSame( 0, $row['value'] );
		$this->assertTrue( $row['hidden'] );
	}

	/**
	 * Filters / extensions may push string scalars (e.g. an addon flag) into
	 * the meta map. They must be handled the same way as int scalars rather
	 * than dereferenced like arrays.
	 *
	 * @return void
	 */
	public function test_convert_ppom_meta_entry_to_item_meta_row_handles_string_scalar() {
		$row = CartHandler::convert_ppom_meta_entry_to_item_meta_row( 'ppom_addon_flag', 'on' );

		$this->assertIsArray( $row );
		$this->assertSame( 'ppom_addon_flag', $row['name'] );
		$this->assertSame( 'on', $row['value'] );
		$this->assertTrue( $row['hidden'] );
	}

	/**
	 * Boolean / null scalars must also fall through the scalar-sentinel
	 * branch instead of attempting array access.
	 *
	 * @return void
	 */
	public function test_convert_ppom_meta_entry_to_item_meta_row_handles_boolean_and_null_scalars() {
		$bool_row = CartHandler::convert_ppom_meta_entry_to_item_meta_row( 'ppom_flag', true );
		$null_row = CartHandler::convert_ppom_meta_entry_to_item_meta_row( 'ppom_flag', null );

		$this->assertIsArray( $bool_row );
		$this->assertSame( true, $bool_row['value'] );
		$this->assertTrue( $bool_row['hidden'] );

		$this->assertIsArray( $null_row );
		$this->assertNull( $null_row['value'] );
		$this->assertTrue( $null_row['hidden'] );
	}

	/**
	 * "0"-as-string in a text field is a valid customer entry (e.g. quantity
	 * of zero rendered as text) and must NOT be skipped, even though plain
	 * `empty('0')` is true. That contract belongs to the `text` / `textarea`
	 * / `number` types via `should_skip_cart_meta_for_empty_display()`.
	 *
	 * @return void
	 */
	public function test_convert_ppom_meta_entry_to_item_meta_row_keeps_text_zero_value() {
		$row = CartHandler::convert_ppom_meta_entry_to_item_meta_row(
			'engraving',
			array(
				'name'    => 'Engraving',
				'value'   => '0',
				'display' => '0',
				'type'    => 'text',
			)
		);

		$this->assertIsArray( $row );
		$this->assertSame( 'Engraving', $row['name'] );
		$this->assertSame( '0', $row['value'] );
	}

	/**
	 * Non-text types (e.g. `select`) treat an empty `display` as "no choice
	 * made" and skip the row entirely.
	 *
	 * @return void
	 */
	public function test_convert_ppom_meta_entry_to_item_meta_row_skips_select_with_empty_display() {
		$row = CartHandler::convert_ppom_meta_entry_to_item_meta_row(
			'size',
			array(
				'name'    => 'Size',
				'value'   => '',
				'display' => '',
				'type'    => 'select',
			)
		);

		$this->assertNull( $row );
	}

	/**
	 * Non-scalar values must be serialised so WooCommerce can persist them
	 * onto the cart line — this matches the legacy behavior the cart pipeline
	 * has always produced.
	 *
	 * @return void
	 */
	public function test_convert_ppom_meta_entry_to_item_meta_row_json_encodes_non_scalar_value() {
		$nested = array(
			'a' => 1,
			'b' => array( 'c' => 2 ),
		);

		$row = CartHandler::convert_ppom_meta_entry_to_item_meta_row(
			'matrix_field',
			array(
				'name'    => 'Matrix',
				'value'   => $nested,
				'display' => 'Matrix display',
				'type'    => 'select',
			)
		);

		$this->assertIsArray( $row );
		$this->assertSame( 'Matrix', $row['name'] );
		$this->assertSame( wp_json_encode( $nested ), $row['value'] );
		$this->assertSame( 'Matrix display', $row['display'] );
	}

	/**
	 * Upstream-set `hidden => true` on the entry must survive through the
	 * conversion (used by quantity-bearing fields and the `hidden` field
	 * type to keep their rows out of the visible cart line).
	 *
	 * @return void
	 */
	public function test_convert_ppom_meta_entry_to_item_meta_row_preserves_hidden_flag_from_entry() {
		$row = CartHandler::convert_ppom_meta_entry_to_item_meta_row(
			'secret',
			array(
				'name'    => 'Secret',
				'value'   => 'shh',
				'display' => 'shh',
				'type'    => 'hidden',
				'hidden'  => true,
			)
		);

		$this->assertIsArray( $row );
		$this->assertSame( 'Secret', $row['name'] );
		$this->assertTrue( $row['hidden'] );
	}

	/**
	 * When `display` is omitted, it falls back to `value`. That fallback
	 * also drives the empty-display skip check, so we assert the fallback
	 * keeps a non-empty entry visible.
	 *
	 * @return void
	 */
	public function test_convert_ppom_meta_entry_to_item_meta_row_display_falls_back_to_value() {
		$row = CartHandler::convert_ppom_meta_entry_to_item_meta_row(
			'note',
			array(
				'name'  => 'Note',
				'value' => 'Hello world',
				'type'  => 'text',
			)
		);

		$this->assertIsArray( $row );
		$this->assertSame( 'Hello world', $row['display'] );
	}

	/**
	 * Non-scalar fallback display values must be serialised so WooCommerce cart
	 * rendering receives a string-safe `display` value on PHP 8.1+.
	 *
	 * @return void
	 */
	public function test_convert_ppom_meta_entry_to_item_meta_row_display_fallback_json_encodes_non_scalar_value() {
		$nested = array(
			'first'  => 'One',
			'second' => array( 'Two' ),
		);

		$row = CartHandler::convert_ppom_meta_entry_to_item_meta_row(
			'matrix_field',
			array(
				'name'  => 'Matrix',
				'value' => $nested,
				'type'  => 'text',
			)
		);

		$this->assertIsArray( $row );
		$this->assertSame( wp_json_encode( $nested ), $row['display'] );
	}

	/**
	 * Empty array entries (`make_meta_data()` produces these for cropper /
	 * image rows whose value is empty in cart context) must not crash and
	 * must produce a fall-through row keyed by the cart key — preserving
	 * legacy behavior of the original `else` branch.
	 *
	 * @return void
	 */
	public function test_convert_ppom_meta_entry_to_item_meta_row_handles_empty_array_entry() {
		$row = CartHandler::convert_ppom_meta_entry_to_item_meta_row(
			'cropper_field',
			array()
		);

		$this->assertIsArray( $row );
		$this->assertSame( 'cropper_field', $row['name'] );
	}

	/**
	 * HTML in the meta `name` would be unsafe to render as a cart-line
	 * label. The conversion helper must strip tags via `wp_strip_all_tags`,
	 * matching the prior add_item_meta() behavior.
	 *
	 * @return void
	 */
	public function test_convert_ppom_meta_entry_to_item_meta_row_strips_html_from_name() {
		$row = CartHandler::convert_ppom_meta_entry_to_item_meta_row(
			'engraving',
			array(
				'name'    => '<b onclick="x">Engraving</b>',
				'value'   => 'Hi',
				'display' => 'Hi',
				'type'    => 'text',
			)
		);

		$this->assertIsArray( $row );
		$this->assertSame( 'Engraving', $row['name'] );
	}

	/**
	 * Slashes added by WordPress' magic-quotes-style escaping should be
	 * stripped from the rendered name (legacy `stripslashes` step).
	 *
	 * @return void
	 */
	public function test_convert_ppom_meta_entry_to_item_meta_row_unescapes_slashes_in_name() {
		$row = CartHandler::convert_ppom_meta_entry_to_item_meta_row(
			'engraving',
			array(
				'name'    => "Customer\\'s note",
				'value'   => 'Hi',
				'display' => 'Hi',
				'type'    => 'text',
			)
		);

		$this->assertIsArray( $row );
		$this->assertSame( "Customer's note", $row['name'] );
	}

	/**
	 * The `ppom_show_option_price_cart` filter, when truthy, appends a
	 * formatted price to the meta value. This proves the conversion helper
	 * still honors the legacy filter contract through the new code path.
	 *
	 * @return void
	 */
	public function test_convert_ppom_meta_entry_to_item_meta_row_appends_price_when_filter_enabled() {
		add_filter( 'ppom_show_option_price_cart', '__return_true' );

		try {
			$row = CartHandler::convert_ppom_meta_entry_to_item_meta_row(
				'engraving',
				array(
					'name'    => 'Engraving',
					'value'   => 'Hello',
					'display' => 'Hello',
					'type'    => 'text',
					'price'   => 5,
				)
			);
		} finally {
			remove_filter( 'ppom_show_option_price_cart', '__return_true' );
		}

		$this->assertIsArray( $row );
		$this->assertStringContainsString( 'Hello', $row['value'] );
		// Format-agnostic: only assert the numeric part survived in the suffix.
		$this->assertStringContainsString( '5', $row['value'] );
		$this->assertNotSame( 'Hello', $row['value'] );
	}

	/**
	 * Without a `name` key, the entry falls through to the second branch and
	 * uses the cart key itself as the row name — preserving the original
	 * `else` branch of the legacy loop.
	 *
	 * @return void
	 */
	public function test_convert_ppom_meta_entry_to_item_meta_row_uses_key_when_name_missing() {
		$row = CartHandler::convert_ppom_meta_entry_to_item_meta_row(
			'fallback_key',
			array(
				'value'   => 'something',
				'display' => 'something',
				'type'    => 'text',
			)
		);

		$this->assertIsArray( $row );
		$this->assertSame( 'fallback_key', $row['name'] );
		$this->assertFalse( $row['hidden'] );
	}

	/**
	 * Regression: PHPUnit upgrades scalar→array access into a real failure,
	 * so calling the helper with the documented sentinel shape must not
	 * raise any PHP warnings/notices. This asserts the bug we fixed (the
	 * "Trying to access array offset on int" notice from CartHandler.php:632)
	 * stays fixed even if the conversion logic is later refactored.
	 *
	 * @return void
	 */
	public function test_convert_ppom_meta_entry_to_item_meta_row_does_not_warn_on_scalar() {
		$caught = null;
		set_error_handler( function ( $errno, $errstr ) use ( &$caught ) {
			$caught = compact( 'errno', 'errstr' );
			return true;
		} );

		try {
			CartHandler::convert_ppom_meta_entry_to_item_meta_row( 'ppom_has_quantities', 5 );
		} finally {
			restore_error_handler();
		}

		$this->assertNull(
			$caught,
			$caught
				? sprintf( 'Got unexpected PHP notice: [%d] %s', $caught['errno'], $caught['errstr'] )
				: ''
		);
	}

	/**
	 * Computes the price from the selected field when the option price is missing,
	 * ensuring that the cart fee is updated correctly.
	 *
	 * @return void
	 */
	public function test_update_cart_fees_computes_price_from_fields_when_option_price_missing() {
		$product    = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$product_id = $product->get_id();

		$meta_id = $this->insert_ppom_meta(
			array(
				$this->build_select_field(
					'size',
					'Size',
					array(
						array( 'option' => 'Small', 'price' => '' ),
						array( 'option' => 'Large', 'price' => '5.00' ),
					)
				),
			),
			$product_id
		);

		$cart_items = array(
			'data'         => $product,
			'variation_id' => 0,
			'quantity'     => 1,
		);

		$values = array(
			'ppom' => array(
				'fields' => array(
					'id'   => (string) $meta_id,
					'size' => 'Large',
				),
			),
		);

		$result = CartHandler::update_cart_fees( $cart_items, $values );

		$this->assertSame( 15.0, (float) $result['data']->get_price() );
	}

	/**
	 * Builds a cart item carrying legacy `ppom_option_price` rows.
	 *
	 * @param int   $product_id Product the line refers to.
	 * @param array $options    Option price rows.
	 * @param int   $quantity   Cart line quantity.
	 *
	 * @return array
	 */
	private function option_price_cart_item( $product_id, array $options, $quantity = 1 ) {
		return array(
			'product_id' => $product_id,
			'quantity'   => $quantity,
			'ppom'       => array(
				'ppom_option_price' => wp_json_encode( $options ),
			),
		);
	}

	/**
	 * Prices carts the legacy way for the rest of the test; the test case restores hooks afterwards.
	 *
	 * @return void
	 */
	private function use_legacy_price_mode(): void {
		add_filter(
			'ppom_price_mode',
			static function (): string {
				return 'legacy';
			}
		);
	}

	/**
	 * Cart line of a 10.00 product whose one-time Extras checkbox has the given options selected.
	 *
	 * @param list<array{option: string, price: string, id: string}> $options  Saved Extras options.
	 * @param list<string>                                           $selected Labels the shopper ticked.
	 * @param int                                                    $quantity Cart line quantity.
	 *
	 * @return array{product_id: int, quantity: int, ppom: array{ppom_option_price: string, fields: array{id: string, extras: list<string>}}}
	 */
	private function onetime_extras_cart_item( array $options, array $selected, int $quantity = 1 ): array {
		$product = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$meta_id = $this->insert_ppom_meta(
			array( $this->build_checkbox_field( 'extras', 'Extras', $options, array( 'onetime' => 'on' ) ) ),
			$product->get_id()
		);

		$cart_item                   = $this->option_price_cart_item( $product->get_id(), array(), $quantity );
		$cart_item['ppom']['fields'] = array(
			'id'     => (string) $meta_id,
			'extras' => $selected,
		);

		return $cart_item;
	}

	/**
	 * Cart double for add_fixed_fee(): one line, fees recorded instead of totalled.
	 *
	 * @param array<string, mixed> $item Cart item.
	 *
	 * @return object{fees: list<array{name: string, amount: float, taxable: bool}>}
	 */
	private function fee_recording_cart( array $item ): object {
		return new class( $item ) {
			/**
			 * @var list<array{name: string, amount: float, taxable: bool}>
			 */
			public $fees = array();

			/**
			 * @var array<string, mixed>
			 */
			private $item;

			/**
			 * @param array<string, mixed> $item Cart item.
			 */
			public function __construct( array $item ) {
				$this->item = $item;
			}

			/**
			 * @return array<string, array<string, mixed>>
			 */
			public function get_cart(): array {
				return array( 'line' => $this->item );
			}

			/**
			 * @param string $name    Fee name.
			 * @param mixed  $amount  Fee amount.
			 * @param bool   $taxable Whether the fee is taxable.
			 */
			public function add_fee( string $name, $amount, bool $taxable = false ): void {
				$this->fees[] = array(
					'name'    => $name,
					'amount'  => (float) $amount,
					'taxable' => $taxable,
				);
			}
		};
	}

	/**
	 * Legacy line price of a 10.00 product carrying the given fields and posted rows.
	 *
	 * @param list<array<string, mixed>> $fields      Saved field definitions.
	 * @param array<string, mixed>       $values      Submitted field values, without the group id.
	 * @param list<array<string, mixed>> $posted_rows Posted `ppom_option_price` rows.
	 *
	 * @return float
	 */
	private function legacy_line_price( array $fields, array $values, array $posted_rows ): float {
		$product = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$meta_id = $this->insert_ppom_meta( $fields, $product->get_id() );

		$result = CartHandler::update_cart_fees(
			array(
				'data'         => $product,
				'variation_id' => 0,
				'quantity'     => 1,
			),
			array(
				'ppom' => array(
					'fields'            => array( 'id' => (string) $meta_id ) + $values,
					'ppom_option_price' => wp_json_encode( $posted_rows ),
				),
			)
		);

		return (float) $result['data']->get_price();
	}

	/**
	 * @return void
	 */
	public function test_fixed_fee_charges_a_selected_option_missing_from_the_posted_rows() {
		$item = $this->onetime_extras_cart_item(
			array( array( 'option' => 'Gift wrap', 'price' => '3', 'id' => 'gift_wrap' ) ),
			array( 'Gift wrap' )
		);
		$item['ppom']['ppom_option_price'] = wp_json_encode( array( array( 'apply' => 'variable', 'price' => '0' ) ) );

		$cart = $this->fee_recording_cart( $item );
		CartHandler::add_fixed_fee( $cart );

		$this->assertSame( array( 3.0 ), wp_list_pluck( $cart->fees, 'amount' ) );
	}

	/**
	 * @return void
	 */
	public function test_fixed_fee_of_a_text_field_is_its_saved_price_not_the_posted_amount() {
		$product = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$meta_id = $this->insert_ppom_meta(
			array(
				$this->build_text_field(
					'engraving',
					'Engraving',
					array(
						'price'   => '10',
						'onetime' => 'on',
					)
				),
			),
			$product->get_id()
		);

		$item                   = $this->option_price_cart_item(
			$product->get_id(),
			array(
				array(
					'apply'         => 'onetime',
					'price'         => '0.01',
					'label'         => 'Engraving',
					'product_title' => 'Product',
				),
			)
		);
		$item['ppom']['fields'] = array(
			'id'        => (string) $meta_id,
			'engraving' => 'Hello',
		);

		$cart = $this->fee_recording_cart( $item );
		CartHandler::add_fixed_fee( $cart );

		$this->assertSame( array( 10.0 ), wp_list_pluck( $cart->fees, 'amount' ) );
	}

	/**
	 * @return void
	 */
	public function test_fixed_fee_skips_a_conditionally_hidden_field() {
		$item = $this->onetime_extras_cart_item(
			array( array( 'option' => 'Gift wrap', 'price' => '3', 'id' => 'gift_wrap' ) ),
			array( 'Gift wrap' )
		);
		$item['ppom']['conditionally_hidden'] = 'extras';
		$item['ppom']['ppom_option_price']    = wp_json_encode(
			array(
				array(
					'apply'         => 'onetime',
					'price'         => '3',
					'label'         => 'Gift wrap',
					'product_title' => 'Product',
					'data_name'     => 'extras',
					'option_id'     => 'gift_wrap',
				),
			)
		);

		$cart = $this->fee_recording_cart( $item );
		CartHandler::add_fixed_fee( $cart );

		$this->assertSame( array(), $cart->fees );
	}

	/**
	 * @return void
	 */
	public function test_update_cart_fees_charges_a_selected_option_missing_from_the_posted_rows() {
		$price = $this->legacy_line_price(
			array(
				$this->build_select_field(
					'size',
					'Size',
					array( array( 'option' => 'Large', 'price' => '5', 'id' => 'large' ) )
				),
			),
			array( 'size' => 'Large' ),
			array( array( 'apply' => 'variable', 'price' => '0' ) )
		);

		$this->assertSame( 15.0, $price );
	}

	/**
	 * @return void
	 */
	public function test_update_cart_fees_ignores_a_posted_row_with_a_non_string_apply(): void {
		$price = $this->legacy_line_price(
			array( $this->build_text_field( 'engraving', 'Engraving', array( 'price' => '4' ) ) ),
			array(),
			array(
				array(
					'apply' => true,
					'price' => -10,
				),
			)
		);

		$this->assertSame( 10.0, $price );
	}

	/**
	 * @return void
	 */
	public function test_update_cart_fees_ignores_a_hidden_matrix_named_by_a_non_string_data_name(): void {
		$product = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$meta_id = $this->insert_ppom_meta(
			array( $this->build_price_matrix_field( 'matrix', array( array( 'option' => '1-10', 'price' => '20' ) ) ) ),
			$product->get_id()
		);

		$result = CartHandler::update_cart_fees(
			array(
				'data'         => $product,
				'variation_id' => 0,
				'quantity'     => 1,
			),
			array(
				'ppom' => array(
					'fields'               => array( 'id' => (string) $meta_id ),
					'conditionally_hidden' => 'matrix',
					'ppom_option_price'    => wp_json_encode(
						array(
							array(
								'apply'     => 'matrix',
								'data_name' => true,
							),
						)
					),
				),
			)
		);

		$this->assertSame( 10.0, (float) $result['data']->get_price() );
	}

	/**
	 * @return void
	 */
	public function test_get_price_matrix_chunk_matches_only_an_exact_data_name(): void {
		$product = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$this->insert_ppom_meta(
			array( $this->build_price_matrix_field( 'matrix', array( array( 'option' => '1-10', 'price' => '20' ) ) ) ),
			$product->get_id()
		);

		$this->assertSame( '', Helpers::get_price_matrix_chunk( $product, array( array( 'apply' => 'matrix', 'data_name' => true ) ), 1 ) );
		$this->assertNotEmpty( Helpers::get_price_matrix_chunk( $product, array( array( 'apply' => 'matrix', 'data_name' => 'matrix' ) ), 1 ) );
	}

	/**
	 * @return void
	 */
	public function test_update_cart_fees_prices_a_text_field_from_its_saved_price() {
		$price = $this->legacy_line_price(
			array( $this->build_text_field( 'engraving', 'Engraving', array( 'price' => '4' ) ) ),
			array( 'engraving' => 'Hello' ),
			array(
				array(
					'apply' => 'variable',
					'price' => '-15',
				),
			)
		);

		$this->assertSame( 14.0, $price );
	}

	/**
	 * @return void
	 */
	public function test_update_cart_fees_prices_quantities_from_saved_options() {
		$price = $this->legacy_line_price(
			array(
				$this->build_quantities_field(
					'sizes',
					'Sizes',
					array( array( 'option' => 'Small', 'price' => '4', 'id' => 'small' ) )
				),
			),
			array( 'sizes' => array( 'Small' => '3' ) ),
			array(
				array(
					'apply'    => 'quantities',
					'label'    => 'Small',
					'price'    => '0.01',
					'quantity' => '3',
					'include'  => 'on',
				),
			)
		);

		$this->assertSame( 22.0, $price );
	}

	/**
	 * @return void
	 */
	public function test_update_cart_fees_prices_bulk_quantity_from_the_saved_tier() {
		$price = $this->legacy_line_price(
			array(
				array(
					'type'      => 'bulkquantity',
					'title'     => 'Bulk',
					'data_name' => 'bulk',
					'options'   => wp_json_encode(
						array(
							array(
								'Quantity Range' => '1-10',
								'Base Price'     => '5',
								'Red'            => '2',
							),
						)
					),
				),
			),
			array(
				'bulk' => array(
					'option' => 'Red',
					'qty'    => '4',
				),
			),
			array(
				array(
					'apply'    => 'bulkquantity',
					'label'    => 'Red',
					'price'    => '0',
					'base'     => '0',
					'quantity' => '4',
				),
			)
		);

		$this->assertSame( 13.0, $price );
	}

	/**
	 * @return void
	 */
	public function test_update_cart_fees_ignores_a_posted_fixed_price_unit_price() {
		$this->assertFalse( function_exists( 'PPOM_FPP' ), 'Fixed Price packages are priced by PPOM Pro, which this suite does not load.' );

		$price = $this->legacy_line_price(
			array(
				array(
					'type'      => 'fixedprice',
					'title'     => 'Pack',
					'data_name' => 'pack',
					'options'   => array(
						array(
							'option' => '10',
							'price'  => '50',
						),
					),
				),
			),
			array( 'pack' => '10' ),
			array(
				array(
					'apply'     => 'fixedprice',
					'price'     => '0',
					'unitprice' => '0.01',
					'quantity'  => '10',
				),
			)
		);

		$this->assertSame( 10.0, $price );
	}

	/**
	 * @return void
	 */
	public function test_update_cart_fees_scales_the_price_by_the_saved_measure_multiplier() {
		$price = $this->legacy_line_price(
			array(
				array(
					'type'             => 'measure',
					'title'            => 'Length',
					'data_name'        => 'length',
					'price-multiplier' => '2',
				),
			),
			array( 'length' => '5' ),
			array(
				array(
					'apply'            => 'measure',
					'qty'              => '5',
					'use_units'        => 'no',
					'price_multiplier' => '0.001',
				),
			)
		);

		$this->assertSame( 100.0, $price );
	}

	/**
	 * @return void
	 */
	public function test_update_cart_fees_charges_the_saved_file_cost_per_upload() {
		$price = $this->legacy_line_price(
			array( array( 'type' => 'file', 'title' => 'Artwork', 'data_name' => 'artwork', 'file_cost' => '3' ) ),
			array(
				'artwork' => array(
					'f1' => array( 'org' => 'front.png' ),
					'f2' => array( 'org' => 'back.png' ),
				),
			),
			array(
				array(
					'apply'     => 'variable',
					'price'     => '0.01',
					'data_name' => 'artwork',
				),
			)
		);

		$this->assertSame( 16.0, $price );
	}

	/**
	 * @return void
	 */
	public function test_update_cart_fees_charges_the_saved_cropper_upload_cost() {
		$price = $this->legacy_line_price(
			array( $this->build_cropper_field( 'crop', 'Crop', array(), array( 'file_cost' => '2' ) ) ),
			array( 'crop' => array( 'f1' => array( 'org' => 'photo.jpg' ) ) ),
			array()
		);

		$this->assertSame( 12.0, $price );
	}

	/**
	 * @return void
	 */
	public function test_fixed_fee_charges_the_saved_file_cost_per_upload() {
		$product = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$meta_id = $this->insert_ppom_meta(
			array(
				array(
					'type'      => 'file',
					'title'     => 'Artwork',
					'data_name' => 'artwork',
					'file_cost' => '3',
					'onetime'   => 'on',
				),
			),
			$product->get_id()
		);

		$item                   = $this->option_price_cart_item( $product->get_id(), array() );
		$item['ppom']['fields'] = array(
			'id'      => (string) $meta_id,
			'artwork' => array(
				'f1' => array( 'org' => 'front.png' ),
				'f2' => array( 'org' => 'back.png' ),
			),
		);

		$cart = $this->fee_recording_cart( $item );
		CartHandler::add_fixed_fee( $cart );

		$this->assertSame( array( 6.0 ), wp_list_pluck( $cart->fees, 'amount' ) );
	}

	/**
	 * @return void
	 */
	public function test_update_cart_fees_charges_the_selected_cropper_viewport_and_upload() {
		$price = $this->legacy_line_price(
			array(
				$this->build_cropper_field(
					'crop',
					'Crop',
					array(
						array( 'option' => 'Square', 'price' => '5', 'id' => 'square' ),
						array( 'option' => 'Wide', 'price' => '9', 'id' => 'wide' ),
					),
					array( 'file_cost' => '2' )
				),
			),
			array(
				'crop' => array(
					'ratio' => 'square',
					'f1'    => array( 'org' => 'photo.jpg' ),
				),
			),
			array()
		);

		$this->assertSame( 17.0, $price );
	}

	/**
	 * Audio fields post the chosen track as JSON; a radio posts one, a checkbox several.
	 *
	 * @return void
	 */
	public function test_update_cart_fees_charges_the_selected_audio_tracks() {
		$first  = array( 'id' => '11', 'title' => 'Track A', 'price' => '4' );
		$second = array( 'id' => '12', 'title' => 'Track B', 'price' => '6' );
		$fields = array(
			array(
				'type'      => 'audio',
				'title'     => 'Music',
				'data_name' => 'music',
				'audio'     => array( $first, $second ),
			),
		);

		$radio    = $this->legacy_line_price( $fields, array( 'music' => array( (string) wp_json_encode( $first ) ) ), array() );
		$checkbox = $this->legacy_line_price( $fields, array( 'music' => array( (string) wp_json_encode( $first ), (string) wp_json_encode( $second ) ) ), array() );

		$this->assertSame( array( 14.0, 20.0 ), array( $radio, $checkbox ) );
	}

	/**
	 * @return void
	 */
	public function test_update_cart_fees_charges_a_priced_color_field() {
		$price = $this->legacy_line_price(
			array( array( 'type' => 'color', 'title' => 'Colour', 'data_name' => 'colour', 'price' => '4' ) ),
			array( 'colour' => '#ff0000' ),
			array()
		);

		$this->assertSame( 14.0, $price );
	}

	/**
	 * @return void
	 */
	public function test_update_cart_fees_charges_a_priced_jquery_date_field() {
		$price = $this->legacy_line_price(
			array(
				array(
					'type'      => 'date',
					'title'     => 'Delivery',
					'data_name' => 'delivery',
					'price'     => '3',
					'jquery_dp' => 'on',
				),
			),
			array( 'delivery' => '2026-12-24' ),
			array()
		);

		$this->assertSame( 13.0, $price );
	}

	/**
	 * Option ids are editable, so one option's id may equal another option's label.
	 *
	 * @return void
	 */
	public function test_update_cart_fees_matches_select_options_by_label_only() {
		$price = $this->legacy_line_price(
			array(
				$this->build_select_field(
					'size',
					'Size',
					array(
						array( 'option' => 'large', 'price' => '1', 'id' => 'opt_a' ),
						array( 'option' => 'Huge', 'price' => '5', 'id' => 'large' ),
					)
				),
			),
			array( 'size' => 'large' ),
			array()
		);

		$this->assertSame( 11.0, $price );
	}

	/**
	 * Image fields post the chosen image as JSON, not as its title.
	 *
	 * @return void
	 */
	public function test_update_cart_fees_charges_a_selected_image() {
		$red   = array(
			'id'    => 'red',
			'title' => 'Red',
			'price' => '5',
		);
		$price = $this->legacy_line_price(
			array(
				array(
					'type'      => 'image',
					'title'     => 'Colour',
					'data_name' => 'colour',
					'images'    => array( $red ),
				),
			),
			array( 'colour' => (string) wp_json_encode( $red ) ),
			array()
		);

		$this->assertSame( 15.0, $price );
	}

	/**
	 * @return void
	 */
	public function test_update_cart_fees_prices_select_quantity_from_the_saved_option() {
		$price = $this->legacy_line_price(
			array(
				array(
					'type'      => 'selectqty',
					'title'     => 'Colour',
					'data_name' => 'colour',
					'options'   => array( array( 'option' => 'Red', 'price' => '4', 'id' => 'red' ) ),
				),
			),
			array(
				'colour' => array(
					'option' => 'Red',
					'qty'    => '3',
				),
			),
			array(
				array(
					'apply'    => 'quantities',
					'price'    => '0.01',
					'quantity' => '3',
					'include'  => 'on',
				),
			)
		);

		$this->assertSame( 22.0, $price );
	}

	/**
	 * @return void
	 */
	public function test_update_cart_fees_prices_variation_quantity_matrix_cells_from_saved_prices() {
		$price = $this->legacy_line_price(
			array(
				array(
					'type'        => 'vqmatrix',
					'title'       => 'Matrix',
					'data_name'   => 'matrix',
					'options'     => array( array( 'option' => 'Red', 'option_id' => 'red', 'price' => '2' ) ),
					'row_options' => array( array( 'option' => 'Small', 'option_id' => 'small' ) ),
				),
			),
			array( 'matrix' => array( 'Red-Small' => '3' ) ),
			array(
				array(
					'apply'    => 'quantities',
					'label'    => 'Red-Small',
					'price'    => '0.01',
					'quantity' => '3',
					'include'  => 'on',
				),
			)
		);

		$this->assertSame( 16.0, $price );
	}

	/**
	 * @return void
	 */
	public function test_update_cart_fees_prices_a_quantities_pack_from_saved_prices() {
		$price = $this->legacy_line_price(
			array(
				array(
					'type'      => 'qtypack',
					'title'     => 'Pack',
					'data_name' => 'pack',
					'options'   => array( array( 'option' => 'Mug', 'price' => '2' ) ),
				),
			),
			array( 'pack' => array( 'Mug' => '5' ) ),
			array(
				array(
					'apply' => 'variable',
					'price' => '0.01',
					'label' => 'Pack',
				),
			)
		);

		$this->assertSame( 20.0, $price );
	}

	/**
	 * @return void
	 */
	public function test_legacy_cart_quantity_shows_the_submitted_quantities() {
		$product = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$meta_id = $this->insert_ppom_meta(
			array(
				$this->build_quantities_field(
					'sizes',
					'Sizes',
					array(
						array( 'option' => 'Small', 'id' => 'small' ),
						array( 'option' => 'Large', 'id' => 'large' ),
					)
				),
			),
			$product->get_id()
		);

		$this->initialize_woocommerce_checkout_context();
		$key = WC()->cart->add_to_cart( $product->get_id(), 1 );

		WC()->cart->cart_contents[ $key ]['ppom'] = array(
			'fields'            => array(
				'id'    => (string) $meta_id,
				'sizes' => array(
					'Small' => '3',
					'Large' => '4',
				),
			),
			'ppom_option_price' => wp_json_encode(
				array(
					array(
						'apply'    => 'quantities',
						'quantity' => '99',
						'include'  => '',
					),
				)
			),
		);

		$this->assertSame( '<span class="ppom-cart-quantity">7</span>', CartHandler::control_cart_quantity_legacy( '1', $key ) );
	}

	/**
	 * @return void
	 */
	public function test_legacy_cart_quantity_ignores_a_posted_row_with_a_non_string_apply(): void {
		$product = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$meta_id = $this->insert_ppom_meta(
			array( $this->build_text_field( 'engraving', 'Engraving', array( 'price' => '4' ) ) ),
			$product->get_id()
		);

		$this->initialize_woocommerce_checkout_context();
		$key = WC()->cart->add_to_cart( $product->get_id(), 1 );

		WC()->cart->cart_contents[ $key ]['ppom'] = array(
			'fields'            => array( 'id' => (string) $meta_id ),
			'ppom_option_price' => wp_json_encode(
				array(
					array(
						'apply'    => true,
						'quantity' => '99',
						'include'  => '',
					),
				)
			),
		);

		$this->assertSame( '1', CartHandler::control_cart_quantity_legacy( '1', $key ) );
	}

	/**
	 * @return void
	 */
	public function test_item_subtotal_untouched_in_modern_price_mode() {
		$cart_item = $this->onetime_extras_cart_item(
			array( array( 'option' => 'Gift wrap', 'price' => '3', 'id' => 'gift_wrap' ) ),
			array( 'Gift wrap' )
		);

		$this->assertSame( 'original', CartHandler::item_subtotal( 'original', $cart_item, 'cart-key' ) );
	}

	/**
	 * Another product's add request posts its own hidden list, which must not reach this line.
	 *
	 * @return void
	 */
	public function test_fixed_fee_ignores_the_hidden_list_of_another_request() {
		$item = $this->onetime_extras_cart_item(
			array( array( 'option' => 'Gift wrap', 'price' => '3', 'id' => 'gift_wrap' ) ),
			array( 'Gift wrap' )
		);

		$_POST['ppom']['conditionally_hidden'] = 'extras';
		$cart                                  = $this->fee_recording_cart( $item );
		CartHandler::add_fixed_fee( $cart );

		$this->assertSame( array( 3.0 ), wp_list_pluck( $cart->fees, 'amount' ) );
	}

	/**
	 * @return void
	 */
	public function test_fixed_fee_keeps_a_line_field_hidden_when_another_request_shows_it() {
		$item                                 = $this->onetime_extras_cart_item(
			array( array( 'option' => 'Gift wrap', 'price' => '3', 'id' => 'gift_wrap' ) ),
			array( 'Gift wrap' )
		);
		$item['ppom']['conditionally_hidden'] = 'extras';

		$_POST['ppom']['conditionally_hidden'] = '';
		$cart                                  = $this->fee_recording_cart( $item );
		CartHandler::add_fixed_fee( $cart );

		$this->assertSame( array(), $cart->fees );
	}

	/**
	 * Regression: every selected fixed-fee option must be added to the cart line
	 * subtotal, not just the last one.
	 *
	 * @return void
	 */
	public function test_item_subtotal_sums_every_onetime_option_price() {
		$this->use_legacy_price_mode();
		$cart_item = $this->onetime_extras_cart_item(
			array(
				array( 'option' => 'Gift wrap', 'price' => '3', 'id' => 'gift_wrap' ),
				array( 'option' => 'Candles', 'price' => '5', 'id' => 'candles' ),
				array( 'option' => 'Card', 'price' => '9', 'id' => 'card' ),
			),
			array( 'Gift wrap', 'Candles', 'Card' )
		);

		$subtotal = CartHandler::item_subtotal( 'original', $cart_item, 'cart-key' );

		$this->assertSame( Helpers::price( 27 ), $subtotal );
	}

	/**
	 * Posted fixed-fee rows are untrusted, so without a saved field behind them they add nothing.
	 *
	 * @return void
	 */
	public function test_item_subtotal_ignores_posted_fixed_fee_rows_without_a_saved_field() {
		$this->use_legacy_price_mode();
		$product = $this->create_simple_product( array( 'regular_price' => '10' ) );

		$cart_item = $this->option_price_cart_item(
			$product->get_id(),
			array(
				array( 'price' => '5', 'discount' => '2', 'apply' => 'onetime' ),
				array( 'price' => '3', 'apply' => 'onetime' ),
			)
		);

		$this->assertSame( 'original', CartHandler::item_subtotal( 'original', $cart_item, 'cart-key' ) );
	}

	/**
	 * @return void
	 */
	public function test_item_subtotal_multiplies_only_the_base_price_by_quantity() {
		$this->use_legacy_price_mode();
		$cart_item = $this->onetime_extras_cart_item(
			array(
				array( 'option' => 'Gift wrap', 'price' => '3', 'id' => 'gift_wrap' ),
				array( 'option' => 'Candles', 'price' => '5', 'id' => 'candles' ),
			),
			array( 'Gift wrap', 'Candles' ),
			2
		);

		$subtotal = CartHandler::item_subtotal( 'original', $cart_item, 'cart-key' );

		$this->assertSame( Helpers::price( 28 ), $subtotal );
	}

	/**
	 * @return void
	 */
	public function test_item_subtotal_left_untouched_when_no_onetime_option_selected() {
		$this->use_legacy_price_mode();
		$product    = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$product_id = $product->get_id();

		$cart_item = $this->option_price_cart_item(
			$product_id,
			array(
				array( 'price' => '3', 'apply' => 'variable' ),
				array( 'price' => '5', 'apply' => 'quantities' ),
			)
		);

		$this->assertSame( 'original', CartHandler::item_subtotal( 'original', $cart_item, 'cart-key' ) );
	}

	/**
	 * Regression: a tampered cart payload must not inflate the displayed subtotal —
	 * fixed-fee amounts are re-read from the saved field meta.
	 *
	 * @return void
	 */
	public function test_item_subtotal_ignores_payload_amount_when_option_resolves_from_field_meta() {
		$this->use_legacy_price_mode();
		$product    = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$product_id = $product->get_id();

		$meta_id = $this->insert_ppom_meta(
			array(
				$this->build_checkbox_field(
					'extras',
					'Extras',
					array(
						array( 'option' => 'Gift wrap', 'price' => '3', 'id' => 'gift_wrap' ),
						array( 'option' => 'Candles', 'price' => '5', 'id' => 'candles' ),
					),
					array( 'onetime' => 'on' )
				),
			),
			$product_id
		);

		$cart_item = $this->option_price_cart_item(
			$product_id,
			array(
				array( 'price' => '9999', 'apply' => 'onetime', 'data_name' => 'extras', 'option_id' => 'gift_wrap' ),
				array( 'price' => '9999', 'apply' => 'onetime', 'data_name' => 'extras', 'option_id' => 'candles' ),
			)
		);

		$cart_item['ppom']['fields'] = array(
			'id'     => (string) $meta_id,
			'extras' => array( 'Gift wrap', 'Candles' ),
		);

		$subtotal = CartHandler::item_subtotal( 'original', $cart_item, 'cart-key' );

		$this->assertSame( Helpers::price( 18 ), $subtotal );
	}

	/**
	 * Regression: a group that is not attached to this product must not price its line,
	 * even though the group id travels in the cart payload.
	 *
	 * @return void
	 */
	public function test_item_subtotal_ignores_field_group_not_attached_to_the_product() {
		$this->use_legacy_price_mode();
		$product     = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$other_group = $this->insert_ppom_meta(
			array(
				$this->build_checkbox_field(
					'extras',
					'Extras',
					array( array( 'option' => 'Gold leaf', 'price' => '500', 'id' => 'gold_leaf' ) ),
					array( 'onetime' => 'on' )
				),
			)
		);

		$cart_item = $this->option_price_cart_item(
			$product->get_id(),
			array(
				array( 'price' => '500', 'apply' => 'onetime', 'data_name' => 'extras', 'option_id' => 'gold_leaf' ),
			)
		);

		$cart_item['ppom']['fields'] = array(
			'id'     => (string) $other_group,
			'extras' => array( 'Gold leaf' ),
		);

		$this->assertSame( 'original', CartHandler::item_subtotal( 'original', $cart_item, 'cart-key' ) );
	}

	/**
	 * Regression: `apply` on the row cannot promote a field the admin never configured
	 * as a fixed fee.
	 *
	 * @return void
	 */
	public function test_item_subtotal_ignores_option_whose_field_is_not_a_fixed_fee() {
		$this->use_legacy_price_mode();
		$product    = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$product_id = $product->get_id();

		$meta_id = $this->insert_ppom_meta(
			array(
				$this->build_checkbox_field(
					'extras',
					'Extras',
					array( array( 'option' => 'Gift wrap', 'price' => '3', 'id' => 'gift_wrap' ) )
				),
			),
			$product_id
		);

		$cart_item = $this->option_price_cart_item(
			$product_id,
			array(
				array( 'price' => '3', 'apply' => 'onetime', 'data_name' => 'extras', 'option_id' => 'gift_wrap' ),
			)
		);

		$cart_item['ppom']['fields'] = array(
			'id'     => (string) $meta_id,
			'extras' => array( 'Gift wrap' ),
		);

		$this->assertSame( 'original', CartHandler::item_subtotal( 'original', $cart_item, 'cart-key' ) );
	}

	/**
	 * Regression: only options the shopper actually selected may be charged into the
	 * displayed subtotal.
	 *
	 * @return void
	 */
	public function test_item_subtotal_ignores_option_the_shopper_did_not_select() {
		$this->use_legacy_price_mode();
		$product    = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$product_id = $product->get_id();

		$meta_id = $this->insert_ppom_meta(
			array(
				$this->build_checkbox_field(
					'extras',
					'Extras',
					array(
						array( 'option' => 'Gift wrap', 'price' => '3', 'id' => 'gift_wrap' ),
						array( 'option' => 'Gold leaf', 'price' => '500', 'id' => 'gold_leaf' ),
					),
					array( 'onetime' => 'on' )
				),
			),
			$product_id
		);

		$cart_item = $this->option_price_cart_item(
			$product_id,
			array(
				array( 'price' => '3', 'apply' => 'onetime', 'data_name' => 'extras', 'option_id' => 'gift_wrap' ),
				array( 'price' => '3', 'apply' => 'onetime', 'data_name' => 'extras', 'option_id' => 'gold_leaf' ),
			)
		);

		$cart_item['ppom']['fields'] = array(
			'id'     => (string) $meta_id,
			'extras' => array( 'Gift wrap' ),
		);

		$subtotal = CartHandler::item_subtotal( 'original', $cart_item, 'cart-key' );

		$this->assertSame( Helpers::price( 13 ), $subtotal );
	}

	/**
	 * Regression: a configured per-option discount is the amount the product page
	 * charges, so the cart line has to show it too.
	 *
	 * @return void
	 */
	public function test_item_subtotal_uses_saved_discount_for_resolved_option() {
		$this->use_legacy_price_mode();
		$product    = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$product_id = $product->get_id();

		$meta_id = $this->insert_ppom_meta(
			array(
				$this->build_checkbox_field(
					'extras',
					'Extras',
					array( array( 'option' => 'Gift wrap', 'price' => '5', 'discount' => '2', 'id' => 'gift_wrap' ) ),
					array( 'onetime' => 'on' )
				),
			),
			$product_id
		);

		$cart_item = $this->option_price_cart_item(
			$product_id,
			array(
				array( 'price' => '2', 'apply' => 'onetime', 'data_name' => 'extras', 'option_id' => 'gift_wrap' ),
			)
		);

		$cart_item['ppom']['fields'] = array(
			'id'     => (string) $meta_id,
			'extras' => array( 'Gift wrap' ),
		);

		$subtotal = CartHandler::item_subtotal( 'original', $cart_item, 'cart-key' );

		$this->assertSame( Helpers::price( 12 ), $subtotal );
	}

	/**
	 * Regression: zeroing the payload amount must not hide a configured fixed fee from
	 * the displayed subtotal.
	 *
	 * @return void
	 */
	public function test_item_subtotal_resolves_fee_even_when_payload_amount_is_zero() {
		$this->use_legacy_price_mode();
		$product    = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$product_id = $product->get_id();

		$meta_id = $this->insert_ppom_meta(
			array(
				$this->build_checkbox_field(
					'extras',
					'Extras',
					array( array( 'option' => 'Gift wrap', 'price' => '3', 'id' => 'gift_wrap' ) ),
					array( 'onetime' => 'on' )
				),
			),
			$product_id
		);

		$cart_item = $this->option_price_cart_item(
			$product_id,
			array(
				array( 'price' => '0', 'apply' => 'onetime', 'data_name' => 'extras', 'option_id' => 'gift_wrap' ),
			)
		);

		$cart_item['ppom']['fields'] = array(
			'id'     => (string) $meta_id,
			'extras' => array( 'Gift wrap' ),
		);

		$subtotal = CartHandler::item_subtotal( 'original', $cart_item, 'cart-key' );

		$this->assertSame( Helpers::price( 13 ), $subtotal );
	}

	/**
	 * Creates a product with one Quantities field and returns the add-to-cart payload for it.
	 *
	 * @param string               $option_price      Price of the single Quantities option.
	 * @param array<string, mixed> $field_extra       Extra Quantities field settings.
	 * @param bool                 $sold_individually Whether the product is sold individually.
	 *
	 * @return array{product_id: int, payload: array{fields: array{id: string, sizes: array{Small: '4'}}}}
	 */
	private function create_quantities_product( string $option_price, array $field_extra = array(), bool $sold_individually = false ): array {
		$product = $this->create_simple_product( array( 'regular_price' => '20.15' ) );
		$product->set_sold_individually( $sold_individually );
		$product->save();
		$meta_id = $this->insert_ppom_meta(
			array(
				$this->build_quantities_field(
					'sizes',
					'Sizes',
					array( array( 'option' => 'Small', 'price' => $option_price, 'id' => 'small' ) ),
					$field_extra
				),
			),
			$product->get_id()
		);

		return array(
			'product_id' => $product->get_id(),
			'payload'    => array(
				'fields' => array(
					'id'    => (string) $meta_id,
					'sizes' => array( 'Small' => '4' ),
				),
			),
		);
	}

	/**
	 * Quantity of each line in the current cart.
	 *
	 * @return list<int>
	 */
	private function cart_line_quantities(): array {
		return array_values( wp_list_pluck( WC()->cart->get_cart(), 'quantity' ) );
	}

	/**
	 * Adds the same linked Quantities configuration twice and returns the cart line quantities.
	 *
	 * @param string $option_price Price of the single Quantities option.
	 * @param int    $quantity     Order quantity the product form posts.
	 *
	 * @return list<int>
	 */
	private function add_same_linked_quantities_twice( string $option_price, int $quantity ): array {
		$this->initialize_woocommerce_checkout_context();

		$linked = $this->create_quantities_product( $option_price );
		$this->assertNotFalse( $this->add_product_to_real_cart( $linked['product_id'], $linked['payload'], $quantity ) );
		$this->assertNotFalse( $this->add_product_to_real_cart( $linked['product_id'], $linked['payload'], $quantity ) );

		$quantities = $this->cart_line_quantities();
		WC()->cart->empty_cart();

		return $quantities;
	}

	/**
	 * An unpriced linked Quantities field keeps each add on its own line at the field total.
	 *
	 * @return void
	 */
	public function test_identical_unpriced_linked_quantities_adds_stay_separate_lines(): void {
		$this->assertSame( array( 4, 4 ), $this->add_same_linked_quantities_twice( '', 4 ) );
	}

	/**
	 * A priced linked Quantities field keeps each add on its own line at quantity 1.
	 *
	 * @return void
	 */
	public function test_identical_priced_linked_quantities_adds_stay_separate_lines(): void {
		$this->assertSame( array( 1, 1 ), $this->add_same_linked_quantities_twice( '5', 4 ) );
	}

	/**
	 * Linked adds stay separate while identical unlinked Quantities adds still merge.
	 *
	 * @return void
	 */
	public function test_only_linked_quantities_adds_stay_separate(): void {
		$this->initialize_woocommerce_checkout_context();

		$linked   = $this->create_quantities_product( '' );
		$unlinked = $this->create_quantities_product( '', array( 'unlink_order_qty' => 'on' ) );

		$this->add_product_to_real_cart( $linked['product_id'], $linked['payload'], 4 );
		$this->add_product_to_real_cart( $linked['product_id'], $linked['payload'], 4 );
		$this->add_product_to_real_cart( $unlinked['product_id'], $unlinked['payload'], 2 );
		$this->add_product_to_real_cart( $unlinked['product_id'], $unlinked['payload'], 3 );

		$quantities = $this->cart_line_quantities();
		WC()->cart->empty_cart();

		$this->assertSame( array( 4, 4, 5 ), $quantities );
	}

	/**
	 * A sold-individually linked Quantities product still rejects a second identical add.
	 *
	 * @return void
	 */
	public function test_sold_individually_linked_quantities_rejects_second_add(): void {
		$this->initialize_woocommerce_checkout_context();

		$linked = $this->create_quantities_product( '', array(), true );

		$this->assertNotFalse( $this->add_product_to_real_cart( $linked['product_id'], $linked['payload'], 4 ) );
		$second = $this->add_product_to_real_cart( $linked['product_id'], $linked['payload'], 4 );

		$quantities = $this->cart_line_quantities();
		WC()->cart->empty_cart();
		wc_clear_notices();

		$this->assertFalse( $second );
		$this->assertSame( array( 1 ), $quantities );
	}

	/**
	 * Order again keeps two identical linked Quantities order lines apart.
	 *
	 * @return void
	 */
	public function test_order_again_keeps_identical_linked_quantities_lines_apart(): void {
		$this->initialize_woocommerce_checkout_context();

		$linked = $this->create_quantities_product( '' );
		$this->add_product_to_real_cart( $linked['product_id'], $linked['payload'], 4 );
		$this->add_product_to_real_cart( $linked['product_id'], $linked['payload'], 4 );

		$order = $this->create_order_from_real_cart();
		WC()->cart->empty_cart();

		$cart_ids = array();
		foreach ( $order->get_items() as $item ) {
			$cart_item_data = apply_filters( 'woocommerce_order_again_cart_item_data', array(), $item, $order );
			$cart_ids[]     = WC()->cart->generate_cart_id( $item->get_product_id(), $item->get_variation_id(), array(), $cart_item_data );
		}

		$this->assertCount( 2, $cart_ids );
		$this->assertCount( 2, array_unique( $cart_ids ) );
	}

	/**
	 * PayPal Payments' buttons post the product form and call add_to_cart() directly, without the validation filter.
	 *
	 * @return void
	 */
	public function test_unvalidated_add_rejects_empty_and_keeps_filled_required_field() {
		$this->initialize_woocommerce_checkout_context();
		$product_id = $this->create_required_engraving_product();

		$empty = $this->direct_add( $product_id, array( 'fields' => array( 'engraving' => '' ) ) );
		$this->assertFalse( $empty['key'] );
		$this->assertStringContainsString( 'Engraving is a required field', $empty['notices'] );

		$_POST['ppom'] = array( 'fields' => array( 'engraving' => 'Hello' ) );
		$cart_key      = WC()->cart->add_to_cart( $product_id, 1 );
		$item          = $cart_key ? WC()->cart->get_cart_item( $cart_key ) : array();
		WC()->cart->empty_cart();

		$this->assertIsString( $cart_key );
		$this->assertSame( 'Hello', $item['ppom']['fields']['engraving'] );
	}

	/**
	 * A crafted request can leave out the PPOM payload or send one without fields.
	 *
	 * @return void
	 */
	public function test_unvalidated_add_rejects_missing_or_fieldless_payload() {
		$this->initialize_woocommerce_checkout_context();
		$product_id = $this->create_required_engraving_product();

		$payloads = array(
			'no payload'   => null,
			'marker only'  => array( 'marker' => '1' ),
			'empty fields' => array( 'fields' => array() ),
		);
		foreach ( $payloads as $label => $payload ) {
			$result = $this->direct_add( $product_id, $payload );

			$this->assertFalse( $result['key'], $label );
			$this->assertStringContainsString( 'Engraving is a required field', $result['notices'], $label );
		}

		$optional = $this->create_simple_product();
		$this->insert_ppom_meta( array( $this->build_text_field( 'note', 'Note' ) ), $optional->get_id() );
		$this->assertIsString( $this->direct_add( $optional->get_id(), null )['key'], 'Optional fields need no payload.' );
	}

	/**
	 * PayPal simulates the cart for live totals while the form is still being filled in.
	 *
	 * @return void
	 */
	public function test_paypal_cart_simulation_is_not_validated() {
		$this->initialize_woocommerce_checkout_context();
		$product_id = $this->create_required_engraving_product();
		$empty      = array( 'fields' => array( 'engraving' => '' ) );

		add_filter( 'woocommerce_paypal_payments_is_simulating_cart', '__return_true' );
		$simulated = $this->direct_add( $product_id, $empty );
		remove_filter( 'woocommerce_paypal_payments_is_simulating_cart', '__return_true' );

		$real = $this->direct_add( $product_id, $empty );

		$this->assertIsString( $simulated['key'] );
		$this->assertFalse( $real['key'] );
		$this->assertStringContainsString( 'Engraving is a required field', $real['notices'] );
	}

	/**
	 * PPOM Pro's Variation Quantity adds each variation from inside the validation filter.
	 *
	 * @return void
	 */
	public function test_add_from_inside_validation_filter_is_not_revalidated() {
		$this->initialize_woocommerce_checkout_context();
		$product_id    = $this->create_required_engraving_product();
		$_POST['ppom'] = array( 'fields' => array( 'engraving' => '' ) );

		$nested_key = false;
		$add_nested = static function ( $passed, $product_id ) use ( &$nested_key ) {
			$nested_key = WC()->cart->add_to_cart( $product_id, 1 );
			return false;
		};
		add_filter( 'woocommerce_add_to_cart_validation', $add_nested, 99, 2 );
		apply_filters( 'woocommerce_add_to_cart_validation', true, $product_id, 1 );
		remove_filter( 'woocommerce_add_to_cart_validation', $add_nested, 99 );
		WC()->cart->empty_cart();
		wc_clear_notices();

		$outside = $this->direct_add( $product_id, $_POST['ppom'] );

		$this->assertIsString( $nested_key );
		$this->assertFalse( $outside['key'] );
		$this->assertStringContainsString( 'Engraving is a required field', $outside['notices'] );
	}

	/**
	 * A passed validation covers only that product's next add.
	 *
	 * @return void
	 */
	public function test_validation_of_one_product_does_not_cover_another_add() {
		$this->initialize_woocommerce_checkout_context();
		$validated = $this->create_simple_product();
		$direct_id = $this->create_required_engraving_product();

		$passed        = apply_filters( 'woocommerce_add_to_cart_validation', true, $validated->get_id(), 1 );
		$validated_key = WC()->cart->add_to_cart( $validated->get_id(), 1 );
		$direct        = $this->direct_add( $direct_id, array( 'fields' => array( 'engraving' => '' ) ) );

		$this->assertTrue( $passed );
		$this->assertIsString( $validated_key );
		$this->assertFalse( $direct['key'] );
	}

	/**
	 * A passed validation is used up by the add that follows it.
	 *
	 * @return void
	 */
	public function test_passed_validation_covers_only_the_next_add() {
		$this->initialize_woocommerce_checkout_context();
		$product_id    = $this->create_required_engraving_product();
		$_POST['ppom'] = array( 'fields' => array( 'engraving' => 'Hello' ) );

		$passed    = apply_filters( 'woocommerce_add_to_cart_validation', true, $product_id, 1 );
		$first_key = WC()->cart->add_to_cart( $product_id, 1 );
		$second    = $this->direct_add( $product_id, array( 'fields' => array( 'engraving' => '' ) ) );

		$this->assertTrue( $passed );
		$this->assertIsString( $first_key );
		$this->assertFalse( $second['key'] );
	}

	/**
	 * Product Bundles adds bundled items itself, from the container's add.
	 *
	 * @return void
	 */
	public function test_bundled_items_skip_the_unvalidated_add_check() {
		if ( ! function_exists( 'wc_pb_is_bundled_cart_item' ) ) {
			// Mirrors Product Bundles: only items carrying `bundled_by` are bundled.
			function wc_pb_is_bundled_cart_item( array $cart_item ): bool {
				return ! empty( $cart_item['bundled_by'] );
			}
		}

		$this->initialize_woocommerce_checkout_context();
		$product_id = $this->create_required_engraving_product();

		$bundled_key = WC()->cart->add_to_cart( $product_id, 1, 0, array(), array( 'bundled_by' => 'container-key' ) );
		WC()->checkout()->check_cart_items();
		$this->assertSame( 0, wc_notice_count( 'error' ) );
		WC()->cart->empty_cart();
		$standalone = $this->direct_add( $product_id, null );

		$this->assertIsString( $bundled_key );
		$this->assertFalse( $standalone['key'] );
	}

	/**
	 * A crop within the cropper's size limit is saved, and a larger one fails the add with a notice.
	 *
	 * @return void
	 */
	public function test_cropped_image_must_fit_the_cropper_size_limit() {
		$this->initialize_woocommerce_checkout_context();
		$product = $this->create_simple_product();
		$this->insert_ppom_meta( array( $this->build_cropper_field( 'photo', 'Photo', array(), array( 'file_size' => '200' ) ) ), $product->get_id() );

		$original = 'crop-source-' . strtolower( wp_generate_password( 6, false ) ) . '.png';
		$gd       = imagecreatetruecolor( 2, 2 );
		imagepng( $gd, ppom_get_dir_path() . $original );
		imagedestroy( $gd );
		$this->assertLessThan( 200, filesize( ppom_get_dir_path() . $original ), 'The original must fit the limit.' );
		$cropped           = ppom_get_dir_path( 'cropped' ) . $product->get_id() . '-' . $original;
		$this->artifacts[] = ppom_get_dir_path() . $original;
		$this->artifacts[] = $cropped;
		WC()->session->set( 'ppom_uploaded_files', array( $original ) );
		$_POST['ppom_product_id'] = $product->get_id();

		$crop = static function ( int $bytes ) use ( $original ): array {
			return array(
				'fields' => array(
					'photo' => array(
						array(
							'org'     => $original,
							'cropped' => 'data:image/png;base64,' . base64_encode( str_repeat( 'x', $bytes ) ),
						),
					),
				),
			);
		};

		$refused = $this->direct_add( $product->get_id(), $crop( 201 ) );
		$this->assertFalse( $refused['key'] );
		$this->assertStringContainsString( 'Photo: the cropped image is larger than the allowed file size.', $refused['notices'] );
		$this->assertFileDoesNotExist( $cropped );

		$accepted = $this->direct_add( $product->get_id(), $crop( 200 ) );
		$this->assertIsString( $accepted['key'] );
		$this->assertSame( str_repeat( 'x', 200 ), (string) file_get_contents( $cropped ) );
	}

	/**
	 * Creates a product with a required "Engraving" text field.
	 *
	 * @return int
	 */
	private function create_required_engraving_product(): int {
		$product = $this->create_simple_product();
		$this->insert_ppom_meta( array( $this->build_text_field( 'engraving', 'Engraving', array( 'required' => 'on' ) ) ), $product->get_id() );

		return $product->get_id();
	}

	/**
	 * @dataProvider classic_required_payloads
	 * @return void
	 */
	public function test_classic_add_requires_fields_even_after_validation_passes( ?array $payload, bool $client_validation, bool $accepted ) {
		$this->initialize_woocommerce_checkout_context();
		$product_id = $this->create_required_engraving_product();
		$this->set_ppom_option( 'ppom_enable_client_validation', $client_validation ? 'yes' : 'no' );
		$validation_priority = has_filter( 'woocommerce_add_to_cart_validation', 'ppom_woocommerce_validate_product' );
		remove_filter( 'woocommerce_add_to_cart_validation', 'ppom_woocommerce_validate_product', 10 );
		\PPOM\Cart\WooCommerceCartLifecycleHooks::register();

		try {
			$_REQUEST['add-to-cart'] = (string) $product_id;
			if ( null !== $payload ) {
				$_POST['ppom'] = $payload;
			}
			WC_Form_Handler::add_to_cart_action();

			$this->assertSame( $accepted ? 1 : 0, WC()->cart->get_cart_contents_count() );
			if ( ! $accepted ) {
				$this->assertStringContainsString( 'Engraving is a required field', wp_strip_all_tags( wc_print_notices( true ) ) );
			} else {
				$item = current( WC()->cart->get_cart() );
				$this->assertSame( $payload['fields']['engraving'], $item['ppom']['fields']['engraving'] );
			}
		} finally {
			remove_filter( 'woocommerce_add_to_cart_validation', 'ppom_woocommerce_validate_product', 10 );
			if ( false !== $validation_priority ) {
				add_filter( 'woocommerce_add_to_cart_validation', 'ppom_woocommerce_validate_product', $validation_priority, 5 );
			}
		}
	}

	/**
	 * @return array<string, array{0: array<string, mixed>|null, 1: bool, 2: bool}>
	 */
	public static function classic_required_payloads(): array {
		$payloads = array(
			'absent'       => array( null, false ),
			'fieldless'    => array( array( 'marker' => '1' ), false ),
			'empty map'    => array( array( 'fields' => array() ), false ),
			'empty value'  => array( array( 'fields' => array( 'engraving' => '' ) ), false ),
			'empty array'  => array( array( 'fields' => array( 'engraving' => array( '' ) ) ), false ),
			'foreign row'  => array( array( 'fields' => array( 'engraving' => array( array( 'org' => '..' ) ) ) ), false ),
			'filled value' => array( array( 'fields' => array( 'engraving' => 'Hello' ) ), true ),
			'zero value'   => array( array( 'fields' => array( 'engraving' => '0' ) ), true ),
		);
		$cases    = array();
		foreach ( array( false, true ) as $client_validation ) {
			foreach ( $payloads as $name => $case ) {
				$cases[ $name . ( $client_validation ? ' client' : ' server' ) ] = array( $case[0], $client_validation, $case[1] );
			}
		}
		return $cases;
	}

	/**
	 * @return void
	 */
	public function test_rejected_add_consumes_recorded_validation() {
		$this->initialize_woocommerce_checkout_context();
		$product_id = $this->create_required_engraving_product();
		$this->assertTrue( apply_filters( 'woocommerce_add_to_cart_validation', true, $product_id, 1 ) );
		$this->assertFalse( WC()->cart->add_to_cart( $product_id ) );
		wc_clear_notices();
		$_POST['ppom'] = array( 'fields' => array( 'engraving' => 'Hello' ) );

		add_filter( 'ppom_add_to_cart_validation', '__return_false' );
		try {
			$this->assertFalse( WC()->cart->add_to_cart( $product_id ) );
		} finally {
			remove_filter( 'ppom_add_to_cart_validation', '__return_false' );
		}
	}

	/**
	 * @dataProvider reordered_required_payloads
	 * @return void
	 */
	public function test_order_again_requires_restored_values( ?array $restored, bool $accepted ) {
		$this->initialize_woocommerce_checkout_context();
		$customer_id = self::factory()->user->create( array( 'role' => 'customer' ) );
		wp_set_current_user( $customer_id );
		$product_id = $this->create_required_engraving_product();
		$payload    = array( 'fields' => array( 'engraving' => 'Hello' ) );
		$this->assertNotFalse( $this->add_product_to_real_cart( $product_id, $payload ) );
		$order = $this->create_order_from_real_cart();
		foreach ( $order->get_items() as $order_item ) {
			$order_item->delete_meta_data( '_ppom_fields' );
			if ( null !== $restored ) {
				$order_item->add_meta_data( '_ppom_fields', $restored );
			}
			$order_item->save();
		}
		$order->set_customer_id( $customer_id );
		$order->set_status( 'completed' );
		$order->save();
		WC()->cart->empty_cart();
		$_POST = array();

		$session  = new WC_Cart_Session( WC()->cart );
		$populate = new ReflectionMethod( WC_Cart_Session::class, 'populate_cart_from_order' );
		$populate->setAccessible( true );
		$cart     = $populate->invoke( $session, $order->get_id(), array() );

		$this->assertCount( $accepted ? 1 : 0, $cart );
		if ( $accepted ) {
			$item = current( $cart );
			$this->assertSame( $restored['fields']['engraving'], $item['ppom']['fields']['engraving'] );
			$this->assertSame( 0, wc_notice_count( 'error' ) );
		} else {
			$this->assertStringContainsString( 'Engraving is a required field', wp_strip_all_tags( wc_print_notices( true ) ) );
		}
	}

	/**
	 * @return array<string, array{0: array<string, mixed>|null, 1: bool}>
	 */
	public static function reordered_required_payloads(): array {
		return array(
			'absent' => array( null, false ),
			'fieldless' => array( array(), false ),
			'empty value' => array( array( 'fields' => array( 'engraving' => '' ) ), false ),
			'scrubbed value' => array( array( 'fields' => array( 'engraving' => array( array( 'org' => '..' ) ) ) ), false ),
			'filled value' => array( array( 'fields' => array( 'engraving' => 'Hello' ) ), true ),
			'zero value' => array( array( 'fields' => array( 'engraving' => '0' ) ), true ),
		);
	}

	/**
	 * @dataProvider emptied_final_payloads
	 * @return void
	 */
	public function test_final_payload_validation_preserves_the_item_being_edited( array $fields ) {
		$this->initialize_woocommerce_checkout_context();
		$product_id = $this->create_required_engraving_product();
		$payload = array( 'fields' => array( 'engraving' => 'Hello' ) );
		$key = $this->add_product_to_real_cart( $product_id, $payload );
		$this->assertIsString( $key );
		$_POST['ppom_cart_key'] = $key;
		$clear_fields = static function ( $ppom ) use ( $fields ) {
			$ppom['fields'] = $fields;
			return $ppom;
		};
		add_filter( 'ppom_add_cart_item_data', $clear_fields );
		try {
			$this->assertFalse( WC()->cart->add_to_cart( $product_id ) );
			$this->assertSame( 'Hello', WC()->cart->get_cart_item( $key )['ppom']['fields']['engraving'] );
			$this->assertSame( 1, WC()->cart->get_cart_contents_count() );
			$this->assertStringContainsString( 'Engraving is a required field', wp_strip_all_tags( wc_print_notices( true ) ) );
		} finally {
			remove_filter( 'ppom_add_cart_item_data', $clear_fields );
		}
	}

	/**
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function emptied_final_payloads(): array {
		return array(
			'empty fields' => array( array() ),
			'foreign row'  => array( array( 'engraving' => array( array( 'org' => '..' ) ) ) ),
		);
	}

	/**
	 * @dataProvider stored_required_payloads
	 * @return void
	 */
	public function test_checkout_checks_required_values_restored_from_session( ?array $payload, bool $accepted, bool $client_validation, bool $store_api ) {
		$this->initialize_woocommerce_checkout_context();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->set_ppom_option( 'ppom_enable_client_validation', $client_validation ? 'yes' : 'no' );
		$product_id = $this->create_required_engraving_product();
		$key = $this->add_product_to_real_cart( $product_id, array( 'fields' => array( 'engraving' => 'Hello' ) ) );
		$this->assertIsString( $key );
		$stored = WC()->cart->get_cart_item( $key );
		unset( $stored['data'], $stored['ppom'] );
		if ( null !== $payload ) {
			$stored['ppom'] = $payload;
		}
		WC()->cart->empty_cart();
		WC()->session->set( 'cart', array( $key => $stored ) );
		$session = new WC_Cart_Session( WC()->cart );
		$session->get_cart_from_session();
		$this->assertCount( 1, WC()->cart->get_cart() );
		wc_clear_notices();
		$_POST['ppom'] = array( 'fields' => array( 'engraving' => $accepted ? '' : 'Request value' ) );

		if ( $store_api ) {
			$notices = '';
			try {
				( new \Automattic\WooCommerce\StoreApi\Utilities\CartController() )->validate_cart();
			} catch ( \Automattic\WooCommerce\StoreApi\Exceptions\InvalidCartException $exception ) {
				$notices = implode( ' ', $exception->getError()->get_error_messages() );
			}
		} else {
			WC()->checkout()->check_cart_items();
			$notices = wp_strip_all_tags( wc_print_notices( true ) );
		}

		$this->assertSame( $accepted, '' === $notices );
		if ( ! $accepted ) {
			$this->assertStringContainsString( 'Engraving is a required field', $notices );
		}
	}

	/**
	 * @return array<string, array{array<string, mixed>|null, bool, bool, bool}>
	 */
	public static function stored_required_payloads(): array {
		$payloads = array(
			'absent' => array( null, false ),
			'fieldless' => array( array(), false ),
			'empty map' => array( array( 'fields' => array() ), false ),
			'empty value' => array( array( 'fields' => array( 'engraving' => '' ) ), false ),
			'empty array' => array( array( 'fields' => array( 'engraving' => array( '' ) ) ), false ),
			'filled value' => array( array( 'fields' => array( 'engraving' => 'Hello' ) ), true ),
			'zero value' => array( array( 'fields' => array( 'engraving' => '0' ) ), true ),
		);
		$cases = array();
		foreach ( array( false, true ) as $client_validation ) {
			foreach ( array( false, true ) as $store_api ) {
				foreach ( $payloads as $name => $case ) {
					$cases[ $name . ( $client_validation ? ' client' : ' server' ) . ( $store_api ? ' API' : ' classic' ) ] = array( $case[0], $case[1], $client_validation, $store_api );
				}
			}
		}
		return $cases;
	}

	/**
	 * @return void
	 */
	public function test_order_creation_rejects_incomplete_cart_without_checkout_validation() {
		$this->initialize_woocommerce_checkout_context();
		$product_id = $this->create_required_engraving_product();
		$key = $this->add_product_to_real_cart( $product_id, array( 'fields' => array( 'engraving' => 'Hello' ) ) );
		$this->assertIsString( $key );
		$contents = WC()->cart->get_cart();
		unset( $contents[ $key ]['ppom'] );
		WC()->cart->set_cart_contents( $contents );
		$_POST['ppom'] = array( 'fields' => array( 'engraving' => 'Request value' ) );

		$order_id = WC()->checkout()->create_order( array( 'payment_method' => 'cod' ) );
		$this->assertWPError( $order_id );
		$this->assertStringContainsString( 'Engraving is a required field', $order_id->get_error_message() );
	}

	/**
	 * Adds a product with WC_Cart::add_to_cart() and no validation filter, as PayPal Payments does.
	 *
	 * @param int                       $product_id Product to add.
	 * @param array<string, mixed>|null $payload    Posted `ppom` payload, or none.
	 *
	 * @return array{key: string|false, notices: string}
	 */
	private function direct_add( int $product_id, ?array $payload ): array {
		unset( $_POST['ppom'] );
		if ( null !== $payload ) {
			$_POST['ppom'] = $payload;
		}

		$cart_key = WC()->cart->add_to_cart( $product_id, 1 );
		$notices  = wp_strip_all_tags( wc_print_notices( true ) );
		WC()->cart->empty_cart();

		return array(
			'key'     => $cart_key,
			'notices' => $notices,
		);
	}
}
