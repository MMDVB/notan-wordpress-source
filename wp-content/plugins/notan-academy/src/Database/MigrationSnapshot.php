<?php
/**
 * Notan Academy — Migration Snapshot Utility
 *
 * Captures lightweight, non-PII structural and row-count snapshots across all
 * academy tables, role distributions, and critical options before and after
 * migrations for auditability and safe verification.
 *
 * @package NotanAcademy\Database
 * @since   1.1.0
 */

namespace NotanAcademy\Database;

use NotanAcademy\Security\RoleManager;
use Notan_Academy_Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MigrationSnapshot {

	const OPTION_SNAPSHOTS = 'notan_academy_migration_snapshots';
	const MAX_SNAPSHOTS    = 10;

	/**
	 * Capture current database tables, counts, roles, and non-secret option state.
	 *
	 * @param string $label   Descriptive snapshot label (e.g. 'pre_theme_migration').
	 * @param bool   $persist Whether to append snapshot to WordPress option ring buffer.
	 * @return array<string, mixed>
	 */
	public static function capture( $label = 'manual', $persist = true ) {
		global $wpdb;

		$tables = Notan_Academy_Schema::inspect_tables();

		// Also inspect additive audit_logs table status read-only without modifying it.
		$audit_table = Notan_Academy_Schema::table( 'audit_logs' );
		$audit_exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $audit_table ) ) === $audit_table );
		$tables['audit_logs'] = array(
			'table'  => $audit_table,
			'group'  => 'additive_2_1_0',
			'exists' => $audit_exists,
			'rows'   => $audit_exists ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$audit_table}" ) : 0, // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		$user_counts = function_exists( 'count_users' ) ? count_users() : array();
		$avail_roles = isset( $user_counts['avail_roles'] ) && is_array( $user_counts['avail_roles'] ) ? $user_counts['avail_roles'] : array();
		$role_counts = array();
		foreach ( RoleManager::get_all_role_slugs() as $slug ) {
			$role_counts[ $slug ] = isset( $avail_roles[ $slug ] ) ? (int) $avail_roles[ $slug ] : 0;
		}

		$snapshot = array(
			'id'                => function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'snap_', true ),
			'label'             => sanitize_key( (string) $label ),
			'captured_at'       => current_time( 'mysql' ),
			'plugin_version'    => defined( 'NOTAN_ACADEMY_VERSION' ) ? NOTAN_ACADEMY_VERSION : '1.1.1',
			'db_version'        => (string) get_option( 'notan_academy_db_version', '2.0.0' ),
			'theme_db_version'  => (string) get_option( 'notan_db_version', '—' ),
			'tables'            => $tables,
			'role_user_counts'  => $role_counts,
			'total_wp_users'    => isset( $user_counts['total_users'] ) ? (int) $user_counts['total_users'] : 0,
		);

		if ( $persist ) {
			$history = self::get_history();
			array_unshift( $history, $snapshot );
			if ( count( $history ) > self::MAX_SNAPSHOTS ) {
				$history = array_slice( $history, 0, self::MAX_SNAPSHOTS );
			}
			update_option( self::OPTION_SNAPSHOTS, $history, false );
		}

		return $snapshot;
	}

	/**
	 * Retrieve stored snapshot ring buffer (newest first).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_history() {
		$history = get_option( self::OPTION_SNAPSHOTS, array() );
		return is_array( $history ) ? $history : array();
	}

	/**
	 * Compute row-count diff between two captured snapshots.
	 *
	 * @param array<string, mixed> $before Earlier snapshot.
	 * @param array<string, mixed> $after  Later snapshot.
	 * @return array<string, array{table: string, before_rows: int, after_rows: int, delta: int}>
	 */
	public static function diff( array $before, array $after ) {
		$before_tables = isset( $before['tables'] ) && is_array( $before['tables'] ) ? $before['tables'] : array();
		$after_tables  = isset( $after['tables'] ) && is_array( $after['tables'] ) ? $after['tables'] : array();
		$keys          = array_unique( array_merge( array_keys( $before_tables ), array_keys( $after_tables ) ) );
		$out           = array();

		foreach ( $keys as $key ) {
			$b_rows = isset( $before_tables[ $key ]['rows'] ) ? (int) $before_tables[ $key ]['rows'] : 0;
			$a_rows = isset( $after_tables[ $key ]['rows'] ) ? (int) $after_tables[ $key ]['rows'] : 0;
			$tname  = isset( $after_tables[ $key ]['table'] )
				? (string) $after_tables[ $key ]['table']
				: ( isset( $before_tables[ $key ]['table'] ) ? (string) $before_tables[ $key ]['table'] : (string) $key );

			$out[ $key ] = array(
				'table'       => $tname,
				'before_rows' => $b_rows,
				'after_rows'  => $a_rows,
				'delta'       => $a_rows - $b_rows,
			);
		}

		return $out;
	}
}
