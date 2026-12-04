<?php
/**
 * Notan Academy — Audit Log Repository
 *
 * Reads audit records cleanly from `wp_notan_audit_logs` or `notan_academy_audit_fallback_logs`.
 *
 * @package NotanAcademy\Repositories
 * @since   2.0.0
 */

namespace NotanAcademy\Repositories;

use NotanAcademy\Database\BaseRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AuditLogRepository extends BaseRepository {

	protected function get_table_suffix() {
		return 'audit_logs';
	}

	protected function get_column_formats() {
		return array(
			'actor_user_id' => '%d',
			'actor_role'    => '%s',
			'action'        => '%s',
			'target_type'   => '%s',
			'target_id'     => '%s',
			'severity'      => '%s',
			'metadata_json' => '%s',
			'ip_address'    => '%s',
			'user_agent'    => '%s',
			'created_at'    => '%s',
		);
	}

	/**
	 * Retrieve recent audit log records safely whether 2.1.0 is applied or not.
	 *
	 * @param int|array<string, mixed> $args Max rows or query args array with `limit`.
	 * @return array<int, object>
	 */
	public function list_recent( $args = 100 ) {
		global $wpdb;

		if ( is_array( $args ) ) {
			$raw_limit = isset( $args['limit'] ) ? $args['limit'] : 100;
		} else {
			$raw_limit = $args;
		}
		$limit = max( 1, min( 200, absint( $raw_limit ) ?: 100 ) );

		if ( ! $this->table_exists() ) {
			return array();
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table()} ORDER BY id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$limit
			)
		);
		return is_array( $rows ) ? $rows : array();
	}
}
