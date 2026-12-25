<?php
/**
 * Conditional visibility in cart pricing and order metadata.
 *
 * @package ppom-pro
 */

require_once dirname( __DIR__, 2 ) . '/class-ppom-test-case.php';

use PPOM\Pricing\Engine;
use PPOM\Pricing\ModernCartFeeApplicator;
use PPOM\Pricing\ModernLineItemPricing;

class Test_Hidden_Field_Pricing extends PPOM_Test_Case {

	/**
	 * @return array<string, array{bool}>
	 */
	public function matrix_visibility_cases(): array {
		return array( 'hidden' => array( true ), 'visible' => array( false ) );
	}

	/**
	 * @dataProvider matrix_visibility_cases
	 * @param bool $hidden Whether the matrix is hidden.
	 * @return void
	 */
	public function test_matrix_range_selection_uses_its_own_visibility( bool $hidden ): void {
		$product = $this->create_simple_product();
		$field = $this->build_price_matrix_field( 'matrix', array( array( 'option' => '1-10', 'price' => '20' ) ) );
		$_POST['ppom']['conditionally_hidden'] = $hidden ? '' : 'matrix';
		$found = Engine::price_matrix_chunk( $product, array( $field ), 3, array( 'conditionally_hidden' => $hidden ? 'matrix' : '' ) );
		$ranges = \PPOM\Support\Helpers::convert_options_to_key_val( $field['options'], $field, $product );
		$this->assertSame( $hidden ? '' : reset( $ranges ), $found );
	}

	/**
	 * @dataProvider matrix_visibility_cases
	 * @param bool $hidden Whether the fixed-price field is hidden.
	 * @return void
	 */
	public function test_fixed_price_package_selection_uses_its_own_visibility( bool $hidden ): void {
		$product = $this->create_simple_product();
		$field = array( 'type' => 'fixedprice', 'data_name' => 'package', 'title' => 'Package' );
		$options = \PPOM\Support\Helpers::convert_options_to_key_val( array( array( 'option' => '3', 'price' => '12' ) ), $field, $product );
		$_POST['ppom']['conditionally_hidden'] = $hidden ? '' : 'package';
		$found = Engine::price_fixedprice_chunk( $product, $options, 3, array( 'conditionally_hidden' => $hidden ? 'package' : '' ) );
		$this->assertSame( $hidden ? array() : reset( $options ), $found );
	}

	/**
	 * @dataProvider matrix_visibility_cases
	 * @param bool $hidden Whether the matrix is hidden.
	 * @return void
	 */
	public function test_matrix_visibility_controls_cart_quantity_limit( bool $hidden ): void {
		$product = $this->create_simple_product();
		$field   = $this->build_price_matrix_field( 'matrix', array( array( 'option' => '1-10', 'price' => '20' ) ) );
		$this->insert_ppom_meta( array( $this->build_reveal_field(), $this->revealed_by_yes( $field ) ), $product->get_id() );
		$this->initialize_woocommerce_checkout_context();
		$ranges = \PPOM\Support\Helpers::convert_options_to_key_val( $field['options'], $field, $product );
		$payload = array(
			'fields'               => array( 'matrix' => '1-10' ),
			'conditionally_hidden' => $hidden ? 'matrix' : '',
			'ppom_pricematrix'     => wp_json_encode( \PPOM\Support\Helpers::convert_ranges_for_client( $ranges ) ),
		);
		$key = $this->add_product_to_real_cart( $product->get_id(), $payload );
		$this->assertNotFalse( $key );
		$_POST['ppom']['conditionally_hidden'] = $hidden ? '' : 'matrix';
		$this->assertSame( $hidden, \PPOM\WooCommerce\Cart\CartHandler::cart_update_validate( true, $key, WC()->cart->get_cart_item( $key ), 15 ) );
	}

