<?php
/**
 * Unit tests for PPOM\Files\Handler — file path/name primitives and image helpers.
 *
 * @package ppom-pro
 */

require_once dirname( __DIR__, 2 ) . '/class-ppom-test-case.php';

use PPOM\Files\Handler;
use PPOM\Files\UploadErrors;
use PPOM\Hooks\Callbacks;
use PPOM\Support\Helpers;
use PPOM\WooCommerce\Order\OrderHandler;

/**
 * @covers \PPOM\Files\Handler
 */
class Test_Files_Handler extends PPOM_Test_Case {

	private const PNG_PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

	private function with_blocked_upload_directory( string $blocked, callable $check ): void {
		$root = get_temp_dir() . 'ppom-paths-' . wp_generate_password( 12, false ) . '/';
		$pool = $root . PPOM_UPLOAD_DIR_NAME . '/';
		wp_mkdir_p( $pool );
		file_put_contents( $pool . $blocked, 'not a directory' );
		$filter = static function ( $uploads ) use ( $root ) {
			$uploads['basedir'] = $root;
			return $uploads;
		};
		$cwd = getcwd();
		add_filter( 'upload_dir', $filter );
		chdir( $root );

		try {
			$this->assertNull( Handler::get_dir_path( 'thumbs' === $blocked ? false : $blocked ) );
			$check( $pool, $root );
		} finally {
			chdir( $cwd );
			remove_filter( 'upload_dir', $filter );
			$this->rmdir( $root );
			$this->delete_folders( $root );
		}
	}

	public function test_upload_validation_rejects_an_owned_file_when_directory_setup_fails(): void {
		$product_id = $this->product_with_fields(
			array( $this->build_file_field( 'design_file', 'Design', array( 'file_size' => '4b' ) ) )
		);

		$this->with_blocked_upload_directory(
			'thumbs',
			function ( $pool ) use ( $product_id ) {
				$file = 'oversized.txt';
				file_put_contents( $pool . $file, '12345678' );
				$payload = array( 'fields' => array( 'design_file' => array( array( 'org' => $file ) ) ) );

				$out = Handler::retain_owned_uploads( $payload, $product_id, array( $file ) );

				$this->assertSame( array(), $out['fields']['design_file'] );
				$this->assertFileExists( $pool . $file );
			}
		);
	}

	public function test_crop_save_does_not_write_a_relative_file_when_directory_setup_fails(): void {
		$this->with_blocked_upload_directory(
			'cropped',
			function ( $pool, $root ) {
				$this->assertFalse( Handler::save_data_url_to_image( 'data:image/png;base64,Y3JvcA==', 'crop.png' ) );
				$this->assertFileDoesNotExist( $root . 'crop.png' );
			}
		);
	}

	public function test_crop_callback_skips_an_unavailable_upload_pool(): void {
		$product_id = $this->product_with_fields( array( $this->build_cropper_field( 'photo' ) ) );

		$this->with_blocked_upload_directory(
			'thumbs',
			function ( $pool ) use ( $product_id ) {
				$payload = array( 'fields' => array( 'photo' => array( array( 'org' => 'photo.png', 'cropped' => 'data:image/png;base64,Y3JvcA==' ) ) ) );

				Callbacks::save_cropped_image( $payload, array( 'ppom_product_id' => $product_id ) );

				$this->assertFileDoesNotExist( $pool . 'cropped/' . Handler::file_get_name( 'photo.png', $product_id ) );
			}
		);
	}

	public function blocked_order_directory_provider(): array {
		return array(
			'upload pool' => array( 'thumbs' ),
			'confirmed'   => array( 'confirmed' ),
			'edits'       => array( 'edits' ),
		);
	}

	/**
	 * @dataProvider blocked_order_directory_provider
	 */
	public function test_checkout_does_not_move_files_through_an_unavailable_directory( string $blocked ): void {
		$product = $this->create_simple_product();
		$meta_id = $this->insert_ppom_meta( array( $this->build_file_field( 'design_file' ) ), $product->get_id() );
		$order   = $this->create_order_with_product( $product );
		$this->initialize_woocommerce_checkout_context();

		$this->with_blocked_upload_directory(
			$blocked,
			function ( $pool, $root ) use ( $blocked, $product, $meta_id, $order ) {
				$name = 'checkout.txt';
				file_put_contents( $pool . $name, 'upload' );
				file_put_contents( $root . $name, 'unrelated file' );
				WC()->cart->cart_contents = array(
					'upload' => array(
						'product_id'                 => $product->get_id(),
						'ppom'                       => array( 'fields' => array( 'id' => (string) $meta_id, 'design_file' => array( array( 'org' => $name ) ) ) ),
						Handler::VERIFIED_FILES_KEY => array( $name ),
					),
				);

				OrderHandler::rename_files( $order->get_id(), array(), $order );

				$this->assertSame( 'unrelated file', file_get_contents( $root . $name ) );
				$this->assertFileDoesNotExist( $root . Handler::file_get_name( $name, $product->get_id() ) );
				$confirmed = $pool . 'confirmed/' . $order->get_id() . '/' . Handler::file_get_name( $name, $product->get_id() );
				if ( 'edits' === $blocked ) {
					$this->assertFileExists( $confirmed );
				} else {
					$this->assertFileExists( $pool . $name );
					$this->assertFileDoesNotExist( $confirmed );
				}
			}
		);
	}

