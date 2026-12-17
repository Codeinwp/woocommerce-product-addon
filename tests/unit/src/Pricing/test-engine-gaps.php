<?php
/**
 * Tier-2 gap coverage for PPOM\Pricing\Engine helpers that the existing pricing
 * tests don't exercise: generate_field_price, parse_price_matrix,
 * price_has_discount_matrix, price_matrix_chunk, price_fixedprice_chunk,
 * price_check_price_matrix, price_get_product_base.
 *
 * @package ppom-pro
 */

require_once dirname( __DIR__, 2 ) . '/class-ppom-test-case.php';

use PPOM\Pricing\Engine;

/**
 * @covers \PPOM\Pricing\Engine
 */
class Test_Pricing_Engine_Gaps extends PPOM_Test_Case {

	/**
	 * generate_field_price returns the canonical price-row shape; all expected keys
	 * are present and the `apply` slot reflects the caller's value verbatim.
	 *
	 * @return void
	 */
	public function test_generate_field_price_returns_canonical_row_shape() {
		$row = Engine::generate_field_price(
			'12.50',
			array(
				'type'      => 'select',
				'title'     => 'Plan',
				'data_name' => 'plan',
			),
			'addon',
			array(
				'option_id' => '7',
				'raw'       => 'Premium',
			),
			3
		);

		$this->assertSame( 'select', $row['type'] );
		$this->assertSame( 'Plan', $row['label'] );
		$this->assertSame( 'addon', $row['apply'] );
		$this->assertSame( 'plan', $row['data_name'] );
		$this->assertSame( '7', $row['option_id'] );
		$this->assertSame( 'Premium', $row['option_label'] );
		$this->assertSame( 3, $row['quantity'] );
		$this->assertEqualsWithDelta( 12.5, (float) $row['price'], 0.0001 );
		$this->assertFalse( $row['taxable'] );
	}

	/**
	 * The `onetime_taxable=on` flag flips `taxable` to true.
	 *
	 * @return void
	 */
	public function test_generate_field_price_marks_taxable_when_onetime_taxable_flag_set() {
		$row = Engine::generate_field_price(
			'5',
			array(
				'type'             => 'select',
				'title'            => 'Plan',
				'data_name'        => 'plan',
				'onetime_taxable'  => 'on',
			),
			'cart_fee',
			array( 'raw' => 'Premium' )
		);

		$this->assertTrue( $row['taxable'] );
		$this->assertSame( 'cart_fee', $row['apply'] );
	}

	/**
	 * File fields synthesize the option_label as `{count} Files` from the file array.
	 *
	 * @return void
	 */
	public function test_generate_field_price_file_field_emits_count_label() {
		$row = Engine::generate_field_price(
			'2',
			array(
				'type'      => 'file',
				'title'     => 'Attachments',
				'data_name' => 'attachments',
			),
			'addon',
			array(
				array( 'name' => 'a.png' ),
				array( 'name' => 'b.png' ),
				array( 'name' => 'c.png' ),
			)
		);

		$this->assertSame( '3 Files', $row['option_label'] );
	}

	/**
	 * Bulkquantity rows preserve `Base Price` into the row's `base_price` slot.
	 *
	 * @return void
	 */
	public function test_generate_field_price_carries_base_price_from_option() {
		$row = Engine::generate_field_price(
			'4',
			array(
				'type'      => 'bulkquantity',
				'title'     => 'Bulk',
				'data_name' => 'bulk',
			),
			'addon',
			array(
				'option_id'  => '11',
				'Base Price' => '7',
			),
			10
		);

		$this->assertSame( '7', $row['base_price'] );
		$this->assertSame( '11', $row['option_id'] );
	}

