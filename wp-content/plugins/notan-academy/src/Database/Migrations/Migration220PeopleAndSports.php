<?php
/**
 * Notan Academy — Schema Migration 2.2.0 (People Management & Sports Disciplines)
 *
 * PREPARED BUT NOT EXECUTED AUTOMATICALLY.
 * Additively extends `athletes`, `coaches`, and `sports` tables via dbDelta
 * only upon explicit administrator confirmation.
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

class Migration220PeopleAndSports implements SchemaMigrationInterface {

	const TARGET_VERSION = '2.2.0';

	public function get_version() {
		return self::TARGET_VERSION;
	}

	public function get_title() {
		return __( 'گسترش جداول افراد و رشته‌های ورزشی (۲.۲.۰)', 'notan-academy' );
	}

	public function get_description() {
		return __( 'مهاجرت افزایشی (غیرمخرب) برای افزودن فیلدهای تکمیلی پروفایل ورزشکاران (وضعیت، کد ملی، جنسیت، تاریخ تولد، سطح ورزشی، یادداشت پزشکی و رضایت‌نامه)، مربیان (ایمیل، مدارک، شبکه‌های اجتماعی، دسترسی‌پذیری، نمایش عمومی) و زیرمجموعه رشته‌های ورزشی بدون تغییر در داده‌های قبلی.', 'notan-academy' );
	}

	public function get_affected_tables() {
		return array(
			Notan_Academy_Schema::table( 'athletes' ),
			Notan_Academy_Schema::table( 'coaches' ),
			Notan_Academy_Schema::table( 'sports' ),
		);
	}

	public function get_sql( $charset_collate ) {
		$athletes_table = Notan_Academy_Schema::table( 'athletes' );
		$coaches_table  = Notan_Academy_Schema::table( 'coaches' );
		$sports_table   = Notan_Academy_Schema::table( 'sports' );

		return "CREATE TABLE {$athletes_table} (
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

		CREATE TABLE {$sports_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(191) NOT NULL,
			slug varchar(191) NOT NULL,
			description text NULL,
			sort_order int(11) NOT NULL DEFAULT 0,
			discipline_code varchar(40) NOT NULL DEFAULT 'general',
			parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
			icon varchar(64) NOT NULL DEFAULT '',
			image_id bigint(20) unsigned NOT NULL DEFAULT 0,
			is_visible tinyint(1) NOT NULL DEFAULT 1,
			status varchar(20) NOT NULL DEFAULT 'active',
			custom_fields_json longtext NULL,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY parent_id (parent_id),
			KEY status (status)
		) {$charset_collate};";
	}

	public function get_rollback_sql() {
		$athletes_table = Notan_Academy_Schema::table( 'athletes' );
		$coaches_table  = Notan_Academy_Schema::table( 'coaches' );
		$sports_table   = Notan_Academy_Schema::table( 'sports' );

		return "ALTER TABLE {$athletes_table} DROP COLUMN first_name, DROP COLUMN last_name, DROP COLUMN national_id, DROP COLUMN birth_date, DROP COLUMN gender, DROP COLUMN address, DROP COLUMN athletic_level, DROP COLUMN status, DROP COLUMN avatar_id, DROP COLUMN medical_notes, DROP COLUMN medical_consent, DROP COLUMN custom_fields_json, DROP COLUMN registered_at;\n"
			. "ALTER TABLE {$coaches_table} DROP COLUMN email, DROP COLUMN avatar_id, DROP COLUMN certifications, DROP COLUMN qualifications, DROP COLUMN social_links_json, DROP COLUMN availability_json, DROP COLUMN sports_ids_json, DROP COLUMN is_public, DROP COLUMN status;\n"
			. "ALTER TABLE {$sports_table} DROP COLUMN parent_id, DROP COLUMN icon, DROP COLUMN image_id, DROP COLUMN is_visible, DROP COLUMN status, DROP COLUMN custom_fields_json, DROP COLUMN updated_at;";
	}

	public function is_applied() {
		global $wpdb;
		$athletes_table = Notan_Academy_Schema::table( 'athletes' );
		$coaches_table  = Notan_Academy_Schema::table( 'coaches' );
		$sports_table   = Notan_Academy_Schema::table( 'sports' );

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $athletes_table ) ) !== $athletes_table ) {
			return false;
		}
		$a_cols = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$athletes_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$c_cols = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$coaches_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$s_cols = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$sports_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return in_array( 'medical_notes', $a_cols, true )
			&& in_array( 'availability_json', $c_cols, true )
			&& in_array( 'parent_id', $s_cols, true );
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
			'existing_data_impact' => __( 'فقط ستون‌ها و ایندکس‌های افزایشی جدید به جداول athletes، coaches و sports اضافه می‌شوند؛ رکوردهای فعلی دست‌نخورده باقی می‌مانند.', 'notan-academy' ),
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
				__( 'تغییرات اسکیما ۲.۲.۰ توسط dbDelta تأیید نشد.', 'notan-academy' ),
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
