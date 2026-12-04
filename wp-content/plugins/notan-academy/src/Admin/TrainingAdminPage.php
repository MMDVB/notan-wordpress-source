<?php
/**
 * Notan Academy — Admin Views: Classes, Enrollments, Attendance Desk & Training Programs
 *
 * @package NotanAcademy\Admin
 * @since   2.0.0
 */

namespace NotanAcademy\Admin;

use NotanAcademy\Core\Container;
use Notan_Academy_Jalali;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TrainingAdminPage {

	private $container;
	private $permissions;

	public function __construct( Container $container ) {
		$this->container   = $container;
		$this->permissions = $container->get( 'permissions' );
	}

	/**
	 * Render Classes CRUD + Enrollments + Staff/Coach Attendance Desk.
	 */
	public function render_classes_and_attendance( $notice = '', $error = '' ) {
		if ( ! $this->permissions->can_manage_academy( null ) && ! $this->permissions->current_user_has_cap( 'notan_manage_class_attendance' ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'notan-academy' ), '', array( 'response' => 403 ) );
		}

		$class_svc = $this->container->get( 'class_service' );
		$sport_svc = $this->container->get( 'sport_service' );
		$coach_svc = $this->container->get( 'coach_service' );
		$att_repo  = $this->container->get( 'attendance_repo' );
		$ath_svc   = $this->container->get( 'athlete_service' );

		$classes   = $class_svc->list_classes( array( 'per_page' => 50 ) );
		$sports    = $sport_svc->list_sports();
		$coaches   = $coach_svc->get_public_directory( array( 'per_page' => 100 ) );
		$athletes  = $ath_svc->list_athletes( array( 'per_page' => 100 ) );
		$records   = $att_repo->list_records( array( 'limit' => 30 ) );
		?>
		<div class="wrap notan-admin-wrap" dir="rtl">
			<h1 class="notan-admin-title"><?php esc_html_e( 'مدیریت کلاس‌ها، ثبت‌نام و میز حضوروغیاب', 'notan-academy' ); ?></h1>
			<?php if ( '' !== $error ) : ?><div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div><?php endif; ?>
			<?php if ( '' !== $notice ) : ?><div class="notice notice-success"><p><?php echo esc_html( $notice ); ?></p></div><?php endif; ?>

			<?php if ( $this->permissions->can_manage_academy( null ) || $this->permissions->current_user_has_cap( 'notan_manage_classes' ) ) : ?>
				<div class="notan-card">
					<h2><?php esc_html_e( 'ایجاد کلاس جدید', 'notan-academy' ); ?></h2>
					<form method="post" class="notan-form-grid">
						<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
						<input type="hidden" name="notan_admin_op" value="create_class_admin" />
						<label><?php esc_html_e( 'عنوان کلاس', 'notan-academy' ); ?><input type="text" name="title" required /></label>
						<label><?php esc_html_e( 'رشته ورزشی', 'notan-academy' ); ?>
							<select name="sport_id">
								<?php foreach ( $sports as $sp ) : ?>
									<option value="<?php echo esc_attr( (string) $sp['id'] ); ?>"><?php echo esc_html( $sp['name'] ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<label><?php esc_html_e( 'مربی', 'notan-academy' ); ?>
							<select name="coach_user_id">
								<option value="0">—</option>
								<?php foreach ( $coaches['items'] as $ch ) : ?>
									<?php if ( (int) $ch['user_id'] > 0 ) : ?>
										<option value="<?php echo esc_attr( (string) $ch['user_id'] ); ?>"><?php echo esc_html( $ch['full_name'] ); ?></option>
									<?php endif; ?>
								<?php endforeach; ?>
							</select>
						</label>
						<label><?php esc_html_e( 'نوع برگزاری', 'notan-academy' ); ?>
							<select name="delivery_type">
								<option value="in-person">حضوری</option>
								<option value="online">آنلاین</option>
								<option value="hybrid">ترکیبی</option>
							</select>
						</label>
						<label><?php esc_html_e( 'ظرفیت کل (۰ = نامحدود)', 'notan-academy' ); ?><input type="number" name="capacity" value="20" min="0" /></label>
						<label><?php esc_html_e( 'تعداد جلسات', 'notan-academy' ); ?><input type="number" name="sessions_count" value="12" min="1" /></label>
						<label><?php esc_html_e( 'شهریه (تومان)', 'notan-academy' ); ?><input type="number" name="price_toman" value="0" min="0" /></label>
						<label><?php esc_html_e( 'زمان‌بندی جلسات (شرح متنی)', 'notan-academy' ); ?><input type="text" name="schedule_text" placeholder="مثلاً روزهای زوج ساعت ۱۸:۰۰" /></label>
						<label><?php esc_html_e( 'مکان / سالن برگزاری', 'notan-academy' ); ?><input type="text" name="location_text" placeholder="باشگاه مرکزی نوتان - سالن A" /></label>
						<label><?php esc_html_e( 'روزهای تمرین', 'notan-academy' ); ?><input type="text" name="training_days" placeholder="شنبه، دوشنبه، چهارشنبه" /></label>
						<label><?php esc_html_e( 'ساعت شروع', 'notan-academy' ); ?><input type="text" name="start_time" placeholder="18:00" /></label>
						<label><?php esc_html_e( 'ساعت پایان', 'notan-academy' ); ?><input type="text" name="end_time" placeholder="19:30" /></label>
						<label><?php esc_html_e( 'مهلت ثبت‌نام', 'notan-academy' ); ?><input type="date" name="registration_deadline" /></label>
						<div class="notan-col-span-2"><button type="submit" class="button button-primary"><?php esc_html_e( 'ایجاد کلاس', 'notan-academy' ); ?></button></div>
					</form>
				</div>

				<div class="notan-card">
					<h2><?php esc_html_e( 'فهرست کلاس‌ها و ثبت‌نام سریع ورزشکار', 'notan-academy' ); ?></h2>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'کلاس', 'notan-academy' ); ?></th><th><?php esc_html_e( 'رشته / مکان', 'notan-academy' ); ?></th><th><?php esc_html_e( 'نوع', 'notan-academy' ); ?></th><th><?php esc_html_e( 'ثبت‌نام / ظرفیت', 'notan-academy' ); ?></th><th><?php esc_html_e( 'ثبت‌نام ورزشکار', 'notan-academy' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $classes['items'] as $cls ) : ?>
								<tr>
									<td><strong><?php echo esc_html( $cls['title'] ); ?></strong><br><small><?php echo esc_html( $cls['schedule_text'] ); ?></small></td>
									<td><?php echo esc_html( $cls['sport_name'] ); ?><?php if ( ! empty( $cls['location_text'] ) ) : ?><br><small><?php echo esc_html( $cls['location_text'] ); ?></small><?php endif; ?></td>
									<td><?php echo esc_html( $cls['delivery_type'] ); ?></td>
									<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $cls['enrolled_count'] . ' / ' . ( $cls['capacity'] > 0 ? $cls['capacity'] : '∞' ) ) ); ?></td>
									<td>
										<form method="post" class="notan-inline-form">
											<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
											<input type="hidden" name="notan_admin_op" value="enroll_athlete_admin" />
											<input type="hidden" name="class_id" value="<?php echo esc_attr( (string) $cls['id'] ); ?>" />
											<select name="athlete_user_id">
												<?php if ( ! is_wp_error( $athletes ) && ! empty( $athletes['items'] ) ) : ?>
													<?php foreach ( $athletes['items'] as $ath ) : ?>
														<option value="<?php echo esc_attr( (string) $ath['user_id'] ); ?>"><?php echo esc_html( $ath['display_name'] ); ?></option>
													<?php endforeach; ?>
												<?php endif; ?>
											</select>
											<button type="submit" class="button button-small"><?php esc_html_e( 'ثبت‌نام', 'notan-academy' ); ?></button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>

			<div class="notan-card">
				<h2><?php esc_html_e( 'میز ثبت حضوروغیاب (اختصاصی کادر و مربیان — کسر اتمیک جلسه)', 'notan-academy' ); ?></h2>
				<form method="post" class="notan-inline-form">
					<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
					<input type="hidden" name="notan_admin_op" value="record_attendance_admin" />
					<select name="athlete_user_id" required>
						<option value=""><?php esc_html_e( 'انتخاب ورزشکار...', 'notan-academy' ); ?></option>
						<?php if ( ! is_wp_error( $athletes ) && ! empty( $athletes['items'] ) ) : ?>
							<?php foreach ( $athletes['items'] as $ath ) : ?>
								<option value="<?php echo esc_attr( (string) $ath['user_id'] ); ?>"><?php echo esc_html( $ath['display_name'] . ' (' . $ath['member_code'] . ')' ); ?></option>
							<?php endforeach; ?>
						<?php endif; ?>
					</select>
					<select name="class_id">
						<option value="0"><?php esc_html_e( 'کلاس عمومی / خصوصی', 'notan-academy' ); ?></option>
						<?php foreach ( $classes['items'] as $cls ) : ?>
							<option value="<?php echo esc_attr( (string) $cls['id'] ); ?>"><?php echo esc_html( $cls['title'] ); ?></option>
						<?php endforeach; ?>
					</select>
					<input type="date" name="session_date" value="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" required />
					<select name="status">
						<option value="present">حاضر (کسر جلسه)</option>
						<option value="late">تاخیر (کسر جلسه)</option>
						<option value="absent">غایب</option>
						<option value="excused">غیبت موجه</option>
					</select>
					<input type="text" name="notes" placeholder="<?php esc_attr_e( 'یادداشت اختیاری', 'notan-academy' ); ?>" />
					<button type="submit" class="button button-primary"><?php esc_html_e( 'ثبت حضور', 'notan-academy' ); ?></button>
				</form>

				<table class="widefat striped" style="margin-top:14px;">
					<thead><tr><th><?php esc_html_e( 'ورزشکار', 'notan-academy' ); ?></th><th><?php esc_html_e( 'کلاس', 'notan-academy' ); ?></th><th><?php esc_html_e( 'تاریخ', 'notan-academy' ); ?></th><th><?php esc_html_e( 'وضعیت', 'notan-academy' ); ?></th><th><?php esc_html_e( 'یادداشت', 'notan-academy' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $records as $rec ) : ?>
							<tr>
								<td><?php echo esc_html( (string) ( $rec->athlete_name ?? '#' . $rec->athlete_user_id ) ); ?></td>
								<td><?php echo esc_html( (string) ( $rec->class_title ?? '—' ) ); ?></td>
								<td><?php echo esc_html( Notan_Academy_Jalali::format_date( (string) $rec->session_date ) ); ?></td>
								<td><strong><?php echo esc_html( Notan_Academy_Jalali::status_label( (string) $rec->status ) ); ?></strong></td>
								<td><?php echo esc_html( (string) $rec->notes ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
		<?php
	}

	/**
	 * Render Training Programs Builder, Cloning, Assignment, Per-Athlete Customizer & Weekly Reports review.
	 */
	public function render_training_programs( $notice = '', $error = '' ) {
		if ( ! $this->permissions->can_manage_academy( null ) && ! $this->permissions->current_user_has_cap( 'notan_manage_training_plans' ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'notan-academy' ), '', array( 'response' => 403 ) );
		}

		$repo        = $this->container->get( 'training_repo' );
		$prog_svc    = $this->container->get( 'training_service' );
		$sport_svc   = $this->container->get( 'sport_service' );
		$ath_svc     = $this->container->get( 'athlete_service' );
		$ex_svc      = $this->container->get( 'exercise_library_service' );
		$workout_svc = $this->container->get( 'workout_customization_service' );

		$plans       = $repo->list_plans();
		$sports      = $sport_svc->list_sports();
		$athletes    = $ath_svc->list_athletes( array( 'per_page' => 100 ) );
		$reports     = $prog_svc->list_weekly_reports( array( 'limit' => 30 ) );
		$assignments = $repo->list_assignments( array() );
		$exercises   = $ex_svc->list_exercises( array( 'per_page' => 100 ) );

		$selected_aid = isset( $_GET['assignment_id'] ) ? absint( $_GET['assignment_id'] ) : ( ! empty( $assignments ) ? (int) $assignments[0]->id : 0 );
		$workout_list = array();
		if ( $selected_aid > 0 ) {
			$workout_svc->ensure_assignment_snapshot( $selected_aid );
			$res_items = $workout_svc->get_athlete_workout( $selected_aid, 'all' );
			if ( is_array( $res_items ) ) {
				$workout_list = $res_items;
			}
		}
		?>
		<div class="wrap notan-admin-wrap" dir="rtl">
			<h1 class="notan-admin-title"><?php esc_html_e( 'مدیریت برنامه‌های تمرینی، شخصی‌سازی اختصاصی ورزشکار و گزارش‌های هفتگی', 'notan-academy' ); ?></h1>
			<?php if ( '' !== $error ) : ?><div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div><?php endif; ?>
			<?php if ( '' !== $notice ) : ?><div class="notice notice-success"><p><?php echo esc_html( $notice ); ?></p></div><?php endif; ?>

			<div class="notan-card">
				<h2><?php esc_html_e( 'تعریف برنامه یا الگوی تمرینی جدید', 'notan-academy' ); ?></h2>
				<form method="post" class="notan-form-grid">
					<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
					<input type="hidden" name="notan_admin_op" value="create_training_plan_admin" />
					<label><?php esc_html_e( 'عنوان برنامه', 'notan-academy' ); ?><input type="text" name="title" required /></label>
					<label><?php esc_html_e( 'رشته', 'notan-academy' ); ?>
						<select name="sport_id">
							<?php foreach ( $sports as $sp ) : ?>
								<option value="<?php echo esc_attr( (string) $sp['id'] ); ?>"><?php echo esc_html( $sp['name'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label><?php esc_html_e( 'نوع', 'notan-academy' ); ?>
						<select name="training_type"><option value="online">آنلاین</option><option value="in-person">حضوری</option></select>
					</label>
					<label><?php esc_html_e( 'تعداد جلسات', 'notan-academy' ); ?><input type="number" name="total_sessions" value="12" min="1" /></label>
					<label><input type="checkbox" name="is_template" value="1" /> <?php esc_html_e( 'ذخیره به عنوان الگوی قابل کپی', 'notan-academy' ); ?></label>
					<div class="notan-col-span-2"><textarea name="description" rows="2" placeholder="<?php esc_attr_e( 'توضیحات کلی برنامه...', 'notan-academy' ); ?>"></textarea></div>
					<div class="notan-col-span-2"><button type="submit" class="button button-primary"><?php esc_html_e( 'ایجاد برنامه تمرینی', 'notan-academy' ); ?></button></div>
				</form>
			</div>

			<div class="notan-card">
				<h2><?php esc_html_e( 'برنامه‌های ثبت‌شده و تخصیص به ورزشکار', 'notan-academy' ); ?></h2>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'عنوان', 'notan-academy' ); ?></th><th><?php esc_html_e( 'نوع', 'notan-academy' ); ?></th><th><?php esc_html_e( 'جلسات', 'notan-academy' ); ?></th><th><?php esc_html_e( 'تخصیص به ورزشکار / کپی', 'notan-academy' ); ?></th></tr></thead>
					<tbody>
						<?php
						$t_labels = array( 'online' => __( 'آنلاین', 'notan-academy' ), 'in-person' => __( 'حضوری', 'notan-academy' ), 'hybrid' => __( 'ترکیبی', 'notan-academy' ) );
						foreach ( $plans as $pl ) :
							?>
							<tr>
								<td><strong><?php echo esc_html( (string) $pl->title ); ?></strong></td>
								<td><?php echo esc_html( $t_labels[ (string) $pl->training_type ] ?? (string) $pl->training_type ); ?></td>
								<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) $pl->total_sessions ) ); ?></td>
								<td>
									<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
										<form method="post" class="notan-inline-form">
											<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
											<input type="hidden" name="notan_admin_op" value="assign_program_admin" />
											<input type="hidden" name="plan_id" value="<?php echo esc_attr( (string) $pl->id ); ?>" />
											<select name="user_id">
												<?php if ( ! is_wp_error( $athletes ) && ! empty( $athletes['items'] ) ) : ?>
													<?php foreach ( $athletes['items'] as $ath ) : ?>
														<option value="<?php echo esc_attr( (string) $ath['user_id'] ); ?>"><?php echo esc_html( $ath['display_name'] ); ?></option>
													<?php endforeach; ?>
												<?php endif; ?>
											</select>
											<select name="plan_scope">
												<option value="reusable"><?php esc_html_e( 'الگوی عمومی', 'notan-academy' ); ?></option>
												<option value="individual"><?php esc_html_e( 'اختصاصی ورزشکار', 'notan-academy' ); ?></option>
											</select>
											<button type="submit" class="button button-small button-primary"><?php esc_html_e( 'تخصیص', 'notan-academy' ); ?></button>
										</form>
										<form method="post">
											<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
											<input type="hidden" name="notan_admin_op" value="duplicate_program_admin" />
											<input type="hidden" name="plan_id" value="<?php echo esc_attr( (string) $pl->id ); ?>" />
											<button type="submit" class="button button-small"><?php esc_html_e( 'کپی عمیق', 'notan-academy' ); ?></button>
										</form>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<div class="notan-card">
				<div class="notan-toolbar">
					<h2><?php esc_html_e( 'شخصی‌سازی اختصاصی تمرین‌های یک ورزشکار (ایزوله بدون تغییر الگو)', 'notan-academy' ); ?></h2>
					<?php if ( ! empty( $assignments ) ) : ?>
						<form method="get" class="notan-inline-form">
							<input type="hidden" name="page" value="notan-academy-training" />
							<select name="assignment_id" onchange="this.form.submit()">
								<?php foreach ( $assignments as $asg ) : ?>
									<?php $ath_u = get_userdata( (int) $asg->user_id ); ?>
									<option value="<?php echo esc_attr( (string) $asg->id ); ?>" <?php selected( $selected_aid, (int) $asg->id ); ?>>
										<?php echo esc_html( ( $ath_u ? $ath_u->display_name : '#' . $asg->user_id ) . ' — ' . ( $asg->plan_title ?? 'برنامه #' . $asg->plan_id ) . ' (' . Notan_Academy_Jalali::status_label( (string) $asg->status ) . ')' ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</form>
					<?php endif; ?>
				</div>

				<?php if ( $selected_aid > 0 ) : ?>
					<div class="notan-inline-form" style="margin-bottom:14px;">
						<form method="post" class="notan-inline-form">
							<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
							<input type="hidden" name="notan_admin_op" value="set_assignment_status_admin" />
							<input type="hidden" name="assignment_id" value="<?php echo esc_attr( (string) $selected_aid ); ?>" />
							<button type="submit" name="status_action" value="pause" class="button"><?php esc_html_e( 'توقف موقت برنامه ورزشکار', 'notan-academy' ); ?></button>
							<button type="submit" name="status_action" value="resume" class="button"><?php esc_html_e( 'فعال‌سازی مجدد برنامه', 'notan-academy' ); ?></button>
						</form>
					</div>

					<form method="post" class="notan-form-grid" style="margin-bottom:16px;">
						<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
						<input type="hidden" name="notan_admin_op" value="save_workout_item_admin" />
						<input type="hidden" name="assignment_id" value="<?php echo esc_attr( (string) $selected_aid ); ?>" />
						<label><?php esc_html_e( 'انتخاب از بانک حرکات (اختیاری)', 'notan-academy' ); ?>
							<select name="exercise_id">
								<option value="0">— حرکت سفارشی —</option>
								<?php foreach ( (array) ( $exercises['items'] ?? array() ) as $ex ) : ?>
									<option value="<?php echo esc_attr( (string) $ex['id'] ); ?>"><?php echo esc_html( (string) $ex['title'] ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<label><?php esc_html_e( 'عنوان حرکت برای این ورزشکار', 'notan-academy' ); ?><input type="text" name="title" placeholder="مثلاً اسکوات هالتر یا دویدن تمپو" /></label>
						<label><?php esc_html_e( 'هفته', 'notan-academy' ); ?><input type="number" name="week_number" value="1" min="1" /></label>
						<label><?php esc_html_e( 'روز', 'notan-academy' ); ?><input type="number" name="day_number" value="1" min="1" /></label>
						<label><?php esc_html_e( 'ست هدف', 'notan-academy' ); ?><input type="number" name="target_sets" value="4" min="0" /></label>
						<label><?php esc_html_e( 'تکرار هدف', 'notan-academy' ); ?><input type="text" name="target_reps" value="10" /></label>
						<label><?php esc_html_e( 'وزنه هدف (کیلوگرم)', 'notan-academy' ); ?><input type="text" name="target_weight_kg" placeholder="60" /></label>
						<label><?php esc_html_e( 'پیس یا مسافت (متر)', 'notan-academy' ); ?><input type="text" name="target_pace" placeholder="4:45" /></label>
						<label class="notan-col-span-2"><?php esc_html_e( 'یادداشت اختصاصی مربی برای این ورزشکار', 'notan-academy' ); ?><input type="text" name="coach_notes" /></label>
						<div class="notan-col-span-2"><button type="submit" class="button button-primary"><?php esc_html_e( 'افزودن / ثبت آیتم تمرینی اختصاصی', 'notan-academy' ); ?></button></div>
					</form>

					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'هفته/روز', 'notan-academy' ); ?></th><th><?php esc_html_e( 'عنوان تمرین', 'notan-academy' ); ?></th><th><?php esc_html_e( 'اهداف اختصاصی', 'notan-academy' ); ?></th><th><?php esc_html_e( 'وضعیت اجرا', 'notan-academy' ); ?></th><th><?php esc_html_e( 'حذف', 'notan-academy' ); ?></th></tr></thead>
						<tbody>
							<?php if ( empty( $workout_list ) ) : ?>
								<tr><td colspan="5"><?php esc_html_e( 'آیتم تمرینی اختصاصی ثبت نشده است.', 'notan-academy' ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $workout_list as $wi ) : ?>
									<tr>
										<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( 'هفته ' . $wi['week_number'] . ' / روز ' . $wi['day_number'] ) ); ?></td>
										<td><strong><?php echo esc_html( $wi['title'] ); ?></strong><?php if ( '' !== $wi['coach_notes'] ) : ?><br><small><?php echo esc_html( $wi['coach_notes'] ); ?></small><?php endif; ?></td>
										<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $wi['target_sets'] . '×' . $wi['target_reps'] . ( $wi['target_weight_kg'] ? ' · ' . $wi['target_weight_kg'] . 'kg' : '' ) . ( $wi['target_pace'] ? ' · پیس ' . $wi['target_pace'] : '' ) ) ); ?></td>
										<td><?php echo ! empty( $wi['is_completed'] ) ? '<span class="notan-badge notan-badge--ok">تکمیل شده</span>' : '<span class="notan-badge">در انتظار انجام</span>'; ?></td>
										<td>
											<form method="post">
												<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
												<input type="hidden" name="notan_admin_op" value="delete_workout_item_admin" />
												<input type="hidden" name="assignment_id" value="<?php echo esc_attr( (string) $selected_aid ); ?>" />
												<input type="hidden" name="item_id" value="<?php echo esc_attr( (string) $wi['id'] ); ?>" />
												<button type="submit" class="button button-small"><?php esc_html_e( 'حذف', 'notan-academy' ); ?></button>
											</form>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>

			<div class="notan-card">
				<h2><?php esc_html_e( 'آخرین گزارش‌های هفتگی ورزشکاران و پاسخ مربی', 'notan-academy' ); ?></h2>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'ورزشکار', 'notan-academy' ); ?></th><th><?php esc_html_e( 'درصد / وضعیت بررسی', 'notan-academy' ); ?></th><th><?php esc_html_e( 'شرح گزارش و شاخص‌ها', 'notan-academy' ); ?></th><th><?php esc_html_e( 'پاسخ مربی', 'notan-academy' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $reports as $rep ) : ?>
							<tr>
								<td><strong><?php echo esc_html( (string) ( $rep->athlete_name ?? '#' . $rep->user_id ) ); ?></strong></td>
								<td>
									<?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) ( $rep->completion_percent ?? 0 ) . '%' ) ); ?><br>
									<?php
									$rev_map = array( 'pending' => __( 'در انتظار بررسی', 'notan-academy' ), 'reviewed' => __( 'بررسی‌شده', 'notan-academy' ), 'needs_followup' => __( 'نیازمند پیگیری', 'notan-academy' ) );
									$rev_k   = (string) ( $rep->review_status ?? 'pending' );
									?>
									<small><?php echo esc_html( $rev_map[ $rev_k ] ?? $rev_k ); ?></small>
								</td>
								<td><?php echo esc_html( (string) ( $rep->notes ?? '' ) ); ?></td>
								<td>
									<?php if ( ! empty( $rep->coach_reply ) ) : ?>
										<div><?php echo esc_html( (string) $rep->coach_reply ); ?></div>
									<?php else : ?>
										<form method="post" class="notan-inline-form">
											<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
											<input type="hidden" name="notan_admin_op" value="reply_weekly_report_admin" />
											<input type="hidden" name="report_id" value="<?php echo esc_attr( (string) $rep->id ); ?>" />
											<select name="review_status">
												<option value="reviewed"><?php esc_html_e( 'بررسی‌شده', 'notan-academy' ); ?></option>
												<option value="needs_followup"><?php esc_html_e( 'نیازمند پیگیری', 'notan-academy' ); ?></option>
											</select>
											<input type="text" name="coach_reply" placeholder="<?php esc_attr_e( 'بازخورد مربی...', 'notan-academy' ); ?>" required />
											<button type="submit" class="button button-small button-primary"><?php esc_html_e( 'ثبت پاسخ', 'notan-academy' ); ?></button>
										</form>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
		<?php
	}
}