	/**
	 * price_get_total_quantities sums quantities for `quantities`/`vm`/`vqmatrix`
	 * field types and is filterable via ppom_prices_total_quantities.
	 *
	 * @return void
	 */
	public function test_price_get_total_quantities_sums_quantities_field_values() {
		$product = $this->create_simple_product();

		$this->insert_ppom_meta(
			array(
				$this->build_quantities_field(
					'tickets',
					'Tickets',
					array(
						array( 'option' => 'Adult', 'price' => '5' ),
						array( 'option' => 'Child', 'price' => '3' ),
					)
				),
			),
			$product->get_id()
		);

		$total = Engine::price_get_total_quantities(
			array(
				'tickets' => array(
					'Adult' => '2',
					'Child' => '3',
				),
				'id'      => 'whatever',
			),
			$product->get_id()
		);

		$this->assertSame( 5, $total );
	}

	/**
	 * price_get_total_quantities short-circuits with 0 for an empty payload.
	 *
	 * @return void
	 */
	public function test_price_get_total_quantities_returns_zero_for_empty_payload() {
		$product = $this->create_simple_product();
		$total   = Engine::price_get_total_quantities( array(), $product->get_id() );

		$this->assertSame( 0, $total );
	}

	/**
	 * price_get_total_fixedprice ignores non-fixedprice rows.
	 *
	 * @return void
	 */
	public function test_price_get_total_fixedprice_ignores_other_row_types() {
		$data = Engine::price_get_total_fixedprice(
			array(
				array( 'type' => 'text', 'price' => 100, 'quantity' => 2 ),
				array( 'type' => 'fixedprice', 'price' => 9, 'quantity' => 1 ),
				array( 'type' => 'fixedprice', 'price' => 4, 'quantity' => 1 ),
			)
		);

		$this->assertSame( 2, $data['quantity'] );
		$this->assertSame( 13, $data['base_price'] );
	}

	/**
	 * price_get_total_measure returns 0 when no measure rows are present.
	 *
	 * @return void
	 */
	public function test_price_get_total_measure_returns_zero_when_no_measure_rows() {
		$total = Engine::price_get_total_measure(
			array(
				array( 'type' => 'addon', 'quantity' => 5 ),
			)
		);

		$this->assertSame( 0, $total );
	}

	/**
	 * price_get_total_measure multiplies rows together (not adds), so a single
	 * row keeps its value but multiple rows compound.
	 *
	 * @return void
	 */
	public function test_price_get_total_measure_multiplies_rows_together() {
		$total = Engine::price_get_total_measure(
			array(
				array( 'type' => 'measure', 'quantity' => 4 ),
				array( 'type' => 'measure', 'quantity' => 5 ),
			)
		);

		$this->assertSame( 20, $total );
	}

	/**
	 * price_bulkquantity_chunk returns an empty array when none of the configured
	 * ranges include the given product quantity.
	 *
	 * @return void
	 */
	public function test_price_bulkquantity_chunk_returns_empty_when_no_range_matches() {
		$product = $this->create_simple_product();

		$rows = array(
			array(
				'Quantity Range' => '1-5',
				'Base Price'     => '10',
				'ID'             => 'a',
			),
		);

		$this->assertSame( array(), Engine::price_bulkquantity_chunk( $product, $rows, 99 ) );
	}

