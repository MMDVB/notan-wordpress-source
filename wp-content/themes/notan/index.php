<?php
/**
 * Notan Theme Main Index & Blog Home Template (index.php)
 *
 * رندر صفحه اصلی مجله (Blog) و نتایج جستجو با ساختار واحد مجله نوتان.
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
