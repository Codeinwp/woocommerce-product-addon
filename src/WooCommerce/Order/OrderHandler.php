<?php
/**
 * Orders: line item meta, display, email, upload finalization, order again.
 *
 * @package PPOM
 * @subpackage WooCommerce
 *
 * @see woocommerce.php Parent loader under inc/.
 */

namespace PPOM\WooCommerce\Order;

use PPOM\Conditions\FieldVisibility;
use PPOM\Files\Handler;
use PPOM\Support\Helpers;
use PPOM\WooCommerce\Cart\CartHandler;

/**
 * @internal
 */
final class OrderHandler {

	/**
	 * Whether the order item meta being rendered is for a plain-text email.
	 *
	 * @var bool
	 */
	private static $rendering_plain_text = false;

	// Order persistence.

	/**
	 * Stores PPOM metadata on an order line item.
	 *
	 * Saves formatted display values as line-item meta and preserves the raw PPOM
	 * payload for visible fields in `_ppom_fields` for later formatting and replay.
	 *
	 * @param WC_Order_Item_Product $item          Order line item.
	 * @param string                $cart_item_key Cart item key.
	 * @param array                 $values        Cart item values.
	 * @param WC_Order              $order         Order being created.
	 *
	 * @return void
	 *
	 * @see Helpers::make_meta_data()
	 * @see Helpers::get_field_meta_by_dataname()
	 * @see self::order_value()
	 */
	public static function order_item_meta( $item, $cart_item_key, $values, $order ) {

		if ( ! isset( $values ['ppom']['fields'] ) ) {
			return;
		}
		// ADDED WC BUNDLES COMPATIBILITY
		if ( function_exists( 'wc_pb_is_bundled_cart_item' ) && wc_pb_is_bundled_cart_item( $values ) ) {
			return;
		}

		$ppom_meta = Helpers::make_meta_data( $values, 'order' );
		// ppom_pa($item->get_product_id()); exit;

		$cropper_fields = array();
		foreach ( $ppom_meta as $key => $meta ) {

			if ( ! isset( $meta['value'] ) ) {
				continue;
			}

			// WPML
			$meta_key = Helpers::wpml_translate( $key, 'PPOM' );

			$meta_value = isset( $meta['display'] ) ? $meta['display'] : $meta['value'];
			$item->update_meta_data( $key, $meta_value );

			// Since 24.5: Removing the image cropper base64 data
			// Reason: https://clients.najeebmedia.com/forums/topic/order-search-in-woocommerce-not-working/
			$meta = Helpers::get_field_meta_by_dataname( $item->get_product_id(), $key );
			if ( isset( $meta['type'] ) && $meta['type'] == 'cropper' ) {
				$cropper_fields[] = $key;
			}
		}

		$values['ppom'] = self::visible_order_payload( $values['ppom'], (int) ( $values['product_id'] ?? 0 ) );

		$values['ppom']['fields'] = self::posted_fields_without_cropper_payloads( $values['ppom']['fields'], $cropper_fields );

		// Keep the visible field payload for formatting and replay.
		$item->update_meta_data( '_ppom_fields', $values ['ppom'] );
	}

	/**
	 * Remove hidden fields and their auxiliary pricing/unit data before replay storage.
	 *
	 * @param array<string, mixed> $ppom       Cart payload.
	 * @param int                  $product_id Parent product ID.
	 * @return array<string, mixed>
	 */
	private static function visible_order_payload( array $ppom, int $product_id ): array {
		foreach ( array( 'fields', 'unit' ) as $key ) {
			foreach ( isset( $ppom[ $key ] ) && is_array( $ppom[ $key ] ) ? $ppom[ $key ] : array() as $data_name => $value ) {
				if ( Helpers::is_field_hidden_in_payload( (string) $data_name, $ppom ) ) {
					unset( $ppom[ $key ][ $data_name ] );
				}
			}
		}
		if ( isset( $ppom['unit'] ) && array() === $ppom['unit'] ) {
			unset( $ppom['unit'] );
		}

		$is_visible = static function ( $row ) use ( $ppom, $product_id ): bool {
			return ! FieldVisibility::is_price_row_hidden( $row, $ppom, $product_id );
		};
		foreach ( array( 'ppom_pricematrix', 'ppom_option_price' ) as $key ) {
			$rows = isset( $ppom[ $key ] ) && is_string( $ppom[ $key ] ) ? json_decode( $ppom[ $key ], true ) : null;
			if ( ! is_array( $rows ) && isset( $ppom[ $key ] ) && is_string( $ppom[ $key ] ) ) {
				$rows = json_decode( wp_unslash( $ppom[ $key ] ), true );
			}
			if ( ! is_array( $rows ) ) {
				continue;
			}
			$visible = array_filter( $rows, $is_visible );
			if ( $visible === $rows ) {
				continue;
			}
			if ( empty( $visible ) ) {
				unset( $ppom[ $key ] );
			} else {
				// The nested JSON crosses WordPress's metadata unslashing boundary.
				$encoded      = wp_json_encode( 'ppom_option_price' === $key ? array_values( $visible ) : $visible );
				$ppom[ $key ] = is_string( $encoded ) ? wp_slash( $encoded ) : $encoded;
			}
		}
		if ( isset( $ppom['price_matrix_found'] ) && ! $is_visible( $ppom['price_matrix_found'] ) ) {
			unset( $ppom['price_matrix_found'] );
		}

		return $ppom;
	}

