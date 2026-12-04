<?php
/**
 * Notan Academy — Admin Views: Subscription Plans, Subscriptions, Payments & Refunds
 *
 * Strictly enforces separate operational (`notan_manage_subscriptions`) and
 * financial (`notan_manage_payments`, `notan_process_refunds`) boundaries.
 *
 * @package NotanAcademy\Admin
 * @since   2.0.0
 */

namespace NotanAcademy\Admin;

use NotanAcademy\Core\Container;
use NotanAcademy\Services\SubscriptionPlanService;
use Notan_Academy_Jalali;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FinanceAdminPage {

	private $container;
	private $permissions;

	public function __construct( Container $container ) {
		$this->container   = $container;
		$this->permissions = $container->get( 'permissions' );
	}

	/**
	 * Render Subscription Plans, Active Subscriptions & Financial Payment/Refund Ledger.
	 */
	public function render( $notice = '', $error = '' ) {
		$can_subs = $this->permissions->can_manage_subscriptions( null );
		$can_fin  = $this->permissions->can_manage_financials( null );
		if ( ! $can_subs && ! $can_fin ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'notan-academy' ), '', array( 'response' => 403 ) );
		}

		$plan_svc = $this->container->get( 'plan_service' );
		$sub_svc  = $this->container->get( 'subscription_service' );
		$pay_svc  = $this->container->get( 'payment_service' );
		$ath_svc  = $this->container->get( 'athlete_service' );

		$sub_status = isset( $_GET['sub_status'] ) ? sanitize_key( (string) wp_unslash( $_GET['sub_status'] ) ) : '';
		$pay_status = isset( $_GET['pay_status'] ) ? sanitize_key( (string) wp_unslash( $_GET['pay_status'] ) ) : '';

		$plans    = $plan_svc->list_plans();
		$subs     = $sub_svc->list_subscriptions( array( 'status' => $sub_status, 'per_page' => 40 ) );
		$athletes = $ath_svc->list_athletes( array( 'per_page' => 100 ) );
		$payments = $can_fin ? $pay_svc->list_payments( array( 'status' => $pay_status, 'limit' => 50 ) ) : array();
		$summary  = $can_fin ? $pay_svc->calculate_financial_summary() : array();
		$method_labels = array(
			'manual'       => __( 'ثبت دستی / سیستمی', 'notan-academy' ),
			'card_to_card' => __( 'کارت به کارت', 'notan-academy' ),
			'pos'          => __( 'کارتخوان', 'notan-academy' ),
			'cash'         => __( 'نقدی', 'notan-academy' ),
			'woocommerce'  => __( 'درگاه ووکامرس', 'notan-academy' ),
			'gateway'      => __( 'درگاه آنلاین', 'notan-academy' ),
		);
		$plan_type_labels = array(
			'monthly'          => __( 'ماهانه', 'notan-academy' ),
			'quarterly'        => __( 'سه‌ماهه', 'notan-academy' ),
			'semiannual'       => __( 'شش‌ماهه', 'notan-academy' ),
			'annual'           => __( 'سالانه', 'notan-academy' ),
			'session_pack'     => __( 'بسته جلسه‌ای', 'notan-academy' ),
			'assessment'       => __( 'آزمون و ارزیابی', 'notan-academy' ),
			'online'           => __( 'آنلاین', 'notan-academy' ),
			'online_coaching'  => __( 'کوچینگ آنلاین', 'notan-academy' ),
			'inperson_class'   => __( 'کلاس حضوری', 'notan-academy' ),
			'hybrid'           => __( 'ترکیبی', 'notan-academy' ),
			'private_sessions' => __( 'جلسات خصوصی', 'notan-academy' ),
			'custom'           => __( 'سفارشی', 'notan-academy' ),
		);
		?>
		<div class="wrap notan-admin-wrap" dir="rtl">
			<h1 class="notan-admin-title"><?php esc_html_e( 'مدیریت پلن‌ها، اشتراک‌ها و دفتر کل مالی', 'notan-academy' ); ?></h1>
			<?php if ( '' !== $error ) : ?><div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div><?php endif; ?>
			<?php if ( '' !== $notice ) : ?><div class="notice notice-success"><p><?php echo esc_html( $notice ); ?></p></div><?php endif; ?>

			<?php if ( $can_fin ) : ?>
				<div class="notan-kpi-grid">
					<div class="notan-kpi-card"><span class="notan-kpi-label">فروش ناخالص (تومان)</span><strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( number_format( (int) $summary['gross_toman'] ) ) ); ?></strong></div>
					<div class="notan-kpi-card"><span class="notan-kpi-label">تخفیف‌ها</span><strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( number_format( (int) $summary['discounts_toman'] ) ) ); ?></strong></div>
					<div class="notan-kpi-card"><span class="notan-kpi-label">مستردشده و لغو</span><strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( number_format( (int) $summary['refunds_toman'] + (int) $summary['cancelled_toman'] ) ) ); ?></strong></div>
					<div class="notan-kpi-card notan-kpi-accent"><span class="notan-kpi-label">درآمد خالص تاییدشده</span><strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( number_format( (int) $summary['net_revenue_toman'] ) ) ); ?></strong></div>
				</div>
			<?php endif; ?>

			<?php if ( $can_subs ) : ?>
				<div class="notan-card">
					<h2><?php esc_html_e( 'تعریف پلن اشتراک (۹ نوع قابل پیکربندی)', 'notan-academy' ); ?></h2>
					<form method="post" class="notan-form-grid">
						<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
						<input type="hidden" name="notan_admin_op" value="create_plan_admin" />
						<label><?php esc_html_e( 'عنوان پلن', 'notan-academy' ); ?><input type="text" name="title" required /></label>
						<label><?php esc_html_e( 'نوع پلن', 'notan-academy' ); ?>
							<select name="plan_type">
								<?php foreach ( SubscriptionPlanService::ALLOWED_TYPES as $ptype ) : ?>
									<option value="<?php echo esc_attr( $ptype ); ?>"><?php echo esc_html( $plan_type_labels[ $ptype ] ?? $ptype ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<label><?php esc_html_e( 'مدت اعتبار (روز)', 'notan-academy' ); ?><input type="number" name="duration_days" value="30" min="0" /></label>
						<label><?php esc_html_e( 'تعداد جلسات (بسته جلسه‌ای)', 'notan-academy' ); ?><input type="number" name="sessions_count" value="0" min="0" /></label>
						<label><?php esc_html_e( 'قیمت (تومان)', 'notan-academy' ); ?><input type="number" name="price_toman" value="0" min="0" /></label>
						<label><?php esc_html_e( 'شناسه محصول ووکامرس (اختیاری)', 'notan-academy' ); ?><input type="number" name="wc_product_id" value="0" min="0" /></label>
						<label><?php esc_html_e( 'دوره تنفس پس از انقضا (روز)', 'notan-academy' ); ?><input type="number" name="grace_period_days" value="0" min="0" max="90" /></label>
						<label><input type="checkbox" name="includes_online_plans" value="1" checked /> <?php esc_html_e( 'شامل برنامه‌های آنلاین', 'notan-academy' ); ?></label>
						<div class="notan-col-span-2"><button type="submit" class="button button-primary"><?php esc_html_e( 'ذخیره پلن اشتراک', 'notan-academy' ); ?></button></div>
					</form>

					<table class="widefat striped" style="margin-top:14px;">
						<thead><tr><th><?php esc_html_e( 'عنوان', 'notan-academy' ); ?></th><th><?php esc_html_e( 'نوع', 'notan-academy' ); ?></th><th><?php esc_html_e( 'مدت / جلسات', 'notan-academy' ); ?></th><th><?php esc_html_e( 'قیمت (تومان)', 'notan-academy' ); ?></th><th><?php esc_html_e( 'WC ID', 'notan-academy' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $plans as $pl ) : ?>
								<tr>
									<td><strong><?php echo esc_html( $pl['title'] ); ?></strong></td>
									<td><?php echo esc_html( $plan_type_labels[ (string) $pl['plan_type'] ] ?? (string) $pl['plan_type'] ); ?></td>
									<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $pl['duration_days'] . ' روز / ' . $pl['sessions_count'] . ' جلسه' ) ); ?></td>
									<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( number_format( (int) $pl['price_toman'] ) ) ); ?></td>
									<td><?php echo esc_html( (string) $pl['wc_product_id'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>

				<div class="notan-card">
					<h2><?php esc_html_e( 'فعال‌سازی و مدیریت اشتراک ورزشکاران', 'notan-academy' ); ?></h2>
					<form method="post" class="notan-inline-form">
						<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
						<input type="hidden" name="notan_admin_op" value="activate_subscription_admin" />
						<select name="user_id" required>
							<option value=""><?php esc_html_e( 'انتخاب ورزشکار...', 'notan-academy' ); ?></option>
							<?php if ( ! is_wp_error( $athletes ) && ! empty( $athletes['items'] ) ) : ?>
								<?php foreach ( $athletes['items'] as $ath ) : ?>
									<option value="<?php echo esc_attr( (string) $ath['user_id'] ); ?>"><?php echo esc_html( $ath['display_name'] ); ?></option>
								<?php endforeach; ?>
							<?php endif; ?>
						</select>
						<select name="plan_id">
							<option value="0"><?php esc_html_e( 'پلن دستی / سفارشی', 'notan-academy' ); ?></option>
							<?php foreach ( $plans as $pl ) : ?>
								<option value="<?php echo esc_attr( (string) $pl['id'] ); ?>"><?php echo esc_html( $pl['title'] . ' (' . number_format( (int) $pl['price_toman'] ) . ' ت)' ); ?></option>
							<?php endforeach; ?>
						</select>
						<input type="number" name="duration_days" placeholder="<?php esc_attr_e( 'روز (پیش‌فرض پلن)', 'notan-academy' ); ?>" min="0" />
						<button type="submit" class="button button-primary"><?php esc_html_e( 'ثبت و فعال‌سازی اشتراک', 'notan-academy' ); ?></button>
					</form>

					<form method="get" class="notan-inline-form" style="margin-top:12px;">
						<input type="hidden" name="page" value="notan-academy-finance" />
						<?php if ( '' !== $pay_status ) : ?><input type="hidden" name="pay_status" value="<?php echo esc_attr( $pay_status ); ?>" /><?php endif; ?>
						<label><strong><?php esc_html_e( 'فیلتر وضعیت اشتراک:', 'notan-academy' ); ?></strong></label>
						<select name="sub_status">
							<option value=""><?php esc_html_e( 'همه وضعیت‌ها', 'notan-academy' ); ?></option>
							<option value="active" <?php selected( $sub_status, 'active' ); ?>><?php echo esc_html( Notan_Academy_Jalali::status_label( 'active' ) ); ?></option>
							<option value="expired" <?php selected( $sub_status, 'expired' ); ?>><?php echo esc_html( Notan_Academy_Jalali::status_label( 'expired' ) ); ?></option>
							<option value="suspended" <?php selected( $sub_status, 'suspended' ); ?>><?php echo esc_html( Notan_Academy_Jalali::status_label( 'suspended' ) ); ?></option>
							<option value="cancelled" <?php selected( $sub_status, 'cancelled' ); ?>><?php echo esc_html( Notan_Academy_Jalali::status_label( 'cancelled' ) ); ?></option>
						</select>
						<button type="submit" class="button"><?php esc_html_e( 'فیلتر', 'notan-academy' ); ?></button>
					</form>

					<table class="widefat striped" style="margin-top:14px;">
						<thead><tr><th><?php esc_html_e( 'ورزشکار', 'notan-academy' ); ?></th><th><?php esc_html_e( 'پلن', 'notan-academy' ); ?></th><th><?php esc_html_e( 'انقضا', 'notan-academy' ); ?></th><th><?php esc_html_e( 'وضعیت', 'notan-academy' ); ?></th><th><?php esc_html_e( 'عملیات چرخه حیات', 'notan-academy' ); ?></th></tr></thead>
						<tbody>
							<?php if ( empty( $subs['items'] ) ) : ?>
								<tr><td colspan="5"><?php esc_html_e( 'اشتراکی با این فیلتر یافت نشد.', 'notan-academy' ); ?></td></tr>
							<?php else : ?>
							<?php foreach ( $subs['items'] as $sub ) : ?>
								<tr>
									<td><?php echo esc_html( (string) ( $sub->display_name ?? '#' . $sub->user_id ) ); ?></td>
									<td><?php echo esc_html( (string) $sub->plan_title ); ?></td>
									<td><?php echo esc_html( Notan_Academy_Jalali::format_date( (string) ( $sub->expiry_date ?? '' ) ) ); ?></td>
									<td><span class="notan-badge"><?php echo esc_html( Notan_Academy_Jalali::status_label( (string) $sub->status ) ); ?></span></td>
									<td>
										<div style="display:flex;gap:6px;flex-wrap:wrap;">
											<form method="post" class="notan-inline-form" onsubmit="return confirm('آیا از تمدید ۳۰ روزه این اشتراک اطمینان دارید؟');">
												<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
												<input type="hidden" name="notan_admin_op" value="extend_subscription_admin" />
												<input type="hidden" name="subscription_id" value="<?php echo esc_attr( (string) $sub->id ); ?>" />
												<input type="hidden" name="extra_days" value="30" />
												<button type="submit" class="button button-small"><?php esc_html_e( '+۳۰ روز تمدید', 'notan-academy' ); ?></button>
											</form>
											<form method="post" class="notan-inline-form" onsubmit="return confirm('آیا از تغییر وضعیت این اشتراک اطمینان دارید؟');">
												<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
												<input type="hidden" name="notan_admin_op" value="change_subscription_status_admin" />
												<input type="hidden" name="subscription_id" value="<?php echo esc_attr( (string) $sub->id ); ?>" />
												<select name="status">
													<option value="active"><?php esc_html_e( 'فعال', 'notan-academy' ); ?></option>
													<option value="suspended"><?php esc_html_e( 'تعلیق', 'notan-academy' ); ?></option>
													<option value="cancelled"><?php esc_html_e( 'لغو', 'notan-academy' ); ?></option>
												</select>
												<button type="submit" class="button button-small"><?php esc_html_e( 'اعمال', 'notan-academy' ); ?></button>
											</form>
										</div>
									</td>
								</tr>
							<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>

			<?php if ( $can_fin ) : ?>
				<div class="notan-card">
					<h2><?php esc_html_e( 'دفتر کل پرداخت‌ها و استرداد وجه', 'notan-academy' ); ?></h2>
					<?php if ( $this->permissions->can_manage_payments( null ) ) : ?>
						<form method="post" class="notan-inline-form">
							<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
							<input type="hidden" name="notan_admin_op" value="record_payment_admin" />
							<select name="user_id" required>
								<?php if ( ! is_wp_error( $athletes ) && ! empty( $athletes['items'] ) ) : ?>
									<?php foreach ( $athletes['items'] as $ath ) : ?>
										<option value="<?php echo esc_attr( (string) $ath['user_id'] ); ?>"><?php echo esc_html( $ath['display_name'] ); ?></option>
									<?php endforeach; ?>
								<?php endif; ?>
							</select>
							<input type="number" name="amount_toman" placeholder="<?php esc_attr_e( 'مبلغ به تومان', 'notan-academy' ); ?>" min="1" required />
							<select name="payment_method">
								<option value="card_to_card">کارت به کارت</option>
								<option value="pos">کارتخوان</option>
								<option value="cash">نقدی</option>
							</select>
							<input type="text" name="gateway_ref" placeholder="<?php esc_attr_e( 'کد پیگیری', 'notan-academy' ); ?>" />
							<button type="submit" class="button button-primary"><?php esc_html_e( 'ثبت پرداخت دستی', 'notan-academy' ); ?></button>
						</form>
					<?php endif; ?>

					<form method="get" class="notan-inline-form" style="margin-top:12px;">
						<input type="hidden" name="page" value="notan-academy-finance" />
						<?php if ( '' !== $sub_status ) : ?><input type="hidden" name="sub_status" value="<?php echo esc_attr( $sub_status ); ?>" /><?php endif; ?>
						<label><strong><?php esc_html_e( 'فیلتر وضعیت تراکنش:', 'notan-academy' ); ?></strong></label>
						<select name="pay_status">
							<option value=""><?php esc_html_e( 'همه تراکنش‌ها', 'notan-academy' ); ?></option>
							<option value="paid" <?php selected( $pay_status, 'paid' ); ?>><?php echo esc_html( Notan_Academy_Jalali::status_label( 'paid' ) ); ?></option>
							<option value="pending" <?php selected( $pay_status, 'pending' ); ?>><?php echo esc_html( Notan_Academy_Jalali::status_label( 'pending' ) ); ?></option>
							<option value="refunded" <?php selected( $pay_status, 'refunded' ); ?>><?php echo esc_html( Notan_Academy_Jalali::status_label( 'refunded' ) ); ?></option>
							<option value="failed" <?php selected( $pay_status, 'failed' ); ?>><?php echo esc_html( Notan_Academy_Jalali::status_label( 'failed' ) ); ?></option>
						</select>
						<button type="submit" class="button"><?php esc_html_e( 'فیلتر', 'notan-academy' ); ?></button>
					</form>

					<table class="widefat striped" style="margin-top:14px;">
						<thead><tr><th><?php esc_html_e( 'فاکتور', 'notan-academy' ); ?></th><th><?php esc_html_e( 'کاربر', 'notan-academy' ); ?></th><th><?php esc_html_e( 'تاریخ', 'notan-academy' ); ?></th><th><?php esc_html_e( 'مبلغ (تومان)', 'notan-academy' ); ?></th><th><?php esc_html_e( 'روش', 'notan-academy' ); ?></th><th><?php esc_html_e( 'وضعیت', 'notan-academy' ); ?></th><th><?php esc_html_e( 'استرداد', 'notan-academy' ); ?></th></tr></thead>
						<tbody>
							<?php if ( empty( $payments ) ) : ?>
								<tr><td colspan="7"><?php esc_html_e( 'تراکنشی با این فیلتر یافت نشد.', 'notan-academy' ); ?></td></tr>
							<?php else : ?>
							<?php foreach ( $payments as $pay ) : ?>
								<?php $pm = (string) ( $pay['payment_method'] ?? '' ); ?>
								<tr>
									<td><code><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (string) ( $pay['invoice_ref'] ?? '#' . $pay['id'] ) ) ); ?></code></td>
									<td><?php echo esc_html( (string) ( $pay['display_name'] ?? '#' . $pay['user_id'] ) ); ?></td>
									<td><?php echo esc_html( ! empty( $pay['created_at'] ) ? Notan_Academy_Jalali::format_date( (string) $pay['created_at'] ) : '—' ); ?></td>
									<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( number_format( (int) ( $pay['amount_toman'] ?? 0 ) ) ) ); ?></td>
									<td><?php echo esc_html( $method_labels[ $pm ] ?? $pm ); ?></td>
									<td><span class="notan-badge"><?php echo esc_html( Notan_Academy_Jalali::status_label( (string) ( $pay['status'] ?? '' ) ) ); ?></span></td>
									<td>
										<?php if ( $this->permissions->can_process_refunds( null ) && 'refunded' !== (string) ( $pay['status'] ?? '' ) ) : ?>
											<form method="post" class="notan-inline-form" onsubmit="return confirm('آیا از ثبت استرداد کامل این پرداخت اطمینان دارید؟');">
												<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
												<input type="hidden" name="notan_admin_op" value="refund_payment_admin" />
												<input type="hidden" name="payment_id" value="<?php echo esc_attr( (string) $pay['id'] ); ?>" />
												<input type="text" name="reason" placeholder="<?php esc_attr_e( 'علت استرداد', 'notan-academy' ); ?>" />
												<button type="submit" class="button button-small"><?php esc_html_e( 'استرداد کامل', 'notan-academy' ); ?></button>
											</form>
										<?php else : ?>
											<span><?php echo ! empty( $pay['refund_amount_toman'] ) ? esc_html( Notan_Academy_Jalali::to_persian_digits( number_format( (int) $pay['refund_amount_toman'] ) ) . ' ت' ) : '—'; ?></span>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
