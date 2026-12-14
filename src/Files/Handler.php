<?php
/**
 * File uploads and paths.
 *
 * @package PPOM
 */

namespace PPOM\Files;

use PPOM\Support\Helpers;

/**
 * @internal
 */
final class Handler {

	/**
	 * WooCommerce session key listing the uploads made by the current visitor.
	 */
	private const OWNED_FILES_KEY = 'ppom_uploaded_files';

	/**
	 * Cart item key listing the upload names verified when the item was added.
	 *
	 * The session ownership list does not follow a persistent cart to another
	 * device, so the item carries its own verified names.
	 */
	public const VERIFIED_FILES_KEY = 'ppom_verified_files';

	/**
	 * Uploader default for a file field with no "File types" setting.
	 */
	public const DEFAULT_FILE_TYPES = 'jpg,pdf,zip';

	/**
	 * Uploader default for a cropper field with no "File types" setting.
	 */
	public const DEFAULT_CROPPER_FILE_TYPES = 'jpg,png';

	/**
	 * Legacy renderer fallback when a field has no stored size setting.
	 */
	private const DEFAULT_FILE_SIZE = '10mb';

	public static function files_setup_get_directory( $sub_dir = false ) {

		$upload_dir = wp_upload_dir();

		$parent_dir = $upload_dir ['basedir'] . '/' . PPOM_UPLOAD_DIR_NAME . '/';
		$thumb_dir  = $parent_dir . 'thumbs/';

		if ( $sub_dir ) {
			$sub_dir = $parent_dir . $sub_dir . '/';
			if ( wp_mkdir_p( $sub_dir ) ) {
				return $sub_dir;
			}
		} elseif ( wp_mkdir_p( $parent_dir ) ) {
			if ( wp_mkdir_p( $thumb_dir ) ) {
				return $parent_dir;
			}
		}
	}


	/**
	 * Returns the PPOM upload directory path with a trailing slash.
	 *
	 * @param string|false $sub_dir Subdirectory under the upload pool, or false for the pool.
	 *
	 * @return string|null Null when the directory could not be created.
	 */
	public static function get_dir_path( $sub_dir = false ) {

		$ppom_upload_dir = self::files_setup_get_directory( $sub_dir );

		return apply_filters( 'ppom_dir_path', $ppom_upload_dir );
	}

	// Return upload file dir url
	public static function get_dir_url( $thumb = false ) {

		$upload_dir = wp_upload_dir();
		$return_url = '';
		if ( $thumb ) {
			$return_url = $upload_dir ['baseurl'] . '/' . PPOM_UPLOAD_DIR_NAME . '/thumbs/';
		} else {
			$return_url = $upload_dir ['baseurl'] . '/' . PPOM_UPLOAD_DIR_NAME . '/';
		}

		return apply_filters( 'ppom_dir_url', set_url_scheme( $return_url ) );
	}

	/**
	 * Check if given filenameis image.
	 *
	 * @param string $file_path File full path.
	 *
	 * @return bool
	 */
	public static function is_file_image( $file_path ) {
		// Local paths only: probing a missing file (or a URL) with
		// wp_get_image_mime() raises PHP warnings on every render.
		if ( ! file_exists( $file_path ) ) {
			return false;
		}

		$mime = wp_get_image_mime( $file_path );

		// HEIC/HEIF thumbnails are converted to JPEG on save, so a thumb under the
		// original file name can never exist — treat them as plain files.
		if ( ! $mime || 0 === strpos( $mime, 'image/hei' ) ) {
			return false;
		}

		return false !== wp_getimagesize( $file_path );
	}

	// return html for file thumb
	public static function create_thumb_for_meta( $file_name, $product_id, $cropped = false, $size = null ) {

		$get_order_id = isset( $_GET['order_id'] ) ? intval( $_GET['order_id'] ) : 0;

		// get current post/order ID
		$order_id = isset( $_GET['post'] ) ? intval( $_GET['post'] ) : $get_order_id;

		// get current post/order type
		$post_type = get_post_type( $order_id );

		$dir_path = self::get_dir_path();

		if ( is_admin() && $post_type == 'shop_order' ) {

			$file_thumb_url = Helpers::get_confirmed_dir_thumbs( $order_id, $file_name, $product_id, $thumb = true );
			$file_dir_path  = Helpers::get_confirmed_dir_thumbs( $order_id, $file_name, $product_id, $thumb = false );
		} elseif ( ! is_string( $dir_path ) ) {
			return '';
		} else {

			$file_dir_path  = $dir_path . $file_name;
			$file_thumb_url = self::is_file_image( $file_dir_path ) ? self::get_dir_url( true ) . $file_name : PPOM_URL . '/images/file.png';
		}


		if ( ! file_exists( $file_dir_path ) ) {
			return '';
		}

		if ( is_string( $dir_path ) && file_exists( $dir_path . 'edits/' . $file_name ) ) {

			$file_link         = self::get_dir_url() . 'edits/' . $file_name;
			$edited_thumb_path = $dir_path . 'edits/thumbs/' . $file_name;
			if ( file_exists( $edited_thumb_path ) ) {
				$file_thumb_url = self::get_dir_url() . 'edits/thumbs/' . $file_name;
			}
		} elseif ( file_exists( $file_dir_path ) && $post_type == 'shop_order' ) {
			$file_link = $file_thumb_url;
		} else {
			$file_link = self::get_dir_url() . $file_name;
		}

		$ppom_cart_meta_thumb_size = Helpers::get_thumbs_size();

		$thumb_html = '<img class="img-thumbnail" style="width:' . esc_attr( $ppom_cart_meta_thumb_size ) . '" src="' . esc_url( $file_thumb_url ) . '" alt="' . esc_attr( $file_name ) . '">';

		$ppom_html  = '<table class="table table-bordered">';
		$ppom_html .= '<tr><td><a href="' . esc_url( $file_link ) . '" class="lightbox et_pb_lightbox_image" itemprop="image" title="' . esc_attr( $file_name ) . '">' . $thumb_html . '</a></td>';
		$ppom_html .= '<td style="max-width:300px;text-align:left;">' . esc_attr( self::files_trim_name( $file_name ) ) . '</td>';
		$ppom_html .= '</tr>';

		// Checking if cropped file existing
		$cropped_file_name = self::file_get_name( $file_name, $product_id );
		$cropped_dir_path  = $cropped ? self::get_dir_path( 'cropped' ) : null;
		if ( is_string( $cropped_dir_path ) && file_exists( $cropped_dir_path . $cropped_file_name ) ) {

			$cropped_url = self::get_dir_url() . 'cropped/' . $cropped_file_name;
			$ppom_html  .= '<tr>';
			$ppom_html  .= '<td><a href="' . esc_url( $cropped_url ) . '" class="lightbox et_pb_lightbox_image" itemprop="image" title="' . esc_attr( $file_name ) . '">';
			$ppom_html  .= '<img class="img-thumbnail" style="width:' . esc_attr( $ppom_cart_meta_thumb_size ) . '" src="' . esc_url( $cropped_url ) . '">';
			$ppom_html  .= '</a></td>';

			// translators: $s: the size of the cropped image.
			$cropped_title = sprintf( __( 'Your image-%s', 'woocommerce-product-addon' ), $size );
			$ppom_html    .= '<td>' . $cropped_title . '</td>';
			$ppom_html    .= '</tr>';
		}

		$ppom_html .= '</table>';

		// var_dump($ppom_html);

		return apply_filters( 'ppom_meta_file_thumb', $ppom_html, $file_name, $product_id );
	}

