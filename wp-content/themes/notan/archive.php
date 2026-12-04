<?php
/**
 * Notan Theme General Archive Template (archive.php)
 *
 * رندر آرشیو دسته‌بندی، برچسب، تاریخ و مجله با ساختار واحد مجله نوتان.
 *
 * @package Notan
 * @since 3.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
get_template_part( 'template-parts/magazine-archive' );
get_footer();
