<?php
/**
 * Notan Academy — Input Validation & Sanitization Utilities
 *
 * Centralized validation helpers for Iranian phone numbers, Jalali/Gregorian dates,
 * HH:MM time slots, enums, numeric bounds, Persian strings, and password policy.
 *
 * @package NotanAcademy\Security
 * @since   1.1.0
 */

namespace NotanAcademy\Security;

use Notan_Academy_SMS_Manager;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class InputValidator {

	/**
	 * Normalize an Iranian mobile number into `09xxxxxxxxx` or empty string.
	 *
	 * @param string $raw Raw input phone.
	 * @return string
	 */
	public static function normalize_iran_phone( $raw ) {
		if ( class_exists( 'Notan_Academy_SMS_Manager' ) ) {
			return Notan_Academy_SMS_Manager::normalize_iran_phone( (string) $raw );
		}

		$fa_en = array(
			'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
			'۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
			'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
			'٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
		);

		$clean = strtr( trim( (string) $raw ), $fa_en );
		$clean = (string) preg_replace( '/[^\d]/', '', $clean );
		if ( '' === $clean ) {
			return '';
		}

		if ( 0 === strpos( $clean, '0098' ) ) {
			$clean = '0' . substr( $clean, 4 );
		} elseif ( 0 === strpos( $clean, '98' ) && 12 === strlen( $clean ) ) {
			$clean = '0' . substr( $clean, 2 );
		} elseif ( 0 === strpos( $clean, '9' ) && 10 === strlen( $clean ) ) {
			$clean = '0' . $clean;
		}

		return preg_match( '/^09\d{9}$/', $clean ) ? $clean : '';
	}

	/**
	 * Validate Iranian mobile number strictly, returning normalized string or WP_Error.
	 *
	 * @param string $raw Raw phone number.
	 * @return string|WP_Error
	 */
	public static function validate_iran_phone( $raw ) {
		$normalized = self::normalize_iran_phone( $raw );
		if ( '' === $normalized ) {
			return new WP_Error(
				'invalid_iran_mobile',
				__( 'شماره موبایل معتبر نیست. فرمت صحیح: 09xxxxxxxxx', 'notan-academy' )
			);
		}
		return $normalized;
	}

	/**
	 * Validate a 24-hour `HH:MM` time string.
	 *
	 * @param string $raw Time string.
	 * @return string|WP_Error
	 */
	public static function validate_hhmm( $raw ) {
		$clean = trim( (string) $raw );
		if ( ! preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $clean ) ) {
			return new WP_Error(
				'invalid_hhmm_time',
				__( 'ساعت واردشده معتبر نیست. قالب مجاز: HH:MM', 'notan-academy' )
			);
		}
		return $clean;
	}

	/**
	 * Validate Gregorian date strictly (`YYYY-MM-DD`).
	 *
	 * @param string $raw Date string.
	 * @return string|WP_Error
	 */
	public static function validate_gregorian_date( $raw ) {
		$clean = trim( (string) $raw );
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $clean, $m ) ) {
			return new WP_Error( 'invalid_date_format', __( 'فرمت تاریخ باید YYYY-MM-DD باشد.', 'notan-academy' ) );
		}
		if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return new WP_Error( 'invalid_calendar_date', __( 'تاریخ میلادی واردشده معتبر نیست.', 'notan-academy' ) );
		}
		return $clean;
	}

	/**
	 * Validate value against a strict enum list.
	 *
	 * @param mixed    $value   Input value.
	 * @param string[] $allowed Allowed enum values.
	 * @param string   $default Optional fallback value if empty; pass '' to reject.
	 * @return string|WP_Error
	 */
	public static function validate_enum( $value, array $allowed, $default = '' ) {
		$clean = sanitize_key( (string) $value );
		if ( in_array( $clean, $allowed, true ) ) {
			return $clean;
		}
		if ( '' !== $default && in_array( $default, $allowed, true ) ) {
			return $default;
		}
		return new WP_Error( 'invalid_enum_value', __( 'مقدار انتخاب‌شده در فهرست مقادیر مجاز نیست.', 'notan-academy' ) );
	}

	/**
	 * Validate integer within inclusive bounds.
	 *
	 * @param mixed $value Input value.
	 * @param int   $min   Minimum bound.
	 * @param int   $max   Maximum bound.
	 * @return int|WP_Error
	 */
	public static function validate_int_range( $value, $min, $max ) {
		if ( ! is_numeric( $value ) ) {
			return new WP_Error( 'not_numeric', __( 'مقدار واردشده باید عدد باشد.', 'notan-academy' ) );
		}
		$int = (int) $value;
		if ( $int < $min || $int > $max ) {
			return new WP_Error(
				'out_of_range',
				sprintf( __( 'مقدار باید بین %1$d تا %2$d باشد.', 'notan-academy' ), (int) $min, (int) $max )
			);
		}
		return $int;
	}

	/**
	 * Sanitize Persian/multilingual plain text with optional max length.
	 *
	 * @param mixed $raw        Input value.
	 * @param int   $max_length Maximum UTF-8 character count (0 = unlimited).
	 * @return string
	 */
	public static function sanitize_text( $raw, $max_length = 0 ) {
		$text = sanitize_text_field( (string) $raw );
		if ( $max_length > 0 && function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, $max_length, 'UTF-8' );
		}
		return $max_length > 0 ? substr( $text, 0, $max_length ) : $text;
	}

	/**
	 * Sanitize multi-line plain textarea input.
	 *
	 * @param mixed $raw        Input value.
	 * @param int   $max_length Maximum UTF-8 character count (0 = unlimited).
	 * @return string
	 */
	public static function sanitize_textarea( $raw, $max_length = 0 ) {
		$text = sanitize_textarea_field( (string) $raw );
		if ( $max_length > 0 && function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, $max_length, 'UTF-8' );
		}
		return $max_length > 0 ? substr( $text, 0, $max_length ) : $text;
	}

	/**
	 * Validate minimum password policy (min 8 chars, contains letter + digit).
	 *
	 * @param string $password Raw password.
	 * @return true|WP_Error
	 */
	public static function validate_password_strength( $password ) {
		$password = (string) $password;
		if ( strlen( $password ) < 8 ) {
			return new WP_Error( 'weak_password', __( 'رمز عبور باید حداقل ۸ کاراکتر باشد.', 'notan-academy' ), array( 'reason' => 'length' ) );
		}
		if ( ! preg_match( '/[A-Za-z]/', $password ) || ! preg_match( '/\d/', $password ) ) {
			return new WP_Error( 'weak_password', __( 'رمز عبور باید شامل حداقل یک حرف انگلیسی و یک عدد باشد.', 'notan-academy' ), array( 'reason' => 'complexity' ) );
		}
		return true;
	}
}
