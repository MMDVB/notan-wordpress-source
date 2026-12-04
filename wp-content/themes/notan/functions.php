<?php
/**
 * Notan Theme Functions and Definitions (Decoupled Pure Presentation Layer — Phase 6)
 *
 * این فایل هسته لایه نمایشی قالب کلاسیک نوتان (NOTAN) است:
 * ۱. فعال‌سازی امکانات استاندارد وردپرس و پشتیبانی از ووکامرس
 * ۲. ثبت منوهای ناوبری بالا و فوتر و ناحیه ویجت فوتر
 * ۳. بارگذاری امن فایل‌های CSS/JS قالب بدون وابستگی به CDN خارجی
 * ۴. واگذاری کامل منطق کسب‌وکار، دیتابیس، احراز هویت، داشبوردها و مربیان به افزونه Notan Academy
 * ۵. نگهداری ماژول‌های قدیمی فقط به‌عنوان Fallback در زمان غیرفعال بودن موقت افزونه
 *
 * @package Notan
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NOTAN_THEME_VERSION', '3.0.0' );

/**
 * تشخیص فعال بودن افزونه مستقل مدیریت آکادمی نوتان (Notan Academy).
 *
 * @return bool
 */
function notan_is_plugin_active() {
	return function_exists( 'notan_academy_is_active' ) && notan_academy_is_active();
}

// توابع نمایشی تبدیل تاریخ شمسی و ارقام فارسی
require_once get_template_directory() . '/includes/helpers/jalali.php';

// در زمان فعال بودن افزونه Notan Academy، تمام منطق دیتابیس، عضویت، پنل‌ها و مدیریت بر عهده افزونه است.
if ( ! notan_is_plugin_active() ) {
	require_once get_template_directory() . '/includes/database/schema.php';
	require_once get_template_directory() . '/includes/dashboard/membership.php';
	require_once get_template_directory() . '/includes/integrations/woocommerce.php';
	require_once get_template_directory() . '/includes/dashboard/training-programs.php';
	require_once get_template_directory() . '/includes/dashboard/dashboard-controller.php';
	if ( is_admin() ) {
		require_once get_template_directory() . '/includes/admin/training-admin.php';
	}
}

/**
 * ۱. راه‌اندازی قابلیت‌های پایه قالب و ثبت منوها
 */
function notan_setup() {
	load_theme_textdomain( 'notan', get_template_directory() . '/languages' );

	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_image_size( 'notan-card', 800, 600, true );
	add_image_size( 'notan-hero', 1280, 720, true );

	add_theme_support(
		'custom-logo',
		array(
			'height'      => 72,
			'width'       => 220,
			'flex-height' => true,
			'flex-width'  => true,
		)
	);

	add_theme_support(
		'html5',
		array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' )
	);

	// پشتیبانی کامل از ووکامرس (فروشگاه تجهیزات ورزشی)
	add_theme_support( 'woocommerce' );
	add_theme_support( 'wc-product-gallery-zoom' );
	add_theme_support( 'wc-product-gallery-lightbox' );
	add_theme_support( 'wc-product-gallery-slider' );

	// ثبت منوهای اصلی هدر و فوتر
	register_nav_menus(
		array(
			'primary' => __( 'منوی اصلی بالای صفحه (Header)', 'notan' ),
			'footer'  => __( 'منوی دسترسی سریع فوتر (Footer)', 'notan' ),
		)
	);
}
add_action( 'after_setup_theme', 'notan_setup' );

/**
 * ۲. بارگذاری استایل‌ها و اسکریپت‌های قالب بدون وابستگی به CDN خارجی
 */
