<?php
/**
 * Notan Academy — Centralized Permission Service
 *
 * Single server-side authorization boundary enforcing capabilities AND entity-level
 * ownership (e.g. Coach -> own assigned athletes/classes; Athlete -> own profile/programs;
 * Athlete strictly denied direct attendance check-in deduction; role-escalation prevention).
 *
 * @package NotanAcademy\Security
 * @since   1.1.0
 */

namespace NotanAcademy\Security;

use Notan_Academy_Schema;
use WP_Error;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PermissionService {

	/**
	 * Active assignment lifecycle statuses permitted for coach ownership access.
	 * Matches the theme and plugin assignment lifecycle (`active`, `paused`, `completed`).
	 *
	 * @var string[]
	 */
	const ACTIVE_ASSIGNMENT_STATUSES = array( 'active' );

	/**
	 * Allowed edit scopes for athlete profiles.
	 *
	 * @var string[]
	 */
	const ALLOWED_ATHLETE_EDIT_SCOPES = array( 'self_profile', 'basic', 'medical', 'administrative' );

	/**
	 * Request-scoped ownership cache to prevent repeated DB lookups.
	 *
	 * @var array<string, bool>
	 */
	private $ownership_cache = array();

	/**
	 * Request-scoped table existence cache to avoid repeated SHOW TABLES queries.
	 *
	 * @var array<string, bool>
	 */
	private static $table_exists_cache = array();

	/**
	 * Resolve user ID.
	 * Returns current logged-in user ONLY when `$user_id === null` (explicit current-user request).
	 * Explicitly supplied `0`, negative numbers, or invalid values fail closed by returning `0`.
	 *
	 * @param int|null $user_id Explicit user ID, or null to request current logged-in user.
	 * @return int
	 */
	public function resolve_user_id( $user_id = null ) {
		if ( null === $user_id ) {
			return get_current_user_id();
		}

		if ( is_bool( $user_id ) || ! is_scalar( $user_id ) ) {
			return 0;
		}

		$raw = trim( (string) $user_id );
		if ( '' === $raw || ! preg_match( '/^[0-9]+$/', $raw ) ) {
			return 0;
		}

		$uid = (int) $raw;
		return $uid > 0 ? $uid : 0;
	}

	/**
	 * Check WordPress capability for a specific user safely.
	 *
	 * @param int|null $user_id Explicit user ID, or null for current user (`0` fails closed).
	 * @param string   $cap     Capability slug.
	 * @return bool
	 */
	public function has_cap( $user_id, $cap ) {
		$uid = $this->resolve_user_id( $user_id );
		if ( $uid <= 0 || '' === (string) $cap ) {
			return false;
		}
		return user_can( $uid, (string) $cap );
	}

	/**
	 * Check WordPress capability explicitly for the current logged-in user.
	 *
	 * @param string $cap Capability slug.
	 * @return bool
	 */
	public function current_user_has_cap( $cap ) {
		return $this->has_cap( null, $cap );
	}

	/**
	 * Whether actor can manage academy operations generally.
	 *
	 * @param int|null $actor_id Actor user ID (null = current user).
	 * @return bool
	 */
	public function can_manage_academy( $actor_id = null ) {
		return $this->has_cap( $actor_id, 'notan_manage_academy' ) || $this->has_cap( $actor_id, 'manage_options' );
	}

	/**
	 * Whether actor can inspect/execute migrations (strictly administrator-level).
	 *
	 * @param int|null $actor_id Actor user ID (null = current user).
	 * @return bool
	 */
	public function can_run_migrations( $actor_id = null ) {
		return $this->has_cap( $actor_id, 'notan_run_migrations' ) && $this->has_cap( $actor_id, 'manage_options' );
	}

	/**
	 * Whether actor can view audit logs.
	 *
	 * @param int|null $actor_id Actor user ID (null = current user).
	 * @return bool
	 */
	public function can_view_audit_logs( $actor_id = null ) {
		return $this->has_cap( $actor_id, 'notan_view_audit_logs' ) || $this->has_cap( $actor_id, 'manage_options' );
	}

	/**
	 * Whether actor can manage operational athlete subscriptions.
	 * Does NOT grant payment, refund, or financial reporting access.
	 *
	 * @param int|null $actor_id Actor user ID (null = current user).
	 * @return bool
	 */
	public function can_manage_subscriptions( $actor_id = null ) {
		return $this->has_cap( $actor_id, 'notan_manage_subscriptions' ) || $this->has_cap( $actor_id, 'manage_options' );
	}

	/**
	 * Whether actor can manage financial payments, refunds, and financial reports.
	 * Intentionally excludes `notan_manage_subscriptions`.
	 *
	 * @param int|null $actor_id Actor user ID (null = current user).
	 * @return bool
	 */
	public function can_manage_financials( $actor_id = null ) {
		return $this->has_cap( $actor_id, 'notan_manage_payments' )
			|| $this->has_cap( $actor_id, 'notan_process_refunds' )
			|| $this->has_cap( $actor_id, 'notan_view_financial_reports' )
			|| $this->has_cap( $actor_id, 'notan_export_financial_reports' )
			|| $this->has_cap( $actor_id, 'manage_options' );
	}

	/**
	 * Determine whether a user should be routed to the Coach Dashboard by default.
	 *
	 * Administrators keep the default administrator dashboard policy unless they
	 * explicitly visit the Coach Dashboard page. For non-admin users, Coach access
	 * (`notan_view_coach_panel`) takes precedence over Athlete access so dual-role
	 * or converted Coach+Athlete accounts never fall through to the Athlete Dashboard.
	 *
	 * @param int|null $user_id Explicit user ID, or null for current user.
	 * @return bool
	 */
	public function should_route_to_coach_dashboard( $user_id = null ) {
		$uid = $this->resolve_user_id( $user_id );
		if ( $uid <= 0 ) {
			return false;
		}
		if ( $this->can_manage_academy( $uid ) ) {
			return false;
		}
		return $this->has_cap( $uid, 'notan_view_coach_panel' );
	}

	/**
	 * Whether actor can manage payments.
	 *
	 * @param int|null $actor_id Actor user ID (null = current user).
	 * @return bool
	 */
	public function can_manage_payments( $actor_id = null ) {
		return $this->has_cap( $actor_id, 'notan_manage_payments' ) || $this->has_cap( $actor_id, 'manage_options' );
	}

	/**
	 * Whether actor can process financial refunds.
	 *
	 * @param int|null $actor_id Actor user ID (null = current user).
	 * @return bool
	 */
	public function can_process_refunds( $actor_id = null ) {
		return $this->has_cap( $actor_id, 'notan_process_refunds' ) || $this->has_cap( $actor_id, 'manage_options' );
	}

	/**
	 * Whether actor can view financial reports.
	 *
	 * @param int|null $actor_id Actor user ID (null = current user).
	 * @return bool
	 */
	public function can_view_financial_reports( $actor_id = null ) {
		return $this->has_cap( $actor_id, 'notan_view_financial_reports' ) || $this->has_cap( $actor_id, 'manage_options' );
	}

	/**
	 * Determine if a coach user is directly assigned to an athlete across athletes, assignments, or classes.
	 *
	 * @param int $coach_user_id   WP User ID of the coach.
	 * @param int $athlete_user_id WP User ID of the athlete.
	 * @return bool
	 */
	public function is_coach_assigned_to_athlete( $coach_user_id, $athlete_user_id ) {
		global $wpdb;

		$coach_user_id   = absint( $coach_user_id );
		$athlete_user_id = absint( $athlete_user_id );
		if ( $coach_user_id <= 0 || $athlete_user_id <= 0 ) {
			return false;
		}

		$cache_key = "coach_athlete:{$coach_user_id}:{$athlete_user_id}";
		if ( isset( $this->ownership_cache[ $cache_key ] ) ) {
			return $this->ownership_cache[ $cache_key ];
		}

		$assigned = false;

		$athletes_t = Notan_Academy_Schema::table( 'athletes' );
		if ( $this->table_exists( $athletes_t ) ) {
			$match = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$athletes_t} WHERE user_id = %d AND coach_user_id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$athlete_user_id,
					$coach_user_id
				)
			);
			if ( $match > 0 ) {
				$assigned = true;
			}
		}

		if ( ! $assigned ) {
			$assign_t = Notan_Academy_Schema::table( 'athlete_assignments' );
			if ( $this->table_exists( $assign_t ) ) {
				$status_placeholders = implode( ', ', array_fill( 0, count( self::ACTIVE_ASSIGNMENT_STATUSES ), '%s' ) );
				$assign_params       = array_merge( array( $athlete_user_id, $coach_user_id ), self::ACTIVE_ASSIGNMENT_STATUSES );
				$match               = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT id FROM {$assign_t} WHERE user_id = %d AND coach_user_id = %d AND status IN ({$status_placeholders}) LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$assign_params
					)
				);
				if ( $match > 0 ) {
					$assigned = true;
				}
			}
		}

		if ( ! $assigned ) {
			$classes_t     = Notan_Academy_Schema::table( 'classes' );
			$enrollments_t = Notan_Academy_Schema::table( 'class_enrollments' );
			if ( $this->table_exists( $classes_t ) && $this->table_exists( $enrollments_t ) ) {
				$match = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT e.id FROM {$enrollments_t} e
						 INNER JOIN {$classes_t} c ON c.id = e.class_id
						 WHERE e.user_id = %d AND c.coach_user_id = %d AND e.status IN ('active', 'pending') LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$athlete_user_id,
						$coach_user_id
					)
				);
				if ( $match > 0 ) {
					$assigned = true;
				}
			}
		}

		if ( ! $assigned ) {
			$courses_t     = Notan_Academy_Schema::table( 'courses' );
			$course_enr_t  = Notan_Academy_Schema::table( 'course_enrollments' );
			if ( $this->table_exists( $courses_t ) && $this->table_exists( $course_enr_t ) ) {
				$match = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT e.id FROM {$course_enr_t} e
						 INNER JOIN {$courses_t} c ON c.id = e.course_id
						 WHERE e.user_id = %d AND c.coach_user_id = %d AND e.status IN ('active', 'pending', 'completed') LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$athlete_user_id,
						$coach_user_id
					)
				);
				if ( $match > 0 ) {
					$assigned = true;
				}
			}
		}

		$this->ownership_cache[ $cache_key ] = $assigned;
		return $assigned;
	}

	/**
	 * Whether actor can view an athlete's record.
	 *
	 * @param int $actor_id        Actor user ID.
	 * @param int $athlete_user_id Target athlete WP User ID.
	 * @return bool
	 */
	public function can_view_athlete( $actor_id, $athlete_user_id ) {
		$actor_id        = $this->resolve_user_id( $actor_id );
		$athlete_user_id = absint( $athlete_user_id );
		if ( $actor_id <= 0 || $athlete_user_id <= 0 ) {
			return false;
		}

		if ( $actor_id === $athlete_user_id && $this->has_cap( $actor_id, 'notan_view_athlete_panel' ) ) {
			return true;
		}

		if ( $this->has_cap( $actor_id, 'notan_manage_all_athletes' )
			|| $this->has_cap( $actor_id, 'notan_view_athletes_basic' )
			|| $this->has_cap( $actor_id, 'manage_options' ) ) {
			return true;
		}

		if ( $this->has_cap( $actor_id, 'notan_manage_assigned_athletes' ) ) {
			return $this->is_coach_assigned_to_athlete( $actor_id, $athlete_user_id );
		}

		return false;
	}

	/**
	 * Whether actor can edit an athlete's record within a specified scope (`self_profile`, `basic`, `medical`, `administrative`).
	 *
	 * @param int    $actor_id        Actor user ID.
	 * @param int    $athlete_user_id Target athlete WP User ID.
	 * @param string $scope           Edit scope.
	 * @return bool
	 */
	public function can_edit_athlete( $actor_id, $athlete_user_id, $scope = 'basic' ) {
		$actor_id        = $this->resolve_user_id( $actor_id );
		$athlete_user_id = absint( $athlete_user_id );
		$scope           = sanitize_key( (string) $scope );

		if ( $actor_id <= 0 || $athlete_user_id <= 0 ) {
			return false;
		}

		if ( ! in_array( $scope, self::ALLOWED_ATHLETE_EDIT_SCOPES, true ) ) {
			return false;
		}

		if ( 'self_profile' === $scope ) {
			if ( $actor_id !== $athlete_user_id ) {
				return false;
			}
			return $this->has_cap( $actor_id, 'notan_view_athlete_panel' ) || $this->has_cap( $actor_id, 'manage_options' );
		}

		if ( $this->has_cap( $actor_id, 'manage_options' ) ) {
			return true;
		}

		if ( 'medical' === $scope ) {
			if ( $this->has_cap( $actor_id, 'notan_manage_medical_notes' ) ) {
				return true;
			}
			// Coaches may view/update training-relevant health notes strictly for actively assigned athletes.
			if ( $this->has_cap( $actor_id, 'notan_manage_assigned_athletes' ) ) {
				return $this->is_coach_assigned_to_athlete( $actor_id, $athlete_user_id );
			}
			return false;
		}

		if ( 'administrative' === $scope ) {
			return $this->has_cap( $actor_id, 'notan_manage_all_athletes' );
		}

		if ( 'basic' === $scope ) {
			return $this->has_cap( $actor_id, 'notan_manage_all_athletes' ) || $this->has_cap( $actor_id, 'notan_edit_athletes_basic' );
		}

		return false;
	}

	/**
	 * Whether actor can manage a coach record (either admin/academy manager or the coach themselves for own profile).
	 *
	 * @param int $actor_id      Actor user ID.
	 * @param int $coach_user_id Linked WP user ID of the coach.
	 * @return bool
	 */
	public function can_manage_coach( $actor_id, $coach_user_id = 0 ) {
		$actor_id      = $this->resolve_user_id( $actor_id );
		$coach_user_id = absint( $coach_user_id );

		if ( $actor_id <= 0 ) {
			return false;
		}

		if ( $this->has_cap( $actor_id, 'notan_manage_coaches' ) || $this->has_cap( $actor_id, 'manage_options' ) ) {
			return true;
		}

		return $coach_user_id > 0 && $actor_id === $coach_user_id && $this->has_cap( $actor_id, 'notan_view_coach_panel' );
	}

	/**
	 * Whether actor can access/view an internal class management context.
	 *
	 * @param int $actor_id Actor user ID.
	 * @param int $class_id Class row ID.
	 * @return bool
	 */
	public function can_access_class( $actor_id, $class_id ) {
		global $wpdb;

		$actor_id = $this->resolve_user_id( $actor_id );
		$class_id = absint( $class_id );
		if ( $actor_id <= 0 || $class_id <= 0 ) {
			return false;
		}

		if ( $this->has_cap( $actor_id, 'notan_manage_classes' )
			|| $this->has_cap( $actor_id, 'notan_view_classes' )
			|| $this->has_cap( $actor_id, 'manage_options' ) ) {
			return true;
		}

		$classes_t = Notan_Academy_Schema::table( 'classes' );
		if ( $this->has_cap( $actor_id, 'notan_view_coach_panel' ) && $this->table_exists( $classes_t ) ) {
			$coach_uid = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT coach_user_id FROM {$classes_t} WHERE id = %d LIMIT 1", $class_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
			if ( $coach_uid === $actor_id ) {
				return true;
			}
		}

		$enrollments_t = Notan_Academy_Schema::table( 'class_enrollments' );
		if ( $this->has_cap( $actor_id, 'notan_view_own_classes' ) && $this->table_exists( $enrollments_t ) ) {
			$enrolled_id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$enrollments_t} WHERE class_id = %d AND user_id = %d AND status IN ('active', 'completed') LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$class_id,
					$actor_id
				)
			);
			if ( $enrolled_id > 0 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether actor can manage/edit a specific class.
	 *
	 * @param int $actor_id Actor user ID.
	 * @param int $class_id Class row ID.
	 * @return bool
	 */
	public function can_manage_class( $actor_id, $class_id ) {
		global $wpdb;

		$actor_id = $this->resolve_user_id( $actor_id );
		$class_id = absint( $class_id );
		if ( $actor_id <= 0 || $class_id <= 0 ) {
			return false;
		}

		if ( $this->has_cap( $actor_id, 'notan_manage_classes' ) || $this->has_cap( $actor_id, 'manage_options' ) ) {
			return true;
		}

		$classes_t = Notan_Academy_Schema::table( 'classes' );
		if ( $this->has_cap( $actor_id, 'notan_view_coach_panel' ) && $this->table_exists( $classes_t ) ) {
			$coach_uid = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT coach_user_id FROM {$classes_t} WHERE id = %d LIMIT 1", $class_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
			return $coach_uid === $actor_id;
		}

		return false;
	}

	/**
	 * Whether actor can access/view an internal native course management or study context.
	 *
	 * @param int $actor_id  Actor user ID.
	 * @param int $course_id Course row ID.
	 * @return bool
	 */
	public function can_access_course( $actor_id, $course_id ) {
		global $wpdb;

		$actor_id  = $this->resolve_user_id( $actor_id );
		$course_id = absint( $course_id );
		if ( $actor_id <= 0 || $course_id <= 0 ) {
			return false;
		}

		if ( $this->has_cap( $actor_id, 'notan_manage_classes' )
			|| $this->has_cap( $actor_id, 'notan_view_classes' )
			|| $this->has_cap( $actor_id, 'manage_options' ) ) {
			return true;
		}

		$courses_t = Notan_Academy_Schema::table( 'courses' );
		if ( $this->has_cap( $actor_id, 'notan_view_coach_panel' ) && $this->table_exists( $courses_t ) ) {
			$coach_uid = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT coach_user_id FROM {$courses_t} WHERE id = %d LIMIT 1", $course_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
			if ( $coach_uid === $actor_id ) {
				return true;
			}
		}

		$course_enr_t = Notan_Academy_Schema::table( 'course_enrollments' );
		if ( $this->has_cap( $actor_id, 'notan_view_own_classes' ) && $this->table_exists( $course_enr_t ) ) {
			$enrolled_id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$course_enr_t} WHERE course_id = %d AND user_id = %d AND status IN ('active', 'completed') LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$course_id,
					$actor_id
				)
			);
			if ( $enrolled_id > 0 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether actor can manage/edit a specific native course.
	 *
	 * @param int $actor_id  Actor user ID.
	 * @param int $course_id Course row ID.
	 * @return bool
	 */
	public function can_manage_course( $actor_id, $course_id ) {
		global $wpdb;

		$actor_id  = $this->resolve_user_id( $actor_id );
		$course_id = absint( $course_id );
		if ( $actor_id <= 0 || $course_id <= 0 ) {
			return false;
		}

		if ( $this->has_cap( $actor_id, 'notan_manage_classes' ) || $this->has_cap( $actor_id, 'manage_options' ) ) {
			return true;
		}

		$courses_t = Notan_Academy_Schema::table( 'courses' );
		if ( $this->has_cap( $actor_id, 'notan_view_coach_panel' ) && $this->table_exists( $courses_t ) ) {
			$coach_uid = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT coach_user_id FROM {$courses_t} WHERE id = %d LIMIT 1", $course_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
			return $coach_uid === $actor_id;
		}

		return false;
	}

	/**
	 * Whether actor can access a training program assignment (`wp_notan_athlete_assignments`).
	 *
	 * @param int $actor_id      Actor user ID.
	 * @param int $assignment_id Assignment row ID.
	 * @return bool
	 */
	public function can_access_assignment( $actor_id, $assignment_id ) {
		global $wpdb;

		$actor_id      = $this->resolve_user_id( $actor_id );
		$assignment_id = absint( $assignment_id );
		if ( $actor_id <= 0 || $assignment_id <= 0 ) {
			return false;
		}

		if ( $this->has_cap( $actor_id, 'notan_manage_all_athletes' ) || $this->has_cap( $actor_id, 'manage_options' ) ) {
			return true;
		}

		$assign_t = Notan_Academy_Schema::table( 'athlete_assignments' );
		if ( ! $this->table_exists( $assign_t ) ) {
			return false;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT user_id, coach_user_id, status FROM {$assign_t} WHERE id = %d LIMIT 1", $assignment_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		if ( ! $row ) {
			return false;
		}

		if ( (int) $row->user_id === $actor_id && $this->has_cap( $actor_id, 'notan_view_athlete_panel' ) ) {
			return true;
		}

		$row_status = isset( $row->status ) ? (string) $row->status : '';
		if ( (int) $row->coach_user_id === $actor_id
			&& $this->has_cap( $actor_id, 'notan_manage_assigned_athletes' )
			&& in_array( $row_status, self::ACTIVE_ASSIGNMENT_STATUSES, true ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Whether actor is authorized to record attendance / deduct session credits.
	 * Athletes are ALWAYS denied self-check-in / session deduction.
	 *
	 * @param int|null $actor_id      Actor user ID.
	 * @param int      $class_id      Optional class ID.
	 * @param int      $assignment_id Optional assignment ID.
	 * @param int      $course_id     Optional native course ID.
	 * @return bool
	 */
	public function can_record_attendance( $actor_id, $class_id = 0, $assignment_id = 0, $course_id = 0 ) {
		global $wpdb;

		$actor_id = $this->resolve_user_id( $actor_id );
		if ( $actor_id <= 0 || ! $this->has_cap( $actor_id, 'notan_manage_class_attendance' ) ) {
			return false;
		}

		if ( $this->has_cap( $actor_id, 'notan_manage_all_athletes' )
			|| $this->has_cap( $actor_id, 'notan_access_reception_desk' )
			|| $this->has_cap( $actor_id, 'manage_options' ) ) {
			return true;
		}

		$class_id      = absint( $class_id );
		$assignment_id = absint( $assignment_id );
		$course_id     = absint( $course_id );

		if ( $class_id > 0 ) {
			$classes_t = Notan_Academy_Schema::table( 'classes' );
			if ( $this->table_exists( $classes_t ) ) {
				$coach_uid = (int) $wpdb->get_var(
					$wpdb->prepare( "SELECT coach_user_id FROM {$classes_t} WHERE id = %d LIMIT 1", $class_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				);
				if ( $coach_uid === $actor_id ) {
					return true;
				}
			}
		}

		if ( $course_id > 0 ) {
			$courses_t = Notan_Academy_Schema::table( 'courses' );
			if ( $this->table_exists( $courses_t ) ) {
				$coach_uid = (int) $wpdb->get_var(
					$wpdb->prepare( "SELECT coach_user_id FROM {$courses_t} WHERE id = %d LIMIT 1", $course_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				);
				if ( $coach_uid === $actor_id ) {
					return true;
				}
			}
		}

		if ( $assignment_id > 0 ) {
			$assign_t = Notan_Academy_Schema::table( 'athlete_assignments' );
			if ( $this->table_exists( $assign_t ) ) {
				$status_placeholders = implode( ', ', array_fill( 0, count( self::ACTIVE_ASSIGNMENT_STATUSES ), '%s' ) );
				$assign_params       = array_merge( array( $assignment_id ), self::ACTIVE_ASSIGNMENT_STATUSES );
				$coach_uid           = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT coach_user_id FROM {$assign_t} WHERE id = %d AND status IN ({$status_placeholders}) LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$assign_params
					)
				);
				if ( $coach_uid === $actor_id ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Prevent unauthorized privilege/role escalation when assigning or removing academy roles.
	 *
	 * @param int    $actor_id    Actor user ID.
	 * @param string $target_role Target WordPress role slug.
	 * @return bool
	 */
	public function can_assign_role( $actor_id, $target_role ) {
		$actor_id    = $this->resolve_user_id( $actor_id );
		$target_role = sanitize_key( (string) $target_role );
		if ( $actor_id <= 0 || '' === $target_role ) {
			return false;
		}

		// Assigning administrator or academy manager requires explicit WP admin & promote_users privileges.
		if ( in_array( $target_role, array( RoleManager::ROLE_ADMINISTRATOR, RoleManager::ROLE_ACADEMY_MANAGER ), true ) ) {
			return $this->has_cap( $actor_id, 'manage_options' ) && $this->has_cap( $actor_id, 'promote_users' );
		}

		// Assigning staff/financial/content roles requires notan_manage_roles or administrator.
		if ( in_array( $target_role, array( RoleManager::ROLE_FINANCIAL_MANAGER, RoleManager::ROLE_CONTENT_MANAGER, RoleManager::ROLE_RECEPTION ), true ) ) {
			return $this->has_cap( $actor_id, 'notan_manage_roles' ) || $this->has_cap( $actor_id, 'manage_options' );
		}

		// Assigning coach or athlete is permitted for academy managers and administrators.
		if ( in_array( $target_role, array( RoleManager::ROLE_COACH, RoleManager::ROLE_ATHLETE ), true ) ) {
			return $this->can_manage_academy( $actor_id );
		}

		// Any other WP role requires promote_users.
		return $this->has_cap( $actor_id, 'promote_users' );
	}

	/**
	 * Authorize a capability check or return a standardized 403 WP_Error.
	 *
	 * @param bool   $allowed Result of permission evaluation.
	 * @param string $message Optional Persian error message.
	 * @return true|WP_Error
	 */
	public function authorize_or_wp_error( $allowed, $message = '' ) {
		if ( true === $allowed ) {
			return true;
		}

		return new WP_Error(
			'notan_forbidden',
			'' !== $message ? $message : __( 'شما مجوز انجام این عملیات را ندارید.', 'notan-academy' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Authorize or terminate an admin/HTTP request with 403.
	 *
	 * @param bool   $allowed Result of permission evaluation.
	 * @param string $message Optional error message.
	 * @return void
	 */
	public function authorize_or_die( $allowed, $message = '' ) {
		if ( true !== $allowed ) {
			wp_die(
				esc_html( '' !== $message ? $message : __( 'شما مجوز دسترسی به این بخش را ندارید.', 'notan-academy' ) ),
				esc_html__( 'عدم دسترسی', 'notan-academy' ),
				array( 'response' => 403 )
			);
		}
	}

	/**
	 * Flush per-request ownership and table-existence caches.
	 *
	 * @return void
	 */
	public function flush_cache() {
		$this->ownership_cache    = array();
		self::$table_exists_cache = array();
	}

	/**
	 * Check whether a table exists in the database (cached per request).
	 *
	 * @param string $table_name Full prefixed table name.
	 * @param bool   $refresh    Bypass request cache when true.
	 * @return bool
	 */
	private function table_exists( $table_name, $refresh = false ) {
		global $wpdb;

		if ( ! $refresh && isset( self::$table_exists_cache[ $table_name ] ) ) {
			return self::$table_exists_cache[ $table_name ];
		}

		$exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) === $table_name );
		self::$table_exists_cache[ $table_name ] = $exists;

		return $exists;
	}
}