	/**
	 * Resolves admin-facing label for an order line meta key using saved field meta.
	 *
	 * @param string     $display_key Current meta key / data name.
	 * @param array|bool $field_meta  Field row from `Helpers::get_field_meta_by_dataname()` or false.
	 *
	 * @return string
	 */
	public static function order_meta_display_key_from_field_meta( $display_key, $field_meta ) {
		if ( is_array( $field_meta ) && isset( $field_meta['title'] ) && $field_meta['title'] != '' ) {
			return stripslashes( $field_meta['title'] );
		}

		return $display_key;
	}

	// Changing order item meta key to label
	public static function order_key( $display_key, $meta, $item ) {

		if ( $item->get_type() != 'line_item' ) {
			return $display_key;
		}

		$field_meta = Helpers::get_field_meta_by_dataname( $item->get_product_id(), $display_key );

		return self::order_meta_display_key_from_field_meta( $display_key, $field_meta );
	}

	/**
	 * Formats PPOM order item meta for display.
	 *
	 * @param mixed              $display_value Formatted value from WooCommerce.
	 * @param object|null        $meta          Order item meta object.
	 * @param WC_Order_Item|null $item   Order item.
	 *
	 * @return mixed
	 *
	 * @see Helpers::generate_html_for_files()
	 * @see Helpers::get_field_meta_by_dataname()
	 * @see self::order_item_meta()
	 */
	public static function order_value( $display_value, $meta = null, $item = null ) {

		if ( is_null( $item ) ) {
			return $display_value;
		}

		if ( $item->get_type() != 'line_item' ) {
			return $display_value;
		}

		$field_meta = Helpers::get_field_meta_by_dataname( $item->get_product_id(), $meta->key );

		// if( ! isset($field_meta['type']) ) return $display_value;

		$input_type = isset( $field_meta['type'] ) ? $field_meta['type'] : '';

		switch ( $input_type ) {

			case 'file':
			case 'cropper':
				/**
				 * File upload and croppers now save only filename in meta
				 * seperated by commas, now here we will build it's html to show thumbs in item orde
				 *
				 * @since: 10.10
				 */
				$display_value = Helpers::generate_html_for_files( $meta->value, $input_type, $item );
				break;

			case 'image':
				$display_value = $meta->value;
				break;

			default:
				// Important hook: changing order value format using local hooks
				// Also being used for export order lite
				$display_value = apply_filters( 'ppom_order_display_value', $display_value, $meta, $item );
				break;

		}

		// Plain-text emails delete entities WooCommerce does not know, such as the escaped % and '.
		// Not limited to current fields: values of deleted or renamed fields carry them too.
		if ( self::$rendering_plain_text && is_string( $display_value ) ) {
			$display_value = preg_replace( array( '/&#0*37;/', '/&#0*39;/' ), array( '%', "'" ), $display_value );
		}

		return $display_value;
	}

	/**
	 * Marks the start of an order item's meta output.
	 *
	 * @param bool $plain_text Whether the output is a plain-text email.
	 * @return void
	 */
	public static function begin_item_meta_output( bool $plain_text ): void {
		self::$rendering_plain_text = $plain_text;
	}

	/**
	 * Marks the end of an order item's meta output.
	 *
	 * @return void
	 */
	public static function end_item_meta_output(): void {
		self::$rendering_plain_text = false;
	}


