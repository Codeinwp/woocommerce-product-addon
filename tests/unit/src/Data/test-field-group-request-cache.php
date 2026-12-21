<?php
/**
 * Request-local field-group reads through cart and repository entry points.
 *
 * @package PPOM
 */

require_once dirname( __DIR__, 2 ) . '/class-ppom-test-case.php';

use PPOM\Data\FieldGroupRepository;

class Test_Field_Group_Request_Cache extends PPOM_Test_Case {
	private $selects = 0;

	public function setUp(): void {
		parent::setUp();
		add_filter( 'query', array( $this, 'count_group_selects' ) );
	}

	public function tearDown(): void {
		remove_filter( 'query', array( $this, 'count_group_selects' ) );
		parent::tearDown();
	}

	public function count_group_selects( $query ) {
		if ( 0 === stripos( ltrim( $query ), 'SELECT' ) && false !== strpos( $query, PPOM_TABLE_META ) ) {
			++$this->selects;
		}
		return $query;
	}

	public function cart_configurations() {
		return array( 'single' => array( 1, false ), 'six groups' => array( 6, false ), 'explicit groups' => array( 6, true ) );
	}

	/** @dataProvider cart_configurations */
	public function test_cart_metadata_reuses_reads_but_runs_settings_filters( $count, $explicit ) {
		$product = $this->create_simple_product();
		$ids     = array();
		$values  = array();
		for ( $i = 0; $i < $count; ++$i ) {
			$name            = 'engraving_' . $i;
			$ids[]           = $this->insert_ppom_meta( array( $this->build_text_field( $name, $name ) ) );
			$values[ $name ] = 'Text ' . $i;
		}
		update_post_meta( $product->get_id(), PPOM_PRODUCT_META_KEY, 1 === $count ? $ids[0] : $ids );
		$item = array( 'product_id' => $product->get_id(), 'data' => $product, 'ppom' => array( 'fields' => $values ) );
		$filter_calls = 0;
		$settings = static function ( $row ) use ( &$filter_calls ) {
			++$filter_calls;
			return $row;
		};
		$cart_ids = static function () use ( $ids, $explicit ) {
			return $explicit ? implode( ',', $ids ) : null;
		};
		add_filter( 'ppom_meta_settings', $settings );
		add_filter( 'ppom_meta_ids_in_cart', $cart_ids );
		try {
			$first = apply_filters( 'woocommerce_get_item_data', array(), $item );
			$this->assertCount( $count, $first );
			$reads = $this->selects;
			$calls = $filter_calls;
			$this->assertSame( $first, apply_filters( 'woocommerce_get_item_data', array(), $item ) );
			$this->assertGreaterThan( $calls, $filter_calls );
			$this->assertSame( $reads, $this->selects, 'Repeated cart formatting must not reload unchanged groups.' );
		} finally {
			remove_filter( 'ppom_meta_settings', $settings );
			remove_filter( 'ppom_meta_ids_in_cart', $cart_ids );
		}
	}

	public function read_methods() {
		return array( 'summary' => array( 'summary' ), 'batch' => array( 'batch' ), 'single' => array( 'single' ), 'json' => array( 'json' ) );
	}

	private function read_group( $method, $id ) {
		$repo = FieldGroupRepository::instance();
		switch ( $method ) {
			case 'summary':
				return $repo->find_rows_with_categories_or_tags();
			case 'batch':
				return $repo->get_rows_by_productmeta_ids( array( $id ) );
			case 'single':
				return $repo->get_row_by_productmeta_id( $id );
			default:
				return $repo->get_the_meta_json_by_productmeta_id( $id );
		}
	}