	/**
	 * @dataProvider matrix_visibility_cases
	 * @param bool $hidden Whether the matrix is hidden.
	 * @return void
	 */
	public function test_legacy_matrix_rows_respect_cart_visibility( bool $hidden ): void {
		$this->set_ppom_option( 'ppom_legacy_price', 'yes' );
		$product = $this->create_simple_product( array( 'regular_price' => '10', 'virtual' => true ) );
		$meta_id = $this->insert_ppom_meta( array( $this->build_reveal_field(), $this->revealed_by_yes( $this->build_price_matrix_field( 'matrix', array( array( 'option' => '1-10', 'price' => '20' ) ) ) ) ), $product->get_id() );
		$this->initialize_woocommerce_checkout_context();
		$key = $this->add_product_to_real_cart(
			$product->get_id(),
			array(
				'fields'               => array( 'id' => $meta_id, 'matrix' => '1-10' ),
				'conditionally_hidden' => $hidden ? 'matrix' : '',
				'ppom_option_price'    => wp_json_encode( array( array( 'apply' => 'matrix', 'data_name' => 'matrix', 'price' => '20' ) ) ),
			)
		);
		$this->assertNotFalse( $key, wp_json_encode( wc_get_notices() ) );
		$_POST['ppom']['conditionally_hidden'] = $hidden ? '' : 'matrix';
		$item = WC()->cart->get_cart_item( $key );
		$item['data'] = wc_get_product( $product->get_id() );
		$item = \PPOM\WooCommerce\Cart\CartHandler::update_cart_fees( $item, $item );
		$this->assertSame( $hidden ? 10.0 : 20.0, (float) $item['data']->get_price() );
	}

	/**
	 * @dataProvider matrix_visibility_cases
	 * @param bool $hidden Whether the matrix is hidden.
	 * @return void
	 */
	public function test_hidden_matrix_preserves_visible_quantity_prices( bool $hidden ): void {
		$product = $this->create_simple_product( array( 'regular_price' => '10', 'virtual' => true ) );
		$this->insert_ppom_meta(
			array(
				$this->build_reveal_field(),
				$this->revealed_by_yes( $this->build_price_matrix_field( 'matrix', array( array( 'option' => '1-10', 'price' => '20' ) ) ) ),
				$this->build_quantities_field( 'sizes', 'Sizes', array( array( 'option' => 'Small', 'price' => '2' ) ), array( 'unlink_order_qty' => 'on' ) ),
			),
			$product->get_id()
		);
		$this->initialize_woocommerce_checkout_context();
		$key = $this->add_product_to_real_cart( $product->get_id(), array( 'fields' => array( 'matrix' => '1-10', 'sizes' => array( 'Small' => '3' ) ), 'conditionally_hidden' => $hidden ? 'matrix' : '' ) );
		$this->assertNotFalse( $key );
		$_POST['ppom']['conditionally_hidden'] = $hidden ? '' : 'matrix';
		$this->reload_real_cart_from_session();
		WC()->cart->calculate_totals();
		$this->assertSame( $hidden ? 16.0 : 20.0, (float) WC()->cart->get_cart_item( $key )['data']->get_price() );
	}

	/**
	 * @dataProvider matrix_visibility_cases
	 * @param bool $hidden Whether the linked quantities field is hidden.
	 * @return void
	 */
	public function test_hidden_linked_quantities_preserve_requested_cart_quantity( bool $hidden ): void {
		$product = $this->create_simple_product( array( 'regular_price' => '10', 'virtual' => true ) );
		$this->insert_ppom_meta( array( $this->build_reveal_field(), $this->revealed_by_yes( $this->build_quantities_field( 'sizes', 'Sizes', array( array( 'option' => 'Small', 'price' => '2' ) ) ) ) ), $product->get_id() );
		$this->initialize_woocommerce_checkout_context();
		$key = $this->add_product_to_real_cart( $product->get_id(), array( 'fields' => array( 'sizes' => array( 'Small' => '3' ) ), 'conditionally_hidden' => $hidden ? 'sizes' : '' ), 3 );
		$this->assertNotFalse( $key );
		$this->assertSame( $hidden ? 3 : 1, WC()->cart->get_cart_item( $key )['quantity'] );
	}

	/** @return array<string, array{string, string}> */
	public function legacy_quantity_price_cases(): array {
		return array(
			'quantities option' => array( 'quantities', '2' ),
			'quantities default' => array( 'quantities', '' ),
			'variation matrix default' => array( 'vqmatrix', '' ),
			'quantity pack default' => array( 'qtypack', '' ),
		);
	}

