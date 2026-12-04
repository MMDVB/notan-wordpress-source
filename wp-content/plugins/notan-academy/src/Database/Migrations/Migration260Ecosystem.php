<?php
/**
 * Notan Academy — Schema Migration 2.6.0 (Complete Ecosystem: Exercise Library, Per-Athlete Workouts, Messaging & Health/Report Extensions)
 *
 * PREPARED BUT NOT EXECUTED AUTOMATICALLY.
 * Creates `wp_notan_exercises`, `wp_notan_athlete_workout_items`, `wp_notan_messages`
 * and additively extends `athletes`, `classes`, `athlete_assignments`, and `weekly_reports`
 * only upon explicit administrator confirmation.
 *
 * @package NotanAcademy\Database\Migrations
 * @since   2.1.0
 */

namespace NotanAcademy\Database\Migrations;

use NotanAcademy\Database\BaseRepository;
use NotanAcademy\Database\SchemaMigrationInterface;
use Notan_Academy_Schema;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Migration260Ecosystem implements SchemaMigrationInterface {

	const TARGET_VERSION = '2.6.0';

	public function get_version() {
		return self::TARGET_VERSION;
	}

	public function get_title() {
		return __( 'اکوسیستم کامل: بانک حرکات، برنامه‌های شخصی‌سازی‌شده، پیام‌رسان و پرونده سلامت (۲.۶.۰)', 'notan-academy' );
	}

	public function get_description() {
		return __( 'مهاجرت افزایشی غیرمخرب برای ایجاد جداول بانک حرکات ورزشی، آیتم‌های تمرینی اختصاصی هر ورزشکار (ایزوله)، پیام‌رسان خصوصی مربی-ورزشکار و افزودن ستون‌های پرونده سلامت، زمان‌بندی کلاس حضوری و گزارش‌های ساختاریافته بدون تغییر در داده‌های موجود.', 'notan-academy' );
	}

	public function get_affected_tables() {
		return array(
			Notan_Academy_Schema::table( 'exercises' ),
			Notan_Academy_Schema::table( 'athlete_workout_items' ),
			Notan_Academy_Schema::table( 'messages' ),
			Notan_Academy_Schema::table( 'athletes' ),
			Notan_Academy_Schema::table( 'classes' ),
			Notan_Academy_Schema::table( 'athlete_assignments' ),
			Notan_Academy_Schema::table( 'weekly_reports' ),
		);
	}

	public function get_sql( $charset_collate ) {
		$exercises_table     = Notan_Academy_Schema::table( 'exercises' );
		$workout_items_table = Notan_Academy_Schema::table( 'athlete_workout_items' );
		$messages_table      = Notan_Academy_Schema::table( 'messages' );
		$athletes_table      = Notan_Academy_Schema::table( 'athletes' );
		$classes_table       = Notan_Academy_Schema::table( 'classes' );
		$assignments_table   = Notan_Academy_Schema::table( 'athlete_assignments' );
		$reports_table       = Notan_Academy_Schema::table( 'weekly_reports' );

		return "CREATE TABLE {$exercises_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(255) NOT NULL,
			slug varchar(191) NOT NULL,
			sport_id bigint(20) unsigned NOT NULL DEFAULT 0,
			discipline_code varchar(40) NOT NULL DEFAULT 'general',
			category varchar(80) NOT NULL DEFAULT 'strength',
			description text NULL,
			instructions text NULL,
			muscle_groups varchar(255) NOT NULL DEFAULT '',
			difficulty varchar(40) NOT NULL DEFAULT 'intermediate',
			equipment varchar(191) NOT NULL DEFAULT '',
			default_metrics_json longtext NULL,
			media_json longtext NULL,
			video_url varchar(500) NOT NULL DEFAULT '',
			audio_url varchar(500) NOT NULL DEFAULT '',
			image_url varchar(500) NOT NULL DEFAULT '',
			safety_notes text NULL,
			tags varchar(255) NOT NULL DEFAULT '',
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY discipline_code (discipline_code),
			KEY category (category),
			KEY status (status)
		) {$charset_collate};

		CREATE TABLE {$workout_items_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			assignment_id bigint(20) unsigned NOT NULL,
			athlete_user_id bigint(20) unsigned NOT NULL,
			coach_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			plan_version int(11) NOT NULL DEFAULT 1,
			source_session_id bigint(20) unsigned NOT NULL DEFAULT 0,
			exercise_id bigint(20) unsigned NOT NULL DEFAULT 0,
			month_number int(11) NOT NULL DEFAULT 1,
			week_number int(11) NOT NULL DEFAULT 1,
			day_number int(11) NOT NULL DEFAULT 1,
			day_label varchar(100) NOT NULL DEFAULT '',
			title varchar(255) NOT NULL,
			discipline_code varchar(40) NOT NULL DEFAULT 'general',
			target_sets int(11) NOT NULL DEFAULT 0,
			target_reps varchar(64) NOT NULL DEFAULT '',
			target_weight_kg decimal(6,2) NULL,
			rest_seconds int(11) NOT NULL DEFAULT 0,
			tempo varchar(40) NOT NULL DEFAULT '',
			target_distance_m decimal(9,2) NULL,
			target_pace varchar(40) NOT NULL DEFAULT '',
			target_duration_min int(11) NOT NULL DEFAULT 0,
			target_hr_zone varchar(40) NOT NULL DEFAULT '',
			interval_spec varchar(255) NOT NULL DEFAULT '',
			recovery_notes text NULL,
			coach_notes text NULL,
			media_json longtext NULL,
			is_completed tinyint(1) NOT NULL DEFAULT 0,
			completed_at datetime NULL,
			actual_metrics_json longtext NULL,
			athlete_feedback text NULL,
			sort_order int(11) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY assignment_athlete (assignment_id, athlete_user_id),
			KEY athlete_week (athlete_user_id, week_number, day_number),
			KEY coach_user_id (coach_user_id),
			KEY exercise_id (exercise_id)
		) {$charset_collate};

		CREATE TABLE {$messages_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			conversation_key varchar(120) NOT NULL,
			enrollment_id bigint(20) unsigned NOT NULL DEFAULT 0,
			assignment_id bigint(20) unsigned NOT NULL DEFAULT 0,
			athlete_user_id bigint(20) unsigned NOT NULL,
			coach_user_id bigint(20) unsigned NOT NULL,
			sender_user_id bigint(20) unsigned NOT NULL,
			sender_role varchar(40) NOT NULL DEFAULT 'athlete',
			message_type varchar(30) NOT NULL DEFAULT 'text',
			body text NULL,
			attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
			attachment_meta_json text NULL,
			is_read tinyint(1) NOT NULL DEFAULT 0,
			read_at datetime NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY conversation_key (conversation_key),
			KEY athlete_coach (athlete_user_id, coach_user_id),
			KEY is_read (is_read)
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
			first_name varchar(120) NOT NULL DEFAULT '',
			last_name varchar(120) NOT NULL DEFAULT '',
			national_id varchar(20) NOT NULL DEFAULT '',
			birth_date date NULL,
			gender varchar(20) NOT NULL DEFAULT 'unspecified',
			address varchar(500) NOT NULL DEFAULT '',
			athletic_level varchar(50) NOT NULL DEFAULT 'beginner',
			status varchar(20) NOT NULL DEFAULT 'active',
			avatar_id bigint(20) unsigned NOT NULL DEFAULT 0,
			medical_notes text NULL,
			medical_consent tinyint(1) NOT NULL DEFAULT 0,
			medical_consent_at datetime NULL,
			health_profile_json longtext NULL,
			profile_completed tinyint(1) NOT NULL DEFAULT 0,
			custom_fields_json longtext NULL,
			registered_at datetime NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY user_id (user_id),
			KEY member_code (member_code),
			KEY coach_user_id (coach_user_id),
			KEY status (status),
			KEY national_id (national_id)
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
			location_text varchar(255) NOT NULL DEFAULT '',
			training_days varchar(191) NOT NULL DEFAULT '',
			start_time varchar(20) NOT NULL DEFAULT '',
			end_time varchar(20) NOT NULL DEFAULT '',
			session_duration_min int(11) NOT NULL DEFAULT 60,
			registration_deadline datetime NULL,
			required_profile_fields_json text NULL,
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
			discipline_code varchar(40) NOT NULL DEFAULT 'general',
			start_date date NULL,
			end_date date NULL,
			price_toman bigint(20) unsigned NOT NULL DEFAULT 0,
			enrollment_rules_json text NULL,
			prerequisites text NULL,
			gallery_json text NULL,
			visibility varchar(20) NOT NULL DEFAULT 'public',
			waitlist_enabled tinyint(1) NOT NULL DEFAULT 1,
			status varchar(20) NOT NULL DEFAULT 'publish',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY sport_id (sport_id),
			KEY coach_user_id (coach_user_id),
			KEY delivery_type (delivery_type),
			KEY tutor_course_id (tutor_course_id),
			KEY status (status)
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
			plan_version int(11) NOT NULL DEFAULT 1,
			paused_at datetime NULL,
			replacement_of_id bigint(20) unsigned NOT NULL DEFAULT 0,
			start_date date NULL,
			end_date date NULL,
			coach_notes text NULL,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			assigned_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY plan_id (plan_id),
			KEY training_type (training_type),
			KEY coach_user_id (coach_user_id)
		) {$charset_collate};

		CREATE TABLE {$reports_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			assignment_id bigint(20) unsigned NOT NULL,
			week_id bigint(20) unsigned NOT NULL,
			feeling varchar(100) NOT NULL DEFAULT '',
			completion_percent int(11) NOT NULL DEFAULT 100,
			notes text NULL,
			metrics_json longtext NULL,
			program_type varchar(40) NOT NULL DEFAULT 'general',
			due_date date NULL,
			review_status varchar(20) NOT NULL DEFAULT 'pending',
			attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
			coach_reply text NULL,
			coach_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			replied_at datetime NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY user_week (user_id, week_id),
			KEY assignment_id (assignment_id),
			KEY coach_user_id (coach_user_id),
			KEY review_status (review_status)
		) {$charset_collate};";
	}

	public function get_rollback_sql() {
		$exercises_table     = Notan_Academy_Schema::table( 'exercises' );
		$workout_items_table = Notan_Academy_Schema::table( 'athlete_workout_items' );
		$messages_table      = Notan_Academy_Schema::table( 'messages' );
		$athletes_table      = Notan_Academy_Schema::table( 'athletes' );
		$classes_table       = Notan_Academy_Schema::table( 'classes' );
		$assignments_table   = Notan_Academy_Schema::table( 'athlete_assignments' );
		$reports_table       = Notan_Academy_Schema::table( 'weekly_reports' );

		return "DROP TABLE IF EXISTS {$exercises_table};\n"
			. "DROP TABLE IF EXISTS {$workout_items_table};\n"
			. "DROP TABLE IF EXISTS {$messages_table};\n"
			. "ALTER TABLE {$athletes_table} DROP COLUMN medical_consent_at, DROP COLUMN health_profile_json, DROP COLUMN profile_completed;\n"
			. "ALTER TABLE {$classes_table} DROP COLUMN location_text, DROP COLUMN training_days, DROP COLUMN start_time, DROP COLUMN end_time, DROP COLUMN session_duration_min, DROP COLUMN registration_deadline, DROP COLUMN required_profile_fields_json;\n"
			. "ALTER TABLE {$assignments_table} DROP COLUMN plan_version, DROP COLUMN paused_at, DROP COLUMN replacement_of_id;\n"
			. "ALTER TABLE {$reports_table} DROP COLUMN metrics_json, DROP COLUMN program_type, DROP COLUMN due_date, DROP COLUMN review_status;";
	}

	public function is_applied() {
		global $wpdb;
		$exercises_table     = Notan_Academy_Schema::table( 'exercises' );
		$workout_items_table = Notan_Academy_Schema::table( 'athlete_workout_items' );
		$messages_table      = Notan_Academy_Schema::table( 'messages' );
		$reports_table       = Notan_Academy_Schema::table( 'weekly_reports' );

		foreach ( array( $exercises_table, $workout_items_table, $messages_table ) as $t ) {
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) !== $t ) {
				return false;
			}
		}

		$r_cols = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$reports_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return in_array( 'metrics_json', $r_cols, true );
	}

	public function dry_run() {
		global $wpdb;
		$charset_collate = method_exists( $wpdb, 'get_charset_collate' ) ? $wpdb->get_charset_collate() : 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';

		return array(
			'version'              => self::TARGET_VERSION,
			'title'                => $this->get_title(),
			'table'                => implode( ', ', $this->get_affected_tables() ),
			'already_applied'      => $this->is_applied(),
			'destructive'          => false,
			'existing_data_impact' => __( 'فقط ۳ جدول جدید (بانک حرکات، آیتم‌های تمرین اختصاصی و پیام‌رسان) و ستون‌های غیرمخرب برای سلامت و گزارش‌ها اضافه می‌شوند؛ داده‌های موجود حفظ می‌شوند.', 'notan-academy' ),
			'sql_preview'          => $this->get_sql( $charset_collate ),
			'rollback_sql'         => $this->get_rollback_sql(),
		);
	}

	public function up( $confirmed = false ) {
		global $wpdb;

		if ( true !== $confirmed ) {
			return new WP_Error( 'schema_confirmation_required', __( 'اجرای تغییر دیتابیس بدون تأیید صریح مسدود شده است.', 'notan-academy' ) );
		}
		if ( ! current_user_can( 'notan_run_migrations' ) || ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'schema_forbidden', __( 'تنها مدیر کل مجاز به اجرای تغییرات ساختار دیتابیس است.', 'notan-academy' ) );
		}
		if ( ! function_exists( 'dbDelta' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		if ( ! function_exists( 'dbDelta' ) ) {
			return new WP_Error( 'dbdelta_missing', __( 'تابع dbDelta وردپرس در دسترس نیست.', 'notan-academy' ) );
		}

		$dbdelta_output = dbDelta( $this->get_sql( $wpdb->get_charset_collate() ) );
		BaseRepository::flush_table_cache();

		if ( ! $this->is_applied() ) {
			return new WP_Error(
				'schema_migration_failed',
				__( 'تغییرات اسکیما ۲.۶.۰ توسط dbDelta تأیید نشد.', 'notan-academy' ),
				array( 'version' => self::TARGET_VERSION, 'dbdelta_output' => $dbdelta_output )
			);
		}

		update_option( 'notan_academy_db_version', self::TARGET_VERSION );

		return array(
			'version'        => self::TARGET_VERSION,
			'applied'        => true,
			'dbdelta_output' => $dbdelta_output,
			'ran_at'         => current_time( 'mysql' ),
		);
	}
}