	/**
	 * @return array<string, array{0: 'thumbs'|'confirmed'}>
	 */
	public function blocked_order_again_directory_provider(): array {
		return array(
			'upload pool' => array( 'thumbs' ),
			'confirmed'   => array( 'confirmed' ),
		);
	}

	/**
	 * @dataProvider blocked_order_again_directory_provider
	 */
	public function test_order_again_does_not_copy_files_through_an_unavailable_directory( string $blocked ): void {
		$product = $this->create_simple_product();
		$order   = $this->create_order_with_product( $product );
		$item    = current( $order->get_items() );
		$name    = 'reorder.txt';
		$item->add_meta_data( '_ppom_fields', array( 'fields' => array( 'design_file' => array( array( 'org' => $name ) ) ) ) );
		WC()->session = $this->getMockForAbstractClass( WC_Session::class );

		$this->with_blocked_upload_directory(
			$blocked,
			function ( $pool, $root ) use ( $blocked, $product, $order, $item, $name ) {
				$confirmed_name = Handler::file_get_name( $name, $product->get_id() );
				if ( 'confirmed' === $blocked ) {
					file_put_contents( $root . $confirmed_name, 'unrelated file' );
				} else {
					$confirmed = $pool . 'confirmed/' . $order->get_id() . '/';
					wp_mkdir_p( $confirmed );
					file_put_contents( $confirmed . $confirmed_name, 'confirmed upload' );
				}

				OrderHandler::wc_order_again_compatibility( array(), $item, $order );

				$this->assertFileDoesNotExist( $root . $name );
				$this->assertFileDoesNotExist( $pool . $name );
				$this->assertFalse( Handler::owns_uploaded_file( $name ) );
			}
		);
	}

	/**
	 * @return array<string, array{0: 'thumbs'|'confirmed', 1: string, 2: callable(): mixed, 3: string|null}>
	 */
	public function relative_file_lookup_provider(): array {
		return array(
			'upload preview'         => array( 'thumbs', 'design.png', static fn () => Handler::uploaded_file_preview( 'design.png', array() ), '' ),
			'cart thumb'             => array( 'thumbs', 'design.png', static fn () => Handler::create_thumb_for_meta( 'design.png', 7 ), '' ),
			'confirmed file size'    => array( 'thumbs', 'confirmed/design.png', static fn () => Helpers::get_filesize_in_kb( 'design.png' ), null ),
			'download url'           => array( 'confirmed', '7-design.png', static fn () => Handler::get_file_download_url( 'design.png', 3, 7 ), '' ),
			'confirmed file path'    => array( 'confirmed', '7-design.png', static fn () => Helpers::get_confirmed_dir_thumbs( 3, 'design.png', 7 ), '' ),
			'confirmed file thumb'   => array( 'confirmed', '7-design.png', static fn () => Helpers::get_confirmed_dir_thumbs( 3, 'design.png', 7, true ), PPOM_URL . '/images/file.png' ),
		);
	}

	/**
	 * @dataProvider relative_file_lookup_provider
	 *
	 * @param 'thumbs'|'confirmed' $blocked  Directory whose setup fails.
	 * @param string               $relative File planted in the working directory.
	 * @param callable(): mixed    $lookup   Lookup under test.
	 * @param string|null          $expected Result when no PPOM file exists.
	 */
	public function test_lookup_ignores_a_relative_file_when_its_directory_is_unavailable( string $blocked, string $relative, callable $lookup, ?string $expected ): void {
		$this->with_blocked_upload_directory(
			$blocked,
			function ( $pool, $root ) use ( $relative, $lookup, $expected ) {
				wp_mkdir_p( dirname( $root . $relative ) );
				file_put_contents( $root . $relative, base64_decode( self::PNG_PIXEL ) );

				$this->assertSame( $expected, $lookup() );
			}
		);
	}

	public function test_order_file_html_ignores_a_relative_edit_when_the_edits_directory_is_unavailable(): void {
		$product = $this->create_simple_product();
		$order   = $this->create_order_with_product( $product );
		$item    = current( $order->get_items() );

		$this->with_blocked_upload_directory(
			'edits',
			function ( $pool, $root ) use ( $product, $item ) {
				file_put_contents( $root . Handler::file_get_name( 'design.txt', $product->get_id() ), 'unrelated file' );

				$this->assertStringNotContainsString( 'Edited', Helpers::generate_html_for_files( 'design.txt', 'file', $item ) );
			}
		);
	}

	public function test_order_file_html_ignores_a_relative_thumb_when_the_thumbs_directory_is_unavailable(): void {
		$product = $this->create_simple_product();
		$order   = $this->create_order_with_product( $product );
		$item    = current( $order->get_items() );

		$this->with_blocked_upload_directory(
			'thumbs',
			function ( $pool, $root ) use ( $item ) {
				file_put_contents( $root . 'design.png', base64_decode( self::PNG_PIXEL ) );

				$this->assertStringContainsString( PPOM_URL . '/images/file.png', Helpers::generate_html_for_files( 'design.png', 'file', $item ) );
			}
		);
	}

