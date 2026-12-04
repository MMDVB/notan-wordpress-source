<?php
/**
 * Notan Academy — Unified RTL Admin Layout Presenter
 *
 * Provides one shared deep-forest sidebar, standardized top header, toggleable
 * create/edit drawers, alert banners, pagination, status badges, empty states,
 * and confirmation modal across every NOTAN Academy administration page.
 *
 * @package NotanAcademy\Admin
 * @since   3.1.0
 */

namespace NotanAcademy\Admin;

use Notan_Academy_Jalali;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AdminLayout {

	/**
	 * Track whether a shell session is open to prevent duplicate modals.
	 *
	 * @var bool
	 */
	private static $shell_open = false;

	/**
	 * Get grouped navigation definitions for the NOTAN Admin sidebar.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_nav_groups() {
		$groups = array(
			array(
				'key'   => 'academy',
				'title' => __( 'مدیریت آکادمی', 'notan-academy' ),
				'items' => array(
					array(
						'slug'  => 'notan-academy-dashboard',
						'label' => __( 'پیشخوان', 'notan-academy' ),
						'url'   => admin_url( 'admin.php?page=notan-academy-dashboard' ),
						'caps'  => array( 'notan_manage_academy' ),
						'icon'  => 'grid',
					),
					array(
						'slug'  => 'notan-academy-athletes',
						'label' => __( 'ورزشکاران', 'notan-academy' ),
						'url'   => admin_url( 'admin.php?page=notan-academy-athletes' ),
						'caps'  => array( 'notan_view_athletes_basic', 'notan_manage_all_athletes', 'notan_manage_academy' ),
						'icon'  => 'users',
					),
					array(
						'slug'  => 'notan-academy-sports-coaches',
						'label' => __( 'رشته‌ها و مربیان', 'notan-academy' ),
						'url'   => admin_url( 'admin.php?page=notan-academy-sports-coaches' ),
						'caps'  => array( 'notan_manage_academy' ),
						'icon'  => 'award',
					),
					array(
						'slug'  => 'notan-academy-classes',
						'label' => __( 'کلاس‌ها و حضوروغیاب', 'notan-academy' ),
						'url'   => admin_url( 'admin.php?page=notan-academy-classes' ),
						'caps'  => array( 'notan_manage_class_attendance', 'notan_manage_classes', 'notan_manage_academy' ),
						'icon'  => 'calendar',
					),
					array(
						'slug'  => 'notan-academy-courses',
						'label' => __( 'دوره‌های آموزشی', 'notan-academy' ),
						'url'   => admin_url( 'admin.php?page=notan-academy-courses' ),
						'caps'  => array( 'notan_manage_classes', 'notan_view_coach_panel', 'notan_manage_academy' ),
						'icon'  => 'book',
					),
					array(
						'slug'  => 'notan-academy-training',
						'label' => __( 'برنامه‌های تمرینی', 'notan-academy' ),
						'url'   => admin_url( 'admin.php?page=notan-academy-training' ),
						'caps'  => array( 'notan_manage_training_plans', 'notan_manage_academy' ),
						'icon'  => 'activity',
					),
					array(
						'slug'  => 'notan-academy-exercises',
						'label' => __( 'بانک حرکات ورزشی', 'notan-academy' ),
						'url'   => admin_url( 'admin.php?page=notan-academy-exercises' ),
						'caps'  => array( 'notan_manage_training_templates', 'notan_manage_academy' ),
						'icon'  => 'dumbbell',
					),
					array(
						'slug'  => 'notan-academy-schemas',
						'label' => __( 'فرم‌ها و ساختار گزارش', 'notan-academy' ),
						'url'   => admin_url( 'admin.php?page=notan-academy-schemas' ),
						'caps'  => array( 'notan_manage_academy' ),
						'icon'  => 'sliders',
					),
					array(
						'slug'  => 'notan-academy-messages',
						'label' => __( 'نظارت گفت‌وگوها', 'notan-academy' ),
						'url'   => admin_url( 'admin.php?page=notan-academy-messages' ),
						'caps'  => array( 'notan_manage_academy' ),
						'icon'  => 'message',
					),
				),
			),
		);

		$commerce_items = array();
		if ( class_exists( 'WooCommerce' ) ) {
			$commerce_items[] = array(
				'slug'  => 'wc-products',
				'label' => __( 'محصولات فروشگاه', 'notan-academy' ),
				'url'   => admin_url( 'edit.php?post_type=product' ),
				'caps'  => array( 'edit_products' ),
				'icon'  => 'bag',
			);
			$commerce_items[] = array(
				'slug'  => 'wc-orders',
				'label' => __( 'سفارش‌ها', 'notan-academy' ),
				'url'   => admin_url( 'edit.php?post_type=shop_order' ),
				'caps'  => array( 'edit_shop_orders' ),
				'icon'  => 'receipt',
			);
		}
		$commerce_items[] = array(
			'slug'  => 'notan-academy-finance',
			'label' => __( 'اشتراک‌ها و مالی', 'notan-academy' ),
			'url'   => admin_url( 'admin.php?page=notan-academy-finance' ),
			'caps'  => array( 'notan_manage_subscriptions', 'notan_manage_payments', 'notan_view_financial_reports' ),
			'icon'  => 'wallet',
		);
		$commerce_items[] = array(
			'slug'  => 'notan-academy-reports',
			'label' => __( 'مرکز گزارش‌ها', 'notan-academy' ),
			'url'   => admin_url( 'admin.php?page=notan-academy-reports' ),
			'caps'  => array( 'notan_manage_academy', 'notan_view_financial_reports' ),
			'icon'  => 'chart',
		);
		$commerce_items[] = array(
			'slug'  => 'notan-academy-settings',
			'label' => __( 'تنظیمات آکادمی', 'notan-academy' ),
			'url'   => admin_url( 'admin.php?page=notan-academy-settings' ),
			'caps'  => array( 'notan_manage_academy' ),
			'icon'  => 'settings',
		);

		$groups[] = array(
			'key'   => 'commerce',
			'title' => __( 'فروشگاه و مالی', 'notan-academy' ),
			'items' => $commerce_items,
		);

		$groups[] = array(
			'key'   => 'system',
			'title' => __( 'مدیریت سیستم و فنی', 'notan-academy' ),
			'items' => array(
				array(
					'slug'  => 'notan-academy',
					'label' => __( 'وضعیت سیستم و دیتابیس', 'notan-academy' ),
					'url'   => admin_url( 'admin.php?page=notan-academy' ),
					'caps'  => array( 'notan_manage_academy' ),
					'icon'  => 'server',
				),
				array(
					'slug'  => 'notan-academy-migrations',
					'label' => __( 'مهاجرت و اسکیما', 'notan-academy' ),
					'url'   => admin_url( 'admin.php?page=notan-academy-migrations' ),
					'caps'  => array( 'notan_run_migrations' ),
					'icon'  => 'database',
				),
				array(
					'slug'  => 'notan-academy-coaches',
					'label' => __( 'اتصال مربیان', 'notan-academy' ),
					'url'   => admin_url( 'admin.php?page=notan-academy-coaches' ),
					'caps'  => array( 'notan_manage_academy' ),
					'icon'  => 'link',
				),
				array(
					'slug'  => 'notan-academy-sms',
					'label' => __( 'زیرساخت پیامک', 'notan-academy' ),
					'url'   => admin_url( 'admin.php?page=notan-academy-sms' ),
					'caps'  => array( 'notan_manage_sms' ),
					'icon'  => 'smartphone',
				),
				array(
					'slug'  => 'notan-academy-audit-logs',
					'label' => __( 'لاگ ممیزی و امنیت', 'notan-academy' ),
					'url'   => admin_url( 'admin.php?page=notan-academy-audit-logs' ),
					'caps'  => array( 'notan_view_audit_logs' ),
					'icon'  => 'shield',
				),
			),
		);

		return $groups;
	}

	/**
	 * Check whether the current user satisfies any capability in a list.
	 *
	 * @param array<int, string> $caps Capability names.
	 * @return bool
	 */
	private static function user_has_any_cap( array $caps ) {
		if ( empty( $caps ) ) {
			return true;
		}
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		foreach ( $caps as $cap ) {
			if ( current_user_can( $cap ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Render crisp inline SVG icon by key.
	 *
	 * @param string $icon Icon identifier.
	 * @return string
	 */
	public static function icon_svg( $icon ) {
		switch ( $icon ) {
			case 'users':
				return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>';
			case 'award':
				return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/></svg>';
			case 'calendar':
				return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';
			case 'book':
				return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>';
			case 'activity':
				return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>';
			case 'dumbbell':
				return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6.5 6.5 11 11"/><path d="m21 21-1-1"/><path d="m3 3 1 1"/><path d="m18 22 4-4"/><path d="m2 6 4-4"/><path d="m3 10 7-7"/><path d="m14 21 7-7"/></svg>';
			case 'sliders':
				return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg>';
			case 'message':
				return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>';
			case 'bag':
				return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>';
			case 'receipt':
				return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M8 7h8"/><path d="M8 11h8"/><path d="M8 15h5"/></svg>';
			case 'wallet':
				return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"/><path d="M3 5v14a2 2 0 0 0 2 2h16v-5"/><path d="M18 12a2 2 0 0 0 0 4h4v-4Z"/></svg>';
			case 'chart':
				return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>';
			case 'settings':
				return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>';
			case 'server':
				return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="8" rx="2"/><rect x="2" y="14" width="20" height="8" rx="2"/><line x1="6" y1="6" x2="6.01" y2="6"/><line x1="6" y1="18" x2="6.01" y2="18"/></svg>';
			case 'database':
				return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/></svg>';
			case 'link':
				return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>';
			case 'smartphone':
				return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="2" width="14" height="20" rx="2" ry="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>';
			case 'shield':
				return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>';
			case 'grid':
			default:
				return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/></svg>';
		}
	}

	/**
	 * Begin the unified NOTAN Admin shell, sidebar, and top header.
	 *
	 * @param array<string, mixed> $args Layout configuration:
	 *   - active_slug (string)
	 *   - page_title (string)
	 *   - page_subtitle (string)
	 *   - breadcrumb (string)
	 *   - greeting_mode (bool)
	 *   - notice (string)
	 *   - error (string)
	 *   - warning (string)
	 *   - primary_action (array{label:string, drawer_id?:string, url?:string})
	 *   - secondary_actions (array<int, array{label:string, url?:string, drawer_id?:string}>)
	 * @return void
	 */
	public static function begin( array $args = array() ) {
		self::$shell_open = true;

		$active_slug = isset( $args['active_slug'] ) ? sanitize_key( (string) $args['active_slug'] ) : '';
		if ( '' === $active_slug && isset( $_GET['page'] ) ) {
			$active_slug = sanitize_key( (string) wp_unslash( $_GET['page'] ) );
		}

		$current_user = wp_get_current_user();
		$user_name    = ! empty( $current_user->display_name ) ? $current_user->display_name : $current_user->user_login;
		$jalali_today = Notan_Academy_Jalali::format_date( wp_date( 'Y-m-d' ) );

		$greeting_mode = ! empty( $args['greeting_mode'] );
		$page_title    = isset( $args['page_title'] ) ? (string) $args['page_title'] : __( 'پنل مدیریت آکادمی نوتان', 'notan-academy' );
		$page_subtitle = isset( $args['page_subtitle'] ) ? (string) $args['page_subtitle'] : '';
		$breadcrumb    = isset( $args['breadcrumb'] ) ? (string) $args['breadcrumb'] : __( 'پنل مدیریت نوتان', 'notan-academy' );
		$notice        = isset( $args['notice'] ) ? (string) $args['notice'] : '';
		$error         = isset( $args['error'] ) ? (string) $args['error'] : '';
		$warning       = isset( $args['warning'] ) ? (string) $args['warning'] : '';

		$nav_groups = self::get_nav_groups();
		?>
		<div class="wrap notan-admin-wrap" dir="rtl">
			<div class="notan-admin-backdrop" data-notan-sidebar-backdrop aria-hidden="true"></div>
			<div class="notan-admin-shell" data-notan-shell>
				<aside class="notan-admin-aside" id="notan-admin-sidebar" aria-label="<?php esc_attr_e( 'ناوبری پنل مدیریت نوتان', 'notan-academy' ); ?>">
					<div class="notan-admin-brand">
						<span class="notan-admin-brand-mark" aria-hidden="true">
							<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20V11a8 8 0 0 1 16 0v9"/><path d="M9 20v-7a3 3 0 0 1 6 0v7"/></svg>
						</span>
						<div class="notan-admin-brand-text">
							<strong class="notan-admin-brand-title">NOTAN Admin</strong>
							<span class="notan-admin-brand-sub"><?php esc_html_e( 'پنل مدیریت آکادمی نوتان', 'notan-academy' ); ?></span>
						</div>
						<button type="button" class="notan-admin-aside-close" data-notan-sidebar-close aria-label="<?php esc_attr_e( 'بستن منو', 'notan-academy' ); ?>">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
						</button>
					</div>

					<nav class="notan-admin-nav">
						<?php foreach ( $nav_groups as $group ) : ?>
							<?php
							$visible_items = array();
							foreach ( $group['items'] as $item ) {
								$caps = isset( $item['caps'] ) && is_array( $item['caps'] ) ? $item['caps'] : array();
								if ( self::user_has_any_cap( $caps ) ) {
									$visible_items[] = $item;
								}
							}
							if ( empty( $visible_items ) ) {
								continue;
							}
							?>
							<div class="notan-admin-nav-group">
								<span class="notan-admin-nav-group-label"><?php echo esc_html( (string) $group['title'] ); ?></span>
								<?php foreach ( $visible_items as $item ) : ?>
									<?php $is_active = ( $active_slug === (string) $item['slug'] ); ?>
									<a href="<?php echo esc_url( (string) $item['url'] ); ?>" class="notan-admin-nav-link <?php echo $is_active ? 'is-active' : ''; ?>"<?php echo $is_active ? ' aria-current="page"' : ''; ?>>
										<?php echo self::icon_svg( (string) ( $item['icon'] ?? 'grid' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<span><?php echo esc_html( (string) $item['label'] ); ?></span>
									</a>
								<?php endforeach; ?>
							</div>
						<?php endforeach; ?>
					</nav>

					<div class="notan-admin-aside-footer">
						<a href="<?php echo esc_url( admin_url( 'index.php' ) ); ?>" class="notan-admin-nav-link notan-admin-wp-return">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5"/><polyline points="12 19 5 12 12 5"/></svg>
							<span><?php esc_html_e( 'بازگشت به پیشخوان وردپرس', 'notan-academy' ); ?></span>
						</a>
						<a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>" class="notan-admin-nav-link notan-admin-logout">
							<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
							<span><?php esc_html_e( 'خروج', 'notan-academy' ); ?></span>
						</a>
					</div>
				</aside>

				<div class="notan-admin-main">
					<header class="notan-admin-topbar">
						<div class="notan-admin-user">
							<button type="button" class="notan-admin-mobile-toggle" data-notan-sidebar-toggle aria-controls="notan-admin-sidebar" aria-expanded="false" aria-label="<?php esc_attr_e( 'باز کردن منوی مدیریت', 'notan-academy' ); ?>">
								<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
							</button>
							<div class="notan-admin-avatar">
								<?php echo get_avatar( $current_user->ID, 44 ); ?>
							</div>
							<div class="notan-admin-header-copy">
								<?php if ( ! $greeting_mode && '' !== $breadcrumb ) : ?>
									<div class="notan-admin-breadcrumb">
										<a href="<?php echo esc_url( admin_url( 'admin.php?page=notan-academy-dashboard' ) ); ?>"><?php esc_html_e( 'پیشخوان نوتان', 'notan-academy' ); ?></a>
										<span aria-hidden="true">/</span>
										<span><?php echo esc_html( $breadcrumb ); ?></span>
									</div>
								<?php endif; ?>
								<h1 class="notan-admin-greeting">
									<?php
									if ( $greeting_mode ) {
										echo esc_html( sprintf( __( 'سلام %s', 'notan-academy' ), $user_name ) );
									} else {
										echo esc_html( $page_title );
									}
									?>
								</h1>
								<?php if ( '' !== $page_subtitle ) : ?>
									<p class="notan-admin-greeting-sub"><?php echo esc_html( $page_subtitle ); ?></p>
								<?php endif; ?>
							</div>
						</div>

						<div class="notan-admin-topbar-actions">
							<?php if ( ! empty( $args['secondary_actions'] ) && is_array( $args['secondary_actions'] ) ) : ?>
								<?php foreach ( $args['secondary_actions'] as $sec_act ) : ?>
									<?php if ( ! empty( $sec_act['drawer_id'] ) ) : ?>
										<button type="button" class="notan-btn notan-btn--ghost" data-notan-drawer-toggle="<?php echo esc_attr( (string) $sec_act['drawer_id'] ); ?>">
											<?php echo esc_html( (string) ( $sec_act['label'] ?? '' ) ); ?>
										</button>
									<?php elseif ( ! empty( $sec_act['url'] ) ) : ?>
										<a href="<?php echo esc_url( (string) $sec_act['url'] ); ?>" class="notan-btn notan-btn--ghost">
											<?php echo esc_html( (string) ( $sec_act['label'] ?? '' ) ); ?>
										</a>
									<?php endif; ?>
								<?php endforeach; ?>
							<?php endif; ?>

							<?php if ( ! empty( $args['primary_action'] ) && is_array( $args['primary_action'] ) ) : ?>
								<?php $pa = $args['primary_action']; ?>
								<?php if ( ! empty( $pa['drawer_id'] ) ) : ?>
									<button type="button" class="notan-btn notan-btn--primary" data-notan-drawer-toggle="<?php echo esc_attr( (string) $pa['drawer_id'] ); ?>">
										<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
										<span><?php echo esc_html( (string) ( $pa['label'] ?? '' ) ); ?></span>
									</button>
								<?php elseif ( ! empty( $pa['url'] ) ) : ?>
									<a href="<?php echo esc_url( (string) $pa['url'] ); ?>" class="notan-btn notan-btn--primary">
										<span><?php echo esc_html( (string) ( $pa['label'] ?? '' ) ); ?></span>
									</a>
								<?php endif; ?>
							<?php endif; ?>

							<span class="notan-admin-date-pill">
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
								<?php echo esc_html( $jalali_today ); ?>
							</span>

							<?php if ( self::user_has_any_cap( array( 'notan_manage_academy', 'notan_view_financial_reports' ) ) ) : ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=notan-academy-reports' ) ); ?>" class="notan-admin-icon-btn" title="<?php esc_attr_e( 'مرکز گزارش‌ها', 'notan-academy' ); ?>" aria-label="<?php esc_attr_e( 'مرکز گزارش‌ها', 'notan-academy' ); ?>">
									<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
								</a>
							<?php endif; ?>

							<?php if ( self::user_has_any_cap( array( 'notan_manage_academy' ) ) ) : ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=notan-academy-settings' ) ); ?>" class="notan-admin-icon-btn" title="<?php esc_attr_e( 'تنظیمات آکادمی', 'notan-academy' ); ?>" aria-label="<?php esc_attr_e( 'تنظیمات آکادمی', 'notan-academy' ); ?>">
									<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
								</a>
							<?php endif; ?>
						</div>
					</header>

					<?php self::render_notices( $notice, $error, $warning ); ?>

					<div class="notan-admin-content">
		<?php
	}

	/**
	 * Close the unified NOTAN Admin shell and output shared modal markup.
	 *
	 * @return void
	 */
	public static function end() {
		if ( ! self::$shell_open ) {
			return;
		}
		self::$shell_open = false;
		?>
					</div>
				</div>
			</div>

			<div class="notan-modal-backdrop" id="notan-admin-confirm-modal" hidden role="dialog" aria-modal="true" aria-labelledby="notan-confirm-title">
				<div class="notan-modal-card">
					<div class="notan-modal-head">
						<h3 id="notan-confirm-title"><?php esc_html_e( 'تأیید انجام عملیات', 'notan-academy' ); ?></h3>
						<button type="button" class="notan-modal-close" data-notan-confirm-cancel aria-label="<?php esc_attr_e( 'بستن', 'notan-academy' ); ?>">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
						</button>
					</div>
					<p class="notan-modal-message" data-notan-confirm-message><?php esc_html_e( 'آیا از انجام این عملیات اطمینان دارید؟', 'notan-academy' ); ?></p>
					<div class="notan-modal-actions">
						<button type="button" class="notan-btn notan-btn--danger" data-notan-confirm-accept><?php esc_html_e( 'بله، انجام شود', 'notan-academy' ); ?></button>
						<button type="button" class="notan-btn notan-btn--ghost" data-notan-confirm-cancel><?php esc_html_e( 'انصراف', 'notan-academy' ); ?></button>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render standardized feedback alert banners inside the shell.
	 *
	 * @param string $notice  Success notice text.
	 * @param string $error   Error alert text.
	 * @param string $warning Optional warning alert text.
	 * @return void
	 */
	public static function render_notices( $notice = '', $error = '', $warning = '' ) {
		if ( '' !== $error ) :
			?>
			<div class="notan-admin-alert notan-admin-alert--error" role="alert">
				<span class="notan-admin-alert-icon" aria-hidden="true">!</span>
				<p><?php echo esc_html( $error ); ?></p>
			</div>
			<?php
		endif;
		if ( '' !== $warning ) :
			?>
			<div class="notan-admin-alert notan-admin-alert--warn" role="status">
				<span class="notan-admin-alert-icon" aria-hidden="true">!</span>
				<p><?php echo esc_html( $warning ); ?></p>
			</div>
			<?php
		endif;
		if ( '' !== $notice ) :
			?>
			<div class="notan-admin-alert notan-admin-alert--success" role="status">
				<span class="notan-admin-alert-icon" aria-hidden="true">✓</span>
				<p><?php echo esc_html( $notice ); ?></p>
			</div>
			<?php
		endif;
	}

	/**
	 * Open a toggleable Create / Edit drawer panel.
	 *
	 * @param string $id        Unique drawer DOM ID.
	 * @param string $title     Heading displayed inside the drawer.
	 * @param bool   $is_open   Whether the drawer starts expanded (e.g. edit mode or validation error).
	 * @param string $subtitle  Optional helper subtitle.
	 * @param string $close_url Optional URL to navigate to when closing in edit mode.
	 * @return void
	 */
	public static function begin_drawer( $id, $title, $is_open = false, $subtitle = '', $close_url = '' ) {
		?>
		<section
			id="<?php echo esc_attr( $id ); ?>"
			class="notan-drawer-card <?php echo $is_open ? 'is-open' : ''; ?>"
			data-notan-drawer
			data-open="<?php echo $is_open ? 'true' : 'false'; ?>"
			<?php echo $is_open ? '' : 'hidden'; ?>
		>
			<div class="notan-drawer-head">
				<div>
					<h2 class="notan-drawer-title"><?php echo esc_html( $title ); ?></h2>
					<?php if ( '' !== $subtitle ) : ?>
						<p class="notan-drawer-sub"><?php echo esc_html( $subtitle ); ?></p>
					<?php endif; ?>
				</div>
				<?php if ( '' !== $close_url ) : ?>
					<a href="<?php echo esc_url( $close_url ); ?>" class="notan-btn notan-btn--ghost notan-btn--sm"><?php esc_html_e( 'بستن و بازگشت', 'notan-academy' ); ?></a>
				<?php else : ?>
					<button type="button" class="notan-btn notan-btn--ghost notan-btn--sm" data-notan-drawer-close="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'بستن', 'notan-academy' ); ?></button>
				<?php endif; ?>
			</div>
			<div class="notan-drawer-body">
		<?php
	}

	/**
	 * Close an open Create / Edit drawer panel.
	 *
	 * @return void
	 */
	public static function end_drawer() {
		?>
			</div>
		</section>
		<?php
	}

	/**
	 * Render a structured empty state with optional CTA button.
	 *
	 * @param string $title       Empty state title.
	 * @param string $description Guidance copy.
	 * @param string $cta_label   Optional button label.
	 * @param string $drawer_id   Optional drawer ID opened by the CTA.
	 * @param string $cta_url     Optional link URL if not opening a drawer.
	 * @return void
	 */
	public static function render_empty_state( $title, $description = '', $cta_label = '', $drawer_id = '', $cta_url = '' ) {
		?>
		<div class="notan-admin-empty">
			<div class="notan-admin-empty-icon" aria-hidden="true">
				<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="16" rx="3"/><line x1="8" y1="10" x2="16" y2="10"/><line x1="8" y1="14" x2="13" y2="14"/></svg>
			</div>
			<strong><?php echo esc_html( $title ); ?></strong>
			<?php if ( '' !== $description ) : ?>
				<p><?php echo esc_html( $description ); ?></p>
			<?php endif; ?>
			<?php if ( '' !== $cta_label && '' !== $drawer_id ) : ?>
				<button type="button" class="notan-btn notan-btn--primary" data-notan-drawer-toggle="<?php echo esc_attr( $drawer_id ); ?>"><?php echo esc_html( $cta_label ); ?></button>
			<?php elseif ( '' !== $cta_label && '' !== $cta_url ) : ?>
				<a href="<?php echo esc_url( $cta_url ); ?>" class="notan-btn notan-btn--primary"><?php echo esc_html( $cta_label ); ?></a>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render RTL pagination bar when total items exceed per-page limit.
	 *
	 * @param int    $current_page Current 1-based page number.
	 * @param int    $total_items  Total matching items.
	 * @param int    $per_page     Items per page.
	 * @param string $base_url     Base URL preserving active filters.
	 * @return void
	 */
	public static function render_pagination( $current_page, $total_items, $per_page, $base_url ) {
		$current_page = max( 1, absint( $current_page ) );
		$per_page     = max( 1, absint( $per_page ) );
		$total_items  = max( 0, absint( $total_items ) );
		$total_pages  = (int) ceil( $total_items / $per_page );

		if ( $total_pages <= 1 ) {
			return;
		}

		$start_page = max( 1, $current_page - 2 );
		$end_page   = min( $total_pages, $current_page + 2 );
		?>
		<nav class="notan-pagination" aria-label="<?php esc_attr_e( 'صفحه‌بندی جدول', 'notan-academy' ); ?>">
			<span class="notan-pagination-meta">
				<?php
				echo esc_html(
					Notan_Academy_Jalali::to_persian_digits(
						sprintf(
							__( 'صفحه %1$d از %2$d (%3$d مورد)', 'notan-academy' ),
							$current_page,
							$total_pages,
							$total_items
						)
					)
				);
				?>
			</span>
			<div class="notan-pagination-links">
				<?php if ( $current_page > 1 ) : ?>
					<a class="notan-page-link" href="<?php echo esc_url( add_query_arg( 'paged', $current_page - 1, $base_url ) ); ?>"><?php esc_html_e( 'قبلی', 'notan-academy' ); ?></a>
				<?php endif; ?>
				<?php for ( $p = $start_page; $p <= $end_page; $p++ ) : ?>
					<a class="notan-page-link <?php echo $p === $current_page ? 'is-current' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'paged', $p, $base_url ) ); ?>">
						<?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $p ) ); ?>
					</a>
				<?php endfor; ?>
				<?php if ( $current_page < $total_pages ) : ?>
					<a class="notan-page-link" href="<?php echo esc_url( add_query_arg( 'paged', $current_page + 1, $base_url ) ); ?>"><?php esc_html_e( 'بعدی', 'notan-academy' ); ?></a>
				<?php endif; ?>
			</div>
		</nav>
		<?php
	}

	/**
	 * Format a semantic status badge with explicit text label.
	 *
	 * @param string $status       Status key.
	 * @param string $custom_label Optional override label.
	 * @return string
	 */
	public static function status_badge( $status, $custom_label = '' ) {
		$key   = sanitize_key( (string) $status );
		$label = '' !== $custom_label ? $custom_label : Notan_Academy_Jalali::status_label( $key );
		$tone  = '';

		if ( in_array( $key, array( 'active', 'published', 'paid', 'present', 'reviewed', 'completed', 'ok', 'pass', 'sent' ), true ) ) {
			$tone = 'notan-badge--ok';
		} elseif ( in_array( $key, array( 'pending', 'late', 'draft', 'paused', 'needs_followup', 'warn', 'queued' ), true ) ) {
			$tone = 'notan-badge--warn';
		} elseif ( in_array( $key, array( 'inactive', 'suspended', 'cancelled', 'expired', 'refunded', 'failed', 'absent', 'archived', 'fail', 'error' ), true ) ) {
			$tone = 'notan-badge--danger';
		}

		return '<span class="notan-badge ' . esc_attr( $tone ) . '">' . esc_html( $label ) . '</span>';
	}
}
