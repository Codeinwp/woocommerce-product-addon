<?php
/**
 * Submitted values and price rows of fields that share a data name.
 *
 * @package ppom-pro
 */

require_once dirname( __DIR__, 2 ) . '/class-ppom-test-case.php';

use PPOM\Support\Helpers;

class Test_Shared_Data_Names extends PPOM_Test_Case {

	/**
	 * @return array<string, array{string, bool}>
	 */
	public function sharing_fields(): array {
		$cases = array();
		foreach ( array( 'pricematrix', 'section', 'collapse', 'divider' ) as $type ) {
			$cases[ "$type saved first" ] = array( $type, true );
			$cases[ "$type saved last" ]  = array( $type, false );
		}

		return $cases;
	}

	/**
	 * @return array<string, array{bool}>
	 */
	public function field_orders(): array {
		return array( 'shared field first' => array( true ), 'shared field last' => array( false ) );
	}

	/**
	 * @param array<string, mixed> $input  Field that submits the value.
	 * @param array<string, mixed> $shared Field with the same data name.
	 * @param bool                 $first  Whether the shared field is saved first.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function ordered( array $input, array $shared, bool $first ): array {
		return $first ? array( $shared, $input ) : array( $input, $shared );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function paid_select(): array {
		return $this->build_select_field( 'materials', 'Materials', array( array( 'option' => 'Oak', 'price' => '30', 'id' => 'oak' ) ), array( 'required' => 'on' ) );
	}

	/**
	 * @dataProvider sharing_fields
	 *
	 * @param string $type  Type of the field sharing the name.
	 * @param bool   $first Whether it is saved first.
	 *
	 * @return void
	 */
	public function test_paid_select_is_charged_beside_a_field_sharing_its_name( string $type, bool $first ): void {
		$product = $this->create_simple_product( array( 'regular_price' => '100', 'virtual' => true ) );
		$shared  = 'pricematrix' === $type
			? $this->revealed_by_yes( $this->build_price_matrix_field( 'materials', array( array( 'option' => '1-10', 'price' => '5' ) ) ) )
			: $this->build_text_field( 'materials', 'Shared', array( 'type' => $type ) );
		$meta_id = $this->insert_ppom_meta( array_merge( array( $this->build_reveal_field() ), $this->ordered( $this->paid_select(), $shared, $first ) ), $product->get_id() );
		$this->initialize_woocommerce_checkout_context();

		$key = $this->add_product_to_real_cart( $product->get_id(), array( 'fields' => array( 'id' => $meta_id, 'reveal' => 'No', 'materials' => 'Oak' ), 'conditionally_hidden' => 'materials' ) );
		$this->assertNotFalse( $key, wp_json_encode( wc_get_notices() ) );
		WC()->cart->calculate_totals();
		$this->assertSame( 130.0, (float) WC()->cart->get_cart_item( $key )['data']->get_price() );
	}

	/**
	 * @dataProvider field_orders
	 *
	 * @param bool $first Whether the matrix is saved first.
	 *
	 * @return void
	 */
	public function test_legacy_pricing_charges_a_select_beside_a_matrix_sharing_its_name( bool $first ): void {
		$this->set_ppom_option( 'ppom_legacy_price', 'yes' );
		$product = $this->create_simple_product( array( 'regular_price' => '100', 'virtual' => true ) );
		$matrix  = $this->revealed_by_yes( $this->build_price_matrix_field( 'materials', array( array( 'option' => '1-10', 'price' => '5' ) ) ) );
		$meta_id = $this->insert_ppom_meta( array_merge( array( $this->build_reveal_field() ), $this->ordered( $this->paid_select(), $matrix, $first ) ), $product->get_id() );
		$this->initialize_woocommerce_checkout_context();

		$key = $this->add_product_to_real_cart( $product->get_id(), array( 'fields' => array( 'id' => $meta_id, 'reveal' => 'No', 'materials' => 'Oak' ), 'conditionally_hidden' => 'materials', 'ppom_option_price' => '[]' ) );
		$this->assertNotFalse( $key, wp_json_encode( wc_get_notices() ) );
		$line         = WC()->cart->get_cart_item( $key );
		$line['data'] = wc_get_product( $product->get_id() );
		$line         = \PPOM\WooCommerce\Cart\CartHandler::update_cart_fees( $line, $line );
		$this->assertSame( 130.0, (float) $line['data']->get_price() );
	}

	/**
	 * @dataProvider field_orders
	 *
	 * @param bool $first Whether the section is saved first.
	 *
	 * @return void
	 */
	public function test_section_submits_no_value_under_the_name_of_an_input( bool $first ): void {
		$product = $this->create_simple_product();
		$fields  = $this->ordered( $this->paid_select(), $this->build_section_field( 'materials' ), $first );
		$fields  = array_merge( $fields, array( $this->build_section_field( 'intro' ) ) );
		$meta_id = $this->insert_ppom_meta( $fields, $product->get_id() );

		ob_start();
		( new PPOM_Form( $product, null ) )->ppom_fields_render( $meta_id );
		$current = (string) ob_get_clean();

		// The renderer adds this filter only once, and WordPress resets hooks between tests.
		add_filter( 'nmform_attribute_value', array( new \PPOM\FieldMarkup\AttributeAdjustmentFilter( new \PPOM\FieldMarkup\FormAttributeContext() ), 'adjust' ), 10, 3 );
		ob_start();
		Helpers::load_template( 'render-fields.php', array( 'ppom_settings' => array(), 'product' => $product, 'ppom_fields_meta' => $fields, 'ppom_id' => $meta_id, 'args' => null ) );
		$legacy = (string) ob_get_clean();

		foreach ( array( $current, $legacy ) as $html ) {
			$this->assertSame( 1, substr_count( $html, 'name="ppom[fields][materials]"' ) );
			$this->assertSame( 1, substr_count( $html, 'name="ppom[fields][intro]"' ) );
		}
	}
}