	/**
	 * @return array<string, array{0: mixed, 1: int}>
	 */
	public function configured_file_size_provider(): array {
		return array(
			'megabytes'       => array( '2mb', 2 * MB_IN_BYTES ),
			'kilobytes'       => array( '512 KB', 512 * KB_IN_BYTES ),
			'bytes'           => array( '4096b', 4096 ),
			'unitless bytes'  => array( '5000', 5000 ),
			'decimal value'   => array( '1.5mb', (int) ( 1.5 * MB_IN_BYTES ) ),
			'empty is legacy' => array( '', 10 * MB_IN_BYTES ),
			'invalid fallback' => array( 'unlimited', 10 * MB_IN_BYTES ),
			'short unit'       => array( '20m', 20 * MB_IN_BYTES ),
			'leading decimal'  => array( '.5mb', 512 * KB_IN_BYTES ),
			'sub-byte'         => array( '0.5', 10 * MB_IN_BYTES ),
		);
	}

	/**
	 * @dataProvider configured_file_size_provider
	 *
	 * @param mixed $configured Stored field setting.
	 * @param int   $expected   Expected byte limit.
	 * @return void
	 */
	public function test_configured_file_size_is_converted_to_bytes( $configured, int $expected ) {
		$this->assertSame(
			$expected,
			Handler::field_file_size_limit( array( 'file_size' => $configured ) )
		);
	}

	/**
	 * @return void
	 */
	public function test_chunk_writer_removes_a_partial_file_that_exceeds_the_limit() {
		$dir         = Handler::get_dir_path();
		$source      = $dir . 'chunk-source-' . wp_generate_password( 6, false ) . '.bin';
		$destination = $dir . 'chunk-destination-' . wp_generate_password( 6, false ) . '.part.bin';

		$this->artifacts[] = $source;
		$this->artifacts[] = $destination;

		file_put_contents( $source, '56789' );
		file_put_contents( $destination, '1234' );

		$error = Handler::create_chunk_file( $source, $destination, 'ab', 8 );

		$this->assertSame( UploadErrors::FILE_TOO_LARGE, $error );
		$this->assertFileDoesNotExist( $destination );
	}

	/**
	 * @return void
	 */
	public function test_chunk_writer_accepts_a_file_at_the_limit() {
		$dir         = Handler::get_dir_path();
		$source      = $dir . 'chunk-source-' . wp_generate_password( 6, false ) . '.bin';
		$destination = $dir . 'chunk-destination-' . wp_generate_password( 6, false ) . '.part.bin';

		$this->artifacts[] = $source;
		$this->artifacts[] = $destination;

		file_put_contents( $source, '5678' );
		file_put_contents( $destination, '1234' );

		$this->assertFalse( Handler::create_chunk_file( $source, $destination, 'ab', 8 ) );
		$this->assertSame( '12345678', (string) file_get_contents( $destination ) );
	}

	/**
	 * A later chunk whose partial file is gone (an earlier chunk was refused) cannot restart the upload.
	 *
	 * @return void
	 */
	public function test_chunk_writer_refuses_a_later_chunk_without_its_partial_file() {
		$dir         = Handler::get_dir_path();
		$source      = $dir . 'chunk-source-' . wp_generate_password( 6, false ) . '.bin';
		$destination = $dir . 'chunk-destination-' . wp_generate_password( 6, false ) . '.part.bin';

		$this->artifacts[] = $source;
		$this->artifacts[] = $destination;

		file_put_contents( $source, 'DDDD' );

		$this->assertSame( UploadErrors::OPEN_OUTPUT, Handler::create_chunk_file( $source, $destination, 'ab', 8 ) );
		$this->assertFileDoesNotExist( $destination );
	}

	/**
	 * The first chunk replaces a leftover partial file.
	 *
	 * @return void
	 */
	public function test_chunk_writer_first_chunk_replaces_a_leftover_partial_file() {
		$dir         = Handler::get_dir_path();
		$source      = $dir . 'chunk-source-' . wp_generate_password( 6, false ) . '.bin';
		$destination = $dir . 'chunk-destination-' . wp_generate_password( 6, false ) . '.part.bin';

		$this->artifacts[] = $source;
		$this->artifacts[] = $destination;

		file_put_contents( $source, '56' );
		file_put_contents( $destination, '1234' );

		$this->assertFalse( Handler::create_chunk_file( $source, $destination, 'wb', 8 ) );
		$this->assertSame( '56', (string) file_get_contents( $destination ) );
	}

	/**
	 * A cropped image larger than the field limit is not saved.
	 *
	 * @return void
	 */
	public function test_cropped_image_over_the_limit_is_not_saved() {
		$name              = 'cropped-' . wp_generate_password( 6, false ) . '.png';
		$this->artifacts[] = Handler::get_dir_path( 'cropped' ) . $name;
		$data_url          = 'data:image/png;base64,' . base64_encode( str_repeat( 'x', 9 ) );

		$this->assertFalse( Handler::save_data_url_to_image( $data_url, $name, 8 ) );
		$this->assertFileDoesNotExist( Handler::get_dir_path( 'cropped' ) . $name );

		$this->assertTrue( Handler::save_data_url_to_image( $data_url, $name, 9 ) );
		$this->assertFileExists( Handler::get_dir_path( 'cropped' ) . $name );
	}

