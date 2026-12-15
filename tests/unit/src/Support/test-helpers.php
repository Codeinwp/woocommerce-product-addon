<?php
/**
 * Unit tests for selected PPOM\Support\Helpers methods.
 *
 * @package ppom-pro
 */

use PPOM\Support\Helpers;

/**
 * Stub for the external Wholesale Prices plugin class (WWP_Wholesale_Roles).
 * Defined here so tests can exercise the PPOM\Support namespace boundary without
 * requiring the actual Wholesale Prices plugin to be installed.
 */
if ( ! class_exists( 'WWP_Wholesale_Roles' ) ) {
	class WWP_Wholesale_Roles {
		/** @var self|null */
		private static $instance = null;

		/** @var array */
		public $roles = array();

		public static function getInstance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		public function getUserRoles() {
			return $this->roles;
		}
	}
}

/**
 * Stub for the external Wholesale Prices plugin class (WWP_Wholesale_Prices).
 */
if ( ! class_exists( 'WWP_Wholesale_Prices' ) ) {
	class WWP_Wholesale_Prices {
		/** @var array */
		public static $stub_price_arr = array();

		public static function get_product_wholesale_price_on_shop_v3( $product_id, $user_wholesale_role ) {
			return self::$stub_price_arr;
		}
	}
}

/**
 * Stub for the external Wholesale Prices plugin class (WWP_Helper_Functions).
 */
if ( ! class_exists( 'WWP_Helper_Functions' ) ) {
	class WWP_Helper_Functions {
		public static function wwp_get_product_id( $product ) {
			return $product->get_id();
		}
	}
}

/**
 * @covers \PPOM\Support\Helpers
 */
class Test_Helpers_Src extends PPOM_Test_Case {

	/**
	 * @var callable|null
	 */
	private $field_col_filter;

	/**
	 * @return void
	 */
	public function tearDown(): void {
		if ( null !== $this->field_col_filter ) {
			remove_filter( 'ppom_field_col', $this->field_col_filter );
			$this->field_col_filter = null;
		}
		parent::tearDown();
	}

	/**
	 * @return void
	 */
	public function test_get_field_colum_defaults_to_twelve() {
		$this->assertSame( 12, Helpers::get_field_colum( array() ) );
	}

	/**
	 * @return void
	 */
	public function test_get_field_colum_respects_numeric_width() {
		$this->assertSame( 6, Helpers::get_field_colum( array( 'width' => 6 ) ) );
	}

	/**
	 * @return void
	 */
	public function test_get_field_colum_percent_width_falls_back_to_twelve() {
		$this->assertSame( 12, Helpers::get_field_colum( array( 'width' => '50%' ) ) );
	}

	/**
	 * @return void
	 */
	public function test_get_field_colum_clamps_above_twelve() {
		$this->assertSame( 12, Helpers::get_field_colum( array( 'width' => 24 ) ) );
	}

	/**
	 * @return void
	 */
	public function test_get_field_colum_apply_filters_ppom_field_col() {
		$this->field_col_filter = static function ( $col ) {
			return 4;
		};
		add_filter( 'ppom_field_col', $this->field_col_filter, 10, 1 );

		$this->assertSame( 4, Helpers::get_field_colum( array( 'width' => 8 ) ) );
	}

	/**
	 * @return void
	 */
	public function test_get_product_id_simple_product() {
		$product = $this->create_simple_product();

		$this->assertSame( $product->get_id(), Helpers::get_product_id( $product ) );
	}

	/**
	 * @return void
	 */
	public function test_get_product_id_variation_returns_parent() {
		$pair = $this->create_variable_product_with_variation();

		$this->assertSame( $pair['product']->get_id(), Helpers::get_product_id( $pair['variation'] ) );
	}

	/**
	 * @return void
	 */
	public function test_wpml_translate_passes_through_arrays() {
		$arr = array( 'a' => 1 );
		$this->assertSame( $arr, Helpers::wpml_translate( $arr, 'PPOM' ) );
	}

	/**
	 * Regression: get_product_price() must not fatal when WWP_Wholesale_Prices exposes
	 * get_product_wholesale_price_on_shop_v3() and the code runs under the PPOM\Support
	 * namespace. In PPOM 34.0.1 the external class references lacked the global `\` prefix,
	 * causing "Class PPOM\Support\WWP_Wholesale_Roles not found" fatals.
	 *
	 * @return void
	 */
	public function test_get_product_price_returns_wholesale_price_when_wwp_v3_available() {
		$product = $this->create_simple_product( array( 'regular_price' => '20' ) );

		WWP_Wholesale_Prices::$stub_price_arr = array( 'wholesale_price' => '15' );

		$price = Helpers::get_product_price( $product );

		WWP_Wholesale_Prices::$stub_price_arr = array();

		$this->assertSame( '15', (string) $price );
	}

	/**
	 * When the WWP wholesale price array is empty, get_product_price() falls back
	 * to the regular WooCommerce product price.
	 *
	 * @return void
	 */
	public function test_get_product_price_falls_back_when_wwp_price_is_empty() {
		$product = $this->create_simple_product( array( 'regular_price' => '20' ) );

		WWP_Wholesale_Prices::$stub_price_arr = array();

		$price = Helpers::get_product_price( $product );

		$this->assertSame( '20', (string) $price );
	}

