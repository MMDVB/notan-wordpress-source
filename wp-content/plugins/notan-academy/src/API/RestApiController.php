<?php
/**
 * Notan Academy — REST API Controller (`notan-academy/v1`)
 *
 * Exposes all academy endpoints with strict permission_callback, NonceGuard CSRF
 * protection for cookie-authenticated mutations, ownership checks, and clean JSON error mapping.
 *
 * @package NotanAcademy\API
 * @since   2.0.0
 */

namespace NotanAcademy\API;

use NotanAcademy\Core\Container;
use NotanAcademy\Security\NonceGuard;
use NotanAcademy\Security\PermissionService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RestApiController {

	const NAMESPACE_V1 = 'notan-academy/v1';

	private $container;
	private $permissions;
	private $nonce_guard;

	public function __construct( Container $container ) {
		$this->container   = $container;
		$this->permissions = $container->get( 'permissions' );
		$this->nonce_guard = $container->get( 'nonce_guard' );
	}

	/**
	 * Hook into WordPress REST API initialization.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register all REST routes under `notan-academy/v1`.
	 *
	 * @return void
	 */
	public function register_routes() {
		$ns = self::NAMESPACE_V1;

		// Public Auth
		register_rest_route( $ns, '/auth/login', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'auth_login' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( $ns, '/auth/register', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'auth_register' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( $ns, '/auth/otp/send', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'auth_otp_send' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( $ns, '/auth/otp/verify', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'auth_otp_verify' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( $ns, '/auth/password-reset/request', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'auth_password_reset_request' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( $ns, '/auth/password-reset/complete', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'auth_password_reset_complete' ),
			'permission_callback' => '__return_true',
		) );

		// Sports
		register_rest_route( $ns, '/sports', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'get_sports' ), 'permission_callback' => '__return_true' ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'create_sport' ), 'permission_callback' => array( $this, 'can_manage_sports_cb' ) ),
		) );
		register_rest_route( $ns, '/sports/(?P<id>\d+)', array(
			array( 'methods' => 'PUT,PATCH', 'callback' => array( $this, 'update_sport' ), 'permission_callback' => array( $this, 'can_manage_sports_cb' ) ),
			array( 'methods' => 'DELETE', 'callback' => array( $this, 'delete_sport' ), 'permission_callback' => array( $this, 'can_manage_sports_cb' ) ),
		) );

		// Athletes
		register_rest_route( $ns, '/athletes', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'list_athletes' ), 'permission_callback' => array( $this, 'logged_in_cb' ) ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'create_athlete' ), 'permission_callback' => array( $this, 'can_manage_athletes_cb' ) ),
		) );
		register_rest_route( $ns, '/athletes/(?P<id>\d+)', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'get_athlete' ), 'permission_callback' => array( $this, 'logged_in_cb' ) ),
			array( 'methods' => 'PUT,PATCH,POST', 'callback' => array( $this, 'update_athlete' ), 'permission_callback' => array( $this, 'logged_in_cb' ) ),
		) );

		// Coaches
		register_rest_route( $ns, '/coaches', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'get_coaches' ), 'permission_callback' => '__return_true' ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'create_coach' ), 'permission_callback' => array( $this, 'can_manage_academy_cb' ) ),
		) );
		register_rest_route( $ns, '/coaches/(?P<id>\d+)', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'get_coach' ), 'permission_callback' => '__return_true' ),
			array( 'methods' => 'PUT,PATCH', 'callback' => array( $this, 'update_coach' ), 'permission_callback' => array( $this, 'logged_in_cb' ) ),
		) );

		// Classes & Enrollments
		register_rest_route( $ns, '/classes', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'get_classes' ), 'permission_callback' => '__return_true' ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'create_class' ), 'permission_callback' => array( $this, 'can_manage_classes_cb' ) ),
		) );
		register_rest_route( $ns, '/classes/(?P<id>\d+)', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'get_class' ), 'permission_callback' => '__return_true' ),
			array( 'methods' => 'PUT,PATCH', 'callback' => array( $this, 'update_class' ), 'permission_callback' => array( $this, 'can_manage_classes_cb' ) ),
			array( 'methods' => 'DELETE', 'callback' => array( $this, 'delete_class' ), 'permission_callback' => array( $this, 'can_manage_classes_cb' ) ),
		) );
		register_rest_route( $ns, '/classes/(?P<id>\d+)/enroll', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'enroll_class' ),
			'permission_callback' => array( $this, 'logged_in_cb' ),
		) );
		register_rest_route( $ns, '/enrollments/(?P<id>\d+)/cancel', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'cancel_enrollment' ),
			'permission_callback' => array( $this, 'logged_in_cb' ),
		) );

		// Native Courses, Syllabus Sessions, Enrollments & Progress (v3.0.0 — zero Tutor LMS dependency)
		register_rest_route( $ns, '/courses', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'get_courses' ), 'permission_callback' => '__return_true' ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'create_course' ), 'permission_callback' => array( $this, 'can_manage_classes_cb' ) ),
		) );
		register_rest_route( $ns, '/courses/(?P<id>\d+)', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'get_course' ), 'permission_callback' => '__return_true' ),
			array( 'methods' => 'PUT,PATCH', 'callback' => array( $this, 'update_course' ), 'permission_callback' => array( $this, 'can_manage_course_cb' ) ),
			array( 'methods' => 'DELETE', 'callback' => array( $this, 'delete_course' ), 'permission_callback' => array( $this, 'can_manage_course_cb' ) ),
		) );
		register_rest_route( $ns, '/courses/(?P<id>\d+)/sessions', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'get_course_sessions' ), 'permission_callback' => '__return_true' ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'create_course_session' ), 'permission_callback' => array( $this, 'can_manage_course_cb' ) ),
		) );
		register_rest_route( $ns, '/courses/(?P<id>\d+)/sessions/(?P<session_id>\d+)', array(
			array( 'methods' => 'PUT,PATCH', 'callback' => array( $this, 'update_course_session' ), 'permission_callback' => array( $this, 'can_manage_course_cb' ) ),
			array( 'methods' => 'DELETE', 'callback' => array( $this, 'delete_course_session' ), 'permission_callback' => array( $this, 'can_manage_course_cb' ) ),
		) );
		register_rest_route( $ns, '/courses/(?P<id>\d+)/enroll', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'enroll_course' ),
			'permission_callback' => array( $this, 'logged_in_cb' ),
		) );
		register_rest_route( $ns, '/courses/(?P<id>\d+)/cancel', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'cancel_course_enrollment' ),
			'permission_callback' => array( $this, 'logged_in_cb' ),
		) );
		register_rest_route( $ns, '/courses/(?P<id>\d+)/progress', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'complete_course_session' ),
			'permission_callback' => array( $this, 'logged_in_cb' ),
		) );
		register_rest_route( $ns, '/courses/(?P<id>\d+)/roster', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_course_roster' ),
			'permission_callback' => array( $this, 'can_manage_course_cb' ),
		) );
		register_rest_route( $ns, '/my-courses', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_my_courses' ),
			'permission_callback' => array( $this, 'logged_in_cb' ),
		) );

		// Training Programs, Session Progress & Weekly Reports
		register_rest_route( $ns, '/programs', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'list_programs' ), 'permission_callback' => array( $this, 'logged_in_cb' ) ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'create_program' ), 'permission_callback' => array( $this, 'logged_in_cb' ) ),
		) );
		register_rest_route( $ns, '/programs/(?P<id>\d+)/duplicate', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'duplicate_program' ),
			'permission_callback' => array( $this, 'logged_in_cb' ),
		) );
		register_rest_route( $ns, '/programs/assign', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'assign_program' ),
			'permission_callback' => array( $this, 'logged_in_cb' ),
		) );
		register_rest_route( $ns, '/programs/session-toggle', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'toggle_session' ),
			'permission_callback' => array( $this, 'logged_in_cb' ),
		) );
		register_rest_route( $ns, '/weekly-reports', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'list_weekly_reports' ), 'permission_callback' => array( $this, 'logged_in_cb' ) ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'submit_weekly_report' ), 'permission_callback' => array( $this, 'logged_in_cb' ) ),
		) );
		register_rest_route( $ns, '/weekly-reports/(?P<id>\d+)/reply', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'reply_weekly_report' ),
			'permission_callback' => array( $this, 'logged_in_cb' ),
		) );

		// Exercise Library
		register_rest_route( $ns, '/exercises', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'list_exercises' ), 'permission_callback' => array( $this, 'logged_in_cb' ) ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'save_exercise' ), 'permission_callback' => array( $this, 'can_manage_exercises_cb' ) ),
		) );
		register_rest_route( $ns, '/exercises/(?P<id>\d+)', array(
			'methods'             => 'DELETE',
			'callback'            => array( $this, 'delete_exercise' ),
			'permission_callback' => array( $this, 'can_manage_exercises_cb' ),
		) );

		// Per-Athlete Workout Customization & Execution
		register_rest_route( $ns, '/assignments/(?P<id>\d+)/workout', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_assignment_workout' ),
			'permission_callback' => array( $this, 'logged_in_cb' ),
		) );
		register_rest_route( $ns, '/assignments/(?P<id>\d+)/workout/items', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'save_assignment_workout_item' ),
			'permission_callback' => array( $this, 'logged_in_cb' ),
		) );
		register_rest_route( $ns, '/assignments/(?P<id>\d+)/workout/items/(?P<item_id>\d+)', array(
			'methods'             => 'DELETE',
			'callback'            => array( $this, 'delete_assignment_workout_item' ),
			'permission_callback' => array( $this, 'logged_in_cb' ),
		) );
		register_rest_route( $ns, '/workout-items/(?P<id>\d+)/log', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'log_workout_item' ),
			'permission_callback' => array( $this, 'logged_in_cb' ),
		) );
		register_rest_route( $ns, '/assignments/(?P<id>\d+)/status', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'update_assignment_status' ),
			'permission_callback' => array( $this, 'logged_in_cb' ),
		) );

		// Student-Coach Private Messaging
		register_rest_route( $ns, '/messages/thread', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'get_message_thread' ), 'permission_callback' => array( $this, 'logged_in_cb' ) ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'send_thread_message' ), 'permission_callback' => array( $this, 'logged_in_cb' ) ),
		) );

		// Attendance (strictly denies athletes)
		register_rest_route( $ns, '/attendance', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'list_attendance' ), 'permission_callback' => array( $this, 'logged_in_cb' ) ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'record_attendance' ), 'permission_callback' => array( $this, 'can_attendance_cb' ) ),
		) );
		register_rest_route( $ns, '/attendance/(?P<id>\d+)', array(
			'methods'             => 'PUT,PATCH',
			'callback'            => array( $this, 'update_attendance' ),
			'permission_callback' => array( $this, 'can_attendance_cb' ),
		) );

		// Plans, Subscriptions & Payments
		register_rest_route( $ns, '/plans', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'get_plans' ), 'permission_callback' => '__return_true' ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'create_plan' ), 'permission_callback' => array( $this, 'can_manage_subscriptions_cb' ) ),
		) );
		register_rest_route( $ns, '/plans/(?P<id>\d+)', array(
			array( 'methods' => 'PUT,PATCH', 'callback' => array( $this, 'update_plan' ), 'permission_callback' => array( $this, 'can_manage_subscriptions_cb' ) ),
			array( 'methods' => 'DELETE', 'callback' => array( $this, 'delete_plan' ), 'permission_callback' => array( $this, 'can_manage_subscriptions_cb' ) ),
		) );
		register_rest_route( $ns, '/subscriptions', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'list_subscriptions' ), 'permission_callback' => array( $this, 'logged_in_cb' ) ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'activate_subscription' ), 'permission_callback' => array( $this, 'can_manage_subscriptions_cb' ) ),
		) );
		register_rest_route( $ns, '/subscriptions/(?P<id>\d+)/extend', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'extend_subscription' ),
			'permission_callback' => array( $this, 'can_manage_subscriptions_cb' ),
		) );
		register_rest_route( $ns, '/subscriptions/(?P<id>\d+)/status', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'change_subscription_status' ),
			'permission_callback' => array( $this, 'can_manage_subscriptions_cb' ),
		) );
		register_rest_route( $ns, '/payments', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'list_payments' ), 'permission_callback' => array( $this, 'logged_in_cb' ) ),
			array( 'methods' => 'POST', 'callback' => array( $this, 'record_payment' ), 'permission_callback' => array( $this, 'can_manage_payments_cb' ) ),
		) );
		register_rest_route( $ns, '/payments/(?P<id>\d+)/refund', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'refund_payment' ),
			'permission_callback' => array( $this, 'can_refund_cb' ),
		) );

		// Notifications, Reports, Analytics & Settings
		register_rest_route( $ns, '/notifications', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_notifications' ),
			'permission_callback' => array( $this, 'logged_in_cb' ),
		) );
		register_rest_route( $ns, '/notifications/read', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'mark_notifications_read' ),
			'permission_callback' => array( $this, 'logged_in_cb' ),
		) );
		register_rest_route( $ns, '/reports/(?P<key>[a-z0-9_]+)', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_report' ),
			'permission_callback' => array( $this, 'logged_in_cb' ),
		) );
		register_rest_route( $ns, '/analytics/overview', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_analytics' ),
			'permission_callback' => array( $this, 'can_manage_academy_cb' ),
		) );
		register_rest_route( $ns, '/settings', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'get_settings' ), 'permission_callback' => array( $this, 'can_manage_academy_cb' ) ),
			array( 'methods' => 'POST,PUT', 'callback' => array( $this, 'update_settings' ), 'permission_callback' => array( $this, 'can_manage_academy_cb' ) ),
		) );
		register_rest_route( $ns, '/config/schemas', array(
			array( 'methods' => 'GET', 'callback' => array( $this, 'get_config_schemas' ), 'permission_callback' => '__return_true' ),
			array( 'methods' => 'POST,PUT', 'callback' => array( $this, 'update_config_schemas' ), 'permission_callback' => array( $this, 'can_manage_academy_cb' ) ),
		) );
		register_rest_route( $ns, '/me/entitlement', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_my_entitlement' ),
			'permission_callback' => array( $this, 'logged_in_cb' ),
		) );
	}

	// =========================================================================
	// Permission Callbacks
	// =========================================================================

	public function logged_in_cb( WP_REST_Request $request ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		if ( in_array( $request->get_method(), array( 'POST', 'PUT', 'PATCH', 'DELETE' ), true ) ) {
			$nonce_ok = $this->nonce_guard->verify_rest_nonce( $request );
			if ( is_wp_error( $nonce_ok ) ) {
				return $nonce_ok;
			}
		}
		return true;
	}

	public function can_manage_academy_cb( WP_REST_Request $request ) {
		$base = $this->logged_in_cb( $request );
		return true === $base ? $this->permissions->can_manage_academy( null ) : $base;
	}

	public function can_manage_sports_cb( WP_REST_Request $request ) {
		$base = $this->logged_in_cb( $request );
		return true === $base ? ( $this->permissions->current_user_has_cap( 'notan_manage_sports' ) || $this->permissions->can_manage_academy( null ) ) : $base;
	}

	public function can_manage_athletes_cb( WP_REST_Request $request ) {
		$base = $this->logged_in_cb( $request );
		return true === $base ? ( $this->permissions->current_user_has_cap( 'notan_manage_all_athletes' ) || $this->permissions->can_manage_academy( null ) ) : $base;
	}

	public function can_manage_classes_cb( WP_REST_Request $request ) {
		$base = $this->logged_in_cb( $request );
		return true === $base ? ( $this->permissions->current_user_has_cap( 'notan_manage_classes' ) || $this->permissions->can_manage_academy( null ) ) : $base;
	}

	public function can_manage_course_cb( WP_REST_Request $request ) {
		$base = $this->logged_in_cb( $request );
		return true === $base ? $this->permissions->can_manage_course( null, absint( $request['id'] ) ) : $base;
	}

	public function can_attendance_cb( WP_REST_Request $request ) {
		$base = $this->logged_in_cb( $request );
		if ( true !== $base ) {
			return $base;
		}
		return $this->permissions->can_record_attendance(
			null,
			absint( $request->get_param( 'class_id' ) ),
			absint( $request->get_param( 'assignment_id' ) ),
			absint( $request->get_param( 'course_id' ) )
		);
	}

	public function can_manage_subscriptions_cb( WP_REST_Request $request ) {
		$base = $this->logged_in_cb( $request );
		return true === $base ? $this->permissions->can_manage_subscriptions( null ) : $base;
	}

	public function can_manage_payments_cb( WP_REST_Request $request ) {
		$base = $this->logged_in_cb( $request );
		return true === $base ? ( $this->permissions->can_manage_payments( null ) || $this->permissions->can_manage_academy( null ) ) : $base;
	}

	public function can_refund_cb( WP_REST_Request $request ) {
		$base = $this->logged_in_cb( $request );
		return true === $base ? $this->permissions->can_process_refunds( null ) : $base;
	}

	public function can_manage_exercises_cb( WP_REST_Request $request ) {
		$base = $this->logged_in_cb( $request );
		return true === $base ? ( $this->permissions->current_user_has_cap( 'notan_manage_training_plans' ) || $this->permissions->current_user_has_cap( 'notan_manage_training_templates' ) || $this->permissions->can_manage_academy( null ) ) : $base;
	}

	// =========================================================================
	// Endpoint Handlers
	// =========================================================================

	public function auth_login( WP_REST_Request $r ) {
		$params     = $r->get_params();
		$identifier = isset( $params['login'] ) ? (string) $params['login'] : ( isset( $params['username'] ) ? (string) $params['username'] : '' );
		$password   = isset( $params['password'] ) ? (string) $params['password'] : '';
		$remember   = ! empty( $params['remember'] );
		$res        = $this->container->get( 'auth_service' )->login( $identifier, $password, $remember );
		if ( is_wp_error( $res ) ) {
			return $this->respond( $res );
		}
		return $this->respond(
			array(
				'user_id'      => (int) $res->ID,
				'display_name' => (string) $res->display_name,
				'roles'        => array_values( (array) $res->roles ),
				'redirect_url' => function_exists( 'notan_academy_get_dashboard_url' ) ? notan_academy_get_dashboard_url() : home_url( '/dashboard/' ),
				'message'      => __( 'ورود با موفقیت انجام شد.', 'notan-academy' ),
			)
		);
	}
	public function auth_register( WP_REST_Request $r ) {
		$res = $this->container->get( 'auth_service' )->register_athlete( $r->get_params() );
		if ( is_array( $res ) ) {
			$res['redirect_url'] = function_exists( 'notan_academy_get_dashboard_url' ) ? notan_academy_get_dashboard_url() : home_url( '/dashboard/' );
			$res['message']      = __( 'ثبت‌نام با موفقیت انجام شد.', 'notan-academy' );
		}
		return $this->respond( $res, 201 );
	}
	public function auth_otp_send( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'auth_service' )->send_login_otp( (string) $r->get_param( 'mobile' ) ) );
	}
	public function auth_otp_verify( WP_REST_Request $r ) {
		$res = $this->container->get( 'auth_service' )->verify_login_otp( (string) $r->get_param( 'mobile' ), (string) $r->get_param( 'code' ) );
		if ( is_array( $res ) ) {
			$res['redirect_url'] = function_exists( 'notan_academy_get_dashboard_url' ) ? notan_academy_get_dashboard_url() : home_url( '/dashboard/' );
		}
		return $this->respond( $res );
	}
	public function auth_password_reset_request( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'auth_service' )->request_password_reset( (string) $r->get_param( 'login' ) ) );
	}
	public function auth_password_reset_complete( WP_REST_Request $r ) {
		return $this->respond(
			$this->container->get( 'auth_service' )->complete_password_reset(
				(string) $r->get_param( 'login' ),
				(string) $r->get_param( 'key' ),
				(string) $r->get_param( 'password' )
			)
		);
	}

	public function get_sports( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'sport_service' )->list_sports( $r->get_params() ) );
	}
	public function create_sport( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'sport_service' )->create_sport( $r->get_params() ), 201 );
	}
	public function update_sport( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'sport_service' )->update_sport( absint( $r['id'] ), $r->get_params() ) );
	}
	public function delete_sport( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'sport_service' )->archive_or_delete( absint( $r['id'] ) ) );
	}

	public function list_athletes( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'athlete_service' )->list_athletes( $r->get_params() ) );
	}
	public function create_athlete( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'athlete_service' )->create_athlete( $r->get_params() ), 201 );
	}
	public function get_athlete( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'athlete_service' )->get_athlete_profile( absint( $r['id'] ) ) );
	}
	public function update_athlete( WP_REST_Request $r ) {
		$scope = $r->get_param( 'scope' ) ? sanitize_key( (string) $r->get_param( 'scope' ) ) : 'basic';
		return $this->respond( $this->container->get( 'athlete_service' )->update_athlete( absint( $r['id'] ), $r->get_params(), $scope ) );
	}

	public function get_coaches( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'coach_service' )->get_public_directory( $r->get_params() ) );
	}
	public function get_coach( WP_REST_Request $r ) {
		$res = $this->container->get( 'coach_service' )->get_coach( absint( $r['id'] ), is_user_logged_in() );
		return $res ? $this->respond( $res ) : $this->respond( new WP_Error( 'not_found', __( 'مربی یافت نشد.', 'notan-academy' ), array( 'status' => 404 ) ) );
	}
	public function create_coach( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'coach_service' )->create_coach( $r->get_params() ), 201 );
	}
	public function update_coach( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'coach_service' )->update_coach( absint( $r['id'] ), $r->get_params() ) );
	}

	public function get_classes( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'class_service' )->get_public_catalog( $r->get_params() ) );
	}
	public function get_class( WP_REST_Request $r ) {
		$res = $this->container->get( 'class_service' )->get_class( absint( $r['id'] ) );
		return $res ? $this->respond( $res ) : $this->respond( new WP_Error( 'not_found', __( 'کلاس یافت نشد.', 'notan-academy' ), array( 'status' => 404 ) ) );
	}
	public function create_class( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'class_service' )->create_class( $r->get_params() ), 201 );
	}
	public function update_class( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'class_service' )->update_class( absint( $r['id'] ), $r->get_params() ) );
	}
	public function delete_class( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'class_service' )->archive_or_delete( absint( $r['id'] ) ) );
	}
	public function enroll_class( WP_REST_Request $r ) {
		$uid = $r->get_param( 'user_id' ) ? absint( $r->get_param( 'user_id' ) ) : get_current_user_id();
		return $this->respond( $this->container->get( 'enrollment_service' )->enroll_athlete( absint( $r['id'] ), $uid ) );
	}
	public function cancel_enrollment( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'enrollment_service' )->cancel_enrollment( absint( $r['id'] ) ) );
	}

	public function get_courses( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'course_service' )->get_public_catalog( $r->get_params() ) );
	}
	public function get_course( WP_REST_Request $r ) {
		$course = $this->container->get( 'course_service' )->get_course( absint( $r['id'] ), true );
		if ( ! $course ) {
			return $this->respond( new WP_Error( 'course_not_found', __( 'دوره آموزشی یافت نشد.', 'notan-academy' ), array( 'status' => 404 ) ) );
		}
		if ( 'published' !== (string) $course['status'] && ! $this->permissions->can_manage_course( null, absint( $r['id'] ) ) ) {
			return $this->respond( new WP_Error( 'notan_forbidden', __( 'این دوره در دسترس عمومی نیست.', 'notan-academy' ), array( 'status' => 403 ) ) );
		}
		return $this->respond( $course );
	}
	public function create_course( WP_REST_Request $r ) {
		$files = $r->get_file_params();
		$file  = isset( $files['thumbnail_file'] ) ? $files['thumbnail_file'] : null;
		return $this->respond( $this->container->get( 'course_service' )->create_course( $r->get_params(), $file ), 201 );
	}
	public function update_course( WP_REST_Request $r ) {
		$files = $r->get_file_params();
		$file  = isset( $files['thumbnail_file'] ) ? $files['thumbnail_file'] : null;
		return $this->respond( $this->container->get( 'course_service' )->update_course( absint( $r['id'] ), $r->get_params(), $file ) );
	}
	public function delete_course( WP_REST_Request $r ) {
		$hard = ! empty( $r->get_param( 'hard' ) );
		return $this->respond( $this->container->get( 'course_service' )->delete_or_archive_course( absint( $r['id'] ), $hard ) );
	}
	public function get_course_sessions( WP_REST_Request $r ) {
		$cid    = absint( $r['id'] );
		$course = $this->container->get( 'course_service' )->get_course( $cid, false );
		if ( ! $course ) {
			return $this->respond( new WP_Error( 'course_not_found', __( 'دوره آموزشی یافت نشد.', 'notan-academy' ), array( 'status' => 404 ) ) );
		}
		return $this->respond( $this->container->get( 'course_service' )->list_sessions( $cid ) );
	}
	public function create_course_session( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'course_service' )->add_session( absint( $r['id'] ), $r->get_params() ), 201 );
	}
	public function update_course_session( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'course_service' )->update_session( absint( $r['session_id'] ), $r->get_params() ) );
	}
	public function delete_course_session( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'course_service' )->delete_session( absint( $r['session_id'] ) ) );
	}
	public function enroll_course( WP_REST_Request $r ) {
		$uid = $r->get_param( 'user_id' ) ? absint( $r->get_param( 'user_id' ) ) : get_current_user_id();
		return $this->respond( $this->container->get( 'course_service' )->enroll_athlete( absint( $r['id'] ), $uid, 0, 'self_enroll' ), 201 );
	}
	public function cancel_course_enrollment( WP_REST_Request $r ) {
		$uid = $r->get_param( 'user_id' ) ? absint( $r->get_param( 'user_id' ) ) : get_current_user_id();
		return $this->respond( $this->container->get( 'course_service' )->cancel_enrollment( absint( $r['id'] ), $uid ) );
	}
	public function complete_course_session( WP_REST_Request $r ) {
		$uid       = $r->get_param( 'user_id' ) ? absint( $r->get_param( 'user_id' ) ) : get_current_user_id();
		$completed = $r->get_param( 'completed' );
		$is_done   = ( null === $completed ) ? true : (bool) $completed;
		return $this->respond(
			$this->container->get( 'course_service' )->mark_session_completed(
				absint( $r['id'] ),
				absint( $r->get_param( 'session_id' ) ),
				$uid,
				$is_done
			)
		);
	}
	public function get_course_roster( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'course_service' )->get_course_roster( absint( $r['id'] ) ) );
	}
	public function get_my_courses( WP_REST_Request $r ) {
		$uid = $r->get_param( 'user_id' ) ? absint( $r->get_param( 'user_id' ) ) : get_current_user_id();
		return $this->respond( $this->container->get( 'course_service' )->get_my_courses( $uid ) );
	}

	public function list_programs( WP_REST_Request $r ) {
		$repo = $this->container->get( 'training_repo' );
		if ( $this->permissions->can_manage_academy( null ) || $this->permissions->current_user_has_cap( 'notan_manage_training_plans' ) ) {
			return $this->respond( $repo->list_plans( $r->get_params() ) );
		}
		return $this->respond( $repo->list_assignments( array( 'user_id' => get_current_user_id() ) ) );
	}
	public function create_program( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'training_service' )->create_program( $r->get_params() ), 201 );
	}
	public function duplicate_program( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'training_service' )->duplicate_program( absint( $r['id'] ), (string) $r->get_param( 'title' ) ), 201 );
	}
	public function assign_program( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'training_service' )->assign_program( $r->get_params() ), 201 );
	}
	public function toggle_session( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'training_service' )->toggle_session_completion( absint( $r->get_param( 'assignment_id' ) ), absint( $r->get_param( 'session_id' ) ) ) );
	}
	public function list_weekly_reports( WP_REST_Request $r ) {
		$args = array();
		if ( ! $this->permissions->can_manage_academy( null ) && ! $this->permissions->current_user_has_cap( 'notan_view_coach_panel' ) ) {
			$args['user_id'] = get_current_user_id();
		} elseif ( ! $this->permissions->can_manage_academy( null ) ) {
			$args['coach_user_id'] = get_current_user_id();
		}
		return $this->respond( $this->container->get( 'training_service' )->list_weekly_reports( $args ) );
	}
	public function submit_weekly_report( WP_REST_Request $r ) {
		$files = $r->get_file_params();
		return $this->respond( $this->container->get( 'training_service' )->submit_weekly_report( $r->get_params(), isset( $files['attachment'] ) ? $files['attachment'] : null ), 201 );
	}
	public function reply_weekly_report( WP_REST_Request $r ) {
		$status = $r->get_param( 'review_status' ) ? (string) $r->get_param( 'review_status' ) : 'reviewed';
		return $this->respond( $this->container->get( 'training_service' )->reply_to_weekly_report( absint( $r['id'] ), (string) $r->get_param( 'coach_reply' ), $status ) );
	}

	public function list_exercises( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'exercise_library_service' )->list_exercises( $r->get_params() ) );
	}
	public function save_exercise( WP_REST_Request $r ) {
		$files = $r->get_file_params();
		return $this->respond( $this->container->get( 'exercise_library_service' )->save_exercise( $r->get_params(), isset( $files['media_file'] ) ? $files['media_file'] : null ), 201 );
	}
	public function delete_exercise( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'exercise_library_service' )->delete_exercise( absint( $r['id'] ) ) );
	}

	public function get_assignment_workout( WP_REST_Request $r ) {
		$aid    = absint( $r['id'] );
		$filter = $r->get_param( 'filter' ) ? (string) $r->get_param( 'filter' ) : 'all';
		$svc    = $this->container->get( 'workout_customization_service' );
		$svc->ensure_assignment_snapshot( $aid );
		return $this->respond( $svc->get_athlete_workout( $aid, $filter ) );
	}
	public function save_assignment_workout_item( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'workout_customization_service' )->save_athlete_workout_item( absint( $r['id'] ), $r->get_params() ), 201 );
	}
	public function delete_assignment_workout_item( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'workout_customization_service' )->delete_athlete_workout_item( absint( $r['id'] ), absint( $r['item_id'] ) ) );
	}
	public function log_workout_item( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'workout_customization_service' )->log_item_performance( absint( $r['id'] ), $r->get_params() ) );
	}
	public function update_assignment_status( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'workout_customization_service' )->set_assignment_status( absint( $r['id'] ), (string) $r->get_param( 'action' ) ) );
	}

	public function get_message_thread( WP_REST_Request $r ) {
		return $this->respond(
			$this->container->get( 'messaging_service' )->get_thread(
				absint( $r->get_param( 'athlete_user_id' ) ),
				absint( $r->get_param( 'coach_user_id' ) ),
				absint( $r->get_param( 'limit' ) ?: 100 )
			)
		);
	}
	public function send_thread_message( WP_REST_Request $r ) {
		$files = $r->get_file_params();
		return $this->respond( $this->container->get( 'messaging_service' )->send_message( $r->get_params(), isset( $files['attachment'] ) ? $files['attachment'] : null ), 201 );
	}

	public function list_attendance( WP_REST_Request $r ) {
		$args = $r->get_params();
		if ( ! $this->permissions->can_record_attendance( null, absint( $args['class_id'] ?? 0 ), absint( $args['assignment_id'] ?? 0 ), absint( $args['course_id'] ?? 0 ) ) ) {
			$args['athlete_user_id'] = get_current_user_id();
		}
		return $this->respond( $this->container->get( 'attendance_repo' )->list_records( $args ) );
	}
	public function record_attendance( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'attendance_service' )->record_attendance( $r->get_params() ), 201 );
	}
	public function update_attendance( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'attendance_service' )->update_attendance( absint( $r['id'] ), (string) $r->get_param( 'status' ), (string) $r->get_param( 'notes' ) ) );
	}

	public function get_plans( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'plan_service' )->get_public_plans( absint( $r->get_param( 'sport_id' ) ) ) );
	}
	public function create_plan( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'plan_service' )->create_plan( $r->get_params() ), 201 );
	}
	public function update_plan( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'plan_service' )->update_plan( absint( $r['id'] ), $r->get_params() ) );
	}
	public function delete_plan( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'plan_service' )->archive_or_delete( absint( $r['id'] ) ) );
	}

	public function list_subscriptions( WP_REST_Request $r ) {
		$args = $r->get_params();
		if ( ! $this->permissions->can_manage_subscriptions( null ) ) {
			$args['user_id'] = get_current_user_id();
		}
		return $this->respond( $this->container->get( 'subscription_service' )->list_subscriptions( $args ) );
	}
	public function activate_subscription( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'subscription_service' )->activate_subscription( $r->get_params() ), 201 );
	}
	public function extend_subscription( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'subscription_service' )->extend_subscription( absint( $r['id'] ), absint( $r->get_param( 'extra_days' ) ), absint( $r->get_param( 'extra_sessions' ) ), (string) $r->get_param( 'note' ) ) );
	}
	public function change_subscription_status( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'subscription_service' )->update_status( absint( $r['id'] ), (string) $r->get_param( 'status' ), (string) $r->get_param( 'reason' ) ) );
	}

	public function list_payments( WP_REST_Request $r ) {
		$args = $r->get_params();
		if ( ! $this->permissions->can_manage_financials( null ) && ! $this->permissions->can_manage_academy( null ) ) {
			$args['user_id'] = get_current_user_id();
		}
		return $this->respond( $this->container->get( 'payment_service' )->list_payments( $args ) );
	}
	public function record_payment( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'payment_service' )->record_payment( $r->get_params() ), 201 );
	}
	public function refund_payment( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'payment_service' )->process_refund( absint( $r['id'] ), absint( $r->get_param( 'refund_amount_toman' ) ), (string) $r->get_param( 'reason' ) ) );
	}

	public function get_notifications( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'notification_service' )->get_user_notifications( get_current_user_id() ) );
	}
	public function mark_notifications_read( WP_REST_Request $r ) {
		return $this->respond( array( 'updated' => $this->container->get( 'notification_service' )->mark_read( get_current_user_id(), absint( $r->get_param( 'id' ) ) ) ) );
	}

	public function get_report( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'report_service' )->generate( (string) $r['key'], $r->get_params() ) );
	}
	public function get_analytics() {
		return $this->respond( $this->container->get( 'analytics_service' )->get_academy_overview_kpis() );
	}
	public function get_settings() {
		return $this->respond( $this->container->get( 'settings_service' )->get_all() );
	}
	public function update_settings( WP_REST_Request $r ) {
		return $this->respond( $this->container->get( 'settings_service' )->update( $r->get_params() ) );
	}
	public function get_config_schemas() {
		$cfg = $this->container->get( 'registration_config_service' );
		return $this->respond(
			array(
				'registration_schema' => $cfg->get_form_schema(),
				'weekly_report_schema' => $cfg->get_report_schemas(),
			)
		);
	}
	public function update_config_schemas( WP_REST_Request $r ) {
		$cfg    = $this->container->get( 'registration_config_service' );
		$params = $r->get_params();
		$out    = array();
		if ( isset( $params['registration_schema'] ) && is_array( $params['registration_schema'] ) ) {
			$res = $cfg->update_form_schema( $params['registration_schema'] );
			if ( is_wp_error( $res ) ) {
				return $this->respond( $res );
			}
			$out['registration_schema'] = $res;
		}
		if ( isset( $params['weekly_report_schema'] ) && is_array( $params['weekly_report_schema'] ) ) {
			$res = $cfg->update_report_schemas( $params['weekly_report_schema'] );
			if ( is_wp_error( $res ) ) {
				return $this->respond( $res );
			}
			$out['weekly_report_schema'] = $res;
		}
		return $this->respond( $out );
	}
	public function get_my_entitlement( WP_REST_Request $r ) {
		$uid     = get_current_user_id();
		$svc     = $this->container->get( 'entitlement_service' );
		$eval    = $svc->evaluate_user_entitlement( $uid, absint( $r->get_param( 'sport_or_plan_id' ) ) );
		$eval['renewal_options'] = $svc->get_renewal_options();
		return $this->respond( $eval );
	}

	private function respond( $data, $status = 200 ) {
		if ( is_wp_error( $data ) ) {
			$err_data = $data->get_error_data();
			$code     = ( is_array( $err_data ) && ! empty( $err_data['status'] ) ) ? (int) $err_data['status'] : 400;
			return new WP_REST_Response(
				array(
					'success' => false,
					'code'    => $data->get_error_code(),
					'message' => $data->get_error_message(),
				),
				$code
			);
		}
		return new WP_REST_Response(
			array(
				'success' => true,
				'data'    => $data,
			),
			$status
		);
	}
}