	/**
	 * create_unique_file_name embeds the 6-char hash slug between the base name and extension.
	 *
	 * @return void
	 */
	public function test_create_unique_file_name_inserts_hashed_segment_before_extension() {
		$unique = Handler::create_unique_file_name( 'invoice', 'pdf' );

		$this->assertMatchesRegularExpression( '/^invoice\.[a-f0-9]{6}\.pdf$/', $unique );
	}

	/**
	 * Two consecutive calls with the same input must differ — the seed includes
	 * microtime + wp_rand so collisions are exceedingly unlikely.
	 *
	 * @return void
	 */
	public function test_create_unique_file_name_avoids_repeating_same_value() {
		$a = Handler::create_unique_file_name( 'image', 'png' );
		$b = Handler::create_unique_file_name( 'image', 'png' );

		$this->assertNotSame( $a, $b );
	}

	/**
	 * When a candidate file already exists in the target dir, wp_unique_filename
	 * must disambiguate the result (collision suffix or new hash).
	 *
	 * @return void
	 */
	public function test_create_unique_file_name_disambiguates_when_target_already_exists() {
		$dir = Handler::get_dir_path();

		add_filter( 'wp_hash', array( $this, 'force_stable_wp_hash' ), 10, 1 );
		try {
			$first  = Handler::create_unique_file_name( 'paper', 'txt', $dir );
			$path   = $dir . $first;
			$this->artifacts[] = $path;
			file_put_contents( $path, 'placeholder' );

			$second = Handler::create_unique_file_name( 'paper', 'txt', $dir );
		} finally {
			remove_filter( 'wp_hash', array( $this, 'force_stable_wp_hash' ), 10 );
		}

		$this->assertNotSame( $first, $second );
		$this->assertFileExists( $path );
	}

	/**
	 * Stable wp_hash so create_unique_file_name produces a deterministic basename
	 * for the collision test (otherwise the two calls already differ via the seed).
	 *
	 * @return string
	 */
	public function force_stable_wp_hash() {
		return 'abcdef1234567890';
	}

	/**
	 * file_get_name namespaces the file with `{product_id}-` to avoid cross-product
	 * collisions in the confirmed/edits directories.
	 *
	 * @return void
	 */
	public function test_file_get_name_prefixes_with_product_id() {
		$this->assertSame( '42-photo.jpg', Handler::file_get_name( 'photo.jpg', 42 ) );
		$this->assertSame( '0-noop.txt', Handler::file_get_name( 'noop.txt', 0 ) );
	}

	/**
	 * The ppom_file_name_prefix filter can replace the namespaced name entirely.
	 *
	 * @return void
	 */
	public function test_file_get_name_filter_can_override_result() {
		$filter = static function () {
			return 'overridden.bin';
		};
		add_filter( 'ppom_file_name_prefix', $filter );

		try {
			$this->assertSame( 'overridden.bin', Handler::file_get_name( 'orig.txt', 11 ) );
		} finally {
			remove_filter( 'ppom_file_name_prefix', $filter );
		}
	}

	/**
	 * is_file_image returns true for a real PNG and false for non-image content.
	 *
	 * @return void
	 */
	public function test_is_file_image_returns_true_for_real_png_and_false_otherwise() {
		$dir = Handler::get_dir_path();

		$png_path = $dir . 'ppom-test-' . wp_generate_password( 6, false ) . '.png';
		$txt_path = $dir . 'ppom-test-' . wp_generate_password( 6, false ) . '.txt';

		$this->artifacts[] = $png_path;
		$this->artifacts[] = $txt_path;

		$gd = imagecreatetruecolor( 4, 4 );
		imagepng( $gd, $png_path );
		imagedestroy( $gd );

		file_put_contents( $txt_path, 'not an image, just text' );

		$this->assertTrue( Handler::is_file_image( $png_path ) );
		$this->assertFalse( Handler::is_file_image( $txt_path ) );
	}

	/**
	 * save_data_url_to_image strips the data-URI prefix and writes the binary payload
	 * into the cropped/ subdirectory.
	 *
	 * @return void
	 */
	public function test_save_data_url_to_image_writes_decoded_binary_to_cropped_dir() {
		$cropped_dir = Handler::get_dir_path( 'cropped' );
		$file_name   = 'data-url-' . wp_generate_password( 6, false ) . '.png';
		$dest        = $cropped_dir . $file_name;

		$this->artifacts[] = $dest;

		$gd = imagecreatetruecolor( 2, 2 );
		ob_start();
		imagepng( $gd );
		$binary = ob_get_clean();
		imagedestroy( $gd );

		$data_url = 'data:image/png;base64,' . base64_encode( $binary );

		Handler::save_data_url_to_image( $data_url, $file_name );

		$this->assertFileExists( $dest );
		$this->assertSame( $binary, file_get_contents( $dest ) );
		$this->assertTrue( Handler::is_file_image( $dest ) );
	}