	/**
	 * @dataProvider legacy_quantity_price_cases
	 * @param string $type Field type.
	 * @param string $price Saved option price.
	 * @return void
	 */
	public function test_legacy_hidden_matrix_preserves_quantity_prices( string $type, string $price ): void {
		$this->set_ppom_option( 'ppom_legacy_price', 'yes' );
		$product = $this->create_simple_product( array( 'regular_price' => '10', 'virtual' => true ) );
		$field = $this->build_quantities_field( 'sizes', 'Sizes', array( array( 'option' => 'Small', 'option_id' => 'small', 'price' => $price ) ), array( 'type' => $type, 'default_price' => '2', 'unlink_order_qty' => 'on', 'row_options' => array( array( 'option' => 'Red', 'option_id' => 'red' ) ) ) );
		$meta_id = $this->insert_ppom_meta( array( $this->build_reveal_field(), $this->revealed_by_yes( $this->build_price_matrix_field( 'matrix', array( array( 'option' => '1-10', 'price' => '20' ) ) ) ), $field ), $product->get_id() );
		$this->initialize_woocommerce_checkout_context();
		$label = 'vqmatrix' === $type ? 'Small-Red' : 'Small';
		$key = $this->add_product_to_real_cart( $product->get_id(), array( 'fields' => array( 'id' => $meta_id, 'matrix' => '1-10', 'sizes' => array( $label => '3' ) ), 'conditionally_hidden' => 'matrix' ) );
		$this->assertNotFalse( $key, wp_json_encode( wc_get_notices() ) );
		$_POST['ppom']['conditionally_hidden'] = '';
		$item = WC()->cart->get_cart_item( $key );
		$item['data'] = wc_get_product( $product->get_id() );
		$item = \PPOM\WooCommerce\Cart\CartHandler::update_cart_fees( $item, $item );
		$this->assertSame( 16.0, (float) $item['data']->get_price() );
	}

	/** @return array<string, array{bool, bool}> */
	public function order_payload_cases(): array {
		return array(
			'hidden unslashed' => array( true, false ),
			'visible unslashed' => array( false, false ),
			'hidden slashed' => array( true, true ),
			'visible slashed' => array( false, true ),
		);
	}

	/**
	 * @dataProvider order_payload_cases
	 * @param bool $hidden Whether the matrix and measurement are hidden.
	 * @param bool $slashed Whether WordPress has slashed the request.
	 * @return void
	 */
	public function test_order_payload_excludes_hidden_auxiliary_field_data( bool $hidden, bool $slashed ): void {
		$product = $this->create_simple_product( array( 'regular_price' => '10', 'virtual' => true ) );
		$matrix = $this->build_price_matrix_field( 'matrix', array( array( 'option' => '1-10', 'price' => '20' ) ) );
		$this->insert_ppom_meta( array( $this->build_reveal_field(), $this->revealed_by_yes( $matrix ), $this->revealed_by_yes( array( 'type' => 'measure', 'title' => 'Length', 'data_name' => 'length' ) ) ), $product->get_id() );
		$this->initialize_woocommerce_checkout_context();
		$ranges = \PPOM\Support\Helpers::convert_ranges_for_client( \PPOM\Support\Helpers::convert_options_to_key_val( $matrix['options'], $matrix, $product ) );
		$row = array( 'apply' => 'matrix', 'data_name' => 'matrix', 'price' => '20' );
		$payload = array( 'fields' => array( 'matrix' => '1-10', 'length' => '3' ), 'conditionally_hidden' => $hidden ? 'matrix,length' : '', 'ppom_pricematrix' => wp_json_encode( $ranges ), 'ppom_option_price' => wp_json_encode( array( $row ) ), 'unit' => array( 'length' => 'cm' ) );
		$key = $this->add_product_to_real_cart( $product->get_id(), $slashed ? wp_slash( $payload ) : $payload );
		$this->assertNotFalse( $key );
		$_POST['ppom']['conditionally_hidden'] = $hidden ? '' : 'matrix,length';
		$order = $this->create_order_from_real_cart();
		$saved = $this->get_first_order_item( $order )->get_meta( '_ppom_fields', true );
		foreach ( array( 'ppom_pricematrix', 'ppom_option_price', 'unit' ) as $key ) {
			if ( $hidden ) {
				$this->assertArrayNotHasKey( $key, $saved );
			} else {
				$this->assertSame( 'unit' === $key ? $payload[ $key ] : json_decode( $payload[ $key ], true ), 'unit' === $key ? $saved[ $key ] : json_decode( $saved[ $key ], true ) );
			}
		}
	}

