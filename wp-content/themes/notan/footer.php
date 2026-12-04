<?php
/**
 * Notan Theme Footer Template (footer.php)
 *
 * این فایل بخش پایینی سایت (Footer) را رندر می‌کند:
 * - نمایش نشان تجاری NOTAN همراه با شعار SINCE 2026
 * - منوی فوتر قابل ویرایش از پیشخوان وردپرس (wp_nav_menu موقعیت footer)
 * - ناحیه ویجت فوتر و اطلاعات تماس/شبکه‌های اجتماعی قابل تنظیم از Customizer
 *
 * @package Notan
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$address   = get_theme_mod( 'notan_address', 'تهران، بلوار ورزش، مجموعه تخصصی نوتان (NOTAN)، پلاک ۲۴' );
$hours     = get_theme_mod( 'notan_hours', 'شنبه تا پنج‌شنبه: ۰۶:۰۰ الی ۲۳:۰۰ | جمعه: ۰۸:۰۰ الی ۱۸:۰۰' );
$phone     = get_theme_mod( 'notan_phone', '۰۲۱-۸۸۴۵۱۲۹۰' );
$instagram = get_theme_mod( 'notan_instagram', '' );
$telegram  = get_theme_mod( 'notan_telegram', '' );
?>
</main>

<footer class="bg-ink-900 text-mist-200 border-t border-ink-800 mt-auto">
	<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
		<div class="grid grid-cols-1 md:grid-cols-12 gap-8 pb-10 border-b border-ink-800">

			<!-- ستون معرفی برند NOTAN -->
			<div class="md:col-span-5">
				<div class="flex items-center gap-3 mb-3">
					<svg
						viewBox="0 0 44 36"
						class="w-10 h-8 shrink-0"
						fill="none"
						xmlns="http://www.w3.org/2000/svg"
						aria-hidden="true"
					>
						<defs>
							<linearGradient id="notan-wp-footer-grad" x1="22" y1="2" x2="22" y2="34" gradientUnits="userSpaceOnUse">
								<stop offset="0%" stop-color="#334155" />
								<stop offset="52%" stop-color="#22C55E" />
								<stop offset="100%" stop-color="#86EFAC" />
							</linearGradient>
						</defs>
						<path
							d="M12 24V13C12 7.477 16.477 3 22 3C27.523 3 32 7.477 32 13V24"
							stroke="url(#notan-wp-footer-grad)"
							stroke-width="6"
							stroke-linecap="round"
						/>
						<circle cx="22" cy="14" r="3.4" fill="url(#notan-wp-footer-grad)" />
						<path
							d="M6 21V31M13.5 23V31M30.5 23V31M38 21V31M6 26H38"
							stroke="#86EFAC"
							stroke-width="5"
							stroke-linecap="round"
						/>
					</svg>
					<div>
						<div class="text-mist-50 font-extrabold text-lg font-display tracking-wider leading-none">
							NOTAN <span class="font-sans text-base font-bold text-mist-200">| <?php bloginfo( 'name' ); ?></span>
						</div>
						<div class="text-[11px] font-display tracking-[0.22em] text-brand-300 mt-1">SINCE 2026</div>
					</div>
				</div>

				<p class="text-sm text-mist-200 leading-relaxed">
					<?php
					$desc = get_bloginfo( 'description' );
					echo esc_html( $desc ? $desc : 'باشگاه و آکادمی تخصصی نوتان (NOTAN)؛ تلفیق تمرینات حضوری بدنسازی و دو و میدانی، برنامه‌ریزی آنلاین و فروشگاه تجهیزات ورزشی.' );
					?>
				</p>

				<?php if ( $instagram || $telegram ) : ?>
					<div class="flex items-center gap-4 mt-4 text-xs font-semibold text-brand-300">
						<?php if ( $instagram ) : ?>
							<a href="<?php echo esc_url( $instagram ); ?>" target="_blank" rel="noopener noreferrer" class="hover:text-mist-50 transition-colors">
								<?php esc_html_e( 'اینستاگرام نوتان', 'notan' ); ?>
							</a>
						<?php endif; ?>
						<?php if ( $telegram ) : ?>
							<a href="<?php echo esc_url( $telegram ); ?>" target="_blank" rel="noopener noreferrer" class="hover:text-mist-50 transition-colors">
								<?php esc_html_e( 'کانال تلگرام', 'notan' ); ?>
							</a>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>

			<!-- ستون منوی فوتر (قابل تنظیم از نمایش -> فهرست‌ها) -->
			<div class="md:col-span-3">
				<h3 class="text-sm font-bold text-mist-50 mb-4"><?php esc_html_e( 'دسترسی سریع', 'notan' ); ?></h3>
				<?php
				if ( has_nav_menu( 'footer' ) ) {
					wp_nav_menu(
						array(
							'theme_location' => 'footer',
							'container'      => false,
							'menu_class'     => 'notan-footer-menu',
							'depth'          => 1,
						)
					);
				} else {
					?>
					<ul class="notan-footer-menu">
						<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'صفحه اصلی', 'notan' ); ?></a></li>
						<li><a href="<?php echo esc_url( function_exists( 'notan_get_courses_archive_url' ) ? notan_get_courses_archive_url() : home_url( '/courses/' ) ); ?>"><?php esc_html_e( 'کلاس‌ها و دوره‌های آکادمی', 'notan' ); ?></a></li>
						<li><a href="<?php echo esc_url( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' ) ); ?>"><?php esc_html_e( 'فروشگاه تجهیزات ورزشی', 'notan' ); ?></a></li>
						<?php
						$dash_base = function_exists( 'notan_academy_get_dashboard_url' ) ? notan_academy_get_dashboard_url() : notan_get_page_url_by_slug( 'dashboard', '/dashboard/' );
						?>
						<li><a href="<?php echo esc_url( $dash_base ); ?>"><?php esc_html_e( 'پنل تمرینی ورزشکار و مربی', 'notan' ); ?></a></li>
						<li><a href="<?php echo esc_url( add_query_arg( 'notan_renewal', '1', $dash_base ) ); ?>"><?php esc_html_e( 'تمدید اشتراک و سوابق مالی', 'notan' ); ?></a></li>
					</ul>
					<?php
				}
				?>
			</div>

			<!-- ستون اطلاعات تماس / ناحیه ویجت فوتر -->
			<div class="md:col-span-4">
				<h3 class="text-sm font-bold text-mist-50 mb-4"><?php esc_html_e( 'اطلاعات باشگاه مرکزی نوتان', 'notan' ); ?></h3>
				<ul class="space-y-2.5 text-sm text-mist-200" style="list-style:none; margin:0; padding:0;">
					<?php if ( $address ) : ?>
						<li><?php echo esc_html( $address ); ?></li>
					<?php endif; ?>
					<?php if ( $hours ) : ?>
						<li class="tabular-nums"><?php echo esc_html( $hours ); ?></li>
					<?php endif; ?>
					<?php if ( $phone ) : ?>
						<li class="tabular-nums"><?php echo esc_html( $phone ); ?></li>
					<?php endif; ?>
				</ul>
				<?php
				if ( is_active_sidebar( 'footer-widgets' ) ) :
					ob_start();
					dynamic_sidebar( 'footer-widgets' );
					$widget_html = trim( (string) ob_get_clean() );
					// نادیده‌گرفتن ویجت‌های پیش‌فرض انگلیسی وردپرس (Archives/Categories) در نصب تازه
					$is_wp_default_boilerplate = '' === $widget_html || ( false !== strpos( $widget_html, '>Archives<' ) && false !== strpos( $widget_html, '>Categories<' ) );
					if ( ! $is_wp_default_boilerplate ) :
						?>
						<div class="mt-6 pt-5 border-t border-ink-800 space-y-4">
							<?php echo $widget_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</div>
						<?php
					endif;
				endif;
				?>
			</div>
		</div>

		<div class="pt-6 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-mist-200">
			<p>&copy; <?php echo esc_html( gmdate( 'Y' ) ); ?> <?php bloginfo( 'name' ); ?> (NOTAN &middot; SINCE 2026). <?php esc_html_e( 'تمامی حقوق محفوظ است.', 'notan' ); ?></p>
			<p><?php esc_html_e( 'طراحی‌شده برای تمرین مستمر در باشگاه و پلتفرم آنلاین', 'notan' ); ?></p>
		</div>
	</div>
</footer>

<?php wp_footer(); ?>
</body>
</html>
