<?php
/**
 * Notan Academy — Migration & Integrity Verifier
 *
 * Strictly read-only diagnostic verification suite validating:
 * 1. Existence of all 16 core tables (and optional 2.1.0 audit_logs table status)
 * 2. Absence of duplicate active `theme_migration` + `woocommerce_order` subscriptions
 * 3. Coach linkage consistency (`user_id = 0` warnings and multi-coach policy check)
 * 4. 7-role registration & privilege isolation integrity
 * 5. Friday SMS reminder schedule & cron integrity
 *
 * @package NotanAcademy\Database
 * @since   1.1.0
 */

namespace NotanAcademy\Database;

use NotanAcademy\Security\RoleManager;
use Notan_Academy_Coach_Linker;
use Notan_Academy_SMS_Manager;
use Notan_Academy_Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MigrationVerifier {

	/**
	 * Run full read-only verification checks and return structured pass/warn/fail assertions.
	 *
	 * @return array{passed: bool, checks: array<string, array<string, mixed>>, checked_at: string}
	 */
	public static function verify_all() {
		$checks = array(
			'core_tables_16'        => self::check_core_tables(),
			'duplicate_subscriptions' => self::check_duplicate_subscriptions(),
			'coach_linkage'         => self::check_coach_linkage(),
			'roles_isolation'         => self::check_roles_isolation(),
			'friday_sms_schedule'     => self::check_friday_sms_schedule(),
			'ecosystem_260_readiness' => self::check_ecosystem_260_readiness(),
		);

		$all_passed = true;
		foreach ( $checks as $c ) {
			if ( 'fail' === $c['status'] ) {
				$all_passed = false;
				break;
			}
		}

		return array(
			'passed'     => $all_passed,
			'checks'     => $checks,
			'checked_at' => current_time( 'mysql' ),
		);
	}

	/**
	 * Verify all 16 existing core tables exist.
	 *
	 * @return array<string, mixed>
	 */
	public static function check_core_tables() {
		$tables  = Notan_Academy_Schema::inspect_tables();
		$missing = array();
		foreach ( $tables as $suffix => $info ) {
			if ( empty( $info['exists'] ) ) {
				$missing[] = $info['table'];
			}
		}

		return array(
			'status'  => empty( $missing ) ? 'pass' : 'fail',
			'label'   => __( 'یکپارچگی ۱۶ جدول پایه دیتابیس', 'notan-academy' ),
			'missing' => $missing,
			'message' => empty( $missing )
				? __( 'هر ۱۶ جدول پایه موجود و فعال هستند.', 'notan-academy' )
				: sprintf( __( 'جداول یافت‌نشده: %s', 'notan-academy' ), implode( ', ', $missing ) ),
		);
	}

	/**
	 * Check for users holding active/pending `theme_migration` subscriptions alongside active `woocommerce_order` records.
	 *
	 * @return array<string, mixed>
	 */
	public static function check_duplicate_subscriptions() {
		global $wpdb;

		$subs_table = Notan_Academy_Schema::table( 'subscriptions' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $subs_table ) ) !== $subs_table ) {
			return array(
				'status'  => 'warn',
				'label'   => __( 'کنترل اشتراک‌های تکراری', 'notan-academy' ),
				'count'   => 0,
				'message' => __( 'جدول اشتراک‌ها هنوز ایجاد نشده است.', 'notan-academy' ),
			);
		}

		$dup_users = (int) $wpdb->get_var(
			"SELECT COUNT(DISTINCT tm.user_id)
			 FROM {$subs_table} tm
			 INNER JOIN {$subs_table} wc ON wc.user_id = tm.user_id
			 WHERE tm.source = 'theme_migration'
			   AND tm.status IN ('active', 'pending')
			   AND wc.source = 'woocommerce_order'
			   AND wc.status = 'active'" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		return array(
			'status'  => ( 0 === $dup_users ) ? 'pass' : 'warn',
			'label'   => __( 'یکپارچگی اشتراک‌های قالب و ووکامرس', 'notan-academy' ),
			'count'   => $dup_users,
			'message' => ( 0 === $dup_users )
				? __( 'هیچ اشتراک دوگانه فعالی بین سوابق قالب و ووکامرس وجود ندارد.', 'notan-academy' )
				: sprintf( __( '%d کاربر دارای همزمان رکورد فعال theme_migration و woocommerce_order است که با اجرای Migration ادغام می‌شود.', 'notan-academy' ), $dup_users ),
		);
	}

	/**
	 * Verify coach records and multi-coach user policy compliance.
	 *
	 * @return array<string, mixed>
	 */
	public static function check_coach_linkage() {
		global $wpdb;

		$coaches_table = Notan_Academy_Schema::table( 'coaches' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $coaches_table ) ) !== $coaches_table ) {
			return array(
				'status'  => 'warn',
				'label'   => __( 'اتصال مربیان', 'notan-academy' ),
				'message' => __( 'جدول مربیان هنوز ایجاد نشده است.', 'notan-academy' ),
			);
		}

		$unlinked_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$coaches_table} WHERE user_id = 0" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$multi_conflicts = 0;

		if ( ! Notan_Academy_Coach_Linker::is_multi_coach_user_allowed() ) {
			$multi_conflicts = (int) $wpdb->get_var(
				"SELECT COUNT(*) FROM (
					SELECT user_id FROM {$coaches_table} WHERE user_id > 0 GROUP BY user_id HAVING COUNT(*) > 1
				) dup" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
		}

		$status = 'pass';
		if ( $multi_conflicts > 0 ) {
			$status = 'fail';
		} elseif ( $unlinked_count > 0 ) {
			$status = 'warn';
		}

		return array(
			'status'          => $status,
			'label'           => __( 'اتصال مربیان و سیاست یکتایی حساب', 'notan-academy' ),
			'unlinked_count'  => $unlinked_count,
			'multi_conflicts' => $multi_conflicts,
			'message'         => sprintf(
				__( 'مربیان بدون حساب کاربری (user_id=0): %1$d | تعارض اتصال چندمربی: %2$d', 'notan-academy' ),
				$unlinked_count,
				$multi_conflicts
			),
		);
	}

	/**
	 * Verify all 7 roles exist and non-admin roles remain isolated from privileged WP caps.
	 *
	 * @return array<string, mixed>
	 */
	public static function check_roles_isolation() {
		$issues = array();
		foreach ( RoleManager::get_role_definitions() as $slug => $def ) {
			if ( ! RoleManager::is_role_properly_isolated( $slug ) ) {
				$issues[] = $slug;
			}
		}

		return array(
			'status'         => empty( $issues ) ? 'pass' : 'fail',
			'label'          => __( 'ایزولاسیون امنیتی سیستم ۷ نقشی', 'notan-academy' ),
			'non_isolated'   => $issues,
			'message'        => empty( $issues )
				? __( 'هر ۷ نقش ثبت‌شده و ایزولاسیون دسترسی‌های غیرمدیریتی برقرار است.', 'notan-academy' )
				: sprintf( __( 'نقش‌های نیازمند همگام‌سازی دسترسی: %s', 'notan-academy' ), implode( ', ', $issues ) ),
		);
	}

	/**
	 * Verify Friday SMS reminder schedule consistency & Cron hooks.
	 *
	 * @return array<string, mixed>
	 */
	public static function check_friday_sms_schedule() {
		$settings         = Notan_Academy_SMS_Manager::get_static_settings();
		$followup_enabled = ! empty( $settings['friday_second_reminder_enabled'] );
		$schedule         = Notan_Academy_SMS_Manager::calculate_friday_schedule(
			(string) $settings['friday_reminder_time'],
			(string) $settings['friday_second_reminder_time'],
			$followup_enabled
		);

		if ( is_wp_error( $schedule ) ) {
			return array(
				'status'  => 'fail',
				'label'   => __( 'زمان‌بندی پیامک یادآور جمعه‌ها', 'notan-academy' ),
				'message' => $schedule->get_error_message(),
			);
		}

		$primary_cron  = wp_next_scheduled( 'notan_academy_weekly_friday_reminder' );
		$followup_cron = wp_next_scheduled( 'notan_academy_weekly_friday_followup' );
		$collision     = ( $primary_cron && $followup_cron && (int) $primary_cron === (int) $followup_cron );

		return array(
			'status'        => ( ! $primary_cron || $collision ) ? 'warn' : 'pass',
			'label'         => __( 'زمان‌بندی پیامک یادآور جمعه‌ها', 'notan-academy' ),
			'friday_date'   => $schedule['friday_date'],
			'timezone'      => $schedule['timezone'],
			'primary_cron'  => $primary_cron,
			'followup_cron' => $followup_cron,
			'message'       => $collision
				? __( 'هشدار: زمان اجرای هر دو رویداد Cron یکسان شده است.', 'notan-academy' )
				: sprintf( __( 'تاریخ جمعه هدف: %1$s (%2$s)', 'notan-academy' ), $schedule['friday_date'], $schedule['timezone'] ),
		);
	}

	/**
	 * Advisory check for optional 2.6.0 ecosystem tables (`exercises`, `athlete_workout_items`, `messages`).
	 * Never fails pre-migration 2.0.0 systems since fallback storage keeps all features operational.
	 *
	 * @return array<string, mixed>
	 */
	public static function check_ecosystem_260_readiness() {
		global $wpdb;
		$tables  = array( 'exercises', 'athlete_workout_items', 'messages' );
		$pending = array();
		foreach ( $tables as $suffix ) {
			$t = Notan_Academy_Schema::table( $suffix );
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) !== $t ) {
				$pending[] = $t;
			}
		}

		return array(
			'status'  => empty( $pending ) ? 'pass' : 'warn',
			'label'   => __( 'آمادگی جداول تکمیلی نسخه ۲.۶.۰ (بانک حرکات، شخصی‌سازی تمرین و پیام‌ها)', 'notan-academy' ),
			'pending' => $pending,
			'message' => empty( $pending )
				? __( 'تمامی جداول ۲.۶.۰ ایجاد و فعال هستند.', 'notan-academy' )
				: sprintf( __( 'سیستم در حالت سازگار بدون تغییر خودکار دیتابیس (2.0.0 Fallback) فعال است. جداول آماده مهاجرت با تایید مدیر: %s', 'notan-academy' ), implode( ', ', $pending ) ),
		);
	}
}
