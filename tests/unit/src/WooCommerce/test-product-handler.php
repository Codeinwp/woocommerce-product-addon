<?php
/**
 * Unit tests for PPOM\WooCommerce\Product\ProductHandler helpers.
 *
 * @package ppom-pro
 */

use PPOM\WooCommerce\Cart\CartHandler;
use PPOM\WooCommerce\Product\ProductHandler;

/**
 * @covers \PPOM\WooCommerce\Product\ProductHandler
 */
class Test_Product_Handler extends PPOM_Test_Case {

	/**
	 * @var list<array{title: string, price: string, link: string, id: string, image_id: string, option_id: string}>
	 */
	private const STICKER_IMAGES = array(
		array(
			'title'     => 'A',
			'price'     => '',
			'link'      => 'https://example.com/a.png',
			'id'        => '9001',
			'image_id'  => '9001',
			'option_id' => 'image_1',
		),
		array(
			'title'     => 'B',
			'price'     => '',
			'link'      => 'https://example.com/b.png',
			'id'        => '9002',
			'image_id'  => '9002',
			'option_id' => 'image_2',
		),
	);

	/**
	 * @return void
	 */
	public function test_field_requires_add_to_cart_schema_checks_false_without_data_name() {
		$this->assertFalse(
			ProductHandler::field_requires_add_to_cart_schema_checks(
				array(
					'type'    => 'text',
					'required' => 'on',
				)
			)
		);
	}

	/**
	 * @return void
	 */
	public function test_field_requires_add_to_cart_schema_checks_false_when_optional_without_min_max() {
		$this->assertFalse(
			ProductHandler::field_requires_add_to_cart_schema_checks(
				array(
					'data_name' => 'size',
					'type'      => 'select',
				)
			)
		);
	}

	/**
	 * @return void
	 */
	public function test_field_requires_add_to_cart_schema_checks_true_when_required() {
		$this->assertTrue(
			ProductHandler::field_requires_add_to_cart_schema_checks(
				array(
					'data_name' => 'size',
					'required'  => 'on',
				)
			)
		);
	}

	/**
	 * @return void
	 */
	public function test_field_requires_add_to_cart_schema_checks_true_when_min_or_max_checked() {
		$this->assertTrue(
			ProductHandler::field_requires_add_to_cart_schema_checks(
				array(
					'data_name'   => 'opts',
					'min_checked' => '1',
				)
			)
		);

		$this->assertTrue(
			ProductHandler::field_requires_add_to_cart_schema_checks(
				array(
					'data_name'   => 'opts',
					'max_checked' => '3',
				)
			)
		);
	}

	/**
	 * When ppom_option_price is missing but the field selections carry a price,
	 * validate_product() must compute prices server-side and allow the cart.
	 *
	 * @return void
	 */
	public function test_validate_product_legacy_mode_computes_price_server_side_when_js_price_missing() {
		$product    = $this->create_simple_product();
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

		$this->set_ppom_option( 'ppom_legacy_price', 'yes' );

		$_POST['ppom'] = array(
			'fields' => array(
				'id'   => (string) $meta_id,
				'size' => 'Large',
			),
		);

		$result = ProductHandler::validate_product( true, $product_id, 1 );

		$this->assertTrue( $result );
		$this->assertNotEmpty( $_POST['ppom']['ppom_option_price'] );

		$decoded = json_decode( $_POST['ppom']['ppom_option_price'], true );
		$this->assertIsArray( $decoded );
		$this->assertCount( 1, $decoded );
		$this->assertSame( 'variable', $decoded[0]['apply'] );
		$this->assertEquals( '5.00', $decoded[0]['price'] );
		$this->assertSame( 'size', $decoded[0]['data_name'] );
	}

	/**
	 * The server-built payload takes a percentage option of the selected variation's
	 * price, not of the parent's, which is the cheapest variation.
	 */
	public function test_validate_product_legacy_mode_prices_percent_option_from_selected_variation(): void {
		$created = $this->create_variable_product_with_variation( array(), array( 'regular_price' => '200' ) );
		$parent  = $created['product'];
		$cheaper = new WC_Product_Variation();
		$cheaper->set_parent_id( $parent->get_id() );
		$cheaper->set_status( 'publish' );
		$cheaper->set_regular_price( '100' );
		$cheaper->save();
		WC_Product_Variable::sync( $parent->get_id() );

		$meta_id = $this->insert_ppom_meta(
			array( $this->build_select_field( 'upgrade', 'Upgrade', array( array( 'option' => 'Yes', 'price' => '10%' ) ) ) ),
			$parent->get_id()
		);

		$this->set_ppom_option( 'ppom_legacy_price', 'yes' );

		$_POST['ppom'] = array(
			'fields' => array(
				'id'      => (string) $meta_id,
				'upgrade' => 'Yes',
			),
		);

		$this->assertTrue( ProductHandler::validate_product( true, $parent->get_id(), 1, $created['variation']->get_id() ) );

		$decoded = json_decode( $_POST['ppom']['ppom_option_price'], true );
		$this->assertEqualsWithDelta( 20.0, (float) $decoded[0]['price'], 0.001, '10% of the 200 variation, not of the 100 one.' );
	}

