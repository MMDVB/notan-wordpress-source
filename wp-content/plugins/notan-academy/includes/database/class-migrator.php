<?php
/**
 * Notan Academy — Safe Idempotent Data Migrator & Tutor LMS Non-Destructive Importer
 *
 * سیستم مهاجرت قابل تکرار، کنترل‌شده و غیرمخرب:
 * ۱. پیش‌نمایش دقیق (Dry Run) پیش از اجرا جهت گزارش تعداد ورزشکاران، اشتراک‌ها، مربیان و نقش‌های قابل انتقال
 * ۲. اجرای دستی صرفاً با تأیید صریح مدیر کل (بدون اجرای خودکار در زمان Activation)
 * ۳. ثبت مقایسه وضعیت جداول قبل و بعد از Migration
 * ۴. یکپارچه‌سازی سوابق اشتراک (جلوگیری از ثبت دو اشتراک فعال همزمان theme_migration و woocommerce_order با حفظ سوابق قبلی)
 * ۵. انتقال غیرمخرب دوره‌ها، سرفصل‌ها و ثبت‌نام‌های Tutor LMS با پشتیبانی کامل از Dry Run
 *
 * @package NotanAcademy
 * @since   1.0.0
 */

use NotanAcademy\Database\MigrationSnapshot;
use NotanAcademy\Database\MigrationVerifier;
use NotanAcademy\Security\AuditLogger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Notan_Academy_Migrator {

	const OPTION_STATE = 'notan_academy_migration_state';

	/**
	 * دریافت تاریخچه و وضعیت آخرین اجرای مراحل مهاجرت.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_state() {
		$state = get_option( self::OPTION_STATE, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * پیش‌نمایش بدون تغییر (Dry Run) برای مهاجرت داده‌های قالب Notan.
	 * هیچ عملیات نوشتنی در دیتابیس، متادیتا یا نقش‌ها انجام نمی‌دهد.
	 *
	 * @return array<string, mixed>
	 */
	public static function preview_theme_migration() {
		global $wpdb;

		$athletes_table    = Notan_Academy_Schema::table( 'athletes' );
		$subs_table        = Notan_Academy_Schema::table( 'subscriptions' );
		$coaches_table     = Notan_Academy_Schema::table( 'coaches' );
		$assignments_table = Notan_Academy_Schema::table( 'athlete_assignments' );

		$tables_snapshot = Notan_Academy_Schema::inspect_tables();
		$athlete_uids    = self::collect_candidate_athlete_user_ids();

		$athletes_table_exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $athletes_table ) ) === $athletes_table );
		$subs_table_exists     = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $subs_table ) ) === $subs_table );
		$coaches_table_exists  = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $coaches_table ) ) === $coaches_table );

		$athletes_existing      = 0;
		$athletes_pending       = 0;
		$subs_candidates        = 0;
		$subs_pending_insert    = 0;
		$subs_already_unified   = 0;
		$subs_would_supersede   = 0;
		$roles_athlete_pending  = 0;

		foreach ( $athlete_uids as $uid ) {
			$user = get_userdata( $uid );
			if ( ! ( $user instanceof WP_User ) ) {
				continue;
			}

			if ( $athletes_table_exists ) {
				$aid = (int) $wpdb->get_var(
					$wpdb->prepare( "SELECT id FROM {$athletes_table} WHERE user_id = %d LIMIT 1", $uid ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				);
				if ( $aid > 0 ) {
					$athletes_existing++;
				} else {
					$athletes_pending++;
				}
			} else {
				$athletes_pending++;
			}

			if ( ! in_array( Notan_Academy_Roles::ROLE_ATHLETE, (array) $user->roles, true ) ) {
				$roles_athlete_pending++;
			}

			$plan_name   = trim( (string) get_user_meta( $uid, '_notan_membership_plan', true ) );
			$status      = trim( (string) get_user_meta( $uid, '_notan_membership_status', true ) );
			$expiry_raw  = trim( (string) get_user_meta( $uid, '_notan_membership_expiry', true ) );
			$expiry_date = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $expiry_raw ) ? $expiry_raw : null;

			if ( '' !== $plan_name || '' !== $status || null !== $expiry_date ) {
				$subs_candidates++;
				if ( $subs_table_exists ) {
					$wc_covering = self::find_covering_wc_subscription( $uid, $expiry_date );
					$existing_tm = (int) $wpdb->get_var(
						$wpdb->prepare(
							"SELECT id FROM {$subs_table} WHERE user_id = %d AND source = 'theme_migration' AND status != 'superseded' ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
							$uid
						)
					);

					if ( $wc_covering ) {
						$subs_already_unified++;
						if ( $existing_tm > 0 ) {
							$subs_would_supersede++;
						}
					} elseif ( $existing_tm > 0 ) {
						$subs_already_unified++;
					} else {
						$subs_pending_insert++;
					}
				} else {
					$subs_pending_insert++;
				}
			}
		}

		// بررسی مربیان CPT (trainer)
		$trainer_ids = get_posts(
			array(
				'post_type'      => 'trainer',
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		$trainer_ids = is_array( $trainer_ids ) ? array_map( 'absint', $trainer_ids ) : array();

		$coaches_existing     = 0;
		$coaches_pending      = 0;
		$coaches_unlinked_uid = 0;
		$roles_coach_pending  = 0;

		foreach ( $trainer_ids as $tid ) {
			if ( $coaches_table_exists ) {
				$coach_row = $wpdb->get_row(
					$wpdb->prepare( "SELECT id, user_id FROM {$coaches_table} WHERE wp_post_id = %d LIMIT 1", $tid ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				);
				if ( $coach_row ) {
					$coaches_existing++;
					if ( (int) $coach_row->user_id <= 0 ) {
						$coaches_unlinked_uid++;
					}
				} else {
					$coaches_pending++;
					$coaches_unlinked_uid++;
				}
			} else {
				$coaches_pending++;
				$coaches_unlinked_uid++;
			}
		}

		if ( $coaches_table_exists ) {
			$linked_uids = $wpdb->get_col( "SELECT DISTINCT user_id FROM {$coaches_table} WHERE user_id > 0" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( is_array( $linked_uids ) ) {
				foreach ( $linked_uids as $cuid ) {
					$u = get_userdata( (int) $cuid );
					if ( $u instanceof WP_User && ! in_array( Notan_Academy_Roles::ROLE_COACH, (array) $u->roles, true ) ) {
						$roles_coach_pending++;
					}
				}
			}
		}

		$assignments_count = 0;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $assignments_table ) ) === $assignments_table ) {
			$assignments_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$assignments_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		return array(
			'dry_run'              => true,
			'checked_at'           => current_time( 'mysql' ),
			'athletes'             => array(
				'total_candidates' => count( $athlete_uids ),
				'already_in_table' => $athletes_existing,
				'pending_insert'   => $athletes_pending,
			),
			'subscriptions'        => array(
				'total_legacy_meta'        => $subs_candidates,
				'already_unified_or_wc'    => $subs_already_unified,
				'pending_insert'           => $subs_pending_insert,
				'redundant_to_supersede'   => $subs_would_supersede,
			),
			'coaches'              => array(
				'total_trainer_cpts' => count( $trainer_ids ),
				'already_in_table'   => $coaches_existing,
				'pending_insert'     => $coaches_pending,
				'unlinked_user_id_0' => $coaches_unlinked_uid,
			),
			'roles'                => array(
				'pending_athlete_roles'    => $roles_athlete_pending,
				'pending_coach_roles'      => $roles_coach_pending,
				'existing_roles_preserved' => true,
			),
			'existing_assignments' => $assignments_count,
			'tables_snapshot'      => $tables_snapshot,
		);
	}

	/**
	 * اجرای کامل و تکرارپذیر مهاجرت داده‌های پایه (Idempotent / بدون اجرای DDL).
	 * پیش از شروع مهاجرت داده‌ها بررسی می‌کند هر ۱۶ جدول پایه وجود داشته باشند؛ در غیر این صورت خطای صریح برمی‌گرداند.
	 *
	 * @param bool $dry_run اگر true باشد فقط گزارش پیش‌نمایش برمی‌گرداند.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function run_all( $dry_run = false ) {
		if ( $dry_run ) {
			return self::preview_theme_migration();
		}

		$tables_status  = Notan_Academy_Schema::inspect_tables();
		$missing_tables = array();
		foreach ( $tables_status as $info ) {
			if ( empty( $info['exists'] ) ) {
				$missing_tables[] = $info['table'];
			}
		}

		if ( ! empty( $missing_tables ) ) {
			return new WP_Error(
				'base_tables_missing',
				sprintf(
					/* translators: %s: comma-separated missing table names */
					__( 'پیش‌نیاز مهاجرت داده‌ها برقرار نیست: جداول پایه ۱۶گانه (%s) هنوز ایجاد نشده‌اند. لطفاً ابتدا از بخش «۰. ایجاد یا همگام‌سازی صریح ۱۶ جدول پایه (نسخه ۲.۰.۰)» (install_base_schema) با تأیید صریح مدیر کل آن‌ها را ایجاد کنید.', 'notan-academy' ),
					implode( ', ', $missing_tables )
				),
				array( 'missing_tables' => $missing_tables )
			);
		}

		$pre_snapshot  = MigrationSnapshot::capture( 'pre_theme_migration', true );
		$tables_before = $pre_snapshot['tables'];
		$results       = array();

		// ۱. ثبت وضعیت تأییدشده ۱۶ جدول پایه بدون اجرای هیچ‌گونه DDL
		$results['schema_sync'] = array(
			'status'       => 'verified_existing',
			'ddl_executed' => false,
			'db_version'   => (string) get_option( 'notan_academy_db_version', NOTAN_ACADEMY_DB_VERSION ),
			'tables'       => count( $tables_status ),
			'ran_at'       => current_time( 'mysql' ),
		);

		// ۲. مهاجرت ورزشکاران و یکپارچه‌سازی اشتراک‌های user_meta
		$results['athletes_and_subscriptions'] = self::migrate_athletes_and_subscriptions();

		// ۳. مهاجرت مربیان CPT (trainer) به جدول coaches با حفظ اطلاعات قبلی
		$results['trainer_cpts_to_coaches'] = self::migrate_trainer_cpts_to_coaches();

		// ۴. تخصیص غیرمخرب نقش‌های notan_athlete و notan_coach
		$results['roles_sync'] = self::sync_roles();

		$post_snapshot = MigrationSnapshot::capture( 'post_theme_migration', true );
		$tables_after  = $post_snapshot['tables'];
		$table_diff    = MigrationSnapshot::diff( $pre_snapshot, $post_snapshot );
		$verification  = MigrationVerifier::verify_all();

		$state                  = self::get_state();
		$state['last_full_run'] = current_time( 'mysql' );
		$state['steps']         = $results;
		$state['tables_diff']   = $table_diff;
		$state['verification']  = $verification;
		update_option( self::OPTION_STATE, $state );

		$logger = new AuditLogger();
		$logger->log(
			'theme_migration_executed',
			'migration',
			'run_all',
			array(
				'athletes_synced'      => (int) $results['athletes_and_subscriptions']['athletes_synced'],
				'subscriptions_synced' => (int) $results['athletes_and_subscriptions']['subscriptions_synced'],
				'coaches_synced'       => (int) $results['trainer_cpts_to_coaches']['coaches_synced'],
				'verification_passed'  => ! empty( $verification['passed'] ),
			),
			null,
			'notice'
		);

		return array(
			'dry_run'       => false,
			'steps'         => $results,
			'tables_before' => $tables_before,
			'tables_after'  => $tables_after,
			'tables_diff'   => $table_diff,
			'pre_snapshot'  => $pre_snapshot['id'],
			'post_snapshot' => $post_snapshot['id'],
			'verification'  => $verification,
		);
	}

	/**
	 * جمع‌آوری شناسه‌های کاربران کاندید برای پروفایل ورزشکار.
	 *
	 * @return int[]
	 */
	private static function collect_candidate_athlete_user_ids() {
		global $wpdb;

		$assignments_table = Notan_Academy_Schema::table( 'athlete_assignments' );
		$user_ids          = array();

		$meta_users = $wpdb->get_col(
			"SELECT DISTINCT user_id FROM {$wpdb->usermeta}
			 WHERE meta_key IN ('_notan_member_code', '_notan_membership_plan', '_notan_membership_status', '_notan_membership_expiry')"
		);
		if ( is_array( $meta_users ) ) {
			$user_ids = array_merge( $user_ids, array_map( 'absint', $meta_users ) );
		}

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $assignments_table ) ) === $assignments_table ) {
			$assigned_users = $wpdb->get_col( "SELECT DISTINCT user_id FROM {$assignments_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( is_array( $assigned_users ) ) {
				$user_ids = array_merge( $user_ids, array_map( 'absint', $assigned_users ) );
			}
		}

		return array_values( array_unique( array_filter( $user_ids ) ) );
	}

	/**
	 * بررسی وجود اشتراک ووکامرس پوشش‌دهنده برای جلوگیری از ثبت دو اشتراک فعال (theme_migration + woocommerce_order).
	 *
	 * @param int         $user_id     شناسه کاربر.
	 * @param string|null $expiry_date تاریخ انقضای میلادی از متای قالب.
	 * @return object|null
	 */
	public static function find_covering_wc_subscription( $user_id, $expiry_date = null ) {
		global $wpdb;

		$subs_table = Notan_Academy_Schema::table( 'subscriptions' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $subs_table ) ) !== $subs_table ) {
			return null;
		}

		$wc_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$subs_table}
				 WHERE user_id = %d
				   AND source = 'woocommerce_order'
				   AND wc_order_id > 0
				   AND status != 'superseded'
				 ORDER BY id DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				absint( $user_id )
			)
		);

		if ( ! is_array( $wc_rows ) || empty( $wc_rows ) ) {
			return null;
		}

		foreach ( $wc_rows as $row ) {
			if ( 'active' === $row->status || 'pending' === $row->status ) {
				return $row;
			}
			if ( null !== $expiry_date && (string) $row->expiry_date === (string) $expiry_date ) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * یکپارچه‌سازی سوابق اشتراک یک کاربر:
	 * اگر برای کاربر اشتراک معتبر `woocommerce_order` وجود داشته باشد، هر رکورد `theme_migration`
	 * هم‌دوره یا قدیمی‌تر بدون حذف فیزیکی به وضعیت `superseded` تغییر داده می‌شود تا به‌عنوان دو اشتراک مستقل محاسبه نشود.
	 *
	 * @param int $user_id شناسه کاربر.
	 * @return int تعداد رکوردهای ادغام‌شده (superseded).
	 */
	public static function consolidate_user_subscriptions( $user_id ) {
		global $wpdb;

		$user_id    = absint( $user_id );
		$subs_table = Notan_Academy_Schema::table( 'subscriptions' );
		if ( $user_id <= 0 || $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $subs_table ) ) !== $subs_table ) {
			return 0;
		}

		$covering_wc = self::find_covering_wc_subscription( $user_id );
		if ( ! $covering_wc ) {
			return 0;
		}

		$redundant_rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$subs_table}
				 WHERE user_id = %d
				   AND source = 'theme_migration'
				   AND status IN ('active', 'pending')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id
			)
		);

		$superseded_count = 0;
		if ( is_array( $redundant_rows ) ) {
			foreach ( $redundant_rows as $row_id ) {
				$updated = $wpdb->update(
					$subs_table,
					array(
						'status'     => 'superseded',
						'updated_at' => current_time( 'mysql' ),
					),
					array( 'id' => (int) $row_id ),
					array( '%s', '%s' ),
					array( '%d' )
				);
				if ( false !== $updated ) {
					$superseded_count++;
				}
			}
		}

		return $superseded_count;
	}

	/**
	 * همگام‌سازی یک کاربر با جداول athletes و subscriptions (با جلوگیری از ثبت اشتراک تکراری).
	 *
	 * @param int  $user_id           شناسه کاربر.
	 * @param bool $sync_subscription آیا اشتراک متای کاربر نیز همگام شود؟ (در زمان تکمیل سفارش ووکامرس false است).
	 * @return array{athlete_synced: bool, subscription_synced: bool, superseded_count: int}
	 */
	public static function sync_single_athlete_from_user( $user_id, $sync_subscription = true ) {
		global $wpdb;

		$user_id = absint( $user_id );
		$out     = array(
			'athlete_synced'      => false,
			'subscription_synced' => false,
			'superseded_count'    => 0,
		);

		if ( ! $user_id ) {
			return $out;
		}

		$user = get_userdata( $user_id );
		if ( ! ( $user instanceof WP_User ) ) {
			return $out;
		}

		$athletes_table    = Notan_Academy_Schema::table( 'athletes' );
		$subs_table        = Notan_Academy_Schema::table( 'subscriptions' );
		$assignments_table = Notan_Academy_Schema::table( 'athlete_assignments' );

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $athletes_table ) ) !== $athletes_table ) {
			return $out;
		}

		$member_code = sanitize_text_field( (string) get_user_meta( $user_id, '_notan_member_code', true ) );
		if ( '' === $member_code ) {
			$reg_ts      = strtotime( (string) $user->user_registered );
			$reg_year    = $reg_ts ? wp_date( 'Y', $reg_ts ) : wp_date( 'Y' );
			$member_code = sprintf( 'NT-%s-%03d', $reg_year, $user_id );
		}

		$mobile = '';
		foreach ( array( 'billing_phone', 'notan_mobile', 'mobile' ) as $phone_key ) {
			$raw  = (string) get_user_meta( $user_id, $phone_key, true );
			$norm = Notan_Academy_SMS_Manager::normalize_iran_phone( $raw );
			if ( '' !== $norm ) {
				$mobile = $norm;
				break;
			}
			if ( '' !== trim( $raw ) && '' === $mobile ) {
				$mobile = sanitize_text_field( $raw );
			}
		}

		$primary_sport_id = 0;
		$coach_user_id    = 0;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $assignments_table ) ) === $assignments_table ) {
			$assign = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT sport_id, coach_user_id FROM {$assignments_table} WHERE user_id = %d ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$user_id
				)
			);
			if ( $assign ) {
				$primary_sport_id = (int) $assign->sport_id;
				$coach_user_id    = (int) $assign->coach_user_id;
			}
		}

		$existing_athlete = $wpdb->get_row(
			$wpdb->prepare( "SELECT id, mobile, primary_sport_id, coach_user_id FROM {$athletes_table} WHERE user_id = %d LIMIT 1", $user_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		if ( $existing_athlete ) {
			$wpdb->update(
				$athletes_table,
				array(
					'member_code'      => $member_code,
					'mobile'           => '' !== $mobile ? $mobile : (string) $existing_athlete->mobile,
					'primary_sport_id' => $primary_sport_id > 0 ? $primary_sport_id : (int) $existing_athlete->primary_sport_id,
					'coach_user_id'    => $coach_user_id > 0 ? $coach_user_id : (int) $existing_athlete->coach_user_id,
					'updated_at'       => current_time( 'mysql' ),
				),
				array( 'id' => (int) $existing_athlete->id ),
				array( '%s', '%s', '%d', '%d', '%s' ),
				array( '%d' )
			);
		} else {
			$wpdb->insert(
				$athletes_table,
				array(
					'user_id'          => $user_id,
					'member_code'      => $member_code,
					'mobile'           => $mobile,
					'primary_sport_id' => $primary_sport_id,
					'coach_user_id'    => $coach_user_id,
					'created_at'       => current_time( 'mysql' ),
					'updated_at'       => current_time( 'mysql' ),
				),
				array( '%d', '%s', '%s', '%d', '%d', '%s', '%s' )
			);
		}
		$out['athlete_synced'] = true;

		if ( ! $sync_subscription ) {
			return $out;
		}

		// یکپارچه‌سازی اشتراک متای کاربر با اشتراک‌های ووکامرس
		$plan_name   = sanitize_text_field( (string) get_user_meta( $user_id, '_notan_membership_plan', true ) );
		$status      = sanitize_key( (string) get_user_meta( $user_id, '_notan_membership_status', true ) );
		$expiry_raw  = sanitize_text_field( (string) get_user_meta( $user_id, '_notan_membership_expiry', true ) );
		$expiry_date = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $expiry_raw ) ? $expiry_raw : null;

		if ( ( '' !== $plan_name || '' !== $status || null !== $expiry_date )
			&& $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $subs_table ) ) === $subs_table ) {

			$covering_wc = self::find_covering_wc_subscription( $user_id, $expiry_date );
			if ( $covering_wc ) {
				// رکورد ووکامرس وجود دارد؛ بدون ساخت ردیف تکراری theme_migration، رکوردهای اضافه را یکپارچه کن
				$out['superseded_count'] = self::consolidate_user_subscriptions( $user_id );
				return $out;
			}

			if ( '' === $status ) {
				$status = 'active';
			}
			if ( null !== $expiry_date ) {
				$exp_ts = strtotime( $expiry_date . ' 23:59:59' );
				if ( $exp_ts && $exp_ts < current_time( 'timestamp' ) ) {
					$status = 'expired';
				}
			}

			$existing_sub_id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$subs_table} WHERE user_id = %d AND source = 'theme_migration' AND status != 'superseded' ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$user_id
				)
			);

			if ( $existing_sub_id > 0 ) {
				$wpdb->update(
					$subs_table,
					array(
						'plan_title'  => '' !== $plan_name ? $plan_name : __( 'عضویت باشگاه ورزشی نوتان', 'notan-academy' ),
						'expiry_date' => $expiry_date,
						'status'      => $status,
						'updated_at'  => current_time( 'mysql' ),
					),
					array( 'id' => $existing_sub_id ),
					array( '%s', '%s', '%s', '%s' ),
					array( '%d' )
				);
			} else {
				$reg_ts     = strtotime( (string) $user->user_registered );
				$start_date = $reg_ts ? wp_date( 'Y-m-d', $reg_ts ) : wp_date( 'Y-m-d' );
				$wpdb->insert(
					$subs_table,
					array(
						'user_id'     => $user_id,
						'plan_id'     => 0,
						'plan_title'  => '' !== $plan_name ? $plan_name : __( 'عضویت باشگاه ورزشی نوتان', 'notan-academy' ),
						'wc_order_id' => 0,
						'start_date'  => $start_date,
						'expiry_date' => $expiry_date,
						'status'      => $status,
						'source'      => 'theme_migration',
						'created_at'  => current_time( 'mysql' ),
						'updated_at'  => current_time( 'mysql' ),
					),
					array( '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
				);
			}
			$out['subscription_synced'] = true;
		}

		return $out;
	}

	/**
	 * مهاجرت دسته‌ای تمام کاربران دارای متای عضویت یا برنامه تمرینی از قالب Notan.
	 *
	 * @return array<string, mixed>
	 */
	public static function migrate_athletes_and_subscriptions() {
		$user_ids         = self::collect_candidate_athlete_user_ids();
		$athletes_count   = 0;
		$subs_count       = 0;
		$superseded_total = 0;

		foreach ( $user_ids as $uid ) {
			$res = self::sync_single_athlete_from_user( $uid, true );
			if ( ! empty( $res['athlete_synced'] ) ) {
				$athletes_count++;
			}
			if ( ! empty( $res['subscription_synced'] ) ) {
				$subs_count++;
			}
			if ( ! empty( $res['superseded_count'] ) ) {
				$superseded_total += (int) $res['superseded_count'];
			}
		}

		return array(
			'status'               => 'completed',
			'scanned_users'        => count( $user_ids ),
			'athletes_synced'      => $athletes_count,
			'subscriptions_synced' => $subs_count,
			'superseded_merged'    => $superseded_total,
			'ran_at'               => current_time( 'mysql' ),
		);
	}

	/**
	 * همگام‌سازی یک پست CPT مربی (trainer) با جدول wp_notan_coaches.
	 * اطلاعات CPT قبلی کاملاً حفظ می‌شود و user_id متصل‌شده قبلی نیز در بروزرسانی‌ها بازنویسی نمی‌گردد.
	 *
	 * @param int $post_id شناسه پست trainer.
	 * @return bool
	 */
	public static function sync_single_coach_from_post( $post_id ) {
		global $wpdb;

		$post_id = absint( $post_id );
		$post    = get_post( $post_id );
		if ( ! ( $post instanceof WP_Post ) || 'trainer' !== $post->post_type || 'trash' === $post->post_status ) {
			return false;
		}

		$coaches_table = Notan_Academy_Schema::table( 'coaches' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $coaches_table ) ) !== $coaches_table ) {
			return false;
		}

		$role       = sanitize_text_field( (string) get_post_meta( $post_id, '_notan_trainer_role', true ) );
		$discipline = sanitize_text_field( (string) get_post_meta( $post_id, '_notan_trainer_discipline', true ) );
		$experience = sanitize_text_field( (string) get_post_meta( $post_id, '_notan_trainer_experience', true ) );
		$credential = sanitize_text_field( (string) get_post_meta( $post_id, '_notan_trainer_credential', true ) );
		$bio        = '' !== trim( (string) $post->post_excerpt )
			? (string) $post->post_excerpt
			: wp_strip_all_tags( (string) $post->post_content );

		$discipline_code = 'general';
		$combined        = $discipline . ' ' . $role;
		if ( false !== mb_strpos( $combined, 'دو' ) || false !== stripos( $discipline, 'track' ) || false !== stripos( $discipline, 'athletic' ) ) {
			$discipline_code = 'athletics';
		} elseif ( false !== mb_strpos( $combined, 'بدنساز' ) || false !== stripos( $discipline, 'body' ) || false !== stripos( $discipline, 'strength' ) ) {
			$discipline_code = 'bodybuilding';
		}

		$specialty   = trim( implode( ' — ', array_filter( array( $role, $discipline ) ) ) );
		$is_active   = ( 'publish' === $post->post_status ) ? 1 : 0;
		$existing_id = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$coaches_table} WHERE wp_post_id = %d LIMIT 1", $post_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		if ( $existing_id > 0 ) {
			// توجه: user_id دست‌نخورده باقی می‌ماند تا اتصال حساب کاربری مربی حفظ شود
			$wpdb->update(
				$coaches_table,
				array(
					'full_name'        => sanitize_text_field( (string) $post->post_title ),
					'specialty'        => $specialty,
					'discipline_code'  => $discipline_code,
					'experience_label' => $experience,
					'credential'       => $credential,
					'bio'              => sanitize_textarea_field( $bio ),
					'is_active'        => $is_active,
					'updated_at'       => current_time( 'mysql' ),
				),
				array( 'id' => $existing_id ),
				array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' ),
				array( '%d' )
			);
		} else {
			$wpdb->insert(
				$coaches_table,
				array(
					'user_id'          => 0,
					'wp_post_id'       => $post_id,
					'full_name'        => sanitize_text_field( (string) $post->post_title ),
					'specialty'        => $specialty,
					'discipline_code'  => $discipline_code,
					'experience_label' => $experience,
					'credential'       => $credential,
					'bio'              => sanitize_textarea_field( $bio ),
					'is_active'        => $is_active,
					'created_at'       => current_time( 'mysql' ),
					'updated_at'       => current_time( 'mysql' ),
				),
				array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
			);
		}

		return true;
	}

	/**
	 * مهاجرت دسته‌ای تمام پست‌های trainer CPT به جدول wp_notan_coaches.
	 *
	 * @return array<string, mixed>
	 */
	public static function migrate_trainer_cpts_to_coaches() {
		$trainer_ids = get_posts(
			array(
				'post_type'      => 'trainer',
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		$synced = 0;
		if ( is_array( $trainer_ids ) ) {
			foreach ( $trainer_ids as $tid ) {
				if ( self::sync_single_coach_from_post( (int) $tid ) ) {
					$synced++;
				}
			}
		}

		return array(
			'status'         => 'completed',
			'found_posts'    => is_array( $trainer_ids ) ? count( $trainer_ids ) : 0,
			'coaches_synced' => $synced,
			'ran_at'         => current_time( 'mysql' ),
		);
	}

	/**
	 * تخصیص ایمن نقش‌های notan_athlete و notan_coach به کاربران موجود بدون تغییر یا حذف نقش‌های فعلی.
	 *
	 * @return array<string, mixed>
	 */
	public static function sync_roles() {
		global $wpdb;

		Notan_Academy_Roles::register_roles_and_caps();

		$athletes_table = Notan_Academy_Schema::table( 'athletes' );
		$coaches_table  = Notan_Academy_Schema::table( 'coaches' );

		$athlete_roles_added = 0;
		$coach_roles_added   = 0;

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $athletes_table ) ) === $athletes_table ) {
			$athlete_uids = $wpdb->get_col( "SELECT DISTINCT user_id FROM {$athletes_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( is_array( $athlete_uids ) ) {
				foreach ( $athlete_uids as $uid ) {
					$user = get_userdata( (int) $uid );
					if ( $user instanceof WP_User && ! in_array( Notan_Academy_Roles::ROLE_ATHLETE, (array) $user->roles, true ) ) {
						$user->add_role( Notan_Academy_Roles::ROLE_ATHLETE );
						$athlete_roles_added++;
					}
				}
			}
		}

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $coaches_table ) ) === $coaches_table ) {
			$coach_uids = $wpdb->get_col( "SELECT DISTINCT user_id FROM {$coaches_table} WHERE user_id > 0" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( is_array( $coach_uids ) ) {
				foreach ( $coach_uids as $uid ) {
					$user = get_userdata( (int) $uid );
					if ( $user instanceof WP_User && ! in_array( Notan_Academy_Roles::ROLE_COACH, (array) $user->roles, true ) ) {
						$user->add_role( Notan_Academy_Roles::ROLE_COACH );
						$coach_roles_added++;
					}
				}
			}
		}

		return array(
			'status'              => 'completed',
			'athlete_roles_added' => $athlete_roles_added,
			'coach_roles_added'   => $coach_roles_added,
			'ran_at'              => current_time( 'mysql' ),
		);
	}

	/**
	 * مسیر Import غیرمخرب از Tutor LMS به جداول مستقل classes و class_enrollments.
	 * در حالت $dry_run = true هیچ عملیات نوشتنی در هیچ جدولی انجام نمی‌دهد.
	 *
	 * @param bool $dry_run اگر true باشد فقط پیش‌نمایش و آمار برمی‌گرداند.
	 * @return array<string, mixed>
	 */
	public static function import_from_tutor_lms( $dry_run = false ) {
		global $wpdb;

		$classes_table     = Notan_Academy_Schema::table( 'classes' );
		$enrollments_table = Notan_Academy_Schema::table( 'class_enrollments' );
		$sports_table      = Notan_Academy_Schema::table( 'sports' );

		$report = array(
			'dry_run'              => (bool) $dry_run,
			'courses_found'        => 0,
			'courses_imported'     => 0,
			'courses_updated'      => 0,
			'courses_pending'      => 0,
			'enrollments_found'    => 0,
			'enrollments_imported' => 0,
			'enrollments_pending'  => 0,
			'ran_at'               => current_time( 'mysql' ),
		);

		$course_posts = get_posts(
			array(
				'post_type'      => array( 'courses', 'course' ),
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => -1,
			)
		);

		if ( empty( $course_posts ) || ! is_array( $course_posts ) ) {
			return $report;
		}

		$report['courses_found'] = count( $course_posts );

		foreach ( $course_posts as $course ) {
			if ( ! ( $course instanceof WP_Post ) ) {
				continue;
			}
			$course_id = (int) $course->ID;

			$existing_class_id = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT id FROM {$classes_table} WHERE tutor_course_id = %d LIMIT 1", $course_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);

			if ( 0 === $existing_class_id ) {
				$report['courses_pending']++;
			}

			$tutor_enrollments = get_posts(
				array(
					'post_type'      => 'tutor_enrolled',
					'post_parent'    => $course_id,
					'post_status'    => array( 'completed', 'publish' ),
					'posts_per_page' => -1,
				)
			);
			$enroll_list              = is_array( $tutor_enrollments ) ? $tutor_enrollments : array();
			$report['enrollments_found'] += count( $enroll_list );

			if ( $dry_run ) {
				foreach ( $enroll_list as $enr ) {
					$uid = (int) $enr->post_author;
					if ( $uid <= 0 ) {
						continue;
					}
					if ( 0 === $existing_class_id ) {
						$report['enrollments_pending']++;
					} else {
						$exists_enr = (int) $wpdb->get_var(
							$wpdb->prepare(
								"SELECT id FROM {$enrollments_table} WHERE class_id = %d AND user_id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
								$existing_class_id,
								$uid
							)
						);
						if ( 0 === $exists_enr ) {
							$report['enrollments_pending']++;
						}
					}
				}
				continue;
			}

			$sport_id = self::resolve_or_create_sport_for_tutor_course( $course_id, $sports_table );
			$format   = (string) get_post_meta( $course_id, '_notan_course_format', true );
			$delivery = ( 'in-person' === $format ) ? 'in_person' : 'online';

			$wc_product_id = absint( get_post_meta( $course_id, '_notan_linked_wc_product_id', true ) );
			if ( 0 === $wc_product_id ) {
				$wc_product_id = absint( get_post_meta( $course_id, '_tutor_course_product_id', true ) );
			}

			$duration_label = sanitize_text_field( (string) get_post_meta( $course_id, '_notan_course_duration', true ) );
			if ( '' === $duration_label ) {
				$td = get_post_meta( $course_id, '_course_duration', true );
				if ( is_array( $td ) && ( ! empty( $td['hours'] ) || ! empty( $td['minutes'] ) ) ) {
					$duration_label = trim(
						( ! empty( $td['hours'] ) ? absint( $td['hours'] ) . ' ساعت' : '' ) .
						( ! empty( $td['minutes'] ) ? ' ' . absint( $td['minutes'] ) . ' دقیقه' : '' )
					);
				}
			}

			$level_raw = sanitize_text_field( (string) get_post_meta( $course_id, '_tutor_course_level', true ) );
			$syllabus  = self::extract_tutor_syllabus_array( $course_id );
			$benefits  = self::split_lines_meta( get_post_meta( $course_id, '_tutor_course_benefits', true ) );
			$audience  = self::split_lines_meta( get_post_meta( $course_id, '_tutor_course_target_audience', true ) );
			$slug_base = sanitize_title( '' !== (string) $course->post_name ? (string) $course->post_name : (string) $course->post_title );
			if ( '' === $slug_base ) {
				$slug_base = 'class-' . $course_id;
			}

			$class_data = array(
				'title'           => sanitize_text_field( (string) $course->post_title ),
				'slug'            => $slug_base . '-' . $course_id,
				'sport_id'        => $sport_id,
				'coach_user_id'   => absint( $course->post_author ),
				'delivery_type'   => $delivery,
				'level_label'     => $level_raw,
				'duration_label'  => $duration_label,
				'sessions_count'  => (int) $syllabus['lessons_count'],
				'wc_product_id'   => $wc_product_id,
				'tutor_course_id' => $course_id,
				'description'     => wp_kses_post( (string) $course->post_content ),
				'objectives_json' => (string) wp_json_encode( $benefits, JSON_UNESCAPED_UNICODE ),
				'audience_json'   => (string) wp_json_encode( $audience, JSON_UNESCAPED_UNICODE ),
				'syllabus_json'   => (string) wp_json_encode( $syllabus['topics'], JSON_UNESCAPED_UNICODE ),
				'thumbnail_id'    => absint( get_post_thumbnail_id( $course_id ) ),
				'status'          => sanitize_key( (string) $course->post_status ),
				'updated_at'      => current_time( 'mysql' ),
			);

			if ( $existing_class_id > 0 ) {
				unset( $class_data['slug'] );
				$wpdb->update(
					$classes_table,
					$class_data,
					array( 'id' => $existing_class_id )
				);
				$class_id = $existing_class_id;
				$report['courses_updated']++;
			} else {
				$class_data['created_at'] = current_time( 'mysql' );
				$wpdb->insert( $classes_table, $class_data );
				$class_id = (int) $wpdb->insert_id;
				if ( $class_id > 0 ) {
					$report['courses_imported']++;
				}
			}

			if ( $class_id > 0 ) {
				foreach ( $enroll_list as $enr ) {
					$uid = (int) $enr->post_author;
					if ( $uid <= 0 ) {
						continue;
					}
					$exists_enr = (int) $wpdb->get_var(
						$wpdb->prepare(
							"SELECT id FROM {$enrollments_table} WHERE class_id = %d AND user_id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
							$class_id,
							$uid
						)
					);
					if ( 0 === $exists_enr ) {
						$wpdb->insert(
							$enrollments_table,
							array(
								'class_id'            => $class_id,
								'user_id'             => $uid,
								'tutor_enrollment_id' => (int) $enr->ID,
								'status'              => 'active',
								'sessions_total'      => (int) $syllabus['lessons_count'],
								'sessions_remaining'  => (int) $syllabus['lessons_count'],
								'enrolled_at'         => '' !== (string) $enr->post_date ? (string) $enr->post_date : current_time( 'mysql' ),
							),
							array( '%d', '%d', '%d', '%s', '%d', '%d', '%s' )
						);
						if ( $wpdb->insert_id > 0 ) {
							$report['enrollments_imported']++;
						}
					}
					$user = get_userdata( $uid );
					if ( $user instanceof WP_User && ! in_array( Notan_Academy_Roles::ROLE_ATHLETE, (array) $user->roles, true ) ) {
						$user->add_role( Notan_Academy_Roles::ROLE_ATHLETE );
					}
				}
			}
		}

		if ( ! $dry_run ) {
			$state                      = self::get_state();
			$state['last_tutor_import'] = $report;
			update_option( self::OPTION_STATE, $state );

			$logger = new AuditLogger();
			$logger->log(
				'tutor_lms_import_executed',
				'migration',
				'tutor_lms',
				array(
					'courses_imported'     => (int) $report['courses_imported'],
					'courses_updated'      => (int) $report['courses_updated'],
					'enrollments_imported' => (int) $report['enrollments_imported'],
				),
				null,
				'notice'
			);
		}

		return $report;
	}

	/**
	 * استخراج سرفصل‌ها و درس‌های یک دوره Tutor LMS به‌صورت ساختاریافته.
	 *
	 * @param int $course_id شناسه دوره Tutor.
	 * @return array{topics: array<int, array<string, mixed>>, lessons_count: int}
	 */
	private static function extract_tutor_syllabus_array( $course_id ) {
		$topics_posts = get_posts(
			array(
				'post_type'      => 'topics',
				'post_parent'    => $course_id,
				'posts_per_page' => -1,
				'orderby'        => 'menu_order',
				'order'          => 'ASC',
				'post_status'    => array( 'publish', 'draft' ),
			)
		);

		$topics        = array();
		$lessons_count = 0;

		if ( is_array( $topics_posts ) ) {
			foreach ( $topics_posts as $topic ) {
				if ( ! ( $topic instanceof WP_Post ) ) {
					continue;
				}
				$children = get_posts(
					array(
						'post_type'      => array( 'lesson', 'tutor_quiz', 'tutor_assignments' ),
						'post_parent'    => $topic->ID,
						'posts_per_page' => -1,
						'orderby'        => 'menu_order',
						'order'          => 'ASC',
						'post_status'    => array( 'publish', 'draft' ),
					)
				);

				$items = array();
				if ( is_array( $children ) ) {
					foreach ( $children as $child ) {
						if ( ! ( $child instanceof WP_Post ) ) {
							continue;
						}
						if ( 'lesson' === $child->post_type ) {
							$lessons_count++;
						}
						$items[] = array(
							'tutor_item_id' => (int) $child->ID,
							'type'          => (string) $child->post_type,
							'title'         => sanitize_text_field( (string) $child->post_title ),
							'excerpt'       => wp_strip_all_tags( (string) $child->post_excerpt ),
						);
					}
				}

				$topics[] = array(
					'tutor_topic_id' => (int) $topic->ID,
					'title'          => sanitize_text_field( (string) $topic->post_title ),
					'summary'        => wp_strip_all_tags( (string) $topic->post_content ),
					'items'          => $items,
				);
			}
		}

		return array(
			'topics'        => $topics,
			'lessons_count' => $lessons_count,
		);
	}

	/**
	 * تبدیل متن چندخطی متای Tutor به آرایه تمیز.
	 *
	 * @param mixed $raw مقدار خام.
	 * @return string[]
	 */
	private static function split_lines_meta( $raw ) {
		$lines = is_array( $raw ) ? $raw : preg_split( '/\r\n|\r|\n/', (string) $raw );
		$out   = array();
		if ( is_array( $lines ) ) {
			foreach ( $lines as $line ) {
				$clean = trim( wp_strip_all_tags( (string) $line ) );
				if ( '' !== $clean ) {
					$out[] = $clean;
				}
			}
		}
		return $out;
	}

	/**
	 * یافتن یا ثبت رشته ورزشی متناظر برای دوره Tutor در جدول wp_notan_sports.
	 *
	 * @param int    $course_id    شناسه دوره.
	 * @param string $sports_table نام جدول رشته‌ها.
	 * @return int
	 */
	private static function resolve_or_create_sport_for_tutor_course( $course_id, $sports_table ) {
		global $wpdb;

		$taxonomy = taxonomy_exists( 'course-category' ) ? 'course-category' : ( taxonomy_exists( 'course_category' ) ? 'course_category' : '' );
		if ( '' === $taxonomy ) {
			return 0;
		}

		$terms = get_the_terms( $course_id, $taxonomy );
		if ( is_wp_error( $terms ) || empty( $terms ) || ! is_array( $terms ) ) {
			return 0;
		}

		$term = reset( $terms );
		if ( ! ( $term instanceof WP_Term ) ) {
			return 0;
		}

		$slug = sanitize_title( rawurldecode( (string) $term->slug ) );
		if ( '' === $slug ) {
			$slug = 'sport-' . (int) $term->term_id;
		}

		$existing_id = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$sports_table} WHERE slug = %s LIMIT 1", $slug ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		if ( $existing_id > 0 ) {
			return $existing_id;
		}

		$discipline = 'general';
		$term_name  = (string) $term->name;
		if ( false !== mb_strpos( $term_name, 'بدنساز' ) ) {
			$discipline = 'bodybuilding';
		} elseif ( false !== mb_strpos( $term_name, 'دو' ) ) {
			$discipline = 'athletics';
		}

		$wpdb->insert(
			$sports_table,
			array(
				'name'            => sanitize_text_field( $term_name ),
				'slug'            => $slug,
				'description'     => sanitize_textarea_field( (string) $term->description ),
				'discipline_code' => $discipline,
				'created_at'      => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}
}