	/**
	 * Create a new file name that contains a unique string.
	 *
	 * @param string $file_name The file name.
	 * @param string $file_ext The file extension.
	 * @param string $dir_path Optional directory path to check for uniqueness.
	 *
	 * @return string The new file name.
	 */
	public static function create_unique_file_name( $file_name, $file_ext, $dir_path = '' ) {
		$seed           = $file_name . microtime( true ) . wp_rand();
		$generated_name = $file_name . '.' . substr( wp_hash( $seed ), 0, 6 ) . '.' . $file_ext;

		// Ensure the filename is truly unique in the target directory to prevent collisions.
		if ( ! empty( $dir_path ) ) {
			$generated_name = wp_unique_filename( $dir_path, $generated_name );
		}

		return $generated_name;
	}

	/**
	 * Move the content of the file to read to the given ppom file chunk.
	 *
	 * @param string $file_path_to_read The file to read.
	 * @param string $ppom_chunk_file_path The chunk file to write.
	 * @param string $mode The writing mode for the chunk file.
	 * @param int    $max_bytes Maximum complete file size; zero disables the limit.
	 *
	 * @return false|string The error.
	 */
	public static function create_chunk_file( $file_path_to_read, $ppom_chunk_file_path, $mode, int $max_bytes = 0 ) {
		$append = 'ab' === $mode;

		// A later chunk without its partial file means an earlier chunk was refused, so the upload cannot continue.
		if ( $append && ! file_exists( $ppom_chunk_file_path ) ) {
			return UploadErrors::OPEN_OUTPUT;
		}

		$temp_file = fopen( $file_path_to_read, 'rb' );
		if ( ! $temp_file ) {
			return UploadErrors::OPEN_INPUT;
		}

		// 'cb' opens without truncating, so the first chunk only clears the file once it holds the lock.
		$chunk_file = fopen( $ppom_chunk_file_path, $append ? 'ab' : 'cb' );
		if ( ! $chunk_file ) {
			fclose( $temp_file );
			return UploadErrors::OPEN_OUTPUT;
		}

		$fail = function ( $error, $remove = true ) use ( $temp_file, $chunk_file, $ppom_chunk_file_path ) {
			// Remove the partial file before releasing the lock, so a parallel request cannot lose its own write.
			if ( $remove ) {
				@unlink( $ppom_chunk_file_path );
			}
			fclose( $temp_file );
			fclose( $chunk_file );

			return $error;
		};

		if ( ! flock( $chunk_file, LOCK_EX ) ) {
			return $fail( UploadErrors::OPEN_OUTPUT, false );
		}

		if ( ! $append ) {
			ftruncate( $chunk_file, 0 );
		}

		$file_stats  = fstat( $chunk_file );
		$total_bytes = $append && is_array( $file_stats ) ? (int) $file_stats['size'] : 0;

		if ( $max_bytes > 0 && $total_bytes > $max_bytes ) {
			return $fail( UploadErrors::FILE_TOO_LARGE );
		}

		while ( ! feof( $temp_file ) ) {
			$buffer = fread( $temp_file, 4096 );
			if ( false === $buffer ) {
				return $fail( UploadErrors::OPEN_INPUT );
			}
			if ( '' === $buffer ) {
				break;
			}

			$total_bytes += strlen( $buffer );
			if ( $max_bytes > 0 && $total_bytes > $max_bytes ) {
				return $fail( UploadErrors::FILE_TOO_LARGE );
			}

			if ( false === fwrite( $chunk_file, $buffer ) ) {
				return $fail( UploadErrors::OPEN_OUTPUT );
			}
		}

		fclose( $temp_file );
		fclose( $chunk_file );

		return false;
	}

	/**
	 * Resolves the complete-file byte limit from a saved upload field.
	 *
	 * Follows the browser uploader (plupload): unitless values are bytes, and k, m, g and t,
	 * with or without a trailing "b", are binary multiples. Invalid, empty or sub-byte
	 * settings use the renderer's legacy 10 MB fallback.
	 *
	 * @param mixed $file_meta Saved field definition.
	 * @return int
	 */
	public static function field_file_size_limit( $file_meta ): int {
		$configured = is_array( $file_meta ) && isset( $file_meta['file_size'] )
			? strtolower( trim( (string) $file_meta['file_size'] ) )
			: '';

		if ( '' === $configured ) {
			$configured = self::DEFAULT_FILE_SIZE;
		}

		if ( ! preg_match( '/^(\d*\.?\d+)\s*([kmgt]?)b?$/', $configured, $matches ) ) {
			return 10 * MB_IN_BYTES;
		}

		$multipliers = array(
			''  => 1,
			'k' => KB_IN_BYTES,
			'm' => MB_IN_BYTES,
			'g' => GB_IN_BYTES,
			't' => TB_IN_BYTES,
		);
		$bytes       = floor( (float) $matches[1] * $multipliers[ $matches[2] ] );

		if ( $bytes < 1 || $bytes > PHP_INT_MAX ) {
			return 10 * MB_IN_BYTES;
		}

		return (int) $bytes;
	}

	// Upload handlers.

