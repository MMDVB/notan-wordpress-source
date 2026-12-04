<?php
/**
 * Notan Academy — AJAX Controller
 *
 * Handles frontend & admin AJAX actions safely using NonceGuard + PermissionService.
 * Replaces legacy insecure theme AJAX handlers and strictly blocks athlete self-deduction
 * of in-person session credits.
 *
 * @package NotanAcademy\API
 * @since   2.0.0
 */

namespace NotanAcademy\API;

use Notan_Academy_Jalali;
use NotanAcademy\Core\Container;
use NotanAcademy\Security\InputValidator;
use NotanAcademy\Security\NonceGuard;
use NotanAcademy\Security\PermissionService;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AjaxController {

	const NONCE_ACTION = 'notan_academy_ajax_nonce';

	private $container;
	private $permissions;
	private $nonce_guard;

	public function __construct( Container $container ) {
		$this->container   = $container;
		$this->permissions = $container->get( 'permissions' );
		$this->nonce_guard = $container->get( 'nonce_guard' );
	}

	/**
	 * Register plugin AJAX handlers (and secure aliases for decoupled theme UI).
	 *
	 * @return void
	 */
	public function init() {
		// Public auth endpoints
		add_action( 'wp_ajax_nopriv_notan_academy_login', array( $this, 'handle_login' ) );
		add_action( 'wp_ajax_nopriv_notan_academy_register', array( $this, 'handle_register' ) );
		add_action( 'wp_ajax_nopriv_notan_academy_send_otp', array( $this, 'handle_send_otp' ) );
		add_action( 'wp_ajax_nopriv_notan_academy_verify_otp', array( $this, 'handle_verify_otp' ) );
		add_action( 'wp_ajax_nopriv_notan_academy_password_reset_request', array( $this, 'handle_password_reset_request' ) );
		add_action( 'wp_ajax_nopriv_notan_academy_password_reset_complete', array( $this, 'handle_password_reset_complete' ) );

		// Authenticated dashboard / academy actions
		add_action( 'wp_ajax_notan_academy_update_profile', array( $this, 'handle_update_profile' ) );
		add_action( 'wp_ajax_notan_academy_save_health_profile', array( $this, 'handle_save_health_profile' ) );
		add_action( 'wp_ajax_notan_academy_enroll_class', array( $this, 'handle_enroll_class' ) );
		add_action( 'wp_ajax_notan_academy_cancel_enrollment', array( $this, 'handle_cancel_enrollment' ) );
		add_action( 'wp_ajax_notan_academy_toggle_session', array( $this, 'handle_toggle_session' ) );
		add_action( 'wp_ajax_notan_academy_submit_weekly_report', array( $this, 'handle_submit_weekly_report' ) );
		add_action( 'wp_ajax_notan_academy_coach_reply_report', array( $this, 'handle_coach_reply_report' ) );
		add_action( 'wp_ajax_notan_academy_assign_program', array( $this, 'handle_assign_program' ) );
		add_action( 'wp_ajax_notan_academy_record_attendance', array( $this, 'handle_record_attendance' ) );
		add_action( 'wp_ajax_notan_academy_mark_notifications_read', array( $this, 'handle_mark_notifications_read' ) );

		// Workout customization & execution, exercise library, and messaging
		add_action( 'wp_ajax_notan_academy_get_athlete_workout', array( $this, 'handle_get_athlete_workout' ) );
		add_action( 'wp_ajax_notan_academy_save_workout_item', array( $this, 'handle_save_workout_item' ) );
		add_action( 'wp_ajax_notan_academy_delete_workout_item', array( $this, 'handle_delete_workout_item' ) );
		add_action( 'wp_ajax_notan_academy_log_workout_item', array( $this, 'handle_log_workout_item' ) );
		add_action( 'wp_ajax_notan_academy_set_assignment_status', array( $this, 'handle_set_assignment_status' ) );
		add_action( 'wp_ajax_notan_academy_get_thread', array( $this, 'handle_get_thread' ) );
		add_action( 'wp_ajax_notan_academy_send_message', array( $this, 'handle_send_message' ) );
		add_action( 'wp_ajax_notan_academy_save_exercise', array( $this, 'handle_save_exercise' ) );
		add_action( 'wp_ajax_notan_academy_delete_exercise', array( $this, 'handle_delete_exercise' ) );

		// Native Courses (v3.0.0)
		add_action( 'wp_ajax_notan_academy_enroll_course', array( $this, 'handle_enroll_course' ) );
		add_action( 'wp_ajax_notan_academy_cancel_course_enrollment', array( $this, 'handle_cancel_course_enrollment' ) );
		add_action( 'wp_ajax_notan_academy_complete_course_session', array( $this, 'handle_complete_course_session' ) );
		add_action( 'wp_ajax_notan_academy_save_course', array( $this, 'handle_save_course' ) );

		// Account Settings, Training Plans, Bulk Attendance & Coach Profile (v3.0.0 UI/UX)
		add_action( 'wp_ajax_notan_academy_update_account_settings', array( $this, 'handle_update_account_settings' ) );
		add_action( 'wp_ajax_notan_academy_save_training_plan', array( $this, 'handle_save_training_plan' ) );
		add_action( 'wp_ajax_notan_academy_record_bulk_attendance', array( $this, 'handle_record_bulk_attendance' ) );
		add_action( 'wp_ajax_notan_academy_get_roster', array( $this, 'handle_get_roster' ) );
		add_action( 'wp_ajax_notan_academy_save_coach_profile', array( $this, 'handle_save_coach_profile' ) );
	}

	private function verify_ajax_auth( $cap = '' ) {
		$ok = $this->nonce_guard->verify_ajax( self::NONCE_ACTION, 'nonce', $cap );
		if ( is_wp_error( $ok ) ) {
			// Support legacy `notan_dashboard_nonce` if submitted from a legacy view during transition.
			if ( is_user_logged_in() && ! empty( $_POST['nonce'] ) && wp_verify_nonce( sanitize_text_field( (string) wp_unslash( $_POST['nonce'] ) ), 'notan_dashboard_nonce' ) ) {
				if ( '' === $cap || $this->permissions->current_user_has_cap( $cap ) ) {
					return;
				}
			}
			wp_send_json_error( array( 'message' => $ok->get_error_message() ), 403 );
		}
	}

	private function verify_public_nonce() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['nonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			wp_send_json_error( array( 'message' => __( 'توکن امنیتی نامعتبر است. لطفاً صفحه را تازه‌سازی کنید.', 'notan-academy' ) ), 403 );
		}
	}

	public function handle_login() {
		$this->verify_public_nonce();
		$identifier = isset( $_POST['login'] )
			? sanitize_text_field( (string) wp_unslash( $_POST['login'] ) )
			: ( isset( $_POST['username'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['username'] ) ) : '' );
		$password   = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$remember   = ! empty( $_POST['remember'] );

		$res = $this->container->get( 'auth_service' )->login( $identifier, $password, $remember );
		if ( is_wp_error( $res ) ) {
			$this->send_result( $res );
			return;
		}
		$default_redirect = function_exists( 'notan_academy_get_dashboard_url' ) ? notan_academy_get_dashboard_url() : home_url( '/dashboard/' );
		$requested_redir  = isset( $_POST['redirect_to'] ) ? esc_url_raw( (string) wp_unslash( $_POST['redirect_to'] ) ) : '';
		$final_redirect   = ( '' !== $requested_redir && function_exists( 'wp_validate_redirect' ) ) ? wp_validate_redirect( $requested_redir, $default_redirect ) : $default_redirect;

		$this->send_result(
			array(
				'user_id'      => (int) $res->ID,
				'display_name' => (string) $res->display_name,
				'redirect_url' => $final_redirect,
				'message'      => __( 'ورود با موفقیت انجام شد. در حال انتقال به پنل...', 'notan-academy' ),
			)
		);
	}

	public function handle_register() {
		$this->verify_public_nonce();
		$res = $this->container->get( 'auth_service' )->register_athlete( wp_unslash( $_POST ) );
		if ( is_array( $res ) ) {
			$default_redirect    = function_exists( 'notan_academy_get_dashboard_url' ) ? notan_academy_get_dashboard_url() : home_url( '/dashboard/' );
			$requested_redir     = isset( $_POST['redirect_to'] ) ? esc_url_raw( (string) wp_unslash( $_POST['redirect_to'] ) ) : '';
			$res['redirect_url'] = ( '' !== $requested_redir && function_exists( 'wp_validate_redirect' ) ) ? wp_validate_redirect( $requested_redir, $default_redirect ) : $default_redirect;
			$res['message']      = __( 'ثبت‌نام با موفقیت انجام شد. در حال انتقال به پنل...', 'notan-academy' );
		}
		$this->send_result( $res );
	}

	public function handle_send_otp() {
		$this->verify_public_nonce();
		$mobile = isset( $_POST['mobile'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['mobile'] ) ) : '';
		$res    = $this->container->get( 'auth_service' )->send_login_otp( $mobile );
		$this->send_result( $res );
	}

	public function handle_verify_otp() {
		$this->verify_public_nonce();
		$mobile = isset( $_POST['mobile'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['mobile'] ) ) : '';
		$code   = isset( $_POST['code'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['code'] ) ) : '';
		$res    = $this->container->get( 'auth_service' )->verify_login_otp( $mobile, $code );
		if ( is_array( $res ) ) {
			$default_redirect    = function_exists( 'notan_academy_get_dashboard_url' ) ? notan_academy_get_dashboard_url() : home_url( '/dashboard/' );
			$requested_redir     = isset( $_POST['redirect_to'] ) ? esc_url_raw( (string) wp_unslash( $_POST['redirect_to'] ) ) : '';
			$res['redirect_url'] = ( '' !== $requested_redir && function_exists( 'wp_validate_redirect' ) ) ? wp_validate_redirect( $requested_redir, $default_redirect ) : $default_redirect;
		}
		$this->send_result( $res );
	}

	public function handle_password_reset_request() {
		$this->verify_public_nonce();
		$login = isset( $_POST['login'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['login'] ) ) : '';
		$res   = $this->container->get( 'auth_service' )->request_password_reset( $login );
		if ( true === $res ) {
			$this->send_result( array( 'message' => __( 'در صورت ثبت حساب با این مشخصات، لینک بازیابی رمز عبور به ایمیل شما ارسال شد.', 'notan-academy' ) ) );
			return;
		}
		$this->send_result( $res );
	}

	public function handle_password_reset_complete() {
		$this->verify_public_nonce();
		$login = isset( $_POST['login'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['login'] ) ) : '';
		$key   = isset( $_POST['key'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['key'] ) ) : '';
		$pass  = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$res   = $this->container->get( 'auth_service' )->complete_password_reset( $login, $key, $pass );
		if ( true === $res ) {
			$this->send_result( array( 'message' => __( 'رمز عبور جدید با موفقیت ثبت شد. اکنون می‌توانید وارد شوید.', 'notan-academy' ) ) );
			return;
		}
		$this->send_result( $res );
	}

	public function handle_update_profile() {
		$this->verify_ajax_auth();
		$target_uid = isset( $_POST['athlete_user_id'] ) ? absint( $_POST['athlete_user_id'] ) : get_current_user_id();
		$scope      = ( $target_uid === get_current_user_id() && ! $this->permissions->can_manage_academy( null ) ) ? 'self_profile' : 'basic';
		$res        = $this->container->get( 'athlete_service' )->update_athlete( $target_uid, wp_unslash( $_POST ), $scope );
		$this->send_result( $res );
	}

	public function handle_save_health_profile() {
		$this->verify_ajax_auth();
		$target_uid = isset( $_POST['athlete_user_id'] ) ? absint( $_POST['athlete_user_id'] ) : get_current_user_id();
		$scope      = ( $target_uid === get_current_user_id() ) ? 'self_profile' : 'medical';
		$payload    = wp_unslash( $_POST );
		$payload['health_profile_submitted'] = 1;
		$res        = $this->container->get( 'athlete_service' )->update_athlete( $target_uid, $payload, $scope );
		$this->send_result( $res );
	}

	public function handle_enroll_class() {
		$this->verify_ajax_auth();
		$class_id = isset( $_POST['class_id'] ) ? absint( $_POST['class_id'] ) : 0;
		$uid      = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : get_current_user_id();
		$res      = $this->container->get( 'enrollment_service' )->enroll_athlete( $class_id, $uid );
		$this->send_result( $res );
	}

	public function handle_cancel_enrollment() {
		$this->verify_ajax_auth();
		$eid = isset( $_POST['enrollment_id'] ) ? absint( $_POST['enrollment_id'] ) : 0;
		$res = $this->container->get( 'enrollment_service' )->cancel_enrollment( $eid );
		$this->send_result( $res );
	}

	public function handle_toggle_session() {
		$this->verify_ajax_auth();
		$aid = isset( $_POST['assignment_id'] ) ? absint( $_POST['assignment_id'] ) : 0;
		$sid = isset( $_POST['session_id'] ) ? absint( $_POST['session_id'] ) : 0;
		$res = $this->container->get( 'training_service' )->toggle_session_completion( $aid, $sid );
		$this->send_result( $res );
	}

	public function handle_submit_weekly_report() {
		$this->verify_ajax_auth();
		$file = isset( $_FILES['attachment'] ) ? $_FILES['attachment'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$res  = $this->container->get( 'training_service' )->submit_weekly_report( wp_unslash( $_POST ), $file );
		$this->send_result( $res );
	}

	public function handle_coach_reply_report() {
		$this->verify_ajax_auth();
		$rid    = isset( $_POST['report_id'] ) ? absint( $_POST['report_id'] ) : 0;
		$reply  = isset( $_POST['coach_reply'] ) ? (string) wp_unslash( $_POST['coach_reply'] ) : '';
		$status = isset( $_POST['review_status'] ) ? sanitize_key( (string) wp_unslash( $_POST['review_status'] ) ) : 'reviewed';
		$res    = $this->container->get( 'training_service' )->reply_to_weekly_report( $rid, $reply, $status );
		$this->send_result( $res );
	}

	public function handle_assign_program() {
		$this->verify_ajax_auth();
		$res = $this->container->get( 'training_service' )->assign_program( wp_unslash( $_POST ) );
		$this->send_result( $res );
	}

	public function handle_record_attendance() {
		$this->verify_ajax_auth();
		// AttendanceService::record_attendance() strictly blocks athletes & unauthorized coaches.
		$res = $this->container->get( 'attendance_service' )->record_attendance( wp_unslash( $_POST ) );
		$this->send_result( $res );
	}

	public function handle_mark_notifications_read() {
		$this->verify_ajax_auth();
		$nid = isset( $_POST['notification_id'] ) ? absint( $_POST['notification_id'] ) : 0;
		$this->container->get( 'notification_service' )->mark_read( get_current_user_id(), $nid );
		wp_send_json_success( array( 'marked' => true ) );
	}

	public function handle_get_athlete_workout() {
		$this->verify_ajax_auth();
		$aid    = isset( $_POST['assignment_id'] ) ? absint( $_POST['assignment_id'] ) : 0;
		$filter = isset( $_POST['filter'] ) ? sanitize_key( (string) wp_unslash( $_POST['filter'] ) ) : 'all';
		$svc    = $this->container->get( 'workout_customization_service' );
		$svc->ensure_assignment_snapshot( $aid );
		$this->send_result( $svc->get_athlete_workout( $aid, $filter ) );
	}

	public function handle_save_workout_item() {
		$this->verify_ajax_auth();
		$aid = isset( $_POST['assignment_id'] ) ? absint( $_POST['assignment_id'] ) : 0;
		$res = $this->container->get( 'workout_customization_service' )->save_athlete_workout_item( $aid, wp_unslash( $_POST ) );
		$this->send_result( $res );
	}

	public function handle_delete_workout_item() {
		$this->verify_ajax_auth();
		$aid = isset( $_POST['assignment_id'] ) ? absint( $_POST['assignment_id'] ) : 0;
		$iid = isset( $_POST['item_id'] ) ? absint( $_POST['item_id'] ) : 0;
		$res = $this->container->get( 'workout_customization_service' )->delete_athlete_workout_item( $aid, $iid );
		$this->send_result( $res );
	}

	public function handle_log_workout_item() {
		$this->verify_ajax_auth();
		$iid = isset( $_POST['item_id'] ) ? absint( $_POST['item_id'] ) : 0;
		$res = $this->container->get( 'workout_customization_service' )->log_item_performance( $iid, wp_unslash( $_POST ) );
		$this->send_result( $res );
	}

	public function handle_set_assignment_status() {
		$this->verify_ajax_auth();
		$aid = isset( $_POST['assignment_id'] ) ? absint( $_POST['assignment_id'] ) : 0;
		$act = isset( $_POST['status_action'] ) ? sanitize_key( (string) wp_unslash( $_POST['status_action'] ) ) : 'pause';
		$res = $this->container->get( 'workout_customization_service' )->set_assignment_status( $aid, $act );
		$this->send_result( $res );
	}

	public function handle_get_thread() {
		$this->verify_ajax_auth();
		$ath   = isset( $_POST['athlete_user_id'] ) ? absint( $_POST['athlete_user_id'] ) : 0;
		$coach = isset( $_POST['coach_user_id'] ) ? absint( $_POST['coach_user_id'] ) : 0;
		$res   = $this->container->get( 'messaging_service' )->get_thread( $ath, $coach );
		$this->send_result( $res );
	}

	public function handle_send_message() {
		$this->verify_ajax_auth();
		$file = isset( $_FILES['attachment'] ) ? $_FILES['attachment'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$res  = $this->container->get( 'messaging_service' )->send_message( wp_unslash( $_POST ), $file );
		$this->send_result( $res );
	}

	public function handle_save_exercise() {
		$this->verify_ajax_auth();
		$file = isset( $_FILES['media_file'] ) ? $_FILES['media_file'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$res  = $this->container->get( 'exercise_library_service' )->save_exercise( wp_unslash( $_POST ), $file );
		$this->send_result( $res );
	}

	public function handle_delete_exercise() {
		$this->verify_ajax_auth();
		$id  = isset( $_POST['exercise_id'] ) ? absint( $_POST['exercise_id'] ) : 0;
		$res = $this->container->get( 'exercise_library_service' )->delete_exercise( $id );
		$this->send_result( $res );
	}

	public function handle_enroll_course() {
		$this->verify_ajax_auth();
		$course_id = isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0;
		$uid       = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : get_current_user_id();
		$goal      = isset( $_POST['goal'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['goal'] ) ) : '';
		if ( isset( $_POST['consent'] ) && empty( $_POST['consent'] ) ) {
			wp_send_json_error( array( 'message' => __( 'تأیید مطالعه پیش‌نیازهای سلامت و قوانین آکادمی الزامی است.', 'notan-academy' ) ), 400 );
		}
		$res = $this->container->get( 'course_service' )->enroll_athlete( $course_id, $uid, 0, 'self_enroll' );
		if ( is_array( $res ) ) {
			if ( '' !== $goal && $uid > 0 && $course_id > 0 && function_exists( 'update_user_meta' ) ) {
				update_user_meta( $uid, '_notan_course_goal_' . $course_id, mb_substr( $goal, 0, 240 ) );
			}
			$res['message'] = __( 'ثبت‌نام شما در دوره با موفقیت انجام شد.', 'notan-academy' );
		}
		$this->send_result( $res );
	}

	public function handle_cancel_course_enrollment() {
		$this->verify_ajax_auth();
		$course_id = isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0;
		$uid       = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : get_current_user_id();
		$res       = $this->container->get( 'course_service' )->cancel_enrollment( $course_id, $uid );
		if ( is_array( $res ) ) {
			$res['message'] = __( 'ثبت‌نام دوره لغو شد.', 'notan-academy' );
		}
		$this->send_result( $res );
	}

	public function handle_complete_course_session() {
		$this->verify_ajax_auth();
		$course_id  = isset( $_POST['course_id'] ) ? absint( $_POST['course_id'] ) : 0;
		$session_id = isset( $_POST['session_id'] ) ? absint( $_POST['session_id'] ) : 0;
		$uid        = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : get_current_user_id();
		$completed  = isset( $_POST['completed'] ) ? (bool) absint( $_POST['completed'] ) : true;
		$res        = $this->container->get( 'course_service' )->mark_session_completed( $course_id, $session_id, $uid, $completed );
		$this->send_result( $res );
	}

	public function handle_save_course() {
		$this->verify_ajax_auth();
		$payload   = wp_unslash( $_POST );
		$course_id = isset( $payload['course_id'] ) ? absint( $payload['course_id'] ) : 0;
		$file      = isset( $_FILES['thumbnail_file'] ) ? $_FILES['thumbnail_file'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$svc       = $this->container->get( 'course_service' );
		$res       = $course_id > 0 ? $svc->update_course( $course_id, $payload, $file ) : $svc->create_course( $payload, $file );
		$this->send_result( $res );
	}

	public function handle_update_account_settings() {
		$this->verify_ajax_auth();
		$uid     = get_current_user_id();
		$payload = wp_unslash( $_POST );

		if ( isset( $payload['display_name'] ) ) {
			$display_name = InputValidator::sanitize_text( (string) $payload['display_name'], 120 );
			if ( '' === $display_name ) {
				wp_send_json_error( array( 'message' => __( 'نام نمایشی نمی‌تواند خالی باشد.', 'notan-academy' ) ), 400 );
			}
			wp_update_user(
				array(
					'ID'           => $uid,
					'display_name' => $display_name,
				)
			);
			$name_parts = preg_split( '/\s+/u', $display_name );
			$first_part = ! empty( $name_parts ) ? array_shift( $name_parts ) : $display_name;
			$last_part  = ! empty( $name_parts ) ? implode( ' ', $name_parts ) : '';
			$this->container->get( 'athlete_repo' )->update_where(
				array(
					'first_name' => $first_part,
					'last_name'  => $last_part,
					'updated_at' => current_time( 'mysql' ),
				),
				array( 'user_id' => $uid )
			);
		}

		$new_password = isset( $payload['new_password'] ) ? (string) $payload['new_password'] : '';
		if ( '' !== $new_password ) {
			$pw_ok = InputValidator::validate_password_strength( $new_password );
			if ( is_wp_error( $pw_ok ) ) {
				$this->send_result( $pw_ok );
			}
			wp_set_password( $new_password, $uid );
			if ( function_exists( 'wp_set_current_user' ) && function_exists( 'wp_set_auth_cookie' ) ) {
				wp_set_current_user( $uid );
				wp_set_auth_cookie( $uid, true );
			}
		}

		if ( ! empty( $payload['notify_prefs_submitted'] ) ) {
			$prefs = array(
				'sms_weekly_reminder' => ! empty( $payload['sms_weekly_reminder'] ) ? 1 : 0,
				'notify_coach_reply'  => ! empty( $payload['notify_coach_reply'] ) ? 1 : 0,
				'sms_expiry_reminder' => ! empty( $payload['sms_expiry_reminder'] ) ? 1 : 0,
			);
			update_user_meta( $uid, '_notan_notify_prefs', $prefs );
		}

		wp_send_json_success( array( 'message' => __( 'تنظیمات حساب و ترجیحات اعلان با موفقیت ذخیره شد.', 'notan-academy' ) ) );
	}

	public function handle_save_training_plan() {
		$this->verify_ajax_auth();
		$payload   = wp_unslash( $_POST );
		$source_id = isset( $payload['source_plan_id'] ) ? absint( $payload['source_plan_id'] ) : 0;
		$svc       = $this->container->get( 'training_service' );
		if ( $source_id > 0 ) {
			$new_title = isset( $payload['title'] ) ? (string) $payload['title'] : '';
			$res       = $svc->duplicate_program( $source_id, $new_title );
		} else {
			$res = $svc->create_program( $payload );
		}
		if ( ! is_wp_error( $res ) ) {
			wp_send_json_success( array( 'plan_id' => (int) $res, 'message' => __( 'برنامه تمرینی با موفقیت ثبت شد.', 'notan-academy' ) ) );
		}
		$this->send_result( $res );
	}

	public function handle_get_roster() {
		$this->verify_ajax_auth();
		$target = isset( $_POST['target'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['target'] ) ) : '';
		$actor  = get_current_user_id();
		$rows   = array();

		if ( 0 === strpos( $target, 'class_' ) ) {
			$class_id = absint( substr( $target, 6 ) );
			if ( ! $this->permissions->can_record_attendance( $actor, $class_id, 0, 0 ) ) {
				wp_send_json_error( array( 'message' => __( 'مجوز مشاهده لیست این کلاس را ندارید.', 'notan-academy' ) ), 403 );
			}
			$rows = $this->container->get( 'enrollment_repo' )->list_for_class( $class_id, 'active' );
		} elseif ( 0 === strpos( $target, 'course_' ) ) {
			$course_id = absint( substr( $target, 7 ) );
			if ( ! $this->permissions->can_record_attendance( $actor, 0, 0, $course_id ) ) {
				wp_send_json_error( array( 'message' => __( 'مجوز مشاهده لیست این دوره را ندارید.', 'notan-academy' ) ), 403 );
			}
			$rows = $this->container->get( 'course_enrollment_repo' )->list_for_course( $course_id, 'active' );
		}

		$roster = array();
		foreach ( $rows as $r ) {
			$uid = (int) ( $r->user_id ?? 0 );
			if ( $uid <= 0 ) {
				continue;
			}
			$roster[] = array(
				'user_id'      => $uid,
				'display_name' => (string) ( $r->display_name ?: $r->user_login ?: '#' . $uid ),
			);
		}
		wp_send_json_success( array( 'items' => $roster ) );
	}

	public function handle_record_bulk_attendance() {
		$this->verify_ajax_auth();
		$target       = isset( $_POST['target'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['target'] ) ) : '';
		$session_date = isset( $_POST['session_date'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['session_date'] ) ) : wp_date( 'Y-m-d' );
		$statuses     = isset( $_POST['rows'] ) && is_array( $_POST['rows'] ) ? wp_unslash( $_POST['rows'] ) : array();
		if ( empty( $statuses ) ) {
			wp_send_json_error( array( 'message' => __( 'حداقل یک ورزشکار برای ثبت حضور انتخاب کنید.', 'notan-academy' ) ), 400 );
		}

		$class_id  = 0 === strpos( $target, 'class_' ) ? absint( substr( $target, 6 ) ) : 0;
		$course_id = 0 === strpos( $target, 'course_' ) ? absint( substr( $target, 7 ) ) : 0;
		$att_svc   = $this->container->get( 'attendance_service' );
		$saved     = 0;
		$skipped   = 0;

		foreach ( $statuses as $uid => $status ) {
			$res = $att_svc->record_attendance(
				array(
					'athlete_user_id' => absint( $uid ),
					'class_id'        => $class_id,
					'course_id'       => $course_id,
					'session_date'    => $session_date,
					'status'          => sanitize_key( (string) $status ),
				)
			);
			if ( is_wp_error( $res ) ) {
				if ( 'notan_forbidden' === $res->get_error_code() ) {
					$this->send_result( $res );
				}
				++$skipped;
			} else {
				++$saved;
			}
		}

		wp_send_json_success(
			array(
				'saved'   => $saved,
				'skipped' => $skipped,
				'message' => sprintf( __( 'حضور %1$s ورزشکار ثبت شد (%2$s مورد تکراری نادیده گرفته شد).', 'notan-academy' ), Notan_Academy_Jalali::to_persian_digits( $saved ), Notan_Academy_Jalali::to_persian_digits( $skipped ) ),
			)
		);
	}

	public function handle_save_coach_profile() {
		$this->verify_ajax_auth();
		$uid       = get_current_user_id();
		$coach_row = $this->container->get( 'coach_repo' )->find_by_user_id( $uid );
		$coach_id  = $coach_row ? (int) $coach_row->id : 0;
		if ( $coach_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'پرونده مربی متصل به حساب شما یافت نشد.', 'notan-academy' ) ), 404 );
		}

		$payload = wp_unslash( $_POST );
		$avail   = array();
		if ( ! empty( $payload['avail_days'] ) && is_array( $payload['avail_days'] ) ) {
			$froms = is_array( $payload['avail_from'] ?? null ) ? $payload['avail_from'] : array();
			$tos   = is_array( $payload['avail_to'] ?? null ) ? $payload['avail_to'] : array();
			foreach ( $payload['avail_days'] as $idx => $day ) {
				$day_s = sanitize_key( (string) $day );
				if ( '' !== $day_s ) {
					$avail[] = array(
						'day'  => $day_s,
						'from' => InputValidator::sanitize_text( (string) ( $froms[ $idx ] ?? '16:00' ), 20 ),
						'to'   => InputValidator::sanitize_text( (string) ( $tos[ $idx ] ?? '20:00' ), 20 ),
					);
				}
			}
			$payload['availability'] = $avail;
		}

		$res = $this->container->get( 'coach_service' )->update_coach( $coach_id, $payload );
		if ( ! is_wp_error( $res ) ) {
			$res['message'] = __( 'پروفایل و برنامه حضور مربی با موفقیت ذخیره شد.', 'notan-academy' );
		}
		$this->send_result( $res );
	}

	private function send_result( $res ) {
		if ( is_wp_error( $res ) ) {
			$data   = $res->get_error_data();
			$status = ( is_array( $data ) && ! empty( $data['status'] ) ) ? (int) $data['status'] : 400;
			wp_send_json_error( array( 'message' => $res->get_error_message(), 'code' => $res->get_error_code() ), $status );
		}
		wp_send_json_success( $res );
	}
}
