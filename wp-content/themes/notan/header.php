<?php
/**
 * Notan Theme Header Template (header.php)
 *
 * نوار بالایی آکادمی + هدر سفید مینیمال و یکپارچه مطابق طراحی رفرنس نوتان:
 * - نوار اطلاعاتی سبز تیره بالایی با لینک شبکه‌های اجتماعی
 * - لوگوی NOTAN SINCE 2026، منوی تک‌سطحی با نشانگر فعال سبز زمردی
 * - جستجوی سریع، اعلان‌ها، سبد خرید متصل به ووکامرس و دکمه ورود/پنل کاربری
 *
 * @package Notan
 * @since 3.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cart_count    = ( function_exists( 'WC' ) && WC()->cart ) ? WC()->cart->get_cart_contents_count() : 0;
$cart_url      = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/cart/' );
$shop_url      = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' );
$blog_url      = function_exists( 'notan_get_blog_archive_url' ) ? notan_get_blog_archive_url() : home_url( '/blog/' );
$courses_url   = function_exists( 'notan_get_courses_archive_url' ) ? notan_get_courses_archive_url() : home_url( '/courses/' );
$coaches_url   = function_exists( 'notan_academy_get_coaches_url' ) ? notan_academy_get_coaches_url() : home_url( '/coaches/' );
$dashboard_url = function_exists( 'notan_academy_get_dashboard_url' )
	? notan_academy_get_dashboard_url()
	: notan_get_page_url_by_slug( 'dashboard', '/dashboard/' );
$login_url     = function_exists( 'notan_academy_get_login_url' )
	? notan_academy_get_login_url()
	: notan_get_page_url_by_slug( 'login', '/login/' );
$current_user  = wp_get_current_user();

$instagram = get_theme_mod( 'notan_instagram', '' );
$telegram  = get_theme_mod( 'notan_telegram', '' );
$youtube   = get_theme_mod( 'notan_youtube', '' );

$unread_notif_count = 0;
if ( is_user_logged_in() && function_exists( 'notan_academy_container' ) ) {
	try {
		$c = notan_academy_container();
		if ( is_object( $c ) && method_exists( $c, 'has' ) && $c->has( 'notification_service' ) ) {
			$nd                 = $c->get( 'notification_service' )->get_user_notifications( get_current_user_id(), 5 );
			$unread_notif_count = (int) ( $nd['unread_count'] ?? 0 );
		}
	} catch ( \Throwable $e ) {
		$unread_notif_count = 0;
	}
}
$notif_target_url = is_user_logged_in() ? $dashboard_url . '#tab=notifications' : $login_url;
?>
<!doctype html>
<html <?php language_attributes(); ?> dir="rtl">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
	<?php wp_head(); ?>
</head>

<body <?php body_class( 'bg-mist-50 text-ink-700' ); ?>>
<?php wp_body_open(); ?>

<!-- نوار اطلاعاتی سبز تیره بالایی -->
<div class="notan-topbar">
	<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 notan-topbar-inner">
		<div class="truncate">
			<span><?php esc_html_e( 'آکادمی ورزشی نوتان', 'notan' ); ?></span>
			<span style="opacity:0.5;margin:0 6px;">|</span>
			<span><?php esc_html_e( 'تمرین علمی • تغذیه ورزشی • آموزش تخصصی • سبک زندگی سالم', 'notan' ); ?></span>
		</div>
		<div class="notan-topbar-socials shrink-0">
			<?php if ( $telegram ) : ?>
				<a href="<?php echo esc_url( $telegram ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'تلگرام نوتان', 'notan' ); ?>">
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 2L11 13"></path><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
				</a>
			<?php endif; ?>
			<?php if ( $instagram ) : ?>
				<a href="<?php echo esc_url( $instagram ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'اینستاگرام نوتان', 'notan' ); ?>">
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5"></rect><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"></path><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"></line></svg>
				</a>
			<?php endif; ?>
			<?php if ( $youtube ) : ?>
				<a href="<?php echo esc_url( $youtube ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php esc_attr_e( 'ویدیوهای نوتان', 'notan' ); ?>">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="4"></rect><polygon points="10 9 16 12 10 15 10 9"></polygon></svg>
				</a>
			<?php endif; ?>
		</div>
	</div>
</div>

<!-- هدر اصلی سفید -->
<header class="notan-site-header">
	<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 notan-header-inner">

		<!-- ۱. لوگوی NOTAN SINCE 2026 -->
		<div class="flex items-center shrink-0">
			<?php if ( has_custom_logo() ) : ?>
				<div class="notan-custom-logo-wrap">
					<?php the_custom_logo(); ?>
				</div>
			<?php else : ?>
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="notan-brand-lockup" aria-label="<?php esc_attr_e( 'صفحه اصلی نوتان', 'notan' ); ?>">
					<svg viewBox="0 0 46 36" class="w-10 h-8 shrink-0" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
						<path d="M12 25V13.5C12 7.701 16.701 3 22.5 3C28.299 3 33 7.701 33 13.5V25" stroke="#00A878" stroke-width="6" stroke-linecap="round"/>
						<circle cx="22.5" cy="14" r="3.2" fill="#063F35"/>
						<path d="M5 21V31M11.5 23V31M33.5 23V31M40 21V31M5 26H40" stroke="#063F35" stroke-width="4.5" stroke-linecap="round"/>
					</svg>
					<span class="notan-brand-wordmark">
						<span class="notan-brand-title">NOTAN</span>
						<span class="notan-brand-sub">SINCE 2026</span>
					</span>
				</a>
			<?php endif; ?>
		</div>

		<!-- ۲. منوی اصلی تک‌ردیفه -->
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
				$is_shop_active   = function_exists( 'is_woocommerce' ) && is_woocommerce();
				$is_course_active = ( function_exists( 'notan_is_course_archive_request' ) && notan_is_course_archive_request() ) || ( function_exists( 'notan_is_single_course_request' ) && notan_is_single_course_request() );
				$is_coach_active  = function_exists( 'notan_is_coach_directory_request' ) && notan_is_coach_directory_request();
				$is_dash_active   = function_exists( 'notan_is_dashboard_request' ) && notan_is_dashboard_request();
				$is_blog_active   = is_home() || is_singular( 'post' ) || is_category() || is_tag();
				$is_home_active   = is_front_page() && ! $is_coach_active && ! $is_course_active && ! $is_dash_active;
				?>
				<ul class="notan-nav-list">
					<li class="<?php echo $is_home_active ? 'current-menu-item' : ''; ?>"><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'خانه', 'notan' ); ?></a></li>
					<li class="<?php echo $is_course_active ? 'current-menu-item' : ''; ?>"><a href="<?php echo esc_url( $courses_url ); ?>"><?php esc_html_e( 'دوره‌ها', 'notan' ); ?></a></li>
					<li class="<?php echo $is_coach_active ? 'current-menu-item' : ''; ?>"><a href="<?php echo esc_url( $coaches_url ); ?>"><?php esc_html_e( 'مربیان', 'notan' ); ?></a></li>
					<li class="<?php echo $is_shop_active ? 'current-menu-item' : ''; ?>"><a href="<?php echo esc_url( $shop_url ); ?>"><?php esc_html_e( 'فروشگاه', 'notan' ); ?></a></li>
					<li class="<?php echo $is_blog_active ? 'current-menu-item' : ''; ?>"><a href="<?php echo esc_url( $blog_url ); ?>"><?php esc_html_e( 'مجله', 'notan' ); ?></a></li>
					<li class="<?php echo $is_dash_active ? 'current-menu-item' : ''; ?>"><a href="<?php echo esc_url( $dashboard_url ); ?>"><?php esc_html_e( 'پنل آکادمی', 'notan' ); ?></a></li>
				</ul>
				<?php
			}
			?>
		</nav>

		<!-- ۳. جستجو، اعلان، سبد خرید و دکمه ورود/پنل -->
		<div class="flex items-center gap-2 shrink-0">
			<button
				type="button"
				id="notan-header-search-toggle"
				class="notan-header-icon-btn"
				aria-expanded="false"
				aria-controls="notan-header-search-bar"
				aria-label="<?php esc_attr_e( 'جستجو در سایت', 'notan' ); ?>"
			>
				<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
					<circle cx="11" cy="11" r="8"></circle>
					<line x1="21" y1="21" x2="16.65" y2="16.65"></line>
				</svg>
			</button>

			<a
				href="<?php echo esc_url( $notif_target_url ); ?>"
				class="notan-header-icon-btn"
				aria-label="<?php esc_attr_e( 'اعلان‌ها', 'notan' ); ?>"
			>
				<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
					<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
					<path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
				</svg>
				<?php if ( $unread_notif_count > 0 ) : ?>
					<span class="notan-notif-dot" aria-hidden="true"></span>
				<?php endif; ?>
			</a>

			<a
				href="<?php echo esc_url( $cart_url ); ?>"
				class="notan-header-icon-btn"
				aria-label="<?php esc_attr_e( 'مشاهده سبد خرید', 'notan' ); ?>"
			>
				<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
					<circle cx="9" cy="21" r="1"></circle>
					<circle cx="20" cy="21" r="1"></circle>
					<path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
				</svg>
				<span id="notan-header-cart-count" class="notan-cart-pill-count tabular-nums">
					<?php echo esc_html( function_exists( 'notan_persian_digits' ) ? notan_persian_digits( $cart_count ) : $cart_count ); ?>
				</span>
			</a>

			<div class="hidden sm:flex items-center gap-2">
				<?php if ( is_user_logged_in() ) : ?>
					<a href="<?php echo esc_url( $dashboard_url ); ?>" class="notan-header-auth-cta">
						<?php echo get_avatar( $current_user->ID, 22, '', $current_user->display_name, array( 'class' => 'notan-header-avatar' ) ); ?>
						<span><?php echo esc_html( $current_user->display_name ); ?></span>
					</a>
					<a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>" class="h-10 px-3 rounded-lg border border-mist-200 hover:bg-mist-100 text-ink-700 text-xs font-semibold inline-flex items-center whitespace-nowrap shrink-0">
						<?php esc_html_e( 'خروج', 'notan' ); ?>
					</a>
				<?php else : ?>
					<a href="<?php echo esc_url( $login_url ); ?>" class="notan-header-auth-cta">
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
							<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
							<circle cx="12" cy="7" r="4"></circle>
						</svg>
						<span><?php esc_html_e( 'ورود / ثبت‌نام', 'notan' ); ?></span>
					</a>
				<?php endif; ?>
			</div>

			<button
				type="button"
				id="notan-mobile-toggle"
				aria-expanded="false"
				aria-controls="notan-mobile-menu"
				aria-label="<?php esc_attr_e( 'باز کردن منو', 'notan' ); ?>"
				class="lg:hidden notan-header-icon-btn"
			>
				<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
					<line x1="3" y1="6" x2="21" y2="6"></line>
					<line x1="3" y1="12" x2="21" y2="12"></line>
					<line x1="3" y1="18" x2="21" y2="18"></line>
				</svg>
			</button>
		</div>
	</div>

	<!-- نوار جستجوی بازشونده هدر -->
	<div id="notan-header-search-bar" class="hidden notan-search-bar-drop">
		<div class="max-w-3xl mx-auto px-4">
			<form method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" class="flex items-center gap-2">
				<input
					type="search"
					name="s"
					value="<?php echo esc_attr( get_search_query() ); ?>"
					placeholder="<?php esc_attr_e( 'جستجو در دوره‌ها، مقالات مجله یا محصولات فروشگاه...', 'notan' ); ?>"
					class="notan-input flex-1"
				/>
				<button type="submit" class="notan-btn-primary shrink-0"><?php esc_html_e( 'جستجو', 'notan' ); ?></button>
			</form>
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
				<li><a href="<?php echo esc_url( $courses_url ); ?>"><?php esc_html_e( 'دوره‌ها و کلاس‌ها', 'notan' ); ?></a></li>
				<li><a href="<?php echo esc_url( $coaches_url ); ?>"><?php esc_html_e( 'مربیان آکادمی', 'notan' ); ?></a></li>
				<li><a href="<?php echo esc_url( $shop_url ); ?>"><?php esc_html_e( 'فروشگاه تجهیزات', 'notan' ); ?></a></li>
				<li><a href="<?php echo esc_url( $blog_url ); ?>"><?php esc_html_e( 'مجله سلامت و ورزش', 'notan' ); ?></a></li>
				<li><a href="<?php echo esc_url( $dashboard_url ); ?>"><?php esc_html_e( 'پنل آکادمی', 'notan' ); ?></a></li>
			</ul>
			<?php
		}
		?>
		<div class="pt-3 border-t border-mist-200 flex gap-2">
			<?php if ( is_user_logged_in() ) : ?>
				<a href="<?php echo esc_url( $dashboard_url ); ?>" class="notan-btn-primary flex-1">
					<?php esc_html_e( 'ورود به پنل کاربری', 'notan' ); ?>
				</a>
				<a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>" class="h-11 px-4 rounded-lg border border-mist-200 text-ink-700 text-xs font-bold inline-flex items-center">
					<?php esc_html_e( 'خروج', 'notan' ); ?>
				</a>
			<?php else : ?>
				<a href="<?php echo esc_url( $login_url ); ?>" class="notan-btn-primary w-full">
					<?php esc_html_e( 'ورود / ثبت‌نام', 'notan' ); ?>
				</a>
			<?php endif; ?>
		</div>
	</div>
</header>

<main class="notan-site-main">
