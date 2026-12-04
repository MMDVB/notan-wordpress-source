<?php
/**
 * Notan Academy — Admin Views: Exercise Library, Registration/Report Schemas & Messaging Oversight
 *
 * @package NotanAcademy\Admin
 * @since   2.1.0
 */

namespace NotanAcademy\Admin;

use NotanAcademy\Core\Container;
use NotanAcademy\Services\ExerciseLibraryService;
use Notan_Academy_Jalali;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EcosystemAdminPage {

	private $container;
	private $permissions;

	public function __construct( Container $container ) {
		$this->container   = $container;
		$this->permissions = $container->get( 'permissions' );
	}

	/**
	 * Render central reusable Exercise Library CRUD page.
	 */
	public function render_exercises( $notice = '', $error = '' ) {
		if ( ! $this->permissions->can_manage_academy( null ) && ! $this->permissions->current_user_has_cap( 'notan_manage_training_templates' ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'notan-academy' ), '', array( 'response' => 403 ) );
		}

		$ex_svc    = $this->container->get( 'exercise_library_service' );
		$sport_svc = $this->container->get( 'sport_service' );

		$search   = isset( $_GET['s'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['s'] ) ) : '';
		$category = isset( $_GET['category'] ) ? sanitize_key( (string) wp_unslash( $_GET['category'] ) ) : '';
		$edit_id  = isset( $_GET['edit_exercise'] ) ? absint( $_GET['edit_exercise'] ) : 0;

		$list   = $ex_svc->list_exercises( array( 'search' => $search, 'category' => $category, 'limit' => 150 ) );
		$sports = $sport_svc->list_sports();
		$edit   = $edit_id > 0 ? $ex_svc->get_exercise( $edit_id ) : null;
		$dm     = ( $edit && is_array( $edit['default_metrics'] ) ) ? $edit['default_metrics'] : array();

		$submitted_op = isset( $_POST['notan_admin_op'] ) ? sanitize_key( (string) wp_unslash( $_POST['notan_admin_op'] ) ) : '';
		$drawer_open  = (bool) $edit || ( '' !== $error && 'save_exercise_admin' === $submitted_op );

		$cat_labels = array(
			'strength'    => __( 'قدرتی', 'notan-academy' ),
			'hypertrophy' => __( 'هایپرتروفی', 'notan-academy' ),
			'running'     => __( 'دو و میدانی', 'notan-academy' ),
			'endurance'   => __( 'استقامت', 'notan-academy' ),
			'plyometrics' => __( 'پلیومتریک و انفجاری', 'notan-academy' ),
			'cardio'      => __( 'قلبی-عروقی / استقامت', 'notan-academy' ),
			'speed'       => __( 'سرعت', 'notan-academy' ),
			'agility'     => __( 'چابکی', 'notan-academy' ),
			'mobility'    => __( 'انعطاف و تحرک', 'notan-academy' ),
			'core'        => __( 'میان‌تنه (Core)', 'notan-academy' ),
			'recovery'    => __( 'ریکاوری', 'notan-academy' ),
			'general'     => __( 'عمومی', 'notan-academy' ),
		);
		$diff_labels = array(
			'beginner'     => __( 'مبتدی', 'notan-academy' ),
			'intermediate' => __( 'متوسط', 'notan-academy' ),
			'advanced'     => __( 'پیشرفته', 'notan-academy' ),
			'pro'          => __( 'حرفه‌ای', 'notan-academy' ),
		);

		AdminLayout::begin(
			array(
				'active_slug'    => 'notan-academy-exercises',
				'page_title'     => __( 'بانک حرکات ورزشی', 'notan-academy' ),
				'page_subtitle'  => __( 'مخزن مرکزی حرکات قابل استفاده مجدد و کلون بدون تغییر در برنامه‌های تمرینی', 'notan-academy' ),
				'breadcrumb'     => __( 'بانک حرکات ورزشی', 'notan-academy' ),
				'notice'         => $notice,
				'error'          => $error,
				'primary_action' => array(
					'label'     => __( 'افزودن حرکت جدید', 'notan-academy' ),
					'drawer_id' => 'notan-drawer-exercise',
				),
			)
		);

		$drawer_title = $edit
			? sprintf( __( 'ویرایش حرکت ورزشی: %s', 'notan-academy' ), (string) $edit['title'] )
			: __( 'افزودن حرکت جدید به بانک حرکات', 'notan-academy' );
		$close_url = $edit ? admin_url( 'admin.php?page=notan-academy-exercises' ) : '';

		AdminLayout::begin_drawer(
			'notan-drawer-exercise',
			$drawer_title,
			$drawer_open,
			__( 'مشخصات حرکت، مقادیر پیش‌فرض ست/تکرار/استراحت، رسانه و نکات ایمنی را ثبت کنید.', 'notan-academy' ),
			$close_url
		);
		?>
		<form method="post" enctype="multipart/form-data" class="notan-form-grid">
			<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
			<input type="hidden" name="notan_admin_op" value="save_exercise_admin" />
			<input type="hidden" name="id" value="<?php echo esc_attr( (string) ( $edit['id'] ?? 0 ) ); ?>" />

			<label><?php esc_html_e( 'عنوان حرکت', 'notan-academy' ); ?>
				<input type="text" name="title" value="<?php echo esc_attr( (string) ( $edit['title'] ?? '' ) ); ?>" required />
			</label>
			<label><?php esc_html_e( 'رشته ورزشی', 'notan-academy' ); ?>
				<select name="sport_id">
					<option value="0">— <?php esc_html_e( 'عمومی', 'notan-academy' ); ?> —</option>
					<?php foreach ( $sports as $sp ) : ?>
						<option value="<?php echo esc_attr( (string) $sp['id'] ); ?>" <?php selected( (int) ( $edit['sport_id'] ?? 0 ), (int) $sp['id'] ); ?>><?php echo esc_html( (string) $sp['name'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label><?php esc_html_e( 'دسته‌بندی', 'notan-academy' ); ?>
				<select name="category">
					<?php foreach ( ExerciseLibraryService::ALLOWED_CATEGORIES as $cat ) : ?>
						<option value="<?php echo esc_attr( $cat ); ?>" <?php selected( (string) ( $edit['category'] ?? 'strength' ), $cat ); ?>><?php echo esc_html( $cat_labels[ $cat ] ?? $cat ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label><?php esc_html_e( 'سطح دشواری', 'notan-academy' ); ?>
				<select name="difficulty">
					<?php foreach ( ExerciseLibraryService::ALLOWED_DIFFICULTIES as $diff ) : ?>
						<option value="<?php echo esc_attr( $diff ); ?>" <?php selected( (string) ( $edit['difficulty'] ?? 'intermediate' ), $diff ); ?>><?php echo esc_html( $diff_labels[ $diff ] ?? $diff ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label><?php esc_html_e( 'کد رشته', 'notan-academy' ); ?>
				<input type="text" name="discipline_code" class="notan-ltr" value="<?php echo esc_attr( (string) ( $edit['discipline_code'] ?? 'general' ) ); ?>" placeholder="bodybuilding / running / general" />
			</label>
			<label><?php esc_html_e( 'عضلات درگیر', 'notan-academy' ); ?>
				<input type="text" name="muscle_groups" value="<?php echo esc_attr( (string) ( $edit['muscle_groups'] ?? '' ) ); ?>" />
			</label>
			<label><?php esc_html_e( 'تجهیزات مورد نیاز', 'notan-academy' ); ?>
				<input type="text" name="equipment" value="<?php echo esc_attr( (string) ( $edit['equipment'] ?? '' ) ); ?>" />
			</label>
			<label><?php esc_html_e( 'ست پیش‌فرض', 'notan-academy' ); ?>
				<input type="number" name="default_sets" min="0" value="<?php echo esc_attr( (string) ( $dm['sets'] ?? 3 ) ); ?>" />
			</label>
			<label><?php esc_html_e( 'تکرار پیش‌فرض', 'notan-academy' ); ?>
				<input type="text" name="default_reps" value="<?php echo esc_attr( (string) ( $dm['reps'] ?? '10-12' ) ); ?>" />
			</label>
			<label><?php esc_html_e( 'استراحت پیش‌فرض (ثانیه)', 'notan-academy' ); ?>
				<input type="number" name="default_rest_seconds" min="0" value="<?php echo esc_attr( (string) ( $dm['rest_seconds'] ?? 60 ) ); ?>" />
			</label>
			<label><?php esc_html_e( 'لینک ویدئو (MP4/WebM)', 'notan-academy' ); ?>
				<input type="text" name="video_url" class="notan-ltr" value="<?php echo esc_attr( (string) ( $edit['video_url'] ?? '' ) ); ?>" />
			</label>
			<label><?php esc_html_e( 'لینک فایل صوتی راهنما', 'notan-academy' ); ?>
				<input type="text" name="audio_url" class="notan-ltr" value="<?php echo esc_attr( (string) ( $edit['audio_url'] ?? '' ) ); ?>" />
			</label>
			<label><?php esc_html_e( 'لینک تصویر / GIF', 'notan-academy' ); ?>
				<input type="text" name="image_url" class="notan-ltr" value="<?php echo esc_attr( (string) ( $edit['image_url'] ?? '' ) ); ?>" />
			</label>
			<label><?php esc_html_e( 'آپلود رسانه حرکت (اختیاری)', 'notan-academy' ); ?>
				<input type="file" name="media_file" />
			</label>
			<label class="notan-col-span-2"><?php esc_html_e( 'دستورالعمل اجرا', 'notan-academy' ); ?>
				<textarea name="instructions" rows="2"><?php echo esc_textarea( (string) ( $edit['instructions'] ?? '' ) ); ?></textarea>
			</label>
			<label class="notan-col-span-2"><?php esc_html_e( 'نکات ایمنی و هشدارهای پزشکی', 'notan-academy' ); ?>
				<textarea name="safety_notes" rows="2"><?php echo esc_textarea( (string) ( $edit['safety_notes'] ?? '' ) ); ?></textarea>
			</label>
			<div class="notan-col-span-2 notan-inline-form">
				<button type="submit" class="notan-btn notan-btn--primary"><?php echo $edit ? esc_html__( 'بروزرسانی حرکت', 'notan-academy' ) : esc_html__( 'افزودن به بانک حرکات', 'notan-academy' ); ?></button>
				<?php if ( $edit ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=notan-academy-exercises' ) ); ?>" class="notan-btn notan-btn--ghost"><?php esc_html_e( 'انصراف', 'notan-academy' ); ?></a>
				<?php endif; ?>
			</div>
		</form>
		<?php
		AdminLayout::end_drawer();
		?>

		<div class="notan-card">
			<div class="notan-toolbar">
				<h2><?php esc_html_e( 'فهرست حرکات ثبت‌شده', 'notan-academy' ); ?></h2>
				<form method="get" class="notan-inline-form">
					<input type="hidden" name="page" value="notan-academy-exercises" />
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'جستجو در عنوان یا برچسب...', 'notan-academy' ); ?>" />
					<select name="category">
						<option value=""><?php esc_html_e( 'همه دسته‌ها', 'notan-academy' ); ?></option>
						<?php foreach ( ExerciseLibraryService::ALLOWED_CATEGORIES as $cat ) : ?>
							<option value="<?php echo esc_attr( $cat ); ?>" <?php selected( $category, $cat ); ?>><?php echo esc_html( $cat_labels[ $cat ] ?? $cat ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="submit" class="notan-btn notan-btn--ghost"><?php esc_html_e( 'اعمال فیلتر', 'notan-academy' ); ?></button>
					<?php if ( '' !== $search || '' !== $category ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=notan-academy-exercises' ) ); ?>" class="notan-btn notan-btn--ghost"><?php esc_html_e( 'پاک‌کردن', 'notan-academy' ); ?></a>
					<?php endif; ?>
				</form>
			</div>

			<?php if ( empty( $list['items'] ) ) : ?>
				<?php
				AdminLayout::render_empty_state(
					__( 'حرکتی در بانک یافت نشد', 'notan-academy' ),
					__( 'با تغییر فیلترها جستجو کنید یا اولین حرکت ورزشی را با جزئیات ست، تکرار و رسانه اضافه کنید.', 'notan-academy' ),
					__( 'افزودن حرکت جدید', 'notan-academy' ),
					'notan-drawer-exercise'
				);
				?>
			<?php else : ?>
				<div class="notan-table-wrap">
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'عنوان حرکت', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'دسته / سطح', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'تجهیزات', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'رسانه متصل', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'عملیات', 'notan-academy' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $list['items'] as $ex ) : ?>
								<tr>
									<td>
										<strong><?php echo esc_html( (string) $ex['title'] ); ?></strong>
										<?php if ( '' !== (string) $ex['muscle_groups'] ) : ?>
											<br /><small class="notan-admin-greeting-sub"><?php echo esc_html( (string) $ex['muscle_groups'] ); ?></small>
										<?php endif; ?>
									</td>
									<td>
										<span class="notan-badge"><?php echo esc_html( $cat_labels[ $ex['category'] ] ?? $ex['category'] ); ?></span>
										<span class="notan-badge notan-badge--ok"><?php echo esc_html( $diff_labels[ $ex['difficulty'] ] ?? $ex['difficulty'] ); ?></span>
									</td>
									<td><?php echo esc_html( '' !== $ex['equipment'] ? $ex['equipment'] : '—' ); ?></td>
									<td>
										<?php
										$has_media = false;
										if ( ! empty( $ex['video_url'] ) ) {
											echo '<span class="notan-badge notan-badge--ok">' . esc_html__( 'ویدئو', 'notan-academy' ) . '</span> ';
											$has_media = true;
										}
										if ( ! empty( $ex['audio_url'] ) ) {
											echo '<span class="notan-badge">' . esc_html__( 'صوت', 'notan-academy' ) . '</span> ';
											$has_media = true;
										}
										if ( ! empty( $ex['image_url'] ) ) {
											echo '<span class="notan-badge">' . esc_html__( 'تصویر', 'notan-academy' ) . '</span>';
											$has_media = true;
										}
										if ( ! $has_media ) {
											echo '—';
										}
										?>
									</td>
									<td>
										<div class="notan-inline-form">
											<a class="notan-btn notan-btn--ghost notan-btn--sm" href="<?php echo esc_url( add_query_arg( array( 'page' => 'notan-academy-exercises', 'edit_exercise' => (int) $ex['id'] ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'ویرایش', 'notan-academy' ); ?></a>
											<form method="post" data-notan-confirm="<?php esc_attr_e( 'آیا از حذف این حرکت از بانک حرکات مطمئن هستید؟', 'notan-academy' ); ?>">
												<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
												<input type="hidden" name="notan_admin_op" value="delete_exercise_admin" />
												<input type="hidden" name="exercise_id" value="<?php echo esc_attr( (string) $ex['id'] ); ?>" />
												<button type="submit" class="notan-btn notan-btn--danger notan-btn--sm"><?php esc_html_e( 'حذف', 'notan-academy' ); ?></button>
											</form>
										</div>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
		AdminLayout::end();
	}

	/**
	 * Render Registration / Health Intake & Discipline Weekly Report Schema Editor.
	 */
	public function render_schemas( $notice = '', $error = '' ) {
		if ( ! $this->permissions->can_manage_academy( null ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'notan-academy' ), '', array( 'response' => 403 ) );
		}

		$cfg_svc        = $this->container->get( 'registration_config_service' );
		$form_schema    = $cfg_svc->get_form_schema();
		$report_schemas = $cfg_svc->get_report_schemas();
		$days_map       = array(
			0 => __( 'یکشنبه', 'notan-academy' ),
			1 => __( 'دوشنبه', 'notan-academy' ),
			2 => __( 'سه‌شنبه', 'notan-academy' ),
			3 => __( 'چهارشنبه', 'notan-academy' ),
			4 => __( 'پنج‌شنبه', 'notan-academy' ),
			5 => __( 'جمعه', 'notan-academy' ),
			6 => __( 'شنبه', 'notan-academy' ),
		);

		AdminLayout::begin(
			array(
				'active_slug'   => 'notan-academy-schemas',
				'page_title'    => __( 'فرم‌ها و ساختار گزارش هفتگی', 'notan-academy' ),
				'page_subtitle' => __( 'پیکربندی فیلدهای فرم ثبت‌نام، پرونده سلامت و زمان‌بندی گزارش‌های هفتگی به تفکیک رشته', 'notan-academy' ),
				'breadcrumb'    => __( 'فرم‌ها و ساختار گزارش', 'notan-academy' ),
				'notice'        => $notice,
				'error'         => $error,
			)
		);
		?>
		<form method="post" class="notan-card">
			<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
			<input type="hidden" name="notan_admin_op" value="save_reg_schema_admin" />
			<div class="notan-card-head">
				<h2><?php esc_html_e( 'تنظیمات فیلدهای ثبت‌نام و پرونده سلامت ورزشکاران', 'notan-academy' ); ?></h2>
				<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'ذخیره ساختار فرم ثبت‌نام و سلامت', 'notan-academy' ); ?></button>
			</div>

			<div class="notan-checks-row">
				<label><input type="checkbox" name="require_mobile" value="1" <?php checked( ! empty( $form_schema['require_mobile'] ) ); ?> /> <?php esc_html_e( 'موبایل اجباری در ثبت‌نام', 'notan-academy' ); ?></label>
				<label><input type="checkbox" name="require_email" value="1" <?php checked( ! empty( $form_schema['require_email'] ) ); ?> /> <?php esc_html_e( 'ایمیل اجباری در ثبت‌نام', 'notan-academy' ); ?></label>
				<label><input type="checkbox" name="require_birth_date" value="1" <?php checked( ! empty( $form_schema['require_birth_date'] ) ); ?> /> <?php esc_html_e( 'تاریخ تولد اجباری', 'notan-academy' ); ?></label>
				<label><input type="checkbox" name="require_emergency_contact" value="1" <?php checked( ! empty( $form_schema['require_emergency_contact'] ) ); ?> /> <?php esc_html_e( 'تماس اضطراری اجباری', 'notan-academy' ); ?></label>
				<label><input type="checkbox" name="show_health_intake" value="1" <?php checked( ! empty( $form_schema['show_health_intake'] ) ); ?> /> <?php esc_html_e( 'نمایش بخش سوابق سلامت در ثبت‌نام', 'notan-academy' ); ?></label>
				<label><input type="checkbox" name="require_injury_followup" value="1" <?php checked( ! empty( $form_schema['require_injury_followup'] ) ); ?> /> <?php esc_html_e( 'الزام شرح آسیب در صورت انتخاب گزینه آسیب‌دیدگی', 'notan-academy' ); ?></label>
				<label><input type="checkbox" name="require_medical_consent" value="1" <?php checked( ! empty( $form_schema['require_medical_consent'] ) ); ?> /> <?php esc_html_e( 'رضایت‌نامه سلامت اجباری', 'notan-academy' ); ?></label>
			</div>

			<div class="notan-form-grid" style="margin-top:14px;">
				<label class="notan-col-span-2"><?php esc_html_e( 'متن رضایت‌نامه اطلاعات سلامت و حریم خصوصی', 'notan-academy' ); ?>
					<textarea name="medical_consent_text" rows="2"><?php echo esc_textarea( (string) ( $form_schema['medical_consent_text'] ?? '' ) ); ?></textarea>
				</label>
			</div>

			<div class="notan-table-wrap" style="margin-top:14px;">
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'کلید فیلد', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'عنوان نمایشی فارسی', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'گروه', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'فعال', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'اجباری', 'notan-academy' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( (array) ( $form_schema['fields'] ?? array() ) as $fkey => $fmeta ) : ?>
							<tr>
								<td><code class="notan-ltr"><?php echo esc_html( (string) $fkey ); ?></code></td>
								<td><input type="text" name="fields[<?php echo esc_attr( (string) $fkey ); ?>][label]" value="<?php echo esc_attr( (string) ( $fmeta['label'] ?? $fkey ) ); ?>" style="width:100%;" /></td>
								<td><span class="notan-badge"><?php echo esc_html( (string) ( $fmeta['group'] ?? 'general' ) ); ?></span></td>
								<td><input type="checkbox" name="fields[<?php echo esc_attr( (string) $fkey ); ?>][enabled]" value="1" <?php checked( ! empty( $fmeta['enabled'] ) ); ?> /></td>
								<td><input type="checkbox" name="fields[<?php echo esc_attr( (string) $fkey ); ?>][required]" value="1" <?php checked( ! empty( $fmeta['required'] ) ); ?> /></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<div style="margin-top:14px;">
				<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'ذخیره ساختار فرم ثبت‌نام و سلامت', 'notan-academy' ); ?></button>
			</div>
		</form>

		<form method="post" class="notan-card">
			<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
			<input type="hidden" name="notan_admin_op" value="save_report_schema_admin" />
			<div class="notan-card-head">
				<h2><?php esc_html_e( 'زمان‌بندی و فیلدهای گزارش هفتگی به تفکیک رشته', 'notan-academy' ); ?></h2>
				<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'ذخیره زمان‌بندی گزارش‌های هفتگی', 'notan-academy' ); ?></button>
			</div>
			<div class="notan-table-wrap">
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'رشته / نوع برنامه', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'روز سررسید گزارش', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'ساعت یادآور / سررسید', 'notan-academy' ); ?></th>
							<th><?php esc_html_e( 'شاخص‌های فعال', 'notan-academy' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $report_schemas as $disc => $rcfg ) : ?>
							<tr>
								<td>
									<strong><?php echo esc_html( (string) ( $rcfg['label'] ?? $disc ) ); ?></strong><br />
									<code class="notan-ltr"><?php echo esc_html( (string) $disc ); ?></code>
								</td>
								<td>
									<select name="report_schema[<?php echo esc_attr( (string) $disc ); ?>][due_day]">
										<?php foreach ( $days_map as $d_num => $d_lbl ) : ?>
											<option value="<?php echo esc_attr( (string) $d_num ); ?>" <?php selected( (int) ( $rcfg['due_day'] ?? 5 ), (int) $d_num ); ?>><?php echo esc_html( $d_lbl ); ?></option>
										<?php endforeach; ?>
									</select>
								</td>
								<td>
									<input type="text" name="report_schema[<?php echo esc_attr( (string) $disc ); ?>][due_time]" class="notan-ltr" value="<?php echo esc_attr( (string) ( $rcfg['due_time'] ?? '20:00' ) ); ?>" placeholder="20:00" style="width:96px;" />
								</td>
								<td>
									<?php
									$f_labels = array();
									foreach ( (array) ( $rcfg['fields'] ?? array() ) as $rf ) {
										$f_labels[] = (string) ( $rf['label'] ?? '' );
									}
									echo esc_html( implode( ' · ', array_filter( $f_labels ) ) );
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<div style="margin-top:14px;">
				<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'ذخیره زمان‌بندی گزارش‌های هفتگی', 'notan-academy' ); ?></button>
			</div>
		</form>
		<?php
		AdminLayout::end();
	}

	/**
	 * Render Admin Oversight console for Student-Coach Private Messages.
	 */
	public function render_messages( $notice = '', $error = '' ) {
		if ( ! $this->permissions->can_manage_academy( null ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'notan-academy' ), '', array( 'response' => 403 ) );
		}

		$msg_svc   = $this->container->get( 'messaging_service' );
		$ath_svc   = $this->container->get( 'athlete_service' );
		$coach_svc = $this->container->get( 'coach_service' );

		$messages = $msg_svc->list_all_for_admin( 120 );
		$athletes = $ath_svc->list_athletes( array( 'per_page' => 100 ) );
		$coaches  = $coach_svc->get_public_directory( array( 'per_page' => 100 ) );

		$submitted_op = isset( $_POST['notan_admin_op'] ) ? sanitize_key( (string) wp_unslash( $_POST['notan_admin_op'] ) ) : '';
		$drawer_open  = ( '' !== $error && 'send_message_admin' === $submitted_op );

		AdminLayout::begin(
			array(
				'active_slug'    => 'notan-academy-messages',
				'page_title'     => __( 'نظارت بر گفت‌وگوهای خصوصی مربی و ورزشکار', 'notan-academy' ),
				'page_subtitle'  => __( 'مشاهده رشته‌های گفت‌وگو، ارسال پیام مدیریتی و ثبت یادداشت داخلی کادر مربیان', 'notan-academy' ),
				'breadcrumb'     => __( 'نظارت گفت‌وگوها', 'notan-academy' ),
				'notice'         => $notice,
				'error'          => $error,
				'primary_action' => array(
					'label'     => __( 'ارسال پیام جدید', 'notan-academy' ),
					'drawer_id' => 'notan-drawer-message',
				),
			)
		);

		AdminLayout::begin_drawer(
			'notan-drawer-message',
			__( 'ارسال پیام مدیریتی یا یادداشت محرمانه مربیان', 'notan-academy' ),
			$drawer_open,
			__( 'نوع پیام مشخص می‌کند که محتوا برای ورزشکار قابل مشاهده باشد یا فقط به عنوان یادداشت داخلی کادر ثبت شود.', 'notan-academy' )
		);
		?>
		<form method="post" class="notan-form-grid">
			<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
			<input type="hidden" name="notan_admin_op" value="send_message_admin" />
			<label><?php esc_html_e( 'ورزشکار', 'notan-academy' ); ?>
				<select name="athlete_user_id" required>
					<?php if ( ! is_wp_error( $athletes ) && ! empty( $athletes['items'] ) ) : ?>
						<?php foreach ( $athletes['items'] as $ath ) : ?>
							<option value="<?php echo esc_attr( (string) $ath['user_id'] ); ?>"><?php echo esc_html( (string) $ath['display_name'] ); ?></option>
						<?php endforeach; ?>
					<?php endif; ?>
				</select>
			</label>
			<label><?php esc_html_e( 'مربی مرتبط', 'notan-academy' ); ?>
				<select name="coach_user_id" required>
					<?php foreach ( (array) ( $coaches['items'] ?? array() ) as $ch ) : ?>
						<?php if ( (int) ( $ch['user_id'] ?? 0 ) > 0 ) : ?>
							<option value="<?php echo esc_attr( (string) $ch['user_id'] ); ?>"><?php echo esc_html( (string) $ch['full_name'] ); ?></option>
						<?php endif; ?>
					<?php endforeach; ?>
				</select>
			</label>
			<label><?php esc_html_e( 'نوع پیام', 'notan-academy' ); ?>
				<select name="message_type">
					<option value="text"><?php esc_html_e( 'پیام عمومی در گفت‌وگو (قابل مشاهده برای ورزشکار)', 'notan-academy' ); ?></option>
					<option value="internal_note"><?php esc_html_e( 'یادداشت داخلی کادر/مربی (کاملاً محرمانه از دید ورزشکار)', 'notan-academy' ); ?></option>
				</select>
			</label>
			<label class="notan-col-span-2"><?php esc_html_e( 'متن پیام', 'notan-academy' ); ?>
				<textarea name="body" rows="3" required></textarea>
			</label>
			<div class="notan-col-span-2">
				<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'ارسال پیام', 'notan-academy' ); ?></button>
			</div>
		</form>
		<?php
		AdminLayout::end_drawer();
		?>

		<div class="notan-card">
			<div class="notan-card-head">
				<h2><?php esc_html_e( 'آخرین پیام‌ها و یادداشت‌های ثبت‌شده', 'notan-academy' ); ?></h2>
			</div>
			<?php if ( is_wp_error( $messages ) || empty( $messages ) ) : ?>
				<?php
				AdminLayout::render_empty_state(
					__( 'هنوز پیامی ثبت نشده است', 'notan-academy' ),
					__( 'پیام‌های ردوبدل‌شده میان مربیان و ورزشکاران در این فهرست نمایش داده می‌شوند.', 'notan-academy' ),
					__( 'ارسال پیام جدید', 'notan-academy' ),
					'notan-drawer-message'
				);
				?>
			<?php else : ?>
				<div class="notan-table-wrap">
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'فرستنده', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'شناسه رشته گفت‌وگو', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'نوع', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'متن پیام', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'تاریخ ثبت', 'notan-academy' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $messages as $m ) : ?>
								<tr>
									<td>
										<strong><?php echo esc_html( (string) $m['sender_name'] ); ?></strong>
										<br /><small class="notan-admin-greeting-sub"><?php echo esc_html( (string) $m['sender_role'] ); ?></small>
									</td>
									<td><code class="notan-ltr"><?php echo esc_html( (string) $m['conversation_key'] ); ?></code></td>
									<td>
										<?php if ( 'internal_note' === (string) $m['message_type'] ) : ?>
											<span class="notan-badge notan-badge--warn"><?php esc_html_e( 'یادداشت داخلی مربی', 'notan-academy' ); ?></span>
										<?php else : ?>
											<span class="notan-badge notan-badge--ok"><?php esc_html_e( 'پیام عمومی', 'notan-academy' ); ?></span>
										<?php endif; ?>
									</td>
									<td><?php echo esc_html( (string) $m['body'] ); ?></td>
									<td><?php echo esc_html( (string) $m['date_jalali'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
		AdminLayout::end();
	}
}
