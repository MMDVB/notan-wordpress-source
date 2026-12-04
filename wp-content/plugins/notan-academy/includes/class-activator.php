<?php
/**
 * Notan Academy — Activation & Deactivation Handler
 *
 * مدیریت نصب، فعال‌سازی و غیرفعال‌سازی افزونه:
 * - هنگام Activation هیچ تغییر ساختار دیتابیس (DDL / dbDelta) به‌صورت خودکار اجرا نمی‌شود
 * - نقش‌های ایزوله، Cron روزانه اشتراک‌ها و یادآورهای جمعه مطابق timezone وردپرس تنظیم می‌شوند
 * - مهاجرت داده‌های موجود و اسکیما فقط با تأیید صریح مدیر کل در پیشخوان اجرا می‌شود
 * - عدم حذف دیتابیس و نقش‌ها هنگام غیرفعال‌سازی (حفظ کامل داده‌ها)
 *
 * @package NotanAcademy
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Notan_Academy_Activator {

	/**
	 * رویداد فعال‌سازی افزونه.
	 * صرفاً نقش‌ها، Cron و نسخه افزونه را تنظیم می‌کند و هیچ DDL خودکاری اجرا نمی‌کند.
	 */
	public static function activate() {
		// ۱. ثبت غیرمخرب نسخه پایه دیتابیس در صورت نبودن گزینه (بدون اجرای dbDelta یا DDL خودکار)
		if ( false === get_option( 'notan_academy_db_version', false ) ) {
			add_option( 'notan_academy_db_version', NOTAN_ACADEMY_DB_VERSION, '', false );
		}

		// ۲. تعریف نقش‌ها و قابلیت‌های ایزوله ورزشکار و مربی (فقط add_role / add_cap بدون حذف نقش‌های فعلی)
		Notan_Academy_Roles::register_roles_and_caps();
		update_option( 'notan_academy_roles_version', NOTAN_ACADEMY_VERSION );

		// ۳. زمان‌بندی Cron روزانه اشتراک‌ها، صف اعلان‌ها و یادآوری هفتگی جمعه مطابق timezone وردپرس
		if ( ! wp_next_scheduled( 'notan_academy_daily_subscription_check' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'notan_academy_daily_subscription_check' );
		}

		if ( ! wp_next_scheduled( 'notan_academy_process_notification_queue' ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS * 10, 'hourly', 'notan_academy_process_notification_queue' );
		}

		Notan_Academy_SMS_Manager::reschedule_friday_cron();

		// ۴. ثبت نسخه فعال‌سازی و بازسازی قوانین بازنویسی مسیرها
		update_option( 'notan_academy_version', NOTAN_ACADEMY_VERSION );
		flush_rewrite_rules();
	}

	/**
	 * رویداد غیرفعال‌سازی افزونه (حفظ کامل دیتابیس، تنظیمات و نقش‌ها).
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'notan_academy_daily_subscription_check' );
		wp_clear_scheduled_hook( 'notan_academy_weekly_friday_reminder' );
		wp_clear_scheduled_hook( 'notan_academy_weekly_friday_followup' );
		wp_clear_scheduled_hook( 'notan_academy_process_notification_queue' );
		flush_rewrite_rules();
	}
}