	/**
	 * A bulk-quantity row whose `Quantity Range` has no second endpoint cannot
	 * be matched against a quantity.
	 *
	 * @return void
	 */
	public function test_price_bulkquantity_chunk_skips_rows_missing_an_endpoint() {
		$product = $this->create_simple_product();

		$rows = array(
			array(
				'Quantity Range' => '1-9',
				'Base Price'     => '10',
				'ID'             => 'a',
			),
			array(
				'Quantity Range' => '10+',
				'Base Price'     => '20',
				'ID'             => 'b',
			),
			// Stored JSON can decode a range into an array; casting one would
			// raise a conversion notice before any endpoint check ran.
			array(
				'Quantity Range' => array( '10', '20' ),
				'Base Price'     => '30',
				'ID'             => 'c',
			),
			// A numeric prefix is not numeric to PHP, so this row is skipped too.
			array(
				'Quantity Range' => '10-20x',
				'Base Price'     => '40',
				'ID'             => 'd',
			),
			// A row can decode to null outright.
			null,
			array(
				'Quantity Range' => '1-1e309',
				'Base Price'     => '50',
				'ID'             => 'e',
			),
			array(
				'Quantity Range' => '1-99999999999999999999',
				'Base Price'     => '60',
				'ID'             => 'f',
			),
		);

		$errors = array();
		set_error_handler(
			function ( $errno, $errstr ) use ( &$errors ) {
				$errors[] = $errstr;
				return true;
			},
			E_ALL
		);

		try {
			$this->assertSame( $rows[0], Engine::price_bulkquantity_chunk( $product, $rows, 5 ) );
			$this->assertSame( array(), Engine::price_bulkquantity_chunk( $product, $rows, 10 ) );
			$this->assertSame( array(), Engine::price_bulkquantity_chunk( $product, $rows, 15 ) );
			$this->assertSame( array(), Engine::price_bulkquantity_chunk( $product, $rows, 1000 ) );
		} finally {
			restore_error_handler();
		}

		$this->assertSame(
			array(),
			$errors,
			'A row missing an endpoint must be skipped, not read. Raised: ' . implode( ' | ', $errors )
		);
	}
	/**
	 * price_has_discount_matrix returns false when the product has no pricematrix field.
	 *
	 * @return void
	 */
	public function test_price_has_discount_matrix_returns_false_for_product_without_matrix() {
		$product = $this->create_simple_product();
		$this->insert_ppom_meta(
			array( $this->build_text_field( 'engraving', 'Engraving' ) ),
			$product->get_id()
		);

		$this->assertFalse( Engine::price_has_discount_matrix( $product, 1 ) );
	}

	/**
	 * Even when a pricematrix field exists, if it doesn't carry a discount flag,
	 * price_has_discount_matrix still returns false (matrix vs discount matrix
	 * are different concepts).
	 *
	 * @return void
	 */
	public function test_price_has_discount_matrix_returns_false_for_non_discount_matrix() {
		$product = $this->create_simple_product();
		$this->insert_ppom_meta(
			array(
				$this->build_price_matrix_field(
					'matrix_a',
					array(
						array( 'option' => '1-10', 'price' => '5' ),
					)
				),
			),
			$product->get_id()
		);

		$this->assertFalse( Engine::price_has_discount_matrix( $product, 5 ) );
	}

	/**
	 * parse_price_matrix returns the raw row price as matrix_price when the
	 * matrix does not carry a `discount` flag.
	 *
	 * @return void
	 */
	public function test_parse_price_matrix_returns_raw_price_when_not_discount() {
		$product = $this->create_simple_product();
		$field   = $this->build_price_matrix_field(
			'matrix_a',
			array(
				array( 'option' => '1-10', 'price' => '8' ),
				array( 'option' => '11-20', 'price' => '6' ),
			)
		);

		$matrix = Engine::parse_price_matrix( $field, $product, 5, 100.0, 0.0, 0.0 );

		$this->assertEqualsWithDelta( 8.0, (float) $matrix['matrix_price'], 0.0001 );
		$this->assertSame( 0.0, (float) $matrix['matrix_discount'] );
	}

	/**
	 * parse_price_matrix falls back to base_price when no row matches the quantity.
	 *
	 * @return void
	 */
	public function test_parse_price_matrix_uses_base_price_when_no_match() {
		$product = $this->create_simple_product();
		$field   = $this->build_price_matrix_field(
			'matrix_a',
			array( array( 'option' => '1-5', 'price' => '8' ) )
		);

		$matrix = Engine::parse_price_matrix( $field, $product, 999, 17.5, 0.0, 0.0 );

		$this->assertEqualsWithDelta( 17.5, (float) $matrix['matrix_price'], 0.0001 );
	}