	/**
	 * Handles AJAX uploads for PPOM file fields.
	 *
	 * Validates the request nonce, checks the file type, and stores the upload in
	 * the PPOM upload directory.
	 *
	 * @return void
	 *
	 * @see self::files_setup_get_directory()
	 * @see ppom_delete_file()
	 * @see ppom_woocommerce_rename_files()
	 */
	public static function upload_file() {

		header( 'Expires: Mon, 26 Jul 1997 05:00:00 GMT' );
		header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s' ) . ' GMT' );
		header( 'Cache-Control: no-store, no-cache, must-revalidate' );
		header( 'Cache-Control: post-check=0, pre-check=0', false );
		header( 'Pragma: no-cache' );

		$ppom_nonce               = sanitize_key( $_REQUEST['ppom_nonce'] );
		$file_upload_nonce_action = 'ppom_uploading_file_action';
		if ( ! wp_verify_nonce( $ppom_nonce, $file_upload_nonce_action ) && apply_filters( 'ppom_verify_upload_file', true ) ) {
			$response ['status']  = 'error';
			$response ['message'] = __( 'You cannot upload the file at this time, please refresh the page and try again. Note that your current option choices will be reset.', 'woocommerce-product-addon' );
			wp_send_json( $response );
		}

		// setting up some variables
		$file_dir_path = self::get_dir_path();
		$response      = array();
		if ( ! is_string( $file_dir_path ) ) {

			$response ['status']  = 'error';
			$response ['message'] = __( 'Error while creating directory', 'woocommerce-product-addon' );
			wp_send_json( $response );
		}

		// Resolve the field first; its own file types authorize the extension.
		$product_id = intval( $_REQUEST['product_id'] );
		$data_name  = sanitize_key( $_REQUEST['data_name'] );
		$file_meta  = Helpers::get_field_meta_by_dataname( $product_id, $data_name );

		// Nonce-failure wording on purpose, so field names cannot be probed.
		if ( ! self::field_accepts_uploads( $file_meta ) ) {
			$response ['status']  = 'error';
			$response ['message'] = __( 'You cannot upload the file at this time, please refresh the page and try again. Note that your current option choices will be reset.', 'woocommerce-product-addon' );
			wp_send_json( $response );
		}

		$file_name = '';

		if ( isset( $_REQUEST['name'] ) && $_REQUEST['name'] != '' ) {
			$file_name = sanitize_file_name( $_REQUEST['name'] );
		} elseif ( isset( $_REQUEST['_file'] ) && $_REQUEST['_file'] != '' ) {
			$file_name = sanitize_file_name( $_REQUEST['_file'] );
		}

		$file_name = apply_filters( 'ppom_uploaded_filename', $file_name );

		$additional_mime_types = apply_filters(
			'ppom_custom_allowed_mime_types',
			array(
				'ai'  => 'application/postscript',
				'eps' => 'application/postscript',
				'svg' => 'image/svg+xml',
			)
		);

		$allowed_mime_types = array_merge( get_allowed_mime_types(), $additional_mime_types );

		/* ========== Invalid File type checking ========== */
		$file_type = wp_check_filetype_and_ext( $file_dir_path . $file_name, $file_name, $allowed_mime_types );

		$extension = $file_type['ext'];

		$default_restricted = 'php,php4,php5,php6,php7,phtml,exe,shtml';
		$restricted_type    = Helpers::get_option( 'ppom_restricted_file_type', $default_restricted );
		$restricted_type    = explode( ',', $restricted_type );

		if ( empty( $extension ) || in_array( strtolower( $extension ), $restricted_type ) || ! self::field_allows_extension( $file_meta, $extension ) ) {
			self::send_invalid_file_type( (string) $extension );
		}
		/* ========== Invalid File type checking ========== */

		$cleanupTargetDir = true; // Remove old files
		$maxFileAge       = 5 * 3600; // Temp file age in seconds

		// 5 minutes execution time
		@set_time_limit( 5 * 60 );

		// Uncomment this one to fake upload time
		// usleep(5000);

		// Get parameters
		$chunk  = isset( $_REQUEST ['chunk'] ) ? intval( $_REQUEST ['chunk'] ) : 0;
		$chunks = isset( $_REQUEST ['chunks'] ) ? intval( $_REQUEST ['chunks'] ) : 0;

		// $file_name = isset ( $_REQUEST ["name"] ) ? sanitize_file_name($_REQUEST ["name"]) : '';

		$file_path_thumb = $file_dir_path . 'thumbs';
		$file_name       = wp_unique_filename( $file_path_thumb, $file_name );
		$file_name       = strtolower( $file_name );
		$file_ext        = pathinfo( $file_name, PATHINFO_EXTENSION );
		$original_name   = $file_name;
		$original_name   = str_replace( ".$file_ext", '', $original_name );
		$file_hash       = substr( hash( 'haval192,5', $file_name ), 0, 8 ) . '-' . $ppom_nonce;
		$file_name       = str_replace( ".$file_ext", ".$file_hash.$file_ext", $file_name );
		$file_path       = $file_dir_path . $file_name;

		// Make sure the fileName is unique but only if chunking is disabled
		if ( $chunks < 2 && file_exists( $file_path ) ) {
			$ext         = strrpos( $file_name, '.' );
			$file_name_a = substr( $file_name, 0, $ext );
			$file_name_b = substr( $file_name, $ext );

			$count = 1;
			while ( file_exists( $file_dir_path . $file_name_a . '_' . $count . $file_name_b ) ) {
				++$count;
			}

			$file_name = $file_name_a . '_' . $count . $file_name_b;
			$file_path = $file_dir_path . $file_name;
		}

		// Ends in .bin, so servers send partial uploads as application/octet-stream.
		$chunk_file_path  = $file_dir_path . pathinfo( $file_name, PATHINFO_FILENAME ) . '.part.bin';
		$upload_lock_path = $file_dir_path . pathinfo( $file_name, PATHINFO_FILENAME ) . '.upload-lock';

		// Remove old temp files
		if ( is_dir( $file_dir_path ) && ( $dir = opendir( $file_dir_path ) ) ) {
			while ( ( $file = readdir( $dir ) ) !== false ) {
				$tmp_file_path = $file_dir_path . $file;

				// Remove temp file if it is older than the max age and is not the current file
				if (
				preg_match( '/\.(part(\.bin)?|upload-lock)$/', $file ) &&
				( filemtime( $tmp_file_path ) < time() - $maxFileAge ) &&
				( $tmp_file_path != $chunk_file_path )
				) {
					@unlink( $tmp_file_path );
				}
			}

			closedir( $dir );
		} else {
			die( UploadErrors::get_message_response( UploadErrors::MISSING_TEMP_FILE ) );
		}

		$http_content_type = '';
		// Look for the content type header
		if ( isset( $_SERVER ['HTTP_CONTENT_TYPE'] ) ) {
			$http_content_type = $_SERVER ['HTTP_CONTENT_TYPE'];
		}

		if ( isset( $_SERVER ['CONTENT_TYPE'] ) ) {
			$http_content_type = $_SERVER ['CONTENT_TYPE'];
		}

		$temp_file_name = isset( $_FILES['file']['tmp_name'] ) ? realpath( $_FILES['file']['tmp_name'] ) : '';
		$is_multipart   = ! empty( $http_content_type ) && false !== strpos( $http_content_type, 'multipart' );

		if (
		$is_multipart &&
		( empty( $temp_file_name ) || ! is_uploaded_file( $temp_file_name ) )
		) {
			die( UploadErrors::get_message_response( UploadErrors::MISSING_TEMP_FILE ) );
		}

		$uploaded_file_path_to_read = $is_multipart ? $temp_file_name : 'php://input';

		// One lock per upload covers the chunk write, a refused chunk's removal and the final rename,
		// so overlapping requests for the same upload run one after another.
		$upload_lock = self::lock_upload( $upload_lock_path );
		if ( ! $upload_lock ) {
			die( UploadErrors::get_message_response( UploadErrors::OPEN_OUTPUT ) );
		}

		$error = self::create_chunk_file(
			$uploaded_file_path_to_read,
			$chunk_file_path,
			$chunk == 0 ? 'wb' : 'ab',
			self::field_file_size_limit( $file_meta )
		);

		if ( $is_multipart ) {
			@unlink( $temp_file_name );
		}

		if ( $error ) {
			self::unlock_upload( $upload_lock, $upload_lock_path );
			$message = UploadErrors::get_message_response( $error );
			// Through wp_die(), so the WordPress die handler ends the request.
			wp_die( false === $message ? '' : $message );
		}

		// Check if the file has been uploaded completely.
		if ( ! $chunks || $chunk === $chunks - 1 ) {

			// SVG is executable markup; sanitize it before it gets a public name.
			$is_svg = 'svg' === $file_ext || 'image/svg+xml' === $file_type['type'];
			if ( $is_svg && ! self::sanitize_svg_file( $chunk_file_path ) ) {
				@unlink( $chunk_file_path );
				self::unlock_upload( $upload_lock, $upload_lock_path );
				self::send_invalid_file_type( $file_ext );
			}

			// Give a unique name to prevent name collisions.
			$file_name        = self::create_unique_file_name( $original_name, $file_ext, $file_dir_path );
			$unique_file_path = $file_dir_path . $file_name;

			rename( $chunk_file_path, $unique_file_path );
			$file_path = $unique_file_path;

			self::remember_uploaded_file( $file_name );

			// making thumb if images
			if ( self::is_file_image( $file_path ) ) {

				$thumb_size     = Helpers::get_thumbs_size();
				$thumb_dir_path = self::create_image_thumb( $file_dir_path, $file_name, $thumb_size );
				if ( file_exists( $thumb_dir_path ) ) {
					list( $fw, $fh ) = getimagesize( $file_path );
					$response        = array(
						'file_name' => $file_name,
						'file_w'    => $fw,
						'file_h'    => $fh,
						'nocache'   => time(),
						'file_url'  => self::get_dir_url() . $file_name,
						'html'      => self::uploaded_file_preview( $file_name, $file_meta ),
					);
				} else {
					$response = array(
						'file_name' => 'ThumbNotFound',
					);
				}
			} else {
				$response = array(
					'file_name' => $file_name,
					'file_w'    => 'na',
					'file_h'    => 'na',
					'html'      => self::uploaded_file_preview( $file_name, $file_meta ),
				);
			}
		}

		self::unlock_upload( $upload_lock, $upload_lock_path );

		// Hand the uploader a capability for this one file. Session-based ownership
		// cannot survive uploads that overlap, because WooCommerce rewrites the
		// whole session row per request; a token belongs to the response that
		// created the file, so parallel uploads cannot cost each other anything.
		if ( isset( $response['file_name'] ) && $file_name === $response['file_name'] ) {
			$response['delete_token'] = self::file_delete_token( $file_name );
		}

		// Return JSON-RPC response
		// die ( '{"jsonrpc" : "2.0", "result" : '. json_encode($response) .', "id" : "id"}' );
		die( json_encode( apply_filters( 'ppom_file_upload', $response, $file_type, $file_dir_path, $file_name ) ) );
	}

