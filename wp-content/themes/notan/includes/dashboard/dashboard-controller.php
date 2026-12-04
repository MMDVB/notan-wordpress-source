<?php
/**
 * Notan Theme — Athlete Dashboard Controller
 *
 * کنترلر مرکزی پنل کاربری نوتان:
 * - تجمیع داده‌های واقعی کاربر (اطلاعات پروفایل، عضویت، Tutor LMS، ووکامرس و سیستم تمرینی)
 * - مدیریت تب‌های اصلی داشبورد و انتخاب سلسله‌مراتبی برنامه (رشته ← ماه ← هفته ← جلسه)
 * - بارگذاری شرطی فایل‌های CSS و JS داشبورد فقط در صفحه داشبورد
 *
 * @package Notan
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * بارگذاری CSS و JS اختصاصی داشبورد فقط در صفحه داشبورد (جلوگیری از سربار در صفحات دیگر).
 */
function notan_enqueue_dashboard_assets() {
	if ( ! notan_is_dashboard_request() ) {
		return;
	}

	wp_enqueue_style(
		'notan-dashboard-css',
		get_template_directory_uri() . '/assets/css/dashboard.css',
		array( 'notan-style' ),
		NOTAN_THEME_VERSION
	);

	wp_enqueue_script(
		'notan-dashboard-js',
		get_template_directory_uri() . '/assets/js/dashboard.js',
		array(),
		NOTAN_THEME_VERSION,
		true
	);

	wp_localize_script(
		'notan-dashboard-js',
		'notanDashboardData',
		array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'notan_dashboard_nonce' ),
			'i18n'    => array(
				'saving'       => __( 'در حال ذخیره...', 'notan' ),
				'errorGeneric' => __( 'خطایی در ارتباط با سرور رخ داد. لطفاً دوباره تلاش کنید.', 'notan' ),
				'completed'    => __( 'تمرین تکمیل شده', 'notan' ),
				'markComplete' => __( 'ثبت تکمیل تمرین امروز', 'notan' ),
			),
		)
	);
}
add_action( 'wp_enqueue_scripts', 'notan_enqueue_dashboard_assets', 100 );

/**
 * آماده‌سازی کامل مدل داده‌های داشبورد برای کاربر لاگین‌شده فعلی.
 *
 * @return array<string, mixed>
 */
