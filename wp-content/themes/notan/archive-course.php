<?php
/**
 * Notan Theme Course / Classes Archive Template (archive-course.php)
 *
 * لایه نمایشی فهرست دوره‌های آموزشی بومی، کلاس‌های حضوری/آنلاین و طرح‌های عضویت آکادمی نوتان (v3.0.0):
 * - در زمان فعال بودن افزونه Notan Academy، کاتالوگ دوره‌های بومی [notan_courses]،
 *   کلاس‌ها [notan_classes] و پلن‌های اشتراک [notan_plans] رندر می‌شوند.
 * - کاملاً مستقل از Tutor LMS (بدون هیچ‌گونه فراخوانی یا وابستگی به LMS خارجی).
 *
 * @package Notan
 * @since 3.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

if ( function_exists( 'notan_academy_is_active' ) && notan_academy_is_active() ) {
	$courses_count = function_exists( 'notan_academy_get_courses' ) ? count( notan_academy_get_courses() ) : 0;
	$classes_count = function_exists( 'notan_academy_get_classes' ) ? count( notan_academy_get_classes() ) : 0;
	?>
	<div class="notan-course-archive">
		<section class="hero-surface text-mist-50 border-b border-ink-700">
			<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
				<p class="text-xs sm:text-sm font-medium text-brand-300 mb-2">
					<?php esc_html_e( 'دوره‌های آموزشی بومی و کلاس‌های ساختاریافته نوتان', 'notan' ); ?>
				</p>
				<div class="flex flex-col md:flex-row md:items-end justify-between gap-6">
					<div>
						<h1 class="text-2xl sm:text-3xl font-extrabold text-mist-50 mb-2">
							<?php esc_html_e( 'دوره‌های آموزشی، کلاس‌ها و طرح‌های عضویت', 'notan' ); ?>
						</h1>
						<p class="text-sm sm:text-base text-mist-200 max-w-2xl">
							<?php esc_html_e( 'دوره یا کلاس متناسب با هدف ورزشی خود را با مشاهده سرفصل‌ها، ظرفیت واقعی، مربی و شهریه انتخاب کرده و آنلاین ثبت‌نام کنید.', 'notan' ); ?>
						</p>
					</div>
					<div class="text-sm text-mist-200 tabular-nums shrink-0">
						<?php
						echo esc_html(
							sprintf(
								'%s دوره بومی · %s کلاس فعال',
								notan_persian_digits( (string) $courses_count ),
								notan_persian_digits( (string) $classes_count )
							)
						);
						?>
					</div>
				</div>
			</div>
		</section>

		<section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 space-y-14">
			<div>
				<h2 class="text-xl sm:text-2xl font-extrabold text-ink-900 mb-6"><?php esc_html_e( 'دوره‌های آموزشی بومی آکادمی نوتان', 'notan' ); ?></h2>
				<?php echo do_shortcode( '[notan_courses compact="1" show_filters="1"]' ); ?>
			</div>

			<div class="pt-10 border-t border-mist-200">
				<h2 class="text-xl sm:text-2xl font-extrabold text-ink-900 mb-6"><?php esc_html_e( 'کلاس‌های حضوری و گروهی', 'notan' ); ?></h2>
				<?php echo do_shortcode( '[notan_classes compact="1"]' ); ?>
			</div>

			<div class="pt-10 border-t border-mist-200">
				<h2 class="text-xl sm:text-2xl font-extrabold text-ink-900 mb-6"><?php esc_html_e( 'پلن‌های اشتراک و عضویت باشگاه', 'notan' ); ?></h2>
				<?php echo do_shortcode( '[notan_plans compact="1"]' ); ?>
			</div>
		</section>
	</div>
	<?php
	get_footer();
	return;
}
?>

<div class="notan-course-archive">
	<section class="hero-surface text-mist-50 border-b border-ink-700">
		<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
			<h1 class="text-2xl sm:text-3xl font-extrabold text-mist-50 mb-2">
				<?php esc_html_e( 'دوره‌ها و کلاس‌های آکادمی نوتان', 'notan' ); ?>
			</h1>
		</div>
	</section>

	<section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
		<div class="bg-white border border-mist-200 rounded-xl p-10 text-center">
			<p class="text-base font-bold text-ink-900 mb-2">
				<?php esc_html_e( 'افزونه مدیریت آکادمی نوتان (Notan Academy) غیرفعال است.', 'notan' ); ?>
			</p>
			<p class="text-sm text-ink-600 mb-6">
				<?php esc_html_e( 'برای مشاهده فهرست دوره‌ها، ظرفیت کلاس‌ها و ثبت‌نام آنلاین، افزونه Notan Academy را فعال نمایید.', 'notan' ); ?>
			</p>
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="notan-btn-primary">
				<?php esc_html_e( 'بازگشت به صفحه اصلی', 'notan' ); ?>
			</a>
		</div>
	</section>
</div>

<?php
get_footer();
