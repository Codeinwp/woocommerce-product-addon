<?php
/**
 * Cart, checkout, pricing session, and order line-item hooks for PPOM.
 *
 * @package PPOM
 */

namespace PPOM\Cart;

use PPOM\Pricing\PriceMode;
use PPOM\WooCommerce\Cart\CartHandler;
use PPOM\WooCommerce\Product\ProductHandler;

/**
 * @since 33.0.19
 */
final class WooCommerceCartLifecycleHooks {

	/**
	 * @return void
	 */
	public static function register(): void {
		if ( ! ppom_is_client_validation_enabled() ) {
			add_filter( 'woocommerce_add_to_cart_validation', 'ppom_woocommerce_validate_product', 10, 5 );
		}

		add_filter( 'woocommerce_add_cart_item_data', 'ppom_woocommerce_add_cart_item_data', 10, 4 );
		add_filter( 'woocommerce_add_cart_item', array( CartHandler::class, 'verify_line_hidden_list' ) );
		add_filter( 'woocommerce_add_order_again_cart_item', array( CartHandler::class, 'mark_hidden_list_verified' ) );
		// Before the session callbacks that price the line.
		add_filter( 'woocommerce_get_cart_item_from_session', array( CartHandler::class, 'verify_line_hidden_list' ), 5 );
		add_action( 'woocommerce_check_cart_items', array( ProductHandler::class, 'validate_cart_items' ) );
		add_filter( 'woocommerce_checkout_create_order_line_item_object', array( ProductHandler::class, 'validate_order_line_item' ), 10, 3 );

		// Express buttons and the Store API add products without the PPOM form.
		add_filter( 'wcpay_payment_request_is_product_supported', 'ppom_woocommerce_supports_express_checkout', 10, 2 );
		add_filter( 'wcpay_woopay_button_is_product_supported', 'ppom_woocommerce_supports_express_checkout', 10, 2 );
		add_filter( 'wc_stripe_hide_payment_request_on_product_page', 'ppom_woocommerce_hide_express_checkout_on_product_page', 10, 2 );
		add_action( 'woocommerce_store_api_validate_add_to_cart', 'ppom_woocommerce_validate_store_api_add_to_cart', 10, 2 );
		add_filter( 'woocommerce_add_to_cart_validation', array( ProductHandler::class, 'validate_reordered_cart_item' ), PHP_INT_MAX, 6 );
		add_filter( 'woocommerce_add_to_cart_validation', 'ppom_woocommerce_record_validated_add', PHP_INT_MAX, 2 );
		add_filter( 'rest_request_before_callbacks', 'ppom_woocommerce_start_rest_dispatch', 10, 3 );
		add_filter( 'rest_request_after_callbacks', 'ppom_woocommerce_end_rest_dispatch' );

		if ( PriceMode::is_legacy() ) {

			add_filter( 'woocommerce_get_cart_item_from_session', 'ppom_woocommerce_update_cart_fees', 10, 2 );
			add_action( 'woocommerce_cart_calculate_fees', 'ppom_woocommerce_add_fixed_fee' );
		} else {

			add_filter( 'woocommerce_get_cart_item_from_session', 'ppom_price_check_price_matrix', 8, 2 );

			add_filter( 'woocommerce_get_cart_item_from_session', 'ppom_price_controller', 10, 3 );

			// Early priority: put PPOM-priced lines back to their catalog price, so a
			// set_price() later in this pass is recognisable as a third party's base.
			add_action( 'woocommerce_before_calculate_totals', 'ppom_restore_line_base_prices', 0 );

			// Late priority: re-assert the line price after third-party set_price() calls. See #680.
			add_action( 'woocommerce_before_calculate_totals', 'ppom_before_calculate_totals', 1000 );

			add_action( 'woocommerce_cart_calculate_fees', 'ppom_price_cart_fee' );
			add_action( 'ppom_before_calculate_cart_total', 'ppom_hooks_update_cart_weight', 10, 3 );
		}

		add_action( 'woocommerce_cart_loaded_from_session', 'ppom_calculate_totals_from_session' );

		add_action( 'woocommerce_widget_shopping_cart_before_buttons', 'ppom_woocommerce_mini_cart_fixed_fee' );

		add_filter( 'woocommerce_get_price_html', 'ppom_woocommerce_alter_price', 10, 2 );

		add_filter( 'woocommerce_quantity_input_args', 'ppom_validation_product_limits', 10, 2 );
		add_filter( 'woocommerce_available_variation', 'ppom_validation_variation_limits', 10, 3 );

		add_filter( 'woocommerce_get_item_data', 'ppom_woocommerce_add_item_meta', 10, 2 );

		add_filter( 'woocommerce_add_to_cart_quantity', 'ppom_woocommerce_add_to_cart_quantity', 10, 2 );

		add_filter( 'woocommerce_add_to_cart_redirect', 'ppom_hooks_redirect_to_cart_if_shortcode', 10, 1 );

		if ( PriceMode::is_legacy() ) {
			add_filter( 'woocommerce_cart_item_quantity', 'ppom_woocommerce_control_cart_quantity_legacy', 10, 2 );
		} else {
			add_filter( 'woocommerce_cart_item_quantity', 'ppom_woocommerce_control_cart_quantity', 99, 2 );
		}

		add_filter( 'woocommerce_cart_item_subtotal', 'ppom_woocommerce_item_subtotal', 10, 3 );
		add_filter( 'woocommerce_checkout_cart_item_quantity', 'ppom_woocommerce_control_checkout_quantity', 10, 3 );
		add_filter( 'woocommerce_order_item_quantity_html', 'ppom_woocommerce_control_oder_item_quantity', 10, 2 );
		add_filter( 'woocommerce_email_order_item_quantity', 'ppom_woocommerce_control_email_item_quantity', 10, 2 );

		add_filter( 'woocommerce_update_cart_validation', 'ppom_woocommerce_cart_update_validate', 10, 4 );

		add_action( 'woocommerce_checkout_create_order_line_item', 'ppom_woocommerce_order_item_meta', 99, 4 );

		add_filter( 'woocommerce_order_item_display_meta_key', 'ppom_woocommerce_order_key', 10, 3 );

		add_filter( 'woocommerce_order_item_display_meta_value', 'ppom_woocommerce_order_value', 10, 3 );
		// Last on _end, so PPOM's own item meta output above still sees the plain-text flag.
		add_action( 'woocommerce_order_item_meta_start', 'ppom_woocommerce_begin_item_meta_output', 10, 4 );
		add_action( 'woocommerce_order_item_meta_end', 'ppom_woocommerce_end_item_meta_output', PHP_INT_MAX );
		if ( ppom_wc_email_improvements_enabled() ) {
			add_action( 'woocommerce_order_item_meta_end', 'ppom_woocommerce_order_item_meta_html', 10, 2 );
			add_filter( 'woocommerce_display_item_meta', '__return_empty_string' );
			add_filter( 'wpo_ips_display_item_meta_html', 'ppom_invoice_packing_slips_html', 10, 3 );
		}
		add_filter( 'woocommerce_order_item_get_formatted_meta_data', 'ppom_woocommerce_hide_order_meta', 10, 2 );
		add_filter( 'woocommerce_is_attribute_in_product_name', '__return_false' );

		add_action( 'woocommerce_checkout_order_processed', 'ppom_woocommerce_rename_files', 10, 3 );
		// Store API / block checkout fires its own order-processed action (only the
		// order), so confirm uploads there too instead of lazily on first view.
		add_action( 'woocommerce_store_api_checkout_order_processed', 'ppom_store_api_rename_files', 10, 1 );
	}
}