function notan_enqueue_assets() {
	$fonts_path = get_template_directory() . '/assets/css/fonts.css';
	$style_path = get_stylesheet_directory() . '/style.css';
	wp_enqueue_style(
		'notan-fonts',
		get_template_directory_uri() . '/assets/css/fonts.css',
		array(),
		file_exists( $fonts_path ) ? (string) filemtime( $fonts_path ) : NOTAN_THEME_VERSION
	);

	wp_enqueue_style(
		'notan-style',
		get_stylesheet_uri(),
		array( 'notan-fonts' ),
		file_exists( $style_path ) ? (string) filemtime( $style_path ) : NOTAN_THEME_VERSION
	);

	wp_enqueue_script(
		'notan-theme-js',
		get_template_directory_uri() . '/assets/js/notan-theme.js',
		array(),
		NOTAN_THEME_VERSION,
		true
	);
}
add_action( 'wp_enqueue_scripts', 'notan_enqueue_assets', 99 );

/**
 * ۳. ثبت ناحیه ویجت در فوتر برای مدیریت اطلاعات و لینک‌ها از پنل ادمین
 */
function notan_widgets_init() {
	register_sidebar(
		array(
			'name'          => __( 'ستون اطلاعات فوتر نوتان', 'notan' ),
			'id'            => 'footer-widgets',
			'description'   => __( 'ابزارک‌های اطلاعات تماس یا لینک‌های اضافی در فوتر قالب.', 'notan' ),
			'before_widget' => '<div id="%1$s" class="notan-widget %2$s">',
			'after_widget'  => '</div>',
			'before_title'  => '<h3 class="text-sm font-bold text-mist-50 mb-4">',
			'after_title'   => '</h3>',
		)
	);
}
add_action( 'widgets_init', 'notan_widgets_init' );

/**
 * ۴. تنظیمات سفارشی‌سازی قالب (Customizer) برای اطلاعات تماس، شبکه‌های اجتماعی و متن Hero
 */
function notan_customize_register( $wp_customize ) {
	$wp_customize->add_section(
		'notan_club_settings',
		array(
			'title'    => __( 'تنظیمات باشگاه نوتان (NOTAN)', 'notan' ),
			'priority' => 30,
		)
	);

	$fields = array(
		'notan_hero_badge' => array(
			'label'   => __( 'برچسب بالای Hero', 'notan' ),
			'default' => 'نوتان (NOTAN · SINCE 2026) — باشگاه و آکادمی بدنسازی و دو و میدانی',
		),
		'notan_hero_title' => array(
			'label'   => __( 'تیتر اصلی بخش Hero', 'notan' ),
			'default' => 'تمرین علمی، رکورد واقعی؛ در سالن باشگاه یا هر کجای ایران',
		),
		'notan_hero_desc'  => array(
			'label'   => __( 'توضیح بخش Hero', 'notan' ),
			'default' => 'آکادمی نوتان (NOTAN) تمرینات حضوری زیر نظر مربیان رسمی فدراسیون را با پلتفرم آنلاین برنامه‌ریزی ماهانه، ویدئوی اصلاح تکنیک و گزارش‌گیری هفتگی ترکیب کرده است.',
		),
		'notan_address'    => array(
			'label'   => __( 'آدرس باشگاه (فوتر)', 'notan' ),
			'default' => 'تهران، بلوار ورزش، مجموعه تخصصی نوتان (NOTAN)، پلاک ۲۴',
		),
		'notan_hours'      => array(
			'label'   => __( 'ساعات کاری باشگاه', 'notan' ),
			'default' => 'شنبه تا پنج‌شنبه: ۰۶:۰۰ الی ۲۳:۰۰ | جمعه: ۰۸:۰۰ الی ۱۸:۰۰',
		),
		'notan_phone'      => array(
			'label'   => __( 'شماره تماس باشگاه', 'notan' ),
			'default' => '۰۲۱-۸۸۴۵۱۲۹۰',
		),
		'notan_instagram'  => array(
			'label'   => __( 'لینک اینستاگرام', 'notan' ),
			'default' => '',
		),
		'notan_telegram'   => array(
			'label'   => __( 'لینک تلگرام', 'notan' ),
			'default' => '',
		),
		'notan_youtube'    => array(
			'label'   => __( 'لینک یوتیوب / آپارات', 'notan' ),
			'default' => '',
		),
		'notan_email'      => array(
			'label'   => __( 'ایمیل تماس آکادمی (فوتر)', 'notan' ),
			'default' => 'info@notan.academy',
		),
	);

	foreach ( $fields as $setting_id => $meta ) {
		$sanitize_cb = 'sanitize_text_field';
		if ( false !== strpos( $setting_id, 'instagram' ) || false !== strpos( $setting_id, 'telegram' ) || false !== strpos( $setting_id, 'youtube' ) ) {
			$sanitize_cb = 'esc_url_raw';
		} elseif ( false !== strpos( $setting_id, 'email' ) ) {
			$sanitize_cb = 'sanitize_email';
		}
		$wp_customize->add_setting(
			$setting_id,
			array(
				'default'           => $meta['default'],
				'sanitize_callback' => $sanitize_cb,
			)
		);

		$wp_customize->add_control(
			$setting_id,
			array(
				'label'   => $meta['label'],
				'section' => 'notan_club_settings',
				'type'    => 'text',
			)
		);
	}

	$wp_customize->add_setting(
		'notan_hero_image',
		array(
			'default'           => '',
			'sanitize_callback' => 'esc_url_raw',
		)
	);
	$wp_customize->add_control(
		new WP_Customize_Image_Control(
			$wp_customize,
			'notan_hero_image',
			array(
				'label'   => __( 'تصویر بخش Hero صفحه اصلی', 'notan' ),
				'section' => 'notan_club_settings',
			)
		)
	);
}
add_action( 'customize_register', 'notan_customize_register' );

