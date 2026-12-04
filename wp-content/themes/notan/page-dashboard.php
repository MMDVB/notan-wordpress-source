<?php
/**
 * Template Name: پنل کاربری نوتان (Athlete & Coach Dashboard)
 *
 * لایه نمایشی خالص برای رندر پنل ورزشکار یا مربی از طریق افزونه Notan Academy.
 * در صورت غیرفعال بودن افزونه، Fallback ایمن قدیمی استفاده می‌شود.
 *
 * @package Notan
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! is_user_logged_in() ) {
	$login_url   = notan_get_page_url_by_slug( 'login', wp_login_url() );
	$current_url = get_permalink();
	if ( $current_url && ! empty( $_GET['notan_renewal'] ) ) {
		$current_url = add_query_arg( 'notan_renewal', '1', $current_url );
	}
	if ( $current_url ) {
		$login_url = add_query_arg( 'redirect_to', rawurlencode( $current_url ), $login_url );
	}
	wp_safe_redirect( $login_url );
	exit;
}

if ( function_exists( 'notan_academy_is_active' ) && notan_academy_is_active() ) {
	get_header();
	$show_renewal = ! empty( $_GET['notan_renewal'] ) && function_exists( 'notan_academy_render_renewal_portal' );
	?>
	<section class="py-10 bg-mist-50">
		<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
			<?php
			echo $show_renewal
				? notan_academy_render_renewal_portal() // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				: notan_academy_render_dashboard(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</div>
	</section>
	<?php
	get_footer();
	return;
}

if ( ! function_exists( 'notan_get_dashboard_view_data' ) ) {
	get_header();
	echo '<section class="py-10 bg-mist-50"><div class="max-w-3xl mx-auto px-4"><div class="bg-white border border-mist-200 rounded-xl p-8 text-center text-sm text-ink-700">' . esc_html__( 'افزونه مدیریت آکادمی نوتان (Notan Academy) فعال نیست.', 'notan' ) . '</div></div></section>';
	get_footer();
	return;
}

$data       = notan_get_dashboard_view_data();
$base_url   = $data['base_url'];
$active_tab = $data['active_tab'];

$tabs = array(
	'training' => array(
		'label' => __( 'برنامه‌های تمرینی من', 'notan' ),
		'count' => count( $data['online_assignments'] ) + count( $data['inperson_assignments'] ),
	),
	'lms'      => array(
		'label' => __( 'دوره‌های آموزشی', 'notan' ),
		'count' => count( $data['lms_courses'] ),
	),
	'orders'   => array(
		'label' => __( 'سفارش‌ها و مالی (WooCommerce)', 'notan' ),
		'count' => count( $data['wc_orders'] ),
	),
	'profile'  => array(
		'label' => __( 'پروفایل کاربری', 'notan' ),
		'count' => null,
	),
);

get_header();
?>

<section class="py-10 bg-mist-50">
	<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
		<?php require get_template_directory() . '/includes/dashboard/views/membership-card.php'; ?>

		<nav class="notan-dash-nav" aria-label="<?php esc_attr_e( 'ناوبری پنل کاربری', 'notan' ); ?>">
			<?php foreach ( $tabs as $tab_key => $tab_meta ) : ?>
				<?php
				$tab_url   = add_query_arg( 'dash_tab', $tab_key, $base_url );
				$is_active = ( $active_tab === $tab_key );
				?>
				<a href="<?php echo esc_url( $tab_url ); ?>" class="notan-dash-nav-link <?php echo $is_active ? 'is-active' : ''; ?>">
					<span><?php echo esc_html( $tab_meta['label'] ); ?></span>
					<?php if ( null !== $tab_meta['count'] ) : ?>
						<span class="notan-dash-nav-badge tabular-nums"><?php echo esc_html( notan_persian_digits( $tab_meta['count'] ) ); ?></span>
					<?php endif; ?>
				</a>
			<?php endforeach; ?>
		</nav>

		<?php
		switch ( $active_tab ) {
			case 'lms':
				require get_template_directory() . '/includes/dashboard/views/lms-courses-tab.php';
				break;
			case 'orders':
				require get_template_directory() . '/includes/dashboard/views/orders-account-tab.php';
				break;
			case 'profile':
				require get_template_directory() . '/includes/dashboard/views/profile-tab.php';
				break;
			case 'training':
			default:
				require get_template_directory() . '/includes/dashboard/views/training-programs-tab.php';
				break;
		}
		?>
	</div>
</section>

<?php
get_footer();
