<?php
/**
 * Template Name: صفحه ورود نوتان (Login)
 *
 * لایه نمایشی برگه ورود؛ در صورت فعال بودن افزونه Notan Academy شورتکد [notan_login] رندر می‌شود.
 *
 * @package Notan
 * @since 2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dashboard_url = function_exists( 'notan_academy_get_dashboard_url' )
	? notan_academy_get_dashboard_url()
	: notan_get_page_url_by_slug( 'dashboard', '/dashboard/' );
$redirect_to   = isset( $_GET['redirect_to'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ), $dashboard_url ) : $dashboard_url;

if ( is_user_logged_in() ) {
	wp_safe_redirect( $redirect_to );
	exit;
}

if ( function_exists( 'notan_academy_is_active' ) && notan_academy_is_active() ) {
	get_header();
	?>
	<section class="py-14 bg-mist-50">
		<div class="max-w-lg mx-auto px-4 sm:px-6">
			<?php echo do_shortcode( '[notan_login]' ); ?>
		</div>
	</section>
	<?php
	get_footer();
	return;
}

$login_status = isset( $_GET['login'] ) ? sanitize_text_field( wp_unslash( $_GET['login'] ) ) : '';
$logged_out   = isset( $_GET['loggedout'] ) ? sanitize_text_field( wp_unslash( $_GET['loggedout'] ) ) : '';
$registered   = isset( $_GET['registered'] ) ? sanitize_text_field( wp_unslash( $_GET['registered'] ) ) : '';
$register_url = notan_get_page_url_by_slug( 'register', '/register/' );

get_header();
?>

<section class="py-14 bg-mist-50">
	<div class="max-w-md mx-auto px-4 sm:px-6">
		<div class="bg-white rounded-xl border border-mist-200 p-6 sm:p-8 shadow-sm">
			<div class="text-center mb-6">
				<span class="inline-block px-3 py-1.5 rounded-md bg-brand-50 text-brand-700 text-xs font-bold border border-brand-100 mb-3">
					NOTAN &middot; SINCE 2026
				</span>
				<h1 class="text-2xl font-extrabold text-ink-900">
					<?php esc_html_e( 'ورود به حساب کاربری نوتان', 'notan' ); ?>
				</h1>
				<p class="text-sm text-ink-600 mt-2">
					<?php esc_html_e( 'برای دسترسی به برنامه‌های تمرینی، کلاس‌ها و سفارش‌ها وارد شوید.', 'notan' ); ?>
				</p>
			</div>

			<?php if ( 'failed' === $login_status || 'empty' === $login_status ) : ?>
				<div class="notan-alert-error mb-5" role="alert">
					<?php esc_html_e( 'نام کاربری یا رمز عبور اشتباه است. لطفاً دوباره بررسی و تلاش کنید.', 'notan' ); ?>
				</div>
			<?php elseif ( 'true' === $logged_out ) : ?>
				<div class="notan-alert-success mb-5" role="status">
					<?php esc_html_e( 'با موفقیت از حساب کاربری خود خارج شدید.', 'notan' ); ?>
				</div>
			<?php elseif ( 'true' === $registered ) : ?>
				<div class="notan-alert-success mb-5" role="status">
					<?php esc_html_e( 'ثبت‌نام شما انجام شد. اکنون می‌توانید وارد حساب کاربری خود شوید.', 'notan' ); ?>
				</div>
			<?php endif; ?>

			<div class="notan-wp-login-wrap">
				<?php
				wp_login_form(
					array(
						'echo'           => true,
						'redirect'       => esc_url_raw( $dashboard_url ),
						'form_id'        => 'loginform',
						'label_username' => __( 'نام کاربری یا ایمیل', 'notan' ),
						'label_password' => __( 'رمز عبور', 'notan' ),
						'label_remember' => __( 'مرا به خاطر بسپار', 'notan' ),
						'label_log_in'   => __( 'ورود به پنل کاربری', 'notan' ),
						'remember'       => true,
					)
				);
				?>
			</div>

			<div class="mt-6 pt-5 border-t border-mist-200 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs">
				<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>" class="text-ink-600 hover:text-ink-900 font-medium">
					<?php esc_html_e( 'رمز عبور خود را فراموش کرده‌اید؟', 'notan' ); ?>
				</a>
				<a href="<?php echo esc_url( $register_url ); ?>" class="text-brand-600 hover:text-brand-700 font-bold">
					<?php esc_html_e( 'حساب ندارید؟ ثبت‌نام در نوتان', 'notan' ); ?>
				</a>
			</div>
		</div>
	</div>
</section>

<?php
get_footer();