/**
 * ۵. توابع کمکی مسیریابی نمایشی بومی نوتان (۱۰۰٪ مستقل از افزونه‌های LMS خارجی)
 */
if ( ! function_exists( 'notan_is_dashboard_request' ) ) {
	function notan_is_dashboard_request() {
		return is_page( array( 'dashboard', 'coach-dashboard' ) ) || is_page_template( 'page-dashboard.php' );
	}
}

if ( ! function_exists( 'notan_is_course_archive_request' ) ) {
	function notan_is_course_archive_request() {
		if ( is_admin() ) {
			return false;
		}
		if ( isset( $_GET['notan_course'] ) && '' !== sanitize_text_field( wp_unslash( $_GET['notan_course'] ) ) ) {
			return false;
		}
		if ( is_page( array( 'courses', 'classes' ) ) ) {
			return true;
		}
		return is_post_type_archive( array( 'courses', 'course' ) ) || is_tax( array( 'course-category', 'course_category' ) );
	}
}

if ( ! function_exists( 'notan_is_single_course_request' ) ) {
	function notan_is_single_course_request() {
		if ( is_admin() ) {
			return false;
		}
		if ( isset( $_GET['notan_course'] ) && '' !== sanitize_text_field( wp_unslash( $_GET['notan_course'] ) ) ) {
			return true;
		}
		return is_singular( array( 'courses', 'course' ) );
	}
}

if ( ! function_exists( 'notan_is_coach_directory_request' ) ) {
	function notan_is_coach_directory_request() {
		if ( is_admin() ) {
			return false;
		}
		if ( isset( $_GET['notan_coach'] ) && absint( $_GET['notan_coach'] ) > 0 ) {
			return true;
		}
		if ( isset( $_GET['notan_coaches'] ) && '1' === (string) $_GET['notan_coaches'] ) {
			return true;
		}
		return is_page( 'coaches' ) || is_page_template( 'page-coaches.php' );
	}
}

if ( ! function_exists( 'notan_get_courses_archive_url' ) ) {
	function notan_get_courses_archive_url() {
		foreach ( array( 'courses', 'classes' ) as $slug ) {
			$page = get_page_by_path( $slug );
			if ( $page && 'publish' === $page->post_status ) {
				return get_permalink( $page );
			}
		}
		$cpt_link = get_post_type_archive_link( notan_get_course_post_type() );
		return $cpt_link ? $cpt_link : home_url( '/courses/' );
	}
}

