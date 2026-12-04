<?php
/**
 * Notan Theme — Persian Digits & Jalali Date Helpers
 *
 * توابع تبدیل اعداد انگلیسی به ارقام فارسی و تبدیل دقیق تاریخ میلادی به هجری شمسی
 * برای نمایش یکپارچه تاریخ انقضای عضویت، سفارش‌های ووکامرس و گزارش‌های هفتگی.
 *
 * @package Notan
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * تبدیل ارقام لاتین (0-9) به ارقام فارسی (۰-۹).
 *
 * @param string|int|float $input مقدار ورودی.
 * @return string
 */
function notan_persian_digits( $input ) {
	$en = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );
	$fa = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
	return str_replace( $en, $fa, (string) $input );
}

/**
 * تبدیل تاریخ میلادی به هجری شمسی (الگوریتم استاندارد).
 *
 * @param int $gy سال میلادی.
 * @param int $gm ماه میلادی (1-12).
 * @param int $gd روز میلادی (1-31).
 * @return array{0:int,1:int,2:int} آرایه [سال، ماه، روز] شمسی.
 */
function notan_gregorian_to_jalali( $gy, $gm, $gd ) {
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
 * @param string|int $date_input رشته تاریخ یا timestamp.
 * @param bool       $with_time  نمایش ساعت همراه تاریخ.
 * @return string
 */
function notan_format_jalali_date( $date_input, $with_time = false ) {
	if ( empty( $date_input ) ) {
		return '';
	}

	if ( is_numeric( $date_input ) ) {
		$timestamp = (int) $date_input;
	} else {
		$timestamp = strtotime( (string) $date_input );
	}

	if ( ! $timestamp ) {
		return notan_persian_digits( (string) $date_input );
	}

	$gy = (int) wp_date( 'Y', $timestamp );
	$gm = (int) wp_date( 'n', $timestamp );
	$gd = (int) wp_date( 'j', $timestamp );

	list( $jy, $jm, $jd ) = notan_gregorian_to_jalali( $gy, $gm, $gd );

	$formatted = sprintf( '%04d/%02d/%02d', $jy, $jm, $jd );
	if ( $with_time ) {
		$formatted .= ' - ' . wp_date( 'H:i', $timestamp );
	}

	return notan_persian_digits( $formatted );
}
