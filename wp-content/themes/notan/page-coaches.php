<?php
/**
 * Template Name: مربیان آکادمی نوتان (Coaches Directory)
 *
 * لایه نمایشی فهرست و پروفایل مربیان رسمی آکادمی از طریق افزونه Notan Academy.
 *
 * @package Notan
 * @since 3.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<section class="py-12 bg-mist-50">
	<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
		<?php
		if ( function_exists( 'notan_academy_is_active' ) && notan_academy_is_active() ) {
			echo do_shortcode( '[notan_coaches]' );
		} else {
			echo '<div class="bg-white border border-mist-200 rounded-xl p-8 text-center text-sm text-ink-700">' . esc_html__( 'افزونه مدیریت آکادمی نوتان فعال نیست.', 'notan' ) . '</div>';
		}
		?>
	</div>
</section>
<?php
get_footer();
