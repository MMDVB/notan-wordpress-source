<?php
/**
 * Notan Academy — Admin Views: 13-Report Center & Validated Settings
 *
 * @package NotanAcademy\Admin
 * @since   2.0.0
 */

namespace NotanAcademy\Admin;

use NotanAcademy\Core\Container;
use NotanAcademy\Services\ReportService;
use Notan_Academy_Jalali;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ReportsSettingsAdminPage {

	private $container;
	private $permissions;

	public function __construct( Container $container ) {
		$this->container   = $container;
		$this->permissions = $container->get( 'permissions' );
	}

	/**
	 * Render unified 13-report explorer with live table, print, and formula-safe CSV download.
	 */
	public function render_reports() {
		$rep_svc    = $this->container->get( 'report_service' );
		$catalog    = ReportService::get_report_catalog();
		$active_key = isset( $_GET['report'] ) ? sanitize_key( (string) wp_unslash( $_GET['report'] ) ) : 'athletes_overview';
		if ( ! isset( $catalog[ $active_key ] ) ) {
			$active_key = 'athletes_overview';
		}

		$filters = array(
			'from_date' => isset( $_GET['from_date'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['from_date'] ) ) : '',
			'to_date'   => isset( $_GET['to_date'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['to_date'] ) ) : '',
		);
		$result = $rep_svc->generate( $active_key, $filters );

		AdminLayout::begin(
			array(
				'active_slug'   => 'notan-academy-reports',
				'page_title'    => __( 'مرکز گزارش‌های تخصصی آکادمی', 'notan-academy' ),
				'page_subtitle' => __( 'تحلیل لحظه‌ای ورزشکاران، کلاس‌ها، اشتراک‌ها، درآمد و عملکرد با خروجی CSV و چاپ', 'notan-academy' ),
				'breadcrumb'    => __( 'مرکز گزارش‌ها', 'notan-academy' ),
			)
		);
		?>
		<div class="notan-report-tabs">
			<?php foreach ( $catalog as $rkey => $rmeta ) : ?>
				<?php if ( $this->permissions->current_user_has_cap( $rmeta['cap'] ) || current_user_can( 'manage_options' ) ) : ?>
					<a class="notan-tab-link <?php echo $active_key === $rkey ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => 'notan-academy-reports', 'report' => $rkey ), admin_url( 'admin.php' ) ) ); ?>">
						<?php echo esc_html( $rmeta['title'] ); ?>
					</a>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>

		<div class="notan-card">
			<div class="notan-toolbar">
				<form method="get" class="notan-inline-form">
					<input type="hidden" name="page" value="notan-academy-reports" />
					<input type="hidden" name="report" value="<?php echo esc_attr( $active_key ); ?>" />
					<label><?php esc_html_e( 'از تاریخ:', 'notan-academy' ); ?>
						<input type="date" name="from_date" value="<?php echo esc_attr( $filters['from_date'] ); ?>" />
					</label>
					<label><?php esc_html_e( 'تا تاریخ:', 'notan-academy' ); ?>
						<input type="date" name="to_date" value="<?php echo esc_attr( $filters['to_date'] ); ?>" />
					</label>
					<button type="submit" class="notan-btn notan-btn--ghost"><?php esc_html_e( 'فیلتر تاریخ', 'notan-academy' ); ?></button>
				</form>
				<div class="notan-inline-form">
					<form method="post" data-notan-no-loading="1">
						<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
						<input type="hidden" name="notan_admin_op" value="export_report_csv" />
						<input type="hidden" name="report_key" value="<?php echo esc_attr( $active_key ); ?>" />
						<input type="hidden" name="from_date" value="<?php echo esc_attr( $filters['from_date'] ); ?>" />
						<input type="hidden" name="to_date" value="<?php echo esc_attr( $filters['to_date'] ); ?>" />
						<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'خروجی CSV استاندارد', 'notan-academy' ); ?></button>
					</form>
					<button type="button" class="notan-btn notan-btn--ghost" onclick="window.print()"><?php esc_html_e( 'چاپ گزارش', 'notan-academy' ); ?></button>
				</div>
			</div>

			<?php if ( is_wp_error( $result ) ) : ?>
				<?php AdminLayout::render_notices( '', $result->get_error_message() ); ?>
			<?php else : ?>
				<?php
				$cols = $result['columns'] ?? array();
				$rows = $result['rows'] ?? array();
				?>
				<?php if ( empty( $rows ) ) : ?>
					<?php
					AdminLayout::render_empty_state(
						__( 'هیچ داده‌ای برای فیلتر انتخاب‌شده یافت نشد', 'notan-academy' ),
						__( 'بازه تاریخی را گسترش دهید یا گزارش دیگری را از تب‌های بالا انتخاب کنید.', 'notan-academy' )
					);
					?>
				<?php else : ?>
					<div class="notan-table-wrap">
						<table class="widefat striped">
							<thead>
								<tr>
									<?php foreach ( $cols as $clabel ) : ?>
										<th><?php echo esc_html( (string) $clabel ); ?></th>
									<?php endforeach; ?>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $rows as $row ) : ?>
									<tr>
										<?php foreach ( array_keys( $cols ) as $ckey ) : ?>
											<td><?php echo esc_html( isset( $row[ $ckey ] ) ? (string) $row[ $ckey ] : '—' ); ?></td>
										<?php endforeach; ?>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
		AdminLayout::end();
	}

	/**
	 * Render validated Academy Settings + Notification Retry Queue trigger.
	 */
	public function render_settings( $notice = '', $error = '' ) {
		if ( ! $this->permissions->can_manage_academy( null ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'notan-academy' ), '', array( 'response' => 403 ) );
		}

		$settings_svc = $this->container->get( 'settings_service' );
		$cfg          = $settings_svc->get_all();

		AdminLayout::begin(
			array(
				'active_slug'   => 'notan-academy-settings',
				'page_title'    => __( 'تنظیمات جامع آکادمی نوتان', 'notan-academy' ),
				'page_subtitle' => __( 'پیکربندی هویت برند، قوانین کلاس و اشتراک، یادآور هفتگی و کانال‌های اطلاع‌رسانی', 'notan-academy' ),
				'breadcrumb'    => __( 'تنظیمات آکادمی', 'notan-academy' ),
				'notice'        => $notice,
				'error'         => $error,
			)
		);
		?>
		<form method="post" class="notan-card">
			<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
			<input type="hidden" name="notan_admin_op" value="save_academy_settings" />

			<div class="notan-card-head">
				<h2><?php esc_html_e( 'پیکربندی عمومی و برندینگ آکادمی', 'notan-academy' ); ?></h2>
				<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'اعتبارسنجی و ذخیره تنظیمات', 'notan-academy' ); ?></button>
			</div>

			<div class="notan-form-grid">
				<label><?php esc_html_e( 'نام رسمی آکادمی', 'notan-academy' ); ?>
					<input type="text" name="academy_name" value="<?php echo esc_attr( (string) $cfg['academy_name'] ); ?>" required />
				</label>
				<label><?php esc_html_e( 'شعار / زیرعنوان', 'notan-academy' ); ?>
					<input type="text" name="academy_tagline" value="<?php echo esc_attr( (string) $cfg['academy_tagline'] ); ?>" />
				</label>
				<label><?php esc_html_e( 'ایمیل پشتیبانی', 'notan-academy' ); ?>
					<input type="email" name="support_email" class="notan-ltr" value="<?php echo esc_attr( (string) $cfg['support_email'] ); ?>" />
				</label>
				<label><?php esc_html_e( 'تلفن پشتیبانی', 'notan-academy' ); ?>
					<input type="text" name="support_phone" class="notan-ltr" value="<?php echo esc_attr( (string) $cfg['support_phone'] ); ?>" />
				</label>
				<label><?php esc_html_e( 'رنگ اصلی برند (#RRGGBB)', 'notan-academy' ); ?>
					<input type="text" name="brand_primary_color" class="notan-ltr" value="<?php echo esc_attr( (string) $cfg['brand_primary_color'] ); ?>" />
				</label>
				<label><?php esc_html_e( 'رنگ تاکیدی (#RRGGBB)', 'notan-academy' ); ?>
					<input type="text" name="brand_accent_color" class="notan-ltr" value="<?php echo esc_attr( (string) $cfg['brand_accent_color'] ); ?>" />
				</label>
				<label><?php esc_html_e( 'پیشوند کد عضویت', 'notan-academy' ); ?>
					<input type="text" name="member_code_prefix" class="notan-ltr" value="<?php echo esc_attr( (string) $cfg['member_code_prefix'] ); ?>" />
				</label>
				<label><?php esc_html_e( 'ظرفیت پیش‌فرض کلاس‌ها', 'notan-academy' ); ?>
					<input type="number" name="default_class_capacity" value="<?php echo esc_attr( (string) $cfg['default_class_capacity'] ); ?>" min="1" max="1000" />
				</label>
				<label><?php esc_html_e( 'روزهای تنفس اشتراک', 'notan-academy' ); ?>
					<input type="number" name="subscription_grace_days" value="<?php echo esc_attr( (string) $cfg['subscription_grace_days'] ); ?>" min="0" max="90" />
				</label>
				<label><?php esc_html_e( 'شناسه محصول اشتراک ووکامرس', 'notan-academy' ); ?>
					<input type="number" name="wc_membership_product_id" value="<?php echo esc_attr( (string) $cfg['wc_membership_product_id'] ); ?>" min="0" />
				</label>
				<label><?php esc_html_e( 'نگهداری لاگ ممیزی (روز)', 'notan-academy' ); ?>
					<input type="number" name="audit_retention_days" value="<?php echo esc_attr( (string) $cfg['audit_retention_days'] ); ?>" min="30" max="3650" />
				</label>
				<label><?php esc_html_e( 'روز یادآور هفتگی گزارش‌ها (پیامک و اعلان)', 'notan-academy' ); ?>
					<select name="reminder_day_of_week">
						<option value="5" <?php selected( (int) ( $cfg['reminder_day_of_week'] ?? 5 ), 5 ); ?>><?php esc_html_e( 'جمعه (پیش‌فرض آکادمی)', 'notan-academy' ); ?></option>
						<option value="4" <?php selected( (int) ( $cfg['reminder_day_of_week'] ?? 5 ), 4 ); ?>><?php esc_html_e( 'پنج‌شنبه', 'notan-academy' ); ?></option>
						<option value="6" <?php selected( (int) ( $cfg['reminder_day_of_week'] ?? 5 ), 6 ); ?>><?php esc_html_e( 'شنبه', 'notan-academy' ); ?></option>
						<option value="0" <?php selected( (int) ( $cfg['reminder_day_of_week'] ?? 5 ), 0 ); ?>><?php esc_html_e( 'یکشنبه', 'notan-academy' ); ?></option>
						<option value="1" <?php selected( (int) ( $cfg['reminder_day_of_week'] ?? 5 ), 1 ); ?>><?php esc_html_e( 'دوشنبه', 'notan-academy' ); ?></option>
						<option value="2" <?php selected( (int) ( $cfg['reminder_day_of_week'] ?? 5 ), 2 ); ?>><?php esc_html_e( 'سه‌شنبه', 'notan-academy' ); ?></option>
						<option value="3" <?php selected( (int) ( $cfg['reminder_day_of_week'] ?? 5 ), 3 ); ?>><?php esc_html_e( 'چهارشنبه', 'notan-academy' ); ?></option>
					</select>
				</label>

				<div class="notan-col-span-2 notan-checks-row">
					<label><input type="checkbox" name="registration_enabled" value="1" <?php checked( ! empty( $cfg['registration_enabled'] ) ); ?> /> <?php esc_html_e( 'ثبت‌نام عمومی فعال', 'notan-academy' ); ?></label>
					<label><input type="checkbox" name="enable_waitlist_autopromote" value="1" <?php checked( ! empty( $cfg['enable_waitlist_autopromote'] ) ); ?> /> <?php esc_html_e( 'ارتقای خودکار لیست انتظار', 'notan-academy' ); ?></label>
					<label><input type="checkbox" name="notify_inapp_enabled" value="1" <?php checked( ! empty( $cfg['notify_inapp_enabled'] ) ); ?> /> <?php esc_html_e( 'اعلان درون‌پنلی', 'notan-academy' ); ?></label>
					<label><input type="checkbox" name="notify_email_enabled" value="1" <?php checked( ! empty( $cfg['notify_email_enabled'] ) ); ?> /> <?php esc_html_e( 'ایمیل HTML فارسی', 'notan-academy' ); ?></label>
					<label><input type="checkbox" name="notify_sms_enabled" value="1" <?php checked( ! empty( $cfg['notify_sms_enabled'] ) ); ?> /> <?php esc_html_e( 'اعلان پیامکی', 'notan-academy' ); ?></label>
					<label><input type="checkbox" name="wc_sync_enabled" value="1" <?php checked( ! empty( $cfg['wc_sync_enabled'] ) ); ?> /> <?php esc_html_e( 'همگام‌سازی سفارش ووکامرس (HPOS)', 'notan-academy' ); ?></label>
				</div>

				<div class="notan-col-span-2">
					<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'اعتبارسنجی و ذخیره تنظیمات', 'notan-academy' ); ?></button>
				</div>
			</div>
		</form>

		<div class="notan-card">
			<div class="notan-card-head">
				<h2><?php esc_html_e( 'صف ارسال مجدد اعلان‌ها', 'notan-academy' ); ?></h2>
			</div>
			<p class="notan-admin-sub"><?php esc_html_e( 'ایمیل‌ها و اعلان‌های ناموفق در صف تلاش مجدد نگهداری می‌شوند و هر ساعت پردازش می‌شوند.', 'notan-academy' ); ?></p>
			<form method="post">
				<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
				<input type="hidden" name="notan_admin_op" value="run_notification_queue_now" />
				<button type="submit" class="notan-btn notan-btn--ghost"><?php esc_html_e( 'پردازش دستی صف اعلان‌ها', 'notan-academy' ); ?></button>
			</form>
		</div>
		<?php
		AdminLayout::end();
	}
}
