<?php
/**
 * Notan Academy — Native Course Enrollment & Progress Repository
 *
 * Manages `wp_notan_course_enrollments` with capacity, progress, and ownership queries.
 *
 * @package NotanAcademy\Repositories
 * @since   3.0.0
 */

namespace NotanAcademy\Repositories;

use NotanAcademy\Database\BaseRepository;
use Notan_Academy_Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CourseEnrollmentRepository extends BaseRepository {

	protected function get_table_suffix() {
		return 'course_enrollments';
	}

	protected function get_column_formats() {
		return array(
			'course_id'               => '%d',
			'user_id'                 => '%d',
			'wc_order_id'             => '%d',
			'source'                  => '%s',
			'status'                  => '%s',
			'progress_percent'        => '%d',
			'completed_sessions_json' => '%s',
			'last_session_id'         => '%d',
			'enrolled_at'             => '%s',
			'completed_at'            => '%s',
			'expires_at'              => '%s',
			'updated_at'              => '%s',
		);
	}

	/**
	 * Count active or pending enrollments occupying seats in a course.
	 *
	 * @param int $course_id Course ID.
	 * @return int
	 */
	public function count_occupied_seats( $course_id ) {
		global $wpdb;
		$course_id = absint( $course_id );
		if ( $course_id <= 0 || ! $this->table_exists() ) {
			return 0;
		}

		$table = $this->table();
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE course_id = %d AND status IN ('active', 'pending')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$course_id
			)
		);
	}

	/**
	 * Find enrollment record for a specific course and user.
	 *
	 * @param int $course_id Course ID.
	 * @param int $user_id   WP user ID.
	 * @return object|null
	 */
	public function find_by_course_and_user( $course_id, $user_id ) {
		$course_id = absint( $course_id );
		$user_id   = absint( $user_id );
		if ( $course_id <= 0 || $user_id <= 0 || ! $this->table_exists() ) {
			return null;
		}
		return $this->find_one_by(
			array(
				'course_id' => $course_id,
				'user_id'   => $user_id,
			)
		);
	}

	/**
	 * List course enrollments for a specific athlete joined with course details.
	 *
	 * @param int    $user_id Athlete WP user ID.
	 * @param string $status  Optional status filter.
	 * @return array<int, object>
	 */
	public function list_for_user( $user_id, $status = '' ) {
		global $wpdb;
		$user_id = absint( $user_id );
		if ( $user_id <= 0 || ! $this->table_exists() ) {
			return array();
		}

		$table     = $this->table();
		$courses_t = Notan_Academy_Schema::table( 'courses' );
		$sport_t   = Notan_Academy_Schema::table( 'sports' );
		$users_t   = $wpdb->users;
		$sp_ok     = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sport_t ) ) === $sport_t );
		$sp_sel    = $sp_ok ? 's.name AS sport_name' : "'' AS sport_name";
		$sp_join   = $sp_ok ? "LEFT JOIN {$sport_t} s ON c.sport_id = s.id" : '';

		if ( '' !== $status ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT e.*, c.title AS course_title, c.slug AS course_slug, c.category, c.course_type, c.difficulty, c.schedule_text, c.duration_label, c.coach_user_id, c.sport_id, c.thumbnail_id, c.start_date, c.end_date, u.display_name AS coach_name, {$sp_sel}
					 FROM {$table} e
					 LEFT JOIN {$courses_t} c ON e.course_id = c.id
					 {$sp_join}
					 LEFT JOIN {$users_t} u ON c.coach_user_id = u.ID
					 WHERE e.user_id = %d AND e.status = %s
					 ORDER BY e.id DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$user_id,
					sanitize_key( (string) $status )
				)
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT e.*, c.title AS course_title, c.slug AS course_slug, c.category, c.course_type, c.difficulty, c.schedule_text, c.duration_label, c.coach_user_id, c.sport_id, c.thumbnail_id, c.start_date, c.end_date, u.display_name AS coach_name, {$sp_sel}
					 FROM {$table} e
					 LEFT JOIN {$courses_t} c ON e.course_id = c.id
					 {$sp_join}
					 LEFT JOIN {$users_t} u ON c.coach_user_id = u.ID
					 WHERE e.user_id = %d
					 ORDER BY e.id DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$user_id
				)
			);
		}

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * List enrolled athletes for a native course joined with WP user details.
	 *
	 * @param int    $course_id Course ID.
	 * @param string $status    Optional status filter.
	 * @return array<int, object>
	 */
	public function list_for_course( $course_id, $status = '' ) {
		global $wpdb;
		$course_id = absint( $course_id );
		if ( $course_id <= 0 || ! $this->table_exists() ) {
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
					 WHERE e.course_id = %d AND e.status = %s
					 ORDER BY e.id DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$course_id,
					sanitize_key( (string) $status )
				)
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT e.*, u.display_name, u.user_email, u.user_login
					 FROM {$table} e
					 LEFT JOIN {$users} u ON e.user_id = u.ID
					 WHERE e.course_id = %d
					 ORDER BY e.id DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$course_id
				)
			);
		}

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Check whether an athlete is actively enrolled in at least one course led by a given coach.
	 *
	 * @param int $athlete_user_id Athlete WP user ID.
	 * @param int $coach_user_id   Coach WP user ID.
	 * @return bool
	 */
	public function is_athlete_under_coach( $athlete_user_id, $coach_user_id ) {
		global $wpdb;
		$athlete_user_id = absint( $athlete_user_id );
		$coach_user_id   = absint( $coach_user_id );
		if ( $athlete_user_id <= 0 || $coach_user_id <= 0 || ! $this->table_exists() ) {
			return false;
		}

		$table     = $this->table();
		$courses_t = Notan_Academy_Schema::table( 'courses' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $courses_t ) ) !== $courses_t ) {
			return false;
		}

		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT e.id
				 FROM {$table} e
				 INNER JOIN {$courses_t} c ON e.course_id = c.id
				 WHERE e.user_id = %d AND c.coach_user_id = %d AND e.status IN ('active','pending','completed')
				 LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$athlete_user_id,
				$coach_user_id
			)
		);

		return absint( $found ) > 0;
	}
}