	/** @dataProvider read_methods */
	public function test_repeated_reads_return_independent_rows( $method ) {
		$id = $this->insert_ppom_meta( array( $this->build_text_field( 'text' ) ), 0, array( 'productmeta_categories' => '12' ) );
		$first = $this->read_group( $method, $id );
		$expected = unserialize( serialize( $first ) );
		if ( is_array( $first ) ) {
			$first[0]->productmeta_categories = 'changed';
		} elseif ( is_object( $first ) ) {
			$first->the_meta = 'changed';
		}
		$reads = $this->selects;
		$this->assertEquals( $expected, $this->read_group( $method, $id ) );
		$this->assertSame( $reads, $this->selects );
	}

	public function test_equivalent_id_sets_and_missing_rows_are_cached() {
		$a = $this->insert_ppom_meta( array() );
		$b = $this->insert_ppom_meta( array() );
		$repo = FieldGroupRepository::instance();
		$expected = $repo->get_rows_by_productmeta_ids( array( $a, $b ) );
		$reads = $this->selects;
		$this->assertEquals( $expected, $repo->get_rows_by_productmeta_ids( array( (string) $b, $a, $a, 0 ) ) );
		$this->assertSame( $reads, $this->selects );
		$missing = max( $a, $b ) + 100000;
		foreach ( array( 'batch', 'single', 'json' ) as $method ) {
			$this->assertEmpty( $this->read_group( $method, $missing ) );
			$reads = $this->selects;
			$this->assertEmpty( $this->read_group( $method, $missing ) );
			$this->assertSame( $reads, $this->selects );
		}
	}

	/** @dataProvider read_methods */
	public function test_failed_reads_retry_and_then_reuse_recovered_results( $method ) {
		global $wpdb;
		$id = $this->insert_ppom_meta( array( $this->build_text_field( 'text' ) ), 0, array( 'productmeta_categories' => '12' ) );
		$table = FieldGroupRepository::instance()->table_name();
		$fail = static function ( $query ) use ( $table ) {
			return str_replace( $table, $table . '_unavailable', $query );
		};
		add_filter( 'query', $fail );
		$suppress = $wpdb->suppress_errors( true );
		try {
			$this->assertEmpty( $this->read_group( $method, $id ) );
		} finally {
			remove_filter( 'query', $fail );
			$wpdb->suppress_errors( $suppress );
		}
		$recovered = $this->read_group( $method, $id );
		$this->assertNotEmpty( $recovered );
		$reads = $this->selects;
		$this->assertEquals( $recovered, $this->read_group( $method, $id ) );
		$this->assertSame( $reads, $this->selects );
	}