	/**
	 * parse_str_unlimited() must match parse_str() for the shapes the admin
	 * builder submits, including auto-index `[]` options and encoded values.
	 *
	 * @return void
	 */
	public function test_parse_str_unlimited_matches_parse_str_for_builder_payloads() {
		$query = http_build_query(
			array(
				'ppom' => array(
					0 => array(
						'type'          => 'text',
						'title'         => 'Engraving & more',
						'description'   => "line one\r\nline two",
						'editing_tools' => array( 'crop', 'rotate' ),
					),
					1 => array(
						'type'    => 'select',
						'options' => array(
							array(
								'option' => 'Red 100%',
								'price'  => '1.50',
							),
						),
					),
				),
			)
		) . '&ppom[2][editing_tools][]=draw&ppom[2][editing_tools][]=text';

		parse_str( $query, $expected );

		$this->assertSame( $expected, Helpers::parse_str_unlimited( $query ) );
	}

	/**
	 * Regression for issue #606: parse_str() truncates at max_input_vars and
	 * large field groups lose fields on save. The unlimited parser must keep
	 * every field well past the default 1000-variable limit.
	 *
	 * @return void
	 */
	public function test_parse_str_unlimited_keeps_fields_past_max_input_vars() {
		$pairs = array();
		for ( $i = 0; $i < 1200; $i++ ) {
			$pairs[] = "ppom[{$i}][type]=text";
			$pairs[] = "ppom[{$i}][title]=Field+{$i}";
		}

		$decoded = Helpers::parse_str_unlimited( implode( '&', $pairs ) );

		$this->assertCount( 1200, $decoded['ppom'] );
		$this->assertSame( 'Field 1199', $decoded['ppom'][1199]['title'] );
	}

	/**
	 * A posted array counts as a value only when something in it is filled in.
	 *
	 * @return void
	 */
	public function test_has_posted_field_value_ignores_arrays_of_empty_values(): void {
		$text = array(
			'data_name' => 'engraving',
			'type'      => 'text',
		);

		$cases = array(
			'empty array item'  => array( array( '' ), false ),
			'nested empty item' => array( array( array( '' ) ), false ),
			'empty array'       => array( array(), false ),
			'empty string'      => array( '', false ),
			'filled array item' => array( array( 'Hi' ), true ),
			'filled string'     => array( 'Hi', true ),
			'zero string'       => array( '0', true ),
		);
		foreach ( $cases as $label => list( $value, $expected ) ) {
			$this->assertSame( $expected, Helpers::has_posted_field_value( array( 'engraving' => $value ), $text ), $label );
		}
	}

	/**
	 * @return void
	 */
	public function test_get_field_option_price_by_id_matches_only_the_exact_option_id(): void {
		$product = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$meta_id = $this->insert_ppom_meta(
			array(
				$this->build_select_field(
					'size',
					'Size',
					array(
						array( 'option' => 'One', 'price' => '5', 'id' => '1' ),
						array( 'option' => 'Zero one', 'price' => '3', 'id' => '01' ),
					)
				),
			),
			$product->get_id()
		);

		$price = Helpers::get_field_option_price_by_id(
			array(
				'data_name' => 'size',
				'option_id' => '1',
			),
			$product,
			(string) $meta_id
		);

		$this->assertSame( 5.0, (float) $price );
	}

	/**
	 * @return void
	 */
	public function test_get_field_option_price_matches_only_the_exact_label(): void {
		$field = $this->build_select_field(
			'size',
			'Size',
			array(
				array( 'option' => '1', 'price' => '5', 'id' => 'one' ),
				array( 'option' => '01', 'price' => '3', 'id' => 'zero_one' ),
			)
		);

		$this->assertSame( 5.0, (float) Helpers::get_field_option_price( $field, '1' ) );
	}

	/**
	 * @return void
	 */
	public function test_get_field_meta_by_dataname_matches_only_the_exact_data_name(): void {
		$product = $this->create_simple_product();
		$meta_id = $this->insert_ppom_meta(
			array(
				$this->build_text_field( '01', 'Zero one' ),
				$this->build_text_field( '1', 'One' ),
			),
			$product->get_id()
		);

		$field = Helpers::get_field_meta_by_dataname( $product->get_id(), '1', (string) $meta_id );

		$this->assertSame( 'One', $field['title'] );
	}

	/**
	 * @return void
	 */
	public function test_get_field_option_weight_by_id_matches_only_the_exact_option_id(): void {
		$product = $this->create_simple_product();
		$meta_id = $this->insert_ppom_meta(
			array(
				$this->build_select_field(
					'size',
					'Size',
					array(
						array( 'option' => 'One', 'price' => '', 'id' => '1', 'weight' => '2' ),
						array( 'option' => 'Zero one', 'price' => '', 'id' => '01', 'weight' => '5' ),
					)
				),
			),
			$product->get_id()
		);

		$weight = Helpers::get_field_option_weight_by_id(
			array(
				'data_name' => 'size',
				'option_id' => '1',
			),
			(string) $meta_id
		);

		$this->assertSame( 2.0, $weight );
	}

	/**
	 * @return void
	 */
	public function test_is_field_hidden_by_condition_matches_only_the_exact_field_name(): void {
		$this->assertFalse( Helpers::is_field_hidden_by_condition( '1', '01' ) );
		$this->assertTrue( Helpers::is_field_hidden_by_condition( '0', '01,0' ) );
	}
}
