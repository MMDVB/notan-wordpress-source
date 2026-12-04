<?php
/**
 * Notan Academy — Attendance Repository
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

class AttendanceRepository extends BaseRepository {

	protected function get_table_suffix() {
		return 'attendance';
	}

	protected function get_column_formats() {
		return array(
			'class_id'          => '%d',
			'course_id'         => '%d',
			'course_session_id' => '%d',
			'enrollment_id'     => '%d',
			'assignment_id'     => '%d',
			'athlete_user_id'   => '%d',
			'coach_user_id'     => '%d',
			'session_date'      => '%s',
			'status'            => '%s',
			'notes'             => '%s',
			'recorded_at'       => '%s',
		);
	}

	/**
	 * Check whether attendance already exists for athlete + target (class, assignment, or course/session) + session_date.
	 *
	 * @param int    $athlete_user_id   Athlete WP user ID.
	 * @param string $session_date      YYYY-MM-DD date.
	 * @param int    $class_id          Class ID (optional).
	 * @param int    $assignment_id     Assignment ID (optional).
	 * @param int    $course_id         Native course ID (optional).
	 * @param int    $course_session_id Native course session ID (optional).
	 * @return object|null
	 */
	public function find_duplicate_record( $athlete_user_id, $session_date, $class_id = 0, $assignment_id = 0, $course_id = 0, $course_session_id = 0 ) {
		global $wpdb;
		if ( ! $this->table_exists() ) {
			return null;
		}

		$table = $this->table();
		if ( $this->has_column( 'course_id' ) && $this->has_column( 'course_session_id' ) ) {
			return $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$table}
					 WHERE athlete_user_id = %d
					   AND session_date = %s
					   AND class_id = %d
					   AND assignment_id = %d
					   AND course_id = %d
					   AND course_session_id = %d
					 LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					absint( $athlete_user_id ),
					sanitize_text_field( (string) $session_date ),
					absint( $class_id ),
					absint( $assignment_id ),
					absint( $course_id ),
					absint( $course_session_id )
				)
			);
		}

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table}
				 WHERE athlete_user_id = %d
				   AND session_date = %s
				   AND class_id = %d
				   AND assignment_id = %d
				 LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				absint( $athlete_user_id ),
				sanitize_text_field( (string) $session_date ),
				absint( $class_id ),
				absint( $assignment_id )
			)
		);
	}

	/**
	 * Query attendance history with filters.
	 *
	 * @param array<string, mixed> $args Filters: athlete_user_id, coach_user_id, class_id, course_id, course_session_id, assignment_id, from_date, to_date, limit.
	 * @return array<int, object>
	 */
	public function list_records( array $args = array() ) {
		global $wpdb;
		if ( ! $this->table_exists() ) {
			return array();
		}

		$table     = $this->table();
		$users     = $wpdb->users;
		$classes_t = Notan_Academy_Schema::table( 'classes' );
		$courses_t = Notan_Academy_Schema::table( 'courses' );
		$has_course_col = $this->has_column( 'course_id' )
			&& ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $courses_t ) ) === $courses_t );

		$where     = array( '1 = 1' );
		$params    = array();

		if ( ! empty( $args['athlete_user_id'] ) ) {
			$where[]  = 'att.athlete_user_id = %d';
			$params[] = absint( $args['athlete_user_id'] );
		}
		if ( ! empty( $args['coach_user_id'] ) ) {
			$where[]  = 'att.coach_user_id = %d';
			$params[] = absint( $args['coach_user_id'] );
		}
		if ( ! empty( $args['class_id'] ) ) {
			$where[]  = 'att.class_id = %d';
			$params[] = absint( $args['class_id'] );
		}
		if ( ! empty( $args['course_id'] ) && $this->has_column( 'course_id' ) ) {
			$where[]  = 'att.course_id = %d';
			$params[] = absint( $args['course_id'] );
		}
		if ( ! empty( $args['course_session_id'] ) && $this->has_column( 'course_session_id' ) ) {
			$where[]  = 'att.course_session_id = %d';
			$params[] = absint( $args['course_session_id'] );
		}
		if ( ! empty( $args['assignment_id'] ) ) {
			$where[]  = 'att.assignment_id = %d';
			$params[] = absint( $args['assignment_id'] );
		}
		if ( ! empty( $args['from_date'] ) ) {
			$where[]  = 'att.session_date >= %s';
			$params[] = sanitize_text_field( (string) $args['from_date'] );
		}
		if ( ! empty( $args['to_date'] ) ) {
			$where[]  = 'att.session_date <= %s';
			$params[] = sanitize_text_field( (string) $args['to_date'] );
		}

		$course_select = $has_course_col ? 'co.title AS course_title' : "'' AS course_title";
		$course_join   = $has_course_col ? "LEFT JOIN {$courses_t} co ON att.course_id = co.id" : '';

		$limit    = max( 1, min( 500, absint( isset( $args['limit'] ) ? $args['limit'] : 100 ) ) );
		$sql      = "SELECT att.*, u.display_name AS athlete_name, c.title AS class_title, {$course_select}
			FROM {$table} att
			LEFT JOIN {$users} u ON att.athlete_user_id = u.ID
			LEFT JOIN {$classes_t} c ON att.class_id = c.id
			{$course_join}
			WHERE " . implode( ' AND ', $where ) . '
			ORDER BY att.session_date DESC, att.id DESC
			LIMIT %d'; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$params[] = $limit;

		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return is_array( $rows ) ? $rows : array();
	}
}
