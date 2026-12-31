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
	 * Attaches two groups to a variable product; the second is inactive for the variation.
	 *
	 * @param array<string, mixed> $active         Field of the active group.
	 * @param array<string, mixed> $inactive       Field of the inactive group.
	 * @param bool                 $inactive_first Whether the inactive group is attached first.
	 *
	 * @return array{int, int, int} Product, variation and active group IDs.
	 */
	private function attach_groups( array $active, array $inactive, bool $inactive_first ): array {
		$products  = $this->create_variable_product_with_variation( array(), array( 'regular_price' => '100' ) );
		$product   = $products['product']->get_id();
		$variation = $products['variation']->get_id();
		$shown     = $this->insert_ppom_meta( array( $active ), $product );
		$other     = $this->insert_ppom_meta( array( $inactive ), $product );
		update_post_meta( $product, PPOM_PRODUCT_META_KEY, $inactive_first ? array( $other, $shown ) : array( $shown, $other ) );
		Helpers::update_variation_rule_map( $product, array( $other => array( $variation + 1000 ) ) );

		return array( $product, $variation, $shown );
	}

	/**
	 * @dataProvider sharing_fields
	 *
	 * @param string $type  Type of the inactive field sharing the name.
	 * @param bool   $first Whether its group is attached first.
	 *
	 * @return void
	 */
	public function test_inactive_group_keeps_the_value_and_rows_of_an_active_input( string $type, bool $first ): void {
		list( $product, $variation, $group ) = $this->attach_groups( $this->paid_select(), $this->build_text_field( 'materials', 'Shared', array( 'type' => $type ) ), $first );

		$rows     = array( array( 'apply' => 'variable', 'data_name' => 'materials', 'price' => 30 ), array( 'apply' => 'matrix', 'data_name' => 'materials', 'price' => 5 ) );
		$payload  = array( 'fields' => array( 'id' => (string) $group, 'materials' => 'Oak' ), 'ppom_option_price' => wp_json_encode( $rows ) );
		$filtered = Helpers::filter_ppom_payload_by_active_variation( $payload, $product, $variation );

		$this->assertSame( $payload['fields'], $filtered['fields'] );
		$this->assertSame( 'pricematrix' === $type ? array( $rows[0] ) : $rows, json_decode( $filtered['ppom_option_price'], true ) );
	}

	/**
	 * @dataProvider field_orders
	 *
	 * @param bool $first Whether the inactive group is attached first.
	 *
	 * @return void
	 */
	public function test_inactive_input_loses_its_value_but_not_the_row_of_an_active_matrix( bool $first ): void {
		$matrix                              = $this->build_price_matrix_field( 'materials', array( array( 'option' => '1-10', 'price' => '5' ) ) );
		list( $product, $variation, $group ) = $this->attach_groups( $matrix, $this->paid_select(), $first );

		$rows     = array( array( 'apply' => 'variable', 'data_name' => 'materials', 'price' => 30 ), array( 'apply' => 'matrix', 'data_name' => 'materials', 'price' => 5 ) );
		$payload  = array( 'fields' => array( 'id' => (string) $group, 'materials' => 'Oak' ), 'ppom_option_price' => wp_json_encode( $rows ) );
		$filtered = Helpers::filter_ppom_payload_by_active_variation( $payload, $product, $variation );

		$this->assertArrayNotHasKey( 'materials', $filtered['fields'] );
		$this->assertSame( array( $rows[1] ), json_decode( $filtered['ppom_option_price'], true ) );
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