if ( ! function_exists( 'notan_get_blog_archive_url' ) ) {
	function notan_get_blog_archive_url() {
		$posts_page_id = absint( get_option( 'page_for_posts', 0 ) );
		if ( $posts_page_id > 0 ) {
			$link = get_permalink( $posts_page_id );
			if ( $link ) {
				return $link;
			}
		}
		foreach ( array( 'blog', 'magazine', 'articles' ) as $slug ) {
			$page = get_page_by_path( $slug );
			if ( $page && 'publish' === $page->post_status ) {
				return get_permalink( $page );
			}
		}
		$archive = get_post_type_archive_link( 'post' );
		return $archive ? $archive : home_url( '/?post_type=post' );
	}
}

if ( ! function_exists( 'notan_estimate_reading_time' ) ) {
	function notan_estimate_reading_time( $post_id = 0 ) {
		$post_id = $post_id ? absint( $post_id ) : get_the_ID();
		$content = wp_strip_all_tags( (string) get_post_field( 'post_content', $post_id ) );
		$words   = preg_split( '/\s+/u', trim( $content ), -1, PREG_SPLIT_NO_EMPTY );
		$minutes = is_array( $words ) ? max( 1, (int) ceil( count( $words ) / 180 ) ) : 1;
		return function_exists( 'notan_persian_digits' )
			? notan_persian_digits( $minutes . ' دقیقه' )
			: ( $minutes . ' دقیقه' );
	}
}

if ( ! function_exists( 'notan_persian_digits_html' ) ) {
	function notan_persian_digits_html( $html ) {
		$html = (string) $html;
		if ( '' === $html || ! function_exists( 'notan_persian_digits' ) ) {
			return $html;
		}
		$parts = preg_split( '/(<[^>]+>|&[^;\s]+;)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return notan_persian_digits( $html );
		}
		foreach ( $parts as $idx => $part ) {
			if ( '' !== $part && '<' !== $part[0] && '&' !== $part[0] ) {
				$parts[ $idx ] = notan_persian_digits( $part );
			}
		}
		return implode( '', $parts );
	}
}

function notan_get_course_post_type() {
	if ( post_type_exists( 'courses' ) ) {
		return 'courses';
	}
	if ( post_type_exists( 'course' ) ) {
		return 'course';
	}
	return 'product';
}

function notan_get_course_taxonomy() {
	if ( taxonomy_exists( 'course-category' ) ) {
		return 'course-category';
	}
	if ( taxonomy_exists( 'course_category' ) ) {
		return 'course_category';
	}
	return 'product_cat';
}

function notan_get_page_url_by_slug( $slug, $fallback_path = '/' ) {
	$page = get_page_by_path( $slug );
	if ( $page ) {
		return get_permalink( $page );
	}
	return home_url( $fallback_path );
}

/**
 * مسیریابی نمایشی برگه‌های آرشیو کلاس‌ها و داشبورد در زمان فعال بودن افزونه Notan Academy.
 */
if ( notan_is_plugin_active() ) {
	add_filter(
		'template_include',
		static function ( $template ) {
			if ( notan_is_dashboard_request() ) {
				$dash_tpl = locate_template( 'page-dashboard.php' );
				if ( $dash_tpl ) {
					return $dash_tpl;
				}
			}
			if ( notan_is_single_course_request() ) {
				$single_tpl = locate_template( 'single-course.php' );
				if ( $single_tpl ) {
					return $single_tpl;
				}
			}
			if ( notan_is_course_archive_request() ) {
				$archive_tpl = locate_template( 'archive-course.php' );
				if ( $archive_tpl ) {
					return $archive_tpl;
				}
			}
			if ( notan_is_coach_directory_request() ) {
				$coach_tpl = locate_template( 'page-coaches.php' );
				if ( $coach_tpl ) {
					return $coach_tpl;
				}
			}
			return $template;
		},
		999
	);
}