	/**
	 * price_fixedprice_chunk matches by string `raw` field equal to quantity.
	 *
	 * @return void
	 */
	public function test_price_fixedprice_chunk_matches_row_by_raw_equal_to_quantity() {
		$product = $this->create_simple_product();

		$rows = array(
			array(
				'data_name' => 'fp',
				'raw'       => '5',
				'price'     => 100,
			),
			array(
				'data_name' => 'fp',
				'raw'       => '10',
				'price'     => 180,
			),
		);

		$match = Engine::price_fixedprice_chunk( $product, $rows, 10 );

		$this->assertIsArray( $match );
		$this->assertSame( '10', $match['raw'] );
		$this->assertSame( 180, $match['price'] );
	}

	/**
	 * price_fixedprice_chunk returns an empty array when none match.
	 *
	 * @return void
	 */
	public function test_price_fixedprice_chunk_returns_empty_when_no_match() {
		$product = $this->create_simple_product();
		$rows    = array(
			array( 'data_name' => 'fp', 'raw' => '5', 'price' => 100 ),
		);

		$this->assertSame( array(), Engine::price_fixedprice_chunk( $product, $rows, 999 ) );
	}

	/**
	 * price_check_price_matrix attaches the first non-hidden pricematrix field to
	 * the cart item under `ppom.price_matrix_found`.
	 *
	 * @return void
	 */
	public function test_price_check_price_matrix_attaches_matrix_field_to_cart_item() {
		$product = $this->create_simple_product();
		$this->insert_ppom_meta(
			array( $this->build_price_matrix_field( 'matrix_a', array( array( 'option' => '1-10', 'price' => '5' ) ) ) ),
			$product->get_id()
		);

		$item = array(
			'data'       => $product,
			'product_id' => $product->get_id(),
			'quantity'   => 1,
			'ppom'       => array(
				'fields'               => array(),
				'conditionally_hidden' => '',
			),
		);

		$result = Engine::price_check_price_matrix( $item, $item );

		$this->assertArrayHasKey( 'price_matrix_found', $result['ppom'] );
		$this->assertSame( 'matrix_a', $result['ppom']['price_matrix_found']['data_name'] );
	}

	/**
	 * price_check_price_matrix returns the cart item unchanged when the product
	 * carries no pricematrix field.
	 *
	 * @return void
	 */
	public function test_price_check_price_matrix_passes_through_when_no_matrix_field() {
		$product = $this->create_simple_product();
		$this->insert_ppom_meta(
			array( $this->build_text_field( 'engraving', 'Engraving' ) ),
			$product->get_id()
		);

		$item = array(
			'data'       => $product,
			'product_id' => $product->get_id(),
			'quantity'   => 1,
			'ppom'       => array(
				'fields'               => array(),
				'conditionally_hidden' => '',
			),
		);

		$result = Engine::price_check_price_matrix( $item, $item );

		$this->assertSame( $item, $result );
	}

	/**
	 * price_check_price_matrix is a no-op when the item is not a PPOM item.
	 *
	 * @return void
	 */
	public function test_price_check_price_matrix_returns_item_unchanged_without_ppom_key() {
		$item = array( 'data' => $this->create_simple_product() );

		$this->assertSame( $item, Engine::price_check_price_matrix( $item, $item ) );
	}

	/**
	 * price_get_product_base returns the base price unchanged when no matrix,
	 * no bulkquantities, no fixedprice, and no measure apply.
	 *
	 * @return void
	 */
	public function test_price_get_product_base_returns_base_when_no_modifiers_apply() {
		$product = $this->create_simple_product( array( 'regular_price' => '15' ) );
		$this->insert_ppom_meta(
			array( $this->build_text_field( 'engraving', 'Engraving' ) ),
			$product->get_id()
		);

		$discount = 0;

		$info = Engine::price_get_product_base(
			15.0,
			$product,
			array( 'engraving' => 'Hello' ),
			1,
			array(),
			$discount,
			null
		);

		$this->assertSame( 'product', $info['source'] );
		$this->assertEqualsWithDelta( 15.0, (float) $info['price'], 0.0001 );
	}

