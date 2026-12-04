<?php
/**
 * Notan Academy — Jalali Calendar & Persian Digits Helper
 *
 * ابزار مستقل تبدیل تاریخ میلادی به هجری شمسی و تبدیل ارقام لاتین به فارسی
 * بدون وابستگی به قالب فعال.
 *
 * @package NotanAcademy
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Notan_Academy_Jalali {

	/**
	 * تبدیل ارقام لاتین (0-9) به ارقام فارسی (۰-۹).
	 *
	 * @param string|int|float $input مقدار ورودی.
	 * @return string
	 */
	public static function to_persian_digits( $input ) {
		$en = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );
		$fa = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
		return str_replace( $en, $fa, (string) $input );
	}

	/**
	 * تبدیل تاریخ میلادی به هجری شمسی.
	 *
	 * @param int $gy سال میلادی.
	 * @param int $gm ماه میلادی (1-12).
	 * @param int $gd روز میلادی (1-31).
	 * @return array{0:int,1:int,2:int}
	 */
	public static function gregorian_to_jalali( $gy, $gm, $gd ) {
		$g_d_m = array( 0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334 );
		$gy2   = ( $gm > 2 ) ? ( $gy + 1 ) : $gy;
		$days  = 355666 + ( 365 * $gy ) + ( (int) ( ( $gy2 + 3 ) / 4 ) ) - ( (int) ( ( $gy2 + 99 ) / 100 ) ) + ( (int) ( ( $gy2 + 399 ) / 400 ) ) + $gd + $g_d_m[ $gm - 1 ];
		$jy    = -1595 + ( 33 * ( (int) ( $days / 12053 ) ) );
		$days %= 12053;
		$jy   += 4 * ( (int) ( $days / 1461 ) );
		$days %= 1461;

		if ( $days > 365 ) {
			$jy  += (int) ( ( $days - 1 ) / 365 );
			$days = ( $days - 1 ) % 365;
		}

		if ( $days < 186 ) {
			$jm = 1 + (int) ( $days / 31 );
			$jd = 1 + ( $days % 31 );
		} else {
			$jm = 7 + (int) ( ( $days - 186 ) / 30 );
			$jd = 1 + ( ( $days - 186 ) % 30 );
		}

		return array( $jy, $jm, $jd );
	}

	/**
	 * قالب‌بندی تاریخ میلادی یا timestamp به تاریخ شمسی با ارقام فارسی.
	 *
	 * @param string|int $date_input تاریخ ورودی.
	 * @param bool       $with_time  نمایش ساعت.
	 * @return string
	 */
	public static function format_date( $date_input, $with_time = false ) {
		if ( empty( $date_input ) ) {
			return '—';
		}

		$timestamp = is_numeric( $date_input ) ? (int) $date_input : strtotime( (string) $date_input );
		if ( ! $timestamp ) {
			return self::to_persian_digits( (string) $date_input );
		}

		$gy = (int) wp_date( 'Y', $timestamp );
		$gm = (int) wp_date( 'n', $timestamp );
		$gd = (int) wp_date( 'j', $timestamp );

		list( $jy, $jm, $jd ) = self::gregorian_to_jalali( $gy, $gm, $gd );

		$formatted = sprintf( '%04d/%02d/%02d', $jy, $jm, $jd );
		if ( $with_time ) {
			$formatted .= ' - ' . wp_date( 'H:i', $timestamp );
		}

		return self::to_persian_digits( $formatted );
	}

	/**
	 * Convert system enum statuses into Persian UI labels.
	 *
	 * @param string $status Raw status slug.
	 * @return string
	 */
	public static function status_label( $status ) {
		$key = sanitize_key( (string) $status );
		$map = array(
			'active'         => __( 'فعال', 'notan-academy' ),
			'inactive'       => __( 'غیرفعال', 'notan-academy' ),
			'paused'         => __( 'متوقف‌شده', 'notan-academy' ),
			'suspended'      => __( 'تعلیق‌شده', 'notan-academy' ),
			'expired'        => __( 'منقضی‌شده', 'notan-academy' ),
			'grace'          => __( 'مهلت تمدید', 'notan-academy' ),
			'cancelled'      => __( 'لغوشده', 'notan-academy' ),
			'waitlisted'     => __( 'لیست انتظار', 'notan-academy' ),
			'completed'      => __( 'تکمیل‌شده', 'notan-academy' ),
			'upcoming'       => __( 'در انتظار', 'notan-academy' ),
			'in_progress'    => __( 'در حال انجام', 'notan-academy' ),
			'present'        => __( 'حاضر', 'notan-academy' ),
			'late'           => __( 'تاخیر', 'notan-academy' ),
			'absent'         => __( 'غایب', 'notan-academy' ),
			'excused'        => __( 'غیبت موجه', 'notan-academy' ),
			'paid'           => __( 'موفق', 'notan-academy' ),
			'pending'        => __( 'در انتظار', 'notan-academy' ),
			'failed'         => __( 'ناموفق', 'notan-academy' ),
			'refunded'       => __( 'مستردشده', 'notan-academy' ),
			'reviewed'       => __( 'بررسی‌شده', 'notan-academy' ),
			'needs_followup' => __( 'نیازمند پیگیری مربی', 'notan-academy' ),
			'published'      => __( 'منتشرشده', 'notan-academy' ),
			'draft'          => __( 'پیش‌نویس', 'notan-academy' ),
			'archived'       => __( 'بایگانی‌شده', 'notan-academy' ),
		);
		return isset( $map[ $key ] ) ? $map[ $key ] : (string) $status;
	}

	/**
	 * Convert training/delivery enum keys into Persian UI labels.
	 *
	 * @param string $type Raw delivery/training type.
	 * @return string
	 */
	public static function delivery_label( $type ) {
		$key = sanitize_key( (string) $type );
		$map = array(
			'online'     => __( 'آنلاین', 'notan-academy' ),
			'in-person'  => __( 'حضوری', 'notan-academy' ),
			'in_person'  => __( 'حضوری', 'notan-academy' ),
			'hybrid'     => __( 'ترکیبی', 'notan-academy' ),
			'self_paced' => __( 'ویدیویی / خودآموز', 'notan-academy' ),
			'video'      => __( 'ویدئویی', 'notan-academy' ),
			'document'   => __( 'جزوه و فایل', 'notan-academy' ),
		);
		return isset( $map[ $key ] ) ? $map[ $key ] : (string) $type;
	}

	/**
	 * Format currency amount in Toman with Persian numerals.
	 *
	 * @param int|float $amount Amount in Toman.
	 * @return string
	 */
	public static function format_toman( $amount ) {
		return self::to_persian_digits( number_format( (int) $amount ) ) . ' ' . __( 'تومان', 'notan-academy' );
	}
}
