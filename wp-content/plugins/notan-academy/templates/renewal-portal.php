<?php
/**
 * Notan Academy — Restricted Renewal Portal & Payment History View
 *
 * @var \NotanAcademy\Core\Container $container
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$uid         = get_current_user_id();
$ent_svc     = $container->get( 'entitlement_service' );
$entitlement = $uid > 0 ? $ent_svc->evaluate_user_entitlement( $uid ) : array( 'state' => 'none', 'restricted_renewal' => true );
$options     = $ent_svc->get_renewal_options();
$payments    = $uid > 0 ? $container->get( 'payment_service' )->list_payments( array( 'user_id' => $uid, 'limit' => 20 ) ) : array();
?>
<div class="notan-fe-shell" dir="rtl">
	<div class="notan-fe-hero">
		<div>
			<span class="notan-fe-hero-kicker"><?php esc_html_e( 'مدیریت عضویت', 'notan-academy' ); ?></span>
			<h2><?php esc_html_e( 'درگاه تمدید اشتراک و سوابق پرداخت', 'notan-academy' ); ?></h2>
			<div class="notan-fe-hero-sub">
				<?php if ( ! empty( $entitlement['in_grace_period'] ) ) : ?>
					<?php echo esc_html( sprintf( __( 'دوره تنفس فعال است (%s روز باقیمانده تا محدودیت دسترسی)', 'notan-academy' ), Notan_Academy_Jalali::to_persian_digits( (int) ( $entitlement['grace_days_remaining'] ?? 0 ) ) ) ); ?>
				<?php elseif ( ! empty( $entitlement['restricted_renewal'] ) ) : ?>
					<?php esc_html_e( 'اعتبار اشتراک شما به پایان رسیده است؛ برای دسترسی مجدد به برنامه‌ها و کلاس‌ها اشتراک خود را تمدید کنید.', 'notan-academy' ); ?>
				<?php else : ?>
					<?php esc_html_e( 'اشتراک شما در حال حاضر فعال است. همچنین می‌توانید پلن‌های جدید را تمدید یا خریداری کنید.', 'notan-academy' ); ?>
				<?php endif; ?>
			</div>
		</div>
		<?php if ( is_user_logged_in() ) : ?>
			<a href="<?php echo esc_url( function_exists( 'notan_academy_get_dashboard_url' ) ? notan_academy_get_dashboard_url() : home_url( '/dashboard/' ) ); ?>" class="notan-fe-btn"><?php esc_html_e( 'بازگشت به پنل کاربری', 'notan-academy' ); ?></a>
		<?php endif; ?>
	</div>

	<div class="notan-fe-grid" style="margin-bottom:20px;">
		<?php if ( empty( $options ) ) : ?>
			<div class="notan-empty-state"><?php esc_html_e( 'در حال حاضر پلن فعالی برای تمدید آنلاین ثبت نشده است. لطفاً با پذیرش آکادمی تماس بگیرید.', 'notan-academy' ); ?></div>
		<?php else : ?>
			<?php foreach ( $options as $opt ) : ?>
				<div class="notan-fe-card notan-fe-plan-card">
					<div>
						<span class="notan-fe-badge is-done" style="margin-bottom:10px;">
							<?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $opt['duration_days'] . ' روز اعتبار' ) ); ?>
						</span>
						<h3 style="margin:0 0 8px;font-size:17px;font-weight:800;color:var(--nt-ink-900);"><?php echo esc_html( $opt['title'] ); ?></h3>
						<div style="font-size:21px;font-weight:800;color:var(--nt-brand-700);margin-bottom:10px;">
							<?php echo esc_html( Notan_Academy_Jalali::format_toman( (int) $opt['price_toman'] ) ); ?>
						</div>
						<?php if ( '' !== $opt['description'] ) : ?>
							<p class="notan-fe-meta" style="margin-bottom:16px;line-height:1.7;"><?php echo esc_html( $opt['description'] ); ?></p>
						<?php endif; ?>
					</div>
					<?php if ( '' !== $opt['checkout_url'] ) : ?>
						<a href="<?php echo esc_url( $opt['checkout_url'] ); ?>" class="notan-fe-btn" style="width:100%;box-sizing:border-box;"><?php esc_html_e( 'پرداخت و تمدید فوری', 'notan-academy' ); ?></a>
					<?php else : ?>
						<span class="notan-fe-meta"><?php esc_html_e( 'هماهنگی از طریق پذیرش باشگاه', 'notan-academy' ); ?></span>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		<?php endif; ?>
	</div>

	<?php if ( is_user_logged_in() ) : ?>
		<div class="notan-fe-card">
			<h3 style="margin:0 0 14px;font-size:16px;font-weight:800;color:var(--nt-ink-900);"><?php esc_html_e( 'تاریخچه پرداخت‌ها و فاکتورهای شما', 'notan-academy' ); ?></h3>
			<div style="overflow-x:auto;">
				<table class="notan-fe-table">
					<thead><tr><th><?php esc_html_e( 'شماره فاکتور', 'notan-academy' ); ?></th><th><?php esc_html_e( 'مبلغ (تومان)', 'notan-academy' ); ?></th><th><?php esc_html_e( 'وضعیت', 'notan-academy' ); ?></th></tr></thead>
					<tbody>
						<?php if ( empty( $payments ) ) : ?>
							<tr><td colspan="3"><?php esc_html_e( 'تراکنشی ثبت نشده است.', 'notan-academy' ); ?></td></tr>
						<?php else : ?>
							<?php foreach ( $payments as $pay ) : ?>
								<tr>
									<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (string) ( $pay['invoice_ref'] ?? '#' . $pay['id'] ) ) ); ?></td>
									<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( number_format( (int) ( $pay['amount_toman'] ?? 0 ) ) ) ); ?></td>
									<td><?php echo esc_html( Notan_Academy_Jalali::status_label( (string) ( $pay['status'] ?? '' ) ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>
		</div>
	<?php endif; ?>
</div>
