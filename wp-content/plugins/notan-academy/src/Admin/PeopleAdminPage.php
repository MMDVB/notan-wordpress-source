<?php
/**
 * Notan Academy — Admin Views: Dashboard KPIs, Athletes, Coaches, Sports & Roles
 *
 * @package NotanAcademy\Admin
 * @since   2.0.0
 */

namespace NotanAcademy\Admin;

use NotanAcademy\Core\Container;
use NotanAcademy\Security\PermissionService;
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
	 * Render live SQL Analytics KPI Dashboard.
	 */
	public function render_dashboard() {
		if ( ! $this->permissions->can_manage_academy( null ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'notan-academy' ), '', array( 'response' => 403 ) );
		}

		$analytics = $this->container->get( 'analytics_service' );
		$kpis      = $analytics->get_academy_overview_kpis();
		$series    = $analytics->get_monthly_revenue_series();
		$max_rev   = 1;
		foreach ( $series as $pt ) {
			if ( (int) $pt['amount'] > $max_rev ) {
				$max_rev = (int) $pt['amount'];
			}
		}
		?>
		<div class="wrap notan-admin-wrap" dir="rtl">
			<h1 class="notan-admin-title"><?php esc_html_e( 'داشبورد مدیریتی آکادمی نوتان', 'notan-academy' ); ?></h1>
			<p class="notan-admin-sub"><?php esc_html_e( 'آمار لحظه‌ای مبتنی بر رکوردهای واقعی دیتابیس آکادمی', 'notan-academy' ); ?></p>

			<div class="notan-kpi-grid">
				<div class="notan-kpi-card">
					<span class="notan-kpi-label"><?php esc_html_e( 'ورزشکاران فعال', 'notan-academy' ); ?></span>
					<strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $kpis['athletes_active'] ) ); ?></strong>
				</div>
				<div class="notan-kpi-card">
					<span class="notan-kpi-label"><?php esc_html_e( 'مربیان فعال', 'notan-academy' ); ?></span>
					<strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $kpis['coaches_active'] ) ); ?></strong>
				</div>
				<div class="notan-kpi-card">
					<span class="notan-kpi-label"><?php esc_html_e( 'کلاس‌های باز', 'notan-academy' ); ?></span>
					<strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $kpis['classes_open'] ) ); ?></strong>
				</div>
				<div class="notan-kpi-card">
					<span class="notan-kpi-label"><?php esc_html_e( 'اشتراک‌های فعال', 'notan-academy' ); ?></span>
					<strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $kpis['subscriptions_active'] ) ); ?></strong>
				</div>
				<div class="notan-kpi-card">
					<span class="notan-kpi-label"><?php esc_html_e( 'برنامه‌های تمرینی جاری', 'notan-academy' ); ?></span>
					<strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $kpis['programs_active'] ) ); ?></strong>
				</div>
				<div class="notan-kpi-card">
					<span class="notan-kpi-label"><?php esc_html_e( 'گزارش‌های در انتظار بررسی', 'notan-academy' ); ?></span>
					<strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $kpis['reports_pending'] ) ); ?></strong>
				</div>
				<div class="notan-kpi-card">
					<span class="notan-kpi-label"><?php esc_html_e( 'جلسات حضور ثبت‌شده', 'notan-academy' ); ?></span>
					<strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $kpis['attendance_sessions'] ) ); ?></strong>
				</div>
				<?php if ( $this->permissions->can_view_financial_reports( null ) ) : ?>
					<div class="notan-kpi-card notan-kpi-accent">
						<span class="notan-kpi-label"><?php esc_html_e( 'درآمد خالص کل (تومان)', 'notan-academy' ); ?></span>
						<strong class="notan-kpi-value"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( number_format( (int) $kpis['net_revenue_toman'] ) ) ); ?></strong>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( $this->permissions->can_view_financial_reports( null ) ) : ?>
				<div class="notan-card">
					<h2><?php esc_html_e( 'روند درآمد خالص ۶ ماه اخیر (بر اساس دفتر کل پرداخت‌ها)', 'notan-academy' ); ?></h2>
					<div class="notan-chart-bars">
						<?php foreach ( $series as $point ) : ?>
							<?php $pct = (int) round( ( (int) $point['amount'] / $max_rev ) * 100 ); ?>
							<div class="notan-bar-col">
								<div class="notan-bar-val"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( number_format( (int) $point['amount'] ) ) ); ?></div>
								<div class="notan-bar-track"><div class="notan-bar-fill" style="height:<?php echo esc_attr( (string) max( 4, $pct ) ); ?>%"></div></div>
								<div class="notan-bar-lbl"><?php echo esc_html( $point['month'] ); ?></div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>

			<div class="notan-card">
				<h2><?php esc_html_e( 'ماتریس کنترل دسترسی ۷ نقش آکادمی (RBAC)', 'notan-academy' ); ?></h2>
				<div style="overflow-x:auto;">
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
		</div>
		<?php
	}

	/**
	 * Render Athletes CRUD + Detail + Roles + CSV Export page.
	 */
	public function render_athletes( $notice = '', $error = '' ) {
		if ( ! $this->permissions->current_user_has_cap( 'notan_manage_all_athletes' ) && ! $this->permissions->can_manage_academy( null ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'notan-academy' ), '', array( 'response' => 403 ) );
		}

		$athlete_svc = $this->container->get( 'athlete_service' );
		$sport_svc   = $this->container->get( 'sport_service' );
		$coach_svc   = $this->container->get( 'coach_service' );

		$search   = isset( $_GET['s'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['s'] ) ) : '';
		$edit_uid = isset( $_GET['athlete_uid'] ) ? absint( $_GET['athlete_uid'] ) : 0;

		$list    = $athlete_svc->list_athletes( array( 'search' => $search, 'per_page' => 50 ) );
		$sports  = $sport_svc->list_sports();
		$coaches = $coach_svc->get_public_directory( array( 'per_page' => 100 ) );
		$detail  = $edit_uid > 0 ? $athlete_svc->get_athlete_profile( $edit_uid ) : null;
		if ( is_array( $detail ) && empty( $detail->errors ) ) {
			$athlete_svc->record_health_view_audit( $edit_uid );
		}
		?>
		<div class="wrap notan-admin-wrap" dir="rtl">
			<h1 class="notan-admin-title"><?php esc_html_e( 'مدیریت ورزشکاران', 'notan-academy' ); ?></h1>
			<?php $this->render_notices( $notice, $error ); ?>

			<div class="notan-toolbar">
				<form method="get" class="notan-inline-form">
					<input type="hidden" name="page" value="notan-academy-athletes" />
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'جستجو بر اساس نام، موبایل، کد عضویت...', 'notan-academy' ); ?>" />
					<button type="submit" class="button"><?php esc_html_e( 'جستجو', 'notan-academy' ); ?></button>
				</form>
				<form method="post">
					<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
					<input type="hidden" name="notan_admin_op" value="export_athletes_csv" />
					<button type="submit" class="button"><?php esc_html_e( 'خروجی CSV ورزشکاران', 'notan-academy' ); ?></button>
				</form>
			</div>

			<?php if ( is_array( $detail ) && empty( $detail->errors ) ) : ?>
				<?php $hp = is_array( $detail['health_profile'] ?? null ) ? $detail['health_profile'] : array(); ?>
				<div class="notan-card">
					<h2><?php echo esc_html( sprintf( __( 'ویرایش پرونده ورزشکار: %s', 'notan-academy' ), (string) $detail['display_name'] ) ); ?></h2>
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
								<?php foreach ( $coaches['items'] as $ch ) : ?>
									<?php if ( (int) $ch['user_id'] > 0 ) : ?>
										<option value="<?php echo esc_attr( (string) $ch['user_id'] ); ?>" <?php selected( (int) $detail['coach_user_id'], (int) $ch['user_id'] ); ?>><?php echo esc_html( $ch['full_name'] ); ?></option>
									<?php endif; ?>
								<?php endforeach; ?>
							</select>
						</label>
						<label><?php esc_html_e( 'وضعیت', 'notan-academy' ); ?>
							<select name="status">
								<option value="active" <?php selected( (string) $detail['status'], 'active' ); ?>>فعال</option>
								<option value="inactive" <?php selected( (string) $detail['status'], 'inactive' ); ?>>غیرفعال</option>
								<option value="suspended" <?php selected( (string) $detail['status'], 'suspended' ); ?>>معلق</option>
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
						<div class="notan-col-span-2">
							<button type="submit" class="button button-primary"><?php esc_html_e( 'ذخیره تغییرات پرونده', 'notan-academy' ); ?></button>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=notan-academy-athletes' ) ); ?>" class="button"><?php esc_html_e( 'بازگشت', 'notan-academy' ); ?></a>
						</div>
					</form>
				</div>
			<?php endif; ?>

			<div class="notan-card">
				<h2><?php esc_html_e( 'افزودن ورزشکار جدید', 'notan-academy' ); ?></h2>
				<form method="post" class="notan-form-grid">
					<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
					<input type="hidden" name="notan_admin_op" value="create_athlete_admin" />
					<label><?php esc_html_e( 'نام', 'notan-academy' ); ?><input type="text" name="first_name" required /></label>
					<label><?php esc_html_e( 'نام خانوادگی', 'notan-academy' ); ?><input type="text" name="last_name" required /></label>
					<label><?php esc_html_e( 'ایمیل', 'notan-academy' ); ?><input type="email" name="email" required /></label>
					<label><?php esc_html_e( 'موبایل (09xxxxxxxxx)', 'notan-academy' ); ?><input type="text" name="mobile" /></label>
					<label><?php esc_html_e( 'رمز عبور موقت', 'notan-academy' ); ?><input type="password" name="password" placeholder="حداقل ۸ کاراکتر + عدد" /></label>
					<label><?php esc_html_e( 'رشته اصلی', 'notan-academy' ); ?>
						<select name="primary_sport_id">
							<option value="0">—</option>
							<?php foreach ( $sports as $sp ) : ?>
								<option value="<?php echo esc_attr( (string) $sp['id'] ); ?>"><?php echo esc_html( $sp['name'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<div class="notan-col-span-2">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'ثبت ورزشکار جدید', 'notan-academy' ); ?></button>
					</div>
				</form>
			</div>

			<div class="notan-card">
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
						<?php if ( empty( $list['items'] ) ) : ?>
							<tr><td colspan="6"><?php esc_html_e( 'هنوز ورزشکاری ثبت نشده است.', 'notan-academy' ); ?></td></tr>
						<?php else : ?>
							<?php foreach ( $list['items'] as $ath ) : ?>
								<tr>
									<td><code><?php echo esc_html( (string) $ath['member_code'] ); ?></code></td>
									<td><strong><?php echo esc_html( (string) $ath['display_name'] ); ?></strong></td>
									<td><?php echo esc_html( (string) $ath['mobile'] ); ?></td>
									<td>
										<?php
										$lvl_map = array(
											'beginner'     => __( 'مبتدی', 'notan-academy' ),
											'intermediate' => __( 'متوسط', 'notan-academy' ),
											'advanced'     => __( 'پیشرفته', 'notan-academy' ),
											'pro'          => __( 'حرفه‌ای', 'notan-academy' ),
										);
										$lvl = (string) ( $ath['athletic_level'] ?? '' );
										echo esc_html( '' !== $lvl ? ( $lvl_map[ $lvl ] ?? $lvl ) : '—' );
										?>
									</td>
									<td><?php echo esc_html( Notan_Academy_Jalali::status_label( (string) $ath['status'] ) ); ?></td>
									<td>
										<a class="button button-small" href="<?php echo esc_url( add_query_arg( array( 'page' => 'notan-academy-athletes', 'athlete_uid' => (int) $ath['user_id'] ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'پرونده و ویرایش', 'notan-academy' ); ?></a>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>
		</div>
		<?php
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
		?>
		<div class="wrap notan-admin-wrap" dir="rtl">
			<h1 class="notan-admin-title"><?php esc_html_e( 'رشته‌های ورزشی، پروفایل مربیان و نقش‌ها', 'notan-academy' ); ?></h1>
			<?php $this->render_notices( $notice, $error ); ?>

			<div class="notan-card">
				<h2><?php esc_html_e( 'مدیریت رشته‌های ورزشی (پویا و قابل توسعه)', 'notan-academy' ); ?></h2>
				<form method="post" class="notan-inline-form">
					<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
					<input type="hidden" name="notan_admin_op" value="create_sport" />
					<input type="text" name="name" placeholder="<?php esc_attr_e( 'نام رشته (مثلاً بدنسازی، دوومیدانی)', 'notan-academy' ); ?>" required />
					<input type="text" name="discipline_code" placeholder="<?php esc_attr_e( 'کد انگلیسی (مثلاً strength)', 'notan-academy' ); ?>" />
					<input type="text" name="description" placeholder="<?php esc_attr_e( 'توضیحات کوتاه', 'notan-academy' ); ?>" />
					<button type="submit" class="button button-primary"><?php esc_html_e( 'افزودن رشته', 'notan-academy' ); ?></button>
				</form>
				<table class="widefat striped" style="margin-top:14px;">
					<thead><tr><th><?php esc_html_e( 'نام', 'notan-academy' ); ?></th><th><?php esc_html_e( 'کد', 'notan-academy' ); ?></th><th><?php esc_html_e( 'کلاس‌ها / برنامه‌ها', 'notan-academy' ); ?></th><th><?php esc_html_e( 'وضعیت', 'notan-academy' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $sports as $sp ) : ?>
							<tr>
								<td><strong><?php echo esc_html( $sp['name'] ); ?></strong></td>
								<td><code><?php echo esc_html( $sp['discipline_code'] ); ?></code></td>
								<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $sp['classes_count'] . ' / ' . $sp['plans_count'] ) ); ?></td>
								<td><?php echo esc_html( Notan_Academy_Jalali::status_label( (string) $sp['status'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<div class="notan-card">
				<h2><?php esc_html_e( 'ثبت و ویرایش پروفایل مربیان', 'notan-academy' ); ?></h2>
				<form method="post" class="notan-form-grid">
					<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
					<input type="hidden" name="notan_admin_op" value="create_coach_profile" />
					<label><?php esc_html_e( 'نام کامل مربی', 'notan-academy' ); ?><input type="text" name="full_name" required /></label>
					<label><?php esc_html_e( 'تخصص اصلی', 'notan-academy' ); ?><input type="text" name="specialty" required /></label>
					<label><?php esc_html_e( 'سابقه و مدارک', 'notan-academy' ); ?><input type="text" name="credential" /></label>
					<label><?php esc_html_e( 'موبایل', 'notan-academy' ); ?><input type="text" name="mobile" /></label>
					<label class="notan-col-span-2"><?php esc_html_e( 'معرفی و بیوگرافی', 'notan-academy' ); ?><textarea name="bio" rows="2"></textarea></label>

					<div class="notan-col-span-2" style="border-top:1px solid #ddd;padding-top:14px;">
						<h3><?php esc_html_e( 'حساب کاربری مربی', 'notan-academy' ); ?></h3>
						<p><?php esc_html_e( 'مشخص کنید مربی با چه روشی وارد سامانه شود. در صورت انتخاب «بدون حساب»، بعداً هم می‌توانید حسابی به او متصل کنید.', 'notan-academy' ); ?></p>
						<label><input type="radio" name="account_mode" value="none" checked /> <?php esc_html_e( 'فعلاً بدون حساب کاربری', 'notan-academy' ); ?></label>
						<label><input type="radio" name="account_mode" value="existing" /> <?php esc_html_e( 'اتصال به حساب موجود وردپرس', 'notan-academy' ); ?></label>
						<?php if ( ! empty( $linkable_users ) ) : ?>
							<label><?php esc_html_e( 'انتخاب حساب موجود (فقط حساب‌های متصل‌نشده)', 'notan-academy' ); ?>
								<select name="existing_user_id">
									<option value=""><?php esc_html_e( '— انتخاب کاربر —', 'notan-academy' ); ?></option>
									<?php foreach ( $linkable_users as $candidate ) : ?>
										<option value="<?php echo esc_attr( (string) $candidate['id'] ); ?>"><?php echo esc_html( $candidate['display_name'] . ' — ' . $candidate['user_email'] . ' (' . $candidate['user_login'] . ')' ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
						<?php else : ?>
							<p><?php esc_html_e( 'در حال حاضر حساب کاربری آزاد برای اتصال وجود ندارد.', 'notan-academy' ); ?></p>
						<?php endif; ?>

						<?php if ( current_user_can( 'create_users' ) && current_user_can( 'notan_manage_academy' ) ) : ?>
							<label><input type="radio" name="account_mode" value="new" /> <?php esc_html_e( 'ساخت حساب کاربری جدید برای مربی', 'notan-academy' ); ?></label>
							<label><?php esc_html_e( 'نام کاربری جدید', 'notan-academy' ); ?><input type="text" name="new_user_login" autocomplete="off" /></label>
							<label><?php esc_html_e( 'ایمیل حساب جدید', 'notan-academy' ); ?><input type="email" name="new_user_email" /></label>
							<label><?php esc_html_e( 'نام نمایشی حساب', 'notan-academy' ); ?><input type="text" name="new_user_display_name" /></label>
							<label><input type="checkbox" name="notify_new_user" value="1" /> <?php esc_html_e( 'ارسال ایمیل اطلاع‌رسانی ساخت حساب به مربی', 'notan-academy' ); ?></label>
							<label><input type="checkbox" name="confirm_create_user" value="1" /> <?php esc_html_e( 'ساخت حساب جدید و اختصاص نقش مربی را تأیید می‌کنم.', 'notan-academy' ); ?></label>
						<?php else : ?>
							<p><?php esc_html_e( 'برای ساخت حساب جدید، دسترسی create_users لازم است. می‌توانید حساب موجود را متصل کنید.', 'notan-academy' ); ?></p>
						<?php endif; ?>
					</div>
					<div class="notan-col-span-2"><button type="submit" class="button button-primary"><?php esc_html_e( 'ثبت مربی', 'notan-academy' ); ?></button></div>
				</form>
				<table class="widefat striped" style="margin-top:14px;">
					<thead><tr><th><?php esc_html_e( 'مربی', 'notan-academy' ); ?></th><th><?php esc_html_e( 'تخصص', 'notan-academy' ); ?></th><th><?php esc_html_e( 'کلاس‌ها / شاگردان فعال', 'notan-academy' ); ?></th><th><?php esc_html_e( 'وضعیت اتصال WP', 'notan-academy' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $coaches['items'] as $ch ) : ?>
							<tr>
								<td><strong><?php echo esc_html( $ch['full_name'] ); ?></strong></td>
								<td><?php echo esc_html( $ch['specialty'] ); ?></td>
								<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $ch['workload']['classes_count'] . ' / ' . $ch['workload']['active_athletes_count'] ) ); ?></td>
								<td><?php echo $ch['user_id'] > 0 ? esc_html( 'متصل (#' . $ch['user_id'] . ')' ) : esc_html__( 'بدون حساب کاربری', 'notan-academy' ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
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
						<button type="submit" class="button button-primary"><?php esc_html_e( 'افزودن نقش', 'notan-academy' ); ?></button>
					</form>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_notices( $notice, $error ) {
		if ( '' !== $error ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $error ) . '</p></div>';
		}
		if ( '' !== $notice ) {
			echo '<div class="notice notice-success"><p>' . esc_html( $notice ) . '</p></div>';
		}
	}
}
