<?php
/**
 * Notan Academy — SMS Provider Interface
 *
 * قرارداد استاندارد برای تمام ارائه‌دهندگان سرویس پیامک (کاوه‌نگار، ملی‌پیامک، فراز اس‌ام‌اس، و درایور ثبت لاگ).
 *
 * @package NotanAcademy
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface Notan_Academy_SMS_Provider_Interface {

	/**
	 * شناسه یکتای ارائه‌دهنده (مانند null_log، kavenegar، melipayamak).
	 *
	 * @return string
	 */
	public function get_key();

	/**
	 * نام قابل نمایش ارائه‌دهنده در پنل مدیریت.
	 *
	 * @return string
	 */
	public function get_label();

	/**
	 * آیا تنظیمات اتصال ارائه‌دهنده (مانند API Key / خط ارسال) تکمیل شده است؟
	 *
	 * @return bool
	 */
	public function is_configured();

	/**
	 * ارسال پیامک از طریق پترن / الگوی تاییدشده.
	 *
	 * @param string               $phone         شماره موبایل نرمال‌سازی‌شده (09xxxxxxxxx).
	 * @param string               $template_code شناسه پترن یا قالب در سرویس‌دهنده.
	 * @param array<string, mixed> $tokens        پارامترهای جایگزین در پترن.
	 * @return array{success: bool, status: string, code: string, message: string, raw_response?: mixed}
	 */
	public function send_pattern( $phone, $template_code, $tokens = array() );

	/**
	 * ارسال پیامک متنی ساده (در صورت پشتیبانی سرویس‌دهنده یا نبود پترن).
	 *
	 * @param string $phone   شماره موبایل نرمال‌سازی‌شده.
	 * @param string $message متن کامل پیامک.
	 * @return array{success: bool, status: string, code: string, message: string, raw_response?: mixed}
	 */
	public function send_text( $phone, $message );
}
