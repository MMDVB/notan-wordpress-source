<?php
/**
 * Notan Academy — Schema Migration 2.4.0 (Subscriptions, Session Packages & Payments Ledger)
 *
 * PREPARED BUT NOT EXECUTED AUTOMATICALLY.
 * Additively extends `subscription_plans` and `subscriptions`, and creates `wp_notan_payments`.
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

class Migration240SubscriptionsAndFinance implements SchemaMigrationInterface {

	const TARGET_VERSION = '2.4.0';

	public function get_version() {
		return self::TARGET_VERSION;
	}

	public function get_title() {
		return __( 'گسترش جداول اشتراک‌ها و ایجاد دفتر کل پرداخت‌ها (۲.۴.۰)', 'notan-academy' );
	}

	public function get_description() {
		return __( 'مهاجرت افزایشی جهت پشتیبانی از پلن‌های جلسه‌ای/زمانی، دوره ارفاق، جزئیات مالی اشتراک و جدول ثبت پرداخت‌ها، فاکتورها و استردادها بدون تغییر در داده‌های قبلی.', 'notan-academy' );
	}

	public function get_affected_tables() {
		return array(
			Notan_Academy_Schema::table( 'subscription_plans' ),
			Notan_Academy_Schema::table( 'subscriptions' ),
			Notan_Academy_Schema::table( 'payments' ),
		);
	}

	public function get_sql( $charset_collate ) {
		$sub_plans_table     = Notan_Academy_Schema::table( 'subscription_plans' );
		$subscriptions_table = Notan_Academy_Schema::table( 'subscriptions' );
		$payments_table      = Notan_Academy_Schema::table( 'payments' );

		return "CREATE TABLE {$sub_plans_table} (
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
			plan_type varchar(40) NOT NULL DEFAULT 'monthly',
			sessions_count int(11) NOT NULL DEFAULT 0,
			eligible_classes_json text NULL,
			eligible_sports_json text NULL,
			renewal_settings_json text NULL,
			grace_period_days int(11) NOT NULL DEFAULT 0,
			visibility varchar(20) NOT NULL DEFAULT 'public',
			is_promotional tinyint(1) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY wc_product_id (wc_product_id),
			KEY plan_type (plan_type),
			KEY status (status)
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
			sessions_total int(11) NOT NULL DEFAULT 0,
			sessions_remaining int(11) NOT NULL DEFAULT 0,
			price_paid_toman bigint(20) unsigned NOT NULL DEFAULT 0,
			discount_toman bigint(20) unsigned NOT NULL DEFAULT 0,
			tax_toman bigint(20) unsigned NOT NULL DEFAULT 0,
			grace_until date NULL,
			invoice_ref varchar(64) NOT NULL DEFAULT '',
			notes text NULL,
			cancelled_at datetime NULL,
			refunded_at datetime NULL,
			suspended_at datetime NULL,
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

		CREATE TABLE {$payments_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			subscription_id bigint(20) unsigned NOT NULL DEFAULT 0,
			enrollment_id bigint(20) unsigned NOT NULL DEFAULT 0,
			wc_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			invoice_ref varchar(64) NOT NULL DEFAULT '',
			amount_toman bigint(20) NOT NULL DEFAULT 0,
			discount_toman bigint(20) unsigned NOT NULL DEFAULT 0,
			tax_toman bigint(20) unsigned NOT NULL DEFAULT 0,
			refund_amount_toman bigint(20) unsigned NOT NULL DEFAULT 0,
			currency varchar(10) NOT NULL DEFAULT 'IRT',
			payment_method varchar(40) NOT NULL DEFAULT 'woocommerce',
			gateway_ref varchar(120) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'paid',
			notes text NULL,
			paid_at datetime NULL,
			refunded_at datetime NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY subscription_id (subscription_id),
			KEY wc_order_id (wc_order_id),
			KEY status (status),
			KEY paid_at (paid_at),
			KEY invoice_ref (invoice_ref)
		) {$charset_collate};";
	}

	public function get_rollback_sql() {
		$sub_plans_table     = Notan_Academy_Schema::table( 'subscription_plans' );
		$subscriptions_table = Notan_Academy_Schema::table( 'subscriptions' );
		$payments_table      = Notan_Academy_Schema::table( 'payments' );

		return "DROP TABLE IF EXISTS {$payments_table};\n"
			. "ALTER TABLE {$sub_plans_table} DROP COLUMN plan_type, DROP COLUMN sessions_count, DROP COLUMN eligible_classes_json, DROP COLUMN eligible_sports_json, DROP COLUMN renewal_settings_json, DROP COLUMN grace_period_days, DROP COLUMN visibility, DROP COLUMN is_promotional;\n"
			. "ALTER TABLE {$subscriptions_table} DROP COLUMN sessions_total, DROP COLUMN sessions_remaining, DROP COLUMN price_paid_toman, DROP COLUMN discount_toman, DROP COLUMN tax_toman, DROP COLUMN grace_until, DROP COLUMN invoice_ref, DROP COLUMN notes, DROP COLUMN cancelled_at, DROP COLUMN refunded_at, DROP COLUMN suspended_at;";
	}

	public function is_applied() {
		global $wpdb;
		$payments_table      = Notan_Academy_Schema::table( 'payments' );
		$subscriptions_table = Notan_Academy_Schema::table( 'subscriptions' );

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $payments_table ) ) !== $payments_table ) {
			return false;
		}
		$s_cols = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$subscriptions_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return in_array( 'sessions_remaining', $s_cols, true );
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
			'existing_data_impact' => __( 'جدول دفتر کل پرداخت‌ها ایجاد و ستون‌های مالی افزایشی به جداول پلن‌ها و اشتراک‌ها افزوده می‌شوند.', 'notan-academy' ),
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
				__( 'تغییرات اسکیما ۲.۴.۰ توسط dbDelta تأیید نشد.', 'notan-academy' ),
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