	/**
	 * Takes the exclusive lock of one upload.
	 *
	 * The lock file is removed on unlock, so a request that waited on a removed file
	 * retries on the current one instead of holding a lock nobody else sees.
	 *
	 * @param string $lock_path Lock file path.
	 *
	 * @return resource|false The locked handle, or false when the lock file cannot be opened.
	 */
	private static function lock_upload( string $lock_path ) {
		while ( true ) {
			$lock = fopen( $lock_path, 'c' );
			if ( ! $lock ) {
				return false;
			}
			if ( ! flock( $lock, LOCK_EX ) ) {
				fclose( $lock );
				return false;
			}

			$held = fstat( $lock );
			clearstatcache( true, $lock_path );
			$current = @stat( $lock_path );
			if ( is_array( $held ) && is_array( $current ) && $held['ino'] === $current['ino'] ) {
				return $lock;
			}

			fclose( $lock );
		}
	}

	/**
	 * Removes the lock file of one upload, then releases its lock.
	 *
	 * @param resource $lock      Handle returned by self::lock_upload().
	 * @param string   $lock_path Lock file path.
	 *
	 * @return void
	 */
	private static function unlock_upload( $lock, string $lock_path ): void {
		@unlink( $lock_path );
		fclose( $lock );
	}

	/**
	 * Whether the field's own "File types" setting allows the extension.
	 *
	 * @param mixed  $file_meta Field definition resolved from the posted data name.
	 * @param string $extension Extension resolved from the upload request.
	 *
	 * @return bool
	 */
	private static function field_allows_extension( $file_meta, string $extension ): bool {

		$type = is_array( $file_meta ) && isset( $file_meta['type'] ) ? $file_meta['type'] : '';

		$default_types = 'cropper' === $type ? self::DEFAULT_CROPPER_FILE_TYPES : self::DEFAULT_FILE_TYPES;

		$configured = is_array( $file_meta ) && ! empty( $file_meta['file_types'] )
			? (string) $file_meta['file_types']
			: $default_types;

		$allowed = array_map( 'strtolower', array_map( 'trim', explode( ',', $configured ) ) );

		// Plupload reads "*" as any extension; the mime and restricted checks still apply.
		return in_array( '*', $allowed, true ) || in_array( strtolower( $extension ), $allowed, true );
	}

	/**
	 * Ends the upload request with the invalid file type error.
	 *
	 * @param string $extension Extension named in the message.
	 *
	 * @return void
	 */
	private static function send_invalid_file_type( string $extension ): void {
		$response = array(
			'status'  => 'error',
			'message' => sprintf(
				// translators: %s: the name of the extension.
				__( 'File type not valid - %s', 'woocommerce-product-addon' ),
				$extension
			),
		);
		wp_send_json( $response );
	}

	/**
	 * Rewrites an uploaded SVG in place, keeping only safe markup.
	 *
	 * @param string $file_path Path to the uploaded SVG.
	 *
	 * @return bool False when the file is not a usable SVG.
	 */
	private static function sanitize_svg_file( string $file_path ): bool {

		$clean = SvgSanitizer::clean( (string) file_get_contents( $file_path ) );

		return null !== $clean && false !== file_put_contents( $file_path, $clean );
	}

