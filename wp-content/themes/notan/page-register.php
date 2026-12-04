<?php
/**
 * Template Name: صفحه ثبت‌نام نوتان (Register)
 *
 * لایه نمایشی برگه ثبت‌نام؛ در صورت فعال بودن افزونه Notan Academy شورتکد [notan_register] رندر می‌شود.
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

if ( is_user_logged_in() ) {
	wp_safe_redirect( $dashboard_url );
	exit;
}

if ( function_exists( 'notan_academy_is_active' ) && notan_academy_is_active() ) {
	get_header();
	?>
	<section class="py-14 bg-mist-50">
		<div class="max-w-xl mx-auto px-4 sm:px-6">
			<?php echo do_shortcode( '[notan_register]' ); ?>
		</div>
	</section>
	<?php
	get_footer();
	return;
}

$errors    = array();
$full_name = '';
$username  = '';
$email     = '';

if ( 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['notan_register_submit'] ) ) {
	$nonce = isset( $_POST['notan_register_nonce'] )
		? sanitize_text_field( wp_unslash( $_POST['notan_register_nonce'] ) )
		: '';

	if ( ! wp_verify_nonce( $nonce, 'notan_register_action' ) ) {
		$errors[] = __( 'درخواست نامعتبر است. لطفاً صفحه را تازه‌سازی کرده و دوباره تلاش کنید.', 'notan' );
	} else {
		$full_name        = isset( $_POST['notan_full_name'] ) ? sanitize_text_field( wp_unslash( $_POST['notan_full_name'] ) ) : '';
		$username         = isset( $_POST['notan_username'] ) ? sanitize_user( wp_unslash( $_POST['notan_username'] ), true ) : '';
		$email            = isset( $_POST['notan_email'] ) ? sanitize_email( wp_unslash( $_POST['notan_email'] ) ) : '';
		$password         = isset( $_POST['notan_password'] ) ? (string) wp_unslash( $_POST['notan_password'] ) : '';
		$password_confirm = isset( $_POST['notan_password_confirm'] ) ? (string) wp_unslash( $_POST['notan_password_confirm'] ) : '';

		if ( empty( $full_name ) ) {
			$errors[] = __( 'وارد کردن نام و نام خانوادگی الزامی است.', 'notan' );
		}

		if ( empty( $username ) || ! validate_username( $username ) ) {
			$errors[] = __( 'لطفاً یک نام کاربری معتبر (حروف انگلیسی و عدد) وارد کنید.', 'notan' );
		} elseif ( username_exists( $username ) ) {
			$errors[] = __( 'این نام کاربری قبلاً ثبت شده است.', 'notan' );
		}

		if ( empty( $email ) || ! is_email( $email ) ) {
			$errors[] = __( 'نشانی ایمیل واردشده معتبر نیست.', 'notan' );
		} elseif ( email_exists( $email ) ) {
			$errors[] = __( 'این ایمیل قبلاً در سایت ثبت شده است.', 'notan' );
		}

		if ( strlen( $password ) < 8 ) {
			$errors[] = __( 'رمز عبور باید حداقل ۸ کاراکتر باشد.', 'notan' );
		} elseif ( $password !== $password_confirm ) {
			$errors[] = __( 'رمز عبور و تکرار آن یکسان نیستند.', 'notan' );
		}

		if ( empty( $errors ) ) {
			$user_id = wp_insert_user(
				array(
					'user_login'   => $username,
					'user_pass'    => $password,
					'user_email'   => $email,
					'display_name' => $full_name,
					'first_name'   => $full_name,
					'role'         => 'subscriber',
				)
			);

			if ( is_wp_error( $user_id ) ) {
				$errors[] = $user_id->get_error_message();
			} else {
				wp_set_current_user( $user_id );
				wp_set_auth_cookie( $user_id, true );
				wp_safe_redirect( $dashboard_url );
				exit;
			}
		}
	}
}

$login_url = notan_get_page_url_by_slug( 'login', '/login/' );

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
					<?php esc_html_e( 'ثبت‌نام در باشگاه نوتان', 'notan' ); ?>
				</h1>
			</div>

			<?php if ( ! empty( $errors ) ) : ?>
				<div class="notan-alert-error mb-5" role="alert">
					<ul class="space-y-1" style="margin:0; padding-right:1.15rem;">
						<?php foreach ( $errors as $error_message ) : ?>
							<li><?php echo esc_html( $error_message ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>

			<form method="post" action="" class="space-y-4" novalidate>
				<?php wp_nonce_field( 'notan_register_action', 'notan_register_nonce' ); ?>
				<div>
					<label for="notan_full_name" class="notan-label"><?php esc_html_e( 'نام و نام خانوادگی', 'notan' ); ?></label>
					<input type="text" id="notan_full_name" name="notan_full_name" value="<?php echo esc_attr( $full_name ); ?>" class="notan-input" required />
				</div>
				<div>
					<label for="notan_username" class="notan-label"><?php esc_html_e( 'نام کاربری (انگلیسی)', 'notan' ); ?></label>
					<input type="text" id="notan_username" name="notan_username" value="<?php echo esc_attr( $username ); ?>" class="notan-input" dir="ltr" required />
				</div>
				<div>
					<label for="notan_email" class="notan-label"><?php esc_html_e( 'ایمیل', 'notan' ); ?></label>
					<input type="email" id="notan_email" name="notan_email" value="<?php echo esc_attr( $email ); ?>" class="notan-input" dir="ltr" required />
				</div>
				<div>
					<label for="notan_password" class="notan-label"><?php esc_html_e( 'رمز عبور (حداقل ۸ کاراکتر)', 'notan' ); ?></label>
					<input type="password" id="notan_password" name="notan_password" class="notan-input" dir="ltr" required />
				</div>
				<div>
					<label for="notan_password_confirm" class="notan-label"><?php esc_html_e( 'تکرار رمز عبور', 'notan' ); ?></label>
					<input type="password" id="notan_password_confirm" name="notan_password_confirm" class="notan-input" dir="ltr" required />
				</div>
				<button type="submit" name="notan_register_submit" value="1" class="notan-btn-primary w-full">
					<?php esc_html_e( 'ایجاد حساب کاربری', 'notan' ); ?>
				</button>
			</form>

			<div class="mt-6 pt-5 border-t border-mist-200 text-center text-xs">
				<span class="text-ink-600"><?php esc_html_e( 'قبلاً ثبت‌نام کرده‌اید؟', 'notan' ); ?></span>
				<a href="<?php echo esc_url( $login_url ); ?>" class="text-brand-600 hover:text-brand-700 font-bold">
					<?php esc_html_e( 'ورود به حساب کاربری', 'notan' ); ?>
				</a>
			</div>
		</div>
	</div>
</section>

<?php
get_footer();
