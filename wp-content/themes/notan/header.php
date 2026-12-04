<?php
/**
 * Notan Theme Header Template (header.php)
 *
 * این فایل بخش <head> و نوار ناوبری بالای سایت را رندر می‌کند:
 * - نمایش لوگوی قابل تنظیم از بخش سفارشی‌سازی وردپرس (the_custom_logo) یا لوگوی پیش‌فرض SVG نوتان
 * - رندر منوی اصلی ثبت‌شده با wp_nav_menu (موقعیت primary)
 * - نمایش آیکون سبد خرید متصل به ووکامرس همراه با تعداد اقلام زنده
 * - دکمه ورود یا ورود به پنل کاربری بر اساس وضعیت لاگین کاربر در وردپرس
 *
 * @package Notan
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cart_count     = ( function_exists( 'WC' ) && WC()->cart ) ? WC()->cart->get_cart_contents_count() : 0;
$cart_url       = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/cart/' );
$dashboard_url  = function_exists( 'notan_academy_get_dashboard_url' )
	? notan_academy_get_dashboard_url()
	: notan_get_page_url_by_slug( 'dashboard', '/dashboard/' );
$login_url      = notan_get_page_url_by_slug( 'login', '/login/' );
$current_user   = wp_get_current_user();
?>
<!doctype html>
<html <?php language_attributes(); ?> dir="rtl">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
	<?php wp_head(); ?>
</head>

<body <?php body_class( 'bg-mist-50 text-ink-800' ); ?>>
<?php wp_body_open(); ?>

<header class="sticky top-0 z-40 bg-white/95 backdrop-blur border-b border-mist-200">
	<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-6">

		<!-- ناحیه ۱: لوگوی برند نوتان (قابل تغییر از تنظیمات قالب Customizer) -->
		<div class="flex items-center shrink-0">
			<?php if ( has_custom_logo() ) : ?>
				<div class="notan-custom-logo-wrap">
					<?php the_custom_logo(); ?>
				</div>
			<?php else : ?>
				<a
					href="<?php echo esc_url( home_url( '/' ) ); ?>"
					class="flex items-center gap-2.5 text-ink-900 font-extrabold text-lg tracking-tight whitespace-nowrap shrink-0"
					aria-label="<?php esc_attr_e( 'صفحه اصلی نوتان', 'notan' ); ?>"
				>
					<svg
						viewBox="0 0 44 36"
						class="w-9 h-7 shrink-0"
						fill="none"
						xmlns="http://www.w3.org/2000/svg"
						aria-hidden="true"
					>
						<defs>
							<linearGradient id="notan-wp-header-grad" x1="22" y1="2" x2="22" y2="34" gradientUnits="userSpaceOnUse">
								<stop offset="0%" stop-color="#0F172A" />
								<stop offset="52%" stop-color="#15803D" />
								<stop offset="100%" stop-color="#86EFAC" />
							</linearGradient>
						</defs>
						<path
							d="M12 24V13C12 7.477 16.477 3 22 3C27.523 3 32 7.477 32 13V24"
							stroke="url(#notan-wp-header-grad)"
							stroke-width="6"
							stroke-linecap="round"
						/>
						<circle cx="22" cy="14" r="3.4" fill="url(#notan-wp-header-grad)" />
						<path
							d="M6 21V31M13.5 23V31M30.5 23V31M38 21V31M6 26H38"
							stroke="#86EFAC"
							stroke-width="5"
							stroke-linecap="round"
						/>
					</svg>
					<span class="font-display tracking-wider text-ink-900">NOTAN</span>
					<span class="text-xs font-bold text-ink-600 hidden sm:inline">| <?php bloginfo( 'name' ); ?></span>
				</a>
			<?php endif; ?>
		</div>

		<!-- ناحیه ۲: منوی اصلی وردپرس -->
		<nav class="hidden lg:flex items-center" aria-label="<?php esc_attr_e( 'منوی اصلی', 'notan' ); ?>">
			<?php
			if ( has_nav_menu( 'primary' ) ) {
				wp_nav_menu(
					array(
						'theme_location' => 'primary',
						'container'      => false,
						'menu_class'     => 'notan-nav-list',
						'depth'          => 1,
					)
				);
			} else {
				?>
				<ul class="notan-nav-list">
					<li class="<?php echo ( is_front_page() && ! ( function_exists( 'notan_is_coach_directory_request' ) && notan_is_coach_directory_request() ) ) ? 'current-menu-item' : ''; ?>"><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'خانه', 'notan' ); ?></a></li>
					<li class="<?php echo ( ( function_exists( 'notan_is_course_archive_request' ) && notan_is_course_archive_request() ) || ( function_exists( 'notan_is_single_course_request' ) && notan_is_single_course_request() ) ) ? 'current-menu-item' : ''; ?>"><a href="<?php echo esc_url( function_exists( 'notan_get_courses_archive_url' ) ? notan_get_courses_archive_url() : home_url( '/courses/' ) ); ?>"><?php esc_html_e( 'کلاس‌ها و دوره‌ها', 'notan' ); ?></a></li>
					<li class="<?php echo ( function_exists( 'notan_is_coach_directory_request' ) && notan_is_coach_directory_request() ) ? 'current-menu-item' : ''; ?>"><a href="<?php echo esc_url( function_exists( 'notan_academy_get_coaches_url' ) ? notan_academy_get_coaches_url() : home_url( '/coaches/' ) ); ?>"><?php esc_html_e( 'مربیان', 'notan' ); ?></a></li>
					<li class="<?php echo ( function_exists( 'is_woocommerce' ) && is_woocommerce() ) ? 'current-menu-item' : ''; ?>"><a href="<?php echo esc_url( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' ) ); ?>"><?php esc_html_e( 'فروشگاه تجهیزات', 'notan' ); ?></a></li>
					<li class="<?php echo ( function_exists( 'notan_is_dashboard_request' ) && notan_is_dashboard_request() ) ? 'current-menu-item' : ''; ?>"><a href="<?php echo esc_url( $dashboard_url ); ?>"><?php esc_html_e( 'پنل آکادمی', 'notan' ); ?></a></li>
				</ul>
				<?php
			}
			?>
		</nav>

		<!-- ناحیه ۳: سبد خرید ووکامرس + دکمه ورود/پنل کاربری -->
		<div class="flex items-center gap-3 shrink-0">
			<a
				href="<?php echo esc_url( $cart_url ); ?>"
				class="relative h-10 px-3 rounded-lg border border-mist-200 bg-mist-50 hover:bg-mist-100 text-ink-800 flex items-center gap-2 transition-colors whitespace-nowrap shrink-0"
				aria-label="<?php esc_attr_e( 'مشاهده سبد خرید', 'notan' ); ?>"
			>
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
					<path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path>
					<line x1="3" y1="6" x2="21" y2="6"></line>
					<path d="M16 10a4 4 0 0 1-8 0"></path>
				</svg>
				<span id="notan-header-cart-count" class="text-xs font-bold tabular-nums text-brand-600">
					<?php echo esc_html( $cart_count ); ?>
				</span>
			</a>

			<div class="hidden sm:flex items-center gap-2">
				<?php if ( is_user_logged_in() ) : ?>
					<a
						href="<?php echo esc_url( $dashboard_url ); ?>"
						class="h-10 px-3 rounded-lg bg-ink-900 hover:bg-ink-800 text-mist-50 text-xs font-semibold transition-colors inline-flex items-center gap-2 whitespace-nowrap shrink-0"
					>
						<?php echo get_avatar( $current_user->ID, 24, '', $current_user->display_name, array( 'class' => 'notan-header-avatar' ) ); ?>
						<span><?php echo esc_html( $current_user->display_name ); ?></span>
					</a>
					<a
						href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"
						class="h-10 px-3 rounded-lg border border-mist-200 hover:bg-mist-100 text-ink-700 text-xs font-semibold inline-flex items-center whitespace-nowrap shrink-0"
					>
						<?php esc_html_e( 'خروج', 'notan' ); ?>
					</a>
				<?php else : ?>
					<a
						href="<?php echo esc_url( $login_url ); ?>"
						class="h-10 px-5 rounded-lg bg-brand-600 hover:bg-brand-700 text-white text-xs sm:text-sm font-semibold transition-colors inline-flex items-center whitespace-nowrap shrink-0"
					>
						<?php esc_html_e( 'ورود / ثبت‌نام', 'notan' ); ?>
					</a>
				<?php endif; ?>
			</div>

			<!-- دکمه منوی موبایل -->
			<button
				type="button"
				id="notan-mobile-toggle"
				aria-expanded="false"
				aria-controls="notan-mobile-menu"
				aria-label="<?php esc_attr_e( 'باز کردن منو', 'notan' ); ?>"
				class="lg:hidden w-10 h-10 rounded-lg border border-mist-200 text-ink-800 hover:bg-mist-100 flex items-center justify-center cursor-pointer"
			>
				<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
					<line x1="3" y1="6" x2="21" y2="6"></line>
					<line x1="3" y1="12" x2="21" y2="12"></line>
					<line x1="3" y1="18" x2="21" y2="18"></line>
				</svg>
			</button>
		</div>
	</div>

	<!-- منوی کشویی موبایل -->
	<div id="notan-mobile-menu" class="hidden lg:hidden bg-white border-t border-mist-200 px-4 py-4 space-y-3">
		<?php
		if ( has_nav_menu( 'primary' ) ) {
			wp_nav_menu(
				array(
					'theme_location' => 'primary',
					'container'      => false,
					'menu_class'     => 'notan-mobile-nav-list',
					'depth'          => 1,
				)
			);
		} else {
			?>
			<ul class="notan-mobile-nav-list">
				<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'خانه', 'notan' ); ?></a></li>
				<li><a href="<?php echo esc_url( function_exists( 'notan_get_courses_archive_url' ) ? notan_get_courses_archive_url() : home_url( '/courses/' ) ); ?>"><?php esc_html_e( 'کلاس‌ها و دوره‌ها', 'notan' ); ?></a></li>
				<li><a href="<?php echo esc_url( function_exists( 'notan_academy_get_coaches_url' ) ? notan_academy_get_coaches_url() : home_url( '/coaches/' ) ); ?>"><?php esc_html_e( 'مربیان', 'notan' ); ?></a></li>
				<li><a href="<?php echo esc_url( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' ) ); ?>"><?php esc_html_e( 'فروشگاه تجهیزات', 'notan' ); ?></a></li>
				<li><a href="<?php echo esc_url( $dashboard_url ); ?>"><?php esc_html_e( 'پنل آکادمی', 'notan' ); ?></a></li>
			</ul>
			<?php
		}
		?>
		<div class="pt-3 border-t border-mist-200">
			<?php if ( is_user_logged_in() ) : ?>
				<a
					href="<?php echo esc_url( $dashboard_url ); ?>"
					class="notan-btn-primary w-full"
				>
					<?php esc_html_e( 'ورود به پنل کاربری', 'notan' ); ?>
				</a>
			<?php else : ?>
				<a
					href="<?php echo esc_url( $login_url ); ?>"
					class="notan-btn-primary w-full"
				>
					<?php esc_html_e( 'ورود / ثبت‌نام', 'notan' ); ?>
				</a>
			<?php endif; ?>
		</div>
	</div>
</header>

<main class="notan-site-main">
