<?php
/**
 * Notan Academy — Null / Log-Only SMS Provider
 *
 * درایور پیش‌فرض و امن زمانی که هنوز پنل پیامک خارجی انتخاب نشده است.
 * تمام رویدادها بدون خطا در جدول wp_notan_sms_logs ثبت می‌شوند تا جریان تست و ممیزی کامل باشد.
 *
 * @package NotanAcademy
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Notan_Academy_SMS_Null_Log_Provider implements Notan_Academy_SMS_Provider_Interface {

	/**
	 * {@inheritdoc}
	 */
	public function get_key() {
		return 'null_log';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_label() {
		return __( 'درایور داخلی ثبت لاگ (بدون ارسال خارجی تا زمان انتخاب پنل پیامک)', 'notan-academy' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_configured() {
		return true;
	}

	/**
	 * {@inheritdoc}
	 */
	public function send_pattern( $phone, $template_code, $tokens = array() ) {
		return array(
			'success'      => true,
			'status'       => 'logged_only',
			'code'         => 'NULL_LOG_PATTERN',
			'message'      => __( 'پیامک پترن با موفقیت در لاگ سیستم ثبت شد (درایور آزمایشی بدون سرویس‌دهنده خارجی).', 'notan-academy' ),
			'raw_response' => wp_json_encode(
				array(
					'driver'        => $this->get_key(),
					'phone'         => $phone,
					'template_code' => $template_code,
					'tokens'        => $tokens,
				),
				JSON_UNESCAPED_UNICODE
			),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function send_text( $phone, $message ) {
		return array(
			'success'      => true,
			'status'       => 'logged_only',
			'code'         => 'NULL_LOG_TEXT',
			'message'      => __( 'پیامک متنی با موفقیت در لاگ سیستم ثبت شد (درایور آزمایشی بدون سرویس‌دهنده خارجی).', 'notan-academy' ),
			'raw_response' => wp_json_encode(
				array(
					'driver'  => $this->get_key(),
					'phone'   => $phone,
					'message' => $message,
				),
				JSON_UNESCAPED_UNICODE
			),
		);
	}
}