	/**
	 * files_trim_name is a passthrough today but is used everywhere — pin the behavior
	 * so we notice if a future change starts truncating or escaping.
	 *
	 * @return void
	 */
	public function test_files_trim_name_returns_value_unchanged() {
		$this->assertSame( 'hello.txt', Handler::files_trim_name( 'hello.txt' ) );
		$this->assertSame( '', Handler::files_trim_name( '' ) );
		$this->assertSame( 'spaces in name.png', Handler::files_trim_name( 'spaces in name.png' ) );
	}

	/**
	 * files_uploaded_days_count returns the absolute day difference regardless of input order.
	 *
	 * @return void
	 */
	public function test_files_uploaded_days_count_is_symmetric_and_uses_abs() {
		$a = '2024-01-01 00:00:00';
		$b = '2024-01-08 00:00:00';

		$this->assertEqualsWithDelta( 7.0, Handler::files_uploaded_days_count( $a, $b ), 0.0001 );
		$this->assertEqualsWithDelta( 7.0, Handler::files_uploaded_days_count( $b, $a ), 0.0001 );
		$this->assertEqualsWithDelta( 0.0, Handler::files_uploaded_days_count( $a, $a ), 0.0001 );
	}

	/**
	 * create_image_thumb resizes a source image into the `thumbs/` sibling directory.
	 *
	 * @return void
	 */
	public function test_create_image_thumb_writes_thumb_for_image_source() {
		$dir       = Handler::get_dir_path();
		$thumb_dir = $dir . 'thumbs/';
		wp_mkdir_p( $thumb_dir );

		$name = 'src-' . wp_generate_password( 6, false ) . '.png';

		$source = $dir . $name;
		$thumb  = $thumb_dir . $name;

		$this->artifacts[] = $source;
		$this->artifacts[] = $thumb;

		$gd = imagecreatetruecolor( 60, 60 );
		imagepng( $gd, $source );
		imagedestroy( $gd );

		$destination = Handler::create_image_thumb( $dir, $name, 32 );

		$this->assertSame( $thumb, $destination );
		$this->assertFileExists( $thumb );

		$size = getimagesize( $thumb );
		$this->assertLessThanOrEqual( 32, $size[0] );
		$this->assertLessThanOrEqual( 32, $size[1] );
	}

	/**
	 * get_dir_url switches between the base and the thumbs subdirectory.
	 *
	 * @return void
	 */
	public function test_get_dir_url_returns_thumbs_subpath_when_requested() {
		$base   = Handler::get_dir_url( false );
		$thumbs = Handler::get_dir_url( true );

		$this->assertStringEndsWith( '/' . PPOM_UPLOAD_DIR_NAME . '/', $base );
		$this->assertStringEndsWith( '/' . PPOM_UPLOAD_DIR_NAME . '/thumbs/', $thumbs );
	}

	/**
	 * The ppom_dir_url filter can rewrite the resolved URL (e.g. CDN override).
	 *
	 * @return void
	 */
	public function test_get_dir_url_respects_filter_override() {
		$filter = static function () {
			return 'https://cdn.example/ppom/';
		};
		add_filter( 'ppom_dir_url', $filter );

		try {
			$this->assertSame( 'https://cdn.example/ppom/', Handler::get_dir_url() );
		} finally {
			remove_filter( 'ppom_dir_url', $filter );
		}
	}

	/**
	 * Replaces WC()->session with a brand new guest session, i.e. simulates a
	 * different anonymous visitor arriving with no session cookie.
	 *
	 * @return void
	 */
	private function start_fresh_guest_session() {
		WC()->session = new WC_Session_Handler();
		WC()->session->init();
	}

	/**
	 * The uploader may delete their own in-progress upload, but a different
	 * anonymous visitor must not be able to claim it.
	 *
	 * Regression test for the missing-authorization report on ppom_delete_file:
	 * knowing the file name was previously enough to delete anybody's upload.
	 *
	 * @return void
	 */
	public function test_only_the_uploading_visitor_owns_an_uploaded_file() {
		$file_name = 'victim-artwork.abc123.png';

		$this->start_fresh_guest_session();
		Handler::remember_uploaded_file( $file_name );

		$this->assertTrue(
			Handler::owns_uploaded_file( $file_name ),
			'The visitor who uploaded the file must be able to delete it.'
		);

		$this->start_fresh_guest_session();

		$this->assertFalse(
			Handler::owns_uploaded_file( $file_name ),
			'A different anonymous visitor must not be able to delete an upload they did not make.'
		);
	}

	/**
	 * Removing a file must drop its ownership record too. Every upload gets a
	 * unique name, so a list that only ever grows would let this public flow
	 * inflate the visitor's serialized session row upload after upload.
	 *
	 * @return void
	 */
	public function test_forgetting_a_file_leaves_other_uploads_owned() {
		$this->start_fresh_guest_session();

		Handler::remember_uploaded_file( 'kept.aaa111.png' );
		Handler::remember_uploaded_file( 'removed.bbb222.png' );

		Handler::forget_uploaded_file( 'removed.bbb222.png' );

		$this->assertFalse(
			Handler::owns_uploaded_file( 'removed.bbb222.png' ),
			'A deleted upload must not stay in the ownership list.'
		);
		$this->assertTrue(
			Handler::owns_uploaded_file( 'kept.aaa111.png' ),
			'Forgetting one upload must not affect the others.'
		);
	}