	/**
	 * When ppom_option_price is already populated, validate_product() must
	 * leave it untouched and pass validation normally.
	 *
	 * @return void
	 */
	public function test_validate_product_legacy_mode_leaves_existing_option_price_intact() {
		$product    = $this->create_simple_product();
		$product_id = $product->get_id();

		$meta_id = $this->insert_ppom_meta(
			array(
				$this->build_select_field(
					'size',
					'Size',
					array(
						array( 'option' => 'Large', 'price' => '5.00' ),
					)
				),
			),
			$product_id
		);

		$this->set_ppom_option( 'ppom_legacy_price', 'yes' );

		$existing_price = wp_json_encode( array( array( 'apply' => 'variable', 'price' => '5.00', 'data_name' => 'size' ) ) );

		$_POST['ppom'] = array(
			'fields'           => array(
				'id'   => (string) $meta_id,
				'size' => 'Large',
			),
			'ppom_option_price' => $existing_price,
		);

		$result = ProductHandler::validate_product( true, $product_id, 1 );

		$this->assertTrue( $result );
		$this->assertSame( $existing_price, $_POST['ppom']['ppom_option_price'] );
	}
	/**
	 * Builds a product with one file field and posts a single row for it.
	 *
	 * @param bool   $required Whether the field is required.
	 * @param string $org      Posted file reference.
	 *
	 * @return int Product ID.
	 */
	private function post_file_row( bool $required, string $org ): int {
		$product_id = $this->create_simple_product()->get_id();
		$meta_id    = $this->insert_ppom_meta(
			array( $this->build_file_field( 'design_file', 'Design', array( 'required' => $required ? 'on' : '' ) ) ),
			$product_id
		);

		$_POST['ppom'] = array(
			'fields' => array(
				'id'          => (string) $meta_id,
				'design_file' => array( 0 => array( 'org' => $org ) ),
			),
		);

		return $product_id;
	}

	/**
	 * Required-upload validation uses the rows that survive the ownership
	 * check: a required field whose only row is not the visitor's own blocks
	 * add-to-cart, the visitor's own upload passes, and an optional field is
	 * never a reason to reject.
	 *
	 * @return void
	 */
	public function test_required_upload_validation_uses_owned_rows() {
		WC()->session = new WC_Session_Handler();
		WC()->session->init();
		WC()->session->set( 'ppom_uploaded_files', array( 'mine.aaa111.png' ) );

		$product_id = $this->post_file_row( true, 'someone-else.bbb222.png' );
		$this->assertFalse( ProductHandler::validate_product( true, $product_id, 1 ) );
		$this->assertStringContainsString( 'Design is a required field', wp_strip_all_tags( wc_print_notices( true ) ) );

		$product_id = $this->post_file_row( true, 'mine.aaa111.png' );
		$this->assertTrue( ProductHandler::validate_product( true, $product_id, 1 ), 'The visitor\'s own upload passes.' );

		$product_id = $this->post_file_row( false, 'someone-else.bbb222.png' );
		$this->assertTrue( ProductHandler::validate_product( true, $product_id, 1 ), 'An optional field is not rejected.' );
	}

	/**
	 * @return void
	 */
	public function test_required_upload_ignores_a_forged_hide_of_a_shown_field(): void {
		// Browser validation leaves only the upload check on the server.
		$this->set_ppom_option( 'ppom_enable_client_validation', 'yes' );
		$product_id = $this->create_simple_product()->get_id();
		$design     = $this->revealed_by_yes( $this->build_file_field( 'design_file', 'Design', array( 'required' => 'on' ) ) );
		$this->insert_ppom_meta( array( $this->build_reveal_field(), $design ), $product_id );

		$foreign = array( array( 'org' => 'someone-else.bbb222.png' ) );
		foreach ( array( array(), array( 'design_file' => $foreign ) ) as $upload ) {
			$_POST['ppom'] = array( 'fields' => array_merge( array( 'reveal' => 'Yes' ), $upload ), 'conditionally_hidden' => 'design_file' );
			$this->assertFalse( ProductHandler::validate_product( true, $product_id, 1 ) );
		}

		$_POST['ppom']['fields']['reveal'] = 'No';
		$this->assertTrue( ProductHandler::validate_product( true, $product_id, 1 ) );
	}

