<?php
/**
 * Notan Theme Front Page Template (front-page.php — Decoupled Pure Presentation)
 *
 * لایه نمایشی صفحه اصلی باشگاه و آکادمی نوتان (NOTAN · SINCE 2026):
 * ۱. بخش Hero متصل به آمار زنده افزونه Notan Academy (۱۰۰٪ بومی و مستقل)
 * ۲. بخش دوره‌های آموزشی بومی، رشته‌های ورزشی و کلاس‌های تخصصی از API افزونه Notan Academy
 * ۳. بخش معرفی مربیان رسمی آکادمی (داده عمومی محافظت‌شده از Notan Academy)
 * ۴. بخش محصولات فروشگاه ووکامرس
 *
 * @package Notan
 * @since 3.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$plugin_active       = function_exists( 'notan_academy_is_active' ) && notan_academy_is_active();
$courses_archive_url = function_exists( 'notan_get_courses_archive_url' ) ? notan_get_courses_archive_url() : home_url( '/courses/' );
$dashboard_url       = function_exists( 'notan_academy_get_dashboard_url' )
	? notan_academy_get_dashboard_url()
	: notan_get_page_url_by_slug( 'dashboard', '/dashboard/' );
$shop_url            = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' );

$hero_badge = get_theme_mod( 'notan_hero_badge', 'نوتان (NOTAN · SINCE 2026) — باشگاه و آکادمی بدنسازی و دو و میدانی' );
$hero_title = get_theme_mod( 'notan_hero_title', 'تمرین علمی، رکورد واقعی؛ در سالن باشگاه یا هر کجای ایران' );
$hero_desc  = get_theme_mod( 'notan_hero_desc', 'آکادمی نوتان (NOTAN) تمرینات حضوری زیر نظر مربیان رسمی فدراسیون را با پلتفرم آنلاین برنامه‌ریزی ماهانه، دوره‌های آموزشی بومی، پیگیری حضور و اشتراک‌های ساختاریافته ترکیب کرده است.' );
$hero_image = get_theme_mod( 'notan_hero_image', '' );

$plugin_sports  = $plugin_active && function_exists( 'notan_academy_get_sports' ) ? notan_academy_get_sports() : array();
$plugin_courses = $plugin_active && function_exists( 'notan_academy_get_courses' ) ? notan_academy_get_courses( array( 'limit' => 6 ) ) : array();
$plugin_classes = $plugin_active && function_exists( 'notan_academy_get_classes' ) ? notan_academy_get_classes( array( 'limit' => 6 ) ) : array();
$plugin_coaches = $plugin_active && function_exists( 'notan_academy_get_coaches' ) ? notan_academy_get_coaches( array( 'limit' => 4 ) ) : array();
$plugin_plans   = $plugin_active && function_exists( 'notan_academy_get_plans' ) ? notan_academy_get_plans() : array();

if ( $plugin_active ) {
	$active_classes_count = count( $plugin_courses ) + count( $plugin_classes );
	$active_coaches_count = count( $plugin_coaches );
	$active_sports_count  = count( $plugin_sports );
} else {
	$course_counts        = wp_count_posts( notan_get_course_post_type() );
	$active_classes_count = isset( $course_counts->publish ) ? absint( $course_counts->publish ) : 0;
	$trainer_counts       = wp_count_posts( 'trainer' );
	$active_coaches_count = isset( $trainer_counts->publish ) ? absint( $trainer_counts->publish ) : 0;
	$active_sports_count  = 0;
}
?>

<!-- ۱. بخش Hero -->
<section class="bg-gradient-to-br from-ink-900 to-ink-800 hero-surface relative overflow-hidden text-mist-50 border-b border-ink-700">
	<div class="hero-grid absolute inset-0 pointer-events-none"></div>

	<div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-14 pb-12 lg:pt-20 lg:pb-16">
		<div class="grid grid-cols-1 lg:grid-cols-12 gap-10 items-stretch">
			<div class="lg:col-span-7 flex flex-col justify-center">
				<div class="flex items-center gap-3 text-xs sm:text-sm font-medium text-brand-300 mb-5">
					<span class="w-8 h-0.5 bg-brand-400 inline-block"></span>
					<span><?php echo esc_html( $hero_badge ); ?></span>
				</div>

				<h1 class="text-3xl sm:text-4xl lg:text-[3.25rem] font-extrabold text-mist-50 leading-snug tracking-tight text-balance mb-6">
					<?php echo esc_html( $hero_title ); ?>
				</h1>

				<p class="text-mist-200 text-base sm:text-lg leading-relaxed max-w-2xl mb-9">
					<?php echo esc_html( $hero_desc ); ?>
				</p>

				<div class="flex flex-wrap items-center gap-4">
					<a href="<?php echo esc_url( $courses_archive_url ); ?>" class="h-12 px-7 rounded-lg bg-brand-600 hover:bg-brand-700 text-white font-semibold text-sm sm:text-base transition-colors inline-flex items-center gap-2.5 whitespace-nowrap shrink-0">
						<span><?php esc_html_e( 'مشاهده کلاس‌ها و دوره‌ها', 'notan' ); ?></span>
						<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
							<line x1="19" y1="12" x2="5" y2="12"></line>
							<polyline points="12 19 5 12 12 5"></polyline>
						</svg>
					</a>

					<a href="<?php echo esc_url( $dashboard_url ); ?>" class="h-12 px-6 rounded-lg border border-ink-600 bg-ink-800/80 hover:bg-ink-700 text-mist-50 font-medium text-sm sm:text-base transition-colors inline-flex items-center gap-2 whitespace-nowrap shrink-0">
						<span><?php esc_html_e( 'ورود به پنل تمرینی', 'notan' ); ?></span>
					</a>
				</div>
			</div>

			<div class="lg:col-span-5">
				<div class="relative h-72 sm:h-80 lg:h-full min-h-[300px] rounded-xl overflow-hidden border border-ink-700 bg-ink-800">
					<?php if ( $hero_image ) : ?>
						<img src="<?php echo esc_url( $hero_image ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" class="w-full h-full object-cover" />
					<?php else : ?>
						<div class="absolute inset-0 flex flex-col items-center justify-center bg-gradient-to-br from-ink-800 to-ink-900 text-mist-200 p-6 text-center">
							<div class="text-2xl font-extrabold font-display tracking-wider text-brand-300 mb-2">NOTAN</div>
							<span class="text-sm font-medium"><?php esc_html_e( 'تصویر باشگاه را از بخش سفارشی‌سازی قالب تنظیم کنید', 'notan' ); ?></span>
						</div>
					<?php endif; ?>

					<div class="absolute inset-0 z-20 bg-gradient-to-t flex items-end p-5">
						<div class="flex items-center justify-between w-full gap-4 text-xs sm:text-sm text-mist-200">
							<span class="font-medium"><?php esc_html_e( 'سالن قدرت + پیست سرعت', 'notan' ); ?></span>
							<span class="text-brand-300 font-semibold tabular-nums">SINCE 2026</span>
						</div>
					</div>
				</div>
			</div>
		</div>

		<!-- نوار اطلاعات آماری زنده از پایگاه‌داده آکادمی -->
		<div class="mt-12 pt-8 border-t border-ink-700/80 grid grid-cols-2 lg:grid-cols-4 gap-6 sm:gap-8">
			<div>
				<div class="text-2xl sm:text-3xl font-extrabold text-mist-50 tabular-nums"><?php echo esc_html( notan_persian_digits( number_format_i18n( $active_classes_count ) ) ); ?></div>
				<div class="text-xs sm:text-sm text-mist-200 mt-1"><?php esc_html_e( 'کلاس و دوره فعال در آکادمی', 'notan' ); ?></div>
			</div>
			<div>
				<div class="text-2xl sm:text-3xl font-extrabold text-brand-300 tabular-nums"><?php echo esc_html( notan_persian_digits( number_format_i18n( $active_coaches_count ) ) ); ?></div>
				<div class="text-xs sm:text-sm text-mist-200 mt-1"><?php esc_html_e( 'مربی تخصصی ثبت‌شده', 'notan' ); ?></div>
			</div>
			<div>
				<div class="text-2xl sm:text-3xl font-extrabold text-mist-50 tabular-nums">
					<?php echo $plugin_active ? esc_html( notan_persian_digits( number_format_i18n( $active_sports_count ) ) ) : '۲۴/۷'; ?>
				</div>
				<div class="text-xs sm:text-sm text-mist-200 mt-1">
					<?php echo $plugin_active ? esc_html__( 'رشته ورزشی تخصصی', 'notan' ) : esc_html__( 'دسترسی به پلتفرم آنلاین', 'notan' ); ?>
				</div>
			</div>
			<div>
				<div class="text-2xl sm:text-3xl font-extrabold text-mist-50 tabular-nums">
					<?php echo $plugin_active ? esc_html( notan_persian_digits( number_format_i18n( count( $plugin_plans ) ) ) ) : esc_html__( 'حضوری و آنلاین', 'notan' ); ?>
				</div>
				<div class="text-xs sm:text-sm text-mist-200 mt-1">
					<?php echo $plugin_active ? esc_html__( 'پلن اشتراک و عضویت فعال', 'notan' ) : esc_html__( 'مدیریت یکپارچه آکادمی نوتان و ووکامرس', 'notan' ); ?>
				</div>
			</div>
		</div>
	</div>
</section>

<!-- ۱.۵ تفکیک مسیر آکادمی و مزایای کلیدی پلتفرم بومی نوتان -->
<section class="bg-white border-b border-mist-200">
	<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">
		<div class="grid grid-cols-1 md:grid-cols-2 gap-4">
			<div class="rounded-xl border border-brand-200 bg-brand-50/70 p-4 sm:p-5 flex items-center justify-between gap-4">
				<div>
					<span class="text-xs font-bold text-brand-700"><?php esc_html_e( 'آکادمی و مربیگری نوتان', 'notan' ); ?></span>
					<p class="text-sm font-bold text-ink-900 mt-1"><?php esc_html_e( 'ثبت‌نام کلاس‌های حضوری/آنلاین، برنامه اختصاصی هر ورزشکار، حضوروغیاب و گزارش هفتگی', 'notan' ); ?></p>
				</div>
				<a href="<?php echo esc_url( $courses_archive_url ); ?>" class="h-10 px-4 rounded-lg bg-brand-600 hover:bg-brand-700 text-white text-xs font-bold inline-flex items-center whitespace-nowrap shrink-0">
					<?php esc_html_e( 'مسیرهای آکادمی', 'notan' ); ?>
				</a>
			</div>
			<div class="rounded-xl border border-mist-200 bg-mist-50 p-4 sm:p-5 flex items-center justify-between gap-4">
				<div>
					<span class="text-xs font-bold text-ink-600"><?php esc_html_e( 'فروشگاه تجهیزات ورزشی (WooCommerce)', 'notan' ); ?></span>
					<p class="text-sm font-bold text-ink-900 mt-1"><?php esc_html_e( 'خرید مستقل لوازم تمرین، کفش دوومیدانی و تجهیزات بدنسازی بدون نیاز به اشتراک آکادمی', 'notan' ); ?></p>
				</div>
				<a href="<?php echo esc_url( $shop_url ); ?>" class="h-10 px-4 rounded-lg bg-ink-900 hover:bg-ink-800 text-mist-50 text-xs font-bold inline-flex items-center whitespace-nowrap shrink-0">
					<?php esc_html_e( 'فروشگاه تجهیزات', 'notan' ); ?>
				</a>
			</div>
		</div>

		<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
			<div class="rounded-xl border border-mist-200 bg-white p-5">
				<div class="text-xs font-bold text-brand-700 tabular-nums mb-2">۰۱</div>
				<h3 class="text-base font-extrabold text-ink-900 mb-1.5"><?php esc_html_e( 'دوره‌های ساختاریافته بومی', 'notan' ); ?></h3>
				<p class="text-xs text-ink-600 leading-relaxed"><?php esc_html_e( 'سرفصل، جلسات، پیش‌نیازها و حضوروغیاب کاملاً بومی در هسته آکادمی نوتان بدون نیاز به افزونه جانبی.', 'notan' ); ?></p>
			</div>
			<div class="rounded-xl border border-mist-200 bg-white p-5">
				<div class="text-xs font-bold text-brand-700 tabular-nums mb-2">۰۲</div>
				<h3 class="text-base font-extrabold text-ink-900 mb-1.5"><?php esc_html_e( 'برنامه تمرینی ایزوله هر ورزشکار', 'notan' ); ?></h3>
				<p class="text-xs text-ink-600 leading-relaxed"><?php esc_html_e( 'تنظیم ست، تکرار و استراحت توسط مربی همراه با ویدئو، راهنمای حرکتی و ثبت بازخورد هفتگی.', 'notan' ); ?></p>
			</div>
			<div class="rounded-xl border border-mist-200 bg-white p-5">
				<div class="text-xs font-bold text-brand-700 tabular-nums mb-2">۰۳</div>
				<h3 class="text-base font-extrabold text-ink-900 mb-1.5"><?php esc_html_e( 'فروشگاه تجهیزات ووکامرس', 'notan' ); ?></h3>
				<p class="text-xs text-ink-600 leading-relaxed"><?php esc_html_e( 'خرید مستقیم تجهیزات استاندارد تمرینی با تفکیک کامل از ظرفیت دوره‌ها و اشتراک آکادمی.', 'notan' ); ?></p>
			</div>
		</div>
	</div>
</section>

<!-- ۲. بخش کلاس‌ها، رشته‌های ورزشی و پلن‌های عضویت آکادمی -->
<section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16 lg:py-20">
	<div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-10">
		<div>
			<p class="text-xs sm:text-sm font-semibold text-brand-600 mb-2"><?php esc_html_e( 'مسیرهای تخصصی تمرین', 'notan' ); ?></p>
			<h2 class="text-2xl sm:text-3xl font-extrabold text-ink-900 text-balance">
				<?php esc_html_e( 'کلاس‌ها و برنامه‌های آکادمی نوتان', 'notan' ); ?>
			</h2>
		</div>
		<a href="<?php echo esc_url( $courses_archive_url ); ?>" class="text-sm font-semibold text-brand-600 hover:text-brand-700 inline-flex items-center gap-2 whitespace-nowrap shrink-0">
			<span><?php esc_html_e( 'مشاهده همه کلاس‌ها', 'notan' ); ?></span>
			<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
				<line x1="19" y1="12" x2="5" y2="12"></line>
				<polyline points="12 19 5 12 12 5"></polyline>
			</svg>
		</a>
	</div>

	<?php if ( $plugin_active ) : ?>
		<?php if ( ! empty( $plugin_courses ) ) : ?>
			<div class="mb-14">
				<h3 class="text-xl sm:text-2xl font-extrabold text-ink-900 mb-6"><?php esc_html_e( 'دوره‌های آموزشی بومی آکادمی', 'notan' ); ?></h3>
				<?php echo do_shortcode( '[notan_courses limit="4" compact="1"]' ); ?>
			</div>
		<?php endif; ?>
		<div>
			<h3 class="text-xl sm:text-2xl font-extrabold text-ink-900 mb-6"><?php esc_html_e( 'کلاس‌های حضوری و آنلاین', 'notan' ); ?></h3>
			<?php echo do_shortcode( '[notan_classes limit="4" compact="1"]' ); ?>
		</div>
		<?php if ( ! empty( $plugin_plans ) ) : ?>
			<div class="mt-14 pt-12 border-t border-mist-200">
				<h3 class="text-xl sm:text-2xl font-extrabold text-ink-900 mb-6"><?php esc_html_e( 'طرح‌های عضویت و اشتراک باشگاه', 'notan' ); ?></h3>
				<?php echo do_shortcode( '[notan_plans limit="4" compact="1"]' ); ?>
			</div>
		<?php endif; ?>
	<?php else : ?>
		<div class="bg-white border border-mist-200 rounded-xl p-8 text-center text-sm text-ink-700">
			<?php esc_html_e( 'برای مشاهده دوره‌ها، کلاس‌ها و ثبت‌نام آنلاین، افزونه مدیریت آکادمی نوتان (Notan Academy) را فعال نمایید.', 'notan' ); ?>
		</div>
	<?php endif; ?>
</section>

<!-- ۳. بخش معرفی مربیان تخصصی و تفاوت دوره و برنامه تمرینی -->
<section class="bg-mist-100 border-y border-mist-200">
	<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16 lg:py-20">
		<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-stretch">
			<div class="lg:col-span-7 flex flex-col justify-between">
				<div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-6">
					<div>
						<p class="text-xs sm:text-sm font-semibold text-brand-600 mb-2"><?php esc_html_e( 'کادر فنی و علمی', 'notan' ); ?></p>
						<h2 class="text-2xl sm:text-3xl font-extrabold text-ink-900"><?php esc_html_e( 'مربیان تخصصی نوتان (NOTAN)', 'notan' ); ?></h2>
					</div>
					<a href="<?php echo esc_url( function_exists( 'notan_academy_get_coaches_url' ) ? notan_academy_get_coaches_url() : home_url( '/coaches/' ) ); ?>" class="text-sm font-semibold text-brand-600 hover:text-brand-700 inline-flex items-center gap-2 whitespace-nowrap shrink-0">
						<span><?php esc_html_e( 'همه مربیان', 'notan' ); ?></span>
					</a>
				</div>

				<?php if ( $plugin_active ) : ?>
					<?php echo do_shortcode( '[notan_coaches limit="3" compact="1"]' ); ?>
				<?php else : ?>
					<?php
					$trainers_query = new WP_Query(
						array(
							'post_type'      => 'trainer',
							'posts_per_page' => 3,
							'post_status'    => 'publish',
						)
					);
					if ( $trainers_query->have_posts() ) :
						?>
						<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
							<?php
							while ( $trainers_query->have_posts() ) :
								$trainers_query->the_post();
								$trainer_role       = get_post_meta( get_the_ID(), '_notan_trainer_role', true );
								$trainer_discipline = get_post_meta( get_the_ID(), '_notan_trainer_discipline', true );
								$trainer_experience = get_post_meta( get_the_ID(), '_notan_trainer_experience', true );
								$trainer_credential = get_post_meta( get_the_ID(), '_notan_trainer_credential', true );
								?>
								<article class="bg-white border border-mist-200 rounded-xl p-5 flex flex-col justify-between gap-4">
									<div>
										<div class="flex items-center gap-3 mb-3">
											<?php if ( has_post_thumbnail() ) : ?>
												<div class="w-10 h-10 rounded-xl overflow-hidden shrink-0 border border-mist-200">
													<?php the_post_thumbnail( 'thumbnail', array( 'class' => 'w-full h-full object-cover' ) ); ?>
												</div>
											<?php else : ?>
												<div class="w-10 h-10 rounded-xl bg-ink-900 text-brand-300 font-extrabold text-sm flex items-center justify-center shrink-0">
													<?php echo esc_html( mb_substr( get_the_title(), 0, 2 ) ); ?>
												</div>
											<?php endif; ?>
											<div class="min-w-0">
												<h3 class="text-sm font-bold text-ink-900 truncate"><?php the_title(); ?></h3>
												<?php if ( $trainer_discipline || $trainer_experience ) : ?>
													<p class="text-xs text-ink-700 truncate"><?php echo esc_html( implode( ' · ', array_filter( array( $trainer_discipline, $trainer_experience ) ) ) ); ?></p>
												<?php endif; ?>
											</div>
										</div>
										<?php if ( $trainer_role ) : ?>
											<p class="text-xs font-semibold text-brand-600 mb-1.5"><?php echo esc_html( $trainer_role ); ?></p>
										<?php endif; ?>
										<div class="text-xs text-ink-700 leading-relaxed"><?php the_excerpt(); ?></div>
									</div>
									<div class="pt-3 border-t border-mist-200 text-xs text-ink-700">
										<?php echo esc_html( $trainer_credential ? $trainer_credential : __( 'مربی رسمی آکادمی نوتان', 'notan' ) ); ?>
									</div>
								</article>
							<?php endwhile; ?>
							<?php wp_reset_postdata(); ?>
						</div>
					<?php endif; ?>
				<?php endif; ?>
			</div>

			<div class="lg:col-span-5">
				<div class="h-full rounded-xl bg-ink-900 text-mist-50 border border-ink-800 p-6 sm:p-8 flex flex-col justify-between gap-6">
					<div>
						<p class="text-xs text-brand-300 font-semibold mb-2"><?php esc_html_e( 'برنامه تمرینی شخصی‌سازی‌شده', 'notan' ); ?></p>
						<h3 class="text-lg sm:text-xl font-extrabold text-mist-50 mb-3"><?php esc_html_e( 'تفاوت دوره آموزشی و برنامه تمرینی', 'notan' ); ?></h3>
						<p class="text-xs sm:text-sm text-mist-200 leading-relaxed mb-4">
							<?php esc_html_e( 'دوره‌های آموزشی دارای سرفصل، ظرفیت و تقویم ثابت هستند؛ اما برنامه‌های تمرینی شامل ماه، هفته، جلسه، ست و تکرار اختصاصی برای هر ورزشکار با گزارش هفتگی و پیگیری مربی است.', 'notan' ); ?>
						</p>
						<ul class="text-xs text-mist-200 space-y-2">
							<li>• <?php esc_html_e( 'تنظیم اختصاصی تعداد ست، تکرار و زمان استراحت هر ورزشکار', 'notan' ); ?></li>
							<li>• <?php esc_html_e( 'ارسال گزارش هفتگی ریکاوری، وزن و فشار تمرین (RPE)', 'notan' ); ?></li>
							<li>• <?php esc_html_e( 'ارتباط مستقیم و پیام اختصاصی با مربی مسئول', 'notan' ); ?></li>
						</ul>
					</div>
					<a href="<?php echo esc_url( $dashboard_url ); ?>" class="h-11 px-5 rounded-lg bg-brand-600 hover:bg-brand-700 text-white text-sm font-semibold transition-colors inline-flex items-center justify-center whitespace-nowrap">
						<?php esc_html_e( 'مشاهده ساختار برنامه تمرینی در پنل', 'notan' ); ?>
					</a>
				</div>
			</div>
		</div>
	</div>
</section>

<!-- ۳.۵ تجربه ورزشکاران (Testimonials) -->
<section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-12">
	<div class="grid grid-cols-1 md:grid-cols-2 gap-6">
		<div class="rounded-xl border border-mist-200 bg-white p-6">
			<p class="text-xs font-semibold text-brand-600 mb-1.5"><?php esc_html_e( 'تجربه ورزشکاران', 'notan' ); ?></p>
			<h3 class="text-lg font-extrabold text-ink-900 mb-4"><?php esc_html_e( 'نتایج واقعی با پیگیری علمی مربیان', 'notan' ); ?></h3>
			<div class="space-y-4 text-xs sm:text-sm">
				<div class="pb-3 border-b border-mist-200">
					<p class="text-ink-700 leading-relaxed mb-1.5"><?php esc_html_e( '«برنامه اختصاصی قدرت پایه و گزارش‌های هفتگی باعث شد طی ۱۲ هفته رکوردها و استقامت تمرینی من با کمترین ریسک آسیب‌دیدگی رشد کند.»', 'notan' ); ?></p>
					<span class="font-bold text-ink-900"><?php esc_html_e( 'ورزشکار بخش بدنسازی و قدرت پایه', 'notan' ); ?></span>
				</div>
				<div>
					<p class="text-ink-700 leading-relaxed mb-1.5"><?php esc_html_e( '«ترکیب کلاس‌های دو و میدانی و ثبت دقیق تکمیل جلسات در پنل کاربری، نظم تمرینی ما را چند برابر کرده است.»', 'notan' ); ?></p>
					<span class="font-bold text-ink-900"><?php esc_html_e( 'ورزشکار بخش دو و میدانی آکادمی', 'notan' ); ?></span>
				</div>
			</div>
		</div>
		<div class="rounded-xl border border-brand-200 bg-brand-50/70 p-6 flex flex-col justify-between gap-4">
			<div>
				<p class="text-xs font-semibold text-brand-700 mb-1.5"><?php esc_html_e( 'شروع عضویت در آکادمی نوتان', 'notan' ); ?></p>
				<h3 class="text-lg font-extrabold text-ink-900 mb-2"><?php esc_html_e( 'آماده ثبت‌نام و ارزیابی اولیه هستید؟', 'notan' ); ?></h3>
				<p class="text-xs sm:text-sm text-ink-700 leading-relaxed"><?php esc_html_e( 'با ساخت حساب ورزشکار، فرم سلامت و سابقه تمرینی شما در پرونده اختصاصی‌تان ثبت شده و مسیر مناسب برایتان فعال می‌شود.', 'notan' ); ?></p>
			</div>
			<div class="flex flex-wrap gap-3">
				<a href="<?php echo esc_url( function_exists( 'notan_academy_get_register_url' ) ? notan_academy_get_register_url() : home_url( '/register/' ) ); ?>" class="h-10 px-5 rounded-lg bg-brand-600 hover:bg-brand-700 text-white text-xs sm:text-sm font-semibold inline-flex items-center whitespace-nowrap">
					<?php esc_html_e( 'ثبت‌نام ورزشکار جدید', 'notan' ); ?>
				</a>
				<a href="<?php echo esc_url( $courses_archive_url ); ?>" class="h-10 px-5 rounded-lg border border-mist-300 bg-white hover:bg-mist-100 text-ink-900 text-xs sm:text-sm font-semibold inline-flex items-center whitespace-nowrap">
					<?php esc_html_e( 'مشاهده همه دوره‌ها', 'notan' ); ?>
				</a>
			</div>
		</div>
	</div>
</section>

<!-- ۴. بخش محصولات فروشگاه (WP_Query روی محصولات ووکامرس - ۴ محصول آخر) -->
<section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16 lg:py-20">
	<div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-10">
		<div>
			<p class="text-xs sm:text-sm font-semibold text-brand-600 mb-2"><?php esc_html_e( 'تجهیزات منتخب باشگاه', 'notan' ); ?></p>
			<h2 class="text-2xl sm:text-3xl font-extrabold text-ink-900"><?php esc_html_e( 'فروشگاه تخصصی ورزشکاران', 'notan' ); ?></h2>
		</div>
		<a href="<?php echo esc_url( $shop_url ); ?>" class="text-sm font-semibold text-brand-600 hover:text-brand-700 inline-flex items-center gap-2 whitespace-nowrap shrink-0">
			<span><?php esc_html_e( 'ورود به فروشگاه کامل', 'notan' ); ?></span>
			<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
				<line x1="19" y1="12" x2="5" y2="12"></line>
				<polyline points="12 19 5 12 12 5"></polyline>
			</svg>
		</a>
	</div>

	<?php
	$products_query = new WP_Query(
		array(
			'post_type'      => 'product',
			'posts_per_page' => 4,
			'post_status'    => 'publish',
		)
	);
	?>

	<?php if ( $products_query->have_posts() ) : ?>
		<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
			<?php
			while ( $products_query->have_posts() ) :
				$products_query->the_post();
				$wc_product = function_exists( 'wc_get_product' ) ? wc_get_product( get_the_ID() ) : null;
				$terms      = get_the_terms( get_the_ID(), 'product_cat' );
				$cat_name   = ( ! is_wp_error( $terms ) && ! empty( $terms ) ) ? $terms[0]->name : __( 'محصول ورزشی', 'notan' );
				?>
				<article class="bg-white border border-mist-200 rounded-xl overflow-hidden flex flex-col hover:border-brand-300 transition-colors">
					<a href="<?php the_permalink(); ?>" class="relative aspect-[4/3] bg-mist-100 overflow-hidden block">
						<?php if ( has_post_thumbnail() ) : ?>
							<?php the_post_thumbnail( 'notan-card', array( 'class' => 'w-full h-full object-cover' ) ); ?>
						<?php else : ?>
							<div class="w-full h-full flex items-center justify-center bg-mist-100 text-ink-600 text-xs">
								<?php esc_html_e( 'بدون تصویر', 'notan' ); ?>
							</div>
						<?php endif; ?>
					</a>

					<div class="p-5 flex-1 flex flex-col justify-between gap-4">
						<div>
							<div class="text-xs text-ink-700 mb-1.5"><?php echo esc_html( $cat_name ); ?></div>
							<h3 class="text-sm sm:text-base font-bold text-ink-900 leading-snug mb-1.5">
								<a href="<?php the_permalink(); ?>" class="hover:text-brand-600 transition-colors"><?php the_title(); ?></a>
							</h3>
						</div>

						<div class="pt-3 border-t border-mist-200 flex items-center justify-between gap-2">
							<span class="text-sm sm:text-base font-extrabold text-ink-900 tabular-nums">
								<?php echo $wc_product ? wp_kses_post( $wc_product->get_price_html() ) : ''; ?>
							</span>

							<?php if ( $wc_product && $wc_product->is_type( 'simple' ) && $wc_product->is_purchasable() && $wc_product->is_in_stock() ) : ?>
								<a
									href="<?php echo esc_url( $wc_product->add_to_cart_url() ); ?>"
									data-quantity="1"
									data-product_id="<?php echo esc_attr( $wc_product->get_id() ); ?>"
									data-product_sku="<?php echo esc_attr( $wc_product->get_sku() ); ?>"
									class="button add_to_cart_button ajax_add_to_cart notan-wc-add-btn h-9 px-3.5 rounded-lg bg-brand-600 hover:bg-brand-700 text-white text-xs font-semibold transition-colors inline-flex items-center whitespace-nowrap shrink-0"
									rel="nofollow"
								>
									<?php esc_html_e( 'افزودن به سبد', 'notan' ); ?>
								</a>
							<?php elseif ( $wc_product && $wc_product->is_type( 'variable' ) ) : ?>
								<a href="<?php the_permalink(); ?>" class="h-9 px-3.5 rounded-lg bg-ink-900 hover:bg-ink-800 text-mist-50 text-xs font-semibold inline-flex items-center whitespace-nowrap shrink-0">
									<?php esc_html_e( 'انتخاب گزینه', 'notan' ); ?>
								</a>
							<?php else : ?>
								<a href="<?php the_permalink(); ?>" class="h-9 px-3.5 rounded-lg bg-ink-900 text-mist-50 text-xs font-semibold inline-flex items-center whitespace-nowrap shrink-0">
									<?php esc_html_e( 'مشاهده', 'notan' ); ?>
								</a>
							<?php endif; ?>
						</div>
					</div>
				</article>
			<?php endwhile; ?>
			<?php wp_reset_postdata(); ?>
		</div>
	<?php else : ?>
		<div class="bg-white border border-mist-200 rounded-xl p-8 text-center text-sm text-ink-700">
			<?php esc_html_e( 'هنوز محصولی در فروشگاه ووکامرس ثبت نشده است.', 'notan' ); ?>
		</div>
	<?php endif; ?>
</section>

<?php
get_footer();