	/**
	 * Upload and delete are two separate requests, so the ownership record is only
	 * useful if it is persisted against the visitor's session cookie rather than
	 * held in memory. A guest has no WooCommerce session cookie until something
	 * forces one, which is the most likely way this fix could silently stop
	 * legitimate shoppers from removing their own uploads.
	 *
	 * @return void
	 */
	public function test_remembered_upload_survives_into_the_next_request() {
		$file_name = 'persisted-artwork.abc123.png';

		$cookie = $this->capture_session_cookie(
			function () use ( $file_name ) {
				$this->start_fresh_guest_session();
				Handler::remember_uploaded_file( $file_name );
				WC()->session->save_data();
			}
		);

		$this->assertNotEmpty(
			$cookie,
			'Uploading must issue a session cookie, otherwise the record is discarded on shutdown.'
		);

		$this->with_session_cookie(
			$cookie,
			function () use ( $file_name ) {
				$this->assertTrue(
					Handler::owns_uploaded_file( $file_name ),
					'The uploader must still own the file on the follow-up delete request.'
				);
			}
		);
	}

	/**
	 * A shopper filling in several file fields owns every one of their uploads,
	 * and removing one must not revoke the others.
	 *
	 * @return void
	 */
	public function test_visitor_owns_each_of_their_uploads() {
		$this->start_fresh_guest_session();

		Handler::remember_uploaded_file( 'front.aaa111.png' );
		Handler::remember_uploaded_file( 'back.bbb222.png' );
		Handler::remember_uploaded_file( 'notes.ccc333.pdf' );

		$this->assertTrue( Handler::owns_uploaded_file( 'front.aaa111.png' ) );
		$this->assertTrue( Handler::owns_uploaded_file( 'back.bbb222.png' ) );
		$this->assertTrue( Handler::owns_uploaded_file( 'notes.ccc333.pdf' ) );
		$this->assertFalse( Handler::owns_uploaded_file( 'someone-else.ddd444.png' ) );
	}

	/**
	 * Logged-in customers get their session keyed by user ID rather than a guest
	 * hash, so the same ownership rule has to hold for them — including the fact
	 * that a second signed-in customer must not inherit the first one's uploads.
	 *
	 * @return void
	 */
	public function test_signed_in_customer_owns_only_their_own_upload() {
		$file_name = 'members-artwork.eee555.png';

		$first  = $this->factory->user->create( array( 'role' => 'customer' ) );
		$second = $this->factory->user->create( array( 'role' => 'customer' ) );

		wp_set_current_user( $first );
		$this->start_fresh_guest_session();
		Handler::remember_uploaded_file( $file_name );

		$this->assertTrue(
			Handler::owns_uploaded_file( $file_name ),
			'A signed-in customer must be able to remove their own upload.'
		);

		wp_set_current_user( $second );
		$this->start_fresh_guest_session();

		$this->assertFalse(
			Handler::owns_uploaded_file( $file_name ),
			'A different signed-in customer must not inherit that upload.'
		);
	}

	/**
	 * Shoppers routinely upload as a guest and only sign in later at checkout.
	 * WooCommerce migrates the guest session onto the user account at that point,
	 * and the ownership record has to come with it or the shopper loses the
	 * ability to remove a file they uploaded minutes earlier.
	 *
	 * @return void
	 */
	public function test_ownership_survives_signing_in_after_uploading_as_a_guest() {
		$file_name = 'guest-then-login.fff666.png';

		$cookie = $this->capture_session_cookie(
			function () use ( $file_name ) {
				$this->start_fresh_guest_session();
				Handler::remember_uploaded_file( $file_name );
				WC()->session->save_data();
			}
		);

		$this->assertNotEmpty( $cookie );

		$customer = $this->factory->user->create( array( 'role' => 'customer' ) );
		wp_set_current_user( $customer );

		$this->with_session_cookie(
			$cookie,
			function () use ( $file_name, $customer ) {
				// Guards against a vacuous pass: prove WooCommerce really did move the
				// guest session onto the account rather than leaving it untouched.
				$this->assertSame(
					(string) $customer,
					(string) WC()->session->get_customer_id(),
					'Expected the guest session to be migrated onto the signed-in customer.'
				);

				$this->assertTrue(
					Handler::owns_uploaded_file( $file_name ),
					'Signing in at checkout must not orphan an upload made as a guest.'
				);
			}
		);
	}

	/**
	 * Runs $callback with WooCommerce's set-cookie call intercepted, returning the
	 * [name, value] pair it would have sent to the browser. Returning false from
	 * the filter keeps wc_setcookie from touching real headers.
	 *
	 * @param callable $callback Code that should trigger the session cookie.
	 *
	 * @return array
	 */
	private function capture_session_cookie( callable $callback ) {
		$captured = array();

		$capture = static function ( $enabled, $name, $value ) use ( &$captured ) {
			$captured = array( $name, $value );

			return false;
		};

		add_filter( 'woocommerce_set_cookie_enabled', $capture, 10, 3 );

		try {
			$callback();
		} finally {
			remove_filter( 'woocommerce_set_cookie_enabled', $capture, 10 );
		}

		return $captured;
	}