	/**
	 * price_get_product_base zeroes the base when a fixedprice row was already
	 * computed (the fixed price replaces the catalog price downstream).
	 *
	 * @return void
	 */
	public function test_price_get_product_base_zeroes_base_for_fixedprice_rows() {
		$product = $this->create_simple_product( array( 'regular_price' => '99' ) );
		$this->insert_ppom_meta(
			array( $this->build_text_field( 'engraving', 'Engraving' ) ),
			$product->get_id()
		);

		$discount = 0;

		$info = Engine::price_get_product_base(
			99.0,
			$product,
			array(),
			1,
			array(
				array(
					'type'       => 'fixedprice',
					'apply'      => 'addon',
					'price'      => 25,
					'quantity'   => 1,
					'base_price' => 0,
				),
			),
			$discount,
			null
		);

		$this->assertSame( 'fixedprice', $info['source'] );
		$this->assertEqualsWithDelta( 0.0, (float) $info['price'], 0.0001 );
	}

	/**
	 * price_get_product_base multiplies the base price by the measure factor.
	 *
	 * @return void
	 */
	public function test_price_get_product_base_multiplies_by_measure() {
		$product = $this->create_simple_product( array( 'regular_price' => '5' ) );
		$this->insert_ppom_meta(
			array( $this->build_text_field( 'engraving', 'Engraving' ) ),
			$product->get_id()
		);

		$discount = 0;

		$info = Engine::price_get_product_base(
			5.0,
			$product,
			array(),
			1,
			array(
				array(
					'type'             => 'measure',
					'apply'            => 'addon',
					'price'            => 0,
					'quantity'         => 4,
					'price-multiplier' => 1,
					'base_price'       => 0,
				),
			),
			$discount,
			null
		);

		$this->assertSame( 'measure', $info['source'] );
		$this->assertEqualsWithDelta( 20.0, (float) $info['price'], 0.0001 );
	}

	/**
	 * A formatted, non-numeric base price such as "€ 5.00" must be recovered before
	 * the measure/quantity arithmetic, not throw "string * int". Regression for #720.
	 *
	 * @return void
	 */
	public function test_price_get_product_base_recovers_formatted_base_before_multiplying() {
		$product = $this->create_simple_product( array( 'regular_price' => '5' ) );
		$this->insert_ppom_meta(
			array( $this->build_text_field( 'engraving', 'Engraving' ) ),
			$product->get_id()
		);

		$discount = 0;

		$info = Engine::price_get_product_base(
			'€ 5.00',
			$product,
			array(),
			1,
			array(
				array(
					'type'             => 'measure',
					'apply'            => 'addon',
					'price'            => 0,
					'quantity'         => 4,
					'price-multiplier' => 1,
					'base_price'       => 0,
				),
			),
			$discount,
			null
		);

		$this->assertSame( 'measure', $info['source'] );
		$this->assertEqualsWithDelta( 20.0, (float) $info['price'], 0.0001 );
	}

	/**
	 * The ppom_price_info filter can override the computed base price+source pair.
	 *
	 * @return void
	 */
	public function test_price_get_product_base_filter_can_override_result() {
		$product = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$this->insert_ppom_meta(
			array( $this->build_text_field( 'engraving', 'Engraving' ) ),
			$product->get_id()
		);

		$discount = 0;

		$filter = static function () {
			return array(
				'price'  => 123.45,
				'source' => 'filter',
			);
		};
		add_filter( 'ppom_price_info', $filter );

		try {
			$info = Engine::price_get_product_base( 10.0, $product, array(), 1, array(), $discount, null );
		} finally {
			remove_filter( 'ppom_price_info', $filter );
		}

		$this->assertSame( 'filter', $info['source'] );
		$this->assertEqualsWithDelta( 123.45, (float) $info['price'], 0.0001 );
	}

