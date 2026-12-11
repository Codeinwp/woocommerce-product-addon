<?php
/**
 * Modern mode: attaches price matrix field metadata to the cart item before line pricing runs.
 *
 * @package PPOM
 */

namespace PPOM\Pricing;

/**
 * @since 33.0.19
 */
final class PriceMatrixCartItemEnricher {

	/**
	 * Populate `ppom.price_matrix_found` on the cart item when a matrix applies.
	 *
	 * @param array<string, mixed> $cart_items Cart item row.
	 * @param array<string, mixed> $values     Session values (unused; kept for hook signature parity).
	 * @return array<string, mixed>
	 */
	public static function enrich_from_session( $cart_items, $values ) {
		if ( ! isset( $cart_items['ppom'] ) ) {
			return $cart_items;
		}

		$wc_product = $cart_items['data'];
		$product_id = ppom_get_product_id( $wc_product );

		$pricematrix_field = ppom_has_field_by_type( $product_id, 'pricematrix' );
		if ( ! $pricematrix_field ) {
			return $cart_items;
		}

		$cart_items['ppom']['price_matrix_found'] = Engine::resolve_price_matrix_field( $cart_items );

		return $cart_items;
	}
}