	public function test_both_write_apis_invalidate_cached_configuration() {
		$id = $this->insert_ppom_meta( array(), 0, array( 'productmeta_categories' => '12' ) );
		$repo = FieldGroupRepository::instance();
		$admin = ppom_meta_repository();
		$assert_fresh = function ( $name ) use ( $repo, $id ) {
			$this->assertSame( $name, $repo->get_row_by_productmeta_id( $id )->productmeta_name );
			$reads = $this->selects;
			$this->assertSame( $name, $repo->get_row_by_productmeta_id( $id )->productmeta_name );
			$this->assertSame( $reads, $this->selects );
		};
		$row = $repo->get_row_by_productmeta_id( $id );
		$assert_fresh( $row->productmeta_name );
		$repo->update_row( array( 'productmeta_name' => 'Direct' ), array( 'productmeta_id' => $id ), array( '%s' ), array( '%d' ) );
		$assert_fresh( 'Direct' );
		$admin->update_group( $id, array( 'productmeta_name' => 'Admin' ), array( '%s' ), array( 'productmeta_id' => $id ), array( '%d' ) );
		$assert_fresh( 'Admin' );
		foreach ( array( true, false ) as $disabled ) {
			$admin->set_disabled( $id, $disabled );
			$this->assertSame( $disabled ? 'on' : '', $repo->get_row_by_productmeta_id( $id )->productmeta_disabled );
		}
		$repo->find_rows_with_categories_or_tags();
		$admin->save_categories_and_tags( $id, array( '34' ), '56' );
		$rows = array_column( $repo->find_rows_with_categories_or_tags(), null, 'productmeta_id' );
		$this->assertSame( '34', $rows[ $id ]->productmeta_categories );
		$admin->update_the_meta_only( $id, '[{"type":"text"}]' );
		$this->assertSame( '[{"type":"text"}]', $repo->get_the_meta_json_by_productmeta_id( $id ) );
		$clone = $admin->clone_group_from( $id );
		$this->assertGreaterThan( 0, $clone );
		$this->assertNotNull( $repo->get_row_by_productmeta_id( $clone ) );
		$admin->delete_by_id( $clone );
		$this->assertNull( $repo->get_row_by_productmeta_id( $clone ) );
		$summary_count = count( $repo->find_rows_with_categories_or_tags() );
		$data = (array) $repo->get_row_by_productmeta_id( $id );
		unset( $data['productmeta_id'] );
		$new_id = $repo->insert_row( $data, array_fill( 0, count( $data ), '%s' ) );
		$this->assertGreaterThan( 0, $new_id );
		$this->assertCount( $summary_count + 1, $repo->find_rows_with_categories_or_tags() );
		$this->assertNotNull( $repo->get_row_by_productmeta_id( $new_id ) );
		$repo->delete_by_productmeta_id( $new_id );
		$this->assertNull( $repo->get_row_by_productmeta_id( $new_id ) );
		$this->assertCount( $summary_count, $repo->find_rows_with_categories_or_tags() );
		$new_id = $admin->insert_group( $data, array_fill( 0, count( $data ), '%s' ) );
		$this->assertCount( $summary_count + 1, $repo->find_rows_with_categories_or_tags() );
		$this->assertNotNull( $repo->get_row_by_productmeta_id( $new_id ) );
		$admin->set_disabled_for_ids( array( $new_id ), true );
		$this->assertSame( 'on', $repo->get_row_by_productmeta_id( $new_id )->productmeta_disabled );
		$admin->delete_by_ids( array( $new_id ) );
		$this->assertNull( $repo->get_row_by_productmeta_id( $new_id ) );
		$repo->delete_by_productmeta_ids( array( $id ) );
		$this->assertNull( $repo->get_row_by_productmeta_id( $id ) );
	}

	public function test_table_switches_isolate_rows_and_cache_empty_summaries() {
		global $wpdb;
		$id = $this->insert_ppom_meta( array(), 0, array( 'productmeta_categories' => '12' ) );
		$repo = FieldGroupRepository::instance();
		$original = $repo->get_row_by_productmeta_id( $id );
		$repo->find_rows_with_categories_or_tags();
		$reads = $this->selects;
		$this->assertEquals( $original, $repo->get_row_by_productmeta_id( $id ) );
		$this->assertSame( $reads, $this->selects );

		$prefix = $wpdb->prefix;
		$other_prefix = $prefix . 'cache_test_';
		$table = $other_prefix . PPOM_TABLE_META;
		$wpdb->query( $wpdb->prepare( 'CREATE TEMPORARY TABLE %i LIKE %i', $table, $repo->table_name() ) );
		try {
			$wpdb->prefix = $other_prefix;
			$this->assertSame( array(), $repo->find_rows_with_categories_or_tags() );
			$this->assertNull( $repo->get_row_by_productmeta_id( $id ) );
			$reads = $this->selects;
			$this->assertSame( array(), $repo->find_rows_with_categories_or_tags() );
			$this->assertNull( $repo->get_row_by_productmeta_id( $id ) );
			$this->assertSame( $reads, $this->selects );
			$data = (array) $original;
			$data['productmeta_name'] = 'Other site';
			$repo->insert_row( $data, array_fill( 0, count( $data ), '%s' ) );
			$this->assertSame( 'Other site', $repo->get_row_by_productmeta_id( $id )->productmeta_name );
			$this->assertCount( 1, $repo->find_rows_with_categories_or_tags() );
			$wpdb->prefix = $prefix;
			$reads = $this->selects;
			$this->assertEquals( $original, $repo->get_row_by_productmeta_id( $id ) );
			$this->assertSame( $reads, $this->selects );
		} finally {
			$wpdb->prefix = $prefix;
			$wpdb->query( $wpdb->prepare( 'DROP TEMPORARY TABLE %i', $table ) );
		}
	}


