<?php
/**
 * Notan Academy — Enrollment Service (Phase 3)
 *
 * Implements transaction-safe seat reservation preventing overbooking
 * via TransactionManager + row locking, duplicate checks, waitlist enqueue,
 * and automatic waitlist promotion on cancellation.
 *
 * @package NotanAcademy\Services
 * @since   2.0.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Database\TransactionManager;
use NotanAcademy\Repositories\ClassRepository;
use NotanAcademy\Repositories\EnrollmentRepository;
use NotanAcademy\Repositories\WaitlistRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\PermissionService;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EnrollmentService {

	private $enrollments;
	private $classes;
	private $waitlist;
	private $transactions;
	private $permissions;
	private $audit;

	public function __construct(
		EnrollmentRepository $enrollments,
		ClassRepository $classes,
		WaitlistRepository $waitlist,
		TransactionManager $transactions,
		PermissionService $permissions,
		AuditLogger $audit
	) {
		$this->enrollments  = $enrollments;
		$this->classes      = $classes;
		$this->waitlist     = $waitlist;
		$this->transactions = $transactions;
		$this->permissions  = $permissions;
		$this->audit        = $audit;
	}

	/**
	 * Transaction-safe athlete class enrollment.
	 * Prevents race-condition overbooking using InnoDB FOR UPDATE lock on the class row.
	 *
	 * @param int  $class_id         Class ID.
	 * @param int  $athlete_user_id  Athlete WP user ID.
	 * @param int  $wc_order_id      Optional WooCommerce order ID.
	 * @param bool $join_waitlist    If true and class is full, add to waitlist instead of erroring.
	 * @return array<string, mixed>|WP_Error
	 */
	public function enroll_athlete( $class_id, $athlete_user_id, $wc_order_id = 0, $join_waitlist = true ) {
		global $wpdb;

		$actor_id        = get_current_user_id();
		$class_id        = absint( $class_id );
		$athlete_user_id = absint( $athlete_user_id );

		if ( $class_id <= 0 || $athlete_user_id <= 0 ) {
			return new WP_Error( 'invalid_enrollment_params', __( 'شناسه کلاس یا ورزشکار نامعتبر است.', 'notan-academy' ) );
		}

		$is_self = ( $actor_id > 0 && $actor_id === $athlete_user_id );
		$is_staff = $this->permissions->has_cap( $actor_id, 'notan_manage_enrollments' )
			|| $this->permissions->can_manage_academy( $actor_id );

		if ( ! $is_self && ! $is_staff ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز ثبت‌نام این ورزشکار در کلاس را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$result = $this->transactions->transactional(
			function () use ( $wpdb, $class_id, $athlete_user_id, $wc_order_id, $join_waitlist, $is_staff ) {
				$classes_t = $this->classes->table();
				$enr_t     = $this->enrollments->table();

				// Lock class row within transaction when InnoDB is running.
				$class_row = $wpdb->get_row(
					$wpdb->prepare( "SELECT * FROM {$classes_t} WHERE id = %d LIMIT 1 FOR UPDATE", $class_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				);
				if ( ! $class_row ) {
					$class_row = $this->classes->find_by_id( $class_id );
				}
				if ( ! $class_row ) {
					return new WP_Error( 'class_not_found', __( 'کلاس مورد نظر یافت نشد.', 'notan-academy' ) );
				}
				if ( 'archived' === (string) $class_row->status ) {
					return new WP_Error( 'class_archived', __( 'این کلاس بایگانی شده و امکان ثبت‌نام در آن وجود ندارد.', 'notan-academy' ) );
				}

				$cls_meta = get_option( 'notan_academy_class_meta_' . $class_id, array() );
				$cls_meta = is_array( $cls_meta ) ? $cls_meta : array();
				$deadline = isset( $class_row->registration_deadline ) ? (string) $class_row->registration_deadline : (string) ( $cls_meta['registration_deadline'] ?? '' );
				if ( ! $is_staff && '' !== $deadline ) {
					$dl_ts = strtotime( substr( $deadline, 0, 10 ) . ' 23:59:59' );
					if ( false !== $dl_ts && current_time( 'timestamp' ) > $dl_ts ) {
						return new WP_Error( 'registration_deadline_passed', __( 'مهلت ثبت‌نام در این کلاس به پایان رسیده است.', 'notan-academy' ) );
					}
				}

				if ( ! $is_staff ) {
					$req_raw = isset( $class_row->required_profile_fields_json ) ? (string) $class_row->required_profile_fields_json : (string) ( $cls_meta['required_profile_fields_json'] ?? '[]' );
					$req     = json_decode( $req_raw, true );
					if ( is_array( $req ) && in_array( 'medical_consent', $req, true ) && ! get_user_meta( $athlete_user_id, '_notan_medical_consent', true ) ) {
						return new WP_Error( 'medical_consent_required', __( 'پیش از ثبت‌نام در این کلاس، تایید رضایت‌نامه سلامت در پروفایل الزامی است.', 'notan-academy' ) );
					}
				}

				$existing = $this->enrollments->find_one_by( array( 'class_id' => $class_id, 'user_id' => $athlete_user_id ) );
				if ( $existing && in_array( (string) $existing->status, array( 'active', 'pending' ), true ) ) {
					return new WP_Error( 'already_enrolled', __( 'شما پیش‌تر در این کلاس ثبت‌نام کرده‌اید.', 'notan-academy' ) );
				}

				$capacity = (int) $class_row->capacity;
				$occupied = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$enr_t} WHERE class_id = %d AND status IN ('active', 'pending')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$class_id
					)
				);

				if ( $capacity > 0 && $occupied >= $capacity ) {
					if ( $join_waitlist ) {
						$pos = $this->waitlist->enqueue( $class_id, $athlete_user_id );
						return array(
							'waitlisted' => true,
							'position'   => $pos,
							'class_id'   => $class_id,
							'user_id'    => $athlete_user_id,
							'message'    => __( 'ظرفیت کلاس تکمیل است؛ درخواست شما در لیست انتظار ثبت شد.', 'notan-academy' ),
						);
					}
					return new WP_Error( 'class_full', __( 'ظرفیت این کلاس تکمیل شده است.', 'notan-academy' ) );
				}

				$sessions = max( 0, (int) $class_row->sessions_count );
				$now      = current_time( 'mysql' );
				if ( $existing ) {
					$this->enrollments->update(
						array(
							'wc_order_id'        => absint( $wc_order_id ),
							'status'             => 'active',
							'sessions_total'     => $sessions,
							'sessions_remaining' => $sessions,
							'enrolled_at'        => $now,
						),
						array( 'id' => (int) $existing->id )
					);
					$enr_id = (int) $existing->id;
				} else {
					$enr_id = $this->enrollments->insert(
						array(
							'class_id'           => $class_id,
							'user_id'            => $athlete_user_id,
							'wc_order_id'        => absint( $wc_order_id ),
							'status'             => 'active',
							'progress_percent'   => 0,
							'sessions_total'     => $sessions,
							'sessions_remaining' => $sessions,
							'enrolled_at'        => $now,
						)
					);
					if ( is_wp_error( $enr_id ) ) {
						return $enr_id;
					}
				}

				return array(
					'waitlisted'    => false,
					'enrollment_id' => (int) $enr_id,
					'class_id'      => $class_id,
					'user_id'       => $athlete_user_id,
					'status'        => 'active',
				);
			}
		);

		if ( ! is_wp_error( $result ) ) {
			$this->audit->log(
				! empty( $result['waitlisted'] ) ? 'class_waitlisted' : 'class_enrolled',
				'enrollment',
				(int) ( $result['enrollment_id'] ?? $class_id ),
				$result,
				$actor_id,
				'info'
			);
			do_action( 'notan_academy_athlete_enrolled', $result );
		}

		return $result;
	}

	/**
	 * Cancel an enrollment and automatically promote next waitlisted athlete if a seat frees up.
	 *
	 * @param int $enrollment_id Enrollment ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public function cancel_enrollment( $enrollment_id ) {
		$actor_id      = get_current_user_id();
		$enrollment_id = absint( $enrollment_id );
		$enr           = $this->enrollments->find_by_id( $enrollment_id );
		if ( ! $enr ) {
			return new WP_Error( 'enrollment_not_found', __( 'رکورد ثبت‌نام یافت نشد.', 'notan-academy' ) );
		}

		$is_owner = ( $actor_id > 0 && (int) $enr->user_id === $actor_id );
		$is_staff = $this->permissions->has_cap( $actor_id, 'notan_manage_enrollments' )
			|| $this->permissions->can_manage_academy( $actor_id );
		if ( ! $is_owner && ! $is_staff ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز لغو این ثبت‌نام را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$this->enrollments->update( array( 'status' => 'cancelled' ), array( 'id' => $enrollment_id ) );

		$promoted_user_id = $this->waitlist->pop_next_waiting( (int) $enr->class_id );
		$promoted_res     = null;
		if ( $promoted_user_id > 0 ) {
			$promoted_res = $this->enroll_athlete( (int) $enr->class_id, $promoted_user_id, 0, false );
		}

		$this->audit->log(
			'enrollment_cancelled',
			'enrollment',
			$enrollment_id,
			array( 'class_id' => (int) $enr->class_id, 'promoted_user_id' => $promoted_user_id ),
			$actor_id,
			'notice'
		);

		return array(
			'cancelled'        => true,
			'enrollment_id'    => $enrollment_id,
			'promoted_user_id' => $promoted_user_id,
			'promoted_result'  => $promoted_res,
		);
	}

	/**
	 * Resolve WooCommerce paid checkout URL for classes linked to a WC product.
	 *
	 * @param int $class_id Class ID.
	 * @return string|WP_Error Checkout URL or empty string if free.
	 */
	public function get_paid_enrollment_checkout_url( $class_id ) {
		$class = $this->classes->find_by_id( absint( $class_id ) );
		if ( ! $class ) {
			return new WP_Error( 'class_not_found', __( 'کلاس یافت نشد.', 'notan-academy' ) );
		}
		$wc_pid = (int) ( $class->wc_product_id ?? 0 );
		if ( $wc_pid <= 0 ) {
			return '';
		}
		return function_exists( 'wc_get_checkout_url' )
			? add_query_arg( 'add-to-cart', $wc_pid, wc_get_checkout_url() )
			: home_url( '/?add-to-cart=' . $wc_pid );
	}
}
