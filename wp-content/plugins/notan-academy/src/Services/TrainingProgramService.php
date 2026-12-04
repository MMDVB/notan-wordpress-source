<?php
/**
 * Notan Academy — Training Program Service (Phase 3)
 *
 * Handles multi-discipline structured programs (Phases/Months -> Weeks -> Sessions -> Exercises),
 * program templates & deep cloning, assignments, athlete session progress & detailed exercise logging,
 * weekly report submission with UploadGuard file validation, and coach replies.
 *
 * @package NotanAcademy\Services
 * @since   2.0.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Repositories\TrainingProgramRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\InputValidator;
use NotanAcademy\Security\PermissionService;
use NotanAcademy\Security\UploadGuard;
use Notan_Academy_Jalali;
use Notan_Academy_Schema;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TrainingProgramService {

	private $repo;
	private $permissions;
	private $audit;

	public function __construct( TrainingProgramRepository $repo, PermissionService $permissions, AuditLogger $audit ) {
		$this->repo        = $repo;
		$this->permissions = $permissions;
		$this->audit       = $audit;
	}

	/**
	 * Create a training program (online or in-person, multi-discipline, optional template flag).
	 *
	 * @param array<string, mixed> $data Program fields.
	 * @return int|WP_Error Inserted plan ID.
	 */
	public function create_program( array $data ) {
		$actor_id = get_current_user_id();
		$allowed  = $this->permissions->authorize_or_wp_error(
			$this->permissions->has_cap( $actor_id, 'notan_manage_training_plans' )
			|| $this->permissions->has_cap( $actor_id, 'notan_manage_training_templates' )
			|| $this->permissions->can_manage_academy( $actor_id ),
			__( 'شما مجوز ساخت برنامه تمرینی را ندارید.', 'notan-academy' )
		);
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$title = InputValidator::sanitize_text( isset( $data['title'] ) ? $data['title'] : '', 255 );
		if ( '' === $title ) {
			return new WP_Error( 'plan_title_required', __( 'عنوان برنامه تمرینی الزامی است.', 'notan-academy' ) );
		}

		$type = in_array( sanitize_key( (string) ( $data['training_type'] ?? 'online' ) ), array( 'online', 'in-person' ), true )
			? sanitize_key( (string) ( $data['training_type'] ?? 'online' ) )
			: 'online';

		$plan_id = $this->repo->insert(
			array(
				'sport_id'        => absint( isset( $data['sport_id'] ) ? $data['sport_id'] : 0 ),
				'title'           => $title,
				'training_type'   => $type,
				'coach_id'        => absint( isset( $data['coach_id'] ) ? $data['coach_id'] : 0 ),
				'coach_user_id'   => absint( isset( $data['coach_user_id'] ) ? $data['coach_user_id'] : $actor_id ),
				'coach_name'      => InputValidator::sanitize_text( isset( $data['coach_name'] ) ? $data['coach_name'] : '', 191 ),
				'duration_label'  => InputValidator::sanitize_text( isset( $data['duration_label'] ) ? $data['duration_label'] : '', 100 ),
				'description'     => InputValidator::sanitize_textarea( isset( $data['description'] ) ? $data['description'] : '', 3000 ),
				'total_sessions'  => max( 1, absint( isset( $data['total_sessions'] ) ? $data['total_sessions'] : 12 ) ),
				'status'          => 'active',
				'discipline_code' => sanitize_key( isset( $data['discipline_code'] ) ? (string) $data['discipline_code'] : 'general' ),
				'is_template'     => ! empty( $data['is_template'] ) ? 1 : 0,
				'level_label'     => InputValidator::sanitize_text( isset( $data['level_label'] ) ? $data['level_label'] : '', 50 ),
				'created_at'      => current_time( 'mysql' ),
				'updated_at'      => current_time( 'mysql' ),
			)
		);

		if ( ! is_wp_error( $plan_id ) ) {
			$this->audit->log( 'training_program_created', 'training_plan', (int) $plan_id, array( 'title' => $title ), $actor_id, 'info' );
		}
		return $plan_id;
	}

	/**
	 * Deep-clone a training program (with all months, weeks, and daily sessions/exercises).
	 *
	 * @param int    $source_plan_id Source plan ID.
	 * @param string $new_title      Optional new title.
	 * @return int|WP_Error New plan ID.
	 */
	public function duplicate_program( $source_plan_id, $new_title = '' ) {
		$source = $this->repo->find_by_id( absint( $source_plan_id ) );
		if ( ! $source ) {
			return new WP_Error( 'plan_not_found', __( 'برنامه تمرینی مبدا یافت نشد.', 'notan-academy' ) );
		}

		$new_id = $this->create_program(
			array(
				'sport_id'        => (int) $source->sport_id,
				'title'           => '' !== trim( (string) $new_title ) ? $new_title : ( (string) $source->title . ' ' . __( '(کپی)', 'notan-academy' ) ),
				'training_type'   => (string) $source->training_type,
				'coach_id'        => (int) $source->coach_id,
				'coach_name'      => (string) $source->coach_name,
				'duration_label'  => (string) $source->duration_label,
				'description'     => (string) $source->description,
				'total_sessions'  => (int) $source->total_sessions,
				'discipline_code' => (string) $source->discipline_code,
				'is_template'     => 0,
			)
		);
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}

		$hierarchy = $this->repo->get_plan_hierarchy( (int) $source->id );
		foreach ( $hierarchy as $month ) {
			$m_id = $this->repo->insert_month(
				array(
					'plan_id'      => $new_id,
					'month_number' => $month['month_number'],
					'title'        => $month['title'],
					'focus'        => $month['focus'],
				)
			);
			if ( is_wp_error( $m_id ) ) {
				continue;
			}
			foreach ( $month['weeks'] as $week ) {
				$w_id = $this->repo->insert_week(
					array(
						'month_id'    => $m_id,
						'week_number' => $week['week_number'],
						'title'       => $week['title'],
						'focus'       => $week['focus'],
					)
				);
				if ( is_wp_error( $w_id ) ) {
					continue;
				}
				foreach ( $week['sessions'] as $sess ) {
					$this->repo->insert_session(
						array(
							'week_id'          => $w_id,
							'day_number'       => $sess['day_number'],
							'day_label'        => $sess['day_label'],
							'title'            => $sess['title'],
							'training_type'    => $sess['training_type'],
							'duration_minutes' => $sess['duration_minutes'],
							'description'      => $sess['description'],
							'notes'            => $sess['notes'],
							'exercises'        => $sess['exercises'],
							'video_url'        => $sess['video_url'],
							'audio_url'        => $sess['audio_url'],
							'image_url'        => $sess['image_url'],
							'discipline_code'  => $sess['discipline_code'],
						)
					);
				}
			}
		}

		return $new_id;
	}

	/**
	 * Assign a training program to an athlete (enforcing coach/manager authorization).
	 *
	 * @param array<string, mixed> $data Assignment fields (user_id, plan_id, coach_user_id, total_sessions, schedule_text, start_date, end_date).
	 * @return int|WP_Error Inserted assignment ID.
	 */
	public function assign_program( array $data ) {
		global $wpdb;
		$actor_id = get_current_user_id();

		$can_assign = $this->permissions->has_cap( $actor_id, 'notan_manage_all_athletes' )
			|| $this->permissions->has_cap( $actor_id, 'notan_manage_training_plans' )
			|| $this->permissions->can_manage_academy( $actor_id );

		if ( ! $can_assign ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز تخصیص برنامه تمرینی ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$user_id = absint( isset( $data['user_id'] ) ? $data['user_id'] : 0 );
		$plan_id = absint( isset( $data['plan_id'] ) ? $data['plan_id'] : 0 );
		$plan    = $this->repo->find_by_id( $plan_id );
		if ( $user_id <= 0 || ! $plan ) {
			return new WP_Error( 'invalid_assignment', __( 'ورزشکار یا برنامه تمرینی معتبر نیست.', 'notan-academy' ) );
		}

		$coach_user_id = absint( isset( $data['coach_user_id'] ) ? $data['coach_user_id'] : 0 );
		if ( $coach_user_id <= 0 && ! $this->permissions->can_manage_academy( $actor_id ) ) {
			$coach_user_id = $actor_id;
		}
		$total = isset( $data['total_sessions'] ) ? max( 1, absint( $data['total_sessions'] ) ) : max( 1, (int) $plan->total_sessions );

		$plan_scope_in = isset( $data['plan_scope'] ) ? sanitize_key( (string) $data['plan_scope'] ) : '';
		$plan_scope    = in_array( $plan_scope_in, array( 'individual', 'reusable' ), true )
			? $plan_scope_in
			: ( ! empty( $plan->is_template ) ? 'reusable' : 'individual' );

		$assign_t = Notan_Academy_Schema::table( 'athlete_assignments' );
		$cols     = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$assign_t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row      = array(
			'user_id'            => $user_id,
			'plan_id'            => $plan_id,
			'sport_id'           => (int) $plan->sport_id,
			'training_type'      => (string) $plan->training_type,
			'coach_id'           => (int) $plan->coach_id,
			'coach_user_id'      => $coach_user_id,
			'total_sessions'     => $total,
			'remaining_sessions' => $total,
			'schedule_text'      => InputValidator::sanitize_text( isset( $data['schedule_text'] ) ? $data['schedule_text'] : '', 255 ),
			'status'             => 'active',
			'assigned_by'        => $actor_id,
			'assigned_at'        => current_time( 'mysql' ),
		);
		$formats = array( '%d', '%d', '%d', '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%d', '%s' );

		if ( in_array( 'plan_scope', $cols, true ) ) {
			$row['plan_scope'] = $plan_scope;
			$formats[]         = '%s';
		}
		if ( in_array( 'coach_notes', $cols, true ) && isset( $data['coach_notes'] ) ) {
			$row['coach_notes'] = InputValidator::sanitize_textarea( $data['coach_notes'], 1000 );
			$formats[]          = '%s';
		}
		if ( in_array( 'start_date', $cols, true ) && ! empty( $data['start_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $data['start_date'] ) ) {
			$row['start_date'] = (string) $data['start_date'];
			$formats[]         = '%s';
		}
		if ( in_array( 'end_date', $cols, true ) && ! empty( $data['end_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $data['end_date'] ) ) {
			$row['end_date'] = (string) $data['end_date'];
			$formats[]       = '%s';
		}

		$ok = $wpdb->insert( $assign_t, $row, $formats );
		if ( ! $ok ) {
			return new WP_Error( 'db_insert_error', __( 'خطا در ثبت تخصیص برنامه تمرینی.', 'notan-academy' ) );
		}

		$assign_id = (int) $wpdb->insert_id;
		update_option( 'notan_academy_assignment_scope_' . $assign_id, $plan_scope, false );
		$this->audit->log( 'program_assigned', 'assignment', $assign_id, array( 'user_id' => $user_id, 'plan_id' => $plan_id, 'plan_scope' => $plan_scope ), $actor_id, 'notice' );
		do_action( 'notan_academy_program_assigned', $assign_id, $user_id, $plan_id );
		return $assign_id;
	}

	/**
	 * Toggle online training session completion (enforcing assignment access).
	 * NOTE: Never modifies `in-person` `remaining_sessions` — attendance is coach/staff-only.
	 *
	 * @param int $assignment_id Assignment ID.
	 * @param int $session_id    Session ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public function toggle_session_completion( $assignment_id, $session_id ) {
		global $wpdb;
		$actor_id      = get_current_user_id();
		$assignment_id = absint( $assignment_id );
		$session_id    = absint( $session_id );

		if ( ! $this->permissions->can_access_assignment( $actor_id, $assignment_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز ثبت وضعیت این جلسه تمرینی را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$assignment = $this->repo->find_assignment( $assignment_id );
		if ( ! $assignment ) {
			return new WP_Error( 'assignment_not_found', __( 'تخصیص برنامه یافت نشد.', 'notan-academy' ) );
		}

		$prog_t   = Notan_Academy_Schema::table( 'session_progress' );
		$owner_id = (int) $assignment->user_id;
		$now      = current_time( 'mysql' );
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, status FROM {$prog_t} WHERE user_id = %d AND assignment_id = %d AND session_id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$owner_id,
				$assignment_id,
				$session_id
			)
		);

		$new_status = ( $existing && 'completed' === (string) $existing->status ) ? 'in_progress' : 'completed';
		if ( $existing ) {
			$wpdb->update(
				$prog_t,
				array(
					'status'       => $new_status,
					'completed_at' => ( 'completed' === $new_status ) ? $now : null,
					'updated_at'   => $now,
				),
				array( 'id' => (int) $existing->id ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);
		} else {
			$wpdb->insert(
				$prog_t,
				array(
					'user_id'       => $owner_id,
					'assignment_id' => $assignment_id,
					'session_id'    => $session_id,
					'status'        => $new_status,
					'completed_at'  => ( 'completed' === $new_status ) ? $now : null,
					'updated_at'    => $now,
				),
				array( '%d', '%d', '%d', '%s', '%s', '%s' )
			);
		}

		return array(
			'completed' => ( 'completed' === $new_status ),
			'status'    => $new_status,
		);
	}

	/**
	 * Submit an athlete weekly progress report with optional safe file attachment.
	 *
	 * @param array<string, mixed>      $data Input fields (assignment_id, week_id, feeling, completion_percent, notes).
	 * @param array<string, mixed>|null $file Optional `$_FILES['attachment']`.
	 * @return array<string, mixed>|WP_Error
	 */
	public function submit_weekly_report( array $data, $file = null ) {
		global $wpdb;
		$actor_id      = get_current_user_id();
		$assignment_id = absint( isset( $data['assignment_id'] ) ? $data['assignment_id'] : 0 );
		$week_id       = absint( isset( $data['week_id'] ) ? $data['week_id'] : 0 );

		if ( ! $this->permissions->can_access_assignment( $actor_id, $assignment_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز ثبت گزارش برای این برنامه را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$assignment = $this->repo->find_assignment( $assignment_id );
		if ( ! $assignment ) {
			return new WP_Error( 'assignment_not_found', __( 'تخصیص برنامه یافت نشد.', 'notan-academy' ) );
		}

		$feeling    = InputValidator::sanitize_text( isset( $data['feeling'] ) ? $data['feeling'] : 'خوب و آماده', 100 );
		$completion = max( 0, min( 100, absint( isset( $data['completion_percent'] ) ? $data['completion_percent'] : 100 ) ) );
		$notes      = InputValidator::sanitize_textarea( isset( $data['notes'] ) ? $data['notes'] : '', 2000 );

		$attachment_id = 0;
		if ( is_array( $file ) && ! empty( $file['name'] ) ) {
			$valid = UploadGuard::validate_file_array( $file );
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
			if ( function_exists( 'media_handle_sideload' ) ) {
				$attach = media_handle_sideload( $file, 0 );
				if ( is_wp_error( $attach ) ) {
					return $attach;
				}
				$attachment_id = (int) $attach;
			}
		}

		$metrics       = isset( $data['metrics'] ) && is_array( $data['metrics'] ) ? $data['metrics'] : array();
		$clean_metrics = array();
		foreach ( $metrics as $mk => $mv ) {
			$clean_metrics[ sanitize_key( (string) $mk ) ] = is_scalar( $mv ) ? sanitize_text_field( (string) $mv ) : '';
		}
		$program_type  = sanitize_key( (string) ( $data['program_type'] ?? $assignment->training_type ?? 'general' ) );
		$due_date      = ( ! empty( $data['due_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $data['due_date'] ) ) ? (string) $data['due_date'] : null;
		$review_status = 'pending';

		$rep_t      = Notan_Academy_Schema::table( 'weekly_reports' );
		$cols       = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$rep_t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$now        = current_time( 'mysql' );
		$row_data   = array(
			'user_id'            => (int) $assignment->user_id,
			'assignment_id'      => $assignment_id,
			'week_id'            => $week_id,
			'feeling'            => $feeling,
			'completion_percent' => $completion,
			'notes'              => $notes,
			'attachment_id'      => $attachment_id,
			'coach_user_id'      => (int) $assignment->coach_user_id,
			'created_at'         => $now,
		);
		$row_fmt    = array( '%d', '%d', '%d', '%s', '%d', '%s', '%d', '%d', '%s' );
		$metrics_js = (string) wp_json_encode( $clean_metrics, JSON_UNESCAPED_UNICODE );

		if ( in_array( 'metrics_json', $cols, true ) ) {
			$row_data['metrics_json'] = $metrics_js;
			$row_fmt[]                = '%s';
		}
		if ( in_array( 'program_type', $cols, true ) ) {
			$row_data['program_type'] = $program_type;
			$row_fmt[]                = '%s';
		}
		if ( in_array( 'due_date', $cols, true ) && null !== $due_date ) {
			$row_data['due_date'] = $due_date;
			$row_fmt[]            = '%s';
		}
		if ( in_array( 'review_status', $cols, true ) ) {
			$row_data['review_status'] = $review_status;
			$row_fmt[]                 = '%s';
		}

		$ok = $wpdb->insert( $rep_t, $row_data, $row_fmt );
		if ( ! $ok ) {
			return new WP_Error( 'db_insert_error', __( 'خطا در ثبت گزارش هفتگی.', 'notan-academy' ) );
		}

		$report_id = (int) $wpdb->insert_id;
		update_option(
			'notan_academy_weekly_report_meta_' . $report_id,
			array(
				'metrics'       => $clean_metrics,
				'program_type'  => $program_type,
				'due_date'      => $due_date,
				'review_status' => $review_status,
			),
			false
		);

		do_action( 'notan_academy_weekly_report_submitted', $report_id, $assignment_id, (int) $assignment->user_id, (int) $assignment->coach_user_id );

		return array(
			'id'                 => $report_id,
			'assignment_id'      => $assignment_id,
			'week_id'            => $week_id,
			'feeling'            => $feeling,
			'completion_percent' => $completion,
			'notes'              => $notes,
			'metrics'            => $clean_metrics,
			'program_type'       => $program_type,
			'review_status'      => $review_status,
			'attachment_id'      => $attachment_id,
			'date_jalali'        => Notan_Academy_Jalali::format_date( $now ),
		);
	}

	/**
	 * Submit a coach reply on an athlete's weekly report and update review status.
	 *
	 * @param int    $report_id     Report ID.
	 * @param string $coach_reply   Reply message.
	 * @param string $review_status 'reviewed' | 'needs_followup'.
	 * @return true|WP_Error
	 */
	public function reply_to_weekly_report( $report_id, $coach_reply, $review_status = 'reviewed' ) {
		global $wpdb;
		$actor_id  = get_current_user_id();
		$report_id = absint( $report_id );
		$rep_t     = Notan_Academy_Schema::table( 'weekly_reports' );

		$report = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$rep_t} WHERE id = %d LIMIT 1", $report_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $report ) {
			return new WP_Error( 'report_not_found', __( 'گزارش هفتگی یافت نشد.', 'notan-academy' ) );
		}

		if ( ! $this->permissions->can_access_assignment( $actor_id, (int) $report->assignment_id )
			|| ( ! $this->permissions->has_cap( $actor_id, 'notan_reply_weekly_reports' ) && ! $this->permissions->can_manage_academy( $actor_id ) ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز پاسخ به این گزارش را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$reply = InputValidator::sanitize_textarea( $coach_reply, 2000 );
		if ( '' === $reply ) {
			return new WP_Error( 'empty_reply', __( 'متن پاسخ مربی نمی‌تواند خالی باشد.', 'notan-academy' ) );
		}

		$status_clean = in_array( sanitize_key( (string) $review_status ), array( 'reviewed', 'needs_followup' ), true )
			? sanitize_key( (string) $review_status )
			: 'reviewed';

		$cols     = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$rep_t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$up_data  = array(
			'coach_reply'   => $reply,
			'coach_user_id' => $actor_id,
			'replied_at'    => current_time( 'mysql' ),
		);
		$up_fmt   = array( '%s', '%d', '%s' );
		if ( in_array( 'review_status', $cols, true ) ) {
			$up_data['review_status'] = $status_clean;
			$up_fmt[]                 = '%s';
		}

		$wpdb->update( $rep_t, $up_data, array( 'id' => $report_id ), $up_fmt, array( '%d' ) );

		$meta = get_option( 'notan_academy_weekly_report_meta_' . $report_id, array() );
		$meta = is_array( $meta ) ? $meta : array();
		$meta['review_status'] = $status_clean;
		update_option( 'notan_academy_weekly_report_meta_' . $report_id, $meta, false );

		$assignment = $this->repo->find_assignment( (int) $report->assignment_id );
		if ( ! $assignment ) {
			$assignment = (object) array(
				'id'            => (int) $report->assignment_id,
				'user_id'       => (int) $report->user_id,
				'coach_user_id' => $actor_id,
			);
		}
		do_action( 'notan_academy_coach_report_replied', $report_id, $assignment );
		do_action( 'notan_academy_coach_feedback_added', $report_id, (int) $report->user_id, $actor_id );
		return true;
	}

	/**
	 * Replace an athlete's active plan cleanly by creating a new versioned assignment without deleting past history.
	 *
	 * @param int $assignment_id Existing assignment ID.
	 * @param int $new_plan_id   New plan ID.
	 * @return int|WP_Error New assignment ID.
	 */
	public function replace_assignment_plan( $assignment_id, $new_plan_id ) {
		global $wpdb;
		$actor_id      = get_current_user_id();
		$assignment_id = absint( $assignment_id );
		$new_plan_id   = absint( $new_plan_id );
		$old           = $this->repo->find_assignment( $assignment_id );
		if ( ! $old ) {
			return new WP_Error( 'assignment_not_found', __( 'تخصیص برنامه قبلی یافت نشد.', 'notan-academy' ) );
		}
		if ( ! $this->permissions->can_manage_academy( $actor_id ) && (int) $old->coach_user_id !== $actor_id ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز جایگزینی برنامه این ورزشکار را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$assign_t = Notan_Academy_Schema::table( 'athlete_assignments' );
		$wpdb->update( $assign_t, array( 'status' => 'replaced' ), array( 'id' => $assignment_id ), array( '%s' ), array( '%d' ) );

		$new_id = $this->assign_program(
			array(
				'user_id'       => (int) $old->user_id,
				'plan_id'       => $new_plan_id,
				'coach_user_id' => (int) $old->coach_user_id,
				'schedule_text' => (string) ( $old->schedule_text ?? '' ),
			)
		);
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}

		$cols = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$assign_t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( in_array( 'replacement_of_id', $cols, true ) ) {
			$wpdb->update(
				$assign_t,
				array(
					'replacement_of_id' => $assignment_id,
					'plan_version'      => max( 2, absint( $old->plan_version ?? 1 ) + 1 ),
				),
				array( 'id' => (int) $new_id ),
				array( '%d', '%d' ),
				array( '%d' )
			);
		}
		return $new_id;
	}

	/**
	 * Fetch athlete weekly reports optionally scoped by athlete or coach.
	 *
	 * @param array<string, mixed> $args Filters: user_id, coach_user_id, assignment_id, review_status, limit.
	 * @return array<int, object>
	 */
	public function list_weekly_reports( array $args = array() ) {
		global $wpdb;
		$rep_t  = Notan_Academy_Schema::table( 'weekly_reports' );
		$week_t = Notan_Academy_Schema::table( 'plan_weeks' );
		$users  = $wpdb->users;

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $rep_t ) ) !== $rep_t ) {
			return array();
		}

		$where  = array( '1 = 1' );
		$params = array();
		if ( ! empty( $args['user_id'] ) ) {
			$where[]  = 'r.user_id = %d';
			$params[] = absint( $args['user_id'] );
		}
		if ( ! empty( $args['coach_user_id'] ) ) {
			$where[]  = 'r.coach_user_id = %d';
			$params[] = absint( $args['coach_user_id'] );
		}
		if ( ! empty( $args['assignment_id'] ) ) {
			$where[]  = 'r.assignment_id = %d';
			$params[] = absint( $args['assignment_id'] );
		}
		$limit    = max( 1, min( 200, absint( isset( $args['limit'] ) ? $args['limit'] : 50 ) ) );
		$params[] = $limit;

		$sql = "SELECT r.*, w.title AS week_title, u.display_name AS athlete_name
			FROM {$rep_t} r
			LEFT JOIN {$week_t} w ON r.week_id = w.id
			LEFT JOIN {$users} u ON r.user_id = u.ID
			WHERE " . implode( ' AND ', $where ) . '
			ORDER BY r.id DESC
			LIMIT %d'; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$status_filter = ! empty( $args['review_status'] ) ? sanitize_key( (string) $args['review_status'] ) : '';
		$out           = array();
		foreach ( $rows as $r ) {
			$meta = get_option( 'notan_academy_weekly_report_meta_' . (int) $r->id, array() );
			$meta = is_array( $meta ) ? $meta : array();
			if ( empty( $r->metrics_json ) && ! empty( $meta['metrics'] ) ) {
				$r->metrics = $meta['metrics'];
			} elseif ( ! empty( $r->metrics_json ) ) {
				$r->metrics = json_decode( (string) $r->metrics_json, true ) ?: array();
			} else {
				$r->metrics = array();
			}
			$r->program_type  = ! empty( $r->program_type ) ? (string) $r->program_type : (string) ( $meta['program_type'] ?? 'general' );
			$r->review_status = ! empty( $r->review_status )
				? (string) $r->review_status
				: ( ! empty( $r->replied_at ) || ! empty( $r->coach_reply ) ? 'reviewed' : (string) ( $meta['review_status'] ?? 'pending' ) );

			if ( '' !== $status_filter && $r->review_status !== $status_filter ) {
				continue;
			}
			$out[] = $r;
		}
		return $out;
	}
}
