<?php
/**
 * Notan Academy — Public Athlete Registration View (Mockup 25)
 *
 * @var \NotanAcademy\Core\Container $container
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$settings  = $container->get( 'settings_service' )->get_all();
$schema    = $container->get( 'registration_config_service' )->get_form_schema();
$fields    = is_array( $schema['fields'] ?? null ) ? $schema['fields'] : array();
$sports    = function_exists( 'notan_academy_get_sports' ) ? notan_academy_get_sports() : array();
$login_url = function_exists( 'notan_academy_get_login_url' ) ? notan_academy_get_login_url() : home_url( '/login/' );
?>
<div class="notan-fe-shell" style="max-width:620px;" dir="rtl">
	<div class="notan-auth-card">
		<div class="notan-auth-banner">
			<div class="notan-auth-banner-brand">NOTAN</div>
			<h2><?php esc_html_e( 'ثبت‌نام ورزشکار در آکادمی نوتان', 'notan-academy' ); ?></h2>
			<div class="notan-auth-banner-sub"><?php echo esc_html( (string) $settings['academy_name'] ); ?> · <?php esc_html_e( 'عضویت و دریافت برنامه تمرینی', 'notan-academy' ); ?></div>
		</div>

		<div class="notan-auth-body">
			<?php if ( empty( $settings['registration_enabled'] ) ) : ?>
				<div class="notan-fe-alert notan-fe-alert--error"><?php esc_html_e( 'ثبت‌نام عمومی در حال حاضر توسط مدیریت غیرفعال است.', 'notan-academy' ); ?></div>
			<?php else : ?>
				<form class="notan-fe-form" data-notan-ajax="notan_academy_register">
					<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>

					<div class="notan-fe-form-row-2">
						<label><?php esc_html_e( 'نام', 'notan-academy' ); ?><input type="text" name="first_name" required /></label>
						<label><?php esc_html_e( 'نام خانوادگی', 'notan-academy' ); ?><input type="text" name="last_name" required /></label>
					</div>

					<div class="notan-fe-form-row-2">
						<label><?php esc_html_e( 'شماره موبایل (ایران)', 'notan-academy' ); ?><input type="text" name="mobile" inputmode="tel" placeholder="09xxxxxxxxx" <?php echo ! empty( $schema['require_mobile'] ) ? 'required' : ''; ?> /></label>
						<label><?php esc_html_e( 'ایمیل', 'notan-academy' ); ?><input type="email" name="email" <?php echo ! empty( $schema['require_email'] ) ? 'required' : ''; ?> /></label>
					</div>

					<div class="notan-fe-form-row-2">
						<label><?php esc_html_e( 'رمز عبور (حداقل ۸ کاراکتر شامل حرف انگلیسی و عدد)', 'notan-academy' ); ?><input type="password" name="password" minlength="8" required autocomplete="new-password" /></label>
						<label><?php esc_html_e( 'رشته ورزشی اصلی', 'notan-academy' ); ?>
							<select name="primary_sport_id">
								<option value="0"><?php esc_html_e( 'انتخاب رشته ورزشی...', 'notan-academy' ); ?></option>
								<?php foreach ( $sports as $sp ) : ?>
									<option value="<?php echo esc_attr( (string) ( $sp['id'] ?? 0 ) ); ?>"><?php echo esc_html( (string) ( $sp['name'] ?? $sp['title'] ?? '' ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
					</div>

					<?php if ( ! empty( $fields['birth_date']['enabled'] ) || ! empty( $fields['emergency_contact']['enabled'] ) ) : ?>
						<div class="notan-fe-form-row-2">
							<?php if ( ! empty( $fields['birth_date']['enabled'] ) ) : ?>
								<label><?php echo esc_html( (string) ( $fields['birth_date']['label'] ?? 'تاریخ تولد' ) ); ?><input type="date" name="birth_date" <?php echo ! empty( $schema['require_birth_date'] ) || ! empty( $fields['birth_date']['required'] ) ? 'required' : ''; ?> /></label>
							<?php endif; ?>

							<?php if ( ! empty( $fields['emergency_contact']['enabled'] ) ) : ?>
								<label><?php echo esc_html( (string) ( $fields['emergency_contact']['label'] ?? 'تماس اضطراری' ) ); ?><input type="text" name="emergency_contact" placeholder="09xxxxxxxxx" <?php echo ! empty( $schema['require_emergency_contact'] ) || ! empty( $fields['emergency_contact']['required'] ) ? 'required' : ''; ?> /></label>
							<?php endif; ?>
						</div>
					<?php endif; ?>

					<?php if ( ! empty( $schema['show_health_intake'] ) ) : ?>
						<div style="background:var(--nt-mist-100);padding:12px 14px;border-radius:12px;border:1px solid var(--nt-mist-200);">
							<label style="flex-direction:row;align-items:center;gap:8px;cursor:pointer;">
								<input type="checkbox" name="has_injury_flag" value="1" style="width:auto;" data-notan-injury-toggle />
								<?php esc_html_e( 'سابقه آسیب‌دیدگی مفصلی، ستون فقرات یا محدودیت پزشکی دارم', 'notan-academy' ); ?>
							</label>
							<div data-notan-injury-box style="display:none;margin-top:10px;">
								<label><?php esc_html_e( 'توضیح آسیب‌دیدگی و محدودیت‌های حرکتی (محرمانه مربی)', 'notan-academy' ); ?>
									<textarea name="injuries" rows="2" placeholder="<?php esc_attr_e( 'زانو، کمر، شانه یا جراحی قبلی...', 'notan-academy' ); ?>"></textarea>
								</label>
							</div>
							<?php if ( ! empty( $schema['require_medical_consent'] ) ) : ?>
								<input type="hidden" name="health_profile_submitted" value="1" />
								<label style="flex-direction:row;align-items:flex-start;gap:8px;margin-top:10px;font-weight:500;cursor:pointer;">
									<input type="checkbox" name="medical_consent" value="1" style="width:auto;margin-top:3px;" required />
									<span><?php echo esc_html( (string) ( $schema['medical_consent_text'] ?? 'صحت اطلاعات سلامت را تأیید می‌کنم.' ) ); ?></span>
								</label>
							<?php endif; ?>
						</div>
					<?php endif; ?>

					<button type="submit" class="notan-fe-btn" style="width:100%;height:42px;"><?php esc_html_e( 'تکمیل ثبت‌نام و ورود به پنل', 'notan-academy' ); ?></button>
				</form>
			<?php endif; ?>

			<div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--nt-mist-200);text-align:center;font-size:13px;">
				<span class="notan-fe-meta"><?php esc_html_e( 'قبلاً ثبت‌نام کرده‌اید؟', 'notan-academy' ); ?></span>
				<a href="<?php echo esc_url( $login_url ); ?>" style="color:var(--nt-brand-700);font-weight:700;text-decoration:none;margin-right:4px;"><?php esc_html_e( 'ورود به حساب کاربری', 'notan-academy' ); ?></a>
			</div>
		</div>
	</div>
</div>
