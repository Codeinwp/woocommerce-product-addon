<?php
/**
 * Data access for the PPOM field-group table (`nm_personalized`).
 *
 * @package PPOM
 */

namespace PPOM\Data;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Repository centralizes intentional PPOM table queries.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is prefix + constant; placeholders used for values.
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- Dynamic IN() lists are built with validated integer placeholders.
// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

/**
 * Centralizes SQL access to the PPOM field-group table.
 *
 * @since 33.0.19
 */
final class FieldGroupRepository {

	/**
	 * @var array<string, array<string, array<int, \stdClass>>>
	 */
	private $query_cache = array();

	/**
	 * Clears request-local reads after writes through either repository API.
	 *
	 * @param string $table Prefixed field-group table that changed.
	 * @return void
	 */
	public function invalidate_cache( string $table ): void {
		unset( $this->query_cache[ $table ] );
	}

	/**
	 * @param string $sql Prepared SELECT query.
	 * @return array<int, \stdClass>
	 */
	private function read_rows( string $sql ): array {
		global $wpdb;
		$table = $this->table_name();
		if ( ! isset( $this->query_cache[ $table ][ $sql ] ) ) {
			$rows = $wpdb->get_results( $sql );
			if ( ! is_array( $rows ) || '' !== $wpdb->last_error ) {
				return array();
			}
			$this->query_cache[ $table ][ $sql ] = $rows;
		}

		// Settings filters and PPOM_Meta mutate rows; keep the stored data pristine.
		return array_map(
			static function ( \stdClass $row ): \stdClass {
				return clone $row;
			},
			$this->query_cache[ $table ][ $sql ]
		);
	}

	/**
	 * @var self|null
	 */
	private static $instance;

	/**
	 * @return self
	 */
	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * @return string Prefixed table name.
	 */
	public function table_name(): string {
		global $wpdb;

		return $wpdb->prefix . PPOM_TABLE_META;
	}

	/**
	 * Rows that have category or tag columns populated.
	 *
	 * @return array<int, \stdClass>
	 */
	public function find_rows_with_categories_or_tags(): array {
		$ppom_table = $this->table_name();
		$qry        = "SELECT productmeta_id, productmeta_categories, productmeta_tags FROM {$ppom_table} WHERE productmeta_categories != '' OR productmeta_tags != ''";

		return $this->read_rows( $qry );
	}

	/**
	 * Full rows for one or more field-group IDs.
	 *
	 * @param array<int> $productmeta_ids Numeric IDs.
	 * @return array<int, \stdClass>
	 */
	public function get_rows_by_productmeta_ids( array $productmeta_ids ): array {
		$productmeta_ids = array_values(
			array_filter(
				array_map( 'absint', $productmeta_ids )
			)
		);

		$productmeta_ids = array_unique( $productmeta_ids );
		sort( $productmeta_ids, SORT_NUMERIC );

		if ( array() === $productmeta_ids ) {
			return array();
		}

		global $wpdb;
		$table        = $this->table_name();
		$placeholders = implode( ', ', array_fill( 0, count( $productmeta_ids ), '%d' ) );
		$sql          = "SELECT * FROM {$table} WHERE productmeta_id IN ({$placeholders})";
		$prepared     = $wpdb->prepare( $sql, $productmeta_ids );

		return $this->read_rows( $prepared );
	}

	/**
	 * @param int $productmeta_id Field-group ID.
	 * @return string|null JSON `the_meta` column.
	 */
	public function get_the_meta_json_by_productmeta_id( int $productmeta_id ): ?string {
		$row    = $this->get_row_by_productmeta_id( $productmeta_id );
		$fields = $row->the_meta ?? null;

		return is_string( $fields ) && '' !== $fields ? $fields : null;
	}

	/**
	 * @param int $productmeta_id Field-group ID.
	 * @return \stdClass|null Full database row.
	 */
	public function get_row_by_productmeta_id( int $productmeta_id ): ?object {
		if ( $productmeta_id <= 0 ) {
			return null;
		}
		$rows = $this->get_rows_by_productmeta_ids( array( $productmeta_id ) );

		return $rows[0] ?? null;
	}

	/**
	 * @param array<string, mixed> $data         Column => value.
	 * @param array<int, string>   $format       wpdb formats.
	 * @return int Inserted row ID (0 on failure).
	 */
	public function insert_row( array $data, array $format ): int {
		global $wpdb;
		$wpdb->insert( $this->table_name(), $data, $format );
		$this->invalidate_cache( $this->table_name() );

		return (int) $wpdb->insert_id;
	}

	/**
	 * @param array<string, mixed> $data         Column => value.
	 * @param array<string, mixed> $where        WHERE column => value.
	 * @param array<int, string>   $format       Data formats.
	 * @param array<int, string>   $where_format WHERE formats.
	 * @return int|false Rows affected.
	 */
	public function update_row( array $data, array $where, array $format, array $where_format ) {
		global $wpdb;

		$result = $wpdb->update( $this->table_name(), $data, $where, $format, $where_format );
		$this->invalidate_cache( $this->table_name() );

		return $result;
	}

	/**
	 * Category and tag columns for attach UI.
	 *
	 * @param int $ppom_field_id Field-group ID.
	 * @return array{productmeta_categories: string|null, productmeta_tags: string|null}|array{}
	 */
	public function get_categories_tags_columns_by_id( int $ppom_field_id ): array {
		$row = $this->get_row_by_productmeta_id( $ppom_field_id );
		if ( null === $row ) {
			return array();
		}

		return array(
			'productmeta_categories' => isset( $row->productmeta_categories ) ? (string) $row->productmeta_categories : null,
			'productmeta_tags'       => isset( $row->productmeta_tags ) ? (string) $row->productmeta_tags : null,
		);
	}

	/**
	 * Rows that have legacy inline JS or CSS (used to seed ppom_legacy_user option).
	 *
	 * @return array<int, \stdClass>
	 */
	public function find_rows_with_inline_js_or_style(): array {
		global $wpdb;
		$table = $this->table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is prefixed and constant-derived; no user input.
		$res = $wpdb->get_results( "SELECT * FROM `{$table}` WHERE `productmeta_js` != '' OR `productmeta_style` != ''" );

		return is_array( $res ) ? $res : array();
	}

	/**
	 * @param int|string $productmeta_id ID (may be string from request).
	 * @return int|false Rows deleted.
	 */
	public function delete_by_productmeta_id( $productmeta_id ) {
		global $wpdb;
		$tbl_name = $this->table_name();

		$result = $wpdb->query( $wpdb->prepare( "DELETE FROM {$tbl_name} WHERE productmeta_id = %d", $productmeta_id ) );
		$this->invalidate_cache( $tbl_name );

		return $result;
	}

	/**
	 * @param array<int> $productmeta_ids Numeric IDs.
	 * @return int|false Rows deleted.
	 */
	public function delete_by_productmeta_ids( array $productmeta_ids ) {
		$del_ids = array_values(
			array_filter(
				array_map( 'absint', $productmeta_ids )
			)
		);

		if ( array() === $del_ids ) {
			return false;
		}

		global $wpdb;
		$del_ids_ph = implode( ', ', array_fill( 0, count( $del_ids ), '%d' ) );
		$tbl_name   = $this->table_name();

		$result = $wpdb->query( $wpdb->prepare( "DELETE FROM {$tbl_name} WHERE productmeta_id IN ({$del_ids_ph})", $del_ids ) );
		$this->invalidate_cache( $tbl_name );

		return $result;
	}
}
