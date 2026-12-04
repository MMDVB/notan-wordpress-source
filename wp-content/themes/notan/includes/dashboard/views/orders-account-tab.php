<?php
/**
 * Notan Dashboard Partial — WooCommerce Orders, Payments & Membership Store Tab
 *
 * یکپارچه‌سازی با ووکامرس در پنل کاربری:
 * - نمایش سفارش‌های واقعی کاربر، وضعیت پرداخت، جزئیات اقلام و لینک پرداخت/مشاهده
 * - امکان خرید یا تمدید اشتراک عضویت از طریق محصولات واقعی ووکامرس
 * - لینک مستقیم به بخش‌های حساب کاربری ووکامرس (سفارش‌ها، آدرس‌ها، جزئیات حساب)
 *
 * @package Notan
 * @var array $data داده‌های کنترلر داشبورد.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wc_orders              = $data['wc_orders'];
$wc_customer            = $data['wc_customer'];
$wc_membership_products = $data['wc_membership_products'];
?>

<?php if ( ! $data['wc_active'] ) : ?>
	<div class="bg-white border border-mist-200 rounded-xl p-8 text-center">
		<h3 class="text-base font-bold text-ink-900 mb-2"><?php esc_html_e( 'افزونه WooCommerce غیرفعال است', 'notan' ); ?></h3>
		<p class="text-sm text-ink-600">
			<?php esc_html_e( 'برای مشاهده تاریخچه سفارش‌ها، وضعیت پرداخت و تمدید آنلاین عضویت، افزونه WooCommerce باید فعال باشد.', 'notan' ); ?>
		</p>
	</div>
	<?php return; ?>
<?php endif; ?>

<div class="space-y-8">
	<!-- بخش خرید یا تمدید عضویت باشگاه -->
	<?php if ( ! empty( $wc_membership_products ) ) : ?>
		<div class="bg-white border border-mist-200 rounded-xl p-6">
			<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-5">
				<div>
					<h3 class="text-base font-bold text-ink-900"><?php esc_html_e( 'بسته‌های عضویت و تمدید باشگاه نوتان', 'notan' ); ?></h3>
					<p class="text-xs text-ink-600 mt-1"><?php esc_html_e( 'با پرداخت از طریق درگاه ووکامرس، اشتراک شما بلافاصله پس از تکمیل سفارش فعال یا تمدید می‌شود.', 'notan' ); ?></p>
				</div>
				<a href="<?php echo esc_url( $data['shop_url'] ); ?>" class="text-xs font-semibold text-brand-600 hover:text-brand-700">
					<?php esc_html_e( 'مشاهده فروشگاه تجهیزات', 'notan' ); ?> &larr;
				</a>
			</div>

			<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
				<?php foreach ( $wc_membership_products as $m_prod ) : ?>
					<div class="p-4 rounded-xl bg-mist-50 border border-mist-200 flex flex-col justify-between gap-4">
						<div>
							<h4 class="text-sm font-bold text-ink-900 mb-1.5"><?php echo esc_html( $m_prod['name'] ); ?></h4>
							<div class="text-base font-extrabold text-brand-700 tabular-nums">
								<?php echo wp_kses_post( $m_prod['price_html'] ); ?>
							</div>
						</div>
						<a href="<?php echo esc_url( $m_prod['checkout_url'] ); ?>" class="h-9 px-4 rounded-lg bg-brand-500 hover:bg-brand-600 text-white text-xs font-semibold inline-flex items-center justify-center">
							<?php esc_html_e( 'انتخاب و پرداخت', 'notan' ); ?>
						</a>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	<?php endif; ?>

	<!-- جدول تاریخچه سفارش‌های ووکامرس -->
	<div class="bg-white border border-mist-200 rounded-xl p-6">
		<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-5">
			<div>
				<h2 class="text-lg font-extrabold text-ink-900"><?php esc_html_e( 'تاریخچه سفارش‌ها و پرداخت‌ها', 'notan' ); ?></h2>
				<p class="text-xs text-ink-600 mt-1">
					<?php
					echo esc_html(
						sprintf(
							'مجموع سفارش‌های ثبت‌شده شما: %s سفارش',
							notan_persian_digits( $wc_customer['orders_count'] )
						)
					);
					?>
				</p>
			</div>

			<div class="flex flex-wrap items-center gap-2 text-xs">
				<a href="<?php echo esc_url( $wc_customer['orders_url'] ); ?>" class="px-3 py-2 rounded-lg border border-mist-200 bg-mist-50 hover:bg-mist-100 font-semibold text-ink-800">
					<?php esc_html_e( 'صفحه کامل سفارش‌های ووکامرس', 'notan' ); ?>
				</a>
				<a href="<?php echo esc_url( $wc_customer['edit_address_url'] ); ?>" class="px-3 py-2 rounded-lg border border-mist-200 bg-mist-50 hover:bg-mist-100 font-semibold text-ink-800">
					<?php esc_html_e( 'ویرایش آدرس صورت‌حساب', 'notan' ); ?>
				</a>
			</div>
		</div>

		<?php if ( ! empty( $wc_orders ) ) : ?>
			<div class="overflow-x-auto border border-mist-200 rounded-lg">
				<table class="notan-dash-table w-full text-right text-xs sm:text-sm">
					<thead class="bg-mist-100 text-ink-700 border-b border-mist-200">
						<tr>
							<th><?php esc_html_e( 'شماره سفارش', 'notan' ); ?></th>
							<th><?php esc_html_e( 'تاریخ', 'notan' ); ?></th>
							<th><?php esc_html_e( 'اقلام', 'notan' ); ?></th>
							<th><?php esc_html_e( 'وضعیت', 'notan' ); ?></th>
							<th><?php esc_html_e( 'مبلغ کل', 'notan' ); ?></th>
							<th><?php esc_html_e( 'عملیات', 'notan' ); ?></th>
						</tr>
					</thead>
					<tbody class="divide-y divide-mist-200 bg-white">
						<?php foreach ( $wc_orders as $order ) : ?>
							<tr>
								<td class="font-bold text-ink-900 tabular-nums">#<?php echo esc_html( $order['order_number'] ); ?></td>
								<td class="tabular-nums whitespace-nowrap text-ink-700"><?php echo esc_html( $order['date_jalali'] ); ?></td>
								<td class="text-ink-800"><?php echo esc_html( $order['items_summary'] ); ?></td>
								<td>
									<span class="inline-block px-2.5 py-1 rounded-md text-xs font-semibold <?php echo $order['is_paid'] ? 'bg-brand-50 text-brand-700 border border-brand-100' : 'bg-mist-100 text-ink-800'; ?>">
										<?php echo esc_html( $order['status_label'] ); ?>
									</span>
								</td>
								<td class="font-bold text-ink-900 tabular-nums whitespace-nowrap"><?php echo wp_kses_post( $order['total_html'] ); ?></td>
								<td class="whitespace-nowrap">
									<div class="flex items-center gap-2">
										<a href="<?php echo esc_url( $order['view_url'] ); ?>" class="text-xs font-semibold text-ink-800 hover:text-brand-600">
											<?php esc_html_e( 'جزئیات', 'notan' ); ?>
										</a>
										<?php if ( ! empty( $order['pay_url'] ) ) : ?>
											<a href="<?php echo esc_url( $order['pay_url'] ); ?>" class="px-2.5 py-1 rounded-md bg-brand-500 text-white text-xs font-semibold">
												<?php esc_html_e( 'پرداخت', 'notan' ); ?>
											</a>
										<?php endif; ?>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php else : ?>
			<div class="p-8 rounded-xl bg-mist-50 border border-mist-200 text-center text-sm text-ink-600">
				<?php esc_html_e( 'هنوز سفارشی با حساب کاربری شما ثبت نشده است.', 'notan' ); ?>
			</div>
		<?php endif; ?>
	</div>
</div>
