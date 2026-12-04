<?php
/**
 * Notan Academy — Schema Migration 2.5.0 (In-App Notifications & Multi-Channel Retry Queue)
 *
 * PREPARED BUT NOT EXECUTED AUTOMATICALLY.
 * Creates `wp_notan_notifications` and `wp_notan_notification_queue`.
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

class Migration250Notifications implements SchemaMigrationInterface {

	const TARGET_VERSION = '2.5.0';

	public function get_version() {
		return self::TARGET_VERSION;
	}

	public function get_title() {
		return __( 'ایجاد جداول اعلان‌های درون‌برنامه‌ای و صف ارسال چندکاناله (۲.۵.۰)', 'notan-academy' );
	}

	public function get_description() {
		return __( 'مهاجرت افزایشی برای ساخت جدول اعلان‌های داشبورد ورزشکار و مربی و جدول صف ارسال با قابلیت تلاش مجدد (Retry) بدون تغییر در جداول موجود.', 'notan-academy' );
	}

	public function get_affected_tables() {
		return array(
			Notan_Academy_Schema::table( 'notifications' ),
			Notan_Academy_Schema::table( 'notification_queue' ),
		);
	}

	public function get_sql( $charset_collate ) {
		$notifications_table = Notan_Academy_Schema::table( 'notifications' );
		$queue_table         = Notan_Academy_Schema::table( 'notification_queue' );

		return "CREATE TABLE {$notifications_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			event_key varchar(64) NOT NULL,
			title varchar(191) NOT NULL,
			message text NULL,
			action_url varchar(500) NOT NULL DEFAULT '',
			severity varchar(20) NOT NULL DEFAULT 'info',
			is_read tinyint(1) NOT NULL DEFAULT 0,
			read_at datetime NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY user_read (user_id, is_read),
			KEY event_key (event_key),
			KEY created_at (created_at)
		) {$charset_collate};

		CREATE TABLE {$queue_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			channel varchar(20) NOT NULL DEFAULT 'email',
			recipient varchar(191) NOT NULL DEFAULT '',
			event_key varchar(64) NOT NULL,
			subject varchar(255) NOT NULL DEFAULT '',
			payload_json longtext NULL,
			attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
			max_attempts tinyint(3) unsigned NOT NULL DEFAULT 3,
			status varchar(20) NOT NULL DEFAULT 'pending',
			last_error text NULL,
			scheduled_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			processed_at datetime NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY status_scheduled (status, scheduled_at),
			KEY channel (channel),
			KEY user_id (user_id)
		) {$charset_collate};";
	}

	public function get_rollback_sql() {
		$notifications_table = Notan_Academy_Schema::table( 'notifications' );
		$queue_table         = Notan_Academy_Schema::table( 'notification_queue' );

		return "DROP TABLE IF EXISTS {$notifications_table};\nDROP TABLE IF EXISTS {$queue_table};";
	}

	public function is_applied() {
		global $wpdb;
		$notifications_table = Notan_Academy_Schema::table( 'notifications' );
		$queue_table         = Notan_Academy_Schema::table( 'notification_queue' );

		return ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $notifications_table ) ) === $notifications_table )
			&& ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $queue_table ) ) === $queue_table );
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
			'existing_data_impact' => __( 'هیچ‌گونه تغییری در جداول قبلی ایجاد نمی‌شود؛ صرفاً دو جدول اعلان و صف ارسال ساخته می‌شوند.', 'notan-academy' ),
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
				__( 'ایجاد جداول اعلان و صف پیام (۲.۵.۰) توسط dbDelta تأیید نشد.', 'notan-academy' ),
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