	/**
	 * Capability proving the holder uploaded this file.
	 *
	 * Derived from the stored name and the site's salt, so a caller who knows
	 * another shopper's file name still cannot produce its token. It is only ever
	 * returned in the response to the upload that created the file, and it does
	 * not expire: the file it names is removed on use, and abandoned files are
	 * swept after 7 days.
	 *
	 * @param string $file_name Name of the stored file.
	 *
	 * @return string
	 *
	 * @see self::delete_file()
	 */
	public static function file_delete_token( $file_name ) {

		return wp_hash( 'ppom_delete_' . $file_name );
	}

	/**
	 * Whether a resolved field definition is one this endpoint uploads for.
	 *
	 * Only file and cropper fields are given an uploader on the frontend, so a
	 * request naming any other field — a text or select field, say — is not
	 * something the form could have sent. Addons that drive this endpoint with a
	 * type of their own can join the list through the filter.
	 *
	 * @param mixed $file_meta Field definition resolved from the posted data name.
	 *
	 * @return bool
	 */
	public static function field_accepts_uploads( $file_meta ) {

		if ( ! is_array( $file_meta ) || ! isset( $file_meta['type'] ) ) {
			return false;
		}

		$upload_types = apply_filters( 'ppom_upload_capable_field_types', array( 'file', 'cropper' ) );

		return in_array( $file_meta['type'], (array) $upload_types, true );
	}

	/**
	 * Records an upload against the current visitor's WooCommerce session.
	 *
	 * The uploads directory is shared site-wide, so this is the only thing that
	 * ties a temporary file to the shopper who uploaded it.
	 *
	 * @param string $file_name Name of the stored file.
	 *
	 * @return void
	 *
	 * @see self::owns_uploaded_file()
	 */
	public static function remember_uploaded_file( $file_name ) {

		$session = function_exists( 'WC' ) ? WC()->session : null;

		if ( ! $session instanceof \WC_Session ) {
			return;
		}

		// Guests have no session cookie until something forces one, and without it
		// WooCommerce discards the session on shutdown. Only the stock handler
		// exposes this; a replacement handler is left to its own persistence.
		if ( $session instanceof \WC_Session_Handler ) {
			$session->set_customer_session_cookie( true );
		}

		$owned   = self::stored_owned_files( $session );
		$owned[] = $file_name;

		$session->set( self::OWNED_FILES_KEY, array_values( array_unique( $owned ) ) );
	}

	/**
	 * Reads the ownership list as it is currently stored, not as it looked when
	 * this request started.
	 *
	 * A product can carry several file fields, each with its own uploader, so two
	 * uploads can be in flight at once. WooCommerce loads the session once per
	 * request and writes the whole row back on shutdown, so appending to the
	 * request-start snapshot let whichever request saved last drop the other
	 * name.
	 *
	 * @param \WC_Session $session Current session.
	 *
	 * @return array<int, string>
	 */
	private static function stored_owned_files( $session ) {

		$owned = (array) $session->get( self::OWNED_FILES_KEY, array() );

		if ( ! $session instanceof \WC_Session_Handler ) {
			return $owned;
		}

		$stored = $session->get_session( $session->get_customer_id(), array() );

		if ( ! is_array( $stored ) || ! isset( $stored[ self::OWNED_FILES_KEY ] ) ) {
			return $owned;
		}

		// Values inside a stored session row are serialised individually.
		return array_merge( (array) maybe_unserialize( $stored[ self::OWNED_FILES_KEY ] ), $owned );
	}

	/**
	 * Drops an upload from the current visitor's ownership record.
	 *
	 * Called once the file is gone, so the list does not grow on every
	 * upload-then-remove cycle — each upload has a unique name, so nothing in it
	 * would ever be reused.
	 *
	 * @param string $file_name Name of the stored file.
	 *
	 * @return void
	 *
	 * @see self::remember_uploaded_file()
	 */
	public static function forget_uploaded_file( $file_name ) {

		$session = function_exists( 'WC' ) ? WC()->session : null;

		if ( ! $session instanceof \WC_Session ) {
			return;
		}

		$owned     = (array) $session->get( self::OWNED_FILES_KEY, array() );
		$remaining = array_values( array_diff( $owned, array( $file_name ) ) );

		if ( $remaining !== $owned ) {
			$session->set( self::OWNED_FILES_KEY, $remaining );
		}
	}

	/**
	 * Whether the current visitor uploaded the given file in this session.
	 *
	 * @param string $file_name Name of the stored file.
	 *
	 * @return bool
	 *
	 * @see self::remember_uploaded_file()
	 */
	public static function owns_uploaded_file( $file_name ) {

		$session = function_exists( 'WC' ) ? WC()->session : null;

		if ( ! $session instanceof \WC_Session ) {
			return false;
		}

		return in_array( $file_name, (array) $session->get( self::OWNED_FILES_KEY, array() ), true );
	}

	/**
	 * Whether a stored file reference is a plain name inside the upload pool.
	 *
	 * Upload names are generated server-side and carry no directory part, so a
	 * value with a slash or a traversal segment never came from the uploader and
	 * must not reach a file operation that joins it onto the upload path.
	 *
	 * @param mixed $file_name Stored file reference from cart/order data.
	 *
	 * @return bool
	 */
	public static function is_plain_file_name( $file_name ) {

		return is_string( $file_name )
			&& '' !== $file_name
			&& '.' !== $file_name
			&& '..' !== $file_name
			&& basename( $file_name ) === $file_name
			&& 0 === validate_file( $file_name );
	}

	/**
	 * Whether the current visitor uploaded the given file and it is a plain name.
	 *
	 * @param mixed $file_name Stored file reference from cart data.
	 *
	 * @return bool
	 */
	public static function owns_safe_upload( $file_name ) {

		return self::is_plain_file_name( $file_name ) && self::owns_uploaded_file( $file_name );
	}

	/**
	 * Whether the visitor may use an upload: owned in this session, or among the
	 * names verified for the cart item it belongs to.
	 *
	 * @param mixed        $file_name Stored file reference.
	 * @param list<string> $verified  Names verified when the cart item was added.
	 *
	 * @return bool
	 */
	public static function is_usable_upload( $file_name, array $verified = array() ): bool {

		return self::owns_safe_upload( $file_name )
			|| ( self::is_plain_file_name( $file_name ) && in_array( $file_name, $verified, true ) );
	}

	/**
	 * Names verified for a cart item when it was added.
	 *
	 * @param mixed $cart_item Cart item data.
	 *
	 * @return list<string>
	 */
	public static function verified_file_names( $cart_item ): array {

		$names = is_array( $cart_item ) && isset( $cart_item[ self::VERIFIED_FILES_KEY ] ) ? $cart_item[ self::VERIFIED_FILES_KEY ] : array();

		return is_array( $names ) ? array_values( array_filter( $names, 'is_string' ) ) : array();
	}