	/**
	 * Strips cropper field entries from posted PPOM fields so large base64 payloads are not stored on the line item.
	 *
	 * @param array $posted_fields Field map keyed by data name.
	 * @param array $cropper_keys  Data names for fields of type `cropper`.
	 *
	 * @return array
	 */
	public static function posted_fields_without_cropper_payloads( array $posted_fields, array $cropper_keys ) {
		if ( empty( $cropper_keys ) ) {
			return $posted_fields;
		}

		return array_diff_key( $posted_fields, array_flip( $cropper_keys ) );
	}

	// Hiding some ppom meta like ppom_has_quantities
	public static function hide_order_meta( $formatted_meta, $order_item ) {

		if ( empty( $formatted_meta ) ) {
			return $formatted_meta;
		}

		$ppom_meta_searching = $formatted_meta;
		// ppom_has_quantities
		foreach ( $ppom_meta_searching as $meta_id => $meta_data ) {

			if ( $meta_data->key == 'ppom_has_quantities' ) {
				unset( $formatted_meta[ $meta_id ] );
			}
		}

		return $formatted_meta;
	}

	// Upload finalization.

	/**
	 * Moves uploaded PPOM files into the confirmed order directory.
	 *
	 * File names and destination paths are resolved on the server from the cart
	 * payload and the saved field schema.
	 *
	 * @param int      $order_id    Order ID.
	 * @param mixed    $posted_data Posted checkout data.
	 * @param \WC_Order $order       Processed order.
	 *
	 * @return void
	 *
	 * @see Handler::get_dir_path()
	 * @see Helpers::get_field_meta_by_dataname()
	 * @see Handler::get_file_download_url()
	 */
	public static function rename_files( $order_id, $posted_data, $order ) {

		global $woocommerce;

		// getting product id in cart
		$cart = WC()->cart->get_cart();

		// ppom_pa($cart); exit;


		// since 8.1, files will be send to email as attachment

		// ppom_pa($cart); exit;
		foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {

			// ppom_pa($cart_item); exit;
			if ( ! isset( $cart_item['ppom']['fields'] ) ) {
				continue;
			}

			$product_id      = $cart_item['product_id'];
			$verified        = Handler::verified_file_names( $cart_item );
			$all_moved_files = array();

			foreach ( $cart_item['ppom']['fields'] as $key => $values ) {

				// Hidden fields are not charged, so their uploads are not delivered.
				if ( $key == 'id' || Helpers::is_field_hidden_in_payload( (string) $key, $cart_item['ppom'] ) ) {
					continue;
				}

				$field_meta = Helpers::get_field_meta_by_dataname( $product_id, $key );
				if ( ! is_array( $field_meta ) ) {
					continue;
				}

				$field_type  = $field_meta['type'];
				$field_label = isset( $field_meta['title'] ) ? $field_meta['title'] : $field_meta['data_name'];
				$moved_files = array();

				if ( $field_type == 'file' || $field_type == 'cropper' ) {

					$base_dir_path      = Handler::get_dir_path();
					$confirm_dir        = 'confirmed/' . $order_id;
					$confirmed_dir_path = Handler::get_dir_path( $confirm_dir );
					$edits_dir_path     = Handler::get_dir_path( 'edits' );

					if ( ! is_string( $base_dir_path ) || ! is_string( $confirmed_dir_path ) ) {
						continue;
					}

					foreach ( $values as $file_id => $file_data ) {
						if ( ! isset( $file_data['org'] ) ) {
							continue;
						}
						$file_name = $file_data['org'];

						// Cart data may be stale or restored; move only this shopper's uploads.
						if ( ! Handler::is_usable_upload( $file_name, $verified ) ) {
							continue;
						}

						$file_cropped = isset( $file_data['cropped'] ) ? true : false;

						$new_filename     = Handler::file_get_name( $file_name, $product_id, $cart_item );
						$source_file      = $base_dir_path . $file_name;
						$destination_path = $confirmed_dir_path . $new_filename;


						if ( file_exists( $destination_path ) ) {
							break;
						}

						/*
						$moved_files[] = array('path' => $destination_path,
											'file_name' => $file_name,
											'product_id' => $product_id);*/

						if ( file_exists( $source_file ) ) {

							if ( ! rename( $source_file, $destination_path ) ) {
								die( 'Error while re-naming order image ' . $source_file );
							}
						}

						// renaming edited files
						$source_file_edit      = is_string( $edits_dir_path ) ? $edits_dir_path . $file_name : null;
						$destination_path_edit = '';

						$file_edited = false;
						if ( is_string( $source_file_edit ) && file_exists( $source_file_edit ) ) {

							$destination_path_edit = $edits_dir_path . $new_filename;
							if ( ! rename( $source_file_edit, $destination_path_edit ) ) {
								die( 'Error while re-naming order image ' . $source_file_edit );
							} else {
								$file_edited = true;
							}
						}

						$moved_files[] = array(
							'path'           => $destination_path,
							'file_name'      => $file_name,
							'file_label'     => $field_label,
							'file_cropped'   => $file_cropped,
							'file_edited'    => $file_edited,
							'file_edit_path' => $destination_path_edit,
							'product_id'     => $product_id,
							'field_name'     => $key,
						);

						// $moved_files['file_edited'] = $file_edited;
					}

					$all_moved_files[ $key ] = $moved_files;
				}
			}

			do_action( 'ppom_after_files_moved', $all_moved_files, $order_id, $order );
		}
	}

