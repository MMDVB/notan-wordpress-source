<?php
/**
 * Notan Theme Footer Template (footer.php)
 *
 * فوتر ۵ ستونه سبز تیره عمیق مطابق رفرنس ۲:
 * - معرفی برند NOTAN SINCE 2026
 * - لینک‌های فروشگاه و دوره‌های آکادمی
 * - دسترسی سریع و اطلاعات تماس واقعی از Customizer
 * - فرم عضویت در خبرنامه متصل به AJAX واقعی وردپرس
 *
 * @package Notan
 * @since 3.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$address     = get_theme_mod( 'notan_address', 'تهران، بلوار ورزش، مجموعه تخصصی نوتان، پلاک ۲۴' );
$phone       = get_theme_mod( 'notan_phone', '۰۲۱-۸۸۴۵۱۲۹۰' );
$email       = get_theme_mod( 'notan_email', 'info@notan.academy' );
$instagram   = get_theme_mod( 'notan_instagram', '' );
$telegram    = get_theme_mod( 'notan_telegram', '' );
$youtube     = get_theme_mod( 'notan_youtube', '' );
$shop_url    = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' );
$courses_url = function_exists( 'notan_get_courses_archive_url' ) ? notan_get_courses_archive_url() : home_url( '/courses/' );
$coaches_url = function_exists( 'notan_academy_get_coaches_url' ) ? notan_academy_get_coaches_url() : home_url( '/coaches/' );
$blog_url    = function_exists( 'notan_get_blog_archive_url' ) ? notan_get_blog_archive_url() : home_url( '/blog/' );
$dash_url    = function_exists( 'notan_academy_get_dashboard_url' ) ? notan_academy_get_dashboard_url() : notan_get_page_url_by_slug( 'dashboard', '/dashboard/' );

$wc_cats = array();
if ( taxonomy_exists( 'product_cat' ) ) {
	$default_cat = absint( get_option( 'default_product_cat', 0 ) );
	$terms       = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
			'number'     => 4,
			'exclude'    => $default_cat > 0 ? array( $default_cat ) : array(),
		)
	);
	if ( ! is_wp_error( $terms ) && is_array( $terms ) ) {
		$wc_cats = $terms;
	}
}
?>
</main>

<footer class="notan-footer">
	<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
		<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-8 pb-10 border-b border-ink-800">

			<!-- ستون ۱: معرفی برند NOTAN -->
			<div class="lg:col-span-3">
				<div class="flex items-center gap-3 mb-4">
					<svg viewBox="0 0 46 36" class="w-10 h-8 shrink-0" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
						<path d="M12 25V13.5C12 7.701 16.701 3 22.5 3C28.299 3 33 7.701 33 13.5V25" stroke="#19C99A" stroke-width="6" stroke-linecap="round"/>
						<circle cx="22.5" cy="14" r="3.2" fill="#FFFFFF"/>
						<path d="M5 21V31M11.5 23V31M33.5 23V31M40 21V31M5 26H40" stroke="#FFFFFF" stroke-width="4.5" stroke-linecap="round"/>
					</svg>
					<div>
						<div class="text-white font-extrabold text-xl font-display tracking-wider leading-none">NOTAN</div>
						<div class="text-[11px] font-display tracking-[0.22em] text-brand-400 mt-1">SINCE 2026</div>
					</div>
				</div>
				<div class="text-sm font-bold text-white mb-2"><?php esc_html_e( 'آکادمی ورزشی نوتان', 'notan' ); ?></div>
				<p class="text-xs text-mist-200 leading-relaxed">
					<?php
					$desc = get_bloginfo( 'description' );
					echo esc_html( $desc ? $desc : __( 'مرجع تخصصی تمرین علمی، تغذیه ورزشی، دوره‌های آموزشی و تجهیزات حرفه‌ای تمرین.', 'notan' ) );
					?>
				</p>
			</div>

			<!-- ستون ۲: فروشگاه -->
			<div class="lg:col-span-2">
				<h3 class="text-sm font-bold text-white mb-4"><?php esc_html_e( 'فروشگاه', 'notan' ); ?></h3>
				<ul class="notan-footer-menu">
					<?php if ( ! empty( $wc_cats ) ) : ?>
						<?php foreach ( $wc_cats as $cat ) : ?>
							<li><a href="<?php echo esc_url( get_term_link( $cat ) ); ?>"><?php echo esc_html( $cat->name ); ?></a></li>
						<?php endforeach; ?>
					<?php else : ?>
						<li><a href="<?php echo esc_url( $shop_url ); ?>"><?php esc_html_e( 'مکمل‌های ورزشی', 'notan' ); ?></a></li>
						<li><a href="<?php echo esc_url( $shop_url ); ?>"><?php esc_html_e( 'پوشاک ورزشی', 'notan' ); ?></a></li>
						<li><a href="<?php echo esc_url( $shop_url ); ?>"><?php esc_html_e( 'تجهیزات تمرین', 'notan' ); ?></a></li>
						<li><a href="<?php echo esc_url( $shop_url ); ?>"><?php esc_html_e( 'لوازم جانبی', 'notan' ); ?></a></li>
					<?php endif; ?>
				</ul>
			</div>

			<!-- ستون ۳: دوره‌ها -->
			<div class="lg:col-span-2">
				<h3 class="text-sm font-bold text-white mb-4"><?php esc_html_e( 'دوره‌ها', 'notan' ); ?></h3>
				<ul class="notan-footer-menu">
					<li><a href="<?php echo esc_url( add_query_arg( 'course_cat', 'strength', $courses_url ) ); ?>"><?php esc_html_e( 'بدنسازی و قدرت', 'notan' ); ?></a></li>
					<li><a href="<?php echo esc_url( add_query_arg( 'course_cat', 'fitness', $courses_url ) ); ?>"><?php esc_html_e( 'تناسب اندام', 'notan' ); ?></a></li>
					<li><a href="<?php echo esc_url( add_query_arg( 'course_cat', 'nutrition', $courses_url ) ); ?>"><?php esc_html_e( 'تغذیه ورزشی', 'notan' ); ?></a></li>
					<li><a href="<?php echo esc_url( $courses_url ); ?>"><?php esc_html_e( 'همه دوره‌های آکادمی', 'notan' ); ?></a></li>
				</ul>
			</div>

			<!-- ستون ۴: دسترسی سریع -->
			<div class="lg:col-span-2">
				<h3 class="text-sm font-bold text-white mb-4"><?php esc_html_e( 'دسترسی سریع', 'notan' ); ?></h3>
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
						<li><a href="<?php echo esc_url( $coaches_url ); ?>"><?php esc_html_e( 'کادر مربیان نوتان', 'notan' ); ?></a></li>
						<li><a href="<?php echo esc_url( $blog_url ); ?>"><?php esc_html_e( 'مجله سلامت و ورزش', 'notan' ); ?></a></li>
						<li><a href="<?php echo esc_url( $dash_url ); ?>"><?php esc_html_e( 'پنل ورزشکار و مربی', 'notan' ); ?></a></li>
						<li><a href="<?php echo esc_url( add_query_arg( 'notan_renewal', '1', $dash_url ) ); ?>"><?php esc_html_e( 'تمدید اشتراک', 'notan' ); ?></a></li>
					</ul>
					<?php
				}
				?>
			</div>

			<!-- ستون ۵: تماس و خبرنامه -->
			<div class="lg:col-span-3 space-y-4">
				<div>
					<h3 class="text-sm font-bold text-white mb-3"><?php esc_html_e( 'تماس با ما', 'notan' ); ?></h3>
					<ul class="space-y-2 text-xs text-mist-200" style="list-style:none;margin:0;padding:0;">
						<?php if ( $phone ) : ?>
							<li class="flex items-center gap-2 tabular-nums">
								<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#19C99A" stroke-width="2" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
								<span><?php echo esc_html( function_exists( 'notan_persian_digits' ) ? notan_persian_digits( $phone ) : $phone ); ?></span>
							</li>
						<?php endif; ?>
						<?php if ( $email ) : ?>
							<li class="flex items-center gap-2">
								<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#19C99A" stroke-width="2" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
								<span dir="ltr"><?php echo esc_html( $email ); ?></span>
							</li>
						<?php endif; ?>
						<?php if ( $address ) : ?>
							<li class="flex items-start gap-2">
								<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#19C99A" stroke-width="2" style="margin-top:3px;flex-shrink:0;" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
								<span><?php echo esc_html( $address ); ?></span>
							</li>
						<?php endif; ?>
					</ul>
				</div>

				<div>
					<h4 class="text-xs font-bold text-white mb-2"><?php esc_html_e( 'عضویت در خبرنامه', 'notan' ); ?></h4>
					<form
						id="notan-footer-newsletter"
						class="notan-newsletter-form"
						data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
						data-nonce="<?php echo esc_attr( wp_create_nonce( 'notan_newsletter_nonce' ) ); ?>"
					>
						<input type="email" name="email" required placeholder="<?php esc_attr_e( 'ایمیل شما...', 'notan' ); ?>" aria-label="<?php esc_attr_e( 'ایمیل عضویت در خبرنامه', 'notan' ); ?>" />
						<button type="submit" class="notan-newsletter-submit" aria-label="<?php esc_attr_e( 'ثبت ایمیل', 'notan' ); ?>">
							<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
						</button>
					</form>
					<div id="notan-footer-newsletter-msg" class="text-[11px] mt-1.5 text-brand-300" style="display:none;"></div>
				</div>
			</div>
		</div>

		<?php
		if ( is_active_sidebar( 'footer-widgets' ) ) :
			ob_start();
			dynamic_sidebar( 'footer-widgets' );
			$widget_html               = trim( (string) ob_get_clean() );
			$is_wp_default_boilerplate = '' === $widget_html || ( false !== strpos( $widget_html, '>Archives<' ) && false !== strpos( $widget_html, '>Categories<' ) );
			if ( ! $is_wp_default_boilerplate ) :
				?>
				<div class="py-6 border-b border-ink-800 grid grid-cols-1 md:grid-cols-3 gap-6 text-xs">
					<?php echo $widget_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
				<?php
			endif;
		endif;
		?>

		<div class="pt-6 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-mist-200">
			<p class="tabular-nums">
				<?php
				echo esc_html(
					sprintf(
						__( 'کلیه حقوق این وب‌سایت برای آکادمی ورزشی %s محفوظ است.', 'notan' ),
						get_bloginfo( 'name' ) . ' (NOTAN · SINCE 2026)'
					)
				);
				?>
			</p>
			<div class="notan-topbar-socials">
				<?php if ( $telegram ) : ?>
					<a href="<?php echo esc_url( $telegram ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'تلگرام', 'notan' ); ?>">
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 2L11 13"></path><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
					</a>
				<?php endif; ?>
				<?php if ( $instagram ) : ?>
					<a href="<?php echo esc_url( $instagram ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'اینستاگرام', 'notan' ); ?>">
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5"></rect><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"></path><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"></line></svg>
					</a>
				<?php endif; ?>
				<?php if ( $youtube ) : ?>
					<a href="<?php echo esc_url( $youtube ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'ویدیو', 'notan' ); ?>">
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="4"></rect><polygon points="10 9 16 12 10 15 10 9"></polygon></svg>
					</a>
				<?php endif; ?>
			</div>
		</div>
	</div>
</footer>

<?php wp_footer(); ?>
</body>
</html>
