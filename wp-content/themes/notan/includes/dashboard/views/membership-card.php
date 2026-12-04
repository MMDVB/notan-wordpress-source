<?php
/**
 * Notan Dashboard Partial — Athlete Membership Card
 *
 * کارت وضعیت عضویت ورزشکار مطابق طرح مرجع نوتان:
 * - نمایش نام کامل، کد عضویت، وضعیت فعلی، تاریخ انقضای شمسی و روزهای باقی‌مانده
 * - هشدار نزدیک شدن به انقضا / منقضی شدن همراه با دکمه تمدید متصل به محصول واقعی ووکامرس
 *
 * @package Notan
 * @var array $data داده‌های کنترلر داشبورد.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$membership = $data['membership'];
$user       = $data['user'];

$status_class = 'text-brand-600';
if ( $membership['is_expired'] ) {
	$status_class = 'text-danger';
} elseif ( ! $membership['has_membership'] ) {
	$status_class = 'text-ink-600';
}
?>
<div class="bg-white border border-mist-200 rounded-xl p-6 sm:p-8 mb-8 notan-dash-card">
	<div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
		<div class="flex items-start sm:items-center gap-4">
			<div class="w-14 h-14 rounded-xl bg-ink-900 text-brand-400 font-extrabold text-lg flex items-center justify-center shrink-0 overflow-hidden">
				<?php if ( ! empty( $user['avatar_url'] ) ) : ?>
					<img
						src="<?php echo esc_url( $user['avatar_url'] ); ?>"
						alt="<?php echo esc_attr( $membership['full_name'] ); ?>"
						class="w-full h-full object-cover"
					/>
				<?php else : ?>
					<?php echo esc_html( $user['initials'] ); ?>
				<?php endif; ?>
			</div>

			<div>
				<div class="flex flex-wrap items-center gap-2.5 text-xs text-ink-700 mb-1">
					<span class="font-semibold <?php echo esc_attr( $status_class ); ?>">
						<?php echo esc_html( sprintf( 'وضعیت: %s', $membership['status_label'] ) ); ?>
					</span>
					<span aria-hidden="true">&middot;</span>
					<span class="tabular-nums">
						<?php echo esc_html( sprintf( 'کد عضویت: %s', notan_persian_digits( $membership['member_code'] ) ) ); ?>
					</span>
				</div>
				<h1 class="text-xl sm:text-2xl font-extrabold text-ink-900">
					<?php echo esc_html( $membership['full_name'] ); ?>
				</h1>
				<p class="text-xs sm:text-sm text-ink-600 mt-1">
					<?php
					echo esc_html(
						$membership['has_membership']
							? $membership['plan_name']
							: __( 'هنوز اشتراک باشگاهی برای حساب شما فعال نشده است', 'notan' )
					);
					?>
				</p>
			</div>
		</div>

		<div class="flex flex-wrap items-center gap-6 sm:gap-8 pt-4 lg:pt-0 border-t lg:border-t-0 border-mist-200">
			<div>
				<div class="text-xs text-ink-600"><?php esc_html_e( 'تاریخ انقضا', 'notan' ); ?></div>
				<div class="text-base font-bold text-ink-900 tabular-nums mt-0.5">
					<?php echo esc_html( $membership['expiry_jalali'] ); ?>
				</div>
			</div>

			<div>
				<div class="text-xs text-ink-600"><?php esc_html_e( 'اعتبار باقی‌مانده', 'notan' ); ?></div>
				<div class="text-base font-bold tabular-nums mt-0.5 <?php echo ( $membership['is_expired'] || $membership['is_expiring_soon'] ) ? 'text-ink-900' : 'text-brand-600'; ?>">
					<?php
					if ( $membership['has_membership'] && ! empty( $membership['expiry_raw'] ) ) {
						echo esc_html( sprintf( '%s روز', notan_persian_digits( $membership['days_remaining'] ) ) );
					} else {
						echo '—';
					}
					?>
				</div>
			</div>

			<div class="flex items-center gap-2">
				<a
					href="<?php echo esc_url( $data['courses_archive_url'] ); ?>"
					class="h-10 px-4 rounded-lg border border-slate-300 bg-mist-50 hover:bg-mist-100 text-ink-800 text-xs font-semibold transition-colors inline-flex items-center whitespace-nowrap shrink-0"
				>
					<?php esc_html_e( 'افزودن دوره جدید', 'notan' ); ?>
				</a>
			</div>
		</div>
	</div>

	<?php if ( ! $membership['has_membership'] ) : ?>
		<div class="mt-6 p-4 sm:p-5 rounded-xl bg-mist-100 border border-mist-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
			<div class="text-xs sm:text-sm text-ink-700 leading-relaxed">
				<?php esc_html_e( 'در حال حاضر عضویت فعالی روی پرونده شما ثبت نشده است. برای استفاده از امکانات باشگاهی می‌توانید اشتراک تهیه کنید یا با پذیرش باشگاه تماس بگیرید.', 'notan' ); ?>
			</div>
			<a
				href="<?php echo esc_url( $membership['renewal_url'] ); ?>"
				class="h-10 px-5 rounded-lg bg-brand-500 hover:bg-brand-600 text-white text-xs sm:text-sm font-semibold transition-colors inline-flex items-center justify-center whitespace-nowrap shrink-0"
			>
				<?php esc_html_e( 'خرید عضویت باشگاه', 'notan' ); ?>
			</a>
		</div>
	<?php elseif ( $membership['is_expired'] ) : ?>
		<div class="mt-6 p-4 sm:p-5 rounded-xl bg-gradient-to-l from-ink-900 to-ink-800 text-mist-50 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
			<div class="flex items-start gap-3">
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" class="text-danger-soft mt-0.5 shrink-0" aria-hidden="true">
					<circle cx="12" cy="12" r="10"></circle>
					<line x1="12" y1="8" x2="12" y2="12"></line>
					<line x1="12" y1="16" x2="12.01" y2="16"></line>
				</svg>
				<div>
					<div class="text-sm font-bold text-mist-50">
						<?php esc_html_e( 'اعتبار عضویت شما به پایان رسیده است', 'notan' ); ?>
					</div>
					<p class="text-xs text-mist-200 mt-1">
						<?php esc_html_e( 'برای ادامه استفاده از برنامه‌های باشگاهی و رزرو جلسات حضوری، عضویت خود را از طریق فروشگاه تمدید کنید.', 'notan' ); ?>
					</p>
				</div>
			</div>
			<a
				href="<?php echo esc_url( $membership['renewal_url'] ); ?>"
				class="h-10 px-5 rounded-lg bg-brand-500 hover:bg-brand-600 text-white text-xs sm:text-sm font-semibold transition-colors inline-flex items-center justify-center whitespace-nowrap shrink-0"
			>
				<?php esc_html_e( 'تمدید فوری عضویت', 'notan' ); ?>
			</a>
		</div>
	<?php elseif ( $membership['is_expiring_soon'] ) : ?>
		<div class="mt-6 p-4 sm:p-5 rounded-xl bg-gradient-to-l from-ink-900 to-ink-800 text-mist-50 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
			<div class="flex items-start gap-3">
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" class="text-brand-300 mt-0.5 shrink-0" aria-hidden="true">
					<circle cx="12" cy="12" r="10"></circle>
					<line x1="12" y1="8" x2="12" y2="12"></line>
					<line x1="12" y1="16" x2="12.01" y2="16"></line>
				</svg>
				<div>
					<div class="text-sm font-bold text-mist-50">
						<?php
						echo esc_html(
							sprintf(
								'هشدار تمدید عضویت — تنها %s روز تا پایان اعتبار باقی مانده است',
								notan_persian_digits( $membership['days_remaining'] )
							)
						);
						?>
					</div>
					<p class="text-xs text-mist-200 mt-1">
						<?php esc_html_e( 'برای حفظ دسترسی بی‌وقفه به برنامه‌های آنلاین و جلسات حضوری باشگاه، اشتراک خود را تمدید کنید.', 'notan' ); ?>
					</p>
				</div>
			</div>
			<a
				href="<?php echo esc_url( $membership['renewal_url'] ); ?>"
				class="h-10 px-5 rounded-lg bg-brand-500 hover:bg-brand-600 text-white text-xs sm:text-sm font-semibold transition-colors inline-flex items-center justify-center whitespace-nowrap shrink-0"
			>
				<?php esc_html_e( 'تمدید عضویت', 'notan' ); ?>
			</a>
		</div>
	<?php else : ?>
		<div class="mt-6 p-4 rounded-xl bg-mist-100 border border-mist-200 flex items-center gap-3 text-xs sm:text-sm text-ink-800">
			<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" class="text-brand-600 shrink-0" aria-hidden="true">
				<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
				<polyline points="22 4 12 14.01 9 11.01"></polyline>
			</svg>
			<span>
				<?php
				printf(
					/* translators: %s: Jalali expiry date */
					wp_kses_post( __( 'عضویت شما تا تاریخ <strong class="tabular-nums">%s</strong> معتبر است.', 'notan' ) ),
					esc_html( $membership['expiry_jalali'] )
				);
				?>
			</span>
		</div>
	<?php endif; ?>
</div>
