<?php
/**
 * Notan Academy — Frontend Password Reset Request & Completion View
 *
 * @var \NotanAcademy\Core\Container $container
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$preset_login = isset( $_GET['login'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['login'] ) ) : '';
$preset_key   = isset( $_GET['key'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['key'] ) ) : '';
$has_token    = ( '' !== $preset_login && '' !== $preset_key );
?>
<div class="notan-fe-shell notan-auth-box" dir="rtl">
	<div class="notan-auth-card">
		<div class="notan-auth-banner">
			<div class="notan-auth-banner-brand">NOTAN</div>
			<h2><?php esc_html_e( 'بازیابی رمز عبور آکادمی نوتان', 'notan-academy' ); ?></h2>
			<div class="notan-auth-banner-sub"><?php esc_html_e( 'تنظیم مجدد رمز عبور حساب کاربری', 'notan-academy' ); ?></div>
		</div>

		<div class="notan-auth-body">
			<?php if ( ! $has_token ) : ?>
				<form class="notan-fe-form" data-notan-ajax="notan_academy_password_reset_request">
					<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
					<p class="notan-fe-meta" style="margin:0 0 4px;line-height:1.7;"><?php esc_html_e( 'ایمیل، نام کاربری یا شماره موبایل ثبت‌شده خود را وارد کنید تا لینک تغییر رمز برایتان ارسال شود.', 'notan-academy' ); ?></p>
					<label><?php esc_html_e( 'ایمیل یا نام کاربری یا موبایل', 'notan-academy' ); ?>
						<input type="text" name="login" required placeholder="name@example.com / 09xxxxxxxxx" />
					</label>
					<button type="submit" class="notan-fe-btn" style="width:100%;height:42px;"><?php esc_html_e( 'ارسال لینک بازیابی', 'notan-academy' ); ?></button>
				</form>
			<?php else : ?>
				<form class="notan-fe-form" data-notan-ajax="notan_academy_password_reset_complete">
					<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
					<input type="hidden" name="login" value="<?php echo esc_attr( $preset_login ); ?>" />
					<input type="hidden" name="key" value="<?php echo esc_attr( $preset_key ); ?>" />
					<label><?php esc_html_e( 'رمز عبور جدید (حداقل ۸ کاراکتر شامل حرف انگلیسی و عدد)', 'notan-academy' ); ?>
						<input type="password" name="password" minlength="8" required />
					</label>
					<button type="submit" class="notan-fe-btn" style="width:100%;height:42px;"><?php esc_html_e( 'ثبت رمز عبور جدید', 'notan-academy' ); ?></button>
				</form>
			<?php endif; ?>

			<div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--nt-mist-200);text-align:center;">
				<a href="<?php echo esc_url( function_exists( 'notan_academy_get_login_url' ) ? notan_academy_get_login_url() : home_url( '/login/' ) ); ?>" style="color:var(--nt-brand-700);font-weight:700;text-decoration:none;font-size:13px;"><?php esc_html_e( 'بازگشت به صفحه ورود', 'notan-academy' ); ?></a>
			</div>
		</div>
	</div>
</div>
