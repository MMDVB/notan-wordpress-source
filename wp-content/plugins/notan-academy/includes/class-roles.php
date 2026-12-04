<?php
/**
 * Notan Academy — Roles & Capabilities Manager
 *
 * تعریف نقش‌های مجزا و ایزوله برای ورزشکار و مربی:
 * - ورزشکار (notan_athlete): دسترسی به پنل ورزشکار، ثبت تکمیل تمرین و گزارش هفتگی
 * - مربی (notan_coach): دسترسی به پنل مربی، مدیریت شاگردان خود، برنامه‌ها، حضوروغیاب و پاسخ به گزارش‌ها
 *   (بدون دسترسی به سفارش‌ها، امور مالی، تنظیمات سایت یا اطلاعات خصوصی غیرمرتبط)
 * - مدیر کل (administrator): دسترسی کامل مدیریتی به تمام قابلیت‌های آکادمی
 *
 * @package NotanAcademy
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use NotanAcademy\Security\RoleManager;

class Notan_Academy_Roles {

	const ROLE_ADMINISTRATOR     = RoleManager::ROLE_ADMINISTRATOR;
	const ROLE_ACADEMY_MANAGER   = RoleManager::ROLE_ACADEMY_MANAGER;
	const ROLE_COACH             = RoleManager::ROLE_COACH;
	const ROLE_ATHLETE           = RoleManager::ROLE_ATHLETE;
	const ROLE_RECEPTION         = RoleManager::ROLE_RECEPTION;
	const ROLE_FINANCIAL_MANAGER = RoleManager::ROLE_FINANCIAL_MANAGER;
	const ROLE_CONTENT_MANAGER   = RoleManager::ROLE_CONTENT_MANAGER;

	/**
	 * قابلیت‌های اختصاصی ورزشکار.
	 *
	 * @return array<string, bool>
	 */
	public static function get_athlete_capabilities() {
		return RoleManager::get_athlete_capabilities();
	}

	/**
	 * قابلیت‌های اختصاصی مربی (کاملاً جدا از دسترسی‌های مالی و مدیریتی کل سایت).
	 *
	 * @return array<string, bool>
	 */
	public static function get_coach_capabilities() {
		return RoleManager::get_coach_capabilities();
	}

	/**
	 * قابلیت‌های مدیریتی مدیر کل.
	 *
	 * @return array<string, bool>
	 */
	public static function get_admin_capabilities() {
		return RoleManager::get_admin_capabilities();
	}

	/**
	 * ایجاد یا همگام‌سازی سیستم ۷ نقشی و قابلیت‌ها در وردپرس (Idempotent).
	 * هرگز نقش‌های قبلی هیچ کاربری را تغییر نمی‌دهد یا جایگزین نمی‌کند.
	 */
	public static function register_roles_and_caps() {
		RoleManager::register_roles_and_caps();
	}

	/**
	 * بررسی اینکه کاربر فعلی یا مشخص مربی است.
	 *
	 * @param int $user_id شناسه کاربر.
	 * @return bool
	 */
	public static function is_coach( $user_id = 0 ) {
		$user_id = $user_id ? absint( $user_id ) : get_current_user_id();
		if ( ! $user_id ) {
			return false;
		}
		return user_can( $user_id, 'notan_view_coach_panel' );
	}

	/**
	 * بررسی اینکه کاربر مجاز به مشاهده پنل ورزشکار است (ورزشکار، مشترک عادی در دوره گذار، یا مدیر).
	 *
	 * @param int $user_id شناسه کاربر.
	 * @return bool
	 */
	public static function can_access_athlete_panel( $user_id = 0 ) {
		$user_id = $user_id ? absint( $user_id ) : get_current_user_id();
		if ( ! $user_id ) {
			return false;
		}
		return user_can( $user_id, 'notan_view_athlete_panel' ) || user_can( $user_id, 'subscriber' ) || user_can( $user_id, 'customer' ) || user_can( $user_id, 'manage_options' );
	}
}
