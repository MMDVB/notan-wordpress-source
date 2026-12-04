<?php
/**
 * Notan Academy — Core Plugin Singleton Orchestrator
 *
 * هماهنگ‌کننده مرکزی پلاگین Notan Academy (فازهای ۱ تا ۷):
 * - ثبت تمام مخازن داده (Repositories) و سرویس‌های دامنه در Container
 * - راه‌اندازی لایه‌های REST API، AJAX، CPT، Shortcodes و پنل مدیریت پیشخوان
 * - حفظ کامل رفتار سازگاری فاز ۱ و زمان‌بندی Cron بدون اجرای خودکار مهاجرت‌های افزایشی دیتابیس
 *
 * @package NotanAcademy
 * @since   1.0.0
 */

use NotanAcademy\API\AjaxController;
use NotanAcademy\API\RestApiController;
use NotanAcademy\Admin\AdminMenuController;
use NotanAcademy\Core\Container;
use NotanAcademy\Database\SchemaMigrationManager;
use NotanAcademy\Database\TransactionManager;
use NotanAcademy\Frontend\PostTypeRegistrar;
use NotanAcademy\Frontend\ShortcodeController;
use NotanAcademy\Repositories\AthleteRepository;
use NotanAcademy\Repositories\AthleteWorkoutRepository;
use NotanAcademy\Repositories\AttendanceRepository;
use NotanAcademy\Repositories\AuditLogRepository;
use NotanAcademy\Repositories\ClassRepository;
use NotanAcademy\Repositories\CoachRepository;
use NotanAcademy\Repositories\CourseEnrollmentRepository;
use NotanAcademy\Repositories\CourseRepository;
use NotanAcademy\Repositories\CourseSessionRepository;
use NotanAcademy\Repositories\EnrollmentRepository;
use NotanAcademy\Repositories\ExerciseRepository;
use NotanAcademy\Repositories\MessageRepository;
use NotanAcademy\Repositories\NotificationRepository;
use NotanAcademy\Repositories\PaymentRepository;
use NotanAcademy\Repositories\SportRepository;
use NotanAcademy\Repositories\SubscriptionPlanRepository;
use NotanAcademy\Repositories\SubscriptionRepository;
use NotanAcademy\Repositories\TrainingProgramRepository;
use NotanAcademy\Repositories\WaitlistRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\NonceGuard;
use NotanAcademy\Security\PermissionService;
use NotanAcademy\Security\RateLimiter;
use NotanAcademy\Services\AnalyticsService;
use NotanAcademy\Services\AthleteService;
use NotanAcademy\Services\AttendanceService;
use NotanAcademy\Services\AuthService;
use NotanAcademy\Services\ClassService;
use NotanAcademy\Services\CoachService;
use NotanAcademy\Services\CourseService;
use NotanAcademy\Services\EnrollmentService;
use NotanAcademy\Services\EntitlementService;
use NotanAcademy\Services\ExerciseLibraryService;
use NotanAcademy\Services\MessagingService;
use NotanAcademy\Services\NotificationService;
use NotanAcademy\Services\PaymentService;
use NotanAcademy\Services\RegistrationConfigService;
use NotanAcademy\Services\ReportService;
use NotanAcademy\Services\SettingsService;
use NotanAcademy\Services\SportService;
use NotanAcademy\Services\SubscriptionPlanService;
use NotanAcademy\Services\SubscriptionService;
use NotanAcademy\Services\TrainingProgramService;
use NotanAcademy\Services\UserManagementService;
use NotanAcademy\Services\WooCommerceIntegrationService;
use NotanAcademy\Services\WorkoutCustomizationService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Notan_Academy_Plugin {

	/** @var Notan_Academy_Plugin|null */
	private static $instance = null;

	/** @var Container */
	private $container;

	/** @var bool */
	private $booted = false;

	/** @var Notan_Academy_SMS_Manager */
	public $sms;

	/** @var Notan_Academy_Theme_Compat */
	public $theme_compat;

	/** @var Notan_Academy_System_Admin|null */
	public $system_admin = null;

	/** @var AdminMenuController|null */
	public $admin_menu = null;

	/** @var PermissionService */
	public $permissions;

	/** @var AuditLogger */
	public $audit;

	/** @var TransactionManager */
	public $transactions;

	/** @var NonceGuard */
	public $nonce_guard;

	/** @var RateLimiter */
	public $rate_limiter;

	/** @var SchemaMigrationManager */
	public $schema_migrations;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->container = new Container();
		$this->register_core_services();

		$this->permissions       = $this->container->get( 'permissions' );
		$this->audit             = $this->container->get( 'audit' );
		$this->transactions      = $this->container->get( 'transactions' );
		$this->nonce_guard       = $this->container->get( 'nonce_guard' );
		$this->rate_limiter      = $this->container->get( 'rate_limiter' );
		$this->schema_migrations = $this->container->get( 'schema_migrations' );
		$this->sms               = $this->container->get( 'sms' );
		$this->theme_compat      = $this->container->get( 'theme_compat' );

		add_action( 'plugins_loaded', array( $this, 'on_plugins_loaded' ) );
		add_action( 'init', array( $this, 'on_init' ), 5 );
	}

	/**
	 * Register all Phase 1–7 repositories, services, and controllers inside Container.
	 *
	 * @return void
	 */
	private function register_core_services() {
		// Core Infrastructure
		$this->container->singleton( 'transactions', static function () { return new TransactionManager(); } );
		$this->container->singleton( 'permissions', static function () { return new PermissionService(); } );
		$this->container->singleton( 'audit', static function () { return new AuditLogger(); } );
		$this->container->singleton( 'nonce_guard', static function ( Container $c ) { return new NonceGuard( $c->get( 'permissions' ) ); } );
		$this->container->singleton( 'rate_limiter', static function () { return new RateLimiter(); } );
		$this->container->singleton( 'schema_migrations', static function ( Container $c ) { return new SchemaMigrationManager( $c->get( 'audit' ) ); } );
		$this->container->singleton( 'sms', static function () { return new Notan_Academy_SMS_Manager(); } );
		$this->container->singleton( 'theme_compat', static function ( Container $c ) { return new Notan_Academy_Theme_Compat( $c->get( 'sms' ) ); } );

		// Repositories
		$this->container->singleton( 'sport_repo', static function () { return new SportRepository(); } );
		$this->container->singleton( 'athlete_repo', static function () { return new AthleteRepository(); } );
		$this->container->singleton( 'coach_repo', static function () { return new CoachRepository(); } );
		$this->container->singleton( 'class_repo', static function () { return new ClassRepository(); } );
		$this->container->singleton( 'course_repo', static function () { return new CourseRepository(); } );
		$this->container->singleton( 'course_session_repo', static function () { return new CourseSessionRepository(); } );
		$this->container->singleton( 'course_enrollment_repo', static function () { return new CourseEnrollmentRepository(); } );
		$this->container->singleton( 'enrollment_repo', static function () { return new EnrollmentRepository(); } );
		$this->container->singleton( 'waitlist_repo', static function () { return new WaitlistRepository(); } );
		$this->container->singleton( 'training_repo', static function () { return new TrainingProgramRepository(); } );
		$this->container->singleton( 'attendance_repo', static function () { return new AttendanceRepository(); } );
		$this->container->singleton( 'plan_repo', static function () { return new SubscriptionPlanRepository(); } );
		$this->container->singleton( 'subscription_repo', static function () { return new SubscriptionRepository(); } );
		$this->container->singleton( 'payment_repo', static function () { return new PaymentRepository(); } );
		$this->container->singleton( 'notification_repo', static function () { return new NotificationRepository(); } );
		$this->container->singleton( 'audit_repo', static function () { return new AuditLogRepository(); } );
		$this->container->singleton( 'exercise_repo', static function () { return new ExerciseRepository(); } );
		$this->container->singleton( 'athlete_workout_repo', static function () { return new AthleteWorkoutRepository(); } );
		$this->container->singleton( 'message_repo', static function () { return new MessageRepository(); } );

		// Phase 2–7 Domain Services
		$this->container->singleton( 'registration_config_service', static function ( Container $c ) {
			return new RegistrationConfigService( $c->get( 'permissions' ), $c->get( 'audit' ) );
		} );
		$this->container->singleton( 'sport_service', static function ( Container $c ) {
			return new SportService( $c->get( 'sport_repo' ), $c->get( 'permissions' ), $c->get( 'audit' ) );
		} );
		$this->container->singleton( 'athlete_service', static function ( Container $c ) {
			return new AthleteService( $c->get( 'athlete_repo' ), $c->get( 'permissions' ), $c->get( 'audit' ), $c->get( 'registration_config_service' ) );
		} );
		$this->container->singleton( 'coach_service', static function ( Container $c ) {
			return new CoachService( $c->get( 'coach_repo' ), $c->get( 'permissions' ), $c->get( 'audit' ) );
		} );
		$this->container->singleton( 'auth_service', static function ( Container $c ) {
			return new AuthService( $c->get( 'athlete_service' ), $c->get( 'rate_limiter' ), $c->get( 'audit' ), $c->get( 'sms' ), $c->get( 'registration_config_service' ) );
		} );
		$this->container->singleton( 'user_management_service', static function ( Container $c ) {
			return new UserManagementService( $c->get( 'permissions' ), $c->get( 'audit' ) );
		} );
		$this->container->singleton( 'class_service', static function ( Container $c ) {
			return new ClassService( $c->get( 'class_repo' ), $c->get( 'enrollment_repo' ), $c->get( 'permissions' ), $c->get( 'audit' ) );
		} );
		$this->container->singleton( 'course_service', static function ( Container $c ) {
			return new CourseService(
				$c->get( 'course_repo' ),
				$c->get( 'course_session_repo' ),
				$c->get( 'course_enrollment_repo' ),
				$c->get( 'transactions' ),
				$c->get( 'permissions' ),
				$c->get( 'audit' )
			);
		} );
		$this->container->singleton( 'enrollment_service', static function ( Container $c ) {
			return new EnrollmentService( $c->get( 'enrollment_repo' ), $c->get( 'class_repo' ), $c->get( 'waitlist_repo' ), $c->get( 'transactions' ), $c->get( 'permissions' ), $c->get( 'audit' ) );
		} );
		$this->container->singleton( 'training_service', static function ( Container $c ) {
			return new TrainingProgramService( $c->get( 'training_repo' ), $c->get( 'permissions' ), $c->get( 'audit' ) );
		} );
		$this->container->singleton( 'exercise_library_service', static function ( Container $c ) {
			return new ExerciseLibraryService( $c->get( 'exercise_repo' ), $c->get( 'permissions' ), $c->get( 'audit' ) );
		} );
		$this->container->singleton( 'workout_customization_service', static function ( Container $c ) {
			return new WorkoutCustomizationService( $c->get( 'athlete_workout_repo' ), $c->get( 'training_repo' ), $c->get( 'exercise_library_service' ), $c->get( 'permissions' ), $c->get( 'audit' ) );
		} );
		$this->container->singleton( 'messaging_service', static function ( Container $c ) {
			return new MessagingService( $c->get( 'message_repo' ), $c->get( 'permissions' ), $c->get( 'audit' ) );
		} );
		$this->container->singleton( 'attendance_service', static function ( Container $c ) {
			return new AttendanceService( $c->get( 'attendance_repo' ), $c->get( 'transactions' ), $c->get( 'permissions' ), $c->get( 'audit' ) );
		} );
		$this->container->singleton( 'plan_service', static function ( Container $c ) {
			return new SubscriptionPlanService( $c->get( 'plan_repo' ), $c->get( 'permissions' ), $c->get( 'audit' ) );
		} );
		$this->container->singleton( 'payment_service', static function ( Container $c ) {
			return new PaymentService( $c->get( 'payment_repo' ), $c->get( 'permissions' ), $c->get( 'audit' ) );
		} );
		$this->container->singleton( 'subscription_service', static function ( Container $c ) {
			return new SubscriptionService( $c->get( 'subscription_repo' ), $c->get( 'plan_repo' ), $c->get( 'payment_service' ), $c->get( 'transactions' ), $c->get( 'permissions' ), $c->get( 'audit' ) );
		} );
		$this->container->singleton( 'settings_service', static function ( Container $c ) {
			return new SettingsService( $c->get( 'permissions' ), $c->get( 'audit' ) );
		} );
		$this->container->singleton( 'entitlement_service', static function ( Container $c ) {
			return new EntitlementService( $c->get( 'subscription_repo' ), $c->get( 'plan_repo' ), $c->get( 'settings_service' ) );
		} );
		$this->container->singleton( 'wc_integration_service', static function ( Container $c ) {
			return new WooCommerceIntegrationService(
				$c->get( 'plan_service' ),
				$c->get( 'subscription_service' ),
				$c->get( 'enrollment_service' ),
				$c->get( 'class_repo' ),
				$c->get( 'payment_service' ),
				$c->get( 'subscription_repo' ),
				$c->get( 'payment_repo' ),
				$c->get( 'audit' ),
				$c->get( 'course_service' )
			);
		} );
		$this->container->singleton( 'notification_service', static function ( Container $c ) {
			return new NotificationService( $c->get( 'notification_repo' ), $c->get( 'sms' ), $c->get( 'settings_service' ), $c->get( 'audit' ) );
		} );
		$this->container->singleton( 'report_service', static function ( Container $c ) {
			return new ReportService( $c->get( 'permissions' ), $c->get( 'payment_service' ), $c->get( 'audit_repo' ) );
		} );
		$this->container->singleton( 'analytics_service', static function ( Container $c ) {
			return new AnalyticsService( $c->get( 'payment_service' ), $c->get( 'athlete_workout_repo' ) );
		} );

		// Controllers
		$this->container->singleton( 'rest_api', static function ( Container $c ) { return new RestApiController( $c ); } );
		$this->container->singleton( 'ajax', static function ( Container $c ) { return new AjaxController( $c ); } );
		$this->container->singleton( 'post_types', static function () { return new PostTypeRegistrar(); } );
		$this->container->singleton( 'shortcodes', static function ( Container $c ) { return new ShortcodeController( $c ); } );
	}

	public function container() {
		return $this->container;
	}

	public function on_plugins_loaded() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		load_plugin_textdomain( 'notan-academy', false, dirname( NOTAN_ACADEMY_BASENAME ) . '/languages' );

		$this->sms->init();
		$this->theme_compat->init();
		$this->container->get( 'wc_integration_service' )->init();
		$this->container->get( 'notification_service' )->init();
		$this->container->get( 'rest_api' )->init();
		$this->container->get( 'ajax' )->init();
		$this->container->get( 'post_types' )->init();
		$this->container->get( 'shortcodes' )->init();

		add_action( 'notan_academy_daily_subscription_check', array( $this->container->get( 'subscription_service' ), 'process_daily_expirations_and_reminders' ) );

		if ( is_admin() ) {
			$this->system_admin = new Notan_Academy_System_Admin( $this->sms );
			$this->container->instance( 'system_admin', $this->system_admin );
			$this->system_admin->init();

			$this->admin_menu = new AdminMenuController( $this->container );
			$this->container->instance( 'admin_menu', $this->admin_menu );
			$this->admin_menu->init();
		}
	}

	public function on_init() {
		if ( get_option( 'notan_academy_roles_version' ) !== NOTAN_ACADEMY_VERSION ) {
			Notan_Academy_Roles::register_roles_and_caps();
			update_option( 'notan_academy_roles_version', NOTAN_ACADEMY_VERSION );
		}

		if ( ! wp_next_scheduled( 'notan_academy_weekly_friday_reminder' ) ) {
			Notan_Academy_SMS_Manager::reschedule_friday_cron();
		}
	}
}
