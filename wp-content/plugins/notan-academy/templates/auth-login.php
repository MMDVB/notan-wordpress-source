<?php
/**
 * Notan Academy — Frontend Login & Segmented Password/OTP View
 *
 * @var \NotanAcademy\Core\Container $container
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$sms_mgr      = $container->get( 'sms' );
$otp_enabled  = method_exists( $sms_mgr, 'is_otp_enabled' ) && $sms_mgr->is_otp_enabled();
$login_url    = function_exists( 'notan_academy_get_login_url' ) ? notan_academy_get_login_url() : home_url( '/login/' );
$register_url = function_exists( 'notan_academy_get_register_url' ) ? notan_academy_get_register_url() : home_url( '/register/' );
$redirect_to  = isset( $_GET['redirect_to'] ) ? wp_validate_redirect( esc_url_raw( (string) wp_unslash( $_GET['redirect_to'] ) ), '' ) : '';
?>
<div class="notan-fe-shell notan-auth-box" dir="rtl" data-notan-auth-shell>
	<div class="notan-fe-card">
		<div style="text-align:center;margin-bottom:18px;">
			<div style="font-family:var(--font-display,'Outfit',sans-serif);font-weight:800;font-size:20px;letter-spacing:0.1em;color:var(--nt-ink-900);">NOTAN</div>
			<h2 style="margin:4px 0;font-size:19px;color:var(--nt-ink-900);"><?php esc_html_e( 'ورود به حساب کاربری آکادمی', 'notan-academy' ); ?></h2>
			<div class="notan-fe-meta"><?php echo $otp_enabled ? esc_html__( 'ورود با رمز عبور یا کد یک‌بارمصرف پیامکی (OTP)', 'notan-academy' ) : esc_html__( 'پنل اختصاصی ورزشکاران و مربیان آکادمی نوتان', 'notan-academy' ); ?></div>
		</div>

		<?php if ( $otp_enabled ) : ?>
			<div class="notan-auth-tabs" role="tablist" aria-label="<?php esc_attr_e( 'روش ورود', 'notan-academy' ); ?>">
				<button type="button" role="tab" aria-selected="true" class="notan-auth-tab is-active" data-notan-auth-mode="password"><?php esc_html_e( 'رمز عبور', 'notan-academy' ); ?></button>
				<button type="button" role="tab" aria-selected="false" class="notan-auth-tab" data-notan-auth-mode="otp"><?php esc_html_e( 'کد پیامکی (OTP)', 'notan-academy' ); ?></button>
			</div>
		<?php endif; ?>

		<div data-notan-auth-pane="password">
			<form class="notan-fe-form" data-notan-ajax="notan_academy_login">
				<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
				<?php if ( '' !== $redirect_to ) : ?>
					<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $redirect_to ); ?>" />
				<?php endif; ?>
				<label><?php esc_html_e( 'نام کاربری، ایمیل یا شماره موبایل', 'notan-academy' ); ?>
					<input type="text" name="login" required placeholder="09xxxxxxxxx" autocomplete="username" />
				</label>
				<label><?php esc_html_e( 'رمز عبور', 'notan-academy' ); ?>
					<input type="password" name="password" required autocomplete="current-password" />
				</label>
				<label style="flex-direction:row;align-items:center;gap:8px;font-weight:500;">
					<input type="checkbox" name="remember" value="1" style="width:auto;" />
					<?php esc_html_e( 'مرا به خاطر بسپار', 'notan-academy' ); ?>
				</label>
				<button type="submit" class="notan-fe-btn" style="width:100%;"><?php esc_html_e( 'ورود به پنل کاربری', 'notan-academy' ); ?></button>
			</form>
		</div>

		<?php if ( $otp_enabled ) : ?>
			<div data-notan-auth-pane="otp" style="display:none;">
				<form class="notan-fe-form" data-notan-ajax="notan_academy_send_otp" data-notan-otp-send>
					<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
					<label><?php esc_html_e( 'شماره موبایل (ایران)', 'notan-academy' ); ?>
						<input type="text" name="mobile" placeholder="09xxxxxxxxx" required inputmode="tel" />
					</label>
					<button type="submit" class="notan-fe-btn notan-fe-btn--ghost" style="width:100%;"><?php esc_html_e( 'ارسال کد تایید پیامکی', 'notan-academy' ); ?></button>
				</form>
				<form class="notan-fe-form" data-notan-ajax="notan_academy_verify_otp" data-notan-otp-verify style="margin-top:14px;">
					<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
					<?php if ( '' !== $redirect_to ) : ?>
						<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $redirect_to ); ?>" />
					<?php endif; ?>
					<label><?php esc_html_e( 'شماره موبایل تاییدشده', 'notan-academy' ); ?>
						<input type="text" name="mobile" placeholder="09xxxxxxxxx" required inputmode="tel" />
					</label>
					<label><?php esc_html_e( 'کد تایید ۶ رقمی', 'notan-academy' ); ?>
						<input type="text" name="code" inputmode="numeric" maxlength="6" placeholder="------" style="text-align:center;letter-spacing:0.25em;" required />
					</label>
					<button type="submit" class="notan-fe-btn" style="width:100%;"><?php esc_html_e( 'تایید کد و ورود', 'notan-academy' ); ?></button>
				</form>
			</div>
		<?php endif; ?>

		<div style="display:flex;justify-content:space-between;align-items:center;margin-top:14px;padding-top:12px;border-top:1px solid var(--nt-mist-200);font-size:13px;">
			<a href="<?php echo esc_url( $register_url ); ?>" style="color:var(--nt-brand-700);font-weight:700;text-decoration:none;"><?php esc_html_e( 'ثبت‌نام ورزشکار جدید', 'notan-academy' ); ?></a>
			<a href="<?php echo esc_url( add_query_arg( 'notan_reset', '1', $login_url ) ); ?>" style="color:var(--nt-ink-600);text-decoration:none;"><?php esc_html_e( 'فراموشی رمز عبور؟', 'notan-academy' ); ?></a>
		</div>
	</div>
</div>