	/** @return array<string, array{bool}> */
	public function request_slashing_cases(): array {
		return array( 'unslashed' => array( false ), 'slashed' => array( true ) );
	}

	/**
	 * @dataProvider request_slashing_cases
	 * @param bool $slashed Whether WordPress has slashed the request.
	 * @return void
	 */
	public function test_order_payload_preserves_visible_rows_and_units_when_filtering_hidden_data( bool $slashed ): void {
		$product = $this->create_simple_product( array( 'regular_price' => '10', 'virtual' => true ) );
		$this->insert_ppom_meta(
			array(
				$this->build_reveal_field(),
				$this->revealed_by_yes( $this->build_select_field( 'extra', 'Extra', array( array( 'option' => 'Paid', 'price' => '5' ) ) ) ),
				$this->build_select_field( 'keep', 'Keep', array( array( 'option' => 'Paid', 'price' => '7' ) ) ),
				$this->revealed_by_yes( array( 'type' => 'measure', 'title' => 'Length', 'data_name' => 'length' ) ),
				array( 'type' => 'measure', 'title' => 'Width', 'data_name' => 'width' ),
			),
			$product->get_id()
		);
		$this->initialize_woocommerce_checkout_context();
		$visible_row = array( 'apply' => 'variable', 'data_name' => 'keep', 'price' => '7', 'label' => 'Size "Large" \\ Back' );
		$payload = array( 'fields' => array( 'extra' => 'Paid', 'keep' => 'Paid', 'length' => '3', 'width' => '4' ), 'conditionally_hidden' => 'extra,length', 'unit' => array( 'length' => 'cm', 'width' => 'm' ), 'ppom_option_price' => wp_json_encode( array( array( 'apply' => 'variable', 'data_name' => 'extra', 'price' => '5' ), $visible_row ) ) );
		$key = $this->add_product_to_real_cart( $product->get_id(), $slashed ? wp_slash( $payload ) : $payload );
		$this->assertNotFalse( $key );
		$_POST = array();
		$saved = $this->get_first_order_item( $this->create_order_from_real_cart() )->get_meta( '_ppom_fields', true );
		$this->assertArrayNotHasKey( 'extra', $saved['fields'] );
		$this->assertSame( 'Paid', $saved['fields']['keep'] );
		$this->assertSame( array( 'width' => 'm' ), $saved['unit'] );
		$this->assertSame( array( $visible_row ), json_decode( $saved['ppom_option_price'], true ) );
	}

	/**
	 * @return array<string, array{bool, bool}>
	 */
	public function product_visibility_cases(): array {
		return array(
			'simple hidden'    => array( false, true ),
			'simple visible'   => array( false, false ),
			'variable hidden'  => array( true, true ),
			'variable visible' => array( true, false ),
		);
	}

