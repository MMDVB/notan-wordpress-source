<?php
/**
 * Notan Academy — Database Schema Manager
 *
 * مدیریت متمرکز دیتابیس افزونه:
 * - حفظ کامل ۸ جدول موجود از قالب بدون حذف، تغییر نام یا از دست رفتن داده‌ها
 * - افزودن ستون‌های غیرمخرب (Additive) برای پشتیبانی از فیلدهای تخصصی بدنسازی و دوومیدانی و اتصال کاربر مربی
 * - ایجاد ۸ جدول جدید معماری مستقل (ورزشکاران، مربیان، کلاس‌ها، ثبت‌نام کلاس‌ها، حضوروغیاب، پلن‌ها، اشتراک‌ها، لاگ پیامک)
 *
 * @package NotanAcademy
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Notan_Academy_Schema {

	/**
	 * فهرست ۸ جدول میراثی (موجود از قالب) و ۸ جدول جدید افزونه.
	 */
	const LEGACY_TABLES = array(
		'sports',
		'training_plans',
		'plan_months',
		'plan_weeks',
		'plan_sessions',
		'athlete_assignments',
		'session_progress',
		'weekly_reports',
	);

	const NEW_TABLES = array(
		'athletes',
		'coaches',
		'classes',
		'class_enrollments',
		'attendance',
		'subscription_plans',
		'subscriptions',
		'sms_logs',
	);

	/**
	 * دریافت نام کامل جدول با پیشوند وردپرس.
	 *
	 * @param string $suffix نام جدول بدون پیشوند notan_.
	 * @return string
	 */
	public static function table( $suffix ) {
		global $wpdb;
		return $wpdb->prefix . 'notan_' . sanitize_key( $suffix );
	}

	/**
	 * دریافت فهرست کامل ۱۶ جدول تحت مدیریت افزونه.
	 *
	 * @return string[]
	 */
	public static function get_all_table_suffixes() {
		return array_merge( self::LEGACY_TABLES, self::NEW_TABLES );
	}

	/**
	 * نصب یا همگام‌سازی صریح ۱۶ جدول پایه از طریق dbDelta.
	 * اجرای این متد نیازمند تأیید صریح ($confirmed === true) و داشتن همزمان مجوزهای manage_options و notan_run_migrations است.
	 *
	 * @param bool $confirmed تأیید صریح مدیر کل (باید دقیقاً true باشد).
	 * @return array<string, mixed>|WP_Error گزارش عملیات و وضعیت جداول یا خطای دسترسی/تأیید.
	 */
	public static function install_or_upgrade( $confirmed = false ) {
		if ( true !== $confirmed ) {
			return new WP_Error(
				'base_schema_confirmation_required',
				__( 'ایجاد یا همگام‌سازی ۱۶ جدول پایه (۲.۰.۰) نیازمند تأیید صریح مدیر کل است.', 'notan-academy' )
			);
		}

		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'notan_run_migrations' ) ) {
			return new WP_Error(
				'forbidden',
				__( 'تنها مدیر کل با مجوز مدیریت مهاجرت مجاز به ایجاد یا همگام‌سازی جداول پایه دیتابیس است.', 'notan-academy' )
			);
		}

		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		if ( ! function_exists( 'dbDelta' ) ) {
			return new WP_Error( 'dbdelta_missing', __( 'تابع dbDelta وردپرس در دسترس نیست.', 'notan-academy' ) );
		}

		$charset_collate = $wpdb->get_charset_collate();

		// الف) ۸ جدول موجود از قالب (با حفظ دقیق تمام ستون‌های قبلی + ستون‌های افزایشی امن)
		$sports_table      = self::table( 'sports' );
		$plans_table       = self::table( 'training_plans' );
		$months_table      = self::table( 'plan_months' );
		$weeks_table       = self::table( 'plan_weeks' );
		$sessions_table    = self::table( 'plan_sessions' );
		$assignments_table = self::table( 'athlete_assignments' );
		$progress_table    = self::table( 'session_progress' );
		$reports_table     = self::table( 'weekly_reports' );

		// ب) ۸ جدول جدید معماری مستقل Notan Academy
		$athletes_table      = self::table( 'athletes' );
		$coaches_table       = self::table( 'coaches' );
		$classes_table       = self::table( 'classes' );
		$enrollments_table   = self::table( 'class_enrollments' );
		$attendance_table    = self::table( 'attendance' );
		$sub_plans_table     = self::table( 'subscription_plans' );
		$subscriptions_table = self::table( 'subscriptions' );
		$sms_logs_table      = self::table( 'sms_logs' );

		$sql = "CREATE TABLE {$sports_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(191) NOT NULL,
			slug varchar(191) NOT NULL,
			description text NULL,
			sort_order int(11) NOT NULL DEFAULT 0,
			discipline_code varchar(40) NOT NULL DEFAULT 'general',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug)
		) {$charset_collate};

		CREATE TABLE {$plans_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			sport_id bigint(20) unsigned NOT NULL,
			title varchar(255) NOT NULL,
			training_type varchar(20) NOT NULL DEFAULT 'online',
			coach_id bigint(20) unsigned NOT NULL DEFAULT 0,
			coach_name varchar(191) NOT NULL DEFAULT '',
			duration_label varchar(100) NOT NULL DEFAULT '',
			description text NULL,
			total_sessions int(11) NOT NULL DEFAULT 12,
			status varchar(20) NOT NULL DEFAULT 'active',
			discipline_code varchar(40) NOT NULL DEFAULT 'general',
			source_tutor_course_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY sport_id (sport_id),
			KEY training_type (training_type)
		) {$charset_collate};

		CREATE TABLE {$months_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			plan_id bigint(20) unsigned NOT NULL,
			month_number int(11) NOT NULL DEFAULT 1,
			title varchar(255) NOT NULL,
			focus varchar(255) NOT NULL DEFAULT '',
			sort_order int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY plan_id (plan_id)
		) {$charset_collate};

		CREATE TABLE {$weeks_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			month_id bigint(20) unsigned NOT NULL,
			week_number int(11) NOT NULL DEFAULT 1,
			title varchar(255) NOT NULL,
			focus varchar(255) NOT NULL DEFAULT '',
			sort_order int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY month_id (month_id)
		) {$charset_collate};

		CREATE TABLE {$sessions_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			week_id bigint(20) unsigned NOT NULL,
			day_number int(11) NOT NULL DEFAULT 1,
			day_label varchar(100) NOT NULL DEFAULT '',
			title varchar(255) NOT NULL,
			training_type varchar(100) NOT NULL DEFAULT '',
			duration_minutes int(11) NOT NULL DEFAULT 60,
			description text NULL,
			notes text NULL,
			exercises_json longtext NULL,
			video_url varchar(500) NOT NULL DEFAULT '',
			audio_url varchar(500) NOT NULL DEFAULT '',
			image_url varchar(500) NOT NULL DEFAULT '',
			sort_order int(11) NOT NULL DEFAULT 0,
			discipline_code varchar(40) NOT NULL DEFAULT 'general',
			metrics_json longtext NULL,
			PRIMARY KEY  (id),
			KEY week_id (week_id)
		) {$charset_collate};

		CREATE TABLE {$assignments_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			plan_id bigint(20) unsigned NOT NULL,
			sport_id bigint(20) unsigned NOT NULL DEFAULT 0,
			training_type varchar(20) NOT NULL DEFAULT 'online',
			coach_id bigint(20) unsigned NOT NULL DEFAULT 0,
			coach_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			total_sessions int(11) NOT NULL DEFAULT 12,
			remaining_sessions int(11) NOT NULL DEFAULT 12,
			last_checkin_at datetime NULL,
			schedule_text varchar(255) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'active',
			assigned_by bigint(20) unsigned NOT NULL DEFAULT 0,
			assigned_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY plan_id (plan_id),
			KEY training_type (training_type),
			KEY coach_user_id (coach_user_id)
		) {$charset_collate};

		CREATE TABLE {$progress_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			assignment_id bigint(20) unsigned NOT NULL,
			session_id bigint(20) unsigned NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'upcoming',
			completed_at datetime NULL,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			logged_metrics_json longtext NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY user_assignment_session (user_id, assignment_id, session_id),
			KEY assignment_id (assignment_id)
		) {$charset_collate};

		CREATE TABLE {$reports_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			assignment_id bigint(20) unsigned NOT NULL,
			week_id bigint(20) unsigned NOT NULL,
			feeling varchar(100) NOT NULL DEFAULT '',
			completion_percent int(11) NOT NULL DEFAULT 100,
			notes text NULL,
			attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
			coach_reply text NULL,
			coach_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			replied_at datetime NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY user_week (user_id, week_id),
			KEY assignment_id (assignment_id),
			KEY coach_user_id (coach_user_id)
		) {$charset_collate};

		CREATE TABLE {$athletes_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			member_code varchar(64) NOT NULL DEFAULT '',
			mobile varchar(30) NOT NULL DEFAULT '',
			mobile_verified tinyint(1) NOT NULL DEFAULT 0,
			sms_opt_in tinyint(1) NOT NULL DEFAULT 1,
			birth_year smallint(5) unsigned NOT NULL DEFAULT 0,
			height_cm decimal(5,1) NULL,
			weight_kg decimal(5,1) NULL,
			primary_sport_id bigint(20) unsigned NOT NULL DEFAULT 0,
			coach_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			emergency_contact varchar(191) NOT NULL DEFAULT '',
			notes text NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY user_id (user_id),
			KEY member_code (member_code),
			KEY coach_user_id (coach_user_id)
		) {$charset_collate};

		CREATE TABLE {$coaches_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			wp_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			full_name varchar(191) NOT NULL,
			specialty varchar(191) NOT NULL DEFAULT '',
			discipline_code varchar(40) NOT NULL DEFAULT 'general',
			experience_label varchar(120) NOT NULL DEFAULT '',
			credential varchar(191) NOT NULL DEFAULT '',
			mobile varchar(30) NOT NULL DEFAULT '',
			bio text NULL,
			is_active tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY wp_post_id (wp_post_id)
		) {$charset_collate};

		CREATE TABLE {$classes_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(255) NOT NULL,
			slug varchar(191) NOT NULL,
			sport_id bigint(20) unsigned NOT NULL DEFAULT 0,
			coach_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			delivery_type varchar(20) NOT NULL DEFAULT 'online',
			level_label varchar(64) NOT NULL DEFAULT '',
			schedule_text varchar(255) NOT NULL DEFAULT '',
			duration_label varchar(100) NOT NULL DEFAULT '',
			sessions_count int(11) NOT NULL DEFAULT 0,
			capacity int(11) NOT NULL DEFAULT 0,
			wc_product_id bigint(20) unsigned NOT NULL DEFAULT 0,
			tutor_course_id bigint(20) unsigned NOT NULL DEFAULT 0,
			description longtext NULL,
			objectives_json longtext NULL,
			audience_json longtext NULL,
			syllabus_json longtext NULL,
			thumbnail_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'publish',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY sport_id (sport_id),
			KEY coach_user_id (coach_user_id),
			KEY delivery_type (delivery_type),
			KEY tutor_course_id (tutor_course_id)
		) {$charset_collate};

		CREATE TABLE {$enrollments_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			class_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			wc_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			tutor_enrollment_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			progress_percent tinyint(3) unsigned NOT NULL DEFAULT 0,
			sessions_total int(11) NOT NULL DEFAULT 0,
			sessions_remaining int(11) NOT NULL DEFAULT 0,
			enrolled_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			expires_at datetime NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY class_user (class_id, user_id),
			KEY user_id (user_id),
			KEY status (status)
		) {$charset_collate};

		CREATE TABLE {$attendance_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			class_id bigint(20) unsigned NOT NULL DEFAULT 0,
			enrollment_id bigint(20) unsigned NOT NULL DEFAULT 0,
			assignment_id bigint(20) unsigned NOT NULL DEFAULT 0,
			athlete_user_id bigint(20) unsigned NOT NULL,
			coach_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			session_date date NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'present',
			notes varchar(255) NOT NULL DEFAULT '',
			recorded_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY athlete_user_id (athlete_user_id),
			KEY class_id (class_id),
			KEY assignment_id (assignment_id),
			KEY session_date (session_date)
		) {$charset_collate};

		CREATE TABLE {$sub_plans_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(191) NOT NULL,
			slug varchar(191) NOT NULL,
			sport_id bigint(20) unsigned NOT NULL DEFAULT 0,
			duration_days int(11) NOT NULL DEFAULT 30,
			price_toman bigint(20) unsigned NOT NULL DEFAULT 0,
			wc_product_id bigint(20) unsigned NOT NULL DEFAULT 0,
			includes_online_plans tinyint(1) NOT NULL DEFAULT 1,
			includes_inperson_classes tinyint(1) NOT NULL DEFAULT 0,
			description text NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY wc_product_id (wc_product_id)
		) {$charset_collate};

		CREATE TABLE {$subscriptions_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			plan_id bigint(20) unsigned NOT NULL DEFAULT 0,
			plan_title varchar(191) NOT NULL DEFAULT '',
			wc_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			wc_product_id bigint(20) unsigned NOT NULL DEFAULT 0,
			start_date date NULL,
			expiry_date date NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			source varchar(40) NOT NULL DEFAULT 'manual',
			notified_expiring_at datetime NULL,
			notified_expired_at datetime NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY status (status),
			KEY expiry_date (expiry_date),
			KEY wc_order_id (wc_order_id)
		) {$charset_collate};

		CREATE TABLE {$sms_logs_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			phone varchar(30) NOT NULL DEFAULT '',
			event_key varchar(64) NOT NULL,
			provider_key varchar(64) NOT NULL DEFAULT 'null_log',
			template_code varchar(100) NOT NULL DEFAULT '',
			message text NULL,
			status varchar(20) NOT NULL DEFAULT 'queued',
			provider_response text NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY event_key (event_key),
			KEY status (status)
		) {$charset_collate};";

		$dbdelta_result = dbDelta( $sql );
		$tables_status  = self::inspect_tables();
		$missing        = array();
		foreach ( $tables_status as $info ) {
			if ( empty( $info['exists'] ) ) {
				$missing[] = $info['table'];
			}
		}

		if ( ! empty( $missing ) ) {
			return new WP_Error(
				'base_schema_failed',
				sprintf(
					/* translators: %s: comma-separated missing table names */
					__( 'برخی از ۱۶ جدول پایه پس از اجرای dbDelta ایجاد یا تأیید نشدند (%s)؛ لطفاً خطای SQL را بررسی کنید.', 'notan-academy' ),
					implode( ', ', $missing )
				),
				array(
					'missing_tables' => $missing,
					'dbdelta_output' => $dbdelta_result,
				)
			);
		}

		$current_db_ver = (string) get_option( 'notan_academy_db_version', '' );
		if ( '' === $current_db_ver || version_compare( $current_db_ver, NOTAN_ACADEMY_DB_VERSION, '<' ) ) {
			update_option( 'notan_academy_db_version', NOTAN_ACADEMY_DB_VERSION );
		}

		// هماهنگ‌سازی گزینه نسخه دیتابیس قالب قبلی برای جلوگیری از اجرای تکراری dbDelta توسط قالب
		if ( false === get_option( 'notan_db_version', false ) ) {
			update_option( 'notan_db_version', '1.0.0' );
		}

		return array(
			'db_version'     => (string) get_option( 'notan_academy_db_version', NOTAN_ACADEMY_DB_VERSION ),
			'dbdelta_output' => $dbdelta_result,
			'tables_status'  => $tables_status,
		);
	}

	const PREPARED_ADDITIVE_TABLES = array(
		'audit_logs'            => '2.1.0',
		'class_waitlist'        => '2.3.0',
		'exercise_logs'         => '2.3.0',
		'payments'              => '2.4.0',
		'notifications'         => '2.5.0',
		'notification_queue'    => '2.5.0',
		'exercises'             => '2.6.0',
		'athlete_workout_items' => '2.6.0',
		'messages'              => '2.6.0',
		'courses'               => '3.0.0',
		'course_sessions'       => '3.0.0',
		'course_enrollments'    => '3.0.0',
	);

	/**
	 * بررسی خواندنی وضعیت وجود تمام ۱۶ جدول پایه (۲.۰.۰) بدون اجرای DDL.
	 *
	 * @return bool
	 */
	public static function are_base_tables_ready() {
		foreach ( self::inspect_tables() as $info ) {
			if ( empty( $info['exists'] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * بررسی خواندنی وضعیت جداول؛ هیچ تغییر خودکار یا dbDelta در init/activation اجرا نمی‌شود.
	 *
	 * @return array<string, array{table: string, group: string, exists: bool, rows: int}>
	 */
	public static function maybe_upgrade() {
		return self::inspect_tables();
	}

	/**
	 * گزارش وضعیت واقعی وجود و تعداد ردیف‌های تمام ۱۶ جدول در دیتابیس.
	 *
	 * @return array<string, array{table: string, group: string, exists: bool, rows: int}>
	 */
	public static function inspect_tables() {
		global $wpdb;

		$report = array();
		foreach ( self::LEGACY_TABLES as $suffix ) {
			$table_name = self::table( $suffix );
			$exists     = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) === $table_name );
			$rows       = $exists ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_name}" ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$report[ $suffix ] = array(
				'table'  => $table_name,
				'group'  => 'legacy_theme_table',
				'exists' => $exists,
				'rows'   => $rows,
			);
		}

		foreach ( self::NEW_TABLES as $suffix ) {
			$table_name = self::table( $suffix );
			$exists     = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) === $table_name );
			$rows       = $exists ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_name}" ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$report[ $suffix ] = array(
				'table'  => $table_name,
				'group'  => 'academy_new_table',
				'exists' => $exists,
				'rows'   => $rows,
			);
		}

		return $report;
	}

	/**
	 * گزارش خواندنی جداول افزایشی آماده‌شده (مانند audit_logs در ۲.۱.۰) بدون ایجاد تغییر خودکار.
	 *
	 * @return array<string, array{table: string, target_version: string, exists: bool, rows: int}>
	 */
	public static function inspect_prepared_tables() {
		global $wpdb;

		$out = array();
		foreach ( self::PREPARED_ADDITIVE_TABLES as $suffix => $target_ver ) {
			$table_name     = self::table( $suffix );
			$exists         = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) === $table_name );
			$rows           = $exists ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_name}" ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$out[ $suffix ] = array(
				'table'          => $table_name,
				'target_version' => $target_ver,
				'exists'         => $exists,
				'rows'           => $rows,
			);
		}

		return $out;
	}
}