	/**
	 * A ppom_price_info filter returning a formatted price string must not reach the
	 * callers as a string. Regression for #720.
	 *
	 * @return void
	 */
	public function test_price_get_product_base_normalizes_filtered_price() {
		$product = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$this->insert_ppom_meta(
			array( $this->build_text_field( 'engraving', 'Engraving' ) ),
			$product->get_id()
		);

		$discount = 0;

		$filter = static function () {
			return array(
				'price'  => '€ 7.50',
				'source' => 'filter',
			);
		};
		add_filter( 'ppom_price_info', $filter );

		try {
			$info = Engine::price_get_product_base( 10.0, $product, array(), 1, array(), $discount, null );
		} finally {
			remove_filter( 'ppom_price_info', $filter );
		}

		$this->assertSame( 7.5, $info['price'] );
	}

	/**
	 * A grouped price in the store's own separators, such as "€ 1,000.50" on a
	 * dot-decimal store, is recovered in full. Regression for #720.
	 *
	 * @return void
	 */
	public function test_price_get_product_base_recovers_grouped_formatted_base() {
		$product = $this->create_simple_product( array( 'regular_price' => '1000.50' ) );
		$this->insert_ppom_meta(
			array( $this->build_text_field( 'engraving', 'Engraving' ) ),
			$product->get_id()
		);

		$discount = 0;
		$grouped  = '€ 1' . wc_get_price_thousand_separator() . '000' . wc_get_price_decimal_separator() . '50';

		$info = Engine::price_get_product_base( $grouped, $product, array(), 1, array(), $discount, null );

		$this->assertSame( 1000.5, $info['price'] );
	}

	/**
	 * On a zero-decimal store with dot grouping WooCommerce formats one thousand as
	 * "1.000". wc_format_decimal() alone reads that as 1.0, so grouping must be stripped
	 * first, while canonical numeric strings stay untouched. Regression for #720.
	 *
	 * @return void
	 */
	public function test_price_get_product_base_recovers_zero_decimal_grouped_base() {
		$product = $this->create_simple_product( array( 'regular_price' => '1000' ) );
		$this->insert_ppom_meta(
			array( $this->build_text_field( 'engraving', 'Engraving' ) ),
			$product->get_id()
		);

		$discount  = 0;
		$decimal   = static function () {
			return ',';
		};
		$thousands = static function () {
			return '.';
		};
		$decimals  = static function () {
			return 0;
		};
		add_filter( 'wc_get_price_decimal_separator', $decimal );
		add_filter( 'wc_get_price_thousand_separator', $thousands );
		add_filter( 'wc_get_price_decimals', $decimals );

		try {
			$grouped   = Engine::price_get_product_base( '$1.000', $product, array(), 1, array(), $discount, null );
			$canonical = Engine::price_get_product_base( '1000.50', $product, array(), 1, array(), $discount, null );
		} finally {
			remove_filter( 'wc_get_price_decimal_separator', $decimal );
			remove_filter( 'wc_get_price_thousand_separator', $thousands );
			remove_filter( 'wc_get_price_decimals', $decimals );
		}

		$this->assertSame( 1000.0, $grouped['price'] );
		$this->assertSame( 1000.5, $canonical['price'] );
	}

	/**
	 * On a comma-decimal, dot-grouping store a dot followed by two digits is a decimal
	 * point, not grouping: "€ 10.00" must stay 10, while "€ 1.000,50" is 1000.5.
	 * Regression for #720.
	 *
	 * @return void
	 */
	public function test_price_get_product_base_keeps_dot_decimal_on_comma_decimal_store() {
		$product = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$this->insert_ppom_meta(
			array( $this->build_text_field( 'engraving', 'Engraving' ) ),
			$product->get_id()
		);

		$discount  = 0;
		$decimal   = static function () {
			return ',';
		};
		$thousands = static function () {
			return '.';
		};
		add_filter( 'wc_get_price_decimal_separator', $decimal );
		add_filter( 'wc_get_price_thousand_separator', $thousands );

		try {
			$dot_decimal = Engine::price_get_product_base( '€ 10.00', $product, array(), 1, array(), $discount, null );
			$grouped     = Engine::price_get_product_base( '€ 1.000,50', $product, array(), 1, array(), $discount, null );
		} finally {
			remove_filter( 'wc_get_price_decimal_separator', $decimal );
			remove_filter( 'wc_get_price_thousand_separator', $thousands );
		}

		$this->assertSame( 10.0, $dot_decimal['price'] );
		$this->assertSame( 1000.5, $grouped['price'] );
	}