/**
 * ماژول‌های Legacy قالب فقط زمانی ثبت می‌شوند که افزونه Notan Academy غیرفعال باشد.
 */
if ( ! notan_is_plugin_active() ) {

	function notan_register_trainer_cpt() {
		if ( post_type_exists( 'trainer' ) ) {
			return;
		}
		$labels = array(
			'name'          => __( 'مربیان', 'notan' ),
			'singular_name' => __( 'مربی', 'notan' ),
			'menu_name'     => __( 'مربیان نوتان', 'notan' ),
		);
		register_post_type(
			'trainer',
			array(
				'labels'       => $labels,
				'public'       => true,
				'has_archive'  => false,
				'menu_icon'    => 'dashicons-groups',
				'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail' ),
				'show_in_rest' => true,
			)
		);
	}
	add_action( 'init', 'notan_register_trainer_cpt' );

	function notan_get_linked_wc_product_id( $course_id ) {
		return absint( get_post_meta( $course_id, '_notan_linked_wc_product_id', true ) );
	}

	function notan_get_course_price_html( $course_id ) {
		$product_id = notan_get_linked_wc_product_id( $course_id );
		if ( $product_id && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $product_id );
			if ( $product ) {
				$price_html = $product->get_price_html();
				if ( '' !== trim( wp_strip_all_tags( (string) $price_html ) ) ) {
					return $price_html;
				}
				return esc_html__( 'رایگان', 'notan' );
			}
		}
		return esc_html__( 'رایگان', 'notan' );
	}

	function notan_get_course_duration( $course_id ) {
		$custom_duration = get_post_meta( $course_id, '_notan_course_duration', true );
		if ( ! empty( $custom_duration ) ) {
			return function_exists( 'notan_persian_digits' ) ? notan_persian_digits( $custom_duration ) : $custom_duration;
		}
		return __( 'برنامه زمان‌بندی استاندارد', 'notan' );
	}

	function notan_get_course_enroll_url( $course_id ) {
		$product_id = notan_get_linked_wc_product_id( $course_id );
		if ( $product_id && function_exists( 'wc_get_checkout_url' ) ) {
			return add_query_arg( 'add-to-cart', $product_id, wc_get_checkout_url() );
		}
		return get_permalink( $course_id );
	}
}

/**
 * ۶. به‌روزرسانی خودکار عدد سبد خرید هدر و بهینه‌سازی نمایش صفحه محصول ووکامرس
 */
function notan_wc_cart_count_fragment( $fragments ) {
	if ( function_exists( 'WC' ) && WC()->cart ) {
		ob_start();
		?>
		<span id="notan-header-cart-count" class="notan-cart-pill-count tabular-nums">
			<?php echo esc_html( function_exists( 'notan_persian_digits' ) ? notan_persian_digits( WC()->cart->get_cart_contents_count() ) : WC()->cart->get_cart_contents_count() ); ?>
		</span>
		<?php
		$fragments['#notan-header-cart-count'] = ob_get_clean();
	}
	return $fragments;
}
add_filter( 'woocommerce_add_to_cart_fragments', 'notan_wc_cart_count_fragment' );

/**
 * نمایش وضعیت موجودی و جدول مشخصات کلیدی در صفحه تکی محصول ووکامرس مطابق طراحی رفرنس.
 */
