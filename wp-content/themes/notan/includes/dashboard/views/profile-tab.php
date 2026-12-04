<?php
/**
 * Notan Dashboard Partial — Athlete Profile & Account Settings Tab
 *
 * نمایش اطلاعات پروفایل کاربر لاگین‌شده وردپرس و اطلاعات تماس مشتری ووکامرس
 * همراه با لینک‌های امن ویرایش اطلاعات و خروج از حساب.
 *
 * @package Notan
 * @var array $data داده‌های کنترلر داشبورد.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$user        = $data['user'];
$wc_customer = $data['wc_customer'];
?>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
	<div class="lg:col-span-7 bg-white border border-mist-200 rounded-xl p-6">
		<h2 class="text-lg font-extrabold text-ink-900 mb-5"><?php esc_html_e( 'مشخصات حساب کاربری ورزشکار', 'notan' ); ?></h2>

		<dl class="divide-y divide-mist-200 text-sm" style="margin:0;">
			<div class="py-3 flex items-center justify-between gap-4">
				<dt class="text-ink-600"><?php esc_html_e( 'نام و نام خانوادگی', 'notan' ); ?></dt>
				<dd class="font-bold text-ink-900" style="margin:0;"><?php echo esc_html( $user['full_name'] ); ?></dd>
			</div>
			<div class="py-3 flex items-center justify-between gap-4">
				<dt class="text-ink-600"><?php esc_html_e( 'نام کاربری', 'notan' ); ?></dt>
				<dd class="font-semibold text-ink-800" dir="ltr" style="margin:0;"><?php echo esc_html( $user['username'] ); ?></dd>
			</div>
			<div class="py-3 flex items-center justify-between gap-4">
				<dt class="text-ink-600"><?php esc_html_e( 'ایمیل', 'notan' ); ?></dt>
				<dd class="font-semibold text-ink-800" dir="ltr" style="margin:0;"><?php echo esc_html( $user['email'] ); ?></dd>
			</div>
			<div class="py-3 flex items-center justify-between gap-4">
				<dt class="text-ink-600"><?php esc_html_e( 'تاریخ عضویت در سایت', 'notan' ); ?></dt>
				<dd class="font-semibold text-ink-800 tabular-nums" style="margin:0;"><?php echo esc_html( $user['registered'] ); ?></dd>
			</div>
			<?php if ( ! empty( $wc_customer['phone'] ) ) : ?>
				<div class="py-3 flex items-center justify-between gap-4">
					<dt class="text-ink-600"><?php esc_html_e( 'شماره تماس (صورت‌حساب)', 'notan' ); ?></dt>
					<dd class="font-semibold text-ink-800 tabular-nums" dir="ltr" style="margin:0;"><?php echo esc_html( notan_persian_digits( $wc_customer['phone'] ) ); ?></dd>
				</div>
			<?php endif; ?>
			<?php if ( ! empty( $wc_customer['address'] ) || ! empty( $wc_customer['city'] ) ) : ?>
				<div class="py-3 flex items-center justify-between gap-4">
					<dt class="text-ink-600"><?php esc_html_e( 'نشانی ثبت‌شده', 'notan' ); ?></dt>
					<dd class="font-semibold text-ink-800 text-left" style="margin:0;">
						<?php echo esc_html( trim( $wc_customer['city'] . ' - ' . $wc_customer['address'] ) ); ?>
					</dd>
				</div>
			<?php endif; ?>
		</dl>
	</div>

	<div class="lg:col-span-5 bg-white border border-mist-200 rounded-xl p-6 flex flex-col justify-between gap-6">
		<div>
			<h3 class="text-base font-bold text-ink-900 mb-3"><?php esc_html_e( 'تنظیمات و امنیت حساب', 'notan' ); ?></h3>
			<p class="text-xs sm:text-sm text-ink-600 leading-relaxed mb-5">
				<?php esc_html_e( 'برای تغییر رمز عبور، بروزرسانی نام یا ویرایش نشانی ارسال تجهیزات فروشگاه می‌توانید از بخش‌های زیر اقدام کنید.', 'notan' ); ?>
			</p>

			<div class="space-y-2.5">
				<?php if ( $wc_customer['active'] ) : ?>
					<a href="<?php echo esc_url( $wc_customer['edit_account_url'] ); ?>" class="w-full h-10 px-4 rounded-lg border border-mist-200 bg-mist-50 hover:bg-mist-100 text-ink-800 text-xs font-semibold flex items-center justify-between">
						<span><?php esc_html_e( 'ویرایش مشخصات و تغییر رمز عبور', 'notan' ); ?></span>
						<span>&larr;</span>
					</a>
					<a href="<?php echo esc_url( $wc_customer['edit_address_url'] ); ?>" class="w-full h-10 px-4 rounded-lg border border-mist-200 bg-mist-50 hover:bg-mist-100 text-ink-800 text-xs font-semibold flex items-center justify-between">
						<span><?php esc_html_e( 'مدیریت آدرس‌ها', 'notan' ); ?></span>
						<span>&larr;</span>
					</a>
				<?php else : ?>
					<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>" class="w-full h-10 px-4 rounded-lg border border-mist-200 bg-mist-50 hover:bg-mist-100 text-ink-800 text-xs font-semibold flex items-center justify-between">
						<span><?php esc_html_e( 'تغییر یا بازیابی رمز عبور', 'notan' ); ?></span>
						<span>&larr;</span>
					</a>
				<?php endif; ?>
			</div>
		</div>

		<div class="pt-4 border-t border-mist-200">
			<a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>" class="w-full h-10 px-4 rounded-lg bg-ink-900 hover:bg-ink-800 text-mist-50 text-xs font-semibold inline-flex items-center justify-center">
				<?php esc_html_e( 'خروج امن از حساب کاربری', 'notan' ); ?>
			</a>
		</div>
	</div>
</div>