	/**
	 * @dataProvider product_visibility_cases
	 * @param bool $variable Use a variable product.
	 * @param bool $hidden   Hide the paid selection.
	 * @return void
	 */
	public function test_retained_select_respects_cart_visibility_through_checkout( bool $variable, bool $hidden ): void {
		$variation_id = 0;
		if ( $variable ) {
			$products     = $this->create_variable_product_with_variation( array(), array( 'regular_price' => '10', 'virtual' => true ) );
			$product      = $products['product'];
			$variation_id = $products['variation']->get_id();
		} else {
			$product = $this->create_simple_product( array( 'regular_price' => '10', 'virtual' => true ) );
		}

		$this->insert_ppom_meta(
			array(
				$this->build_select_field( 'isp_pack', 'Interference suppression pack?', array( array( 'option' => 'No' ), array( 'option' => 'Yes' ) ) ),
				$this->build_select_field(
					'no_of_motors',
					'No. of motors?',
					array( array( 'option' => 'Two', 'price' => '5' ) ),
					array(
						'default_value' => 'Two',
						'logic'         => 'on',
						'conditions'    => array(
							'visibility' => 'Show',
							'bound'      => 'All',
							'rules'      => array( array( 'elements' => 'isp_pack', 'operators' => 'is', 'element_values' => 'Yes' ) ),
						),
					)
				),
			),
			$product->get_id()
		);
		$this->initialize_woocommerce_checkout_context();
		$key = $this->add_product_to_real_cart(
			$product->get_id(),
			array(
				'fields'               => array( 'isp_pack' => $hidden ? 'No' : 'Yes', 'no_of_motors' => 'Two' ),
				'conditionally_hidden' => $hidden ? 'no_of_motors' : '',
			),
			1,
			$variation_id
		);
		$this->assertNotFalse( $key );
		$expected = $hidden ? 10.0 : 15.0;

		// An unrelated product submission must not change this cart item's visibility.
		$_POST['ppom']['conditionally_hidden'] = $hidden ? '' : 'no_of_motors';
		WC()->cart->calculate_totals();
		$this->assertSame( $expected, (float) WC()->cart->get_cart_item( $key )['data']->get_price() );
		$reloaded = $this->reload_real_cart_from_session();
		$this->assertSame( $expected, (float) $reloaded[ $key ]['data']->get_price() );

		$item         = $reloaded[ $key ];
		$item['data'] = wc_get_product( $variation_id ?: $product->get_id() );
		ModernLineItemPricing::apply_to_cart_item( $item, $item );
		$this->assertSame( $expected, (float) $item['data']->get_price() );

		WC()->cart->calculate_totals();
		WC()->cart->calculate_totals();
		$this->assertSame( $expected, (float) WC()->cart->get_total( 'edit' ) );
		$order = $this->create_order_from_real_cart();
		$this->assertSame( $expected, (float) $order->get_total() );
		$order_item = $this->get_first_order_item( $order );
		if ( $hidden ) {
			$this->assertSame( '', $order_item->get_meta( 'no_of_motors', true ) );
			$this->assertArrayNotHasKey( 'no_of_motors', $order_item->get_meta( '_ppom_fields', true )['fields'] );
		} else {
			$this->assertStringContainsString( 'Two', $order_item->get_meta( 'no_of_motors', true ) );
			$this->assertSame( 'Two', $order_item->get_meta( '_ppom_fields', true )['fields']['no_of_motors'] );
		}
	}

	/**
	 * @return void
	 */
	public function test_hidden_one_time_selection_is_excluded_by_both_fee_paths(): void {
		$product = $this->create_simple_product( array( 'regular_price' => '10', 'virtual' => true ) );
		$this->insert_ppom_meta(
			array( $this->build_reveal_field(), $this->revealed_by_yes( $this->build_select_field( 'extra', 'Extra', array( array( 'option' => 'Paid', 'price' => '5' ) ), array( 'onetime' => 'on' ) ) ) ),
			$product->get_id()
		);
		$this->initialize_woocommerce_checkout_context();
		$key = $this->add_product_to_real_cart( $product->get_id(), array( 'fields' => array( 'extra' => 'Paid' ), 'conditionally_hidden' => 'extra' ) );
		$this->assertNotFalse( $key );
		$_POST['ppom']['conditionally_hidden'] = '';

		foreach ( array( Engine::class, ModernCartFeeApplicator::class ) as $pricing ) {
			WC()->cart->fees_api()->remove_all_fees();
			if ( Engine::class === $pricing ) {
				Engine::price_cart_fee( WC()->cart );
			} else {
				ModernCartFeeApplicator::apply_to_cart( WC()->cart );
			}
			$this->assertSame( array(), WC()->cart->get_fees() );
		}
	}