	/**
	 * Lists the file names left in a scrubbed PPOM payload.
	 *
	 * @param mixed $ppom Payload returned by self::retain_owned_uploads().
	 *
	 * @return list<string>
	 */
	public static function payload_file_names( $ppom ): array {

		$names = array();

		if ( ! is_array( $ppom ) || ! isset( $ppom['fields'] ) || ! is_array( $ppom['fields'] ) ) {
			return $names;
		}

		foreach ( $ppom['fields'] as $values ) {
			foreach ( is_array( $values ) ? $values : array() as $row ) {
				if ( is_array( $row ) && isset( $row['org'] ) && is_string( $row['org'] ) ) {
					$names[] = wp_unslash( $row['org'] );
				}
			}
		}

		return array_values( array_unique( $names ) );
	}

	/**
	 * Keeps only well-formed file rows the current visitor uploaded for that field.
	 *
	 * Fields are resolved from the product's saved schema, not the posted shape:
	 * every row of a configured file or cropper field must name an owned plain
	 * upload whose extension that field allows. Keys that do not resolve to an
	 * upload field (addon clones, say) still lose any file reference the visitor
	 * does not own.
	 *
	 * @param mixed        $ppom       Posted or rehydrated PPOM payload.
	 * @param int          $product_id Product the payload belongs to.
	 * @param list<string> $verified   Names already verified for the cart item being replaced.
	 *
	 * @return mixed Payload with unusable file rows removed.
	 */
	public static function retain_owned_uploads( $ppom, int $product_id, array $verified = array() ) {

		if ( ! is_array( $ppom ) || empty( $ppom['fields'] ) || ! is_array( $ppom['fields'] ) ) {
			return $ppom;
		}

		foreach ( $ppom['fields'] as $data_name => $values ) {
			if ( 'id' === $data_name ) {
				continue;
			}

			$field_meta = Helpers::get_field_meta_by_dataname( $product_id, (string) $data_name );

			$ppom['fields'][ $data_name ] = is_array( $field_meta ) && self::field_accepts_uploads( $field_meta )
				? self::retain_field_uploads( $values, $field_meta, $verified )
				: self::drop_unowned_file_rows( $values, $verified );
		}

		return $ppom;
	}

	/**
	 * Keeps the valid upload rows of one configured file or cropper field.
	 *
	 * @param mixed                $values     Posted rows of the field.
	 * @param array<string, mixed> $field_meta Saved field definition.
	 * @param list<string>         $verified   Names already verified for the replaced cart item.
	 *
	 * @return array<int|string, mixed>
	 */
	private static function retain_field_uploads( $values, array $field_meta, array $verified ): array {

		if ( ! is_array( $values ) ) {
			return array();
		}

		foreach ( $values as $file_id => $row ) {
			// The cropper stores its chosen ratio beside the file rows.
			if ( 'ratio' === $file_id && 'cropper' === $field_meta['type'] && is_scalar( $row ) ) {
				continue;
			}

			if ( ! self::is_field_upload( $row, $field_meta, $verified ) ) {
				unset( $values[ $file_id ] );
			}
		}

		return $values;
	}

	/**
	 * Whether a row names an owned upload this field's file types allow.
	 *
	 * @param mixed                $row        One posted file row.
	 * @param array<string, mixed> $field_meta Saved field definition.
	 * @param list<string>         $verified   Names already verified for the replaced cart item.
	 *
	 * @return bool
	 */
	private static function is_field_upload( $row, array $field_meta, array $verified ): bool {

		if ( ! is_array( $row ) || ! isset( $row['org'] ) || ! is_string( $row['org'] ) ) {
			return false;
		}

		$file_name = wp_unslash( $row['org'] );

		$directory = self::get_dir_path();
		if ( ! is_string( $directory ) ) {
			return false;
		}
		$file_path = $directory . $file_name;

		return self::is_usable_upload( $file_name, $verified )
			&& self::field_allows_extension( $field_meta, (string) pathinfo( $file_name, PATHINFO_EXTENSION ) )
			// An upload made through another field must still fit this field's size limit.
			&& ( ! is_file( $file_path ) || filesize( $file_path ) <= self::field_file_size_limit( $field_meta ) );
	}

	/**
	 * Drops file-shaped rows the visitor does not own from a non-upload key.
	 *
	 * @param mixed        $values   Posted value of the key.
	 * @param list<string> $verified Names already verified for the replaced cart item.
	 *
	 * @return mixed
	 */
	private static function drop_unowned_file_rows( $values, array $verified ) {

		if ( ! is_array( $values ) ) {
			return $values;
		}

		foreach ( $values as $file_id => $row ) {
			if ( is_array( $row ) && array_key_exists( 'org', $row ) && ! self::is_usable_upload( wp_unslash( $row['org'] ), $verified ) ) {
				unset( $values[ $file_id ] );
			}
		}

		return $values;
	}

	/**
	 * Deletes a temporary PPOM upload.
	 *
	 * @return void
	 *
	 * @see ppom_upload_file()
	 * @see self::files_setup_get_directory()
	 */
	public static function delete_file() {

		if ( ! isset( $_REQUEST ['file_name'] ) || ! isset( $_REQUEST['ppom_nonce'] ) ) {
			echo __( 'Missing data.', 'woocommerce-product-addon' );
			die( 0 );
		}

		$file_name         = sanitize_file_name( $_REQUEST ['file_name'] );
		$ppom_nonce        = sanitize_key( $_REQUEST['ppom_nonce'] );
		$file_nonce_action = 'ppom_deleting_file_action';
		if ( ! wp_verify_nonce( $ppom_nonce, $file_nonce_action ) ) {
			// translators: %s: the name of file
			printf( __( 'Verification failed for file: %s', 'woocommerce-product-addon' ), $file_name );
			die( 0 );
		}

		// The uploads directory is shared site-wide and the nonce above is identical
		// for every logged-out visitor, so ownership is what actually authorises this.
		// Same message as above on purpose: do not leak whether the file exists.
		//
		// Either proof will do. The token covers uploads that overlapped, which the
		// session list cannot; the session covers callers that never received a
		// token, such as a page cached before this shipped.
		$delete_token = isset( $_REQUEST['ppom_delete_token'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['ppom_delete_token'] ) ) : '';

		if ( ! self::owns_uploaded_file( $file_name ) && ! hash_equals( self::file_delete_token( $file_name ), $delete_token ) ) {
			// translators: %s: the name of file
			printf( __( 'Verification failed for file: %s', 'woocommerce-product-addon' ), $file_name );
			die( 0 );
		}

		$dir_path = self::get_dir_path();
		if ( ! is_string( $dir_path ) ) {
			// translators: %s: the name of file
			printf( __( 'The file %s does not exists.', 'woocommerce-product-addon' ), $file_name );
			die( 0 );
		}

		$file_path = $dir_path . $file_name;
		$is_image  = self::is_file_image( $file_path );
		if ( file_exists( $file_path ) && unlink( $file_path ) ) {

			if ( $is_image ) {
				$thumb_path = $dir_path . 'thumbs/' . $file_name;
				if ( file_exists( $thumb_path ) ) {
					unlink( $thumb_path );
				}

				$cropped_image_path = $dir_path . 'cropped/' . $file_name;
				if ( file_exists( $cropped_image_path ) ) {
					unlink( $cropped_image_path );
				}
			}

			// make sure file is removed
			if ( ! file_exists( $file_path ) ) {
				self::forget_uploaded_file( $file_name );
				_e( 'File removed', 'woocommerce-product-addon' );
			} else {
				// translators: %s: the name of file
				printf( __( 'Error while deleting file %s', 'woocommerce-product-addon' ), $file_path );
			}
		} else {
			// translators: %s: the name of file
			printf( __( 'The file %s does not exists.', 'woocommerce-product-addon' ), $file_path );
		}

		die( 0 );
	}

