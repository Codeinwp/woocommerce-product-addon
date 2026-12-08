<?php
/**
 * Product page rendering and validation — compatibility wrappers.
 *
 * @package PPOM
 * @subpackage WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( 'Not Allowed.' );
}

function ppom_woocommerce_show_fields() {
	\PPOM\WooCommerce\Product\ProductHandler::show_fields();
}

function ppom_woocommerce_show_fields_on_product( $product_id, $args = null ) {
	\PPOM\WooCommerce\Product\ProductHandler::show_fields_on_product( $product_id, $args );
}

function ppom_woocommerce_inputs_template_base() {
	\PPOM\WooCommerce\Product\ProductHandler::inputs_template_base();
}

function ppom_woocommerce_template_base_inputs_rendering( $product_id, $args = null ) {
	\PPOM\WooCommerce\Product\ProductHandler::template_base_inputs_rendering( $product_id, $args );
}

function ppom_woocommerce_load_scripts() {
	\PPOM\WooCommerce\Product\ProductHandler::load_scripts();
}

/**
 * Filter callback for woocommerce_add_to_cart_validation.
 *
 * @param bool                 $passed       Validation state from earlier callbacks.
 * @param int                  $product_id   Product ID.
 * @param int|float            $qty          Requested quantity.
 * @param int                  $variation_id Selected variation ID, or 0 for simple products.
 * @param array<string, mixed> $variations   Selected variation attributes.
 *
 * @return bool
 */
function ppom_woocommerce_validate_product( $passed, $product_id, $qty, $variation_id = 0, $variations = array() ) {
	return \PPOM\WooCommerce\Product\ProductHandler::validate_product( $passed, $product_id, $qty, $variation_id, $variations );
}

/**
 * Filter callback for woocommerce_add_to_cart_validation; records a passed validation.
 *
 * @param bool       $passed     Validation verdict.
 * @param int|string $product_id Product being validated.
 *
 * @return bool
 */
function ppom_woocommerce_record_validated_add( $passed, $product_id ): bool {
	return \PPOM\WooCommerce\Product\ProductHandler::record_validated_add( $passed, $product_id );
}

/**
 * Filter callback for rest_request_before_callbacks.
 *
 * @param mixed                $response Response so far.
 * @param array<string, mixed> $handler  Route handler.
 * @param WP_REST_Request      $request  Request being dispatched.
 *
 * @return mixed
 */
function ppom_woocommerce_start_rest_dispatch( $response, $handler, WP_REST_Request $request ) {
	return \PPOM\WooCommerce\Product\ProductHandler::start_rest_dispatch( $response, $handler, $request );
}

/**
 * Filter callback for rest_request_after_callbacks.
 *
 * @param mixed $response Route response.
 *
 * @return mixed
 */
function ppom_woocommerce_end_rest_dispatch( $response ) {
	return \PPOM\WooCommerce\Product\ProductHandler::end_rest_dispatch( $response );
}

/**
 * Filter callback for WooPayments' product-page express checkout support.
 *
 * @param bool                  $is_supported Gateway's verdict.
 * @param WC_Product|false|null $product      Product on the page.
 *
 * @return bool
 */
function ppom_woocommerce_supports_express_checkout( $is_supported, $product ): bool {
	return \PPOM\WooCommerce\Product\ProductHandler::supports_express_checkout( $is_supported, $product );
}

/**
 * Filter callback for wc_stripe_hide_payment_request_on_product_page.
 *
 * @param bool         $hide Gateway's verdict.
 * @param WP_Post|null $post Current post.
 *
 * @return bool
 */
function ppom_woocommerce_hide_express_checkout_on_product_page( $hide, $post ): bool {
	return \PPOM\WooCommerce\Product\ProductHandler::hide_express_checkout_on_product_page( $hide, $post );
}

/**
 * Action callback for woocommerce_store_api_validate_add_to_cart.
 *
 * @param WC_Product           $product Product or variation being added.
 * @param array<string, mixed> $request Store API request with filtered cart item data.
 *
 * @return void
 */
function ppom_woocommerce_validate_store_api_add_to_cart( WC_Product $product, array $request = array() ): void {
	\PPOM\WooCommerce\Product\ProductHandler::validate_store_api_add_to_cart( $product, $request );
}

function ppom_woocommerce_ajax_validate() {
	\PPOM\WooCommerce\Product\ProductHandler::ajax_validate();
}

/**
 * Validates posted PPOM fields against the product field schema.
 *
 * @param int                  $product_id   Product ID.
 * @param array<string, mixed> $post_data    Posted request payload.
 * @param bool                 $passed       Validation state from earlier checks.
 * @param int                  $variation_id Selected variation ID, or 0 for simple products.
 *
 * @return bool
 */
function ppom_check_validation( $product_id, $post_data, $passed = true, $variation_id = 0 ) {
	return \PPOM\WooCommerce\Product\ProductHandler::check_validation( $product_id, $post_data, $passed, $variation_id );
}