	/**
	 * @return array<string, array{string, string|array<array-key, string>}>
	 */
	public function hidden_field_cases(): array {
		return array(
			'radio'      => array( 'radio', 'Paid' ),
			'checkbox'   => array( 'checkbox', array( 'Paid' ) ),
			'text'       => array( 'text', 'Retained text' ),
			'measure'    => array( 'measure', '3' ),
			'quantities' => array( 'quantities', array( 'Paid' => '3' ) ),
		);
	}

	/**
	 * @dataProvider hidden_field_cases
	 * @param string                         $type  Field type.
	 * @param string|array<array-key, string> $value Retained field value.
	 * @return void
	 */
	public function test_hidden_fields_generate_no_rows_or_quantity_changes( string $type, $value ): void {
		$product = $this->create_simple_product( array( 'regular_price' => '10' ) );
		$this->insert_ppom_meta(
			array( $this->build_select_field( 'extra', 'Extra', array( array( 'option' => 'Paid', 'price' => '5' ) ), array( 'type' => $type, 'price' => '5', 'price-multiplier' => '2' ) ) ),
			$product->get_id()
		);
		$quantity = 1;
		$rows     = Engine::get_field_prices(
			array( 'extra' => $value ),
			$product->get_id(),
			$quantity,
			0,
			array( 'ppom' => array( 'conditionally_hidden' => 'other,extra,extra' ) )
		);
		$this->assertSame( array(), $rows );
		$this->assertSame( 1, $quantity );
	}

	/**
	 * @return void
	 */
	public function test_bulk_quantity_uses_its_own_payload_without_mutating_quantity_when_hidden(): void {
		$product = $this->create_simple_product();
		$this->insert_ppom_meta(
			array(
				array(
					'type'      => 'bulkquantity',
					'title'     => 'Bulk',
					'data_name' => 'bulk',
					'options'   => wp_json_encode( array( array( 'Quantity Range' => '1-10', 'Base Price' => '5', 'ID' => '7' ) ) ),
				),
			),
			$product->get_id()
		);
		$quantity = 1;
		$_POST['ppom']['conditionally_hidden'] = '';
		$rows = Engine::get_field_prices( array( 'bulk' => array( 'qty' => '3', 'option' => 'Base Price' ) ), $product->get_id(), $quantity, 0, array( 'ppom' => array( 'conditionally_hidden' => 'bulk' ) ) );
		$this->assertSame( array(), $rows );
		$this->assertSame( 1, $quantity );
	}

	/**
	 * @return void
	 */
	public function test_missing_visibility_payload_keeps_visible_selection_priced(): void {
		$product = $this->create_simple_product();
		$this->insert_ppom_meta( array( $this->build_select_field( 'extra', 'Extra', array( array( 'option' => 'Paid', 'price' => '5' ) ) ) ), $product->get_id() );
		$_POST['ppom']['conditionally_hidden'] = 'extra';
		foreach ( array( null, array(), array( 'ppom' => array() ), array( 'ppom' => array( 'conditionally_hidden' => null ) ) ) as $item ) {
			$quantity = 1;
			$rows     = Engine::get_field_prices( array( 'extra' => 'Paid' ), $product->get_id(), $quantity, 0, $item );
			$this->assertCount( 1, $rows );
			$this->assertSame( 5.0, Engine::price_get_addon_total( $rows ) );
		}
	}

	/**
	 * @return void
	 */
	public function test_hidden_matrix_cannot_replace_base_during_another_submission(): void {
		$product = $this->create_simple_product( array( 'regular_price' => '10', 'virtual' => true ) );
		$this->insert_ppom_meta( array( $this->build_reveal_field(), $this->revealed_by_yes( $this->build_price_matrix_field( 'matrix', array( array( 'option' => '1-10', 'price' => '20' ) ) ) ) ), $product->get_id() );
		$this->initialize_woocommerce_checkout_context();
		$key = $this->add_product_to_real_cart( $product->get_id(), array( 'fields' => array( 'matrix' => '1-10' ), 'conditionally_hidden' => 'matrix' ) );
		$this->assertNotFalse( $key );
		$_POST['ppom']['conditionally_hidden'] = '';
		$this->reload_real_cart_from_session();
		WC()->cart->calculate_totals();
		$this->assertSame( 10.0, (float) WC()->cart->get_cart_item( $key )['data']->get_price() );
		$item = WC()->cart->get_cart_item( $key );
		$enriched = \PPOM\Pricing\PriceMatrixCartItemEnricher::enrich_from_session( $item, $item );
		$this->assertSame( array(), $enriched['ppom']['price_matrix_found'] );
		$item['ppom']['conditionally_hidden'] = '';
		$_POST['ppom']['conditionally_hidden'] = 'matrix';
		$item['data'] = wc_get_product( $product->get_id() );
		ModernLineItemPricing::apply_to_cart_item( $item, $item );
		$this->assertSame( 20.0, (float) $item['data']->get_price() );
	}