	// Creating thumb for image
	public static function create_image_thumb( $file_path, $image_name, $thumb_size ) {

		$thumb_size        = intval( $thumb_size );
		$wp_image          = wp_get_image_editor( $file_path . $image_name );
		$image_destination = $file_path . 'thumbs/' . $image_name;

		$crop_thumb = apply_filters( 'ppom_crop_thumb_image', true, $image_name );

		if ( ! is_wp_error( $wp_image ) ) {
			$wp_image->resize( $thumb_size, $thumb_size, $crop_thumb );
			$wp_image->save( $image_destination );
		}

		return $image_destination;
	}

	// Download resolution.

	/**
	 * Resolves the download URL for a confirmed PPOM file.
	 *
	 * @param string $file_name  Original file name.
	 * @param int    $order_id   Order ID.
	 * @param int    $product_id Product ID.
	 *
	 * @return string
	 *
	 * @see ppom_woocommerce_rename_files()
	 * @see self::get_dir_path()
	 */
	public static function get_file_download_url( $file_name, $order_id, $product_id ) {

		// Orders placed before upload names were validated may carry a traversing
		// name; never join it onto the upload path.
		if ( ! self::is_plain_file_name( $file_name ) ) {
			return apply_filters( 'ppom_file_download_url', '', $file_name );
		}

		$confirm_dir        = 'confirmed/' . $order_id;
		$confirmed_dir_path = self::get_dir_path( $confirm_dir );

		$ppom_dir_url = self::get_dir_url();

		$file_download_url_found = '';

		$file_name = $product_id . '-' . $file_name;

		// Only use this order's confirmed file to avoid cross-order matches (#655).
		// Order rendering resolves checkout-renamed edits separately.
		if ( is_string( $confirmed_dir_path ) && file_exists( $confirmed_dir_path . $file_name ) ) {
			$file_download_url_found = $ppom_dir_url . 'confirmed/' . $order_id . '/' . $file_name;
		}

		return apply_filters( 'ppom_file_download_url', $file_download_url_found, $file_name );
	}

	// Generate uploaded file preview
	public static function uploaded_file_preview( $file_name, $settings ) {

		$file_dir_path = self::get_dir_path();
		if ( ! is_string( $file_dir_path ) ) {
			return '';
		}

		$file_path = $file_dir_path . $file_name;

		if ( ! file_exists( $file_path ) ) {
			return '';
		}

		$is_image = self::is_file_image( $file_path );

		$thumb_url = $file_meta = $file_tools = $html = '';

		// $settings = json_decode(stripslashes($settings), true);
		// ppom_pa($settings);
		$file_id = 'thumb_' . time();

		if ( $is_image ) {

			list( $fw, $fh ) = getimagesize( $file_path );
			$file_meta       = $fw . '(w) x ' . $fh . '(h)';
			$file_meta      .= ' - ' . __( 'Size: ', 'woocommerce-product-addon' ) . Helpers::get_filesize_in_kb( $file_name );

			$thumb_url = self::get_dir_url( true ) . $file_name . '?nocache=' . time();

			// large view
			$image_url = self::get_dir_url() . $file_name . '?nocache=' . time();
			$html     .= '<div style="display:none" id="u_i_c_big_' . $file_id . '"><p id="thumb-thickbox"><img src="' . esc_url( $image_url ) . '" loading="lazy" /></p></div>';

			// The modal is only hidden by Bootstrap CSS; without it, it renders as a stray
			// full-size image at the bottom of the page. Emit it only when the popup is enabled.
			$show_image_popup = apply_filters( 'ppom_show_image_popup', false );

			if ( $show_image_popup ) {
				$modal_vars = array(
					'file_id'     => $file_id,
					'image_full'  => $image_url,
					'image_title' => $file_name,
				);
				ob_start();
				Helpers::load_template( 'v10/file-modals.php', $modal_vars );
				$html .= ob_get_clean();
			}

			// Tools group
			$file_tools .= '<div class="btn-group" role="group" aria-label="Tools" style="text-align: center; display: block;">';
			// $file_tools .= '<a href="#" class="nm-file-tools btn btn-primary u_i_c_tools_del" title="'.__('Remove', "woocommerce-product-addon").'"><span class="fa fa-times"></span></a>';
			$file_tools .= '<button class="nm-file-tools btn btn-primary u_i_c_tools_del" title="' . __( 'Remove', 'woocommerce-product-addon' ) . '">' . __( 'Delete', 'woocommerce-product-addon' ) . '</button>';

			if ( $show_image_popup ) {
				$file_tools .= '<a href="#" data-toggle="modal" data-target="#modalFile' . esc_attr( $file_id ) . '" class="btn btn-primary"><span class="fa fa-expand"></span></a>';
			}


			$file_tools .= '</div>';

		} else {

			$file_meta .= __( 'Size: ', 'woocommerce-product-addon' ) . Helpers::get_filesize_in_kb( $file_name );
			$thumb_url  = PPOM_URL . '/images/file.png';

			// Tools group
			$file_tools .= '<div class="btn-group" role="group" aria-label="Tools" style="text-align: center; display: block;">';
			$file_tools .= '<button class="nm-file-tools btn btn-primary u_i_c_tools_del" title="' . __( 'Remove', 'woocommerce-product-addon' ) . '">' . __( 'Delete', 'woocommerce-product-addon' ) . '</button>';
			$file_tools .= '</div>';
		}


		$short_name = self::files_trim_name( $file_name );

		// $html .= '<table class="table table-bordered"><tr>';
		// $html .= '<td style="vertical-align:middle">';
		$html .= '<label style="margin-top: 8px;display: block;text-align: center;">
				<div class="pre_upload_image collapse_dropdown_id" data-ppom-tooltip="ppom_tooltip" title="' . $short_name . '">
					
					<img class="img-thumbnail" style="width:' . esc_attr( Helpers::get_thumbs_size() ) . '" data-filename="' . esc_attr( $file_name ) . '" id="' . esc_attr( $file_id ) . '" src="' . esc_url( $thumb_url ) . '" />
				</div>
			</label>';
		$html .= $file_tools;


		// $html .= '</tr></table>';

		// $html .= '<td class="nm-imagetools" style="padding-left: 5px; vertical-align:top"><h4>'.$short_name.'</h4><br>';
		// $html .= '<span class="file-meta">'.$short_name.'</span><br>';
		// $html .= '</td>';


		return apply_filters( 'ppom_file_preview_html', $html, $file_name, $settings );
	}