	/**
	 * The field modal saves `isfixed => ''` on every matrix row that is not
	 * ticked as fixed. Such a row is a per-unit price: 7 units at 1.80 cost
	 * 1.80 each, not 1.80 for the whole line. Only a row ticked as fixed
	 * (`isfixed => 'on'`) prices the whole range, so its per-unit price is the
	 * row price divided by the quantity.
	 *
	 * @return void
	 */
	public function test_parse_price_matrix_divides_only_rows_ticked_as_fixed() {
		$product = $this->create_simple_product();
		$field   = $this->build_price_matrix_field(
			'matrix_a',
			array(
				array( 'option' => '1-1', 'price' => '2.02', 'isfixed' => '' ),
				array( 'option' => '2-9', 'price' => '1.80', 'isfixed' => '' ),
				array( 'option' => '10-20', 'price' => '30', 'isfixed' => 'on' ),
			)
		);

		$unticked = Engine::parse_price_matrix( $field, $product, 7, 0.24, 0.0, 0.0 );
		$ticked   = Engine::parse_price_matrix( $field, $product, 10, 0.24, 0.0, 0.0 );

		$this->assertEqualsWithDelta( 1.80, (float) $unticked['matrix_price'], 0.0001 );
		$this->assertEqualsWithDelta( 3.0, (float) $ticked['matrix_price'], 0.0001 );
	}

	/**
	 * Prices the posted value of one field attached to a 10.00 product.
	 *
	 * @param array<string, mixed> $field Saved field definition.
	 * @param mixed                $value Posted field value.
	 *
	 * @return list<float>
	 */
	private function posted_field_prices( array $field, $value ): array {
		$product  = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$meta_id  = $this->insert_ppom_meta( array( $field ), $product->get_id() );
		$quantity = 1;
		$rows     = Engine::get_field_prices(
			array(
				'id'                 => (string) $meta_id,
				$field['data_name'] => $value,
			),
			$product->get_id(),
			$quantity,
			0
		);

		return array_map( 'floatval', wp_list_pluck( $rows, 'price' ) );
	}

	/**
	 * @return void
	 */
	public function test_get_field_prices_matches_a_posted_image_by_its_exact_option_id(): void {
		$field = array(
			'type'      => 'image',
			'title'     => 'Colour',
			'data_name' => 'colour',
			'images'    => array(
				array( 'id' => 'red', 'title' => 'Red', 'price' => '5' ),
				array( 'id' => 'blue', 'title' => 'Blue', 'price' => '7' ),
			),
		);

		$chosen = $this->posted_field_prices( $field, array( (string) wp_json_encode( array( 'image_id' => '0', 'price' => '5', 'option_id' => 'red' ) ) ) );
		$forged = $this->posted_field_prices( $field, array( (string) wp_json_encode( array( 'image_id' => '0', 'price' => '5', 'option_id' => true ) ) ) );

		$this->assertSame( array( array( 5.0 ), array() ), array( $chosen, $forged ) );
	}