	public function test_field_group_editor_reads_its_row_once() {
		// PHPUnit loads Composer before ABSPATH exists, so load the real SDK helpers now.
		if ( ! function_exists( 'tsdk_utmify' ) ) {
			require PPOM_PATH . '/vendor/codeinwp/themeisle-sdk/load.php';
		}
		$category = self::factory()->term->create_and_get( array( 'taxonomy' => 'product_cat', 'name' => 'Engraving' ) );
		$tag = self::factory()->term->create_and_get( array( 'taxonomy' => 'product_tag', 'name' => 'Personalized' ) );
		$id = $this->insert_ppom_meta(
			array( $this->build_text_field( 'engraving', 'Engraving' ) ),
			0,
			array( 'productmeta_categories' => $category->slug, 'productmeta_tags' => serialize( array( $tag->slug ) ) )
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$screen = get_current_screen();
		set_current_screen( 'woocommerce_page_ppom' );
		$_GET = array( 'page' => 'ppom', 'do_meta' => 'edit', 'productmeta_id' => (string) $id );
		$_REQUEST = $_GET;
		$row_reads = 0;
		$table = FieldGroupRepository::instance()->table_name();
		$count = static function ( $query ) use ( &$row_reads, $table ) {
			if ( 0 === stripos( ltrim( $query ), 'SELECT' ) && false !== strpos( $query, $table ) && preg_match( '/WHERE\s+productmeta_id\s*(?:=|IN\b)/i', $query ) ) {
				++$row_reads;
			}
			return $query;
		};
		add_filter( 'query', $count );
		ob_start();
		try {
			ppom_load_template( 'admin/ppom-fields.php' );
			$html = ob_get_contents();
		} finally {
			ob_end_clean();
			remove_filter( 'query', $count );
			$GLOBALS['current_screen'] = $screen;
		}
		$this->assertStringContainsString( 'ppom-admin-fields-wrapper', $html );
		$this->assertStringContainsString( 'attach-to-categories', $html );
		$this->assertStringContainsString( $category->name, $html );
		$this->assertStringContainsString( $tag->name, $html );
		$this->assertSame( 1, $row_reads, 'The editor and its attachment controls must share the full-row read.' );
	}

	public function attachment_readers() {
		return array( 'repository' => array( 'repository' ), 'legacy' => array( 'legacy' ) );
	}

	/** @dataProvider attachment_readers */
	public function test_attachment_readers_project_cached_rows_without_extra_queries( $reader ) {
		$repo = FieldGroupRepository::instance();
		foreach ( array( 'category,other', '', null ) as $category ) {
			$id = $this->insert_ppom_meta( array(), 0, array( 'productmeta_categories' => $category, 'productmeta_tags' => $category ) );
			$repo->get_row_by_productmeta_id( $id );
			$reads = $this->selects;
			$columns = 'repository' === $reader
				? ppom_meta_repository()->get_categories_and_tags_columns( $id )
				: $repo->get_categories_tags_columns_by_id( $id );
			$this->assertSame( array( 'productmeta_categories' => $category, 'productmeta_tags' => $category ), $columns );
			$this->assertSame( $reads, $this->selects );
		}
		$missing = $id + 100000;
		$repo->get_row_by_productmeta_id( $missing );
		$reads = $this->selects;
		$columns = 'repository' === $reader
			? ppom_meta_repository()->get_categories_and_tags_columns( $missing )
			: $repo->get_categories_tags_columns_by_id( $missing );
		$this->assertSame( array(), $columns );
		$this->assertSame( $reads, $this->selects );
	}

}
