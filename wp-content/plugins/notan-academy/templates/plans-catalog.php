<?php
/**
 * Notan Academy — Public Subscription Plans & Checkout Integration
 *
 * @var \NotanAcademy\Core\Container $container
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sc_atts    = isset( $shortcode_atts ) && is_array( $shortcode_atts ) ? $shortcode_atts : array();
$is_compact = ! empty( $sc_atts['compact'] ) && '0' !== (string) $sc_atts['compact'];
$limit      = ! empty( $sc_atts['limit'] ) ? max( 1, min( 50, absint( $sc_atts['limit'] ) ) ) : 20;
$plans      = array_slice( (array) $container->get( 'plan_service' )->get_public_plans(), 0, $limit );
?>
<div class="<?php echo $is_compact ? 'notan-fe-compact' : 'notan-fe-shell'; ?>" dir="rtl">
	<?php if ( ! $is_compact ) : ?>
		<div class="notan-fe-hero">
			<div>
				<span class="notan-fe-hero-kicker"><?php esc_html_e( 'عضویت و اشتراک باشگاه', 'notan-academy' ); ?></span>
				<h2><?php esc_html_e( 'پلن‌های عضویت و اشتراک آکادمی نوتان', 'notan-academy' ); ?></h2>
				<div class="notan-fe-hero-sub"><?php esc_html_e( 'طرح عضویت متناسب با برنامه تمرینی خود را انتخاب و آنلاین فعال کنید.', 'notan-academy' ); ?></div>
			</div>
		</div>
	<?php endif; ?>
	<div class="notan-fe-grid">
		<?php if ( empty( $plans ) ) : ?>
			<div class="notan-empty-state"><?php esc_html_e( 'پلن عمومی فعالی تعریف نشده است.', 'notan-academy' ); ?></div>
		<?php else : ?>
			<?php foreach ( $plans as $pl ) : ?>
				<div class="notan-fe-card notan-fe-plan-card">
					<div>
						<span class="notan-fe-badge is-done" style="margin-bottom:10px;">
							<?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $pl['duration_days'] . ' روز اعتبار' ) ); ?>
							<?php if ( (int) $pl['sessions_count'] > 0 ) : ?>
								· <?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $pl['sessions_count'] . ' جلسه' ) ); ?>
							<?php endif; ?>
						</span>
						<h3 style="margin:0 0 8px;font-size:17px;font-weight:800;color:var(--nt-ink-900);"><?php echo esc_html( $pl['title'] ); ?></h3>
						<div style="font-size:22px;font-weight:800;color:var(--nt-brand-700);margin-bottom:12px;">
							<?php echo esc_html( Notan_Academy_Jalali::format_toman( (int) $pl['price_toman'] ) ); ?>
						</div>
						<p class="notan-fe-meta" style="margin-bottom:16px;line-height:1.7;"><?php echo esc_html( $pl['description'] ); ?></p>
					</div>
					<?php if ( '' !== $pl['checkout_url'] ) : ?>
						<a href="<?php echo esc_url( $pl['checkout_url'] ); ?>" class="notan-fe-btn" style="width:100%;box-sizing:border-box;"><?php esc_html_e( 'خرید و فعال‌سازی اشتراک', 'notan-academy' ); ?></a>
					<?php else : ?>
						<span class="notan-fe-meta"><?php esc_html_e( 'برای فعال‌سازی با پذیرش آکادمی هماهنگ کنید.', 'notan-academy' ); ?></span>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		<?php endif; ?>
	</div>
</div>
