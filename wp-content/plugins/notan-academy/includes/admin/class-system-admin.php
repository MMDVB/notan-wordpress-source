<?php
/**
 * Notan Academy — Phase 1 System, Migration, Coach Linking & SMS Admin Pages
 *
 * پنل مدیریت پیشخوان وردپرس برای فاز ۱:
 * 1. وضعیت سیستم و ۱۶ جدول دیتابیس + وضعیت Migration و زمان‌بندی Cron
 * 2. مهاجرت کنترل‌شده داده‌های قالب (با Dry Run الزامی، پیش‌نمایش تعداد و تایید صریح مدیر + مقایسه قبل/بعد) و Import غیرمخرب Tutor LMS
 * 3. مدیریت اتصال مربیان (wp_notan_coaches) به حساب کاربری وردپرس (انتخاب کاربر موجود یا ساخت کاربر جدید با تایید صریح)
 * 4. پیکربندی زیرساخت پیامک Provider-based، زمان‌بندی دقیق جمعه‌ها و مشاهده لاگ پیامک‌ها
 *
 * @package NotanAcademy
 * @since   1.0.0
 */

use NotanAcademy\Admin\AdminLayout;
use NotanAcademy\Database\MigrationSnapshot;
use NotanAcademy\Database\MigrationVerifier;
use NotanAcademy\Database\SchemaMigrationManager;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\RoleManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Notan_Academy_System_Admin {

	/**
	 * نمونه مدیر پیامک.
	 *
	 * @var Notan_Academy_SMS_Manager
	 */
	private $sms_manager;

	/**
	 * نتیجه آخرین پیش‌نمایش مهاجرت قالب در درخواست فعلی.
	 *
	 * @var array<string, mixed>|null
	 */
	private $last_theme_dry_run = null;

	/**
	 * نتیجه آخرین پیش‌نمایش یا اجرای Tutor LMS Importer در درخواست فعلی.
	 *
	 * @var array<string, mixed>|null
	 */
	private $last_tutor_result = null;

	/**
	 * پیام خطای عملیات در درخواست فعلی.
	 *
	 * @var string
	 */
	private $admin_error = '';

	/**
	 * پیام موفقیت عملیات در درخواست فعلی.
	 *
	 * @var string
	 */
	private $admin_notice = '';

	/**
	 * نتیجه آخرین بررسی یکپارچگی MigrationVerifier در درخواست فعلی.
	 *
	 * @var array<string, mixed>|null
	 */
	private $last_verification = null;

	/**
	 * سازنده.
	 *
	 * @param Notan_Academy_SMS_Manager $sms_manager مدیر پیامک.
	 */
	public function __construct( Notan_Academy_SMS_Manager $sms_manager ) {
		$this->sms_manager = $sms_manager;
	}

	/**
	 * دریافت پیام خطای آخرین عملیات مدیریتی.
	 *
	 * @return string
	 */
	public function get_admin_error() {
		return $this->admin_error;
	}

	/**
	 * ثبت هوک‌های منو و پردازش فرم‌های پیشخوان.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'admin_notices', array( $this, 'render_missing_base_tables_notice' ) );
	}

	/**
	 * نمایش هشدار خواندنی در پیشخوان اگر جداول پایه ۱۶گانه هنوز روی نصب تازه ایجاد نشده باشند.
	 */
	public function render_missing_base_tables_notice() {
		if ( ! current_user_can( 'notan_run_migrations' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : '';
		if ( 'notan-academy-migrations' === $page ) {
			return;
		}
		if ( Notan_Academy_Schema::are_base_tables_ready() ) {
			return;
		}
		$url = admin_url( 'admin.php?page=notan-academy-migrations' );
		echo '<div class="notice notice-warning"><p>';
		echo esc_html__( 'آکادمی نوتان: برای جلوگیری از تغییر خودکار دیتابیس هنگام فعال‌سازی، برخی از ۱۶ جدول پایه هنوز ایجاد نشده‌اند. لطفاً از صفحه مهاجرت برای ایجاد یا همگام‌سازی صریح آن‌ها اقدام کنید.', 'notan-academy' );
		echo ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'مدیریت اسکیما و مهاجرت', 'notan-academy' ) . '</a></p></div>';
	}

	/**
	 * ثبت منوی اصلی آکادمی نوتان و زیرمنوهای فاز ۱.
	 */
	public function register_menus() {
		add_menu_page(
			__( 'آکادمی نوتان', 'notan-academy' ),
			__( 'آکادمی نوتان', 'notan-academy' ),
			'notan_manage_academy',
			'notan-academy',
			array( $this, 'render_overview_page' ),
			'dashicons-awards',
			26
		);

		add_submenu_page(
			'notan-academy',
			__( 'وضعیت سیستم و دیتابیس', 'notan-academy' ),
			__( 'وضعیت سیستم و دیتابیس', 'notan-academy' ),
			'notan_manage_academy',
			'notan-academy',
			array( $this, 'render_overview_page' )
		);

		add_submenu_page(
			'notan-academy',
			__( 'مهاجرت و مدیریت اسکیما', 'notan-academy' ),
			__( 'مهاجرت و مدیریت اسکیما', 'notan-academy' ),
			'notan_run_migrations',
			'notan-academy-migrations',
			array( $this, 'render_migrations_page' )
		);

		add_submenu_page(
			'notan-academy',
			__( 'اتصال مربیان', 'notan-academy' ),
			__( 'اتصال مربیان', 'notan-academy' ),
			'notan_manage_academy',
			'notan-academy-coaches',
			array( $this, 'render_coaches_page' )
		);

		add_submenu_page(
			'notan-academy',
			__( 'زیرساخت پیامک', 'notan-academy' ),
			__( 'زیرساخت پیامک', 'notan-academy' ),
			'notan_manage_sms',
			'notan-academy-sms',
			array( $this, 'render_sms_page' )
		);

		add_submenu_page(
			'notan-academy',
			__( 'لاگ ممیزی و امنیت', 'notan-academy' ),
			__( 'لاگ ممیزی و امنیت', 'notan-academy' ),
			'notan_view_audit_logs',
			'notan-academy-audit-logs',
			array( $this, 'render_audit_logs_page' )
		);
	}

	/**
	 * پردازش درخواست‌های POST امن با Nonce و بررسی سطح دسترسی.
	 */
	public function handle_actions() {
		if ( ! is_admin() || empty( $_POST['notan_academy_action'] ) ) {
			return;
		}
		$this->dispatch_post_action( $_POST, true );
	}

	/**
	 * اجرای یکپارچه اکشن‌های مدیریتی با بررسی مجوز، Nonce و تأیید صریح.
	 *
	 * @param array<string, mixed> $post_data           داده‌های ارسالی POST.
	 * @param bool                 $redirect_on_success آیا در صورت موفقیت ریدایرکت و خروج انجام شود؟
	 * @return mixed
	 */
	public function dispatch_post_action( array $post_data, $redirect_on_success = true ) {
		if ( empty( $post_data['notan_academy_action'] ) ) {
			return null;
		}

		$action = sanitize_key( (string) wp_unslash( $post_data['notan_academy_action'] ) );

		// ۱. پیش‌نمایش مهاجرت داده‌های قالب (Dry Run بدون تغییر)
		if ( 'theme_migration_dry_run' === $action ) {
			if ( ! current_user_can( 'notan_run_migrations' ) || ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'شما مجوز بررسی مهاجرت را ندارید.', 'notan-academy' ) );
			}
			check_admin_referer( 'notan_academy_migration_nonce' );
			$this->last_theme_dry_run = Notan_Academy_Migrator::run_all( true );
			return $this->last_theme_dry_run;
		}

		// ۲. اجرای واقعی مهاجرت داده‌ها (بدون DDL — نیازمند وجود ۱۶ جدول پایه، هر دو مجوز، Nonce و تأیید صریح)
		if ( 'run_full_migration' === $action ) {
			if ( ! current_user_can( 'notan_run_migrations' ) || ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'شما مجوز اجرای مهاجرت را ندارید.', 'notan-academy' ) );
			}
			check_admin_referer( 'notan_academy_migration_nonce' );

			if ( empty( $post_data['confirm_migration'] ) ) {
				$this->admin_error = __( 'برای اجرای Migration، ابتدا باید تیک «پیش‌نمایش را بررسی کردم و اجرای مهاجرت را تأیید می‌کنم» را فعال کنید.', 'notan-academy' );
				return new WP_Error( 'migration_confirmation_required', $this->admin_error );
			}

			$mig_res = Notan_Academy_Migrator::run_all( false );
			if ( is_wp_error( $mig_res ) ) {
				$this->admin_error = $mig_res->get_error_message();
				return $mig_res;
			}

			if ( $redirect_on_success ) {
				wp_safe_redirect( add_query_arg( array( 'page' => 'notan-academy-migrations', 'notan_msg' => 'migrated' ), admin_url( 'admin.php' ) ) );
				exit;
			}
			return $mig_res;
		}

		// ۲-ب. تنها مسیر مجاز و صریح نصب یا همگام‌سازی ۱۶ جدول پایه (۲.۰.۰) با تأیید مدیر کل
		if ( 'install_base_schema' === $action ) {
			if ( ! current_user_can( 'notan_run_migrations' ) || ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'تنها مدیر کل مجاز به ایجاد یا همگام‌سازی جداول پایه دیتابیس است.', 'notan-academy' ) );
			}
			check_admin_referer( 'notan_academy_base_schema_nonce' );

			if ( empty( $post_data['confirm_base_schema'] ) ) {
				$this->admin_error = __( 'برای ایجاد یا همگام‌سازی ۱۶ جدول پایه (۲.۰.۰)، ابتدا باید بکاپ گرفته و تیک تأیید صریح را فعال کنید.', 'notan-academy' );
				return new WP_Error( 'base_schema_confirmation_required', $this->admin_error );
			}

			$schema_res = Notan_Academy_Schema::install_or_upgrade( true );
			if ( is_wp_error( $schema_res ) ) {
				$this->admin_error = $schema_res->get_error_message();
				return $schema_res;
			}

			$logger = new AuditLogger();
			$logger->log( 'base_schema_installed', 'database_schema', NOTAN_ACADEMY_DB_VERSION, array(), null, 'notice' );
			if ( $redirect_on_success ) {
				wp_safe_redirect( add_query_arg( array( 'page' => 'notan-academy-migrations', 'notan_msg' => 'base_schema_installed' ), admin_url( 'admin.php' ) ) );
				exit;
			}
			return $schema_res;
		}

		// ۳. پیش‌نمایش یا اجرای Import غیرمخرب از Tutor LMS (با تأیید صریح مدیر)
		if ( 'tutor_import_dry_run' === $action || 'tutor_import_execute' === $action ) {
			if ( ! current_user_can( 'notan_run_migrations' ) ) {
				wp_die( esc_html__( 'شما مجوز اجرای Import را ندارید.', 'notan-academy' ) );
			}
			check_admin_referer( 'notan_academy_tutor_import_nonce' );
			$dry_run       = ( 'tutor_import_dry_run' === $action );
			$confirm_check = self::validate_tutor_import_confirmation( $_POST, $dry_run );
			if ( is_wp_error( $confirm_check ) ) {
				$this->admin_error = $confirm_check->get_error_message();
				return;
			}
			$this->last_tutor_result = Notan_Academy_Migrator::import_from_tutor_lms( $dry_run );
			if ( ! $dry_run ) {
				wp_safe_redirect( add_query_arg( array( 'page' => 'notan-academy-migrations', 'notan_msg' => 'tutor_imported' ), admin_url( 'admin.php' ) ) );
				exit;
			}
			return;
		}

		// ۴. تنظیم سیاست اتصال مربیان
		if ( 'save_coach_policy' === $action ) {
			if ( ! current_user_can( 'notan_manage_academy' ) ) {
				wp_die( esc_html__( 'شما مجوز تغییر سیاست مربیان را ندارید.', 'notan-academy' ) );
			}
			check_admin_referer( 'notan_academy_coach_policy_nonce' );
			Notan_Academy_Coach_Linker::set_multi_coach_user_policy( ! empty( $_POST['allow_multi_coach_user'] ) );
			wp_safe_redirect( add_query_arg( array( 'page' => 'notan-academy-coaches', 'notan_msg' => 'policy_saved' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// ۵. اتصال مربی به حساب کاربری موجود وردپرس
		if ( 'link_coach_existing_user' === $action ) {
			if ( ! current_user_can( 'notan_manage_academy' ) ) {
				wp_die( esc_html__( 'شما مجوز اتصال مربی را ندارید.', 'notan-academy' ) );
			}
			check_admin_referer( 'notan_academy_link_coach_nonce' );

			$coach_id = isset( $_POST['coach_id'] ) ? absint( $_POST['coach_id'] ) : 0;
			$user_id  = isset( $_POST['wp_user_id'] ) ? absint( $_POST['wp_user_id'] ) : 0;
			$res      = Notan_Academy_Coach_Linker::link_existing_user( $coach_id, $user_id );
			if ( is_wp_error( $res ) ) {
				$this->admin_error = $res->get_error_message();
				return;
			}
			wp_safe_redirect( add_query_arg( array( 'page' => 'notan-academy-coaches', 'notan_msg' => 'coach_linked' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// ۶. ساخت حساب کاربری جدید برای مربی (فقط با تأیید صریح مدیر)
		if ( 'create_coach_new_user' === $action ) {
			if ( ! current_user_can( 'notan_manage_academy' ) || ! current_user_can( 'create_users' ) ) {
				wp_die( esc_html__( 'شما مجوز ساخت حساب کاربری جدید را ندارید.', 'notan-academy' ) );
			}
			check_admin_referer( 'notan_academy_create_coach_user_nonce' );

			$coach_id  = isset( $_POST['coach_id'] ) ? absint( $_POST['coach_id'] ) : 0;
			$confirmed = ! empty( $_POST['confirm_create_user'] );
			$res       = Notan_Academy_Coach_Linker::create_and_link_user(
				$coach_id,
				array(
					'user_login'   => isset( $_POST['user_login'] ) ? (string) wp_unslash( $_POST['user_login'] ) : '',
					'user_email'   => isset( $_POST['user_email'] ) ? (string) wp_unslash( $_POST['user_email'] ) : '',
					'display_name' => isset( $_POST['display_name'] ) ? (string) wp_unslash( $_POST['display_name'] ) : '',
					'notify'       => ! empty( $_POST['notify_user'] ),
				),
				$confirmed
			);

			if ( is_wp_error( $res ) ) {
				$this->admin_error = $res->get_error_message();
				return;
			}
			wp_safe_redirect( add_query_arg( array( 'page' => 'notan-academy-coaches', 'notan_msg' => 'coach_created' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// ۷. قطع اتصال حساب کاربری مربی بدون حذف کاربر یا CPT
		if ( 'unlink_coach_user' === $action ) {
			if ( ! current_user_can( 'notan_manage_academy' ) ) {
				wp_die( esc_html__( 'شما مجوز قطع اتصال مربی را ندارید.', 'notan-academy' ) );
			}
			check_admin_referer( 'notan_academy_unlink_coach_nonce' );
			$coach_id = isset( $_POST['coach_id'] ) ? absint( $_POST['coach_id'] ) : 0;
			Notan_Academy_Coach_Linker::unlink_coach_user( $coach_id );
			wp_safe_redirect( add_query_arg( array( 'page' => 'notan-academy-coaches', 'notan_msg' => 'coach_unlinked' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// ۸. ذخیره تنظیمات پیامک و زمان‌بندی Cron جمعه‌ها
		if ( 'save_sms_settings' === $action ) {
			if ( ! current_user_can( 'notan_manage_sms' ) ) {
				wp_die( esc_html__( 'شما مجوز تغییر تنظیمات پیامک را ندارید.', 'notan-academy' ) );
			}
			check_admin_referer( 'notan_academy_sms_settings_nonce' );

			$raw_provider      = isset( $_POST['provider'] ) ? sanitize_key( (string) wp_unslash( $_POST['provider'] ) ) : 'null_log';
			$raw_days          = isset( $_POST['renewal_warning_days'] ) ? absint( $_POST['renewal_warning_days'] ) : 5;
			$raw_otp           = ! empty( $_POST['otp_enabled'] );
			$raw_friday_time   = isset( $_POST['friday_reminder_time'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['friday_reminder_time'] ) ) : '10:00';
			$raw_second_enable = ! empty( $_POST['friday_second_reminder_enabled'] );
			$raw_second_time   = isset( $_POST['friday_second_reminder_time'] ) ? sanitize_text_field( (string) wp_unslash( $_POST['friday_second_reminder_time'] ) ) : '18:00';
			$raw_events        = isset( $_POST['events'] ) && is_array( $_POST['events'] ) ? wp_unslash( $_POST['events'] ) : array();
			$raw_codes         = isset( $_POST['template_codes'] ) && is_array( $_POST['template_codes'] ) ? wp_unslash( $_POST['template_codes'] ) : array();

			$save_result = $this->sms_manager->update_settings(
				array(
					'provider'                       => $raw_provider,
					'renewal_warning_days'           => $raw_days,
					'otp_enabled'                    => $raw_otp,
					'friday_reminder_time'           => $raw_friday_time,
					'friday_second_reminder_enabled' => $raw_second_enable,
					'friday_second_reminder_time'    => $raw_second_time,
					'events'                         => $raw_events,
					'template_codes'                 => $raw_codes,
				)
			);

			if ( is_wp_error( $save_result ) ) {
				$this->admin_error = $save_result->get_error_message();
				return;
			}

			wp_safe_redirect( add_query_arg( array( 'page' => 'notan-academy-sms', 'notan_msg' => 'sms_saved' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// ۹. اجرای تاییدشده مهاجرت افزایشی ساختار دیتابیس (فقط با تأیید صریح مدیر کل)
		if ( 'execute_schema_migration' === $action ) {
			if ( ! current_user_can( 'notan_run_migrations' ) || ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'تنها مدیر کل مجاز به اجرای تغییرات ساختار دیتابیس است.', 'notan-academy' ) );
			}
			check_admin_referer( 'notan_academy_schema_migration_nonce' );

			if ( empty( $post_data['confirm_schema_migration'] ) ) {
				$this->admin_error = __( 'برای اجرای تغییر ساختار دیتابیس، ابتدا باید بکاپ کامل تهیه کرده و تیک تأیید صریح را فعال کنید.', 'notan-academy' );
				return new WP_Error( 'schema_confirmation_required', $this->admin_error );
			}

			$target_version = isset( $post_data['schema_version'] ) ? sanitize_text_field( (string) wp_unslash( $post_data['schema_version'] ) ) : '';
			if ( '' === $target_version ) {
				$this->admin_error = __( 'نسخه هدف مهاجرت اسکیما مشخص نشده است.', 'notan-academy' );
				return new WP_Error( 'missing_schema_version', $this->admin_error );
			}

			$manager = new SchemaMigrationManager( new AuditLogger() );
			$res     = $manager->execute( $target_version, true );
			$checked = self::validate_schema_migration_result( $res );
			if ( is_wp_error( $checked ) ) {
				$this->admin_error = $checked->get_error_message();
				return $checked;
			}

			if ( $redirect_on_success ) {
				wp_safe_redirect( add_query_arg( array( 'page' => 'notan-academy-migrations', 'notan_msg' => 'schema_upgraded' ), admin_url( 'admin.php' ) ) );
				exit;
			}
			return $checked;
		}

		// ۱۰. ثبت Snapshot دستی و اجرای راستی‌آزمایی یکپارچگی (Read-Only Verify)
		if ( 'capture_manual_snapshot' === $action || 'run_migration_verify' === $action ) {
			if ( ! current_user_can( 'notan_run_migrations' ) ) {
				wp_die( esc_html__( 'شما مجوز بررسی یا ثبت Snapshot ندارید.', 'notan-academy' ) );
			}
			check_admin_referer( 'notan_academy_snapshot_verify_nonce' );

			if ( 'capture_manual_snapshot' === $action ) {
				MigrationSnapshot::capture( 'manual_admin_snapshot', true );
				wp_safe_redirect( add_query_arg( array( 'page' => 'notan-academy-migrations', 'notan_msg' => 'snapshot_captured' ), admin_url( 'admin.php' ) ) );
				exit;
			}

			$this->last_verification = MigrationVerifier::verify_all();
			return;
		}
	}

	/**
	 * اعتبارسنجی تأیید صریح مدیر برای اجرای Import از Tutor LMS.
	 *
	 * @param array<string, mixed> $post_data داده‌های ارسالی فرم.
	 * @param bool                 $dry_run   آیا حالت پیش‌نمایش بدون تغییر است؟
	 * @return true|WP_Error
	 */
	public static function validate_tutor_import_confirmation( array $post_data, $dry_run ) {
		if ( ! $dry_run && empty( $post_data['confirm_tutor_import'] ) ) {
			return new WP_Error(
				'tutor_import_confirmation_required',
				__( 'برای اجرای Import از Tutor LMS، ابتدا باید تیک تأیید صریح را فعال کنید.', 'notan-academy' )
			);
		}
		return true;
	}

	/**
	 * بررسی نتیجه اجرای مهاجرت اسکیما برای جلوگیری از نمایش پیام موفقیت در صورت شکست dbDelta.
	 *
	 * @param mixed $res خروجی SchemaMigrationManager::execute().
	 * @return array<string, mixed>|WP_Error
	 */
	public static function validate_schema_migration_result( $res ) {
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( ! is_array( $res ) || empty( $res['applied'] ) ) {
			return new WP_Error(
				'schema_migration_failed',
				__( 'تغییر ساختار دیتابیس اعمال و تأیید نشد؛ لطفاً خطای SQL را بررسی کنید.', 'notan-academy' )
			);
		}
		return $res;
	}

	/**
	 * رندر صفحه اول: وضعیت کلی افزونه، دیتابیس ۱۶ جدولی، نقش‌ها و سازگاری با قالب.
	 */
	public function render_overview_page() {
		if ( ! current_user_can( 'notan_manage_academy' ) ) {
			return;
		}

		$tables         = Notan_Academy_Schema::inspect_tables();
		$env            = Notan_Academy_Theme_Compat::get_environment_status();
		$mig_state      = Notan_Academy_Migrator::get_state();
		$user_counts    = count_users();
		$avail_roles    = isset( $user_counts['avail_roles'] ) && is_array( $user_counts['avail_roles'] ) ? $user_counts['avail_roles'] : array();
		$athlete_cnt    = isset( $avail_roles[ Notan_Academy_Roles::ROLE_ATHLETE ] ) ? (int) $avail_roles[ Notan_Academy_Roles::ROLE_ATHLETE ] : 0;
		$coach_cnt      = isset( $avail_roles[ Notan_Academy_Roles::ROLE_COACH ] ) ? (int) $avail_roles[ Notan_Academy_Roles::ROLE_COACH ] : 0;
		$coach_role     = get_role( Notan_Academy_Roles::ROLE_COACH );
		$coach_isolated = $coach_role && ! $coach_role->has_cap( 'manage_options' ) && ! $coach_role->has_cap( 'manage_woocommerce' ) && ! $coach_role->has_cap( 'edit_shop_orders' );
		$next_friday_ts = wp_next_scheduled( 'notan_academy_weekly_friday_reminder' );
		$next_follow_ts = wp_next_scheduled( 'notan_academy_weekly_friday_followup' );

		$primary_action = current_user_can( 'notan_run_migrations' )
			? array(
				'label' => __( 'مهاجرت و مدیریت اسکیما', 'notan-academy' ),
				'url'   => admin_url( 'admin.php?page=notan-academy-migrations' ),
			)
			: array();

		AdminLayout::begin(
			array(
				'active_slug'    => 'notan-academy',
				'page_title'     => __( 'وضعیت سیستم و دیتابیس', 'notan-academy' ),
				'page_subtitle'  => __( 'پایش هسته افزونه، ۱۶ جدول دیتابیس، ایزولاسیون ۷ نقش، سازگاری قالب و زمان‌بندی Cron (بدون اجرای خودکار DDL)', 'notan-academy' ),
				'breadcrumb'     => __( 'وضعیت سیستم و دیتابیس', 'notan-academy' ),
				'primary_action' => $primary_action,
			)
		);
		?>
		<div class="notan-kpi-grid notan-kpi-grid--4">
			<div class="notan-kpi-card">
				<span class="notan-kpi-label"><?php esc_html_e( 'نسخه افزونه و دیتابیس', 'notan-academy' ); ?></span>
				<strong class="notan-kpi-value notan-ltr" style="font-size:18px;"><?php echo esc_html( sprintf( 'v%s · DB v%s', NOTAN_ACADEMY_VERSION, (string) $env['plugin_db_version'] ) ); ?></strong>
				<span class="notan-admin-greeting-sub">
					<?php
					echo ! empty( $mig_state['last_full_run'] )
						? esc_html( sprintf( __( 'آخرین Migration دستی: %s', 'notan-academy' ), Notan_Academy_Jalali::format_date( (string) $mig_state['last_full_run'], true ) ) )
						: esc_html__( 'وضعیت Migration: منتظر بررسی و تأیید مدیر', 'notan-academy' );
					?>
				</span>
			</div>
			<div class="notan-kpi-card">
				<span class="notan-kpi-label"><?php esc_html_e( 'سازگاری با قالب و افزونه‌ها', 'notan-academy' ); ?></span>
				<strong class="notan-kpi-value" style="font-size:17px;"><?php echo esc_html( (string) $env['active_theme_name'] ); ?></strong>
				<span class="notan-admin-greeting-sub">
					<?php echo $env['tutor_lms_active'] ? esc_html__( 'Tutor LMS فعال', 'notan-academy' ) : esc_html__( 'Tutor LMS غیرفعال', 'notan-academy' ); ?>
					·
					<?php echo $env['woocommerce_active'] ? esc_html__( 'WooCommerce فعال', 'notan-academy' ) : esc_html__( 'WooCommerce غیرفعال', 'notan-academy' ); ?>
				</span>
			</div>
			<div class="notan-kpi-card">
				<span class="notan-kpi-label"><?php esc_html_e( 'ورزشکاران و مربیان ایزوله', 'notan-academy' ); ?></span>
				<strong class="notan-kpi-value" style="font-size:18px;">
					<?php
					echo esc_html(
						sprintf(
							__( '%1$s ورزشکار / %2$s مربی', 'notan-academy' ),
							Notan_Academy_Jalali::to_persian_digits( $athlete_cnt ),
							Notan_Academy_Jalali::to_persian_digits( $coach_cnt )
						)
					);
					?>
				</strong>
				<div>
					<?php
					echo $coach_isolated
						? AdminLayout::status_badge( 'ok', __( 'ایزولاسیون مالی مربی تایید شده', 'notan-academy' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						: AdminLayout::status_badge( 'warn', __( 'نیازمند همگام‌سازی نقش مربی', 'notan-academy' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					?>
				</div>
			</div>
			<div class="notan-kpi-card notan-kpi-accent">
				<span class="notan-kpi-label"><?php esc_html_e( 'زمان‌بندی یادآور جمعه', 'notan-academy' ); ?></span>
				<strong class="notan-kpi-value notan-ltr" style="font-size:16px;"><?php echo esc_html( wp_timezone_string() ); ?></strong>
				<span class="notan-admin-greeting-sub">
					<?php
					echo $next_friday_ts
						? esc_html( __( 'اصلی: ', 'notan-academy' ) . Notan_Academy_Jalali::format_date( (int) $next_friday_ts, true ) )
						: esc_html__( 'اصلی: زمان‌بندی نشده', 'notan-academy' );
					?>
					·
					<?php
					echo $next_follow_ts
						? esc_html( __( 'مجدد: ', 'notan-academy' ) . Notan_Academy_Jalali::format_date( (int) $next_follow_ts, true ) )
						: esc_html__( 'مجدد: غیرفعال', 'notan-academy' );
					?>
				</span>
			</div>
		</div>

		<div class="notan-card">
			<div class="notan-card-head">
				<h2><?php esc_html_e( 'وضعیت ۱۶ جدول دیتابیس تحت مدیریت افزونه', 'notan-academy' ); ?></h2>
			</div>
			<div class="notan-table-wrap">
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'نام جدول', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'دسته معماری', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'وضعیت وجود در دیتابیس', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'تعداد رکوردهای واقعی', 'notan-academy' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $tables as $suffix => $info ) : ?>
							<tr>
								<td><code class="notan-ltr"><?php echo esc_html( $info['table'] ); ?></code></td>
								<td>
									<?php
									echo 'legacy_theme_table' === $info['group']
										? esc_html__( 'جدول میراثی قالب (حفظ‌شده)', 'notan-academy' )
										: esc_html__( 'جدول جدید معماری مستقل', 'notan-academy' );
									?>
								</td>
								<td>
									<?php
									echo $info['exists']
										? AdminLayout::status_badge( 'ok', __( 'فعال و آماده', 'notan-academy' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
										: AdminLayout::status_badge( 'error', __( 'ایجاد نشده', 'notan-academy' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									?>
								</td>
								<td><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $info['rows'] ) ); ?></strong></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>

		<?php $prepared_tables = Notan_Academy_Schema::inspect_prepared_tables(); ?>
		<div class="notan-card">
			<div class="notan-card-head">
				<h2><?php esc_html_e( 'جداول افزایشی آماده‌شده (در انتظار تأیید صریح مدیر)', 'notan-academy' ); ?></h2>
			</div>
			<div class="notan-table-wrap">
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'نام جدول', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'نسخه هدف اسکیما', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'وضعیت فعلی در دیتابیس', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'تعداد رکوردها', 'notan-academy' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $prepared_tables as $pinfo ) : ?>
							<tr>
								<td><code class="notan-ltr"><?php echo esc_html( $pinfo['table'] ); ?></code></td>
								<td><code class="notan-ltr"><?php echo esc_html( $pinfo['target_version'] ); ?></code></td>
								<td>
									<?php
									echo $pinfo['exists']
										? AdminLayout::status_badge( 'ok', __( 'اجرا و فعال شده', 'notan-academy' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
										: AdminLayout::status_badge( 'warn', __( 'آماده‌شده — اجرا نشده (نیازمند تأیید در صفحه مهاجرت)', 'notan-academy' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									?>
								</td>
								<td><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $pinfo['rows'] ) ); ?></strong></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>

		<div class="notan-card">
			<div class="notan-card-head">
				<h2><?php esc_html_e( 'وضعیت سیستم ۷ نقشی و ایزولاسیون دسترسی‌ها', 'notan-academy' ); ?></h2>
			</div>
			<div class="notan-table-wrap">
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'شناسه نقش', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'عنوان نقش', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'تعداد کاربران', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'وضعیت ایزولاسیون امنیتی', 'notan-academy' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<tr>
							<td><code class="notan-ltr">administrator</code></td>
							<td><?php esc_html_e( 'مدیر کل وردپرس', 'notan-academy' ); ?></td>
							<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( isset( $avail_roles['administrator'] ) ? (int) $avail_roles['administrator'] : 0 ) ); ?></td>
							<td><?php echo AdminLayout::status_badge( 'ok', __( 'دسترسی کامل', 'notan-academy' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
						</tr>
						<?php foreach ( RoleManager::get_role_definitions() as $rslug => $rdef ) : ?>
							<?php $isolated = RoleManager::is_role_properly_isolated( $rslug ); ?>
							<tr>
								<td><code class="notan-ltr"><?php echo esc_html( $rslug ); ?></code></td>
								<td><?php echo esc_html( $rdef['label'] ); ?></td>
								<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( isset( $avail_roles[ $rslug ] ) ? (int) $avail_roles[ $rslug ] : 0 ) ); ?></td>
								<td>
									<?php
									echo $isolated
										? AdminLayout::status_badge( 'ok', __( 'ایزوله و تایید شده', 'notan-academy' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
										: AdminLayout::status_badge( 'error', __( 'نیازمند همگام‌سازی', 'notan-academy' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
		<?php
		AdminLayout::end();
	}

	/**
	 * رندر صفحه دوم: پیش‌نمایش دقیق قبل از Migration، اجرای تاییدشده مهاجرت، مقایسه جدول‌ها و Tutor LMS Dry Run/Import.
	 */
	public function render_migrations_page() {
		if ( ! current_user_can( 'notan_run_migrations' ) ) {
			return;
		}

		$state   = Notan_Academy_Migrator::get_state();
		$preview = is_array( $this->last_theme_dry_run ) ? $this->last_theme_dry_run : Notan_Academy_Migrator::preview_theme_migration();
		$msg     = isset( $_GET['notan_msg'] ) ? sanitize_key( (string) wp_unslash( $_GET['notan_msg'] ) ) : '';

		$msg_map = array(
			'migrated'              => __( 'مهاجرت و یکپارچه‌سازی با تأیید صریح مدیر با موفقیت اجرا شد.', 'notan-academy' ),
			'tutor_imported'        => __( 'انتقال داده‌های Tutor LMS به جداول مستقل کلاس‌ها و ثبت‌نام‌ها با موفقیت انجام شد (بدون حذف یا تغییر در Tutor LMS).', 'notan-academy' ),
			'schema_upgraded'       => __( 'مهاجرت افزایشی ساختار دیتابیس با تأیید صریح شما با موفقیت اجرا شد.', 'notan-academy' ),
			'base_schema_installed' => __( 'جداول پایه ۱۶گانه (نسخه ۲.۰.۰) با تأیید صریح شما ایجاد و همگام‌سازی شدند.', 'notan-academy' ),
			'snapshot_captured'     => __( 'تصویر وضعیت (Snapshot) دیتابیس و نقش‌ها با موفقیت ثبت شد.', 'notan-academy' ),
		);
		$notice = ( '' !== $msg && isset( $msg_map[ $msg ] ) ) ? $msg_map[ $msg ] : $this->admin_notice;

		AdminLayout::begin(
			array(
				'active_slug'   => 'notan-academy-migrations',
				'page_title'    => __( 'مهاجرت و مدیریت اسکیما', 'notan-academy' ),
				'page_subtitle' => __( 'پیش‌نمایش کنترل‌شده داده‌ها، مهاجرت افزایشی اسکیما، Snapshot و راستی‌آزمایی یکپارچگی دیتابیس', 'notan-academy' ),
				'breadcrumb'    => __( 'مهاجرت و اسکیما', 'notan-academy' ),
				'notice'        => $notice,
				'error'         => $this->admin_error,
			)
		);

		$base_tables_ready = Notan_Academy_Schema::are_base_tables_ready();
		?>
		<?php if ( ! $base_tables_ready && current_user_can( 'manage_options' ) && current_user_can( 'notan_run_migrations' ) ) : ?>
			<div class="notan-card">
				<div class="notan-card-head">
					<h2><?php esc_html_e( '۰. ایجاد یا همگام‌سازی صریح ۱۶ جدول پایه (نسخه ۲.۰.۰)', 'notan-academy' ); ?></h2>
				</div>
				<div class="notan-subbox notan-subbox--warn">
					<p class="notan-admin-sub"><?php esc_html_e( 'برخی از ۱۶ جدول پایه آکادمی در دیتابیس فعلی موجود نیستند. برای حفظ ایمنی کامل، افزونه هنگام فعال‌سازی یا بارگذاری عادی هیچ DDL خودکاری اجرا نمی‌کند. تنها در صورت نیاز روی نصب تازه، با تیک تأیید زیر آن‌ها را ایجاد کنید.', 'notan-academy' ); ?></p>
					<form method="post" data-notan-confirm="<?php esc_attr_e( 'آیا بکاپ کامل تهیه کرده‌اید و اجرای ایجاد ۱۶ جدول پایه را تأیید می‌کنید؟', 'notan-academy' ); ?>">
						<?php wp_nonce_field( 'notan_academy_base_schema_nonce' ); ?>
						<input type="hidden" name="notan_academy_action" value="install_base_schema" />
						<div class="notan-checks-row" style="margin-bottom:12px;">
							<label>
								<input type="checkbox" name="confirm_base_schema" value="1" />
								<?php esc_html_e( 'بکاپ کامل دیتابیس تهیه شده است و ایجاد/همگام‌سازی ۱۶ جدول پایه (۲.۰.۰) را صریحاً تأیید می‌کنم.', 'notan-academy' ); ?>
							</label>
						</div>
						<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'ایجاد صریح جداول پایه ۲.۰.۰', 'notan-academy' ); ?></button>
					</form>
				</div>
			</div>
		<?php endif; ?>

		<div class="notan-card">
			<div class="notan-card-head">
				<h2><?php esc_html_e( '۱. پیش‌نمایش و مهاجرت داده‌های قالب Notan (Idempotent / نیازمند تأیید صریح)', 'notan-academy' ); ?></h2>
			</div>
			<p class="notan-admin-sub"><?php esc_html_e( 'قبل از اجرای Migration، گزارش تعداد کاربران، مربیان، اشتراک‌ها و نقش‌های قابل انتقال را در جدول زیر بررسی کنید. اجرای واقعی تنها با تأیید صریح شما انجام می‌شود.', 'notan-academy' ); ?></p>

			<div class="notan-table-wrap">
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'بخش اطلاعاتی', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'تعداد کل شناسایی‌شده', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'موجود / یکپارچه‌شده قبلی', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'در انتظار انتقال جدید', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'توضیحات تکمیلی', 'notan-academy' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<tr>
							<td><strong><?php esc_html_e( 'ورزشکاران (wp_notan_athletes)', 'notan-academy' ); ?></strong></td>
							<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $preview['athletes']['total_candidates'] ) ); ?></td>
							<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $preview['athletes']['already_in_table'] ) ); ?></td>
							<td><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $preview['athletes']['pending_insert'] ) ); ?></strong></td>
							<td><?php esc_html_e( 'بر اساس user_meta عضویت و برنامه‌های تخصیص‌یافته', 'notan-academy' ); ?></td>
						</tr>
						<tr>
							<td><strong><?php esc_html_e( 'اشتراک‌ها (wp_notan_subscriptions)', 'notan-academy' ); ?></strong></td>
							<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $preview['subscriptions']['total_legacy_meta'] ) ); ?></td>
							<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $preview['subscriptions']['already_unified_or_wc'] ) ); ?></td>
							<td><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $preview['subscriptions']['pending_insert'] ) ); ?></strong></td>
							<td>
								<?php
								echo esc_html(
									sprintf(
										'رکوردهای تکراری قابل ادغام به superseded: %s',
										Notan_Academy_Jalali::to_persian_digits( $preview['subscriptions']['redundant_to_supersede'] )
									)
								);
								?>
							</td>
						</tr>
						<tr>
							<td><strong><?php esc_html_e( 'مربیان CPT (wp_notan_coaches)', 'notan-academy' ); ?></strong></td>
							<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $preview['coaches']['total_trainer_cpts'] ) ); ?></td>
							<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $preview['coaches']['already_in_table'] ) ); ?></td>
							<td><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $preview['coaches']['pending_insert'] ) ); ?></strong></td>
							<td>
								<?php
								echo esc_html(
									sprintf(
										'بدون حساب کاربری متصل (user_id=0): %s — قابل اتصال در بخش «اتصال مربیان»',
										Notan_Academy_Jalali::to_persian_digits( $preview['coaches']['unlinked_user_id_0'] )
									)
								);
								?>
							</td>
						</tr>
						<tr>
							<td><strong><?php esc_html_e( 'نقش‌های ورزشکار و مربی', 'notan-academy' ); ?></strong></td>
							<td>—</td>
							<td>—</td>
							<td>
								<?php
								echo esc_html(
									sprintf(
										'ورزشکار جدید: %s | مربی جدید: %s',
										Notan_Academy_Jalali::to_persian_digits( $preview['roles']['pending_athlete_roles'] ),
										Notan_Academy_Jalali::to_persian_digits( $preview['roles']['pending_coach_roles'] )
									)
								);
								?>
							</td>
							<td><?php esc_html_e( 'با حفظ ۱۰۰٪ نقش‌های فعلی کاربران (add_role)', 'notan-academy' ); ?></td>
						</tr>
					</tbody>
				</table>
			</div>

			<form method="post" class="notan-subbox">
				<?php wp_nonce_field( 'notan_academy_migration_nonce' ); ?>
				<?php if ( ! $base_tables_ready ) : ?>
					<div class="notan-admin-alert notan-admin-alert--warn" style="margin-bottom:12px;">
						<span class="notan-admin-alert-icon" aria-hidden="true">!</span>
						<p><?php esc_html_e( 'پیش‌نیاز: پیش از اجرای مهاجرت داده‌ها، ابتدا باید هر ۱۶ جدول پایه از بخش ۰ (ایجاد صریح جداول پایه ۲.۰.۰) ایجاد شده باشند.', 'notan-academy' ); ?></p>
					</div>
				<?php endif; ?>
				<div class="notan-checks-row" style="margin-bottom:12px;">
					<label>
						<input type="checkbox" name="confirm_migration" value="1" />
						<?php esc_html_e( 'گزارش پیش‌نمایش بالا را بررسی کردم و اجرای مهاجرت غیرمخرب داده‌ها را تأیید می‌کنم.', 'notan-academy' ); ?>
					</label>
				</div>
				<div class="notan-inline-form">
					<button type="submit" name="notan_academy_action" value="theme_migration_dry_run" class="notan-btn notan-btn--ghost">
						<?php esc_html_e( 'اجرای مجدد پیش‌نمایش بدون تغییر (Dry Run)', 'notan-academy' ); ?>
					</button>
					<button type="submit" name="notan_academy_action" value="run_full_migration" class="notan-btn notan-btn--primary" <?php echo $base_tables_ready ? '' : 'disabled="disabled"'; ?>>
						<?php esc_html_e( 'تأیید و اجرای نهایی Migration', 'notan-academy' ); ?>
					</button>
				</div>
			</form>

			<?php if ( is_array( $this->last_theme_dry_run ) ) : ?>
				<h3><?php esc_html_e( 'خروجی کامل پیش‌نمایش بدون تغییر (Dry Run):', 'notan-academy' ); ?></h3>
				<pre class="notan-code-pre"><?php echo esc_html( (string) wp_json_encode( $this->last_theme_dry_run, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); ?></pre>
			<?php endif; ?>

			<?php if ( ! empty( $state['last_full_run'] ) ) : ?>
				<p class="notan-admin-sub" style="margin-top:14px;">
					<strong><?php esc_html_e( 'آخرین اجرای واقعی Migration:', 'notan-academy' ); ?></strong>
					<?php echo esc_html( Notan_Academy_Jalali::format_date( (string) $state['last_full_run'], true ) ); ?>
				</p>

				<?php if ( ! empty( $state['tables_diff'] ) && is_array( $state['tables_diff'] ) ) : ?>
					<h3><?php esc_html_e( 'مقایسه وضعیت جدول‌ها قبل و بعد از آخرین Migration:', 'notan-academy' ); ?></h3>
					<div class="notan-table-wrap">
						<table class="widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'جدول', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'تعداد قبل از Migration', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'تعداد بعد از Migration', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'تغییر (Delta)', 'notan-academy' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $state['tables_diff'] as $diff ) : ?>
									<tr>
										<td><code class="notan-ltr"><?php echo esc_html( (string) $diff['table'] ); ?></code></td>
										<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) $diff['before_rows'] ) ); ?></td>
										<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) $diff['after_rows'] ) ); ?></td>
										<td><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) $diff['delta'] ) ); ?></strong></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>

		<div class="notan-card">
			<div class="notan-card-head">
				<h2><?php esc_html_e( '۲. استقلال کامل از افزونه‌های LMS خارجی (دوره‌های بومی Notan Academy 3.0.0)', 'notan-academy' ); ?></h2>
			</div>
			<p class="notan-admin-sub"><?php esc_html_e( 'از نسخه ۳.۰.۰ به بعد، مدیریت دوره‌ها، سرفصل‌ها، ثبت‌نام و پیشرفت به‌صورت ۱۰۰٪ بومی در Notan Academy اجرا می‌شود و هیچ وابستگی زمان اجرا به Tutor LMS وجود ندارد.', 'notan-academy' ); ?></p>
			<details>
				<summary style="cursor:pointer; font-weight:700; color:var(--nt-admin-ink-600);"><?php esc_html_e( 'ابزار اختیاری درون‌ریزی سوابق قدیمی (در صورت وجود داده‌های قدیمی Tutor LMS)', 'notan-academy' ); ?></summary>
				<form method="post" class="notan-subbox">
					<?php wp_nonce_field( 'notan_academy_tutor_import_nonce' ); ?>
					<div class="notan-checks-row" style="margin-bottom:12px;">
						<label>
							<input type="checkbox" name="confirm_tutor_import" value="1" />
							<?php esc_html_e( 'پیش‌نمایش سوابق قدیمی را بررسی کردم و کپی غیرمخرب آن‌ها به جداول بومی آکادمی را تأیید می‌کنم.', 'notan-academy' ); ?>
						</label>
					</div>
					<div class="notan-inline-form">
						<button type="submit" name="notan_academy_action" value="tutor_import_dry_run" class="notan-btn notan-btn--ghost"><?php esc_html_e( 'پیش‌نمایش بدون تغییر (Dry Run)', 'notan-academy' ); ?></button>
						<button type="submit" name="notan_academy_action" value="tutor_import_execute" class="notan-btn notan-btn--primary"><?php esc_html_e( 'اجرای درون‌ریزی اختیاری سوابق قدیمی', 'notan-academy' ); ?></button>
					</div>
				</form>

				<?php if ( is_array( $this->last_tutor_result ) ) : ?>
					<h3>
						<?php
						echo ! empty( $this->last_tutor_result['dry_run'] )
							? esc_html__( 'نتیجه پیش‌نمایش سوابق قدیمی (Dry Run بدون نوشتن در دیتابیس):', 'notan-academy' )
							: esc_html__( 'گزارش اجرای درون‌ریزی سوابق قدیمی:', 'notan-academy' );
						?>
					</h3>
					<pre class="notan-code-pre"><?php echo esc_html( (string) wp_json_encode( $this->last_tutor_result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); ?></pre>
				<?php elseif ( ! empty( $state['last_tutor_import'] ) ) : ?>
					<h3><?php esc_html_e( 'گزارش آخرین درون‌ریزی اجراشده:', 'notan-academy' ); ?></h3>
					<pre class="notan-code-pre"><?php echo esc_html( (string) wp_json_encode( $state['last_tutor_import'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); ?></pre>
				<?php endif; ?>
			</details>
		</div>

		<?php
		$schema_mgr  = new SchemaMigrationManager();
		$dry_reports = $schema_mgr->dry_run_all();
		$snapshots   = MigrationSnapshot::get_history();
		$verify      = is_array( $this->last_verification )
			? $this->last_verification
			: ( ( ! empty( $state['verification'] ) && is_array( $state['verification'] ) ) ? $state['verification'] : null );
		?>
		<div class="notan-card">
			<div class="notan-card-head">
				<h2><?php esc_html_e( '۳. مهاجرت‌های افزایشی اسکیما (آماده‌شده، بدون اجرای خودکار)', 'notan-academy' ); ?></h2>
			</div>
			<p class="notan-admin-sub"><?php esc_html_e( 'تغییرات جدید ساختار دیتابیس (مانند جدول ۲.۱.۰ audit_logs) به‌صورت خودکار اجرا نمی‌شوند و نیازمند تهیه بکاپ و تأیید صریح مدیر کل هستند.', 'notan-academy' ); ?></p>

			<?php foreach ( $dry_reports as $ver => $rep ) : ?>
				<div class="notan-subbox">
					<div class="notan-inline-form" style="justify-content:space-between; margin-bottom:8px;">
						<strong><?php echo esc_html( sprintf( __( 'نسخه %1$s — %2$s', 'notan-academy' ), $ver, (string) $rep['title'] ) ); ?></strong>
						<?php
						echo ! empty( $rep['already_applied'] )
							? AdminLayout::status_badge( 'ok', __( 'اعمال‌شده', 'notan-academy' ) ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							: AdminLayout::status_badge( 'warn', __( 'در انتظار تأیید مدیر (هنوز اجرا نشده)', 'notan-academy' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						?>
					</div>
					<p class="notan-admin-greeting-sub" style="margin-bottom:8px;">
						<?php esc_html_e( 'جدول هدف:', 'notan-academy' ); ?>
						<code class="notan-ltr"><?php echo esc_html( (string) $rep['table'] ); ?></code>
						—
						<?php echo esc_html( (string) $rep['existing_data_impact'] ); ?>
					</p>
					<details>
						<summary style="cursor:pointer; font-weight:700; color:var(--nt-admin-ink-600);"><?php esc_html_e( 'مشاهده SQL پیشنهادی (Dry Run) و دستور Rollback', 'notan-academy' ); ?></summary>
						<pre class="notan-code-pre" style="margin-top:8px;"><?php echo esc_html( (string) $rep['sql_preview'] ); ?></pre>
						<pre class="notan-code-pre" style="margin-top:8px; background:var(--nt-admin-warn-100); border-color:var(--nt-admin-warn-200);">-- Manual Rollback SQL:
<?php echo esc_html( (string) $rep['rollback_sql'] ); ?></pre>
					</details>

					<?php if ( empty( $rep['already_applied'] ) && current_user_can( 'manage_options' ) ) : ?>
						<form method="post" style="margin-top:12px; border-top:1px solid var(--nt-admin-border); padding-top:12px;">
							<?php wp_nonce_field( 'notan_academy_schema_migration_nonce' ); ?>
							<input type="hidden" name="notan_academy_action" value="execute_schema_migration" />
							<input type="hidden" name="schema_version" value="<?php echo esc_attr( $ver ); ?>" />
							<div class="notan-checks-row" style="margin-bottom:10px;">
								<label style="color:var(--nt-admin-danger-700);">
									<input type="checkbox" name="confirm_schema_migration" value="1" />
									<?php esc_html_e( 'بکاپ کامل دیتابیس تهیه شده است و اجرای این تغییر افزایشی را صریحاً تأیید می‌کنم.', 'notan-academy' ); ?>
								</label>
							</div>
							<button type="submit" class="notan-btn notan-btn--primary"><?php echo esc_html( sprintf( __( 'تأیید و اجرای اسکیما %s', 'notan-academy' ), $ver ) ); ?></button>
						</form>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>

		<div class="notan-card">
			<div class="notan-card-head">
				<h2><?php esc_html_e( '۴. چارچوب Snapshot و راستی‌آزمایی یکپارچگی دیتابیس', 'notan-academy' ); ?></h2>
				<form method="post" class="notan-inline-form">
					<?php wp_nonce_field( 'notan_academy_snapshot_verify_nonce' ); ?>
					<button type="submit" name="notan_academy_action" value="run_migration_verify" class="notan-btn notan-btn--ghost"><?php esc_html_e( 'اجرای بررسی یکپارچگی (Read-Only)', 'notan-academy' ); ?></button>
					<button type="submit" name="notan_academy_action" value="capture_manual_snapshot" class="notan-btn notan-btn--primary"><?php esc_html_e( 'ثبت Snapshot فعلی', 'notan-academy' ); ?></button>
				</form>
			</div>

			<?php if ( is_array( $verify ) && ! empty( $verify['checks'] ) && is_array( $verify['checks'] ) ) : ?>
				<div class="notan-table-wrap" style="margin-bottom:16px;">
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'بررسی', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'نتیجه', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'جزئیات', 'notan-academy' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $verify['checks'] as $chk ) : ?>
								<?php $st = sanitize_key( (string) $chk['status'] ); ?>
								<tr>
									<td><strong><?php echo esc_html( (string) $chk['label'] ); ?></strong></td>
									<td><?php echo AdminLayout::status_badge( $st, strtoupper( $st ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
									<td><?php echo esc_html( (string) $chk['message'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php else : ?>
				<div class="notan-subbox">
					<p class="notan-admin-greeting-sub" style="margin:0;"><?php esc_html_e( 'برای جلوگیری از سربار خودکار هنگام بارگذاری صفحه، بررسی یکپارچگی به‌صورت پیش‌فرض اجرا نمی‌شود. برای مشاهده گزارش، روی دکمه «اجرای بررسی یکپارچگی (Read-Only)» کلیک کنید.', 'notan-academy' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $snapshots ) ) : ?>
				<h3><?php esc_html_e( 'آخرین Snapshotهای ثبت‌شده', 'notan-academy' ); ?></h3>
				<div class="notan-table-wrap">
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'برچسب', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'زمان ثبت', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'نسخه اسکیما', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'کل کاربران وردپرس', 'notan-academy' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $snapshots as $snap ) : ?>
								<tr>
									<td><code class="notan-ltr"><?php echo esc_html( (string) ( $snap['label'] ?? '' ) ); ?></code></td>
									<td><?php echo esc_html( Notan_Academy_Jalali::format_date( (string) ( $snap['captured_at'] ?? '' ), true ) ); ?></td>
									<td><code class="notan-ltr"><?php echo esc_html( (string) ( $snap['db_version'] ?? '' ) ); ?></code></td>
									<td><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) ( $snap['total_wp_users'] ?? 0 ) ) ); ?></strong></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
		AdminLayout::end();
	}

	/**
	 * رندر صفحه سوم: اتصال رکوردهای مربیان (wp_notan_coaches) به حساب کاربری وردپرس.
	 */
	public function render_coaches_page() {
		if ( ! current_user_can( 'notan_manage_academy' ) ) {
			return;
		}

		$coaches         = Notan_Academy_Coach_Linker::get_coaches_with_links();
		$wp_users        = Notan_Academy_Coach_Linker::get_wp_users_for_linking();
		$allow_multi     = Notan_Academy_Coach_Linker::is_multi_coach_user_allowed();
		$msg             = isset( $_GET['notan_msg'] ) ? sanitize_key( (string) wp_unslash( $_GET['notan_msg'] ) ) : '';
		$notices_by_slug = array(
			'policy_saved'   => __( 'سیاست اتصال مربیان به حساب کاربری ذخیره شد.', 'notan-academy' ),
			'coach_linked'   => __( 'حساب کاربری وردپرس با موفقیت به مربی متصل شد، اطلاعات CPT حفظ گردید و نقش notan_coach اعطا شد.', 'notan-academy' ),
			'coach_created'  => __( 'حساب کاربری جدید با تأیید صریح مدیر ساخته شد و به مربی متصل گردید.', 'notan-academy' ),
			'coach_unlinked' => __( 'اتصال حساب کاربری از رکورد مربی قطع شد (حساب کاربری و پست CPT مربی حفظ شده‌اند).', 'notan-academy' ),
		);
		$notice = ( '' !== $msg && isset( $notices_by_slug[ $msg ] ) ) ? $notices_by_slug[ $msg ] : '';

		AdminLayout::begin(
			array(
				'active_slug'   => 'notan-academy-coaches',
				'page_title'    => __( 'اتصال مربیان به حساب کاربری وردپرس', 'notan-academy' ),
				'page_subtitle' => __( 'اتصال رکوردهای مربیان (wp_notan_coaches) به حساب‌های وردپرس یا ساخت حساب جدید با حفظ کامل اطلاعات CPT', 'notan-academy' ),
				'breadcrumb'    => __( 'اتصال مربیان', 'notan-academy' ),
				'notice'        => $notice,
				'error'         => $this->admin_error,
			)
		);
		?>
		<form method="post" class="notan-card">
			<?php wp_nonce_field( 'notan_academy_coach_policy_nonce' ); ?>
			<input type="hidden" name="notan_academy_action" value="save_coach_policy" />
			<div class="notan-card-head">
				<h2><?php esc_html_e( 'سیاست اتصال چندگانه مربیان', 'notan-academy' ); ?></h2>
				<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'ذخیره سیاست اتصال', 'notan-academy' ); ?></button>
			</div>
			<div class="notan-checks-row">
				<label>
					<input type="checkbox" name="allow_multi_coach_user" value="1" <?php checked( $allow_multi ); ?> />
					<strong><?php esc_html_e( 'اجازه اتصال یک حساب کاربری وردپرس به چند رکورد مربی', 'notan-academy' ); ?></strong>
				</label>
			</div>
			<p class="notan-admin-greeting-sub" style="margin-top:8px;">
				<?php esc_html_e( 'در حالت پیش‌فرض (غیرفعال)، سیستم از اتصال یک حساب کاربری وردپرس به بیش از یک مربی جلوگیری می‌کند تا تداخل دسترسی رخ ندهد.', 'notan-academy' ); ?>
			</p>
		</form>

		<div class="notan-card">
			<div class="notan-card-head">
				<h2><?php esc_html_e( 'فهرست مربیان ثبت‌شده در جدول wp_notan_coaches', 'notan-academy' ); ?></h2>
			</div>
			<?php if ( empty( $coaches ) ) : ?>
				<?php
				AdminLayout::render_empty_state(
					__( 'هنوز مربی‌ای در جدول مربیان ثبت نشده است', 'notan-academy' ),
					__( 'در صورت وجود پست‌های trainer، ابتدا از صفحه «مهاجرت و مدیریت اسکیما» پیش‌نمایش و مهاجرت را اجرا کنید.', 'notan-academy' ),
					__( 'رفتن به صفحه مهاجرت و اسکیما', 'notan-academy' ),
					'',
					admin_url( 'admin.php?page=notan-academy-migrations' )
				);
				?>
			<?php else : ?>
				<div class="notan-table-wrap">
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'مربی و سوابق CPT', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'وضعیت حساب کاربری متصل', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'اتصال به حساب کاربری موجود', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'ساخت حساب کاربری جدید (با تأیید صریح)', 'notan-academy' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $coaches as $coach ) : ?>
								<tr>
									<td>
										<strong><?php echo esc_html( (string) $coach['full_name'] ); ?></strong>
										<div class="notan-admin-greeting-sub">
											<?php
											echo esc_html(
												sprintf(
													'شناسه مربی: #%d | پست CPT: %s | تخصص: %s',
													(int) $coach['id'],
													$coach['wp_post_id'] > 0 ? '#' . (int) $coach['wp_post_id'] . ( $coach['cpt_exists'] ? ' (حفظ‌شده)' : '' ) : 'ندارد',
													'' !== (string) $coach['specialty'] ? (string) $coach['specialty'] : '—'
												)
											);
											?>
										</div>
									</td>
									<td>
										<?php if ( is_array( $coach['linked_user'] ) ) : ?>
											<?php echo AdminLayout::status_badge( 'ok', __( 'متصل‌شده', 'notan-academy' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
											<div class="notan-admin-greeting-sub" style="margin-top:4px;">
												<?php
												echo esc_html(
													sprintf(
														'%s (@%s) — نقش مربی: %s',
														(string) $coach['linked_user']['display_name'],
														(string) $coach['linked_user']['user_login'],
														$coach['linked_user']['has_coach_role'] ? 'فعال' : 'ندارد'
													)
												);
												?>
											</div>
											<form method="post" style="margin-top:8px;" data-notan-confirm="<?php esc_attr_e( 'آیا از قطع اتصال حساب کاربری این مربی اطمینان دارید؟', 'notan-academy' ); ?>">
												<?php wp_nonce_field( 'notan_academy_unlink_coach_nonce' ); ?>
												<input type="hidden" name="notan_academy_action" value="unlink_coach_user" />
												<input type="hidden" name="coach_id" value="<?php echo esc_attr( (string) $coach['id'] ); ?>" />
												<button type="submit" class="notan-btn notan-btn--danger notan-btn--sm"><?php esc_html_e( 'قطع اتصال', 'notan-academy' ); ?></button>
											</form>
										<?php else : ?>
											<?php echo AdminLayout::status_badge( 'warn', __( 'متصل نشده (user_id = 0)', 'notan-academy' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<?php endif; ?>
									</td>
									<td>
										<form method="post" class="notan-inline-form">
											<?php wp_nonce_field( 'notan_academy_link_coach_nonce' ); ?>
											<input type="hidden" name="notan_academy_action" value="link_coach_existing_user" />
											<input type="hidden" name="coach_id" value="<?php echo esc_attr( (string) $coach['id'] ); ?>" />
											<select name="wp_user_id" style="max-width:230px;">
												<option value="0"><?php esc_html_e( '— انتخاب کاربر وردپرس —', 'notan-academy' ); ?></option>
												<?php foreach ( $wp_users as $u ) : ?>
													<?php
													$already_other = ( is_array( $u['linked_coach'] ) && (int) $u['linked_coach']['coach_id'] !== (int) $coach['id'] );
													$disabled_attr = ( ! $allow_multi && $already_other ) ? 'disabled="disabled"' : '';
													$suffix_label  = $already_other ? sprintf( ' [متصل به %s]', (string) $u['linked_coach']['coach_name'] ) : '';
													?>
													<option value="<?php echo esc_attr( (string) $u['id'] ); ?>" <?php selected( (int) $coach['user_id'], (int) $u['id'] ); ?> <?php echo $disabled_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
														<?php echo esc_html( sprintf( '%s (@%s)%s', (string) $u['display_name'], (string) $u['user_login'], $suffix_label ) ); ?>
													</option>
												<?php endforeach; ?>
											</select>
											<button type="submit" class="notan-btn notan-btn--primary notan-btn--sm"><?php esc_html_e( 'اتصال و اعطای نقش مربی', 'notan-academy' ); ?></button>
										</form>
									</td>
									<td>
										<?php if ( (int) $coach['user_id'] > 0 ) : ?>
											<span class="notan-admin-greeting-sub"><?php esc_html_e( 'این مربی هم‌اکنون به یک حساب متصل است.', 'notan-academy' ); ?></span>
										<?php else : ?>
											<form method="post" style="display:flex; flex-direction:column; gap:6px; max-width:260px;">
												<?php wp_nonce_field( 'notan_academy_create_coach_user_nonce' ); ?>
												<input type="hidden" name="notan_academy_action" value="create_coach_new_user" />
												<input type="hidden" name="coach_id" value="<?php echo esc_attr( (string) $coach['id'] ); ?>" />
												<input type="text" name="user_login" class="notan-ltr" placeholder="<?php esc_attr_e( 'نام کاربری انگلیسی (مثلاً coach_ali)', 'notan-academy' ); ?>" required="required" />
												<input type="email" name="user_email" class="notan-ltr" placeholder="<?php esc_attr_e( 'ایمیل مربی', 'notan-academy' ); ?>" required="required" />
												<input type="hidden" name="display_name" value="<?php echo esc_attr( (string) $coach['full_name'] ); ?>" />
												<label style="font-size:11.5px; display:flex; align-items:center; gap:6px;">
													<input type="checkbox" name="notify_user" value="1" />
													<?php esc_html_e( 'ارسال ایمیل تنظیم رمز به مربی', 'notan-academy' ); ?>
												</label>
												<label style="font-size:11.5px; font-weight:700; color:var(--nt-admin-danger-700); display:flex; align-items:center; gap:6px;">
													<input type="checkbox" name="confirm_create_user" value="1" required="required" />
													<?php esc_html_e( 'ساخت حساب کاربری جدید را تأیید می‌کنم', 'notan-academy' ); ?>
												</label>
												<button type="submit" class="notan-btn notan-btn--ghost notan-btn--sm"><?php esc_html_e( 'ساخت حساب و اتصال', 'notan-academy' ); ?></button>
											</form>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
		AdminLayout::end();
	}

	/**
	 * رندر صفحه چهارم: معماری پیامک Provider-based، زمان‌بندی Cron جمعه‌ها و لاگ پیامک‌ها.
	 */
	public function render_sms_page() {
		if ( ! current_user_can( 'notan_manage_sms' ) ) {
			return;
		}

		$settings       = $this->sms_manager->get_settings();
		$providers      = $this->sms_manager->get_providers();
		$events         = Notan_Academy_SMS_Manager::get_events_registry();
		$logs           = $this->sms_manager->get_recent_logs( 30 );
		$msg            = isset( $_GET['notan_msg'] ) ? sanitize_key( (string) wp_unslash( $_GET['notan_msg'] ) ) : '';
		$next_friday_ts = wp_next_scheduled( 'notan_academy_weekly_friday_reminder' );
		$next_follow_ts = wp_next_scheduled( 'notan_academy_weekly_friday_followup' );
		$notice         = ( 'sms_saved' === $msg )
			? __( 'تنظیمات رویدادها، زمان‌بندی جمعه و درایور پیامک ذخیره و Cron بروزرسانی شد.', 'notan-academy' )
			: '';

		AdminLayout::begin(
			array(
				'active_slug'   => 'notan-academy-sms',
				'page_title'    => __( 'زیرساخت پیامک و زمان‌بندی یادآوری جمعه‌ها', 'notan-academy' ),
				'page_subtitle' => __( 'انتخاب سرویس‌دهنده پیامک (Provider-based)، زمان‌بندی یادآور جمعه‌ها، مدیریت ۷ رویداد و مشاهده لاگ ارسال', 'notan-academy' ),
				'breadcrumb'    => __( 'زیرساخت پیامک', 'notan-academy' ),
				'notice'        => $notice,
				'error'         => $this->admin_error,
			)
		);
		?>
		<form method="post" class="notan-card">
			<?php wp_nonce_field( 'notan_academy_sms_settings_nonce' ); ?>
			<input type="hidden" name="notan_academy_action" value="save_sms_settings" />

			<div class="notan-card-head">
				<h2><?php esc_html_e( 'پیکربندی درگاه و زمان‌بندی Cron پیامک', 'notan-academy' ); ?></h2>
				<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'ذخیره تنظیمات پیامک و Cron', 'notan-academy' ); ?></button>
			</div>

			<div class="notan-form-grid">
				<label for="notan_sms_provider"><?php esc_html_e( 'سرویس‌دهنده فعال (Provider)', 'notan-academy' ); ?>
					<select name="provider" id="notan_sms_provider">
						<?php foreach ( $providers as $key => $provider ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( (string) $settings['provider'], $key ); ?>>
								<?php echo esc_html( $provider->get_label() ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<small class="notan-admin-greeting-sub"><?php esc_html_e( 'سرویس‌دهنده‌هایی مانند کاوه‌نگار، ملی‌پیامک و فراز اس‌ام‌اس از طریق فیلتر notan_academy_sms_providers اضافه می‌شوند.', 'notan-academy' ); ?></small>
				</label>

				<label for="notan_renewal_warning_days"><?php esc_html_e( 'آستانه یادآوری تمدید اشتراک (روز)', 'notan-academy' ); ?>
					<input type="number" min="1" max="60" name="renewal_warning_days" id="notan_renewal_warning_days" value="<?php echo esc_attr( (string) $settings['renewal_warning_days'] ); ?>" />
				</label>

				<label for="notan_friday_reminder_time"><?php esc_html_e( 'ساعت یادآوری اصلی جمعه‌ها (HH:MM)', 'notan-academy' ); ?>
					<input type="time" name="friday_reminder_time" id="notan_friday_reminder_time" value="<?php echo esc_attr( (string) $settings['friday_reminder_time'] ); ?>" />
					<small class="notan-admin-greeting-sub">
						<?php
						echo esc_html(
							sprintf(
								'منطقه زمانی (%s). اجرای بعدی: %s',
								wp_timezone_string(),
								$next_friday_ts ? Notan_Academy_Jalali::format_date( (int) $next_friday_ts, true ) : 'زمان‌بندی نشده'
							)
						);
						?>
					</small>
				</label>

				<label for="notan_friday_second_time"><?php esc_html_e( 'ساعت یادآوری مجدد جمعه', 'notan-academy' ); ?>
					<input type="time" name="friday_second_reminder_time" id="notan_friday_second_time" value="<?php echo esc_attr( (string) $settings['friday_second_reminder_time'] ); ?>" />
					<small class="notan-admin-greeting-sub">
						<?php
						echo $next_follow_ts
							? esc_html( 'اجرای بعدی یادآوری مجدد: ' . Notan_Academy_Jalali::format_date( (int) $next_follow_ts, true ) )
							: esc_html__( 'در حال حاضر غیرفعال است.', 'notan-academy' );
						?>
					</small>
				</label>

				<div class="notan-col-span-2 notan-checks-row">
					<label>
						<input type="checkbox" name="friday_second_reminder_enabled" value="1" <?php checked( ! empty( $settings['friday_second_reminder_enabled'] ) ); ?> />
						<?php esc_html_e( 'ارسال حداکثر یک یادآوری مجدد جمعه برای ورزشکارانی که هنوز گزارش هفته را ثبت نکرده‌اند', 'notan-academy' ); ?>
					</label>
					<label>
						<input type="checkbox" name="otp_enabled" value="1" <?php checked( ! empty( $settings['otp_enabled'] ) ); ?> />
						<?php esc_html_e( 'زیرساخت ورود با کد یک‌بارمصرف (OTP) فعال باشد', 'notan-academy' ); ?>
					</label>
				</div>
			</div>

			<h3><?php esc_html_e( 'مدیریت ۷ رویداد اصلی پیامک + OTP', 'notan-academy' ); ?></h3>
			<div class="notan-table-wrap">
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'رویداد', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'فعال', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'کد پترن / الگو (اختیاری)', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'قالب پیام پیش‌فرض', 'notan-academy' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $events as $ekey => $emeta ) : ?>
							<tr>
								<td>
									<strong><?php echo esc_html( (string) $emeta['label'] ); ?></strong><br />
									<small class="notan-admin-greeting-sub"><?php echo esc_html( (string) $emeta['description'] ); ?></small>
								</td>
								<td>
									<input type="checkbox" name="events[<?php echo esc_attr( $ekey ); ?>]" value="1" <?php checked( ! empty( $settings['events'][ $ekey ] ) ); ?> />
								</td>
								<td>
									<input type="text" name="template_codes[<?php echo esc_attr( $ekey ); ?>]" class="notan-ltr" value="<?php echo esc_attr( isset( $settings['template_codes'][ $ekey ] ) ? (string) $settings['template_codes'][ $ekey ] : '' ); ?>" placeholder="pattern-id" />
								</td>
								<td><small><?php echo esc_html( (string) $emeta['default_template'] ); ?></small></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<div style="margin-top:16px;">
				<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'ذخیره تنظیمات پیامک و Cron', 'notan-academy' ); ?></button>
			</div>
		</form>

		<div class="notan-card">
			<div class="notan-card-head">
				<h2><?php esc_html_e( 'آخرین لاگ‌های ثبت‌شده در جدول wp_notan_sms_logs', 'notan-academy' ); ?></h2>
			</div>
			<?php if ( empty( $logs ) ) : ?>
				<?php
				AdminLayout::render_empty_state(
					__( 'هنوز هیچ لاگ پیامکی ثبت نشده است', 'notan-academy' ),
					__( 'پس از ارسال اولین پیامک یادآوری یا اطلاع‌رسانی، گزارش وضعیت آن در این جدول نمایش داده می‌شود.', 'notan-academy' )
				);
				?>
			<?php else : ?>
				<div class="notan-table-wrap">
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'شناسه', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'رویداد', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'شماره موبایل', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'ارائه‌دهنده', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'وضعیت', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'متن پیام', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'زمان ثبت', 'notan-academy' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $logs as $log ) : ?>
								<tr>
									<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $log->id ) ); ?></td>
									<td><code class="notan-ltr"><?php echo esc_html( (string) $log->event_key ); ?></code></td>
									<td><span class="notan-ltr"><?php echo esc_html( '' !== (string) $log->phone ? (string) $log->phone : '—' ); ?></span></td>
									<td><code class="notan-ltr"><?php echo esc_html( (string) $log->provider_key ); ?></code></td>
									<td><?php echo AdminLayout::status_badge( (string) $log->status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
									<td><?php echo esc_html( (string) $log->message ); ?></td>
									<td><?php echo esc_html( Notan_Academy_Jalali::format_date( (string) $log->created_at, true ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
		AdminLayout::end();
	}

	/**
	 * رندر صفحه پنجم: مشاهده لاگ‌های ممیزی و رویدادهای امنیتی.
	 */
	public function render_audit_logs_page() {
		if ( ! current_user_can( 'notan_view_audit_logs' ) ) {
			return;
		}

		$logger  = new AuditLogger();
		$ready   = $logger->is_table_ready();
		$logs    = $ready ? $logger->query_logs( array( 'limit' => 50 ) ) : array();
		$warning = ! $ready
			? __( 'جدول wp_notan_audit_logs هنوز در دیتابیس ایجاد نشده است (آماده‌شده در مهاجرت ۲.۱.۰). برای فعال‌سازی ذخیره‌سازی دائمی لاگ‌ها، پس از تهیه بکاپ از بخش «مهاجرت و مدیریت اسکیما» آن را تأیید و اجرا کنید.', 'notan-academy' )
			: '';

		AdminLayout::begin(
			array(
				'active_slug'    => 'notan-academy-audit-logs',
				'page_title'     => __( 'لاگ ممیزی و رویدادهای امنیتی', 'notan-academy' ),
				'page_subtitle'  => __( 'گزارش ثبت‌شده رویدادهای حساس مدیریتی، تغییرات نقش، مهاجرت‌ها و دسترسی به پرونده‌های سلامت', 'notan-academy' ),
				'breadcrumb'     => __( 'لاگ ممیزی و امنیت', 'notan-academy' ),
				'warning'        => $warning,
				'primary_action' => ! $ready && current_user_can( 'notan_run_migrations' )
					? array(
						'label' => __( 'رفتن به صفحه مهاجرت', 'notan-academy' ),
						'url'   => admin_url( 'admin.php?page=notan-academy-migrations' ),
					)
					: array(),
			)
		);
		?>
		<?php if ( $ready ) : ?>
			<div class="notan-card">
				<div class="notan-card-head">
					<h2><?php esc_html_e( 'آخرین رویدادهای ثبت‌شده (۵۰ رکورد اخیر)', 'notan-academy' ); ?></h2>
				</div>
				<?php if ( empty( $logs ) ) : ?>
					<?php
					AdminLayout::render_empty_state(
						__( 'هنوز رویدادی ثبت نشده است', 'notan-academy' ),
						__( 'فعالیت‌های حساس امنیتی و مدیریتی پس از اجرا به‌طور خودکار در این جدول ثبت می‌شوند.', 'notan-academy' )
					);
					?>
				<?php else : ?>
					<div class="notan-table-wrap">
						<table class="widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'شناسه', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'عملیات', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'کاربر / نقش', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'موجودیت هدف', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'سطح', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'جزئیات (بدون اطلاعات حساس)', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'زمان', 'notan-academy' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $logs as $entry ) : ?>
									<?php
									$sev       = sanitize_key( (string) $entry->severity );
									$sev_badge = in_array( $sev, array( 'error', 'critical', 'alert' ), true ) ? 'error' : ( in_array( $sev, array( 'warning', 'warn' ), true ) ? 'warn' : 'ok' );
									?>
									<tr>
										<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $entry->id ) ); ?></td>
										<td><code class="notan-ltr"><?php echo esc_html( (string) $entry->action ); ?></code></td>
										<td><?php echo esc_html( sprintf( '#%d (%s)', (int) $entry->actor_user_id, (string) $entry->actor_role ) ); ?></td>
										<td><code class="notan-ltr"><?php echo esc_html( sprintf( '%s:%s', (string) $entry->target_type, (string) $entry->target_id ) ); ?></code></td>
										<td><?php echo AdminLayout::status_badge( $sev_badge, strtoupper( (string) $entry->severity ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
										<td><small class="notan-ltr"><?php echo esc_html( (string) $entry->metadata_json ); ?></small></td>
										<td><?php echo esc_html( Notan_Academy_Jalali::format_date( (string) $entry->created_at, true ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php
		AdminLayout::end();
	}
}
