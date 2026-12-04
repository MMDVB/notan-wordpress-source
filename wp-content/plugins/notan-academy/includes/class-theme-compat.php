<?php
/**
 * Notan Academy — Theme Compatibility Bridge
 *
 * لایه سازگاری موقت با قالب فعلی Notan و افزونه Tutor LMS در طول دوره گذار:
 * - بدون حذف یا تغییر مخرب در قالب فعال Notan (صفحه /dashboard/ و /courses/ کاملاً حفظ می‌شوند)
 * - همگام‌سازی لحظه‌ای تغییرات عضویت کاربر (user_meta) با جداول athletes و subscriptions
 * - جلوگیری از ایجاد دو اشتراک همزمان (theme_migration و woocommerce_order) برای یک سفارش یا عضویت
 * - همگام‌سازی لحظه‌ای ثبت یا ویرایش CPT مربیان (trainer) با جدول coaches با حفظ کامل user_id و سوابق CPT
 *
 * @package NotanAcademy
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Notan_Academy_Theme_Compat {

	/**
	 * کلیدهای متادیتای عضویت قالب Notan که باید با دیتابیس افزونه همگام شوند.
	 */
	const WATCHED_USER_META_KEYS = array(
		'_notan_member_code',
		'_notan_membership_plan',
		'_notan_membership_status',
		'_notan_membership_expiry',
		'billing_phone',
	);

	/**
	 * نمونه مدیر پیامک.
	 *
	 * @var Notan_Academy_SMS_Manager|null
	 */
	private $sms_manager;

	/**
	 * جلوگیری از همگام‌سازی بازگشتی هنگام بروزرسانی متای سازگاری توسط خود سرویس‌های افزونه.
	 *
	 * @var bool
	 */
	private static $suppress_sync = false;

	/**
	 * @param bool $suppress آیا همگام‌سازی موقتاً متوقف شود؟
	 */
	public static function set_suppress_sync( $suppress ) {
		self::$suppress_sync = (bool) $suppress;
	}

	/**
	 * سازنده.
	 *
	 * @param Notan_Academy_SMS_Manager|null $sms_manager نمونه مدیر پیامک.
	 */
	public function __construct( $sms_manager = null ) {
		$this->sms_manager = $sms_manager;
	}

	/**
	 * ثبت هوک‌های همگام‌سازی غیرمخرب با قالب و ووکامرس.
	 */
	public function init() {
		add_action( 'updated_user_meta', array( $this, 'on_user_meta_changed' ), 20, 4 );
		add_action( 'added_user_meta', array( $this, 'on_user_meta_changed' ), 20, 4 );
		add_action( 'save_post_trainer', array( $this, 'on_trainer_post_saved' ), 20, 3 );
		add_action( 'woocommerce_order_status_completed', array( $this, 'on_wc_order_completed' ), 20, 1 );
	}

	/**
	 * بررسی اینکه قالب فعال سایت همان قالب Notan است یا خیر.
	 *
	 * @return bool
	 */
	public static function is_notan_theme_active() {
		$theme = wp_get_theme();
		return $theme && 'notan' === $theme->get_template();
	}

	/**
	 * بررسی اینکه Tutor LMS هنوز فعال است یا خیر.
	 *
	 * @return bool
	 */
	public static function is_tutor_lms_active() {
		return function_exists( 'tutor_utils' );
	}

	/**
	 * دریافت گزارش وضعیت محیط سازگاری برای صفحه سیستم افزونه.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_environment_status() {
		$theme = wp_get_theme();
		return array(
			'notan_theme_active' => self::is_notan_theme_active(),
			'active_theme_name'  => $theme ? (string) $theme->get( 'Name' ) : '—',
			'tutor_lms_active'   => self::is_tutor_lms_active(),
			'woocommerce_active' => class_exists( 'WooCommerce' ),
			'theme_db_version'   => get_option( 'notan_db_version', '—' ),
			'plugin_db_version'  => get_option( 'notan_academy_db_version', '—' ),
		);
	}

	/**
	 * همگام‌سازی متای عضویت کاربر از قالب با جداول مستقل افزونه هنگام تغییر.
	 * اگر این تغییر در میانه تکمیل سفارش ووکامرس رخ دهد، ساخت رکورد theme_migration متوقف می‌شود
	 * تا متد on_wc_order_completed رکورد معتبر و یکتای woocommerce_order را ثبت و یکپارچه کند.
	 *
	 * @param int    $meta_id    شناسه متا.
	 * @param int    $user_id    شناسه کاربر.
	 * @param string $meta_key   نام کلید.
	 * @param mixed  $meta_value مقدار جدید.
	 */
	public function on_user_meta_changed( $meta_id, $user_id, $meta_key, $meta_value ) {
		if ( self::$suppress_sync || ! in_array( $meta_key, self::WATCHED_USER_META_KEYS, true ) ) {
			return;
		}

		$is_during_wc_order = function_exists( 'doing_action' ) && doing_action( 'woocommerce_order_status_completed' );
		Notan_Academy_Migrator::sync_single_athlete_from_user( absint( $user_id ), ! $is_during_wc_order );
	}

	/**
	 * همگام‌سازی CPT مربی (trainer) با جدول wp_notan_coaches هنگام ذخیره در پیشخوان.
	 *
	 * @param int     $post_id شناسه پست مربی.
	 * @param WP_Post $post    آبجکت پست.
	 * @param bool    $update  بروزرسانی است یا ایجاد.
	 */
	public function on_trainer_post_saved( $post_id, $post, $update ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		Notan_Academy_Migrator::sync_single_coach_from_post( absint( $post_id ) );
	}

	/**
	 * ثبت یکتای سفارش تکمیل‌شده ووکامرس در جدول اشتراک‌ها و یکپارچه‌سازی با سوابق قدیمی.
	 * هرگز اطلاعات سفارش‌های ووکامرس یا مبالغ را تغییر نمی‌دهد و از ثبت دو اشتراک فعال جلوگیری می‌کند.
	 *
	 * @param int $order_id شناسه سفارش ووکامرس.
	 */
	public function on_wc_order_completed( $order_id ) {
		global $wpdb;

		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$order = wc_get_order( absint( $order_id ) );
		if ( ! $order ) {
			return;
		}

		$user_id = (int) $order->get_customer_id();
		if ( $user_id <= 0 ) {
			return;
		}

		// همگام‌سازی پروفایل ورزشکار و افزودن نقش بدون حذف نقش‌های قبلی
		Notan_Academy_Migrator::sync_single_athlete_from_user( $user_id, false );
		$user = get_userdata( $user_id );
		if ( $user instanceof WP_User && ! in_array( Notan_Academy_Roles::ROLE_ATHLETE, (array) $user->roles, true ) ) {
			$user->add_role( Notan_Academy_Roles::ROLE_ATHLETE );
		}

		// اگر سرویس یکپارچه‌سازی ووکامرس فاز ۴ قبلاً این سفارش را همگام‌سازی کرده باشد، از ثبت مجدد اشتراک جلوگیری کن
		if ( 'yes' === $order->get_meta( '_notan_academy_processed' ) ) {
			return;
		}

		// ثبت یکتای اشتراک ووکامرس بر اساس wc_order_id و یکپارچه‌سازی رکوردهای theme_migration
		$membership_product_id = absint( get_option( 'notan_membership_product_id', 0 ) );
		if ( $membership_product_id > 0 ) {
			$subs_table = Notan_Academy_Schema::table( 'subscriptions' );
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $subs_table ) ) === $subs_table ) {
				$already = (int) $wpdb->get_var(
					$wpdb->prepare( "SELECT id FROM {$subs_table} WHERE wc_order_id = %d LIMIT 1", (int) $order->get_id() ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				);
				if ( 0 === $already ) {
					foreach ( $order->get_items() as $item ) {
						if ( (int) $item->get_product_id() === $membership_product_id ) {
							$expiry      = (string) get_user_meta( $user_id, '_notan_membership_expiry', true );
							$expiry_date = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $expiry ) ? $expiry : null;

							$wpdb->insert(
								$subs_table,
								array(
									'user_id'       => $user_id,
									'plan_id'       => 0,
									'plan_title'    => sanitize_text_field( (string) $item->get_name() ),
									'wc_order_id'   => (int) $order->get_id(),
									'wc_product_id' => $membership_product_id,
									'start_date'    => wp_date( 'Y-m-d' ),
									'expiry_date'   => $expiry_date,
									'status'        => 'active',
									'source'        => 'woocommerce_order',
									'created_at'    => current_time( 'mysql' ),
									'updated_at'    => current_time( 'mysql' ),
								),
								array( '%d', '%d', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
							);

							// ادغام و تبدیل رکوردهای قدیمی theme_migration این کاربر به superseded (حفظ تاریخچه بدون محاسبه مضاعف)
							Notan_Academy_Migrator::consolidate_user_subscriptions( $user_id );
							break;
						}
					}
				}
			}
		}

		// ثبت یکتای رویداد پیامک تایید پرداخت
		if ( $this->sms_manager && 'yes' !== $order->get_meta( '_notan_academy_payment_sms_logged' ) ) {
			$phone = Notan_Academy_SMS_Manager::normalize_iran_phone( (string) $order->get_billing_phone() );
			$this->sms_manager->send_event(
				Notan_Academy_SMS_Manager::EVENT_REGISTRATION_PAYMENT,
				$user_id,
				$phone,
				array(
					'name'     => ( $user instanceof WP_User ) ? (string) $user->display_name : (string) $order->get_formatted_billing_full_name(),
					'order_id' => (string) $order->get_order_number(),
				)
			);
			$order->update_meta_data( '_notan_academy_payment_sms_logged', 'yes' );
			$order->save();
		}
	}
}