	/**
	 * @return void
	 */
	public function test_woopayments_express_buttons_unsupported_for_ppom_products() {
		$ppom_product = $this->create_simple_product();
		$this->insert_ppom_meta( array( $this->build_text_field( 'engraving', 'Engraving' ) ), $ppom_product->get_id() );
		$plain_product = $this->create_simple_product();

		foreach ( array( 'wcpay_payment_request_is_product_supported', 'wcpay_woopay_button_is_product_supported' ) as $hook ) {
			$this->assertFalse( apply_filters( $hook, true, $ppom_product ), $hook . ': PPOM product' );
			$this->assertTrue( apply_filters( $hook, true, $plain_product ), $hook . ': product without PPOM' );
			$this->assertFalse( apply_filters( $hook, false, $plain_product ), $hook . ': gateway verdict kept' );
			$this->assertFalse( apply_filters( $hook, false, null ), $hook . ': no product' );
		}
	}

	/**
	 * @return void
	 */
	public function test_stripe_express_buttons_hidden_on_ppom_product_page() {
		$ppom_product = $this->create_simple_product();
		$this->insert_ppom_meta( array( $this->build_text_field( 'engraving', 'Engraving' ) ), $ppom_product->get_id() );
		$plain_product = $this->create_simple_product();
		$ppom_post     = get_post( $ppom_product->get_id() );

		$this->go_to( get_permalink( $ppom_product->get_id() ) );
		$this->assertTrue( apply_filters( 'wc_stripe_hide_payment_request_on_product_page', false, $ppom_post ) );

		$this->go_to( get_permalink( $plain_product->get_id() ) );
		$this->assertFalse( apply_filters( 'wc_stripe_hide_payment_request_on_product_page', false, get_post( $plain_product->get_id() ) ) );

		// Stripe's one-off location migration runs this filter outside product pages.
		$this->go_to( home_url( '/' ) );
		$this->assertFalse( apply_filters( 'wc_stripe_hide_payment_request_on_product_page', false, $ppom_post ) );
	}

