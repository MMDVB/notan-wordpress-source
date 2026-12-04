<?php
/**
 * Notan Academy — Native Course Session / Syllabus Repository
 *
 * Manages modules and ordered sessions inside `wp_notan_course_sessions`.
 *
 * @package NotanAcademy\Repositories
 * @since   3.0.0
 */

namespace NotanAcademy\Repositories;

use NotanAcademy\Database\BaseRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CourseSessionRepository extends BaseRepository {

	protected function get_table_suffix() {
		return 'course_sessions';
	}

	protected function get_column_formats() {
		return array(
			'course_id'        => '%d',
			'module_title'     => '%s',
			'module_order'     => '%d',
			'session_order'    => '%d',
			'title'            => '%s',
			'description'      => '%s',
			'content_html'     => '%s',
			'delivery_mode'    => '%s',
			'duration_minutes' => '%d',
			'session_date'     => '%s',
			'start_time'       => '%s',
			'end_time'         => '%s',
			'video_url'        => '%s',
			'attachment_id'    => '%d',
			'is_preview'       => '%d',
			'status'           => '%s',
			'created_at'       => '%s',
			'updated_at'       => '%s',
		);
	}

	/**
	 * List ordered sessions for a course.
	 *
	 * @param int  $course_id   Course ID.
	 * @param bool $active_only Filter only active sessions when true.
	 * @return array<int, object>
	 */
	public function list_for_course( $course_id, $active_only = true ) {
		global $wpdb;

		$course_id = absint( $course_id );
		if ( $course_id <= 0 || ! $this->table_exists() ) {
			return array();
		}

		$table = $this->table();
		if ( $active_only ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE course_id = %d AND status = %s ORDER BY module_order ASC, session_order ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$course_id,
					'active'
				)
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE course_id = %d ORDER BY module_order ASC, session_order ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$course_id
				)
			);
		}

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count active sessions belonging to a course.
	 *
	 * @param int $course_id Course ID.
	 * @return int
	 */
	public function count_for_course( $course_id ) {
		$course_id = absint( $course_id );
		if ( $course_id <= 0 || ! $this->table_exists() ) {
			return 0;
		}
		return $this->count(
			array(
				'course_id' => $course_id,
				'status'    => 'active',
			)
		);
	}
}
