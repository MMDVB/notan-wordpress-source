<?php
/**
 * Notan Academy — Class Enrollment Repository
 *
 * @package NotanAcademy\Repositories
 * @since   2.0.0
 */

namespace NotanAcademy\Repositories;

use NotanAcademy\Database\BaseRepository;
use Notan_Academy_Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EnrollmentRepository extends BaseRepository {

	protected function get_table_suffix() {
		return 'class_enrollments';
	}

	protected function get_column_formats() {
		return array(
			'class_id'            => '%d',
			'user_id'             => '%d',
			'wc_order_id'         => '%d',
			'tutor_enrollment_id' => '%d',
			'status'              => '%s',
			'progress_percent'    => '%d',
			'sessions_total'      => '%d',
			'sessions_remaining'  => '%d',
			'enrolled_at'         => '%s',
			'expires_at'          => '%s',
		);
	}

	/**
	 * Count active/pending enrollments occupying seats in a class.
	 *
	 * @param int $class_id Class ID.
	 * @return int
	 */
	public function count_occupied_seats( $class_id ) {
		global $wpdb;
		$class_id = absint( $class_id );
		if ( $class_id <= 0 || ! $this->table_exists() ) {
			return 0;
		}
		$table = $this->table();
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE class_id = %d AND status IN ('active', 'pending')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$class_id
			)
		);
	}

	/**
	 * List enrollments for a specific athlete joined with class details.
	 *
	 * @param int $user_id Athlete WP user ID.
	 * @return array<int, object>
	 */
	public function list_for_user( $user_id ) {
		global $wpdb;
		$user_id = absint( $user_id );
		if ( $user_id <= 0 || ! $this->table_exists() ) {
			return array();
		}

		$table     = $this->table();
		$classes_t = Notan_Academy_Schema::table( 'classes' );
		$sport_t   = Notan_Academy_Schema::table( 'sports' );
		$rows      = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT e.*, c.title AS class_title, c.delivery_type, c.schedule_text, c.duration_label, c.coach_user_id, c.sport_id, s.name AS sport_name
				 FROM {$table} e
				 LEFT JOIN {$classes_t} c ON e.class_id = c.id
				 LEFT JOIN {$sport_t} s ON c.sport_id = s.id
				 WHERE e.user_id = %d
				 ORDER BY e.id DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id
			)
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * List enrollments for a specific class joined with WP user info.
	 *
	 * @param int    $class_id Class ID.
	 * @param string $status   Optional status filter.
	 * @return array<int, object>
	 */
	public function list_for_class( $class_id, $status = '' ) {
		global $wpdb;
		$class_id = absint( $class_id );
		if ( $class_id <= 0 || ! $this->table_exists() ) {
			return array();
		}

		$table = $this->table();
		$users = $wpdb->users;
		if ( '' !== $status ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT e.*, u.display_name, u.user_email, u.user_login
					 FROM {$table} e
					 LEFT JOIN {$users} u ON e.user_id = u.ID
					 WHERE e.class_id = %d AND e.status = %s
					 ORDER BY e.id DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$class_id,
					sanitize_key( $status )
				)
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT e.*, u.display_name, u.user_email, u.user_login
					 FROM {$table} e
					 LEFT JOIN {$users} u ON e.user_id = u.ID
					 WHERE e.class_id = %d
					 ORDER BY e.id DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$class_id
				)
			);
		}

		return is_array( $rows ) ? $rows : array();
	}
}