	/**
	 * @return void
	 */
	public function test_hidden_discount_matrix_adds_no_fee_on_reload(): void {
		$product = $this->create_simple_product( array( 'regular_price' => '10', 'virtual' => true ) );
		$this->insert_ppom_meta( array( $this->build_reveal_field(), $this->revealed_by_yes( $this->build_price_matrix_field( 'matrix', array( array( 'option' => '1-10', 'price' => '1' ) ), array( 'discount' => 'on', 'discount_type' => 'base' ) ) ) ), $product->get_id() );
		$this->initialize_woocommerce_checkout_context();
		$key = $this->add_product_to_real_cart( $product->get_id(), array( 'fields' => array( 'matrix' => '1-10' ), 'conditionally_hidden' => 'matrix' ) );
		$this->assertNotFalse( $key );
		$_POST = array();
		$this->reload_real_cart_from_session();
		foreach ( array( 'price_cart_fee', 'apply_to_cart' ) as $method ) {
			WC()->cart->fees_api()->remove_all_fees();
			$pricing = 'price_cart_fee' === $method ? Engine::class : ModernCartFeeApplicator::class;
			$pricing::$method( WC()->cart );
			$this->assertSame( array(), WC()->cart->get_fees() );
		}
	}

	/**
	 * @return void
	 */
	public function test_hidden_quantities_keep_cart_checkout_and_order_quantity(): void {
		$product = $this->create_simple_product( array( 'regular_price' => '10', 'virtual' => true ) );
		$this->insert_ppom_meta( array( $this->build_reveal_field(), $this->revealed_by_yes( $this->build_quantities_field( 'sizes', 'Sizes', array( array( 'option' => 'Small', 'price' => '2' ), array( 'option' => 'Large', 'price' => '3' ) ) ) ) ), $product->get_id() );
		$this->initialize_woocommerce_checkout_context();
		$key = $this->add_product_to_real_cart( $product->get_id(), array( 'fields' => array( 'sizes' => array( 'Small' => '3', 'Large' => '2' ) ), 'conditionally_hidden' => 'sizes' ) );
		$this->assertNotFalse( $key );
		$cart_item = WC()->cart->get_cart_item( $key );
		$this->assertSame( '1', \PPOM\WooCommerce\Cart\CartHandler::control_cart_quantity( '1', $key ) );
		$this->assertSame( '1', \PPOM\WooCommerce\Cart\CartHandler::control_checkout_quantity( '1', $cart_item, $key ) );
		$order = $this->create_order_from_real_cart();
		$item  = $this->get_first_order_item( $order );
		$this->assertSame( 1, \PPOM\WooCommerce\Cart\CartHandler::control_order_item_quantity( 1, $item ) );
		$this->assertArrayNotHasKey( 'sizes', $item->get_meta( '_ppom_fields', true )['fields'] );

		// Previously saved orders can still contain the retained hidden values.
		$item->update_meta_data( '_ppom_fields', $cart_item['ppom'] );
		$item->save();
		$this->assertSame( 1, \PPOM\WooCommerce\Cart\CartHandler::control_order_item_quantity( 1, $item ) );
		$this->assertSame( '1', \PPOM\WooCommerce\Cart\CartHandler::control_oder_item_quantity( '1', $item ) );
		$this->assertSame( '1', \PPOM\WooCommerce\Cart\CartHandler::control_email_item_quantity( '1', $item ) );
	}
}