function notan_wc_single_product_stock_and_specs() {
	global $product;
	if ( ! $product || ! is_object( $product ) || ! method_exists( $product, 'is_in_stock' ) ) {
		return;
	}
	$in_stock = $product->is_in_stock();
	?>
	<div class="notan-wc-stock-pill <?php echo $in_stock ? '' : 'is-out'; ?>">
		<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
			<?php if ( $in_stock ) : ?>
				<polyline points="20 6 9 17 4 12"></polyline>
			<?php else : ?>
				<line x1="18" y1="6" x2="6" y2="18"></line>
				<line x1="6" y1="6" x2="18" y2="18"></line>
			<?php endif; ?>
		</svg>
		<span><?php echo $in_stock ? esc_html__( 'موجود در انبار', 'notan' ) : esc_html__( 'ناموجود در انبار', 'notan' ); ?></span>
	</div>
	<?php
	$rows = array();
	if ( $product->get_weight() ) {
		$rows[ __( 'وزن', 'notan' ) ] = notan_persian_digits( $product->get_weight() ) . ' ' . get_option( 'woocommerce_weight_unit', 'kg' );
	}
	$attrs = $product->get_attributes();
	if ( is_array( $attrs ) ) {
		foreach ( $attrs as $attr ) {
			if ( ! is_object( $attr ) || ! method_exists( $attr, 'get_name' ) ) {
				continue;
			}
			$label = wc_attribute_label( $attr->get_name(), $product );
			$vals  = array();
			if ( method_exists( $attr, 'is_taxonomy' ) && $attr->is_taxonomy() ) {
				$terms = wc_get_product_terms( $product->get_id(), $attr->get_name(), array( 'fields' => 'names' ) );
				if ( is_array( $terms ) ) {
					$vals = $terms;
				}
			} elseif ( method_exists( $attr, 'get_options' ) ) {
				$vals = (array) $attr->get_options();
			}
			if ( ! empty( $vals ) ) {
				$rows[ $label ] = implode( '، ', $vals );
			}
			if ( count( $rows ) >= 5 ) {
				break;
			}
		}
	}
	if ( $product->get_sku() && count( $rows ) < 5 ) {
		$rows[ __( 'کد محصول (SKU)', 'notan' ) ] = $product->get_sku();
	}
	if ( ! empty( $rows ) ) :
		?>
		<table class="notan-wc-specs-table" aria-label="<?php esc_attr_e( 'مشخصات محصول', 'notan' ); ?>">
			<tbody>
				<?php foreach ( $rows as $k => $v ) : ?>
					<tr>
						<th><?php echo esc_html( (string) $k ); ?></th>
						<td><?php echo esc_html( (string) $v ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	endif;
}
add_action( 'woocommerce_single_product_summary', 'notan_wc_single_product_stock_and_specs', 25 );

/**
 * ۷. ثبت ایمیل واقعی در خبرنامه فوتر (با ذخیره در گزینه‌های وردپرس بدون تغییر اسکیمای دیتابیس)
 */
function notan_handle_newsletter_subscribe() {
	check_ajax_referer( 'notan_newsletter_nonce', 'nonce' );
	$email = isset( $_POST['email'] ) ? sanitize_email( (string) wp_unslash( $_POST['email'] ) ) : '';
	if ( '' === $email || ! is_email( $email ) ) {
		wp_send_json_error( array( 'message' => __( 'لطفاً یک نشانی ایمیل معتبر وارد کنید.', 'notan' ) ), 400 );
	}
	$list = get_option( 'notan_newsletter_subscribers', array() );
	$list = is_array( $list ) ? $list : array();
	if ( ! in_array( strtolower( $email ), $list, true ) ) {
		if ( count( $list ) >= 5000 ) {
			array_shift( $list );
		}
		$list[] = strtolower( $email );
		update_option( 'notan_newsletter_subscribers', $list, false );
	}
	wp_send_json_success( array( 'message' => __( 'ایمیل شما با موفقیت در خبرنامه آکادمی نوتان ثبت شد.', 'notan' ) ) );
}
add_action( 'wp_ajax_notan_newsletter_subscribe', 'notan_handle_newsletter_subscribe' );
add_action( 'wp_ajax_nopriv_notan_newsletter_subscribe', 'notan_handle_newsletter_subscribe' );

