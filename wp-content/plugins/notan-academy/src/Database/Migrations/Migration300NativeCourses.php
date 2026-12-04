<?php
/**
 * Notan Academy — Schema Migration 3.0.0 (Native WordPress Courses, Course Sessions, Course Enrollments & Additive Extensions)
 *
 * PREPARED BUT NOT EXECUTED AUTOMATICALLY.
 * Creates `wp_notan_courses`, `wp_notan_course_sessions`, `wp_notan_course_enrollments`
 * and additively extends `coaches`, `attendance`, and `athlete_assignments`
 * only upon explicit administrator confirmation.
 *
 * @package NotanAcademy\Database\Migrations
 * @since   3.0.0
 */

namespace NotanAcademy\Database\Migrations;

use NotanAcademy\Database\BaseRepository;
use NotanAcademy\Database\SchemaMigrationInterface;
use Notan_Academy_Schema;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Migration300NativeCourses implements SchemaMigrationInterface {

	const TARGET_VERSION = '3.0.0';

	public function get_version() {
		return self::TARGET_VERSION;
	}

	public function get_title() {
		return __( 'دوره‌های آموزشی بومی، سرفصل جلسات و ثبت‌نام مستقل (۳.۰.۰)', 'notan-academy' );
	}

	public function get_description() {
		return __( 'مهاجرت افزایشی غیرمخرب برای ایجاد جداول دوره‌های آموزشی بومی نوتان، جلسات/سرفصل‌های دوره و ثبت‌نام و پیشرفت دوره‌ها، همراه با توسعه غیرمخرب ستون‌های سابقه مربی، حضوروغیاب جلسه دوره و محدوده برنامه تمرینی بدون وابستگی به Tutor LMS و بدون تغییر در داده‌های موجود.', 'notan-academy' );
	}

	public function get_affected_tables() {
		return array(
			Notan_Academy_Schema::table( 'courses' ),
			Notan_Academy_Schema::table( 'course_sessions' ),
			Notan_Academy_Schema::table( 'course_enrollments' ),
			Notan_Academy_Schema::table( 'coaches' ),
			Notan_Academy_Schema::table( 'attendance' ),
			Notan_Academy_Schema::table( 'athlete_assignments' ),
		);
	}

	public function get_sql( $charset_collate ) {
		$courses_table     = Notan_Academy_Schema::table( 'courses' );
		$sessions_table    = Notan_Academy_Schema::table( 'course_sessions' );
		$enrollments_table = Notan_Academy_Schema::table( 'course_enrollments' );
		$coaches_table     = Notan_Academy_Schema::table( 'coaches' );
		$attendance_table  = Notan_Academy_Schema::table( 'attendance' );
		$assignments_table = Notan_Academy_Schema::table( 'athlete_assignments' );

		return "CREATE TABLE {$courses_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(255) NOT NULL,
			slug varchar(191) NOT NULL,
			category varchar(80) NOT NULL DEFAULT 'general',
			sport_id bigint(20) unsigned NOT NULL DEFAULT 0,
			discipline_code varchar(40) NOT NULL DEFAULT 'general',
			coach_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			course_type varchar(30) NOT NULL DEFAULT 'online',
			difficulty varchar(40) NOT NULL DEFAULT 'intermediate',
			description longtext NULL,
			short_description text NULL,
			prerequisites text NULL,
			objectives_json longtext NULL,
			audience_json longtext NULL,
			schedule_text varchar(255) NOT NULL DEFAULT '',
			location_text varchar(255) NOT NULL DEFAULT '',
			duration_label varchar(100) NOT NULL DEFAULT '',
			start_date date NULL,
			end_date date NULL,
			capacity int(11) NOT NULL DEFAULT 0,
			price_toman bigint(20) unsigned NOT NULL DEFAULT 0,
			wc_product_id bigint(20) unsigned NOT NULL DEFAULT 0,
			thumbnail_id bigint(20) unsigned NOT NULL DEFAULT 0,
			visibility varchar(20) NOT NULL DEFAULT 'public',
			status varchar(20) NOT NULL DEFAULT 'draft',
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY category (category),
			KEY sport_id (sport_id),
			KEY coach_user_id (coach_user_id),
			KEY course_type (course_type),
			KEY difficulty (difficulty),
			KEY status (status),
			KEY wc_product_id (wc_product_id)
		) {$charset_collate};

		CREATE TABLE {$sessions_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			course_id bigint(20) unsigned NOT NULL,
			module_title varchar(255) NOT NULL DEFAULT '',
			module_order int(11) NOT NULL DEFAULT 1,
			session_order int(11) NOT NULL DEFAULT 1,
			title varchar(255) NOT NULL,
			description longtext NULL,
			content_html longtext NULL,
			delivery_mode varchar(30) NOT NULL DEFAULT 'online',
			duration_minutes int(11) NOT NULL DEFAULT 45,
			session_date date NULL,
			start_time varchar(20) NOT NULL DEFAULT '',
			end_time varchar(20) NOT NULL DEFAULT '',
			video_url varchar(500) NOT NULL DEFAULT '',
			attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
			is_preview tinyint(1) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY course_id (course_id),
			KEY course_order (course_id, module_order, session_order)
		) {$charset_collate};

		CREATE TABLE {$enrollments_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			course_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			wc_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source varchar(40) NOT NULL DEFAULT 'manual',
			status varchar(20) NOT NULL DEFAULT 'active',
			progress_percent tinyint(3) unsigned NOT NULL DEFAULT 0,
			completed_sessions_json longtext NULL,
			last_session_id bigint(20) unsigned NOT NULL DEFAULT 0,
			enrolled_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			completed_at datetime NULL,
			expires_at datetime NULL,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY course_user (course_id, user_id),
			KEY user_id (user_id),
			KEY status (status),
			KEY wc_order_id (wc_order_id)
		) {$charset_collate};

		CREATE TABLE {$coaches_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			wp_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			full_name varchar(191) NOT NULL,
			specialty varchar(191) NOT NULL DEFAULT '',
			discipline_code varchar(40) NOT NULL DEFAULT 'general',
			experience_label varchar(120) NOT NULL DEFAULT '',
			experience_years smallint(5) unsigned NOT NULL DEFAULT 0,
			credential varchar(191) NOT NULL DEFAULT '',
			mobile varchar(30) NOT NULL DEFAULT '',
			bio text NULL,
			email varchar(191) NOT NULL DEFAULT '',
			avatar_id bigint(20) unsigned NOT NULL DEFAULT 0,
			certifications longtext NULL,
			qualifications longtext NULL,
			social_links_json text NULL,
			availability_json longtext NULL,
			sports_ids_json text NULL,
			is_public tinyint(1) NOT NULL DEFAULT 1,
			status varchar(20) NOT NULL DEFAULT 'active',
			is_active tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY wp_post_id (wp_post_id),
			KEY status (status),
			KEY is_public (is_public)
		) {$charset_collate};

		CREATE TABLE {$attendance_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			class_id bigint(20) unsigned NOT NULL DEFAULT 0,
			course_id bigint(20) unsigned NOT NULL DEFAULT 0,
			course_session_id bigint(20) unsigned NOT NULL DEFAULT 0,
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
			KEY course_id (course_id),
			KEY course_session_id (course_session_id),
			KEY assignment_id (assignment_id),
			KEY session_date (session_date)
		) {$charset_collate};

		CREATE TABLE {$assignments_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			plan_id bigint(20) unsigned NOT NULL,
			sport_id bigint(20) unsigned NOT NULL DEFAULT 0,
			training_type varchar(20) NOT NULL DEFAULT 'online',
			plan_scope varchar(20) NOT NULL DEFAULT 'individual',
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
			KEY plan_scope (plan_scope),
			KEY coach_user_id (coach_user_id)
		) {$charset_collate};";
	}

	public function get_rollback_sql() {
		$courses_table     = Notan_Academy_Schema::table( 'courses' );
		$sessions_table    = Notan_Academy_Schema::table( 'course_sessions' );
		$enrollments_table = Notan_Academy_Schema::table( 'course_enrollments' );
		$coaches_table     = Notan_Academy_Schema::table( 'coaches' );
		$attendance_table  = Notan_Academy_Schema::table( 'attendance' );
		$assignments_table = Notan_Academy_Schema::table( 'athlete_assignments' );

		return "DROP TABLE IF EXISTS {$enrollments_table};\n"
			. "DROP TABLE IF EXISTS {$sessions_table};\n"
			. "DROP TABLE IF EXISTS {$courses_table};\n"
			. "ALTER TABLE {$coaches_table} DROP COLUMN experience_years;\n"
			. "ALTER TABLE {$attendance_table} DROP COLUMN course_id, DROP COLUMN course_session_id;\n"
			. "ALTER TABLE {$assignments_table} DROP COLUMN plan_scope;";
	}

	public function is_applied() {
		global $wpdb;
		$courses_table     = Notan_Academy_Schema::table( 'courses' );
		$sessions_table    = Notan_Academy_Schema::table( 'course_sessions' );
		$enrollments_table = Notan_Academy_Schema::table( 'course_enrollments' );
		$attendance_table  = Notan_Academy_Schema::table( 'attendance' );
		$assignments_table = Notan_Academy_Schema::table( 'athlete_assignments' );

		foreach ( array( $courses_table, $sessions_table, $enrollments_table ) as $t ) {
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) !== $t ) {
				return false;
			}
		}

		$att_cols = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$attendance_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$asn_cols = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$assignments_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return in_array( 'course_id', $att_cols, true ) && in_array( 'plan_scope', $asn_cols, true );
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
			'existing_data_impact' => __( 'فقط ۳ جدول جدید (دوره‌های بومی، سرفصل جلسات دوره، ثبت‌نام دوره‌ها) و ستون‌های افزایشی غیرمخرب برای حضوروغیاب دوره، سابقه مربی و محدوده برنامه ایجاد می‌شوند؛ تمام رکوردهای قبلی حفظ خواهند شد.', 'notan-academy' ),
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
				__( 'تغییرات اسکیما ۳.۰.۰ توسط dbDelta تأیید نشد.', 'notan-academy' ),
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