	/**
	 * Responsible from the adding a support for Order Again functionality in the WooCommerce My Account -> Order View page.
	 * The method adds PPOM Fields to the given order item from the provided order. (Clones the PPOM data of data order item to the new cart)
	 *
	 * @param  array                  $cart_item_data Current custom item data.
	 * @param  \WC_Order_Item_Product $item Order Item Product
	 * @param  \WC_Order              $order
	 * @return array<string, mixed>
	 */
	public static function wc_order_again_compatibility( $cart_item_data, $item, $order ) {
		$ppom_data = $item->get_meta( '_ppom_fields' );

		if ( is_array( $ppom_data ) && array_key_exists( 'fields', $ppom_data ) ) {
			self::restore_order_files_to_upload_dir( $ppom_data['fields'], $item, $order );
			$cart_item_data['ppom'] = $ppom_data;
			$cart_item_data         = CartHandler::separate_quantity_controlled_line( $cart_item_data, (int) $item->get_product_id() );
		}

		return $cart_item_data;
	}

	/**
	 * Drops reordered file references the current session does not own.
	 *
	 * Runs after every other Order Again callback, because PPOM Pro rehydrates
	 * the payload from order meta at a later priority. A file whose restore was
	 * skipped (a same-named pool file belonging to someone else, or a missing
	 * confirmed copy) would otherwise be rendered from the shared pool in this
	 * shopper's cart.
	 *
	 * @param mixed $cart_item_data Cart item data built for the reorder.
	 * @param mixed $item           Order item being re-ordered (duck-typed: needs get_product_id()).
	 *
	 * @return mixed
	 *
	 * @see self::restore_order_files_to_upload_dir()
	 */
	public static function retain_owned_reorder_files( $cart_item_data, $item = null ) {
		if ( ! is_array( $cart_item_data ) || ! isset( $cart_item_data['ppom'] ) ) {
			return $cart_item_data;
		}

		$product_id = is_object( $item ) && method_exists( $item, 'get_product_id' ) ? (int) $item->get_product_id() : 0;

		$cart_item_data['ppom'] = Handler::retain_owned_uploads( $cart_item_data['ppom'], $product_id );

		if ( is_array( $cart_item_data['ppom'] ) ) {
			$variation_id           = is_object( $item ) && method_exists( $item, 'get_variation_id' ) ? (int) $item->get_variation_id() : 0;
			$cart_item_data['ppom'] = wp_unslash( FieldVisibility::verify_payload( wp_slash( $cart_item_data['ppom'] ), $product_id, $variation_id ) );
		}

		$cart_item_data[ Handler::VERIFIED_FILES_KEY ] = Handler::payload_file_names( $cart_item_data['ppom'] );

		return $cart_item_data;
	}

