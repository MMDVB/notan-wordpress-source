<?php
/**
 * Notan Academy — Schema Migration 2.1.0 (Additive `wp_notan_audit_logs`)
 *
 * PREPARED BUT NOT EXECUTED AUTOMATICALLY.
 * Adds `{$wpdb->prefix}notan_audit_logs` via dbDelta only when explicitly approved
 * by an administrator with `notan_run_migrations` and `manage_options`.
 * Leaves all 16 existing tables, data, and options intact.
 *
 * @package NotanAcademy\Database\Migrations
 * @since   1.1.0
 */

namespace NotanAcademy\Database\Migrations;

use NotanAcademy\Database\BaseRepository;
use NotanAcademy\Database\SchemaMigrationInterface;
use Notan_Academy_Schema;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Migration210AuditLogs implements SchemaMigrationInterface {

	const TARGET_VERSION = '2.1.0';

	/**
	 * {@inheritdoc}
	 */
	public function get_version() {
		return self::TARGET_VERSION;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_title() {
		return __( 'ایجاد جدول ثبت رویدادهای امنیتی و ممیزی (wp_notan_audit_logs)', 'notan-academy' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'مهاجرت افزایشی (غیرمخرب) برای ساخت جدول هفدهم جهت نگهداری تاریخچه تغییرات نقش‌ها، اتصال مربیان، تنظیمات و مهاجرت‌ها بدون تغییر در ۱۶ جدول موجود.', 'notan-academy' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_affected_tables() {
		return array( Notan_Academy_Schema::table( 'audit_logs' ) );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_sql( $charset_collate ) {
		$table = Notan_Academy_Schema::table( 'audit_logs' );

		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			actor_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			actor_role varchar(64) NOT NULL DEFAULT '',
			action varchar(100) NOT NULL,
			target_type varchar(64) NOT NULL DEFAULT '',
			target_id varchar(64) NOT NULL DEFAULT '',
			severity varchar(20) NOT NULL DEFAULT 'info',
			metadata_json longtext NULL,
			ip_address varchar(45) NOT NULL DEFAULT '',
			user_agent varchar(255) NOT NULL DEFAULT '',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY actor_user_id (actor_user_id),
			KEY action (action),
			KEY target_lookup (target_type, target_id),
			KEY severity (severity),
			KEY created_at (created_at)
		) {$charset_collate};";
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_rollback_sql() {
		$table = Notan_Academy_Schema::table( 'audit_logs' );
		return "DROP TABLE IF EXISTS {$table};";
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_applied() {
		global $wpdb;
		$table = Notan_Academy_Schema::table( 'audit_logs' );
		return ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table );
	}

	/**
	 * {@inheritdoc}
	 */
	public function dry_run() {
		global $wpdb;

		$table           = Notan_Academy_Schema::table( 'audit_logs' );
		$charset_collate = method_exists( $wpdb, 'get_charset_collate' ) ? $wpdb->get_charset_collate() : 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
		$exists          = $this->is_applied();

		return array(
			'version'          => self::TARGET_VERSION,
			'title'            => $this->get_title(),
			'table'            => $table,
			'already_applied'  => $exists,
			'destructive'      => false,
			'existing_data_impact' => __( 'هیچ‌گونه تغییری در ۱۶ جدول فعلی یا داده‌های موجود ایجاد نمی‌شود (صرفاً جدول جدید ایجاد می‌گردد).', 'notan-academy' ),
			'sql_preview'      => $this->get_sql( $charset_collate ),
			'rollback_sql'     => $this->get_rollback_sql(),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function up( $confirmed = false ) {
		global $wpdb;

		if ( true !== $confirmed ) {
			return new WP_Error(
				'schema_confirmation_required',
				__( 'اجرای تغییر دیتابیس بدون تأیید صریح مسدود شده است.', 'notan-academy' )
			);
		}

		if ( ! current_user_can( 'notan_run_migrations' ) || ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'schema_forbidden',
				__( 'تنها مدیر کل مجاز به اجرای تغییرات ساختار دیتابیس است.', 'notan-academy' )
			);
		}

		if ( ! function_exists( 'dbDelta' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		if ( ! function_exists( 'dbDelta' ) ) {
			return new WP_Error( 'dbdelta_missing', __( 'تابع dbDelta وردپرس در دسترس نیست.', 'notan-academy' ) );
		}

		$charset_collate = $wpdb->get_charset_collate();
		$sql             = $this->get_sql( $charset_collate );
		$dbdelta_output  = dbDelta( $sql );

		BaseRepository::flush_table_cache();
		$applied = $this->is_applied();

		if ( ! $applied ) {
			return new WP_Error(
				'schema_migration_failed',
				__( 'ایجاد جدول wp_notan_audit_logs توسط dbDelta تأیید نشد. لطفاً دسترسی SQL و خطای دیتابیس را بررسی کنید.', 'notan-academy' ),
				array(
					'version'        => self::TARGET_VERSION,
					'table'          => Notan_Academy_Schema::table( 'audit_logs' ),
					'dbdelta_output' => $dbdelta_output,
					'last_error'     => isset( $wpdb->last_error ) ? (string) $wpdb->last_error : '',
				)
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
