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
		$can_subs     = $this->permissions->can_manage_subscriptions( null );
		$can_fin      = $this->permissions->can_manage_financials( null );
		$can_pay      = $can_fin && $this->permissions->can_manage_payments( null );
		if ( ! $can_subs && ! $can_fin ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'notan-academy' ), '', array( 'response' => 403 ) );
		}

		$plan_svc = $this->container->get( 'plan_service' );
		$sub_svc  = $this->container->get( 'subscription_service' );
		$pay_svc  = $this->container->get( 'payment_service' );
		$ath_svc  = $this->container->get( 'athlete_service' );

		$sub_status = isset( $_GET['sub_status'] ) ? sanitize_key( (string) wp_unslash( $_GET['sub_status'] ) ) : '';
		$pay_status = isset( $_GET['pay_status'] ) ? sanitize_key( (string) wp_unslash( $_GET['pay_status'] ) ) : '';
		$paged      = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$per_page   = 25;

		$plans    = $plan_svc->list_plans();
		$subs     = $sub_svc->list_subscriptions(
			array(
				'status'   => $sub_status,
				'page'     => $paged,
				'per_page' => $per_page,
			)
		);
		$athletes = $ath_svc->list_athletes( array( 'per_page' => 100 ) );
		$payments = $can_fin ? $pay_svc->list_payments( array( 'status' => $pay_status, 'limit' => 50 ) ) : array();
		$summary  = $can_fin ? $pay_svc->calculate_financial_summary() : array();

		$submitted_op       = isset( $_POST['notan_admin_op'] ) ? sanitize_key( (string) wp_unslash( $_POST['notan_admin_op'] ) ) : '';
		$plan_drawer_open   = ( '' !== $error && 'create_plan_admin' === $submitted_op );
		$sub_drawer_open    = ( '' !== $error && 'activate_subscription_admin' === $submitted_op );
		$pay_drawer_open    = ( '' !== $error && 'record_payment_admin' === $submitted_op );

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

		$secondary_actions = array();
		if ( $can_subs ) {
			$secondary_actions[] = array(
				'label'     => __( 'تعریف پلن اشتراک', 'notan-academy' ),
				'drawer_id' => 'notan-drawer-plan',
			);
		}
		if ( $can_pay ) {
			$secondary_actions[] = array(
				'label'     => __( 'ثبت پرداخت دستی', 'notan-academy' ),
				'drawer_id' => 'notan-drawer-payment',
			);
		}

		$primary_action = array();
		if ( $can_subs ) {
			$primary_action = array(
				'label'     => __( 'فعال‌سازی اشتراک', 'notan-academy' ),
				'drawer_id' => 'notan-drawer-activate-sub',
			);
		} elseif ( $can_pay ) {
			$primary_action = array(
				'label'     => __( 'ثبت پرداخت دستی', 'notan-academy' ),
				'drawer_id' => 'notan-drawer-payment',
			);
			$secondary_actions = array();
		}

		$base_sub_url = add_query_arg(
			array_filter(
				array(
					'page'       => 'notan-academy-finance',
					'sub_status' => $sub_status,
					'pay_status' => $pay_status,
				)
			),
			admin_url( 'admin.php' )
		);

		AdminLayout::begin(
			array(
				'active_slug'       => 'notan-academy-finance',
				'page_title'        => __( 'اشتراک‌ها و دفتر کل مالی', 'notan-academy' ),
				'page_subtitle'     => __( 'مدیریت پلن‌های اشتراک، وضعیت عضویت ورزشکاران و دفتر کل پرداخت‌ها و استرداد وجه', 'notan-academy' ),
				'breadcrumb'        => __( 'اشتراک‌ها و مالی', 'notan-academy' ),
				'notice'            => $notice,
				'error'             => $error,
				'primary_action'    => $primary_action,
				'secondary_actions' => $secondary_actions,
			)
		);

		if ( $can_subs ) :
			AdminLayout::begin_drawer(
				'notan-drawer-activate-sub',
				__( 'فعال‌سازی اشتراک برای ورزشکار', 'notan-academy' ),
				$sub_drawer_open,
				__( 'ورزشکار و پلن موردنظر را انتخاب کنید؛ در صورت انتخاب پلن دستی می‌توانید مدت روز را وارد نمایید.', 'notan-academy' )
			);
			?>
			<form method="post" class="notan-form-grid">
				<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
				<input type="hidden" name="notan_admin_op" value="activate_subscription_admin" />
				<label><?php esc_html_e( 'ورزشکار', 'notan-academy' ); ?>
					<select name="user_id" required>
						<option value=""><?php esc_html_e( 'انتخاب ورزشکار...', 'notan-academy' ); ?></option>
						<?php if ( ! is_wp_error( $athletes ) && ! empty( $athletes['items'] ) ) : ?>
							<?php foreach ( $athletes['items'] as $ath ) : ?>
								<option value="<?php echo esc_attr( (string) $ath['user_id'] ); ?>"><?php echo esc_html( $ath['display_name'] ); ?></option>
							<?php endforeach; ?>
						<?php endif; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'پلن اشتراک', 'notan-academy' ); ?>
					<select name="plan_id">
						<option value="0"><?php esc_html_e( 'پلن دستی / سفارشی', 'notan-academy' ); ?></option>
						<?php foreach ( $plans as $pl ) : ?>
							<option value="<?php echo esc_attr( (string) $pl['id'] ); ?>"><?php echo esc_html( $pl['title'] . ' (' . Notan_Academy_Jalali::to_persian_digits( number_format( (int) $pl['price_toman'] ) ) . ' ت)' ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'مدت اختصاصی (روز - اختیاری)', 'notan-academy' ); ?>
					<input type="number" name="duration_days" placeholder="<?php esc_attr_e( 'پیش‌فرض پلن', 'notan-academy' ); ?>" min="0" />
				</label>
				<div class="notan-col-span-2">
					<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'ثبت و فعال‌سازی اشتراک', 'notan-academy' ); ?></button>
				</div>
			</form>
			<?php
			AdminLayout::end_drawer();

			AdminLayout::begin_drawer(
				'notan-drawer-plan',
				__( 'تعریف پلن اشتراک جدید', 'notan-academy' ),
				$plan_drawer_open,
				__( 'ساخت پلن جدید با تعیین نوع، مدت اعتبار، سقف جلسات، دوره تنفس و اتصال اختیاری به محصول ووکامرس', 'notan-academy' )
			);
			?>
			<form method="post" class="notan-form-grid">
				<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
				<input type="hidden" name="notan_admin_op" value="create_plan_admin" />
				<label><?php esc_html_e( 'عنوان پلن', 'notan-academy' ); ?>
					<input type="text" name="title" required />
				</label>
				<label><?php esc_html_e( 'نوع پلن', 'notan-academy' ); ?>
					<select name="plan_type">
						<?php foreach ( SubscriptionPlanService::ALLOWED_TYPES as $ptype ) : ?>
							<option value="<?php echo esc_attr( $ptype ); ?>"><?php echo esc_html( $plan_type_labels[ $ptype ] ?? $ptype ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'مدت اعتبار (روز)', 'notan-academy' ); ?>
					<input type="number" name="duration_days" value="30" min="0" />
				</label>
				<label><?php esc_html_e( 'تعداد جلسات (بسته جلسه‌ای)', 'notan-academy' ); ?>
					<input type="number" name="sessions_count" value="0" min="0" />
				</label>
				<label><?php esc_html_e( 'قیمت (تومان)', 'notan-academy' ); ?>
					<input type="number" name="price_toman" value="0" min="0" />
				</label>
				<label><?php esc_html_e( 'شناسه محصول ووکامرس (اختیاری)', 'notan-academy' ); ?>
					<input type="number" name="wc_product_id" value="0" min="0" />
				</label>
				<label><?php esc_html_e( 'دوره تنفس پس از انقضا (روز)', 'notan-academy' ); ?>
					<input type="number" name="grace_period_days" value="0" min="0" max="90" />
				</label>
				<div class="notan-col-span-2 notan-checks-row">
					<label><input type="checkbox" name="includes_online_plans" value="1" checked /> <?php esc_html_e( 'شامل برنامه‌های آنلاین', 'notan-academy' ); ?></label>
				</div>
				<div class="notan-col-span-2">
					<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'ذخیره پلن اشتراک', 'notan-academy' ); ?></button>
				</div>
			</form>
			<?php
			AdminLayout::end_drawer();
		endif;

		if ( $can_pay ) :
			AdminLayout::begin_drawer(
				'notan-drawer-payment',
				__( 'ثبت پرداخت دستی در دفتر کل', 'notan-academy' ),
				$pay_drawer_open,
				__( 'پرداخت‌های کارت‌به‌کارت، کارتخوان و نقدی با صدور خودکار شماره فاکتور در دفتر کل ثبت می‌شوند.', 'notan-academy' )
			);
			?>
			<form method="post" class="notan-form-grid">
				<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
				<input type="hidden" name="notan_admin_op" value="record_payment_admin" />
				<label><?php esc_html_e( 'ورزشکار', 'notan-academy' ); ?>
					<select name="user_id" required>
						<?php if ( ! is_wp_error( $athletes ) && ! empty( $athletes['items'] ) ) : ?>
							<?php foreach ( $athletes['items'] as $ath ) : ?>
								<option value="<?php echo esc_attr( (string) $ath['user_id'] ); ?>"><?php echo esc_html( $ath['display_name'] ); ?></option>
							<?php endforeach; ?>
						<?php endif; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'مبلغ (تومان)', 'notan-academy' ); ?>
					<input type="number" name="amount_toman" placeholder="<?php esc_attr_e( 'مبلغ به تومان', 'notan-academy' ); ?>" min="1" required />
				</label>
				<label><?php esc_html_e( 'روش پرداخت', 'notan-academy' ); ?>
					<select name="payment_method">
						<option value="card_to_card"><?php esc_html_e( 'کارت به کارت', 'notan-academy' ); ?></option>
						<option value="pos"><?php esc_html_e( 'کارتخوان', 'notan-academy' ); ?></option>
						<option value="cash"><?php esc_html_e( 'نقدی', 'notan-academy' ); ?></option>
					</select>
				</label>
				<label><?php esc_html_e( 'کد پیگیری', 'notan-academy' ); ?>
					<input type="text" name="gateway_ref" class="notan-ltr" placeholder="<?php esc_attr_e( 'کد پیگیری', 'notan-academy' ); ?>" />
				</label>
				<div class="notan-col-span-2">
					<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'ثبت پرداخت دستی', 'notan-academy' ); ?></button>
				</div>
			</form>
			<?php
			AdminLayout::end_drawer();
		endif;
		?>

		<?php if ( $can_fin ) : ?>
			<div class="notan-kpi-grid notan-kpi-grid--4">
				<div class="notan-kpi-card">
					<span class="notan-kpi-label"><?php esc_html_e( 'فروش ناخالص (تومان)', 'notan-academy' ); ?></span>
					<strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( number_format( (int) ( $summary['gross_toman'] ?? 0 ) ) ) ); ?></strong>
				</div>
				<div class="notan-kpi-card">
					<span class="notan-kpi-label"><?php esc_html_e( 'تخفیف‌ها', 'notan-academy' ); ?></span>
					<strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( number_format( (int) ( $summary['discounts_toman'] ?? 0 ) ) ) ); ?></strong>
				</div>
				<div class="notan-kpi-card">
					<span class="notan-kpi-label"><?php esc_html_e( 'مستردشده و لغو', 'notan-academy' ); ?></span>
					<strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( number_format( (int) ( $summary['refunds_toman'] ?? 0 ) + (int) ( $summary['cancelled_toman'] ?? 0 ) ) ) ); ?></strong>
				</div>
				<div class="notan-kpi-card notan-kpi-accent">
					<span class="notan-kpi-label"><?php esc_html_e( 'درآمد خالص تأییدشده', 'notan-academy' ); ?></span>
					<strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( number_format( (int) ( $summary['net_revenue_toman'] ?? 0 ) ) ) ); ?></strong>
				</div>
			</div>
		<?php endif; ?>

		<?php if ( $can_subs ) : ?>
			<div class="notan-card">
				<div class="notan-card-head">
					<h2><?php esc_html_e( 'پلن‌های اشتراک آکادمی', 'notan-academy' ); ?></h2>
					<button type="button" class="notan-btn notan-btn--ghost notan-btn--sm" data-notan-drawer-toggle="notan-drawer-plan"><?php esc_html_e( 'تعریف پلن جدید', 'notan-academy' ); ?></button>
				</div>
				<?php if ( empty( $plans ) ) : ?>
					<?php
					AdminLayout::render_empty_state(
						__( 'هنوز پلن اشتراکی تعریف نشده است', 'notan-academy' ),
						__( 'برای ثبت‌نام و فروش اشتراک، اولین پلن ماهانه، سه‌ماهه یا بسته‌جلسه‌ای را تعریف کنید.', 'notan-academy' ),
						__( 'تعریف پلن اشتراک', 'notan-academy' ),
						'notan-drawer-plan'
					);
					?>
				<?php else : ?>
					<div class="notan-table-wrap">
						<table class="widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'عنوان پلن', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'نوع', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'مدت / جلسات', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'قیمت (تومان)', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'شناسه ووکامرس', 'notan-academy' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $plans as $pl ) : ?>
									<tr>
										<td><strong><?php echo esc_html( $pl['title'] ); ?></strong></td>
										<td><span class="notan-badge"><?php echo esc_html( $plan_type_labels[ (string) $pl['plan_type'] ] ?? (string) $pl['plan_type'] ); ?></span></td>
										<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $pl['duration_days'] . ' روز / ' . $pl['sessions_count'] . ' جلسه' ) ); ?></td>
										<td><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( number_format( (int) $pl['price_toman'] ) ) ); ?></strong></td>
										<td><code class="notan-ltr"><?php echo esc_html( (string) $pl['wc_product_id'] ); ?></code></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</div>

			<div class="notan-card">
				<div class="notan-toolbar">
					<h2><?php esc_html_e( 'اشتراک‌های ورزشکاران', 'notan-academy' ); ?></h2>
					<form method="get" class="notan-inline-form">
						<input type="hidden" name="page" value="notan-academy-finance" />
						<?php if ( '' !== $pay_status ) : ?>
							<input type="hidden" name="pay_status" value="<?php echo esc_attr( $pay_status ); ?>" />
						<?php endif; ?>
						<select name="sub_status">
							<option value=""><?php esc_html_e( 'همه وضعیت‌ها', 'notan-academy' ); ?></option>
							<option value="active" <?php selected( $sub_status, 'active' ); ?>><?php echo esc_html( Notan_Academy_Jalali::status_label( 'active' ) ); ?></option>
							<option value="expired" <?php selected( $sub_status, 'expired' ); ?>><?php echo esc_html( Notan_Academy_Jalali::status_label( 'expired' ) ); ?></option>
							<option value="suspended" <?php selected( $sub_status, 'suspended' ); ?>><?php echo esc_html( Notan_Academy_Jalali::status_label( 'suspended' ) ); ?></option>
							<option value="cancelled" <?php selected( $sub_status, 'cancelled' ); ?>><?php echo esc_html( Notan_Academy_Jalali::status_label( 'cancelled' ) ); ?></option>
						</select>
						<button type="submit" class="notan-btn notan-btn--ghost"><?php esc_html_e( 'فیلتر', 'notan-academy' ); ?></button>
					</form>
				</div>

				<?php if ( empty( $subs['items'] ) ) : ?>
					<?php
					AdminLayout::render_empty_state(
						__( 'اشتراکی با این فیلتر یافت نشد', 'notan-academy' ),
						__( 'فیلتر وضعیت را تغییر دهید یا اشتراک جدیدی برای ورزشکار فعال کنید.', 'notan-academy' ),
						__( 'فعال‌سازی اشتراک', 'notan-academy' ),
						'notan-drawer-activate-sub'
					);
					?>
				<?php else : ?>
					<div class="notan-table-wrap">
						<table class="widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'ورزشکار', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'پلن', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'تاریخ انقضا', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'وضعیت', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'عملیات چرخه حیات', 'notan-academy' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $subs['items'] as $sub ) : ?>
									<tr>
										<td><strong><?php echo esc_html( (string) ( $sub->display_name ?? '#' . $sub->user_id ) ); ?></strong></td>
										<td><?php echo esc_html( (string) $sub->plan_title ); ?></td>
										<td><?php echo esc_html( Notan_Academy_Jalali::format_date( (string) ( $sub->expiry_date ?? '' ) ) ); ?></td>
										<td><?php echo AdminLayout::status_badge( (string) $sub->status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
										<td>
											<div class="notan-inline-form">
												<form method="post" class="notan-inline-form" data-notan-confirm="<?php esc_attr_e( 'آیا از تمدید ۳۰ روزه این اشتراک اطمینان دارید؟', 'notan-academy' ); ?>">
													<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
													<input type="hidden" name="notan_admin_op" value="extend_subscription_admin" />
													<input type="hidden" name="subscription_id" value="<?php echo esc_attr( (string) $sub->id ); ?>" />
													<input type="hidden" name="extra_days" value="30" />
													<button type="submit" class="notan-btn notan-btn--ghost notan-btn--sm"><?php esc_html_e( '+۳۰ روز تمدید', 'notan-academy' ); ?></button>
												</form>
												<form method="post" class="notan-inline-form" data-notan-confirm="<?php esc_attr_e( 'آیا از تغییر وضعیت این اشتراک اطمینان دارید؟', 'notan-academy' ); ?>">
													<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
													<input type="hidden" name="notan_admin_op" value="change_subscription_status_admin" />
													<input type="hidden" name="subscription_id" value="<?php echo esc_attr( (string) $sub->id ); ?>" />
													<select name="status">
														<option value="active" <?php selected( (string) $sub->status, 'active' ); ?>><?php esc_html_e( 'فعال', 'notan-academy' ); ?></option>
														<option value="suspended" <?php selected( (string) $sub->status, 'suspended' ); ?>><?php esc_html_e( 'تعلیق', 'notan-academy' ); ?></option>
														<option value="cancelled" <?php selected( (string) $sub->status, 'cancelled' ); ?>><?php esc_html_e( 'لغو', 'notan-academy' ); ?></option>
													</select>
													<button type="submit" class="notan-btn notan-btn--ghost notan-btn--sm"><?php esc_html_e( 'اعمال', 'notan-academy' ); ?></button>
												</form>
											</div>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<?php AdminLayout::render_pagination( $paged, (int) ( $subs['total'] ?? 0 ), $per_page, $base_sub_url ); ?>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php if ( $can_fin ) : ?>
			<div class="notan-card">
				<div class="notan-toolbar">
					<h2><?php esc_html_e( 'دفتر کل پرداخت‌ها و استرداد وجه', 'notan-academy' ); ?></h2>
					<div class="notan-inline-form">
						<form method="get" class="notan-inline-form">
							<input type="hidden" name="page" value="notan-academy-finance" />
							<?php if ( '' !== $sub_status ) : ?>
								<input type="hidden" name="sub_status" value="<?php echo esc_attr( $sub_status ); ?>" />
							<?php endif; ?>
							<select name="pay_status">
								<option value=""><?php esc_html_e( 'همه تراکنش‌ها', 'notan-academy' ); ?></option>
								<option value="paid" <?php selected( $pay_status, 'paid' ); ?>><?php echo esc_html( Notan_Academy_Jalali::status_label( 'paid' ) ); ?></option>
								<option value="pending" <?php selected( $pay_status, 'pending' ); ?>><?php echo esc_html( Notan_Academy_Jalali::status_label( 'pending' ) ); ?></option>
								<option value="refunded" <?php selected( $pay_status, 'refunded' ); ?>><?php echo esc_html( Notan_Academy_Jalali::status_label( 'refunded' ) ); ?></option>
								<option value="failed" <?php selected( $pay_status, 'failed' ); ?>><?php echo esc_html( Notan_Academy_Jalali::status_label( 'failed' ) ); ?></option>
							</select>
							<button type="submit" class="notan-btn notan-btn--ghost"><?php esc_html_e( 'فیلتر', 'notan-academy' ); ?></button>
						</form>
						<?php if ( $can_pay ) : ?>
							<button type="button" class="notan-btn notan-btn--primary notan-btn--sm" data-notan-drawer-toggle="notan-drawer-payment"><?php esc_html_e( 'ثبت پرداخت دستی', 'notan-academy' ); ?></button>
						<?php endif; ?>
					</div>
				</div>

				<?php if ( empty( $payments ) ) : ?>
					<?php
					AdminLayout::render_empty_state(
						__( 'تراکنشی با این فیلتر یافت نشد', 'notan-academy' ),
						__( 'فیلتر وضعیت تراکنش را تغییر دهید یا یک پرداخت دستی جدید ثبت کنید.', 'notan-academy' ),
						$can_pay ? __( 'ثبت پرداخت دستی', 'notan-academy' ) : '',
						$can_pay ? 'notan-drawer-payment' : ''
					);
					?>
				<?php else : ?>
					<div class="notan-table-wrap">
						<table class="widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'فاکتور', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'کاربر', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'تاریخ', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'مبلغ (تومان)', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'روش', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'وضعیت', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'استرداد', 'notan-academy' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $payments as $pay ) : ?>
									<?php $pm = (string) ( $pay['payment_method'] ?? '' ); ?>
									<tr>
										<td><code class="notan-ltr"><?php echo esc_html( (string) ( $pay['invoice_ref'] ?? '#' . $pay['id'] ) ); ?></code></td>
										<td><strong><?php echo esc_html( (string) ( $pay['display_name'] ?? '#' . $pay['user_id'] ) ); ?></strong></td>
										<td><?php echo esc_html( ! empty( $pay['created_at'] ) ? Notan_Academy_Jalali::format_date( (string) $pay['created_at'] ) : '—' ); ?></td>
										<td><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( number_format( (int) ( $pay['amount_toman'] ?? 0 ) ) ) ); ?></strong></td>
										<td><?php echo esc_html( $method_labels[ $pm ] ?? $pm ); ?></td>
										<td><?php echo AdminLayout::status_badge( (string) ( $pay['status'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
										<td>
											<?php if ( $this->permissions->can_process_refunds( null ) && 'refunded' !== (string) ( $pay['status'] ?? '' ) ) : ?>
												<form method="post" class="notan-inline-form" data-notan-confirm="<?php esc_attr_e( 'آیا از ثبت استرداد کامل این پرداخت اطمینان دارید؟', 'notan-academy' ); ?>">
													<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
													<input type="hidden" name="notan_admin_op" value="refund_payment_admin" />
													<input type="hidden" name="payment_id" value="<?php echo esc_attr( (string) $pay['id'] ); ?>" />
													<input type="text" name="reason" placeholder="<?php esc_attr_e( 'علت استرداد', 'notan-academy' ); ?>" />
													<button type="submit" class="notan-btn notan-btn--danger notan-btn--sm"><?php esc_html_e( 'استرداد کامل', 'notan-academy' ); ?></button>
												</form>
											<?php else : ?>
												<span><?php echo ! empty( $pay['refund_amount_toman'] ) ? esc_html( Notan_Academy_Jalali::to_persian_digits( number_format( (int) $pay['refund_amount_toman'] ) ) . ' ت' ) : '—'; ?></span>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php
		AdminLayout::end();
	}
}
