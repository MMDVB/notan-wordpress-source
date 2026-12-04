<?php
/**
 * Notan Academy — Admin Views: Dashboard KPIs, Athletes, Coaches, Sports & Roles
 *
 * @package NotanAcademy\Admin
 * @since   2.0.0
 */

namespace NotanAcademy\Admin;

use NotanAcademy\Core\Container;
use NotanAcademy\Security\RoleManager;
use Notan_Academy_Jalali;
use Notan_Academy_Coach_Linker;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PeopleAdminPage {

	private $container;
	private $permissions;

	public function __construct( Container $container ) {
		$this->container   = $container;
		$this->permissions = $container->get( 'permissions' );
	}

	/**
	 * Render live SQL Analytics KPI Dashboard inside the unified AdminLayout shell.
	 */
	public function render_dashboard() {
		if ( ! $this->permissions->can_manage_academy( null ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'notan-academy' ), '', array( 'response' => 403 ) );
		}

		$analytics = $this->container->get( 'analytics_service' );
		$kpis      = $analytics->get_academy_overview_kpis();
		$series    = $analytics->get_monthly_revenue_series();

		$max_rev = 1;
		foreach ( $series as $pt ) {
			if ( (int) $pt['amount'] > $max_rev ) {
				$max_rev = (int) $pt['amount'];
			}
		}

		$user_stats     = function_exists( 'count_users' ) ? count_users() : array();
		$total_wp_users = isset( $user_stats['total_users'] ) ? (int) $user_stats['total_users'] : 0;
		$avail_roles    = isset( $user_stats['avail_roles'] ) && is_array( $user_stats['avail_roles'] ) ? $user_stats['avail_roles'] : array();

		$count_athletes = (int) ( $avail_roles['notan_athlete'] ?? 0 ) + (int) ( $avail_roles['subscriber'] ?? 0 );
		$count_coaches  = (int) ( $avail_roles['notan_coach'] ?? 0 );
		$count_staff    = (int) ( $avail_roles['administrator'] ?? 0 )
			+ (int) ( $avail_roles['notan_academy_manager'] ?? 0 )
			+ (int) ( $avail_roles['notan_finance_manager'] ?? 0 )
			+ (int) ( $avail_roles['notan_receptionist'] ?? 0 );
		$count_other    = max( 0, $total_wp_users - ( $count_athletes + $count_coaches + $count_staff ) );

		$user_slices = array(
			array(
				'label' => __( 'ورزشکاران', 'notan-academy' ),
				'count' => $count_athletes,
				'color' => '#00A878',
			),
			array(
				'label' => __( 'مربیان', 'notan-academy' ),
				'count' => $count_coaches,
				'color' => '#052D29',
			),
			array(
				'label' => __( 'مدیران و کادر', 'notan-academy' ),
				'count' => $count_staff,
				'color' => '#19C99A',
			),
			array(
				'label' => __( 'مشتریان / سایر', 'notan-academy' ),
				'count' => $count_other,
				'color' => '#BBE7D7',
			),
		);

		$donut_circ   = 314.16; // 2 * pi * 50
		$donut_total  = max( 1, $total_wp_users );
		$donut_offset = 0.0;

		AdminLayout::begin(
			array(
				'active_slug'   => 'notan-academy-dashboard',
				'greeting_mode' => true,
				'page_subtitle' => __( 'به پنل مدیریت آکادمی ورزشی نوتان خوش آمدید — آمار لحظه‌ای دیتابیس', 'notan-academy' ),
			)
		);
		?>
		<div class="notan-kpi-grid notan-kpi-grid--4">
			<div class="notan-kpi-card">
				<span class="notan-kpi-label"><?php esc_html_e( 'ورزشکاران فعال', 'notan-academy' ); ?></span>
				<strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $kpis['athletes_active'] ) ); ?></strong>
			</div>
			<div class="notan-kpi-card">
				<span class="notan-kpi-label"><?php esc_html_e( 'مربیان فعال', 'notan-academy' ); ?></span>
				<strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $kpis['coaches_active'] ) ); ?></strong>
			</div>
			<div class="notan-kpi-card">
				<span class="notan-kpi-label"><?php esc_html_e( 'اشتراک‌های فعال', 'notan-academy' ); ?></span>
				<strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $kpis['subscriptions_active'] ) ); ?></strong>
			</div>
			<?php if ( $this->permissions->can_view_financial_reports( null ) ) : ?>
				<div class="notan-kpi-card notan-kpi-accent">
					<span class="notan-kpi-label"><?php esc_html_e( 'درآمد خالص کل (تومان)', 'notan-academy' ); ?></span>
					<strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( number_format( (int) $kpis['net_revenue_toman'] ) ) ); ?></strong>
				</div>
			<?php else : ?>
				<div class="notan-kpi-card notan-kpi-accent">
					<span class="notan-kpi-label"><?php esc_html_e( 'کلاس‌های باز', 'notan-academy' ); ?></span>
					<strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $kpis['classes_open'] ) ); ?></strong>
				</div>
			<?php endif; ?>
		</div>

		<div class="notan-admin-mini-stats">
			<div class="notan-admin-mini-stat">
				<span><?php esc_html_e( 'کلاس‌های باز', 'notan-academy' ); ?></span>
				<strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $kpis['classes_open'] ) ); ?></strong>
			</div>
			<div class="notan-admin-mini-stat">
				<span><?php esc_html_e( 'برنامه‌های تمرینی جاری', 'notan-academy' ); ?></span>
				<strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $kpis['programs_active'] ) ); ?></strong>
			</div>
			<div class="notan-admin-mini-stat">
				<span><?php esc_html_e( 'گزارش‌های در انتظار بررسی', 'notan-academy' ); ?></span>
				<strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $kpis['reports_pending'] ) ); ?></strong>
			</div>
			<div class="notan-admin-mini-stat">
				<span><?php esc_html_e( 'جلسات حضور ثبت‌شده', 'notan-academy' ); ?></span>
				<strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $kpis['attendance_sessions'] ) ); ?></strong>
			</div>
		</div>

		<div class="notan-admin-split-2">
			<?php if ( $this->permissions->can_view_financial_reports( null ) ) : ?>
				<div class="notan-card">
					<h2><?php esc_html_e( 'روند درآمد خالص ۶ ماه اخیر (تومان)', 'notan-academy' ); ?></h2>
					<div class="notan-chart-bars">
						<?php foreach ( $series as $point ) : ?>
							<?php $pct = (int) round( ( (int) $point['amount'] / $max_rev ) * 100 ); ?>
							<div class="notan-bar-col">
								<div class="notan-bar-val"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( number_format( (int) $point['amount'] ) ) ); ?></div>
								<div class="notan-bar-track"><div class="notan-bar-fill" style="height:<?php echo esc_attr( (string) max( 6, $pct ) ); ?>%"></div></div>
								<div class="notan-bar-lbl"><?php echo esc_html( $point['month'] ); ?></div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>

			<div class="notan-card">
				<h2><?php esc_html_e( 'ترکیب کاربران آکادمی', 'notan-academy' ); ?></h2>
				<div class="notan-admin-donut-wrap">
					<div class="notan-admin-donut-box">
						<svg width="152" height="152" viewBox="0 0 130 130" aria-hidden="true">
							<circle cx="65" cy="65" r="50" fill="none" stroke="#E8F0ED" stroke-width="18" />
							<?php if ( $total_wp_users > 0 ) : ?>
								<?php foreach ( $user_slices as $slice ) : ?>
									<?php if ( $slice['count'] <= 0 ) : ?>
										<?php continue; ?>
									<?php endif; ?>
									<?php
									$seg_len = ( $slice['count'] / $donut_total ) * $donut_circ;
									$dash    = sprintf( '%.2f %.2f', $seg_len, $donut_circ );
									$offset  = sprintf( '%.2f', -$donut_offset );
									$donut_offset += $seg_len;
									?>
									<circle cx="65" cy="65" r="50" fill="none" stroke="<?php echo esc_attr( $slice['color'] ); ?>" stroke-width="18" stroke-dasharray="<?php echo esc_attr( $dash ); ?>" stroke-dashoffset="<?php echo esc_attr( $offset ); ?>" transform="rotate(-90 65 65)" />
								<?php endforeach; ?>
							<?php endif; ?>
						</svg>
						<div class="notan-admin-donut-center">
							<strong class="notan-admin-donut-total"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $total_wp_users ) ); ?></strong>
							<span class="notan-admin-donut-unit"><?php esc_html_e( 'نفر کاربر', 'notan-academy' ); ?></span>
						</div>
					</div>

					<div class="notan-admin-legend">
						<?php foreach ( $user_slices as $slice ) : ?>
							<?php $share_pct = $total_wp_users > 0 ? (int) round( ( $slice['count'] / $donut_total ) * 100 ) : 0; ?>
							<div class="notan-admin-legend-row">
								<span class="notan-admin-legend-label">
									<span class="notan-admin-legend-dot" style="background:<?php echo esc_attr( $slice['color'] ); ?>;"></span>
									<?php echo esc_html( $slice['label'] ); ?>
								</span>
								<strong class="notan-admin-legend-val">
									<?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $slice['count'] ) . ' (' . Notan_Academy_Jalali::to_persian_digits( $share_pct ) . '٪)' ); ?>
								</strong>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
		</div>

		<div class="notan-card">
			<h2><?php esc_html_e( 'ماتریس کنترل دسترسی ۷ نقش آکادمی (RBAC)', 'notan-academy' ); ?></h2>
			<div class="notan-table-wrap">
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'نقش کاربری', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'دوره‌ها و حضوروغیاب', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'برنامه و بانک حرکت', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'مالی و اشتراک', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'محدوده دسترسی', 'notan-academy' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<tr><td><strong>مدیر کل (Administrator)</strong></td><td>دسترسی کامل</td><td>دسترسی کامل</td><td>کامل + مهاجرت تاییدشده</td><td>سراسری</td></tr>
						<tr><td><strong>مدیر آکادمی (Academy Manager)</strong></td><td>کامل</td><td>کامل</td><td>مدیریت اشتراک (بدون بازپرداخت)</td><td>عملیاتی بدون ارتقای نقش</td></tr>
						<tr><td><strong>مربی رسمی (Coach)</strong></td><td>فقط دوره‌ها و کلاس‌های محول‌شده</td><td>کامل برای شاگردان خود</td><td>عدم دسترسی</td><td>ایزوله‌شده به شاگردان خود</td></tr>
						<tr><td><strong>مدیر مالی (Finance Manager)</strong></td><td>مشاهده پایه</td><td>عدم دسترسی</td><td>پرداخت، استرداد، گزارش</td><td>فقط مالی</td></tr>
						<tr><td><strong>مسئول پذیرش (Receptionist)</strong></td><td>ثبت‌نام و حضوروغیاب</td><td>عدم دسترسی</td><td>مشاهده وضعیت عضویت</td><td>میز پذیرش</td></tr>
						<tr><td><strong>ورزشکار (Athlete)</strong></td><td>دوره‌ها و جلسات خود</td><td>اجرا و ثبت تمرین خود</td><td>مشاهده اشتراک و پرداخت خود</td><td>حساب شخصی</td></tr>
						<tr><td><strong>مشتری فروشگاه (Shop Customer)</strong></td><td>بدون دسترسی پنل تمرینی</td><td>عدم دسترسی</td><td>سفارش‌های فروشگاه ووکامرس</td><td>فروشگاه تجهیزات</td></tr>
					</tbody>
				</table>
			</div>
		</div>
		<?php
		AdminLayout::end();
	}

	/**
	 * Render Athletes CRUD + Detail Drawer + Filters + Pagination + CSV Export page.
	 */
	public function render_athletes( $notice = '', $error = '' ) {
		if ( ! $this->permissions->current_user_has_cap( 'notan_manage_all_athletes' ) && ! $this->permissions->can_manage_academy( null ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'notan-academy' ), '', array( 'response' => 403 ) );
		}

		$athlete_svc = $this->container->get( 'athlete_service' );
		$sport_svc   = $this->container->get( 'sport_service' );
		$coach_svc   = $this->container->get( 'coach_service' );

		$search   = isset( $_GET['s'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['s'] ) ) : '';
		$status_f = isset( $_GET['status'] ) ? sanitize_key( (string) wp_unslash( $_GET['status'] ) ) : '';
		$paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$per_page = 25;
		$edit_uid = isset( $_GET['athlete_uid'] ) ? absint( $_GET['athlete_uid'] ) : 0;

		$list_args = array(
			'search'   => $search,
			'status'   => $status_f,
			'page'     => $paged,
			'per_page' => $per_page,
		);
		$list    = $athlete_svc->list_athletes( $list_args );
		$sports  = $sport_svc->list_sports();
		$coaches = $coach_svc->get_public_directory( array( 'per_page' => 100 ) );
		$detail  = $edit_uid > 0 ? $athlete_svc->get_athlete_profile( $edit_uid ) : null;
		$is_edit = is_array( $detail ) && empty( $detail->errors );
		if ( $is_edit ) {
			$athlete_svc->record_health_view_audit( $edit_uid );
		}

		$submitted_op   = isset( $_POST['notan_admin_op'] ) ? sanitize_key( (string) wp_unslash( $_POST['notan_admin_op'] ) ) : '';
		$drawer_open    = $is_edit || ( '' !== $error && in_array( $submitted_op, array( 'create_athlete_admin', 'update_athlete_admin' ), true ) );
		$base_list_url  = add_query_arg(
			array_filter(
				array(
					'page'   => 'notan-academy-athletes',
					's'      => $search,
					'status' => $status_f,
				)
			),
			admin_url( 'admin.php' )
		);

		AdminLayout::begin(
			array(
				'active_slug'    => 'notan-academy-athletes',
				'page_title'     => __( 'مدیریت ورزشکاران', 'notan-academy' ),
				'page_subtitle'  => __( 'جستجو، پرونده سلامت و ثبت ورزشکاران جدید آکادمی نوتان', 'notan-academy' ),
				'breadcrumb'     => __( 'ورزشکاران', 'notan-academy' ),
				'notice'         => $notice,
				'error'          => $error,
				'primary_action' => array(
					'label'     => __( 'افزودن ورزشکار جدید', 'notan-academy' ),
					'drawer_id' => 'notan-drawer-athlete',
				),
			)
		);

		$drawer_title = $is_edit
			? sprintf( __( 'ویرایش پرونده ورزشکار: %s', 'notan-academy' ), (string) $detail['display_name'] )
			: __( 'افزودن ورزشکار جدید', 'notan-academy' );
		$close_url = $is_edit ? admin_url( 'admin.php?page=notan-academy-athletes' ) : '';

		AdminLayout::begin_drawer(
			'notan-drawer-athlete',
			$drawer_title,
			$drawer_open,
			$is_edit ? __( 'بروزرسانی اطلاعات هویتی، مربی مسئول و سوابق سلامت ورزشکار', 'notan-academy' ) : __( 'ایجاد حساب کاربری و پرونده ورزشی جدید در سیستم', 'notan-academy' ),
			$close_url
		);

		if ( $is_edit ) :
			$hp = is_array( $detail['health_profile'] ?? null ) ? $detail['health_profile'] : array();
			?>
			<form method="post" class="notan-form-grid">
				<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
				<input type="hidden" name="notan_admin_op" value="update_athlete_admin" />
				<input type="hidden" name="athlete_user_id" value="<?php echo esc_attr( (string) $detail['user_id'] ); ?>" />

				<label><?php esc_html_e( 'نام و نام خانوادگی نمایشی', 'notan-academy' ); ?>
					<input type="text" name="display_name" value="<?php echo esc_attr( (string) $detail['display_name'] ); ?>" required />
				</label>
				<label><?php esc_html_e( 'موبایل', 'notan-academy' ); ?>
					<input type="text" name="mobile" value="<?php echo esc_attr( (string) $detail['mobile'] ); ?>" />
				</label>
				<label><?php esc_html_e( 'کد عضویت', 'notan-academy' ); ?>
					<input type="text" name="member_code" value="<?php echo esc_attr( (string) $detail['member_code'] ); ?>" />
				</label>
				<label><?php esc_html_e( 'رشته اصلی', 'notan-academy' ); ?>
					<select name="primary_sport_id">
						<option value="0">—</option>
						<?php foreach ( $sports as $sp ) : ?>
							<option value="<?php echo esc_attr( (string) $sp['id'] ); ?>" <?php selected( (int) $detail['primary_sport_id'], (int) $sp['id'] ); ?>><?php echo esc_html( $sp['name'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'مربی مسئول', 'notan-academy' ); ?>
					<select name="coach_user_id">
						<option value="0">—</option>
						<?php foreach ( (array) ( $coaches['items'] ?? array() ) as $ch ) : ?>
							<?php if ( (int) $ch['user_id'] > 0 ) : ?>
								<option value="<?php echo esc_attr( (string) $ch['user_id'] ); ?>" <?php selected( (int) $detail['coach_user_id'], (int) $ch['user_id'] ); ?>><?php echo esc_html( $ch['full_name'] ); ?></option>
							<?php endif; ?>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'وضعیت', 'notan-academy' ); ?>
					<select name="status">
						<option value="active" <?php selected( (string) $detail['status'], 'active' ); ?>><?php esc_html_e( 'فعال', 'notan-academy' ); ?></option>
						<option value="inactive" <?php selected( (string) $detail['status'], 'inactive' ); ?>><?php esc_html_e( 'غیرفعال', 'notan-academy' ); ?></option>
						<option value="suspended" <?php selected( (string) $detail['status'], 'suspended' ); ?>><?php esc_html_e( 'معلق', 'notan-academy' ); ?></option>
					</select>
				</label>
				<label><?php esc_html_e( 'تاریخ تولد', 'notan-academy' ); ?>
					<input type="date" name="birth_date" value="<?php echo esc_attr( (string) ( $detail['birth_date'] ?? '' ) ); ?>" />
				</label>
				<label><?php esc_html_e( 'تماس اضطراری', 'notan-academy' ); ?>
					<input type="text" name="emergency_contact" value="<?php echo esc_attr( (string) ( $detail['emergency_contact'] ?? '' ) ); ?>" />
				</label>
				<label class="notan-col-span-2"><?php esc_html_e( 'آسیب‌دیدگی‌های قبلی یا فعلی', 'notan-academy' ); ?>
					<textarea name="injuries" rows="2"><?php echo esc_textarea( (string) ( $hp['injuries'] ?? '' ) ); ?></textarea>
				</label>
				<label><?php esc_html_e( 'مشکلات مفاصل (زانو، شانه و...)', 'notan-academy' ); ?>
					<input type="text" name="joint_issues" value="<?php echo esc_attr( (string) ( $hp['joint_issues'] ?? '' ) ); ?>" />
				</label>
				<label><?php esc_html_e( 'سابقه درد کمر / ستون فقرات', 'notan-academy' ); ?>
					<input type="text" name="spine_back_issues" value="<?php echo esc_attr( (string) ( $hp['spine_back_issues'] ?? '' ) ); ?>" />
				</label>
				<label><?php esc_html_e( 'جراحی‌ها و محدودیت‌های حرکتی', 'notan-academy' ); ?>
					<input type="text" name="physical_limitations" value="<?php echo esc_attr( (string) ( $hp['physical_limitations'] ?? '' ) ); ?>" />
				</label>
				<label><?php esc_html_e( 'ممنوعیت پزشکی / حساسیت', 'notan-academy' ); ?>
					<input type="text" name="medical_restrictions" value="<?php echo esc_attr( (string) ( $hp['medical_restrictions'] ?? '' ) ); ?>" />
				</label>
				<label class="notan-col-span-2"><?php esc_html_e( 'یادداشت پزشکی / سلامت', 'notan-academy' ); ?>
					<textarea name="medical_notes" rows="2"><?php echo esc_textarea( (string) ( $detail['medical_notes'] ?? '' ) ); ?></textarea>
				</label>
				<div class="notan-col-span-2 notan-checks-row">
					<label><input type="checkbox" name="has_injury_flag" value="1" <?php checked( ! empty( $hp['has_injury_flag'] ) ); ?> /> <?php esc_html_e( 'ورزشکار دارای سابقه آسیب‌دیدگی نیازمند احتیاط است', 'notan-academy' ); ?></label>
					<label><input type="checkbox" name="medical_consent" value="1" <?php checked( ! empty( $detail['medical_consent'] ) ); ?> /> <?php esc_html_e( 'تأییدیه رضایت‌نامه سلامت ثبت شده است', 'notan-academy' ); ?></label>
				</div>
				<div class="notan-col-span-2 notan-inline-form">
					<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'ذخیره تغییرات پرونده', 'notan-academy' ); ?></button>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=notan-academy-athletes' ) ); ?>" class="notan-btn notan-btn--ghost"><?php esc_html_e( 'بازگشت به فهرست', 'notan-academy' ); ?></a>
				</div>
			</form>
		<?php else : ?>
			<form method="post" class="notan-form-grid">
				<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
				<input type="hidden" name="notan_admin_op" value="create_athlete_admin" />
				<label><?php esc_html_e( 'نام', 'notan-academy' ); ?><input type="text" name="first_name" required /></label>
				<label><?php esc_html_e( 'نام خانوادگی', 'notan-academy' ); ?><input type="text" name="last_name" required /></label>
				<label><?php esc_html_e( 'ایمیل', 'notan-academy' ); ?><input type="email" name="email" required /></label>
				<label><?php esc_html_e( 'موبایل (09xxxxxxxxx)', 'notan-academy' ); ?><input type="text" name="mobile" /></label>
				<label><?php esc_html_e( 'رمز عبور موقت', 'notan-academy' ); ?><input type="password" name="password" placeholder="<?php esc_attr_e( 'حداقل ۸ کاراکتر + عدد', 'notan-academy' ); ?>" /></label>
				<label><?php esc_html_e( 'رشته اصلی', 'notan-academy' ); ?>
					<select name="primary_sport_id">
						<option value="0">—</option>
						<?php foreach ( $sports as $sp ) : ?>
							<option value="<?php echo esc_attr( (string) $sp['id'] ); ?>"><?php echo esc_html( $sp['name'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<div class="notan-col-span-2 notan-inline-form">
					<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'ثبت ورزشکار جدید', 'notan-academy' ); ?></button>
					<button type="button" class="notan-btn notan-btn--ghost" data-notan-drawer-close="notan-drawer-athlete"><?php esc_html_e( 'انصراف', 'notan-academy' ); ?></button>
				</div>
			</form>
		<?php endif; ?>
		<?php AdminLayout::end_drawer(); ?>

		<div class="notan-card">
			<div class="notan-toolbar">
				<form method="get" class="notan-inline-form">
					<input type="hidden" name="page" value="notan-academy-athletes" />
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'جستجو بر اساس نام، موبایل، کد عضویت...', 'notan-academy' ); ?>" />
					<select name="status">
						<option value=""><?php esc_html_e( 'همه وضعیت‌ها', 'notan-academy' ); ?></option>
						<option value="active" <?php selected( $status_f, 'active' ); ?>><?php echo esc_html( Notan_Academy_Jalali::status_label( 'active' ) ); ?></option>
						<option value="inactive" <?php selected( $status_f, 'inactive' ); ?>><?php echo esc_html( Notan_Academy_Jalali::status_label( 'inactive' ) ); ?></option>
						<option value="suspended" <?php selected( $status_f, 'suspended' ); ?>><?php echo esc_html( Notan_Academy_Jalali::status_label( 'suspended' ) ); ?></option>
					</select>
					<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'جستجو و فیلتر', 'notan-academy' ); ?></button>
					<?php if ( '' !== $search || '' !== $status_f ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=notan-academy-athletes' ) ); ?>" class="notan-btn notan-btn--ghost"><?php esc_html_e( 'پاک‌سازی فیلتر', 'notan-academy' ); ?></a>
					<?php endif; ?>
				</form>

				<form method="post" data-notan-no-loading="1">
					<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
					<input type="hidden" name="notan_admin_op" value="export_athletes_csv" />
					<button type="submit" class="notan-btn notan-btn--ghost"><?php esc_html_e( 'خروجی CSV ورزشکاران', 'notan-academy' ); ?></button>
				</form>
			</div>

			<?php if ( is_wp_error( $list ) || empty( $list['items'] ) ) : ?>
				<?php
				AdminLayout::render_empty_state(
					__( 'ورزشکاری یافت نشد', 'notan-academy' ),
					'' !== $search || '' !== $status_f
						? __( 'فیلتر یا عبارت جستجوی خود را تغییر دهید تا ورزشکاران مطابق نمایش داده شوند.', 'notan-academy' )
						: __( 'هنوز ورزشکاری در آکادمی ثبت نشده است. با دکمه زیر اولین ورزشکار را ثبت کنید.', 'notan-academy' ),
					__( 'افزودن ورزشکار جدید', 'notan-academy' ),
					'notan-drawer-athlete'
				);
				?>
			<?php else : ?>
				<div class="notan-table-wrap">
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'کد عضویت', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'نام ورزشکار', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'موبایل', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'سطح', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'وضعیت', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'عملیات', 'notan-academy' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php
							$lvl_map = array(
								'beginner'     => __( 'مبتدی', 'notan-academy' ),
								'intermediate' => __( 'متوسط', 'notan-academy' ),
								'advanced'     => __( 'پیشرفته', 'notan-academy' ),
								'pro'          => __( 'حرفه‌ای', 'notan-academy' ),
							);
							foreach ( $list['items'] as $ath ) :
								$lvl = (string) ( $ath['athletic_level'] ?? '' );
								?>
								<tr>
									<td><code class="notan-ltr"><?php echo esc_html( (string) $ath['member_code'] ); ?></code></td>
									<td><strong><?php echo esc_html( '' !== (string) $ath['display_name'] ? (string) $ath['display_name'] : '#' . (int) $ath['user_id'] ); ?></strong></td>
									<td><span class="notan-ltr"><?php echo esc_html( '' !== (string) $ath['mobile'] ? (string) $ath['mobile'] : '—' ); ?></span></td>
									<td><?php echo esc_html( '' !== $lvl ? ( $lvl_map[ $lvl ] ?? $lvl ) : '—' ); ?></td>
									<td><?php echo AdminLayout::status_badge( (string) $ath['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
									<td>
										<a class="notan-btn notan-btn--ghost notan-btn--sm" href="<?php echo esc_url( add_query_arg( array( 'page' => 'notan-academy-athletes', 'athlete_uid' => (int) $ath['user_id'] ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'پرونده و ویرایش', 'notan-academy' ); ?></a>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php AdminLayout::render_pagination( $paged, (int) ( $list['total'] ?? count( $list['items'] ) ), $per_page, $base_list_url ); ?>
			<?php endif; ?>
		</div>
		<?php
		AdminLayout::end();
	}

	/**
	 * Render Sports, Coach Profiles & User Role Management page.
	 */
	public function render_sports_and_coaches( $notice = '', $error = '' ) {
		if ( ! $this->permissions->can_manage_academy( null ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'notan-academy' ), '', array( 'response' => 403 ) );
		}

		$sport_svc = $this->container->get( 'sport_service' );
		$coach_svc = $this->container->get( 'coach_service' );
		$sports    = $sport_svc->list_sports();
		$coaches   = $coach_svc->get_public_directory( array( 'per_page' => 100 ) );
		$users     = get_users( array( 'number' => 100, 'orderby' => 'ID', 'order' => 'DESC' ) );
		$linkable_users = array_filter(
			Notan_Academy_Coach_Linker::get_wp_users_for_linking(),
			static function ( $candidate ) {
				return empty( $candidate['linked_coach'] );
			}
		);

		$submitted_op     = isset( $_POST['notan_admin_op'] ) ? sanitize_key( (string) wp_unslash( $_POST['notan_admin_op'] ) ) : '';
		$open_sport_draw  = ( '' !== $error && 'create_sport' === $submitted_op );
		$open_coach_draw  = ( '' !== $error && 'create_coach_profile' === $submitted_op );

		AdminLayout::begin(
			array(
				'active_slug'       => 'notan-academy-sports-coaches',
				'page_title'        => __( 'رشته‌های ورزشی، مربیان و نقش‌ها', 'notan-academy' ),
				'page_subtitle'     => __( 'مدیریت رشته‌های ورزشی، ثبت پروفایل مربیان و تخصیص ایمن نقش‌های ۷گانه', 'notan-academy' ),
				'breadcrumb'        => __( 'رشته‌ها و مربیان', 'notan-academy' ),
				'notice'            => $notice,
				'error'             => $error,
				'primary_action'    => array(
					'label'     => __( 'ثبت مربی جدید', 'notan-academy' ),
					'drawer_id' => 'notan-drawer-coach',
				),
				'secondary_actions' => array(
					array(
						'label'     => __( 'افزودن رشته جدید', 'notan-academy' ),
						'drawer_id' => 'notan-drawer-sport',
					),
				),
			)
		);

		AdminLayout::begin_drawer(
			'notan-drawer-sport',
			__( 'افزودن رشته ورزشی جدید', 'notan-academy' ),
			$open_sport_draw,
			__( 'تعریف رشته پویا جهت استفاده در کلاس‌ها، دوره‌ها و برنامه‌های تمرینی', 'notan-academy' )
		);
		?>
		<form method="post" class="notan-form-grid">
			<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
			<input type="hidden" name="notan_admin_op" value="create_sport" />
			<label><?php esc_html_e( 'نام رشته', 'notan-academy' ); ?>
				<input type="text" name="name" placeholder="<?php esc_attr_e( 'مثلاً بدنسازی، دوومیدانی', 'notan-academy' ); ?>" required />
			</label>
			<label><?php esc_html_e( 'کد انگلیسی', 'notan-academy' ); ?>
				<input type="text" name="discipline_code" placeholder="<?php esc_attr_e( 'مثلاً strength', 'notan-academy' ); ?>" />
			</label>
			<label class="notan-col-span-2"><?php esc_html_e( 'توضیحات کوتاه', 'notan-academy' ); ?>
				<input type="text" name="description" placeholder="<?php esc_attr_e( 'معرفی کوتاه رشته ورزشی', 'notan-academy' ); ?>" />
			</label>
			<div class="notan-col-span-2 notan-inline-form">
				<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'افزودن رشته', 'notan-academy' ); ?></button>
				<button type="button" class="notan-btn notan-btn--ghost" data-notan-drawer-close="notan-drawer-sport"><?php esc_html_e( 'انصراف', 'notan-academy' ); ?></button>
			</div>
		</form>
		<?php
		AdminLayout::end_drawer();

		AdminLayout::begin_drawer(
			'notan-drawer-coach',
			__( 'ثبت پروفایل مربی جدید', 'notan-academy' ),
			$open_coach_draw,
			__( 'ثبت مربی و اتصال اختیاری به حساب کاربری وردپرس یا ساخت حساب جدید با تأیید صریح', 'notan-academy' )
		);
		?>
		<form method="post" class="notan-form-grid">
			<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
			<input type="hidden" name="notan_admin_op" value="create_coach_profile" />
			<label><?php esc_html_e( 'نام کامل مربی', 'notan-academy' ); ?><input type="text" name="full_name" required /></label>
			<label><?php esc_html_e( 'تخصص اصلی', 'notan-academy' ); ?><input type="text" name="specialty" required /></label>
			<label><?php esc_html_e( 'سابقه و مدارک', 'notan-academy' ); ?><input type="text" name="credential" /></label>
			<label><?php esc_html_e( 'موبایل', 'notan-academy' ); ?><input type="text" name="mobile" /></label>
			<label class="notan-col-span-2"><?php esc_html_e( 'معرفی و بیوگرافی', 'notan-academy' ); ?><textarea name="bio" rows="2"></textarea></label>

			<div class="notan-col-span-2 notan-subbox">
				<h3 style="margin-top:0;"><?php esc_html_e( 'حساب کاربری مربی', 'notan-academy' ); ?></h3>
				<p class="notan-admin-sub" style="margin-bottom:12px;"><?php esc_html_e( 'مشخص کنید مربی با چه روشی وارد سامانه شود. در صورت انتخاب «بدون حساب»، بعداً هم می‌توانید از بخش اتصال مربیان حسابی به او متصل کنید.', 'notan-academy' ); ?></p>
				<div class="notan-checks-row notan-radio-row" style="margin-bottom:12px;">
					<label><input type="radio" name="account_mode" value="none" checked /> <?php esc_html_e( 'فعلاً بدون حساب کاربری', 'notan-academy' ); ?></label>
					<label><input type="radio" name="account_mode" value="existing" /> <?php esc_html_e( 'اتصال به حساب موجود وردپرس', 'notan-academy' ); ?></label>
					<?php if ( current_user_can( 'create_users' ) && current_user_can( 'notan_manage_academy' ) ) : ?>
						<label><input type="radio" name="account_mode" value="new" /> <?php esc_html_e( 'ساخت حساب کاربری جدید برای مربی', 'notan-academy' ); ?></label>
					<?php endif; ?>
				</div>

				<div class="notan-form-grid">
					<?php if ( ! empty( $linkable_users ) ) : ?>
						<label class="notan-col-span-2"><?php esc_html_e( 'انتخاب حساب موجود (فقط حساب‌های متصل‌نشده)', 'notan-academy' ); ?>
							<select name="existing_user_id">
								<option value=""><?php esc_html_e( '— انتخاب کاربر —', 'notan-academy' ); ?></option>
								<?php foreach ( $linkable_users as $candidate ) : ?>
									<option value="<?php echo esc_attr( (string) $candidate['id'] ); ?>"><?php echo esc_html( $candidate['display_name'] . ' — ' . $candidate['user_email'] . ' (' . $candidate['user_login'] . ')' ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
					<?php else : ?>
						<p class="notan-col-span-2 notan-admin-sub" style="margin:0;"><?php esc_html_e( 'در حال حاضر حساب کاربری آزاد برای اتصال وجود ندارد.', 'notan-academy' ); ?></p>
					<?php endif; ?>

					<?php if ( current_user_can( 'create_users' ) && current_user_can( 'notan_manage_academy' ) ) : ?>
						<label><?php esc_html_e( 'نام کاربری جدید', 'notan-academy' ); ?><input type="text" name="new_user_login" autocomplete="off" /></label>
						<label><?php esc_html_e( 'ایمیل حساب جدید', 'notan-academy' ); ?><input type="email" name="new_user_email" /></label>
						<label><?php esc_html_e( 'نام نمایشی حساب', 'notan-academy' ); ?><input type="text" name="new_user_display_name" /></label>
						<div class="notan-col-span-2 notan-checks-row">
							<label><input type="checkbox" name="notify_new_user" value="1" /> <?php esc_html_e( 'ارسال ایمیل اطلاع‌رسانی ساخت حساب به مربی', 'notan-academy' ); ?></label>
							<label><input type="checkbox" name="confirm_create_user" value="1" /> <?php esc_html_e( 'ساخت حساب جدید و اختصاص نقش مربی را تأیید می‌کنم.', 'notan-academy' ); ?></label>
						</div>
					<?php else : ?>
						<p class="notan-col-span-2 notan-admin-sub" style="margin:0;"><?php esc_html_e( 'برای ساخت حساب جدید، دسترسی create_users لازم است. می‌توانید حساب موجود را متصل کنید.', 'notan-academy' ); ?></p>
					<?php endif; ?>
				</div>
			</div>

			<div class="notan-col-span-2 notan-inline-form">
				<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'ثبت مربی', 'notan-academy' ); ?></button>
				<button type="button" class="notan-btn notan-btn--ghost" data-notan-drawer-close="notan-drawer-coach"><?php esc_html_e( 'انصراف', 'notan-academy' ); ?></button>
			</div>
		</form>
		<?php
		AdminLayout::end_drawer();
		?>

		<div class="notan-card">
			<div class="notan-card-head">
				<h2><?php esc_html_e( 'رشته‌های ورزشی فعال آکادمی', 'notan-academy' ); ?></h2>
				<button type="button" class="notan-btn notan-btn--ghost notan-btn--sm" data-notan-drawer-toggle="notan-drawer-sport"><?php esc_html_e( '+ افزودن رشته', 'notan-academy' ); ?></button>
			</div>
			<?php if ( empty( $sports ) ) : ?>
				<?php AdminLayout::render_empty_state( __( 'هنوز رشته ورزشی ثبت نشده است', 'notan-academy' ), '', __( 'افزودن رشته جدید', 'notan-academy' ), 'notan-drawer-sport' ); ?>
			<?php else : ?>
				<div class="notan-table-wrap">
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'نام', 'notan-academy' ); ?></th><th><?php esc_html_e( 'کد', 'notan-academy' ); ?></th><th><?php esc_html_e( 'کلاس‌ها / برنامه‌ها', 'notan-academy' ); ?></th><th><?php esc_html_e( 'وضعیت', 'notan-academy' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $sports as $sp ) : ?>
								<tr>
									<td><strong><?php echo esc_html( $sp['name'] ); ?></strong></td>
									<td><code class="notan-ltr"><?php echo esc_html( $sp['discipline_code'] ); ?></code></td>
									<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $sp['classes_count'] . ' / ' . $sp['plans_count'] ) ); ?></td>
									<td><?php echo AdminLayout::status_badge( (string) $sp['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>

		<div class="notan-card">
			<div class="notan-card-head">
				<h2><?php esc_html_e( 'فهرست مربیان آکادمی', 'notan-academy' ); ?></h2>
				<div class="notan-inline-form">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=notan-academy-coaches' ) ); ?>" class="notan-btn notan-btn--ghost notan-btn--sm"><?php esc_html_e( 'مدیریت اتصال حساب‌های WP', 'notan-academy' ); ?></a>
					<button type="button" class="notan-btn notan-btn--primary notan-btn--sm" data-notan-drawer-toggle="notan-drawer-coach"><?php esc_html_e( '+ ثبت مربی جدید', 'notan-academy' ); ?></button>
				</div>
			</div>
			<?php if ( empty( $coaches['items'] ) ) : ?>
				<?php AdminLayout::render_empty_state( __( 'هنوز مربی ثبت نشده است', 'notan-academy' ), '', __( 'ثبت مربی جدید', 'notan-academy' ), 'notan-drawer-coach' ); ?>
			<?php else : ?>
				<div class="notan-table-wrap">
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'مربی', 'notan-academy' ); ?></th><th><?php esc_html_e( 'تخصص', 'notan-academy' ); ?></th><th><?php esc_html_e( 'کلاس‌ها / شاگردان فعال', 'notan-academy' ); ?></th><th><?php esc_html_e( 'وضعیت اتصال WP', 'notan-academy' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $coaches['items'] as $ch ) : ?>
								<tr>
									<td><strong><?php echo esc_html( $ch['full_name'] ); ?></strong></td>
									<td><?php echo esc_html( $ch['specialty'] ); ?></td>
									<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $ch['workload']['classes_count'] . ' / ' . $ch['workload']['active_athletes_count'] ) ); ?></td>
									<td>
										<?php if ( $ch['user_id'] > 0 ) : ?>
											<?php echo AdminLayout::status_badge( 'active', sprintf( __( 'متصل (#%s)', 'notan-academy' ), Notan_Academy_Jalali::to_persian_digits( (int) $ch['user_id'] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<?php else : ?>
											<?php echo AdminLayout::status_badge( 'draft', __( 'بدون حساب کاربری', 'notan-academy' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>

		<?php if ( $this->permissions->current_user_has_cap( 'notan_manage_roles' ) || current_user_can( 'manage_options' ) ) : ?>
			<div class="notan-card">
				<h2><?php esc_html_e( 'تخصیص نقش‌های ۷گانه آکادمی (بدون حذف نقش‌های فعلی کاربر)', 'notan-academy' ); ?></h2>
				<form method="post" class="notan-inline-form">
					<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
					<input type="hidden" name="notan_admin_op" value="assign_user_role" />
					<select name="target_user_id">
						<?php foreach ( $users as $u ) : ?>
							<option value="<?php echo esc_attr( (string) $u->ID ); ?>"><?php echo esc_html( $u->display_name . ' (' . $u->user_email . ')' ); ?></option>
						<?php endforeach; ?>
					</select>
					<select name="role_slug">
						<?php foreach ( RoleManager::get_role_definitions() as $slug => $def ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $def['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'افزودن نقش', 'notan-academy' ); ?></button>
				</form>
			</div>
		<?php endif; ?>
		<?php
		AdminLayout::end();
	}
}