	/**
	 * @return void
	 */
	public function test_store_api_add_item_rejects_missing_required_ppom_field() {
		$product = $this->create_simple_product();
		$this->insert_ppom_meta( array( $this->build_text_field( 'engraving', 'Engraving', array( 'required' => 'on' ) ) ), $product->get_id() );

		$response = $this->store_api_add_item( $product->get_id() );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'ppom_required_field', $response->get_data()['code'] );
		$this->assertSame( 'Engraving is a required field', $response->get_data()['message'] );
	}

	/**
	 * @return void
	 */
	public function test_store_api_add_item_allows_products_without_required_fields() {
		$optional = $this->create_simple_product();
		$this->insert_ppom_meta( array( $this->build_text_field( 'note', 'Note' ) ), $optional->get_id() );

		$plain = $this->create_simple_product();

		foreach ( array( $optional, $plain ) as $product ) {
			$this->assertSame( 201, $this->store_api_add_item( $product->get_id() )->get_status(), $product->get_name() );
		}

		$this->insert_ppom_meta(
			array(
				$this->build_text_field( 'note', 'Note' ),
				$this->build_text_field( 'engraving', 'Engraving', array( 'required' => 'on' ) ),
			),
			$optional->get_id()
		);
		$this->assertSame( 400, $this->store_api_add_item( $optional->get_id() )->get_status(), 'Adding a required field blocks the same product.' );
	}

	/**
	 * A form-encoded Store API request can post a `ppom` key without the required value.
	 *
	 * @return void
	 */
	public function test_store_api_add_item_checks_posted_ppom_values() {
		$product = $this->create_simple_product();
		$this->insert_ppom_meta( array( $this->build_text_field( 'engraving', 'Engraving', array( 'required' => 'on' ) ) ), $product->get_id() );

		$payloads = array(
			'marker only'  => array( 'marker' => '1' ),
			'empty fields' => array( 'fields' => array() ),
			'empty value'  => array( 'fields' => array( 'engraving' => '' ) ),
			'empty array'  => array( 'fields' => array( 'engraving' => array( '' ) ) ),
			'forged hide'  => array( 'conditionally_hidden' => 'engraving' ),
			'foreign row'  => array( 'fields' => array( 'engraving' => array( array( 'org' => '..' ) ) ) ),
		);
		foreach ( $payloads as $label => $payload ) {
			$this->assertSame( 400, $this->store_api_add_item( $product->get_id(), $payload )->get_status(), $label );
		}

		$this->assertSame( 201, $this->store_api_add_item( $product->get_id(), array( 'fields' => array( 'engraving' => 'Hello' ) ) )->get_status() );
	}

	/**
	 * The Store API checks selection limits itself when browser validation replaces the classic check.
	 *
	 * @return void
	 */
	public function test_store_api_add_item_respects_selection_limits(): void {
		$product = $this->create_product_with_selection_limits();
		// Not registered while client-side validation is enabled.
		remove_filter( 'woocommerce_add_to_cart_validation', 'ppom_woocommerce_validate_product', 10 );

		$posted = $this->posted_images();
		$extras = array( 'Red', 'Blue' );

		$response = $this->store_api_add_item( $product->get_id(), wp_slash( array( 'fields' => array( 'sticker' => $posted, 'extras' => $extras ) ) ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'ppom_invalid_selection', $response->get_data()['code'] );
		$this->assertSame( 'You can select maximum 1 options for Sticker field.', $response->get_data()['message'] );

		$response = $this->store_api_add_item( $product->get_id(), array( 'fields' => array( 'extras' => array( 'Red' ) ) ) );
		$this->assertSame( 'You must select at least 2 options for Extras field.', $response->get_data()['message'] );

		$allowed = wp_slash( array( 'fields' => array( 'sticker' => array( $posted[0] ), 'extras' => $extras ) ) );
		$this->assertSame( 201, $this->store_api_add_item( $product->get_id(), $allowed )->get_status() );
		$this->assertSame( 201, $this->store_api_add_item( $product->get_id() )->get_status(), 'An add without PPOM values passes, as on the product form.' );
	}

	/**
	 * An Images field with a maximum of one and an optional Checkbox field with a minimum of two.
	 *
	 * @return WC_Product
	 */
	private function create_product_with_selection_limits(): WC_Product {
		$product = $this->create_simple_product( array( 'virtual' => true ) );
		$this->insert_ppom_meta(
			array(
				array(
					'type'             => 'image',
					'title'            => 'Sticker',
					'data_name'        => 'sticker',
					'multiple_allowed' => 'on',
					'max_checked'      => '1',
					'images'           => self::STICKER_IMAGES,
				),
				$this->build_checkbox_field(
					'extras',
					'Extras',
					array( array( 'option' => 'Red' ), array( 'option' => 'Blue' ) ),
					array( 'min_checked' => '2' )
				),
			),
			$product->get_id()
		);

		return $product;
	}

	/**
	 * @return list<string> Both images as the product form posts them, without slashes.
	 */
	private function posted_images(): array {
		return array_map( static fn( array $image ): string => (string) wp_json_encode( $image ), self::STICKER_IMAGES );
	}

	/**
	 * Client-side validation leaves the classic add-to-cart check unregistered.
	 *
	 * @return void
	 */
	public function test_form_add_respects_selection_limits_with_client_validation(): void {
		$this->set_ppom_option( 'ppom_enable_client_validation', 'yes' );
		remove_filter( 'woocommerce_add_to_cart_validation', 'ppom_woocommerce_validate_product', 10 );
		$product = $this->create_product_with_selection_limits();
		$this->initialize_woocommerce_checkout_context();
		$posted = $this->posted_images();
		$extras = array( 'Red', 'Blue' );

		$this->assertTrue( apply_filters( 'woocommerce_add_to_cart_validation', true, $product->get_id(), 1 ) );
		$this->assertFalse( $this->add_product_to_real_cart( $product->get_id(), wp_slash( array( 'fields' => array( 'sticker' => $posted, 'extras' => $extras ) ) ) ) );
		$this->assertTrue( wc_has_notice( 'You can select maximum 1 options for Sticker field.', 'error' ) );

		wc_clear_notices();
		$this->assertTrue( apply_filters( 'woocommerce_add_to_cart_validation', true, $product->get_id(), 1 ) );
		$this->assertNotFalse( $this->add_product_to_real_cart( $product->get_id(), wp_slash( array( 'fields' => array( 'sticker' => array( $posted[0] ), 'extras' => $extras ) ) ) ) );
	}

	/**
	 * @return void
	 */
	public function test_order_again_respects_selection_limits(): void {
		$product = $this->create_product_with_selection_limits();
		$this->initialize_woocommerce_checkout_context();
		$posted  = $this->posted_images();
		$reorder = static fn( array $fields ): bool => apply_filters( 'woocommerce_add_to_cart_validation', true, $product->get_id(), 1, 0, array(), array( 'ppom' => array( 'fields' => $fields ) ) );

		$this->assertFalse( $reorder( array( 'sticker' => $posted, 'extras' => array( 'Red', 'Blue' ) ) ) );
		$this->assertTrue( wc_has_notice( 'You can select maximum 1 options for Sticker field.', 'error' ) );
		$this->assertFalse( $reorder( array( 'extras' => array( 'Red' ) ) ) );
		$this->assertTrue( wc_has_notice( 'You must select at least 2 options for Extras field.', 'error' ) );
		$this->assertTrue( $reorder( array( 'sticker' => array( $posted[0] ), 'extras' => array( 'Red', 'Blue' ) ) ) );
	}

	/**
	 * @return void
	 */
	public function test_checkout_respects_selection_limits_of_stored_lines(): void {
		$product = $this->create_product_with_selection_limits();
		$this->initialize_woocommerce_checkout_context();
		$posted = $this->posted_images();
		$key    = $this->add_product_to_real_cart( $product->get_id(), wp_slash( array( 'fields' => array( 'sticker' => array( $posted[0] ), 'extras' => array( 'Red', 'Blue' ) ) ) ) );
		$this->assertIsString( $key );
		$stored = WC()->cart->get_cart_item( $key );
		unset( $stored['data'] );
		$_POST = array();

		$line = $this->restore_cart_line( $key, $stored );
		WC()->checkout()->check_cart_items();
		$this->assertSame( 0, wc_notice_count( 'error' ) );
		$item = new WC_Order_Item_Product();
		$this->assertSame( $item, apply_filters( 'woocommerce_checkout_create_order_line_item_object', $item, $key, $line ) );

		$stored['ppom']['fields']['sticker'] = $posted;
		$line                                = $this->restore_cart_line( $key, $stored );
		WC()->checkout()->check_cart_items();
		$this->assertTrue( wc_has_notice( 'You can select maximum 1 options for Sticker field.', 'error' ) );
		$this->expectExceptionMessage( 'You can select maximum 1 options for Sticker field.' );
		apply_filters( 'woocommerce_checkout_create_order_line_item_object', $item, $key, $line );
	}

	/**
	 * Direct adds stand aside only while a Store API route is dispatched.
	 *
	 * @return void
	 */
	public function test_direct_add_is_checked_after_a_store_api_request() {
		$product = $this->create_simple_product();
		$this->insert_ppom_meta( array( $this->build_text_field( 'engraving', 'Engraving', array( 'required' => 'on' ) ) ), $product->get_id() );

		$this->assertSame( 400, $this->store_api_add_item( $product->get_id() )->get_status() );

		$cart_key = WC()->cart->add_to_cart( $product->get_id(), 1 );
		WC()->cart->empty_cart();
		wc_clear_notices();

		$this->assertFalse( $cart_key );
	}

	/**
	 * A hide rule that does not match leaves the field shown, so it stays required.
	 *
	 * @return void
	 */
	public function test_store_api_add_item_requires_conditional_field_unless_posted_hidden() {
		$product = $this->create_simple_product();
		$this->insert_ppom_meta(
			array(
				$this->build_checkbox_field( 'gift', 'Gift', array( array( 'option' => 'Yes' ) ) ),
				$this->build_text_field(
					'engraving',
					'Engraving',
					array(
						'required'   => 'on',
						'logic'      => 'on',
						'conditions' => array(
							'visibility' => 'Hide',
							'bound'      => 'Any',
							'rules'      => array(
								array(
									'elements'       => 'gift',
									'operators'      => 'is',
									'element_values' => 'Yes',
								),
							),
						),
					)
				),
			),
			$product->get_id()
		);

		$response = $this->store_api_add_item( $product->get_id() );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'Engraving is a required field', $response->get_data()['message'] );

		$hidden = array(
			'fields'               => array( 'gift' => array( 'Yes' ) ),
			'conditionally_hidden' => 'engraving',
		);
		$this->assertSame( 201, $this->store_api_add_item( $product->get_id(), $hidden )->get_status() );
	}

	/**
	 * A $100 product whose required $30 material is shown once Reveal is Yes.
	 *
	 * @param string $ajax_validation Whether the group validates over AJAX: yes or no.
	 *
	 * @return WC_Product
	 */
	private function create_product_with_conditional_paid_field( string $ajax_validation = 'no' ) {
		$product  = $this->create_simple_product( array( 'regular_price' => '100', 'virtual' => true ) );
		$material = $this->build_select_field( 'materials', 'Materials', array( array( 'option' => 'Oak', 'price' => '30' ) ), array( 'required' => 'on' ) );
		$this->insert_ppom_meta(
			array( $this->build_reveal_field(), $this->revealed_by_yes( $material ) ),
			$product->get_id(),
			array( 'productmeta_validation' => $ajax_validation )
		);
		$this->initialize_woocommerce_checkout_context();

		return $product;
	}

	/**
	 * @return void
	 */
	public function test_store_api_add_item_rejects_a_forged_hide_of_a_shown_conditional_field(): void {
		$product = $this->create_product_with_conditional_paid_field();

		$response = $this->store_api_add_item( $product->get_id(), array( 'fields' => array( 'reveal' => 'Yes' ), 'conditionally_hidden' => 'materials' ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'Materials is a required field', $response->get_data()['message'] );

		$hidden = array( 'fields' => array( 'reveal' => 'No' ), 'conditionally_hidden' => 'materials' );
		$this->assertSame( 201, $this->store_api_add_item( $product->get_id(), $hidden )->get_status() );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function ajax_validation_modes(): array {
		return array( 'server' => array( 'no' ), 'ajax' => array( 'yes' ) );
	}

	/**
	 * @dataProvider ajax_validation_modes
	 *
	 * @param string $mode Whether the group validates over AJAX.
	 *
	 * @return void
	 */
	public function test_form_add_rejects_a_forged_hide_of_a_shown_conditional_field( string $mode ): void {
		$product = $this->create_product_with_conditional_paid_field( $mode );

		$forged = $this->add_product_to_real_cart( $product->get_id(), array( 'fields' => array( 'reveal' => 'Yes' ), 'conditionally_hidden' => 'materials' ) );
		$this->assertFalse( $forged );
		$this->assertTrue( wc_has_notice( 'Materials is a required field', 'error' ) );

		wc_clear_notices();
		$key = $this->add_product_to_real_cart( $product->get_id(), array( 'fields' => array( 'reveal' => 'No' ), 'conditionally_hidden' => 'materials' ) );
		$this->assertNotFalse( $key );
		WC()->cart->calculate_totals();
		$this->assertSame( 100.0, (float) WC()->cart->get_cart_item( $key )['data']->get_price() );
	}

	/**
	 * @return void
	 */
	public function test_validation_rejects_a_forged_hide_of_a_shown_conditional_field(): void {
		$product = $this->create_product_with_conditional_paid_field();

		$_POST['ppom'] = array( 'fields' => array( 'reveal' => 'Yes' ), 'conditionally_hidden' => 'materials' );
		$this->assertFalse( ppom_check_validation( $product->get_id(), $_POST ) );

		wc_clear_notices();
		$_POST['ppom']['fields']['reveal'] = 'No';
		$this->assertTrue( ppom_check_validation( $product->get_id(), $_POST ) );
	}

	/**
	 * @return void
	 */
	public function test_forged_hide_does_not_remove_the_price_or_order_value_of_a_submitted_field(): void {
		$product = $this->create_product_with_conditional_paid_field();

		$key = $this->add_product_to_real_cart( $product->get_id(), array( 'fields' => array( 'reveal' => 'Yes', 'materials' => 'Oak' ), 'conditionally_hidden' => 'materials' ) );
		$this->assertNotFalse( $key );
		WC()->cart->calculate_totals();
		$this->assertSame( 130.0, (float) WC()->cart->get_cart_item( $key )['data']->get_price() );

		$saved = $this->get_first_order_item( $this->create_order_from_real_cart() )->get_meta( '_ppom_fields', true );
		$this->assertSame( 'Oak', $saved['fields']['materials'] );
	}

	/**
	 * @return array<string, array{array<string, string>, bool, float}>
	 */
	public function stored_hidden_lists(): array {
		return array(
			'forged, no value' => array( array( 'reveal' => 'Yes' ), false, 100.0 ),
			'forged, value'    => array( array( 'reveal' => 'Yes', 'materials' => 'Oak' ), true, 130.0 ),
			'genuine'          => array( array( 'reveal' => 'No' ), true, 100.0 ),
		);
	}

	/**
	 * A line stored before the server checked hidden lists carries no marker.
	 *
	 * @dataProvider stored_hidden_lists
	 *
	 * @param array<string, string> $fields   Stored field values.
	 * @param bool                  $accepted Whether checkout accepts the line.
	 * @param float                 $price    Expected line price.
	 *
	 * @return void
	 */
	public function test_checkout_checks_a_hidden_list_stored_before_the_update( array $fields, bool $accepted, float $price ): void {
		$product = $this->create_product_with_conditional_paid_field();
		$key     = $this->add_product_to_real_cart( $product->get_id(), array( 'fields' => array( 'reveal' => 'No' ), 'conditionally_hidden' => 'materials' ) );
		$this->assertIsString( $key );
		$stored = WC()->cart->get_cart_item( $key );
		unset( $stored['data'], $stored['ppom_hidden_list_verified'] );
		$stored['ppom'] = array( 'fields' => $fields, 'conditionally_hidden' => 'materials' );
		$_POST          = array();

		$line = $this->restore_cart_line( $key, $stored );
		$this->assertSame( $price, (float) $line['data']->get_price() );
		WC()->checkout()->check_cart_items();
		$this->assertSame( ! $accepted, wc_has_notice( 'Materials is a required field', 'error' ) );
	}

	/**
	 * @return void
	 */
	public function test_legacy_price_of_a_restored_line_uses_the_checked_hidden_list(): void {
		$this->set_ppom_option( 'ppom_legacy_price', 'yes' );
		$product = $this->create_product_with_conditional_paid_field();
		$meta_id = (string) get_post_meta( $product->get_id(), PPOM_PRODUCT_META_KEY, true );
		$stored  = array(
			'product_id' => $product->get_id(),
			'quantity'   => 1,
			'ppom'       => array( 'fields' => array( 'id' => $meta_id, 'reveal' => 'Yes', 'materials' => 'Oak' ), 'conditionally_hidden' => 'materials' ),
		);

		$line = CartHandler::verify_line_hidden_list( array_merge( $stored, array( 'data' => $product ) ) );
		$line = CartHandler::update_cart_fees( $line, $stored );
		$this->assertSame( 130.0, (float) $line['data']->get_price() );
	}

	/**
	 * @return void
	 */
	public function test_checked_line_keeps_its_hidden_list_when_the_conditions_change(): void {
		$product = $this->create_product_with_conditional_paid_field();
		$key     = $this->add_product_to_real_cart( $product->get_id(), array( 'fields' => array( 'reveal' => 'No' ), 'conditionally_hidden' => 'materials' ) );
		$this->assertIsString( $key );
		$stored = WC()->cart->get_cart_item( $key );
		unset( $stored['data'] );
		$stored['ppom']['fields']['reveal'] = 'Yes';

		$this->assertSame( 'materials', $this->restore_cart_line( $key, $stored )['ppom']['conditionally_hidden'] );
	}

	/**
	 * @param string               $key    Cart item key.
	 * @param array<string, mixed> $stored Session cart line.
	 *
	 * @return array<string, mixed> The loaded line, with totals calculated.
	 */
	private function restore_cart_line( string $key, array $stored ): array {
		WC()->cart->empty_cart();
		WC()->session->set( 'cart', array( $key => $stored ) );
		$session = new WC_Cart_Session( WC()->cart );
		$session->get_cart_from_session();
		WC()->cart->calculate_totals();
		wc_clear_notices();

		return WC()->cart->get_cart_item( $key );
	}

	/**
	 * A hidden repeat is not charged, so its value cannot stand in for the shown field.
	 *
	 * @return void
	 */
	public function test_value_of_a_hidden_repeat_does_not_satisfy_the_shown_field(): void {
		$product = $this->create_product_with_conditional_paid_field();

		$key = $this->add_product_to_real_cart(
			$product->get_id(),
			array(
				'fields'               => array( 'reveal' => 'Yes', 'reveal__clone_1' => 'No', 'materials__clone_1' => 'Oak' ),
				'conditionally_hidden' => 'materials__clone_1',
			)
		);
		$this->assertFalse( $key );
	}

	/**
	 * @return void
	 */
	public function test_reorder_drops_a_forged_hide_saved_on_the_order(): void {
		$product = $this->create_product_with_conditional_paid_field();
		$item    = new WC_Order_Item_Product();
		$item->set_product( $product );
		$payload = array( 'fields' => array( 'reveal' => 'Yes' ), 'conditionally_hidden' => 'materials' );

		$forged = ppom_retain_owned_reorder_files( array( 'ppom' => $payload ), $item );
		$this->assertSame( '', $forged['ppom']['conditionally_hidden'] );

		$payload['fields']['reveal'] = 'No';
		$genuine                     = ppom_retain_owned_reorder_files( array( 'ppom' => $payload ), $item );
		$this->assertSame( 'materials', $genuine['ppom']['conditionally_hidden'] );
	}

	/**
	 * @return void
	 */
	public function test_cart_quantity_ignores_a_forged_hide_of_priced_quantities(): void {
		$product = $this->create_simple_product();
		$sizes   = $this->build_quantities_field( 'sizes', 'Sizes', array( array( 'option' => 'Large', 'price' => '5' ) ) );
		$this->insert_ppom_meta( array( $this->build_reveal_field(), $this->revealed_by_yes( $sizes ) ), $product->get_id() );

		$_POST['ppom'] = array( 'fields' => array( 'reveal' => 'Yes', 'sizes' => array( 'Large' => '3' ) ), 'conditionally_hidden' => 'sizes' );
		$this->assertTrue( ppom_reset_cart_quantity_to_one( $product->get_id() ) );

		$_POST['ppom'] = array( 'fields' => array( 'reveal' => 'No' ), 'conditionally_hidden' => 'sizes' );
		$this->assertFalse( ppom_reset_cart_quantity_to_one( $product->get_id() ) );
	}

	/**
	 * Order meta is stored without the slashes a posted payload has.
	 *
	 * @return void
	 */
	public function test_reorder_reads_a_saved_image_with_a_quote_in_its_label(): void {
		$product = $this->create_simple_product();
		$image   = array( 'type' => 'image', 'title' => 'Pipe', 'data_name' => 'pipe', 'images' => array( array( 'id' => '7', 'title' => '5" pipe' ) ) );
		$note    = $this->revealed_by_yes( $this->build_text_field( 'note', 'Note' ) );

		$note['conditions']['rules'] = array( array( 'elements' => 'pipe', 'operators' => 'is', 'element_values' => '5" pipe' ) );
		$this->insert_ppom_meta( array( $image, $note ), $product->get_id() );

		$item = new WC_Order_Item_Product();
		$item->set_product( $product );
		$fields = array( 'pipe' => array( (string) wp_json_encode( array( 'image_id' => '7', 'title' => '5" pipe' ) ) ) );
		$data   = ppom_retain_owned_reorder_files( array( 'ppom' => array( 'fields' => $fields, 'conditionally_hidden' => 'note' ) ), $item );

		$this->assertSame( array( 'fields' => $fields, 'conditionally_hidden' => '' ), $data['ppom'] );
	}

	/**
	 * @return void
	 */
	public function test_express_buttons_kept_when_ppom_fields_are_inactive() {
		$product = $this->create_simple_product();
		$this->insert_ppom_meta( array( $this->build_text_field( 'engraving', 'Engraving', array( 'status' => 'off' ) ) ), $product->get_id() );
		$inactive = $this->express_button_verdicts( $product );

		$this->insert_ppom_meta( array( $this->build_text_field( 'engraving', 'Engraving' ) ), $product->get_id() );
		$active = $this->express_button_verdicts( $product );

		$this->assertSame(
			array(
				'supported' => true,
				'hidden'    => false,
			),
			$inactive
		);
		$this->assertSame(
			array(
				'supported' => false,
				'hidden'    => true,
			),
			$active,
			'The same product with an active field loses the buttons.'
		);
	}

	/**
	 * WooPayments' support verdict and Stripe's hide verdict on the product's page.
	 *
	 * @param WC_Product $product Product to check.
	 *
	 * @return array{supported: bool, hidden: bool}
	 */
	private function express_button_verdicts( WC_Product $product ): array {
		$this->go_to( get_permalink( $product->get_id() ) );
		$verdicts = array(
			'supported' => (bool) apply_filters( 'wcpay_payment_request_is_product_supported', true, $product ),
			'hidden'    => (bool) apply_filters( 'wc_stripe_hide_payment_request_on_product_page', false, get_post( $product->get_id() ) ),
		);

		// go_to() leaves the product slug in this global.
		$this->go_to( home_url( '/' ) );
		unset( $GLOBALS['product'] );

		return $verdicts;
	}

	/**
	 * Adds a product through the Store API the way express checkout buttons do.
	 *
	 * @param int                  $product_id Product to add.
	 * @param array<string, mixed> $ppom       Form-encoded `ppom` payload, or none.
	 *
	 * @return WP_REST_Response
	 */
	private function store_api_add_item( int $product_id, array $ppom = array() ): WP_REST_Response {
		add_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
		if ( $ppom ) {
			$_POST['ppom'] = $ppom;
		}

		$request = new WP_REST_Request( 'POST', '/wc/store/v1/cart/add-item' );
		$request->set_param( 'id', $product_id );
		$request->set_param( 'quantity', 1 );
		$response = rest_do_request( $request );

		unset( $_POST['ppom'] );
		remove_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
		WC()->cart->empty_cart();
		wc_clear_notices();

		return $response;
	}
}