	/**
	 * Copies an order's confirmed uploads back into the shared upload pool.
	 *
	 * Checkout moves uploads out of the pool into confirmed/{order_id}
	 * (see self::rename_files()), so a cart item rehydrated by Order Again
	 * references a pool file that no longer exists and the new order ends up
	 * with a dead file link. Restoring a copy under the original name keeps
	 * the reused reference valid without mutating the cart item data, so a
	 * later rehydration hook (e.g. PPOM Pro's) cannot undo it.
	 *
	 * @param mixed $fields PPOM fields from the order item meta.
	 * @param mixed $item   Order item being re-ordered (duck-typed: needs get_product_id()).
	 * @param mixed $order  Original order (duck-typed: needs get_id()).
	 *
	 * @return void
	 */
	private static function restore_order_files_to_upload_dir( $fields, $item, $order ) {
		if ( ! is_array( $fields ) || ! is_object( $item ) || ! is_object( $order ) || ! method_exists( $order, 'get_id' ) || ! method_exists( $item, 'get_product_id' ) ) {
			return;
		}

		$product_id    = $item->get_product_id();
		$base_dir      = Handler::get_dir_path();
		$confirmed_dir = Handler::get_dir_path( 'confirmed/' . $order->get_id() );

		if ( ! is_string( $base_dir ) || ! is_string( $confirmed_dir ) ) {
			return;
		}

		foreach ( $fields as $values ) {
			if ( ! is_array( $values ) ) {
				continue;
			}

			foreach ( $values as $file_data ) {
				if ( ! is_array( $file_data ) || empty( $file_data['org'] ) || ! Handler::is_plain_file_name( $file_data['org'] ) ) {
					continue;
				}

				$file_name = $file_data['org'];
				$confirmed = $confirmed_dir . Handler::file_get_name( $file_name, $product_id );

				if ( ! file_exists( $confirmed ) ) {
					continue;
				}

				$pool_path = $base_dir . $file_name;

				// A pool file this session does not own may be another shopper's.
				if ( file_exists( $pool_path ) ) {
					if ( ! Handler::owns_uploaded_file( $file_name ) ) {
						continue;
					}
				} elseif ( ! copy( $confirmed, $pool_path ) ) {
					continue;
				}

				// Owned per file, so cart edits keep it and checkout moves it.
				Handler::remember_uploaded_file( $file_name );
			}
		}
	}

	/**
	 * Outputs the formatted meta data for WooCommerce order items.
	 *
	 * @param int                    $item_id The item ID.
	 * @param \WC_Order_Item_Product $item The order item object.
	 */
	public static function order_item_meta_html( $item_id, $item ) {
		$formatted_meta = $item->get_formatted_meta_data();

		$strings        = array();
		$meta_item_html = '';
		$output_args    = apply_filters(
			'ppom_woocommerce_item_meta_args',
			array(
				'before'       => '<ul class="wc-item-meta"><li>',
				'after'        => '</li></ul>',
				'separator'    => '</li><li>',
				'label_before' => '<strong class="wc-item-meta-label">',
				'label_after'  => ':</strong> ',
			)
		);
		foreach ( $formatted_meta as $meta ) {
			$strings[] = $output_args['label_before'] . wp_kses_post( $meta->display_key ) . $output_args['label_after'] . self::order_value( $meta->display_value, $meta, $item );
		}

		if ( $strings ) {
			$meta_item_html = $output_args['before'] . implode( $output_args['separator'], $strings ) . $output_args['after'];
		}
		echo wp_kses_post( $meta_item_html );
	}

	/**
	 * Check if the email improvements feature is enabled.
	 *
	 * @return bool
	 */
	public static function wc_email_improvements_enabled() {
		return 'yes' === get_option( 'woocommerce_feature_email_improvements_enabled', 'no' );
	}

	/**
	 * Outputs the formatted meta data for invoice or packing slips.
	 *
	 * @param string                 $html HTML of the item meta data 
	 * @param \WC_Order_Item_Product $item The order item object.
	 * @param array                  $args arguments for display the html.
	 */
	public static function invoice_packing_slips_html( $html, $item, $args = array() ) {
		$strings = array();
		$args    = wp_parse_args(
			$args,
			array(
				'before'       => '<ul class="wc-item-meta"><li>',
				'after'        => '</li></ul>',
				'separator'    => '</li><li>',
				'echo'         => true,
				'autop'        => false,
				'label_before' => '<strong class="wc-item-meta-label">',
				'label_after'  => ':</strong> ',
			)
		);

		foreach ( $item->get_all_formatted_meta_data() as $meta_id => $meta ) {
			$meta_value = self::order_value( $meta->display_value, $meta, $item );
			$value      = $args['autop'] ? wp_kses_post( $meta_value ) : wp_kses_post( make_clickable( trim( $meta_value ) ) );
			$strings[]  = $args['label_before'] . wp_kses_post( $meta->display_key ) . $args['label_after'] . $value;
		}

		if ( $strings ) {
			$html = $args['before'] . implode( $args['separator'], $strings ) . $args['after'];
		}

		return $html;
	}
}
