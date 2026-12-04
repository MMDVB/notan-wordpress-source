<?php
/**
 * Notan Academy — Schema Migration 2.3.0 (Classes, Waitlist, Training Templates & Exercise Logs)
 *
 * PREPARED BUT NOT EXECUTED AUTOMATICALLY.
 * Additively extends `classes`, `training_plans`, and `athlete_assignments`,
 * and creates `wp_notan_class_waitlist` and `wp_notan_exercise_logs`.
 *
 * @package NotanAcademy\Database\Migrations
 * @since   2.0.0
 */

namespace NotanAcademy\Database\Migrations;

use NotanAcademy\Database\BaseRepository;
use NotanAcademy\Database\SchemaMigrationInterface;
use Notan_Academy_Schema;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Migration230ClassesAndTraining implements SchemaMigrationInterface {

	const TARGET_VERSION = '2.3.0';

	public function get_version() {
		return self::TARGET_VERSION;
	}

	public function get_title() {
		return __( 'گسترش جداول کلاس‌ها، لیست انتظار و ثبت تمرینات ورزشکاران (۲.۳.۰)', 'notan-academy' );
	}

	public function get_description() {
		return __( 'مهاجرت افزایشی جهت افزودن پیش‌نیاز و قیمت کلاس، تاریخ شروع/پایان برنامه‌ها، لیست انتظار کلاس‌ها و جدول جزئیات اجرای حرکات تمرینی بدون دست‌کاری رکوردهای قبلی.', 'notan-academy' );
	}

	public function get_affected_tables() {
		return array(
			Notan_Academy_Schema::table( 'classes' ),
			Notan_Academy_Schema::table( 'training_plans' ),
			Notan_Academy_Schema::table( 'athlete_assignments' ),
			Notan_Academy_Schema::table( 'class_waitlist' ),
			Notan_Academy_Schema::table( 'exercise_logs' ),
		);
	}

	public function get_sql( $charset_collate ) {
		$classes_table     = Notan_Academy_Schema::table( 'classes' );
		$plans_table       = Notan_Academy_Schema::table( 'training_plans' );
		$assignments_table = Notan_Academy_Schema::table( 'athlete_assignments' );
		$waitlist_table    = Notan_Academy_Schema::table( 'class_waitlist' );
		$logs_table        = Notan_Academy_Schema::table( 'exercise_logs' );

		return "CREATE TABLE {$classes_table} (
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
			coach_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			is_template tinyint(1) NOT NULL DEFAULT 0,
			level_label varchar(50) NOT NULL DEFAULT '',
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY sport_id (sport_id),
			KEY training_type (training_type),
			KEY coach_user_id (coach_user_id)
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

		CREATE TABLE {$waitlist_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			class_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			position int(11) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'waiting',
			promoted_at datetime NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY class_user_waitlist (class_id, user_id),
			KEY class_status (class_id, status),
			KEY user_id (user_id)
		) {$charset_collate};

		CREATE TABLE {$logs_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			assignment_id bigint(20) unsigned NOT NULL,
			session_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			exercise_index int(11) NOT NULL DEFAULT 0,
			exercise_name varchar(191) NOT NULL DEFAULT '',
			completed_sets int(11) NOT NULL DEFAULT 0,
			completed_reps varchar(64) NOT NULL DEFAULT '',
			weight_kg decimal(6,2) NULL,
			distance_meters decimal(8,2) NULL,
			duration_seconds int(11) NOT NULL DEFAULT 0,
			rpe tinyint(3) unsigned NULL,
			athlete_notes text NULL,
			logged_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY user_assignment (user_id, assignment_id),
			KEY session_id (session_id)
		) {$charset_collate};";
	}

	public function get_rollback_sql() {
		$classes_table     = Notan_Academy_Schema::table( 'classes' );
		$plans_table       = Notan_Academy_Schema::table( 'training_plans' );
		$assignments_table = Notan_Academy_Schema::table( 'athlete_assignments' );
		$waitlist_table    = Notan_Academy_Schema::table( 'class_waitlist' );
		$logs_table        = Notan_Academy_Schema::table( 'exercise_logs' );

		return "DROP TABLE IF EXISTS {$waitlist_table};\n"
			. "DROP TABLE IF EXISTS {$logs_table};\n"
			. "ALTER TABLE {$classes_table} DROP COLUMN discipline_code, DROP COLUMN start_date, DROP COLUMN end_date, DROP COLUMN price_toman, DROP COLUMN enrollment_rules_json, DROP COLUMN prerequisites, DROP COLUMN gallery_json, DROP COLUMN visibility, DROP COLUMN waitlist_enabled;\n"
			. "ALTER TABLE {$plans_table} DROP COLUMN coach_user_id, DROP COLUMN is_template, DROP COLUMN level_label, DROP COLUMN updated_at;\n"
			. "ALTER TABLE {$assignments_table} DROP COLUMN start_date, DROP COLUMN end_date, DROP COLUMN coach_notes, DROP COLUMN updated_at;";
	}

	public function is_applied() {
		global $wpdb;
		$waitlist_table = Notan_Academy_Schema::table( 'class_waitlist' );
		$logs_table     = Notan_Academy_Schema::table( 'exercise_logs' );
		$classes_table  = Notan_Academy_Schema::table( 'classes' );

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $waitlist_table ) ) !== $waitlist_table ) {
			return false;
		}
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $logs_table ) ) !== $logs_table ) {
			return false;
		}
		$c_cols = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$classes_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return in_array( 'waitlist_enabled', $c_cols, true );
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
			'existing_data_impact' => __( 'فقط جداول جدید لیست انتظار و لاگ حرکات ایجاد و ستون‌های غیرمخرب به کلاس‌ها و برنامه‌های تمرینی اضافه می‌شوند.', 'notan-academy' ),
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
				__( 'تغییرات اسکیما ۲.۳.۰ توسط dbDelta تأیید نشد.', 'notan-academy' ),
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
