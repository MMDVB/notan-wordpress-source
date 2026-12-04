<?php
/**
 * Notan Academy — Base Database Repository
 *
 * Provides strict prepared-statement CRUD, allowlisted column filtering,
 * pagination, counting, and WP_Error normalization for plugin repositories.
 *
 * @package NotanAcademy\Database
 * @since   1.1.0
 */

namespace NotanAcademy\Database;

use Notan_Academy_Schema;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class BaseRepository {

	/**
	 * Transaction manager instance.
	 *
	 * @var TransactionManager
	 */
	protected $transactions;

	/**
	 * Per-request table existence cache.
	 *
	 * @var array<string, bool>
	 */
	private static $table_exists_cache = array();

	/**
	 * Per-request existing table column cache.
	 *
	 * @var array<string, string[]>
	 */
	private static $table_columns_cache = array();

	/**
	 * Constructor.
	 *
	 * @param TransactionManager|null $transactions Optional transaction manager.
	 */
	public function __construct( $transactions = null ) {
		$this->transactions = ( $transactions instanceof TransactionManager ) ? $transactions : new TransactionManager();
	}

	/**
	 * Table suffix without `{prefix}notan_` (e.g. 'athletes', 'audit_logs').
	 *
	 * @return string
	 */
	abstract protected function get_table_suffix();

	/**
	 * Allowed column => wpdb format map (e.g. array( 'user_id' => '%d', 'action' => '%s' )).
	 *
	 * @return array<string, string>
	 */
	abstract protected function get_column_formats();

	/**
	 * Primary key column name.
	 *
	 * @return string
	 */
	protected function get_primary_key() {
		return 'id';
	}

	/**
	 * Resolve full prefixed table name.
	 *
	 * @return string
	 */
	public function table() {
		return Notan_Academy_Schema::table( $this->get_table_suffix() );
	}

	/**
	 * Check whether the underlying database table exists.
	 *
	 * @param bool $refresh Bypass static cache when true.
	 * @return bool
	 */
	public function table_exists( $refresh = false ) {
		global $wpdb;

		$table_name = $this->table();
		if ( ! $refresh && isset( self::$table_exists_cache[ $table_name ] ) ) {
			return self::$table_exists_cache[ $table_name ];
		}

		$exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) === $table_name );
		self::$table_exists_cache[ $table_name ] = $exists;

		return $exists;
	}

	/**
	 * Inspect existing physical database columns (cached per request).
	 * Returns empty array in lightweight unit-test stubs if `get_col` returns empty,
	 * allowing callers to distinguish mocked environments from live tables.
	 *
	 * @param bool $refresh Bypass cache when true.
	 * @return string[]
	 */
	public function get_existing_columns( $refresh = false ) {
		global $wpdb;

		$table_name = $this->table();
		if ( ! $refresh && isset( self::$table_columns_cache[ $table_name ] ) ) {
			return self::$table_columns_cache[ $table_name ];
		}

		if ( ! $this->table_exists( $refresh ) ) {
			self::$table_columns_cache[ $table_name ] = array();
			return array();
		}

		$cols = $wpdb->get_col( "SHOW COLUMNS FROM {$table_name}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$clean = array();
		if ( is_array( $cols ) ) {
			foreach ( $cols as $col ) {
				$id = $this->sanitize_column_identifier( (string) $col );
				if ( '' !== $id ) {
					$clean[] = $id;
				}
			}
		}

		self::$table_columns_cache[ $table_name ] = $clean;
		return $clean;
	}

	/**
	 * Check whether a specific column exists physically in the database table.
	 *
	 * @param string $column Column name.
	 * @return bool
	 */
	public function has_column( $column ) {
		$cols = $this->get_existing_columns();
		if ( empty( $cols ) ) {
			// In mocked unit tests without SHOW COLUMNS rows, trust declared schema columns only.
			$formats = $this->get_column_formats();
			return isset( $formats[ (string) $column ] );
		}
		return in_array( (string) $column, $cols, true );
	}

	/**
	 * Clear cached table existence and column checks (useful after gated migrations or in tests).
	 *
	 * @return void
	 */
	public static function flush_table_cache() {
		self::$table_exists_cache  = array();
		self::$table_columns_cache = array();
	}

	/**
	 * Find a single row by primary key.
	 *
	 * @param int $id Primary key value.
	 * @return object|null
	 */
	public function find_by_id( $id ) {
		global $wpdb;

		$id = absint( $id );
		if ( $id <= 0 || ! $this->table_exists() ) {
			return null;
		}

		$table = $this->table();
		$pk    = $this->sanitize_column_identifier( $this->get_primary_key() );

		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE {$pk} = %d LIMIT 1", $id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	/**
	 * Find one row matching allowlisted column criteria.
	 *
	 * @param array<string, mixed> $where Column => value criteria.
	 * @return object|null
	 */
	public function find_one_by( array $where ) {
		global $wpdb;

		if ( empty( $where ) || ! $this->table_exists() ) {
			return null;
		}

		$built = $this->build_where_clause( $where );
		if ( '' === $built['sql'] ) {
			return null;
		}

		$table = $this->table();
		$sql   = "SELECT * FROM {$table} WHERE {$built['sql']} LIMIT 1"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( empty( $built['values'] ) ) {
			return $wpdb->get_row( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		return $wpdb->get_row(
			$wpdb->prepare( $sql, $built['values'] ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		);
	}

	/**
	 * Find all rows matching allowlisted column criteria.
	 *
	 * @param array<string, mixed> $where Column => value criteria.
	 * @param int                  $limit Maximum rows to return (1..200).
	 * @return array<int, object>
	 */
	public function find_all_by( array $where, $limit = 100 ) {
		global $wpdb;

		if ( empty( $where ) || ! $this->table_exists() ) {
			return array();
		}

		$built = $this->build_where_clause( $where );
		if ( '' === $built['sql'] ) {
			return array();
		}

		$table = $this->table();
		$limit = max( 1, min( 200, absint( $limit ) ) );
		$sql   = "SELECT * FROM {$table} WHERE {$built['sql']} LIMIT %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows  = $wpdb->get_results(
			$wpdb->prepare( $sql, array_merge( $built['values'], array( $limit ) ) ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count rows matching optional criteria.
	 *
	 * @param array<string, mixed> $where Optional column => value filters.
	 * @return int
	 */
	public function count( array $where = array() ) {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return 0;
		}

		$table = $this->table();
		if ( empty( $where ) ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		$built = $this->build_where_clause( $where );
		if ( '' === $built['sql'] ) {
			return 0;
		}

		$sql = "SELECT COUNT(*) FROM {$table} WHERE {$built['sql']}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( empty( $built['values'] ) ) {
			return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $built['values'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Paginate rows with allowlisted WHERE and ORDER BY columns.
	 *
	 * @param array<string, mixed> $where    Filter criteria.
	 * @param int                  $page     1-based page number.
	 * @param int                  $per_page Rows per page (1..200).
	 * @param string               $order_by Allowlisted column name.
	 * @param string               $order    ASC or DESC.
	 * @return array{items: array<int, object>, total: int, page: int, per_page: int, total_pages: int}
	 */
	public function paginate( array $where = array(), $page = 1, $per_page = 25, $order_by = 'id', $order = 'DESC' ) {
		global $wpdb;

		$page     = max( 1, absint( $page ) );
		$per_page = max( 1, min( 200, absint( $per_page ) ) );

		if ( ! $this->table_exists() ) {
			return array(
				'items'       => array(),
				'total'       => 0,
				'page'        => $page,
				'per_page'    => $per_page,
				'total_pages' => 0,
			);
		}

		$table       = $this->table();
		$formats     = $this->get_column_formats();
		$pk          = $this->get_primary_key();
		$safe_order  = ( isset( $formats[ $order_by ] ) || $order_by === $pk ) ? $this->sanitize_column_identifier( $order_by ) : $this->sanitize_column_identifier( $pk );
		$safe_dir    = ( 'ASC' === strtoupper( (string) $order ) ) ? 'ASC' : 'DESC';
		$offset      = ( $page - 1 ) * $per_page;
		$built       = $this->build_where_clause( $where );
		$where_sql   = '' !== $built['sql'] ? ' WHERE ' . $built['sql'] : '';
		$total       = $this->count( $where );
		$total_pages = $total > 0 ? (int) ceil( $total / $per_page ) : 0;

		$query  = "SELECT * FROM {$table}{$where_sql} ORDER BY {$safe_order} {$safe_dir} LIMIT %d OFFSET %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$params = array_merge( $built['values'], array( $per_page, $offset ) );
		$items  = $wpdb->get_results( $wpdb->prepare( $query, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return array(
			'items'       => is_array( $items ) ? $items : array(),
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => $total_pages,
		);
	}

	/**
	 * Insert an allowlisted row safely.
	 * Automatically omits optional post-migration columns when running on a pre-migration database.
	 *
	 * @param array<string, mixed> $data Column => value map.
	 * @return int|WP_Error Inserted row ID or WP_Error.
	 */
	public function insert( array $data ) {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return new WP_Error( 'table_missing', sprintf( 'جدول %s هنوز در دیتابیس ایجاد نشده است.', $this->table() ) );
		}

		$filtered = $this->filter_columns_and_formats( $data, true );
		if ( empty( $filtered['data'] ) ) {
			return new WP_Error( 'empty_insert_data', __( 'هیچ ستون معتبری برای درج ارسال نشده است.', 'notan-academy' ) );
		}

		$ok = $wpdb->insert( $this->table(), $filtered['data'], $filtered['formats'] );
		if ( false === $ok ) {
			return new WP_Error(
				'db_insert_error',
				'' !== (string) $wpdb->last_error ? (string) $wpdb->last_error : __( 'خطا در درج رکورد در دیتابیس.', 'notan-academy' )
			);
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Update allowlisted columns matching allowlisted WHERE criteria.
	 * Refuses un-scoped updates with an empty WHERE clause.
	 *
	 * @param array<string, mixed> $data  Data to update.
	 * @param array<string, mixed> $where Non-empty WHERE conditions.
	 * @return int|WP_Error Affected row count or WP_Error.
	 */
	public function update( array $data, array $where ) {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return new WP_Error( 'table_missing', sprintf( 'جدول %s هنوز در دیتابیس ایجاد نشده است.', $this->table() ) );
		}

		if ( empty( $where ) ) {
			return new WP_Error( 'unsafe_update_blocked', __( 'به‌روزرسانی بدون شرط WHERE مجاز نیست.', 'notan-academy' ) );
		}

		$filtered_data  = $this->filter_columns_and_formats( $data, true );
		$filtered_where = $this->filter_columns_and_formats( $where, true );

		if ( empty( $filtered_data['data'] ) || empty( $filtered_where['data'] ) ) {
			return new WP_Error( 'invalid_update_params', __( 'داده‌ها یا شرط به‌روزرسانی نامعتبر است.', 'notan-academy' ) );
		}

		$updated = $wpdb->update(
			$this->table(),
			$filtered_data['data'],
			$filtered_where['data'],
			$filtered_data['formats'],
			$filtered_where['formats']
		);

		if ( false === $updated ) {
			return new WP_Error(
				'db_update_error',
				'' !== (string) $wpdb->last_error ? (string) $wpdb->last_error : __( 'خطا در به‌روزرسانی رکورد دیتابیس.', 'notan-academy' )
			);
		}

		return (int) $updated;
	}

	/**
	 * Delete rows strictly requiring non-empty WHERE criteria.
	 *
	 * @param array<string, mixed> $where Non-empty WHERE conditions.
	 * @return int|WP_Error Affected row count or WP_Error.
	 */
	public function delete_where( array $where ) {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return new WP_Error( 'table_missing', sprintf( 'جدول %s هنوز در دیتابیس ایجاد نشده است.', $this->table() ) );
		}

		if ( empty( $where ) ) {
			return new WP_Error( 'unsafe_delete_blocked', __( 'حذف بدون شرط WHERE مسدود شده است.', 'notan-academy' ) );
		}

		$filtered_where = $this->filter_columns_and_formats( $where, true );
		if ( empty( $filtered_where['data'] ) ) {
			return new WP_Error( 'invalid_delete_params', __( 'شرط حذف نامعتبر است.', 'notan-academy' ) );
		}

		$deleted = $wpdb->delete( $this->table(), $filtered_where['data'], $filtered_where['formats'] );
		if ( false === $deleted ) {
			return new WP_Error(
				'db_delete_error',
				'' !== (string) $wpdb->last_error ? (string) $wpdb->last_error : __( 'خطا در حذف رکورد دیتابیس.', 'notan-academy' )
			);
		}

		return (int) $deleted;
	}

	/**
	 * Access transaction manager bound to this repository.
	 *
	 * @return TransactionManager
	 */
	public function transactions() {
		return $this->transactions;
	}

	/**
	 * Filter an input array to allowlisted columns and aligned wpdb format specifiers.
	 * When `$only_physical_if_known` is true and live columns are returned via `SHOW COLUMNS`,
	 * any extended column not yet created in the DB is silently excluded to prevent SQL errors.
	 *
	 * @param array<string, mixed> $input                  Raw column => value map.
	 * @param bool                 $only_physical_if_known Check physical columns if known.
	 * @return array{data: array<string, mixed>, formats: string[]}
	 */
	protected function filter_columns_and_formats( array $input, $only_physical_if_known = false ) {
		$allowed = $this->get_column_formats();
		$pk      = $this->get_primary_key();
		if ( ! isset( $allowed[ $pk ] ) ) {
			$allowed[ $pk ] = '%d';
		}

		$physical = $only_physical_if_known ? $this->get_existing_columns() : array();

		$data    = array();
		$formats = array();

		foreach ( $input as $col => $val ) {
			$col_key = (string) $col;
			if ( ! isset( $allowed[ $col_key ] ) ) {
				continue;
			}
			if ( ! empty( $physical ) && ! in_array( $col_key, $physical, true ) ) {
				continue;
			}
			$data[ $col_key ] = $val;
			$formats[]        = $allowed[ $col_key ];
		}

		return array(
			'data'    => $data,
			'formats' => $formats,
		);
	}

	/**
	 * Build parameterized SQL WHERE clause from allowlisted key => value pairs.
	 *
	 * @param array<string, mixed> $where Criteria.
	 * @return array{sql: string, values: array<int, mixed>}
	 */
	protected function build_where_clause( array $where ) {
		$filtered = $this->filter_columns_and_formats( $where, true );
		if ( empty( $filtered['data'] ) ) {
			return array(
				'sql'    => '',
				'values' => array(),
			);
		}

		$parts  = array();
		$values = array();
		$idx    = 0;

		foreach ( $filtered['data'] as $col => $val ) {
			$safe_col = $this->sanitize_column_identifier( $col );
			$fmt      = $filtered['formats'][ $idx ];
			if ( null === $val ) {
				$parts[] = "{$safe_col} IS NULL";
			} else {
				$parts[]  = "{$safe_col} = {$fmt}";
				$values[] = $val;
			}
			$idx++;
		}

		return array(
			'sql'    => implode( ' AND ', $parts ),
			'values' => $values,
		);
	}

	/**
	 * Sanitize SQL column identifier strictly to `[a-zA-Z0-9_]`.
	 *
	 * @param string $identifier Column name.
	 * @return string
	 */
	protected function sanitize_column_identifier( $identifier ) {
		return (string) preg_replace( '/[^a-zA-Z0-9_]/', '', (string) $identifier );
	}
}