	/**
	 * Rebuilds WC()->session as if a fresh request arrived carrying $cookie, which
	 * is what makes the follow-up delete request find the earlier upload.
	 *
	 * @param array    $cookie   [name, value] pair from capture_session_cookie().
	 * @param callable $callback Assertions to run against the restored session.
	 *
	 * @return void
	 */
	private function with_session_cookie( array $cookie, callable $callback ) {
		$_COOKIE[ $cookie[0] ] = $cookie[1];

		try {
			WC()->session = new WC_Session_Handler();
			WC()->session->init();

			$callback();
		} finally {
			unset( $_COOKIE[ $cookie[0] ] );
		}
	}

	/**
	 * get_field_meta_by_dataname() returns an empty string when a product has no
	 * matching field, and the AJAX upload handler hands that straight to the
	 * preview renderer. Indexing it used to raise a TypeError on PHP 8, turning
	 * an upload with an unknown product_id/data_name into a 500.
	 *
	 * @return void
	 */
	public function test_uploaded_file_preview_tolerates_missing_field_meta() {
		$dir  = Handler::get_dir_path();
		$name = 'preview-' . wp_generate_password( 6, false ) . '.png';
		$path = $dir . $name;

		$this->artifacts[] = $path;

		$gd = imagecreatetruecolor( 8, 8 );
		imagepng( $gd, $path );
		imagedestroy( $gd );

		$html = Handler::uploaded_file_preview( $name, '' );

		$this->assertIsString( $html );
		$this->assertStringContainsString( $name, $html );
	}

	/**
	 * A product can have several file fields, each with its own uploader, so two
	 * uploads can be in flight at once. Each request loads the session once at
	 * the start and writes the whole row back on shutdown, so appending to that
	 * stale snapshot let the later request drop the earlier name.
	 *
	 * Merging against stored state covers the case where one upload finishes
	 * before another records. It does not make the update atomic: uploads that
	 * read at the same instant still overwrite each other, which needs ownership
	 * to stop living in a shared session row.
	 *
	 * @return void
	 */
	public function test_recording_merges_with_names_stored_by_a_parallel_request() {
		$file_a = 'first.aaa111.png';
		$file_b = 'second.bbb222.png';
		$file_c = 'third.ccc333.png';

		$cookie = $this->capture_session_cookie(
			function () use ( $file_a ) {
				$this->start_fresh_guest_session();
				Handler::remember_uploaded_file( $file_a );
				WC()->session->save_data();
			}
		);

		$this->assertNotEmpty( $cookie );

		// Our request keeps the snapshot it loaded, holding only $file_a.
		$mine = WC()->session;

		// A second upload from the same visitor finishes and persists its list.
		$_COOKIE[ $cookie[0] ] = $cookie[1];

		try {
			$parallel = new WC_Session_Handler();
			$parallel->init();
			$parallel->set( 'ppom_uploaded_files', array( $file_a, $file_b ) );
			$parallel->save_data();
		} finally {
			unset( $_COOKIE[ $cookie[0] ] );
		}

		// Now our request records its own upload against that stale snapshot.
		WC()->session = $mine;
		Handler::remember_uploaded_file( $file_c );

		$this->assertTrue( Handler::owns_uploaded_file( $file_c ) );
		$this->assertTrue(
			Handler::owns_uploaded_file( $file_b ),
			'A name persisted by a parallel upload must not be dropped.'
		);
		$this->assertTrue( Handler::owns_uploaded_file( $file_a ) );
	}

	/**
	 * The delete token is what lets overlapping uploads each prove themselves, so
	 * it has to be reproducible for the file it names, useless for any other file,
	 * and not derivable from the name a caller already knows.
	 *
	 * @return void
	 */
	public function test_delete_token_is_reproducible_per_file_and_opaque() {
		$token = Handler::file_delete_token( 'artwork.aaa111.png' );

		$this->assertSame(
			$token,
			Handler::file_delete_token( 'artwork.aaa111.png' ),
			'The uploader must be able to present the same token later.'
		);
		$this->assertNotSame(
			$token,
			Handler::file_delete_token( 'artwork.bbb222.png' ),
			'A token must not carry over to another file.'
		);
		$this->assertStringNotContainsString(
			'artwork',
			$token,
			'Knowing the file name must not be enough to produce the token.'
		);
		$this->assertMatchesRegularExpression( '/^[a-f0-9]{32}$/', $token );
	}

	/**
	 * Upload names carry no directory part, so anything with a slash or a
	 * traversal segment is rejected before it can reach a file operation.
	 *
	 * @return void
	 */
	public function test_is_plain_file_name_rejects_paths_and_traversal() {
		$this->assertTrue( Handler::is_plain_file_name( 'artwork.aaa111.png' ) );

		foreach ( array( '', '..', '../../../wp-config.php', 'sub/dir/file.png', '..\\wp-config.php', '/etc/passwd', '.' ) as $bad ) {
			$this->assertFalse(
				Handler::is_plain_file_name( $bad ),
				sprintf( 'A name resolving outside the upload pool must be rejected: "%s".', $bad )
			);
		}
	}

