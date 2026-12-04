<?php
/**
 * Notan Academy — Safe Database Transaction & Savepoint Manager
 *
 * Provides depth-tracked MySQL/InnoDB transaction boundaries with SAVEPOINT
 * support for nested service calls and automatic rollback on exceptions or WP_Error.
 *
 * @package NotanAcademy\Database
 * @since   1.1.0
 */

namespace NotanAcademy\Database;

use Throwable;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TransactionManager {

	/**
	 * Active transaction nesting depth.
	 *
	 * @var int
	 */
	private $depth = 0;

	/**
	 * Begin a transaction or create a nested savepoint.
	 *
	 * @return bool
	 */
	public function begin() {
		global $wpdb;

		if ( 0 === $this->depth ) {
			$started = $wpdb->query( 'START TRANSACTION' );
			if ( false === $started ) {
				return false;
			}
			$this->depth = 1;
			return true;
		}

		$savepoint = $this->savepoint_name( $this->depth );
		$created   = $wpdb->query( "SAVEPOINT {$savepoint}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( false === $created ) {
			return false;
		}
		$this->depth++;
		return true;
	}

	/**
	 * Commit the outermost transaction or release the current savepoint.
	 *
	 * @return bool
	 */
	public function commit() {
		global $wpdb;

		if ( $this->depth <= 0 ) {
			return false;
		}

		if ( 1 === $this->depth ) {
			$committed   = $wpdb->query( 'COMMIT' );
			$this->depth = 0;
			return false !== $committed;
		}

		$this->depth--;
		$savepoint = $this->savepoint_name( $this->depth );
		$released  = $wpdb->query( "RELEASE SAVEPOINT {$savepoint}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return false !== $released;
	}

	/**
	 * Roll back the outermost transaction or roll back to the current savepoint.
	 *
	 * @return bool
	 */
	public function rollback() {
		global $wpdb;

		if ( $this->depth <= 0 ) {
			return false;
		}

		if ( 1 === $this->depth ) {
			$rolled      = $wpdb->query( 'ROLLBACK' );
			$this->depth = 0;
			return false !== $rolled;
		}

		$this->depth--;
		$savepoint = $this->savepoint_name( $this->depth );
		$rolled    = $wpdb->query( "ROLLBACK TO SAVEPOINT {$savepoint}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return false !== $rolled;
	}

	/**
	 * Execute a callback inside a transaction, rolling back automatically on Throwable or WP_Error.
	 *
	 * @param callable $callback Operation to execute atomically.
	 * @return mixed Callback return value or WP_Error on failure.
	 */
	public function transactional( callable $callback ) {
		if ( ! $this->begin() ) {
			return new WP_Error( 'db_transaction_begin_failed', __( 'خطا در شروع تراکنش امن دیتابیس.', 'notan-academy' ) );
		}

		try {
			$result = call_user_func( $callback );
			if ( is_wp_error( $result ) ) {
				$this->rollback();
				return $result;
			}

			if ( ! $this->commit() ) {
				$this->rollback();
				return new WP_Error( 'db_transaction_commit_failed', __( 'خطا در ثبت نهایی تراکنش دیتابیس.', 'notan-academy' ) );
			}

			return $result;
		} catch ( Throwable $e ) {
			$this->rollback();
			return new WP_Error( 'db_transaction_exception', $e->getMessage() );
		}
	}

	/**
	 * Alias for `transactional()` for callers invoking `$transactions->run()`.
	 *
	 * @param callable $callback Operation to execute atomically.
	 * @return mixed Callback return value or WP_Error on failure.
	 */
	public function run( callable $callback ) {
		return $this->transactional( $callback );
	}

	/**
	 * Current nesting depth (useful for diagnostics/testing).
	 *
	 * @return int
	 */
	public function get_depth() {
		return $this->depth;
	}

	/**
	 * Generate a strictly alphanumeric savepoint identifier.
	 *
	 * @param int $level Depth level.
	 * @return string
	 */
	private function savepoint_name( $level ) {
		return 'notan_sp_' . absint( $level );
	}
}
