<?php
/**
 * Notan Academy — Attendance & Session Consumption Service (Phase 3)
 *
 * Strictly enforces coach / reception / academy manager authorization via
 * PermissionService::can_record_attendance(). Athletes are NEVER permitted to
 * record attendance or deduct their own remaining sessions.
 *
 * Prevents duplicate attendance per athlete+target+date and runs credit deductions
 * inside atomic InnoDB transactions via TransactionManager.
 *
 * @package NotanAcademy\Services
 * @since   2.0.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Database\TransactionManager;
use NotanAcademy\Repositories\AttendanceRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\InputValidator;
use NotanAcademy\Security\PermissionService;
use Notan_Academy_Schema;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AttendanceService {

	const ALLOWED_STATUSES = array( 'present', 'late', 'absent', 'excused' );

	private $repo;
	private $transactions;
	private $permissions;
	private $audit;

	public function __construct(
		AttendanceRepository $repo,
		TransactionManager $transactions,
		PermissionService $permissions,
		AuditLogger $audit
	) {
		$this->repo         = $repo;
		$this->transactions = $transactions;
		$this->permissions  = $permissions;
		$this->audit        = $audit;
	}

	/**
	 * Record an athlete's attendance and atomically consume 1 session credit if status is `present` or `late`.
	 *
	 * @param array<string, mixed> $data Input fields: athlete_user_id, class_id, assignment_id, enrollment_id, session_date, status, notes.
	 * @return array<string, mixed>|WP_Error
	 */
	public function record_attendance( array $data ) {
		global $wpdb;

		$actor_id          = get_current_user_id();
		$athlete_user_id   = absint( isset( $data['athlete_user_id'] ) ? $data['athlete_user_id'] : 0 );
		$class_id          = absint( isset( $data['class_id'] ) ? $data['class_id'] : 0 );
		$course_id         = absint( isset( $data['course_id'] ) ? $data['course_id'] : 0 );
		$course_session_id = absint( isset( $data['course_session_id'] ) ? $data['course_session_id'] : 0 );
		$assignment_id     = absint( isset( $data['assignment_id'] ) ? $data['assignment_id'] : 0 );
		$enrollment_id     = absint( isset( $data['enrollment_id'] ) ? $data['enrollment_id'] : 0 );

		// Server-side authorization boundary: blocks athletes & unauthorized coaches.
		if ( ! $this->permissions->can_record_attendance( $actor_id, $class_id, $assignment_id, $course_id ) ) {
			return new WP_Error(
				'notan_forbidden',
				__( 'فقط مربی مسئول، پذیرش یا مدیر آکادمی مجاز به ثبت حضوروغیاب و کسر جلسه هستند.', 'notan-academy' ),
				array( 'status' => 403 )
			);
		}

		if ( $athlete_user_id <= 0 ) {
			return new WP_Error( 'invalid_athlete', __( 'شناسه ورزشکار نامعتبر است.', 'notan-academy' ) );
		}

		$session_date = isset( $data['session_date'] ) ? (string) $data['session_date'] : wp_date( 'Y-m-d' );
		$date_ok      = InputValidator::validate_gregorian_date( $session_date );
		if ( is_wp_error( $date_ok ) ) {
			return $date_ok;
		}
		$session_date = $date_ok;

		$status = InputValidator::validate_enum( isset( $data['status'] ) ? $data['status'] : 'present', self::ALLOWED_STATUSES );
		if ( is_wp_error( $status ) ) {
			return $status;
		}

		// Prevent duplicate check-ins on the same day for the same class/assignment/course session.
		if ( $this->repo->find_duplicate_record( $athlete_user_id, $session_date, $class_id, $assignment_id, $course_id, $course_session_id ) ) {
			return new WP_Error( 'duplicate_attendance', __( 'حضور این ورزشکار در این تاریخ و برنامه قبلاً ثبت شده است.', 'notan-academy' ) );
		}

		$notes          = InputValidator::sanitize_text( isset( $data['notes'] ) ? $data['notes'] : '', 255 );
		$should_deduct  = in_array( $status, array( 'present', 'late' ), true );

		$result = $this->transactions->transactional(
			function () use ( $wpdb, $actor_id, $athlete_user_id, $class_id, $course_id, $course_session_id, $assignment_id, $enrollment_id, $session_date, $status, $notes, $should_deduct ) {
				$remaining_sessions = null;

				if ( $should_deduct && $assignment_id > 0 ) {
					$assign_t = Notan_Academy_Schema::table( 'athlete_assignments' );
					$affected = $wpdb->query(
						$wpdb->prepare(
							"UPDATE {$assign_t}
							 SET remaining_sessions = remaining_sessions - 1, last_checkin_at = %s
							 WHERE id = %d AND user_id = %d AND remaining_sessions > 0", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
							current_time( 'mysql' ),
							$assignment_id,
							$athlete_user_id
						)
					);
					if ( false === $affected || 0 === (int) $affected ) {
						return new WP_Error( 'no_remaining_sessions', __( 'اعتبار جلسات باقیمانده این ورزشکار به پایان رسیده است.', 'notan-academy' ) );
					}
					$remaining_sessions = (int) $wpdb->get_var(
						$wpdb->prepare( "SELECT remaining_sessions FROM {$assign_t} WHERE id = %d", $assignment_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					);
				}

				if ( $should_deduct && $enrollment_id > 0 ) {
					$enr_t    = Notan_Academy_Schema::table( 'class_enrollments' );
					$enr_row  = $wpdb->get_row( $wpdb->prepare( "SELECT sessions_total, sessions_remaining FROM {$enr_t} WHERE id = %d AND user_id = %d LIMIT 1", $enrollment_id, $athlete_user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					if ( $enr_row && (int) $enr_row->sessions_total > 0 ) {
						$affected = $wpdb->query(
							$wpdb->prepare(
								"UPDATE {$enr_t} SET sessions_remaining = sessions_remaining - 1 WHERE id = %d AND user_id = %d AND sessions_remaining > 0", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
								$enrollment_id,
								$athlete_user_id
							)
						);
						if ( false === $affected || 0 === (int) $affected ) {
							return new WP_Error( 'no_enrollment_sessions', __( 'سهمیه جلسات این ثبت‌نام کلاس به پایان رسیده است.', 'notan-academy' ) );
						}
						$remaining_sessions = max( 0, (int) $enr_row->sessions_remaining - 1 );
					}
				}

				$att_id = $this->repo->insert(
					array(
						'class_id'          => $class_id,
						'course_id'         => $course_id,
						'course_session_id' => $course_session_id,
						'enrollment_id'     => $enrollment_id,
						'assignment_id'     => $assignment_id,
						'athlete_user_id'   => $athlete_user_id,
						'coach_user_id'     => $actor_id,
						'session_date'      => $session_date,
						'status'            => $status,
						'notes'             => $notes,
						'recorded_at'       => current_time( 'mysql' ),
					)
				);

				if ( is_wp_error( $att_id ) ) {
					return $att_id;
				}

				return array(
					'attendance_id'      => (int) $att_id,
					'status'             => $status,
					'session_date'       => $session_date,
					'course_id'          => $course_id,
					'course_session_id'  => $course_session_id,
					'remaining_sessions' => $remaining_sessions,
				);
			}
		);

		if ( ! is_wp_error( $result ) ) {
			$this->audit->log(
				'attendance_recorded',
				'attendance',
				(int) $result['attendance_id'],
				array(
					'athlete_user_id'   => $athlete_user_id,
					'class_id'          => $class_id,
					'course_id'         => $course_id,
					'course_session_id' => $course_session_id,
					'assignment_id'     => $assignment_id,
					'status'            => $status,
					'session_date'      => $session_date,
				),
				$actor_id,
				'info'
			);
			do_action( 'notan_academy_attendance_recorded', $result, $athlete_user_id );
		}

		return $result;
	}

	/**
	 * Correct a recorded attendance status with mandatory audit log.
	 *
	 * @param int    $attendance_id Attendance row ID.
	 * @param string $new_status    New status (`present`, `late`, `absent`, `excused`).
	 * @param string $notes         Reason note.
	 * @return true|WP_Error
	 */
	public function update_attendance( $attendance_id, $new_status, $notes = '' ) {
		$actor_id      = get_current_user_id();
		$attendance_id = absint( $attendance_id );
		$row           = $this->repo->find_by_id( $attendance_id );
		if ( ! $row ) {
			return new WP_Error( 'attendance_not_found', __( 'رکورد حضوروغیاب یافت نشد.', 'notan-academy' ) );
		}

		if ( ! $this->permissions->can_record_attendance( $actor_id, (int) $row->class_id, (int) $row->assignment_id, (int) ( $row->course_id ?? 0 ) ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز ویرایش حضوروغیاب را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$status = InputValidator::validate_enum( $new_status, self::ALLOWED_STATUSES );
		if ( is_wp_error( $status ) ) {
			return $status;
		}

		$res = $this->repo->update(
			array(
				'status' => $status,
				'notes'  => InputValidator::sanitize_text( $notes, 255 ),
			),
			array( 'id' => $attendance_id )
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$this->audit->log(
			'attendance_corrected',
			'attendance',
			$attendance_id,
			array( 'old_status' => (string) $row->status, 'new_status' => $status ),
			$actor_id,
			'notice'
		);

		return true;
	}
}
