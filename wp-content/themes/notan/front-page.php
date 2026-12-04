<?php
/**
 * Notan Theme Front Page Template (front-page.php)
 *
 * بازطراحی کامل صفحه اصلی آکادمی ورزشی نوتان مطابق ساختار بصری رفرنس:
 * ۱. هدر Hero عمیق زمردی با ۴ کارت شیشه‌ای معرفی مسیرهای اصلی و آمار زنده افزونه
 * ۲. دوره‌های منتخب آکادمی (۴ کارت افقی با نشان وضعیت و متادیتای واقعی)
 * ۳. با مربیان نوتان آشنا شوید (۴ کارت جمع‌وجور با تصویر و تخصص مربی)
 * ۴. فروشگاه نوتان (۱ بنر تبلیغاتی سبز تیره + ۴ کارت محصول واقعی ووکامرس)
 * ۵. مجله نوتان (۴ مقاله اخیر ورزشی با تاریخ شمسی و زمان مطالعه واقعی)
 * ۶. بنر دعوت به عضویت پایانی
 *
 * @package Notan
 * @since 3.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$plugin_active       = function_exists( 'notan_academy_is_active' ) && notan_academy_is_active();
$courses_archive_url = function_exists( 'notan_get_courses_archive_url' ) ? notan_get_courses_archive_url() : home_url( '/courses/' );
$coaches_url         = function_exists( 'notan_academy_get_coaches_url' ) ? notan_academy_get_coaches_url() : home_url( '/coaches/' );
$dashboard_url       = function_exists( 'notan_academy_get_dashboard_url' )
	? notan_academy_get_dashboard_url()
	: notan_get_page_url_by_slug( 'dashboard', '/dashboard/' );
$register_url        = function_exists( 'notan_academy_get_register_url' )
	? notan_academy_get_register_url()
	: notan_get_page_url_by_slug( 'register', '/register/' );
$shop_url            = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' );
$blog_url            = function_exists( 'notan_get_blog_archive_url' ) ? notan_get_blog_archive_url() : home_url( '/blog/' );

$hero_badge = get_theme_mod( 'notan_hero_badge', 'تمرین علمی، تغذیه تخصصی، سبک زندگی سالم' );
$hero_title = get_theme_mod( 'notan_hero_title', 'آکادمی ورزشی نوتان' );
$hero_desc  = get_theme_mod( 'notan_hero_desc', 'با برنامه‌های تخصصی، مربیان حرفه‌ای و دوره‌های آموزشی علمی در سالن باشگاه یا به‌صورت آنلاین به بهترین نسخه از خودت برس.' );
$hero_image = get_theme_mod( 'notan_hero_image', '' );

$plugin_sports  = $plugin_active && function_exists( 'notan_academy_get_sports' ) ? notan_academy_get_sports() : array();
$plugin_courses = $plugin_active && function_exists( 'notan_academy_get_courses' ) ? notan_academy_get_courses( array( 'limit' => 4 ) ) : array();
$plugin_classes = $plugin_active && function_exists( 'notan_academy_get_classes' ) ? notan_academy_get_classes( array( 'limit' => 4 ) ) : array();
$plugin_coaches = $plugin_active && function_exists( 'notan_academy_get_coaches' ) ? notan_academy_get_coaches( array( 'limit' => 4 ) ) : array();
$plugin_plans   = $plugin_active && function_exists( 'notan_academy_get_plans' ) ? notan_academy_get_plans() : array();

$active_classes_count = $plugin_active ? ( count( $plugin_courses ) + count( $plugin_classes ) ) : ( isset( wp_count_posts( notan_get_course_post_type() )->publish ) ? absint( wp_count_posts( notan_get_course_post_type() )->publish ) : 0 );
$active_coaches_count = $plugin_active ? count( $plugin_coaches ) : ( isset( wp_count_posts( 'trainer' )->publish ) ? absint( wp_count_posts( 'trainer' )->publish ) : 0 );
$active_sports_count  = $plugin_active ? count( $plugin_sports ) : 0;
$primary_cta_url      = is_user_logged_in() ? $dashboard_url : $register_url;
$primary_cta_label    = is_user_logged_in() ? __( 'ورود به پنل ورزشی', 'notan' ) : __( 'عضویت در آکادمی', 'notan' );
?>

<!-- ۱. بخش Hero عمیق سبز زمردی -->
<section class="notan-hero-banner">
	<div class="hero-grid absolute inset-0 pointer-events-none"></div>

	<div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-10 pb-10 lg:pt-14 lg:pb-12">
		<div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
			<div class="lg:col-span-7 flex flex-col justify-center">
				<h1 class="text-3xl sm:text-4xl lg:text-[3.25rem] font-extrabold text-white leading-snug tracking-tight text-balance mb-3">
					<?php
					if ( false !== mb_strpos( $hero_title, 'نوتان' ) ) {
						$parts = explode( 'نوتان', $hero_title, 2 );
						echo esc_html( $parts[0] ) . '<span class="notan-hero-highlight">نوتان</span>' . esc_html( $parts[1] ?? '' );
					} else {
						echo esc_html( $hero_title );
					}
					?>
				</h1>

				<p class="text-base sm:text-xl font-bold text-mist-50 mb-3">
					<?php echo esc_html( $hero_badge ); ?>
				</p>

				<p class="text-mist-200 text-sm sm:text-base leading-relaxed max-w-xl mb-7">
					<?php echo esc_html( $hero_desc ); ?>
				</p>

				<div class="flex flex-wrap items-center gap-3.5">
					<a href="<?php echo esc_url( $primary_cta_url ); ?>" class="notan-hero-cta-primary">
						<span><?php echo esc_html( $primary_cta_label ); ?></span>
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
							<line x1="19" y1="12" x2="5" y2="12"></line>
							<polyline points="12 19 5 12 12 5"></polyline>
						</svg>
					</a>

					<a href="<?php echo esc_url( $courses_archive_url ); ?>" class="notan-hero-cta-outline">
						<span><?php esc_html_e( 'مشاهده دوره‌ها', 'notan' ); ?></span>
					</a>
				</div>
			</div>

			<div class="lg:col-span-5">
				<div class="notan-hero-visual-box h-72 sm:h-80">
					<?php if ( $hero_image ) : ?>
						<img src="<?php echo esc_url( $hero_image ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" class="w-full h-full object-cover" />
					<?php else : ?>
						<div class="w-full h-full flex flex-col items-center justify-center p-6 text-center">
							<svg viewBox="0 0 92 72" class="w-16 h-14 mb-3" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
								<path d="M24 50V27C24 15.402 33.402 6 45 6C56.598 6 66 15.402 66 27V50" stroke="#19C99A" stroke-width="9" stroke-linecap="round"/>
								<circle cx="45" cy="28" r="6" fill="#FFFFFF"/>
								<path d="M10 42V62M23 46V62M67 46V62M80 42V62M10 52H80" stroke="#FFFFFF" stroke-width="7" stroke-linecap="round"/>
							</svg>
							<div class="font-display font-extrabold text-2xl text-white tracking-wider">NOTAN ACADEMY</div>
							<div class="text-xs text-brand-300 mt-1"><?php esc_html_e( 'تصویر ورزشکار/باشگاه از سفارشی‌سازی قالب قابل تنظیم است', 'notan' ); ?></div>
						</div>
					<?php endif; ?>

					<div class="absolute inset-0 bg-gradient-to-t flex items-end p-5">
						<div class="flex items-center justify-between w-full gap-3 text-xs text-mist-50">
							<span class="font-semibold"><?php esc_html_e( 'تمرین علمی و نظارت مربیان', 'notan' ); ?></span>
							<span class="font-display tracking-wider text-brand-400 font-bold">SINCE 2026</span>
						</div>
					</div>
				</div>
			</div>
		</div>

		<!-- ۴ کارت شیشه‌ای پایین Hero مطابق رفرنس ۲ -->
		<div class="notan-hero-glass-strip">
			<a href="<?php echo esc_url( $shop_url ); ?>" class="notan-hero-glass-card">
				<span class="notan-hero-glass-icon">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
						<path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path>
						<line x1="3" y1="6" x2="21" y2="6"></line>
						<path d="M16 10a4 4 0 0 1-8 0"></path>
					</svg>
				</span>
				<strong class="text-sm font-bold text-white"><?php esc_html_e( 'فروشگاه ورزشی', 'notan' ); ?></strong>
				<span class="text-xs text-mist-200"><?php esc_html_e( 'مکمل‌ها و لوازم حرفه‌ای', 'notan' ); ?></span>
			</a>

			<a href="<?php echo esc_url( $courses_archive_url ); ?>" class="notan-hero-glass-card">
				<span class="notan-hero-glass-icon">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
						<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path>
						<path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path>
					</svg>
				</span>
				<strong class="text-sm font-bold text-white"><?php esc_html_e( 'دوره‌های آموزشی', 'notan' ); ?></strong>
				<span class="text-xs text-mist-200 tabular-nums">
					<?php
					echo $active_classes_count > 0
						? esc_html( notan_persian_digits( $active_classes_count . ' دوره و کلاس فعال' ) )
						: esc_html__( 'آنلاین و حضوری', 'notan' );
					?>
				</span>
			</a>

			<a href="<?php echo esc_url( $coaches_url ); ?>" class="notan-hero-glass-card">
				<span class="notan-hero-glass-icon">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
						<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
						<circle cx="9" cy="7" r="4"></circle>
						<path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
						<path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
					</svg>
				</span>
				<strong class="text-sm font-bold text-white"><?php esc_html_e( 'مربیان حرفه‌ای', 'notan' ); ?></strong>
				<span class="text-xs text-mist-200 tabular-nums">
					<?php
					echo $active_coaches_count > 0
						? esc_html( notan_persian_digits( $active_coaches_count . ' مربی تخصصی' ) )
						: esc_html__( 'با تجربه و معتبر', 'notan' );
					?>
				</span>
			</a>

			<a href="<?php echo esc_url( $dashboard_url ); ?>" class="notan-hero-glass-card">
				<span class="notan-hero-glass-icon">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
						<path d="M6.5 6.5h11M6.5 17.5h11M3 10v4M21 10v4M7 8v8M17 8v8M7 12h10"></path>
					</svg>
				</span>
				<strong class="text-sm font-bold text-white"><?php esc_html_e( 'برنامه تمرینی تخصصی', 'notan' ); ?></strong>
				<span class="text-xs text-mist-200">
					<?php
					echo $active_sports_count > 0
						? esc_html( notan_persian_digits( $active_sports_count . ' رشته ورزشی فعال' ) )
						: esc_html__( 'متناسب با هدف شما', 'notan' );
					?>
				</span>
			</a>
		</div>
	</div>
</section>

<!-- ۲. بخش دوره‌های منتخب آکادمی (۴ ستون افقی) -->
<section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 lg:py-16">
	<div class="notan-section-head">
		<div class="notan-section-title-wrap">
			<span class="notan-section-icon">
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
					<path d="M6.5 6.5h11M3 10v4M21 10v4M7 8v8M17 8v8M7 12h10"></path>
				</svg>
			</span>
			<div>
				<h2 class="text-xl sm:text-2xl font-extrabold text-ink-900"><?php esc_html_e( 'دوره‌های منتخب آکادمی', 'notan' ); ?></h2>
				<p class="text-xs sm:text-sm text-ink-500 mt-0.5"><?php esc_html_e( 'مسیرهای ساختاریافته تمرین، آمادگی جسمانی و تغذیه زیر نظر مربیان رسمی', 'notan' ); ?></p>
			</div>
		</div>
		<a href="<?php echo esc_url( $courses_archive_url ); ?>" class="notan-section-link">
			<span><?php esc_html_e( 'مشاهده دوره‌ها', 'notan' ); ?></span>
			<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
		</a>
	</div>

	<?php if ( $plugin_active && ! empty( $plugin_courses ) ) : ?>
		<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
			<?php foreach ( array_slice( $plugin_courses, 0, 4 ) as $crs ) : ?>
				<?php
				$course_ref = '' !== (string) ( $crs['slug'] ?? '' ) ? $crs['slug'] : ( $crs['id'] ?? 0 );
				$detail_url = function_exists( 'notan_academy_get_course_url' ) ? notan_academy_get_course_url( $course_ref ) : add_query_arg( 'notan_course', rawurlencode( (string) $course_ref ), $courses_archive_url );
				$badge_text = (string) ( $crs['difficulty_label'] ?? $crs['category_label'] ?? '' );
				$sessions_c = (int) ( $crs['sessions_count'] ?? 0 );
				$price_t    = (int) ( $crs['price_toman'] ?? 0 );
				?>
				<article class="notan-course-grid-card">
					<a href="<?php echo esc_url( $detail_url ); ?>" class="notan-course-media block">
						<?php if ( ! empty( $crs['thumbnail_url'] ) ) : ?>
							<img src="<?php echo esc_url( (string) $crs['thumbnail_url'] ); ?>" alt="<?php echo esc_attr( (string) $crs['title'] ); ?>" />
						<?php else : ?>
							<div class="w-full h-full flex items-center justify-center text-brand-400 font-display font-extrabold tracking-wider text-lg">NOTAN</div>
						<?php endif; ?>
						<?php if ( '' !== $badge_text ) : ?>
							<span class="notan-emerald-pill"><?php echo esc_html( $badge_text ); ?></span>
						<?php endif; ?>
					</a>
					<div class="p-4 flex-1 flex flex-col justify-between gap-3">
						<div>
							<h3 class="text-[15px] font-extrabold text-ink-900 leading-snug mb-1.5">
								<a href="<?php echo esc_url( $detail_url ); ?>" class="hover:text-brand-600 transition-colors"><?php echo esc_html( (string) $crs['title'] ); ?></a>
							</h3>
							<?php if ( ! empty( $crs['coach_name'] ) ) : ?>
								<div class="text-xs text-ink-500"><?php echo esc_html( __( 'مربی:', 'notan' ) . ' ' . (string) $crs['coach_name'] ); ?></div>
							<?php endif; ?>
						</div>
						<div class="pt-3 border-t border-mist-200 flex items-center justify-between gap-2 text-xs text-ink-600 tabular-nums">
							<span class="inline-flex items-center gap-1.5">
								<span class="text-brand-600 font-bold"><?php echo esc_html( notan_persian_digits( $sessions_c ) ); ?></span>
								<span><?php esc_html_e( 'جلسه', 'notan' ); ?></span>
								<?php if ( ! empty( $crs['course_type_label'] ) ) : ?>
									<span>· <?php echo esc_html( (string) $crs['course_type_label'] ); ?></span>
								<?php endif; ?>
							</span>
							<strong class="text-brand-700 font-bold">
								<?php
								echo $price_t > 0
									? esc_html( notan_persian_digits( number_format_i18n( $price_t ) ) . ' تومان' )
									: esc_html__( 'رایگان / اعضا', 'notan' );
								?>
							</strong>
						</div>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
	<?php elseif ( $plugin_active && ! empty( $plugin_classes ) ) : ?>
		<?php echo do_shortcode( '[notan_classes limit="4" compact="1"]' ); ?>
	<?php else : ?>
		<div class="bg-white border border-mist-200 rounded-2xl p-8 text-center text-sm text-ink-600">
			<?php esc_html_e( 'در حال حاضر دوره‌ای منتشر نشده است. می‌توانید کلاس‌ها و برنامه‌های آکادمی را از صفحه دوره‌ها بررسی کنید.', 'notan' ); ?>
		</div>
	<?php endif; ?>
</section>

<!-- ۳. بخش با مربیان نوتان آشنا شوید (۴ کارت افقی) -->
<section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-12 lg:pb-16">
	<div class="notan-section-head">
		<div class="notan-section-title-wrap">
			<span class="notan-section-icon">
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
					<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
					<circle cx="9" cy="7" r="4"></circle>
					<path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
					<path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
				</svg>
			</span>
			<div>
				<h2 class="text-xl sm:text-2xl font-extrabold text-ink-900"><?php esc_html_e( 'با مربیان نوتان آشنا شوید', 'notan' ); ?></h2>
				<p class="text-xs sm:text-sm text-ink-500 mt-0.5"><?php esc_html_e( 'تیم حرفه‌ای ما همراه شما در مسیر پیشرفت و رکوردشکنی', 'notan' ); ?></p>
			</div>
		</div>
		<a href="<?php echo esc_url( $coaches_url ); ?>" class="notan-section-link">
			<span><?php esc_html_e( 'مشاهده همه مربیان', 'notan' ); ?></span>
			<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
		</a>
	</div>

	<?php if ( $plugin_active && ! empty( $plugin_coaches ) ) : ?>
		<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
			<?php foreach ( array_slice( $plugin_coaches, 0, 4 ) as $coach ) : ?>
				<?php $curl = function_exists( 'notan_academy_get_coaches_url' ) ? notan_academy_get_coaches_url( (int) $coach['id'] ) : add_query_arg( 'notan_coach', (int) $coach['id'], $coaches_url ); ?>
				<a href="<?php echo esc_url( $curl ); ?>" class="notan-coach-mini-card">
					<div class="flex items-center gap-3 min-w-0">
						<div class="notan-coach-avatar-sq">
							<?php if ( ! empty( $coach['avatar_url'] ) ) : ?>
								<img src="<?php echo esc_url( (string) $coach['avatar_url'] ); ?>" alt="<?php echo esc_attr( (string) $coach['full_name'] ); ?>" />
							<?php else : ?>
								<?php echo esc_html( mb_substr( (string) $coach['full_name'], 0, 2 ) ); ?>
							<?php endif; ?>
						</div>
						<div class="min-w-0">
							<h3 class="text-sm font-extrabold text-ink-900 truncate"><?php echo esc_html( (string) $coach['full_name'] ); ?></h3>
							<p class="text-xs text-ink-500 truncate mt-0.5"><?php echo esc_html( (string) ( $coach['specialty'] ?: __( 'مربی رسمی آکادمی نوتان', 'notan' ) ) ); ?></p>
						</div>
					</div>
					<span class="notan-arrow-circle" aria-hidden="true">
						<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
					</span>
				</a>
			<?php endforeach; ?>
		</div>
	<?php else : ?>
		<?php
		$trainers_query = new WP_Query(
			array(
				'post_type'      => 'trainer',
				'posts_per_page' => 4,
				'post_status'    => 'publish',
			)
		);
		if ( $trainers_query->have_posts() ) :
			?>
			<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
				<?php
				while ( $trainers_query->have_posts() ) :
					$trainers_query->the_post();
					$trainer_discipline = get_post_meta( get_the_ID(), '_notan_trainer_discipline', true );
					?>
					<a href="<?php the_permalink(); ?>" class="notan-coach-mini-card">
						<div class="flex items-center gap-3 min-w-0">
							<div class="notan-coach-avatar-sq">
								<?php if ( has_post_thumbnail() ) : ?>
									<?php the_post_thumbnail( 'thumbnail' ); ?>
								<?php else : ?>
									<?php echo esc_html( mb_substr( get_the_title(), 0, 2 ) ); ?>
								<?php endif; ?>
							</div>
							<div class="min-w-0">
								<h3 class="text-sm font-extrabold text-ink-900 truncate"><?php the_title(); ?></h3>
								<p class="text-xs text-ink-500 truncate mt-0.5"><?php echo esc_html( $trainer_discipline ? $trainer_discipline : __( 'مربی رسمی آکادمی نوتان', 'notan' ) ); ?></p>
							</div>
						</div>
						<span class="notan-arrow-circle" aria-hidden="true">
							<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
						</span>
					</a>
				<?php endwhile; ?>
				<?php wp_reset_postdata(); ?>
			</div>
		<?php else : ?>
			<div class="bg-white border border-mist-200 rounded-2xl p-8 text-center text-sm text-ink-600">
				<?php esc_html_e( 'اطلاعات مربیان آکادمی به‌زودی منتشر می‌شود.', 'notan' ); ?>
			</div>
		<?php endif; ?>
	<?php endif; ?>
</section>

<!-- ۴. بخش فروشگاه نوتان (۱ بنر تبلیغاتی + ۴ محصول ووکامرس مطابق رفرنس ۲) -->
<section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-12 lg:pb-16">
	<div class="notan-section-head">
		<div class="notan-section-title-wrap">
			<span class="notan-section-icon">
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
					<path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path>
					<line x1="3" y1="6" x2="21" y2="6"></line>
					<path d="M16 10a4 4 0 0 1-8 0"></path>
				</svg>
			</span>
			<div>
				<h2 class="text-xl sm:text-2xl font-extrabold text-ink-900"><?php esc_html_e( 'فروشگاه نوتان', 'notan' ); ?></h2>
				<p class="text-xs sm:text-sm text-ink-500 mt-0.5"><?php esc_html_e( 'مکمل‌ها، پوشاک و لوازم ورزشی با تضمین اصالت', 'notan' ); ?></p>
			</div>
		</div>
		<a href="<?php echo esc_url( $shop_url ); ?>" class="notan-section-link">
			<span><?php esc_html_e( 'مشاهده همه محصولات', 'notan' ); ?></span>
			<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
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
	<div class="notan-store-home-grid">
		<!-- بنر تبلیغاتی فروشگاه (سمت راست) -->
		<div class="notan-store-promo-card">
			<div>
				<span class="inline-block px-2.5 py-1 rounded-full text-[11px] font-bold mb-3" style="background:rgba(25,201,154,0.16);color:#5EDAB4;">
					<?php esc_html_e( 'تضمین اصالت کالا', 'notan' ); ?>
				</span>
				<h3 class="text-lg sm:text-xl font-extrabold text-white leading-snug mb-2">
					<?php esc_html_e( 'مکمل‌ها و تجهیزات اورجینال نوتان', 'notan' ); ?>
				</h3>
				<p class="text-xs text-mist-200 leading-relaxed">
					<?php esc_html_e( 'انتخاب‌شده توسط متخصصان تغذیه و تمرین آکادمی برای عملکرد بهتر در تمرین و ریکاوری.', 'notan' ); ?>
				</p>
			</div>
			<div>
				<a href="<?php echo esc_url( $shop_url ); ?>" class="notan-hero-cta-primary" style="height:40px;padding:0 16px;font-size:13px;">
					<span><?php esc_html_e( 'مشاهده محصولات', 'notan' ); ?></span>
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
				</a>
			</div>
		</div>

		<?php if ( $products_query->have_posts() ) : ?>
			<?php
			while ( $products_query->have_posts() ) :
				$products_query->the_post();
				$wc_product = function_exists( 'wc_get_product' ) ? wc_get_product( get_the_ID() ) : null;
				$terms      = get_the_terms( get_the_ID(), 'product_cat' );
				$cat_name   = ( ! is_wp_error( $terms ) && ! empty( $terms ) ) ? $terms[0]->name : __( 'محصول ورزشی', 'notan' );
				?>
				<article class="notan-product-card">
					<div class="notan-product-img-box">
						<button type="button" class="notan-wishlist-btn" data-product-id="<?php echo esc_attr( (string) get_the_ID() ); ?>" aria-label="<?php esc_attr_e( 'افزودن به علاقه‌مندی‌ها', 'notan' ); ?>" aria-pressed="false">
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
						</button>
						<a href="<?php the_permalink(); ?>" class="w-full h-full flex items-center justify-center">
							<?php if ( has_post_thumbnail() ) : ?>
								<?php the_post_thumbnail( 'woocommerce_thumbnail' ); ?>
							<?php else : ?>
								<span class="text-xs text-ink-500 font-semibold"><?php esc_html_e( 'بدون تصویر', 'notan' ); ?></span>
							<?php endif; ?>
						</a>
					</div>

					<div>
						<div class="text-[11px] text-ink-500 mb-1 truncate"><?php echo esc_html( $cat_name ); ?></div>
						<h3 class="text-sm font-bold text-ink-900 leading-snug mb-3 line-clamp-2">
							<a href="<?php the_permalink(); ?>" class="hover:text-brand-600 transition-colors"><?php the_title(); ?></a>
						</h3>
						<div class="flex items-center justify-between gap-2 pt-2 border-t border-mist-200">
							<div class="text-xs sm:text-sm font-extrabold text-ink-900 tabular-nums">
								<?php echo $wc_product ? wp_kses_post( notan_persian_digits_html( $wc_product->get_price_html() ) ) : ''; ?>
							</div>
							<?php if ( $wc_product && $wc_product->is_type( 'simple' ) && $wc_product->is_purchasable() && $wc_product->is_in_stock() ) : ?>
								<a
									href="<?php echo esc_url( $wc_product->add_to_cart_url() ); ?>"
									data-quantity="1"
									data-product_id="<?php echo esc_attr( $wc_product->get_id() ); ?>"
									data-product_sku="<?php echo esc_attr( $wc_product->get_sku() ); ?>"
									class="button add_to_cart_button ajax_add_to_cart notan-cart-square-btn"
									aria-label="<?php esc_attr_e( 'افزودن به سبد خرید', 'notan' ); ?>"
									rel="nofollow"
								>
									<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path></svg>
								</a>
							<?php else : ?>
								<a href="<?php the_permalink(); ?>" class="notan-cart-square-btn" aria-label="<?php esc_attr_e( 'مشاهده محصول', 'notan' ); ?>">
									<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
								</a>
							<?php endif; ?>
						</div>
					</div>
				</article>
			<?php endwhile; ?>
			<?php wp_reset_postdata(); ?>
		<?php else : ?>
			<div class="bg-white border border-mist-200 rounded-2xl p-8 text-center text-sm text-ink-600" style="grid-column: span 4;">
				<?php esc_html_e( 'هنوز محصولی در فروشگاه ووکامرس ثبت نشده است.', 'notan' ); ?>
			</div>
		<?php endif; ?>
	</div>
</section>

<!-- ۵. بخش مجله نوتان (۴ مقاله اخیر ورزشی) -->
<section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-12 lg:pb-16">
	<div class="notan-section-head">
		<div class="notan-section-title-wrap">
			<span class="notan-section-icon">
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
					<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
					<path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
				</svg>
			</span>
			<div>
				<h2 class="text-xl sm:text-2xl font-extrabold text-ink-900"><?php esc_html_e( 'مجله نوتان', 'notan' ); ?></h2>
				<p class="text-xs sm:text-sm text-ink-500 mt-0.5"><?php esc_html_e( 'مقالات تخصصی در زمینه تمرین، تغذیه ورزشی و ریکاوری', 'notan' ); ?></p>
			</div>
		</div>
		<a href="<?php echo esc_url( $blog_url ); ?>" class="notan-section-link">
			<span><?php esc_html_e( 'مشاهده همه مقالات', 'notan' ); ?></span>
			<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
		</a>
	</div>

	<?php
	$mag_query = new WP_Query(
		array(
			'post_type'           => 'post',
			'posts_per_page'      => 4,
			'post_status'         => 'publish',
			'ignore_sticky_posts' => true,
		)
	);
	?>
	<?php if ( $mag_query->have_posts() ) : ?>
		<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
			<?php
			while ( $mag_query->have_posts() ) :
				$mag_query->the_post();
				$cats     = get_the_category();
				$cat_name = ! empty( $cats ) ? $cats[0]->name : __( 'مقاله تخصصی', 'notan' );
				$jdate    = function_exists( 'notan_format_jalali_date' ) ? notan_format_jalali_date( get_the_date( 'Y-m-d' ) ) : get_the_date();
				$rtime    = function_exists( 'notan_estimate_reading_time' ) ? notan_estimate_reading_time( get_the_ID() ) : '۴ دقیقه';
				?>
				<article class="notan-course-grid-card">
					<a href="<?php the_permalink(); ?>" class="notan-course-media block">
						<?php if ( has_post_thumbnail() ) : ?>
							<?php the_post_thumbnail( 'notan-card' ); ?>
						<?php else : ?>
							<div class="w-full h-full flex items-center justify-center text-brand-400 font-display font-extrabold tracking-wider">NOTAN</div>
						<?php endif; ?>
						<span class="notan-emerald-pill"><?php echo esc_html( $cat_name ); ?></span>
					</a>
					<div class="p-4 flex-1 flex flex-col justify-between gap-3">
						<h3 class="text-sm sm:text-[15px] font-extrabold text-ink-900 leading-snug line-clamp-2">
							<a href="<?php the_permalink(); ?>" class="hover:text-brand-600 transition-colors"><?php the_title(); ?></a>
						</h3>
						<div class="pt-3 border-t border-mist-200 flex items-center justify-between gap-2 text-[11px] text-ink-500 tabular-nums">
							<span class="inline-flex items-center gap-1">
								<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
								<?php echo esc_html( $jdate ); ?>
							</span>
							<span class="inline-flex items-center gap-1">
								<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
								<?php echo esc_html( $rtime . ' ' . __( 'مطالعه', 'notan' ) ); ?>
							</span>
						</div>
					</div>
				</article>
			<?php endwhile; ?>
			<?php wp_reset_postdata(); ?>
		</div>
	<?php else : ?>
		<div class="bg-white border border-mist-200 rounded-2xl p-8 text-center text-sm text-ink-600">
			<?php esc_html_e( 'مقالات مجله سلامت و ورزش نوتان به‌زودی منتشر می‌شوند.', 'notan' ); ?>
		</div>
	<?php endif; ?>
</section>

<!-- ۶. بنر دعوت به عضویت پایانی مطابق رفرنس ۲ -->
<section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-16">
	<div class="notan-cta-banner">
		<div class="relative z-10 max-w-xl">
			<h2 class="text-xl sm:text-3xl font-extrabold text-white mb-2">
				<?php esc_html_e( 'همین امروز به آکادمی نوتان بپیوندید!', 'notan' ); ?>
			</h2>
			<p class="text-xs sm:text-sm text-mist-200 leading-relaxed">
				<?php esc_html_e( 'دسترسی به دوره‌های تخصصی، برنامه‌های تمرینی اختصاصی و پشتیبانی مستمر مربیان آکادمی', 'notan' ); ?>
			</p>
		</div>
		<div class="relative z-10">
			<a href="<?php echo esc_url( $primary_cta_url ); ?>" class="notan-hero-cta-primary">
				<span><?php esc_html_e( 'ثبت‌نام و شروع تمرین', 'notan' ); ?></span>
				<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
			</a>
		</div>
		<svg viewBox="0 0 120 96" class="pointer-events-none" style="position:absolute;left:36px;bottom:-14px;width:180px;height:140px;opacity:0.12;" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
			<path d="M28 84V44C28 24.118 44.118 8 64 8C83.882 8 100 24.118 100 44V84" stroke="#19C99A" stroke-width="18" stroke-linecap="round"/>
		</svg>
	</div>
</section>

<?php
get_footer();