	/**
	 * Creates a product whose PPOM group holds the given fields.
	 *
	 * @param list<array<string, mixed>> $fields Field definitions.
	 *
	 * @return int Product ID.
	 */
	private function product_with_fields( array $fields ): int {
		$product = $this->create_simple_product();
		$this->insert_ppom_meta( $fields, $product->get_id() );

		return $product->get_id();
	}

	/**
	 * A configured file field keeps only owned, well-formed rows; traversing,
	 * unowned, scalar and org-less rows are dropped.
	 *
	 * @return void
	 */
	public function test_retain_owned_uploads_drops_unusable_rows_of_a_file_field() {
		$product_id = $this->product_with_fields( array( $this->build_file_field( 'design_file' ) ) );

		$this->start_fresh_guest_session();
		WC()->session->set( 'ppom_uploaded_files', array( 'mine.aaa111.png' ) );

		$payload = array(
			'fields' => array(
				'id'          => '3',
				'design_file' => array(
					0 => array( 'org' => 'mine.aaa111.png' ),
					1 => array( 'org' => '../../../wp-config.php' ),
					2 => array( 'org' => 'someone-else.bbb222.png' ),
					3 => array( 'org' => null ),
					4 => array( 'org' => array( 'nested' ) ),
					5 => 'scalar-row',
					6 => array( 'cropped' => 'no-org' ),
				),
			),
		);

		$kept = Handler::retain_owned_uploads( $payload, $product_id );

		$this->assertSame(
			array( 0 => array( 'org' => 'mine.aaa111.png' ) ),
			$kept['fields']['design_file'],
			'Only the visitor\'s own well-formed upload may survive.'
		);
	}

	/**
	 * An owned upload is revalidated against the field it is submitted under, so
	 * a file accepted by a permissive field cannot be moved into a stricter one.
	 *
	 * @return void
	 */
	public function test_retain_owned_uploads_rechecks_extension_per_field() {
		$product_id = $this->product_with_fields(
			array(
				$this->build_file_field( 'design_file' ),
				$this->build_file_field( 'invoice_pdf', 'Invoice', array( 'file_types' => 'pdf' ) ),
			)
		);

		$this->start_fresh_guest_session();
		WC()->session->set( 'ppom_uploaded_files', array( 'mine.aaa111.png' ) );

		$payload = array(
			'fields' => array(
				'design_file' => array( 0 => array( 'org' => 'mine.aaa111.png' ) ),
				'invoice_pdf' => array( 0 => array( 'org' => 'mine.aaa111.png' ) ),
			),
		);

		$kept = Handler::retain_owned_uploads( $payload, $product_id );

		$this->assertCount( 1, $kept['fields']['design_file'] );
		$this->assertSame( array(), $kept['fields']['invoice_pdf'], 'A png must not pass a pdf-only field.' );
	}

	/**
	 * A configured file field posted as a scalar is replaced by an empty row list,
	 * and a cropper keeps its ratio beside its owned image.
	 *
	 * @return void
	 */
	public function test_retain_owned_uploads_normalises_scalar_field_and_keeps_cropper_ratio() {
		$product_id = $this->product_with_fields(
			array(
				$this->build_file_field( 'design_file' ),
				$this->build_cropper_field( 'photo' ),
			)
		);

		$this->start_fresh_guest_session();
		WC()->session->set( 'ppom_uploaded_files', array( 'face.ccc333.jpg' ) );

		$payload = array(
			'fields' => array(
				'design_file' => 'not-a-row-list',
				'photo'       => array(
					'ratio' => '1',
					0       => array( 'org' => 'face.ccc333.jpg' ),
				),
			),
		);

		$kept = Handler::retain_owned_uploads( $payload, $product_id );

		$this->assertSame( array(), $kept['fields']['design_file'] );
		$this->assertSame( $payload['fields']['photo'], $kept['fields']['photo'] );
	}

	/**
	 * Keys that are not configured upload fields keep their values, except that
	 * a file reference the visitor does not own is still dropped.
	 *
	 * @return void
	 */
	public function test_retain_owned_uploads_leaves_non_file_fields_untouched() {
		$product_id = $this->product_with_fields( array( $this->build_text_field( 'full_name' ) ) );

		$this->start_fresh_guest_session();
		WC()->session->set( 'ppom_uploaded_files', array( 'mine.aaa111.png' ) );

		$payload = array(
			'fields' => array(
				'id'                   => '3',
				'full_name'            => 'Ada Lovelace',
				'colours'              => array( 'red', 'blue' ),
				'design_file__clone_1' => array(
					0 => array( 'org' => 'mine.aaa111.png' ),
					1 => array( 'org' => 'someone-else.bbb222.png' ),
				),
			),
		);

		$kept = Handler::retain_owned_uploads( $payload, $product_id );

		$this->assertSame( 'Ada Lovelace', $kept['fields']['full_name'] );
		$this->assertSame( array( 'red', 'blue' ), $kept['fields']['colours'] );
		$this->assertSame(
			array( 0 => array( 'org' => 'mine.aaa111.png' ) ),
			$kept['fields']['design_file__clone_1']
		);
	}
}
