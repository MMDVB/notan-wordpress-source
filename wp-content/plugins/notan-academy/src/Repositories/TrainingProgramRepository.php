<?php
/**
 * Notan Academy — Training Program & Assignment Repository
 *
 * Manages `training_plans`, `plan_months`, `plan_weeks`, `plan_sessions`,
 * `athlete_assignments`, `session_progress`, `weekly_reports`, and `exercise_logs`
 * with full preservation of legacy theme structures.
 *
 * @package NotanAcademy\Repositories
 * @since   2.0.0
 */

namespace NotanAcademy\Repositories;

use NotanAcademy\Database\BaseRepository;
use Notan_Academy_Schema;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TrainingProgramRepository extends BaseRepository {

	protected function get_table_suffix() {
		return 'training_plans';
	}

	protected function get_column_formats() {
		return array(
			'sport_id'               => '%d',
			'title'                  => '%s',
			'training_type'          => '%s',
			'coach_id'               => '%d',
			'coach_name'             => '%s',
			'duration_label'         => '%s',
			'description'            => '%s',
			'total_sessions'         => '%d',
			'status'                 => '%s',
			'discipline_code'        => '%s',
			'source_tutor_course_id' => '%d',
			'coach_user_id'          => '%d',
			'is_template'            => '%d',
			'level_label'            => '%s',
			'updated_at'             => '%s',
			'created_at'             => '%s',
		);
	}

	/**
	 * List training plans joined with sports name.
	 *
	 * @param array<string, mixed> $args Filters: sport_id, training_type, coach_user_id, search, only_templates.
	 * @return array<int, object>
	 */
	public function list_plans( array $args = array() ) {
		global $wpdb;
		if ( ! $this->table_exists() ) {
			return array();
		}

		$table   = $this->table();
		$sport_t = Notan_Academy_Schema::table( 'sports' );
		$where   = array( '1 = 1' );
		$params  = array();

		if ( ! empty( $args['sport_id'] ) ) {
			$where[]  = 'p.sport_id = %d';
			$params[] = absint( $args['sport_id'] );
		}
		if ( ! empty( $args['training_type'] ) ) {
			$where[]  = 'p.training_type = %s';
			$params[] = sanitize_key( (string) $args['training_type'] );
		}
		if ( ! empty( $args['coach_user_id'] ) && $this->has_column( 'coach_user_id' ) ) {
			$where[]  = 'p.coach_user_id = %d';
			$params[] = absint( $args['coach_user_id'] );
		}
		if ( ! empty( $args['only_templates'] ) && $this->has_column( 'is_template' ) ) {
			$where[] = 'p.is_template = 1';
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( sanitize_text_field( (string) $args['search'] ) ) . '%';
			$where[]  = '(p.title LIKE %s OR p.description LIKE %s OR p.coach_name LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$sql = "SELECT p.*, s.name AS sport_name
			FROM {$table} p
			LEFT JOIN {$sport_t} s ON p.sport_id = s.id
			WHERE " . implode( ' AND ', $where ) . '
			ORDER BY p.id DESC'; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$rows = empty( $params )
			? $wpdb->get_results( $sql ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			: $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Fetch complete hierarchy (Months -> Weeks -> Sessions -> Exercises + optional Progress/Reports).
	 *
	 * @param int $plan_id       Plan ID.
	 * @param int $assignment_id Optional assignment ID to overlay completion progress.
	 * @param int $user_id       Optional athlete user ID for progress/reports.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_plan_hierarchy( $plan_id, $assignment_id = 0, $user_id = 0 ) {
		global $wpdb;
		$plan_id       = absint( $plan_id );
		$assignment_id = absint( $assignment_id );
		$user_id       = absint( $user_id );

		if ( $plan_id <= 0 ) {
			return array();
		}

		$months_t   = Notan_Academy_Schema::table( 'plan_months' );
		$weeks_t    = Notan_Academy_Schema::table( 'plan_weeks' );
		$sessions_t = Notan_Academy_Schema::table( 'plan_sessions' );
		$prog_t     = Notan_Academy_Schema::table( 'session_progress' );
		$rep_t      = Notan_Academy_Schema::table( 'weekly_reports' );

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $months_t ) ) !== $months_t ) {
			return array();
		}

		$months = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$months_t} WHERE plan_id = %d ORDER BY sort_order ASC, month_number ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$plan_id
			)
		);
		if ( ! is_array( $months ) || empty( $months ) ) {
			return array();
		}

		$progress_map = array();
		if ( $assignment_id > 0 && $user_id > 0 && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $prog_t ) ) === $prog_t ) {
			$prog_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT session_id, status, completed_at, logged_metrics_json FROM {$prog_t} WHERE assignment_id = %d AND user_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$assignment_id,
					$user_id
				)
			);
			if ( is_array( $prog_rows ) ) {
				foreach ( $prog_rows as $pr ) {
					$progress_map[ (int) $pr->session_id ] = array(
						'status'       => (string) $pr->status,
						'completed_at' => $pr->completed_at,
						'metrics'      => $pr->logged_metrics_json ? json_decode( (string) $pr->logged_metrics_json, true ) : array(),
					);
				}
			}
		}

		$report_week_map = array();
		if ( $assignment_id > 0 && $user_id > 0 && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $rep_t ) ) === $rep_t ) {
			$rep_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, week_id, created_at FROM {$rep_t} WHERE assignment_id = %d AND user_id = %d ORDER BY id DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$assignment_id,
					$user_id
				)
			);
			if ( is_array( $rep_rows ) ) {
				foreach ( $rep_rows as $rr ) {
					$report_week_map[ (int) $rr->week_id ] = true;
				}
			}
		}

		$out = array();
		foreach ( $months as $m ) {
			$weeks = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$weeks_t} WHERE month_id = %d ORDER BY sort_order ASC, week_number ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					(int) $m->id
				)
			);
			$weeks_arr = array();
			if ( is_array( $weeks ) ) {
				foreach ( $weeks as $w ) {
					$sessions = $wpdb->get_results(
						$wpdb->prepare(
							"SELECT * FROM {$sessions_t} WHERE week_id = %d ORDER BY sort_order ASC, day_number ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
							(int) $w->id
						)
					);
					$sess_arr = array();
					$done_cnt = 0;
					if ( is_array( $sessions ) ) {
						foreach ( $sessions as $s ) {
							$ex = array();
							if ( ! empty( $s->exercises_json ) ) {
								$decoded = json_decode( (string) $s->exercises_json, true );
								if ( is_array( $decoded ) ) {
									$ex = $decoded;
								}
							}
							$p_info   = isset( $progress_map[ (int) $s->id ] ) ? $progress_map[ (int) $s->id ] : null;
							$s_status = $p_info ? (string) $p_info['status'] : 'upcoming';
							if ( 'completed' === $s_status ) {
								$done_cnt++;
							}
							$sess_arr[] = array(
								'id'               => (int) $s->id,
								'week_id'          => (int) $s->week_id,
								'day_number'       => (int) $s->day_number,
								'day_label'        => (string) $s->day_label,
								'title'            => (string) $s->title,
								'training_type'    => (string) $s->training_type,
								'duration_minutes' => (int) $s->duration_minutes,
								'description'      => (string) $s->description,
								'notes'            => (string) $s->notes,
								'exercises'        => $ex,
								'video_url'        => (string) $s->video_url,
								'audio_url'        => (string) $s->audio_url,
								'image_url'        => (string) $s->image_url,
								'discipline_code'  => isset( $s->discipline_code ) ? (string) $s->discipline_code : 'general',
								'status'           => $s_status,
								'completed_at'     => $p_info ? $p_info['completed_at'] : null,
							);
						}
					}

					$weeks_arr[] = array(
						'id'              => (int) $w->id,
						'month_id'        => (int) $w->month_id,
						'week_number'     => (int) $w->week_number,
						'title'           => (string) $w->title,
						'focus'           => (string) $w->focus,
						'sessions'        => $sess_arr,
						'completed_count' => $done_cnt,
						'total_count'     => count( $sess_arr ),
						'has_report'      => ! empty( $report_week_map[ (int) $w->id ] ),
					);
				}
			}

			$out[] = array(
				'id'           => (int) $m->id,
				'plan_id'      => (int) $m->plan_id,
				'month_number' => (int) $m->month_number,
				'title'        => (string) $m->title,
				'focus'        => (string) $m->focus,
				'weeks'        => $weeks_arr,
			);
		}

		return $out;
	}

	/**
	 * Add a month/phase to a training plan.
	 *
	 * @param array<string, mixed> $data Month fields.
	 * @return int|WP_Error
	 */
	public function insert_month( array $data ) {
		global $wpdb;
		$table = Notan_Academy_Schema::table( 'plan_months' );
		$ok    = $wpdb->insert(
			$table,
			array(
				'plan_id'      => absint( $data['plan_id'] ),
				'month_number' => max( 1, absint( isset( $data['month_number'] ) ? $data['month_number'] : 1 ) ),
				'title'        => sanitize_text_field( (string) $data['title'] ),
				'focus'        => sanitize_text_field( isset( $data['focus'] ) ? (string) $data['focus'] : '' ),
				'sort_order'   => max( 0, absint( isset( $data['sort_order'] ) ? $data['sort_order'] : ( isset( $data['month_number'] ) ? $data['month_number'] : 1 ) ) ),
			),
			array( '%d', '%d', '%s', '%s', '%d' )
		);
		return $ok ? (int) $wpdb->insert_id : new WP_Error( 'db_insert_error', __( 'خطا در افزودن ماه برنامه.', 'notan-academy' ) );
	}

	/**
	 * Add a week to a month.
	 *
	 * @param array<string, mixed> $data Week fields.
	 * @return int|WP_Error
	 */
	public function insert_week( array $data ) {
		global $wpdb;
		$table = Notan_Academy_Schema::table( 'plan_weeks' );
		$ok    = $wpdb->insert(
			$table,
			array(
				'month_id'    => absint( $data['month_id'] ),
				'week_number' => max( 1, absint( isset( $data['week_number'] ) ? $data['week_number'] : 1 ) ),
				'title'       => sanitize_text_field( (string) $data['title'] ),
				'focus'       => sanitize_text_field( isset( $data['focus'] ) ? (string) $data['focus'] : '' ),
				'sort_order'  => max( 0, absint( isset( $data['sort_order'] ) ? $data['sort_order'] : ( isset( $data['week_number'] ) ? $data['week_number'] : 1 ) ) ),
			),
			array( '%d', '%d', '%s', '%s', '%d' )
		);
		return $ok ? (int) $wpdb->insert_id : new WP_Error( 'db_insert_error', __( 'خطا در افزودن هفته برنامه.', 'notan-academy' ) );
	}

	/**
	 * Add a daily session with exercises JSON.
	 *
	 * @param array<string, mixed> $data Session fields.
	 * @return int|WP_Error
	 */
	public function insert_session( array $data ) {
		global $wpdb;
		$table     = Notan_Academy_Schema::table( 'plan_sessions' );
		$exercises = isset( $data['exercises'] ) && is_array( $data['exercises'] ) ? $data['exercises'] : array();
		$metrics   = isset( $data['metrics'] ) && is_array( $data['metrics'] ) ? $data['metrics'] : array();

		$ok = $wpdb->insert(
			$table,
			array(
				'week_id'          => absint( $data['week_id'] ),
				'day_number'       => max( 1, absint( isset( $data['day_number'] ) ? $data['day_number'] : 1 ) ),
				'day_label'        => sanitize_text_field( isset( $data['day_label'] ) ? (string) $data['day_label'] : '' ),
				'title'            => sanitize_text_field( (string) $data['title'] ),
				'training_type'    => sanitize_text_field( isset( $data['training_type'] ) ? (string) $data['training_type'] : '' ),
				'duration_minutes' => max( 1, absint( isset( $data['duration_minutes'] ) ? $data['duration_minutes'] : 60 ) ),
				'description'      => sanitize_textarea_field( isset( $data['description'] ) ? (string) $data['description'] : '' ),
				'notes'            => sanitize_textarea_field( isset( $data['notes'] ) ? (string) $data['notes'] : '' ),
				'exercises_json'   => (string) wp_json_encode( $exercises, JSON_UNESCAPED_UNICODE ),
				'video_url'        => esc_url_raw( isset( $data['video_url'] ) ? (string) $data['video_url'] : '' ),
				'audio_url'        => esc_url_raw( isset( $data['audio_url'] ) ? (string) $data['audio_url'] : '' ),
				'image_url'        => esc_url_raw( isset( $data['image_url'] ) ? (string) $data['image_url'] : '' ),
				'sort_order'       => max( 0, absint( isset( $data['sort_order'] ) ? $data['sort_order'] : ( isset( $data['day_number'] ) ? $data['day_number'] : 1 ) ) ),
				'discipline_code'  => sanitize_key( isset( $data['discipline_code'] ) ? (string) $data['discipline_code'] : 'general' ),
				'metrics_json'     => (string) wp_json_encode( $metrics, JSON_UNESCAPED_UNICODE ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : new WP_Error( 'db_insert_error', __( 'خطا در افزودن جلسه تمرینی.', 'notan-academy' ) );
	}

	/**
	 * Fetch athlete assignments joined with plan & sport metadata.
	 *
	 * @param array<string, mixed> $args Filters: user_id, coach_user_id, status.
	 * @return array<int, object>
	 */
	public function list_assignments( array $args = array() ) {
		global $wpdb;
		$assign_t = Notan_Academy_Schema::table( 'athlete_assignments' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $assign_t ) ) !== $assign_t ) {
			return array();
		}

		$plans_t  = $this->table();
		$sports_t = Notan_Academy_Schema::table( 'sports' );
		$users    = $wpdb->users;

		$where  = array( '1 = 1' );
		$params = array();

		if ( ! empty( $args['user_id'] ) ) {
			$where[]  = 'a.user_id = %d';
			$params[] = absint( $args['user_id'] );
		}
		if ( ! empty( $args['coach_user_id'] ) ) {
			$where[]  = 'a.coach_user_id = %d';
			$params[] = absint( $args['coach_user_id'] );
		}
		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'a.status = %s';
			$params[] = sanitize_key( (string) $args['status'] );
		}

		$sql = "SELECT a.*, p.title AS plan_title, p.coach_name, p.duration_label, s.name AS sport_name, u.display_name AS athlete_name
			FROM {$assign_t} a
			LEFT JOIN {$plans_t} p ON a.plan_id = p.id
			LEFT JOIN {$sports_t} s ON a.sport_id = s.id
			LEFT JOIN {$users} u ON a.user_id = u.ID
			WHERE " . implode( ' AND ', $where ) . '
			ORDER BY a.id DESC
			LIMIT 200'; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$rows = empty( $params )
			? $wpdb->get_results( $sql ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			: $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Fetch a single assignment row.
	 *
	 * @param int $assignment_id Assignment ID.
	 * @return object|null
	 */
	public function find_assignment( $assignment_id ) {
		global $wpdb;
		$assign_t = Notan_Academy_Schema::table( 'athlete_assignments' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $assign_t ) ) !== $assign_t ) {
			return null;
		}
		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$assign_t} WHERE id = %d LIMIT 1", absint( $assignment_id ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}
}
