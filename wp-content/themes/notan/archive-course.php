<?php
/**
 * Notan Theme Course / Classes Archive Template (archive-course.php)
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
	<div class="notan-course-archive bg-mist-50">
		<section class="hero-surface text-white">
			<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
				<span class="notan-hero-kicker mb-3 inline-flex">
					<?php esc_html_e( 'آکادمی تخصصی ورزش نوتان', 'notan' ); ?>
				</span>
				<div class="flex flex-col md:flex-row md:items-end justify-between gap-6">
					<div>
						<h1 class="text-2xl sm:text-3xl font-extrabold text-white mb-2">
							<?php esc_html_e( 'دوره‌های آموزشی، کلاس‌ها و طرح‌های عضویت', 'notan' ); ?>
						</h1>
						<p class="text-sm sm:text-base text-mist-200 max-w-2xl">
							<?php esc_html_e( 'دوره یا کلاس متناسب با هدف ورزشی خود را با مشاهده سرفصل‌ها، ظرفیت واقعی، مربی و شهریه انتخاب کرده و آنلاین ثبت‌نام کنید.', 'notan' ); ?>
						</p>
					</div>
					<div class="text-sm text-brand-400 font-bold tabular-nums shrink-0">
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
				<div class="notan-section-head">
					<div>
						<h2 class="text-xl sm:text-2xl font-extrabold text-ink-900"><?php esc_html_e( 'دوره‌های آموزشی بومی آکادمی نوتان', 'notan' ); ?></h2>
						<p class="text-sm text-ink-600 mt-1"><?php esc_html_e( 'فیلتر بر اساس دسته‌بندی ورزشی، سطح، شیوه برگزاری و ظرفیت', 'notan' ); ?></p>
					</div>
				</div>
				<?php echo do_shortcode( '[notan_courses compact="1" show_filters="1"]' ); ?>
			</div>

			<div class="pt-10 border-t border-mist-200">
				<div class="notan-section-head">
					<h2 class="text-xl sm:text-2xl font-extrabold text-ink-900"><?php esc_html_e( 'کلاس‌های حضوری و گروهی', 'notan' ); ?></h2>
				</div>
				<?php echo do_shortcode( '[notan_classes compact="1"]' ); ?>
			</div>

			<div class="pt-10 border-t border-mist-200">
				<div class="notan-section-head">
					<h2 class="text-xl sm:text-2xl font-extrabold text-ink-900"><?php esc_html_e( 'پلن‌های اشتراک و عضویت باشگاه', 'notan' ); ?></h2>
				</div>
				<?php echo do_shortcode( '[notan_plans compact="1"]' ); ?>
			</div>
		</section>
	</div>
	<?php
	get_footer();
	return;
}
?>

<div class="notan-course-archive bg-mist-50">
	<section class="hero-surface text-white">
		<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
			<h1 class="text-2xl sm:text-3xl font-extrabold text-white mb-2">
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
