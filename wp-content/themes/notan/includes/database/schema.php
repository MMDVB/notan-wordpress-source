<?php
/**
 * Notan Theme — Custom Relational Database Schema (Sports Training System)
 *
 * این فایل جداول اختصاصی سیستم برنامه‌ریزی تمرینی نوتان را از طریق dbDelta ایجاد
 * و در صورت به‌روزرسانی نسخه قالب، ساختار دیتابیس را به صورت خودکار همگام‌سازی می‌کند:
 * - رشته‌های ورزشی (notan_sports)
 * - برنامه‌های تمرینی (notan_training_plans)
 * - برنامه‌های ماهانه (notan_plan_months)
 * - برنامه‌های هفتگی (notan_plan_weeks)
 * - جلسات تمرینی روزانه (notan_plan_sessions)
 * - تخصیص برنامه به ورزشکاران (notan_athlete_assignments)
 * - وضعیت تکمیل جلسات هر ورزشکار (notan_session_progress)
 * - گزارش‌های هفتگی ورزشکاران (notan_weekly_reports)
 *
 * @package Notan
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NOTAN_DB_VERSION', '1.0.0' );

/**
 * دریافت نام یک جدول با پیشوند وردپرس.
 *
 * @param string $suffix نام جدول بدون پیشوند.
 * @return string
 */
function notan_table( $suffix ) {
	global $wpdb;
	return $wpdb->prefix . 'notan_' . $suffix;
}

/**
 * ایجاد یا به‌روزرسانی جداول اختصاصی نوتان در دیتابیس.
 */
function notan_install_database_tables() {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$charset_collate = $wpdb->get_charset_collate();

	$sports_table      = notan_table( 'sports' );
	$plans_table       = notan_table( 'training_plans' );
	$months_table      = notan_table( 'plan_months' );
	$weeks_table       = notan_table( 'plan_weeks' );
	$sessions_table    = notan_table( 'plan_sessions' );
	$assignments_table = notan_table( 'athlete_assignments' );
	$progress_table    = notan_table( 'session_progress' );
	$reports_table     = notan_table( 'weekly_reports' );

	$sql = "CREATE TABLE {$sports_table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		name varchar(191) NOT NULL,
		slug varchar(191) NOT NULL,
		description text NULL,
		sort_order int(11) NOT NULL DEFAULT 0,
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
		KEY training_type (training_type)
	) {$charset_collate};

	CREATE TABLE {$progress_table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		user_id bigint(20) unsigned NOT NULL,
		assignment_id bigint(20) unsigned NOT NULL,
		session_id bigint(20) unsigned NOT NULL,
		status varchar(20) NOT NULL DEFAULT 'upcoming',
		completed_at datetime NULL,
		updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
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
		created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY  (id),
		KEY user_week (user_id, week_id),
		KEY assignment_id (assignment_id)
	) {$charset_collate};";

	dbDelta( $sql );
	update_option( 'notan_db_version', NOTAN_DB_VERSION );
}

add_action( 'after_switch_theme', 'notan_install_database_tables' );

/**
 * بررسی خودکار نسخه دیتابیس هنگام جایگزینی فایل‌های قالب بدون غیرفعال‌سازی مجدد.
 */
function notan_maybe_upgrade_database() {
	if ( get_option( 'notan_db_version' ) !== NOTAN_DB_VERSION ) {
		notan_install_database_tables();
	}
}
add_action( 'init', 'notan_maybe_upgrade_database', 5 );