	/**
	 * File name.
	 *
	 * @param string $file_name File name.
	 *
	 * @return string
	 */
	public static function files_trim_name( $file_name ) {
		return $file_name;
	}


	/**
	 * Decodes an image data URL to its binary content.
	 *
	 * @param string $data Base64 data URL.
	 *
	 * @return string Decoded bytes; empty when the payload is not valid base64.
	 */
	public static function decode_data_url( $data ): string {
		return (string) base64_decode( (string) preg_replace( '#^data:image/\w+;base64,#i', '', (string) $data ) );
	}

	/**
	 * Saves a cropped image sent as a data URL.
	 *
	 * @param string $data      Base64 data URL.
	 * @param string $file_name Target file name in the cropped directory.
	 * @param int    $max_bytes Maximum decoded size; zero disables the limit.
	 *
	 * @return bool Whether the image was saved.
	 */
	public static function save_data_url_to_image( $data, $file_name, int $max_bytes = 0 ) {

		$data = self::decode_data_url( $data );

		if ( $max_bytes > 0 && strlen( $data ) > $max_bytes ) {
			return false;
		}

		$directory = self::get_dir_path( 'cropped' );
		if ( ! is_string( $directory ) ) {
			return false;
		}
		$dest_cropped = $directory . $file_name;

		return false !== file_put_contents( $dest_cropped, $data );
	}

	// Building options array for croppie
	public static function get_croppie_options( $settings ) {

		// ppom_pa($settings);

		$cropping_settigs = array();
		$viewport_type    = ! empty( $settings['viewport_type'] ) ? $settings['viewport_type'] : 'square';


		$viewport_h = ! empty( $viewport['height'] ) ? $viewport['height'] : 300;
		$viewport_w = ! empty( $viewport['width'] ) ? $viewport['width'] : 300;


		$viewport_settings = self::get_viewport_settings( $settings );

		// view height, width and type
		$cropping_settigs['viewport'] = $viewport_settings;
		// $cropping_settigs['viewport_all'] = $settings['options'];

		// Boundary settings

		$boundary = ! empty( $settings['boundary'] ) ? $settings['boundary'] : '200,200';
		$boundary = explode( ',', $boundary );

		$boundary_h = $boundary[0];
		$boundary_w = $boundary[1];

		if ( $viewport_type == 'circle' ) { // If circle then set same heigt and width
			$boundary_w = $boundary_h;
		}

		// boundary height, width
		$cropping_settigs['boundary'] = array(
			'height' => $boundary_h,
			'width'  => $boundary_w,
		);

		$enable_exif = ( isset( $settings['enable_exif'] ) && $settings['enable_exif'] == 'on' ) ? true : false;
		// exif
		$cropping_settigs['enableExif'] = $enable_exif;

		$enforce_boundary = ( isset( $settings['enforce_boundary'] ) && $settings['enforce_boundary'] == 'on' ) ? true : false;
		// enforce boundary
		$cropping_settigs['enforceBoundary'] = $enforce_boundary;

		$enable_zoom = ( isset( $settings['enable_zoom'] ) && $settings['enable_zoom'] == 'on' ) ? true : false;
		// show zoomer
		$cropping_settigs['enableZoom'] = $enable_zoom;

		$show_zoomer = ( isset( $settings['show_zoomer'] ) && $settings['show_zoomer'] == 'on' ) ? true : false;
		// show zoomer
		$cropping_settigs['showZoomer'] = $show_zoomer;


		return apply_filters( 'ppom_croppie_options', $cropping_settigs, $settings );
	}

	public static function get_viewport_settings( $settings ) {

		$viewport_type = ! empty( $settings['viewport_type'] ) ? $settings['viewport_type'] : 'square';

		$first_viewport_size = array();

		if ( isset( $settings['options'] ) ) {
			foreach ( $settings['options'] as $option => $viewport ) {

				if ( ! isset( $viewport['width'] ) ) {
					continue;
				}

				$first_viewport_size['width']  = $viewport['width'];
				$first_viewport_size['height'] = $viewport['height'];
				break;
			}
		}


		$the_viewport = array(
			'width'  => 300,
			'height' => 300,
		);
		if ( ! empty( $first_viewport_size['width'] ) && ! empty( $first_viewport_size['height'] ) ) {

			$the_viewport = array(
				'width'  => $first_viewport_size['width'],
				'height' => $first_viewport_size['height'],
			);
		}

		$the_viewport['type'] = $viewport_type;

		return $the_viewport;
	}

	/**
	 * Remove abandoned uploads older than seven days.
	 *
	 * @return void
	 */
	public static function files_removed_unused_images() {

		$dir = self::get_dir_path();

		if ( ! is_string( $dir ) || ! is_dir( $dir ) || ! apply_filters( 'ppom_remove_unused_images', true ) ) {
			return;
		}

		$dir_handle = opendir( $dir );
		if ( false === $dir_handle ) {
			return;
		}

		while ( $file = readdir( $dir_handle ) ) {

			$file_path = $dir . $file;
			if ( is_file( $file_path ) ) {

				// Get Files Created Date
				$file_created_date = date( 'Y-m-d H:i:s.', filemtime( $file_path ) );
				$today             = date( 'Y-m-d H:i:s' );

				$day_count = self::files_uploaded_days_count( $file_created_date, $today );

				if ( $day_count > 7 ) {
					@unlink( $file_path );
				}
			}
		}

		closedir( $dir_handle );
	}

	public static function files_uploaded_days_count( $date1, $date2 ) {

		$diff = strtotime( $date2 ) - strtotime( $date1 );

		return abs( round( $diff / 86400 ) );
	}

	// Return file name with prefix product id
	public static function file_get_name( $file_name, $product_id, $cart_item = null ) {

		$new_file_name = "{$product_id}-{$file_name}";

		return apply_filters( 'ppom_file_name_prefix', $new_file_name, $file_name, $product_id, $cart_item );
	}
}