function notan_get_dashboard_view_data() {
	$user_id      = get_current_user_id();
	$current_user = wp_get_current_user();

	$full_name = trim( $current_user->first_name . ' ' . $current_user->last_name );
	if ( empty( $full_name ) ) {
		$full_name = $current_user->display_name;
	}

	// تب فعال اصلی داشبورد
	$allowed_tabs = array( 'training', 'lms', 'orders', 'profile' );
	$active_tab   = isset( $_GET['dash_tab'] ) ? sanitize_key( wp_unslash( $_GET['dash_tab'] ) ) : 'training';
	if ( ! in_array( $active_tab, $allowed_tabs, true ) ) {
		$active_tab = 'training';
	}

	// زیرتب برنامه‌های تمرینی (آنلاین یا حضوری)
	$training_mode = isset( $_GET['mode'] ) ? sanitize_key( wp_unslash( $_GET['mode'] ) ) : 'online';
	if ( ! in_array( $training_mode, array( 'online', 'in-person' ), true ) ) {
		$training_mode = 'online';
	}

	$online_assignments   = notan_get_athlete_assignments( $user_id, 'online' );
	$inperson_assignments = notan_get_athlete_assignments( $user_id, 'in-person' );

	// اگر کاربر درخواست آنلاین داده اما فقط برنامه حضوری دارد، به صورت هوشمند انتخاب شود (در نبود پارامتر صریح)
	if ( ! isset( $_GET['mode'] ) && empty( $online_assignments ) && ! empty( $inperson_assignments ) ) {
		$training_mode = 'in-person';
	}

	// انتخاب تخصیص فعال (رشته/برنامه)، ماه، هفته و جلسه روزانه
	$selected_assignment_id = isset( $_GET['assignment_id'] ) ? absint( $_GET['assignment_id'] ) : 0;
	$selected_assignment    = null;

	if ( ! empty( $online_assignments ) ) {
		foreach ( $online_assignments as $item ) {
			if ( $selected_assignment_id === (int) $item['id'] ) {
				$selected_assignment = $item;
				break;
			}
		}
		if ( ! $selected_assignment ) {
			$selected_assignment    = $online_assignments[0];
			$selected_assignment_id = (int) $selected_assignment['id'];
		}
	}

	$hierarchy      = array();
	$selected_month = null;
	$selected_week  = null;
	$selected_sess  = null;
	$weekly_reports = array();

	if ( $selected_assignment ) {
		$hierarchy      = notan_get_plan_hierarchy( $selected_assignment['plan_id'], $user_id, $selected_assignment['id'] );
		$weekly_reports = notan_get_athlete_weekly_reports( $user_id, $selected_assignment['id'] );

		if ( ! empty( $hierarchy ) ) {
			$req_month_id = isset( $_GET['month_id'] ) ? absint( $_GET['month_id'] ) : 0;
			foreach ( $hierarchy as $m ) {
				if ( $req_month_id === (int) $m['id'] ) {
					$selected_month = $m;
					break;
				}
			}
			if ( ! $selected_month ) {
				$selected_month = $hierarchy[0];
			}

			if ( ! empty( $selected_month['weeks'] ) ) {
				$req_week_id = isset( $_GET['week_id'] ) ? absint( $_GET['week_id'] ) : 0;
				foreach ( $selected_month['weeks'] as $w ) {
					if ( $req_week_id === (int) $w['id'] ) {
						$selected_week = $w;
						break;
					}
				}
				if ( ! $selected_week ) {
					$selected_week = $selected_month['weeks'][0];
				}

				if ( ! empty( $selected_week['sessions'] ) ) {
					$req_session_id = isset( $_GET['session_id'] ) ? absint( $_GET['session_id'] ) : 0;
					foreach ( $selected_week['sessions'] as $s ) {
						if ( $req_session_id === (int) $s['id'] ) {
							$selected_sess = $s;
							break;
						}
					}
					if ( ! $selected_sess ) {
						$selected_sess = $selected_week['sessions'][0];
					}
				}
			}
		}
	}

	$dashboard_base_url = get_permalink();
	if ( ! $dashboard_base_url ) {
		$dashboard_base_url = notan_get_page_url_by_slug( 'dashboard', '/dashboard/' );
	}

	return array(
		'base_url'               => $dashboard_base_url,
		'active_tab'             => $active_tab,
		'training_mode'          => $training_mode,
		'user'                   => array(
			'id'         => $user_id,
			'full_name'  => $full_name,
			'email'      => $current_user->user_email,
			'username'   => $current_user->user_login,
			'initials'   => mb_substr( $full_name, 0, 2 ),
			'avatar_url' => get_avatar_url( $user_id, array( 'size' => 128 ) ),
			'registered' => notan_format_jalali_date( $current_user->user_registered ),
		),
		'membership'             => notan_get_athlete_membership( $user_id ),
		'tutor_active'           => false,
		'lms_courses'            => array(),
		'course_categories'      => array(),
		'wc_active'              => notan_is_woocommerce_active(),
		'wc_orders'              => notan_get_wc_customer_orders( $user_id ),
		'wc_customer'            => notan_get_wc_customer_summary( $user_id ),
		'wc_membership_products' => notan_get_wc_membership_products(),
		'online_assignments'     => $online_assignments,
		'inperson_assignments'   => $inperson_assignments,
		'selected_assignment'    => $selected_assignment,
		'hierarchy'              => $hierarchy,
		'selected_month'         => $selected_month,
		'selected_week'          => $selected_week,
		'selected_session'       => $selected_sess,
		'weekly_reports'         => $weekly_reports,
		'courses_archive_url'    => get_post_type_archive_link( notan_get_course_post_type() ) ?: home_url( '/courses/' ),
		'shop_url'               => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' ),
	);
}