	/**
	 * @return void
	 */
	public function test_get_field_prices_matches_a_posted_audio_track_by_its_exact_title(): void {
		$field = array(
			'type'      => 'audio',
			'title'     => 'Music',
			'data_name' => 'music',
			'audio'     => array(
				array( 'id' => '11', 'title' => 'Track A', 'price' => '4' ),
				array( 'id' => '12', 'title' => 'Track B', 'price' => '6' ),
			),
		);

		$chosen = $this->posted_field_prices( $field, array( (string) wp_json_encode( array( 'id' => '11', 'price' => '4', 'title' => 'Track A' ) ) ) );
		$forged = $this->posted_field_prices( $field, array( (string) wp_json_encode( array( 'id' => '11', 'price' => '4', 'title' => true ) ) ) );

		$this->assertSame( array( array( 4.0 ), array() ), array( $chosen, $forged ) );
	}

	/**
	 * @return void
	 */
	public function test_get_field_prices_prices_a_posted_audio_track_titled_zero(): void {
		$field = array(
			'type'      => 'audio',
			'title'     => 'Music',
			'data_name' => 'music',
			'audio'     => array(
				array( 'id' => '11', 'title' => '0', 'price' => '4' ),
			),
		);

		$prices = $this->posted_field_prices( $field, array( (string) wp_json_encode( array( 'id' => '11', 'price' => '4', 'title' => '0' ) ) ) );

		$this->assertSame( array( 4.0 ), $prices );
	}

	/**
	 * @return void
	 */
	public function test_get_field_prices_does_not_match_numerically_equal_option_labels(): void {
		$prices = $this->posted_field_prices(
			$this->build_select_field(
				'size',
				'Size',
				array(
					array( 'option' => '01', 'price' => '3', 'id' => 'zero_one' ),
					array( 'option' => '1', 'price' => '5', 'id' => 'one' ),
				)
			),
			'1'
		);

		$this->assertSame( array( 5.0 ), $prices );
	}

	/**
	 * @return void
	 */
	public function test_get_field_prices_prices_a_posted_zero_label(): void {
		$prices = $this->posted_field_prices(
			$this->build_select_field(
				'size',
				'Size',
				array(
					array( 'option' => '0', 'price' => '4', 'id' => 'zero' ),
					array( 'option' => '1', 'price' => '5', 'id' => 'one' ),
				)
			),
			'0'
		);

		$this->assertSame( array( 4.0 ), $prices );
	}

	/** @return array<string, array{array<string, mixed>, mixed, list<float>}> */
	public function numeric_label_selectors(): array {
		$options = array(
			array( 'option' => '01', 'price' => '3', 'id' => 'zero_one' ),
			array( 'option' => '1', 'price' => '5', 'id' => 'one' ),
		);
		$field   = static function ( string $type ) use ( $options ): array {
			return array(
				'type'      => $type,
				'title'     => 'Size',
				'data_name' => 'size',
				'options'   => $options,
			);
		};

		return array(
			'checkbox'        => array( $field( 'checkbox' ), array( '1' ), array( 5.0 ) ),
			'multiple select' => array( $field( 'multiple_select' ), array( '1' ), array( 5.0 ) ),
			'palettes'        => array( $field( 'palettes' ), array( '1' ), array( 5.0 ) ),
			'quantities'      => array( $field( 'quantities' ), array( '1' => '1' ), array( 5.0 ) ),
			'select quantity' => array( $field( 'selectqty' ), array( 'option' => '1', 'qty' => '1' ), array( 5.0 ) ),
			'event calendar'  => array( $field( 'eventcalendar' ), array( '2026-01-15' => array( '1' => '1' ) ), array( 0.0 ) ),
		);
	}

	/**
	 * @dataProvider numeric_label_selectors
	 *
	 * @param array<string, mixed> $field    Saved field definition.
	 * @param mixed                $value    Value in the shape the field's form posts.
	 * @param list<float>          $expected Prices of the matched rows.
	 *
	 * @return void
	 */
	public function test_get_field_prices_matches_only_the_exact_posted_label( array $field, $value, array $expected ): void {
		$this->assertSame( $expected, $this->posted_field_prices( $field, $value ) );
	}
}
