<?php
/**
 * Notan Academy — Admin View: Native Courses, Syllabus Sessions & Course Rosters (v3.0.0)
 *
 * Completely native WordPress course builder & roster manager (zero Tutor LMS dependency).
 *
 * @package NotanAcademy\Admin
 * @since   3.0.0
 */

namespace NotanAcademy\Admin;

use NotanAcademy\Core\Container;
use NotanAcademy\Services\CourseService;
use Notan_Academy_Jalali;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CourseAdminPage {

	private $container;
	private $permissions;

	public function __construct( Container $container ) {
		$this->container   = $container;
		$this->permissions = $container->get( 'permissions' );
	}

	/**
	 * Render native courses list, course create/edit drawer with Course Featured Image,
	 * syllabus session manager, and enrolled rosters inside the unified AdminLayout shell.
	 *
	 * @param string $notice Success feedback message.
	 * @param string $error  Error feedback message.
	 * @return void
	 */
	public function render( $notice = '', $error = '' ) {
		if ( ! $this->permissions->can_manage_academy( null )
			&& ! $this->permissions->current_user_has_cap( 'notan_manage_classes' )
			&& ! $this->permissions->current_user_has_cap( 'notan_view_coach_panel' ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز به مدیریت دوره‌های آموزشی.', 'notan-academy' ), '', array( 'response' => 403 ) );
		}

		$course_svc = $this->container->get( 'course_service' );
		$sport_svc  = $this->container->get( 'sport_service' );
		$coach_svc  = $this->container->get( 'coach_service' );
		$ath_svc    = $this->container->get( 'athlete_service' );

		$is_manager    = $this->permissions->can_manage_academy( null ) || $this->permissions->current_user_has_cap( 'notan_manage_classes' );
		$search        = isset( $_GET['s'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['s'] ) ) : '';
		$status_filter = isset( $_GET['course_status'] ) ? sanitize_key( (string) wp_unslash( $_GET['course_status'] ) ) : '';
		$paged         = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$per_page      = 20;

		$filter = array(
			'search'   => $search,
			'status'   => $status_filter,
			'page'     => $paged,
			'per_page' => $per_page,
		);
		if ( ! $is_manager ) {
			$filter['coach_user_id'] = get_current_user_id();
		}

		$courses  = $course_svc->list_courses( $filter );
		$sports   = $sport_svc->list_sports();
		$coaches  = $coach_svc->get_public_directory( array( 'per_page' => 100 ) );
		$athletes = $ath_svc->list_athletes( array( 'per_page' => 100 ) );

		$selected_id     = isset( $_GET['course_id'] ) ? absint( $_GET['course_id'] ) : 0;
		$selected_course = $selected_id > 0 ? $course_svc->get_course( $selected_id, true ) : null;
		if ( ! $selected_course && ! empty( $courses['items'] ) ) {
			$selected_id     = (int) $courses['items'][0]['id'];
			$selected_course = $course_svc->get_course( $selected_id, true );
		}
		$roster = ( $selected_course && $this->permissions->can_manage_course( null, (int) $selected_course['id'] ) )
			? $course_svc->get_course_roster( (int) $selected_course['id'] )
			: array();
		if ( is_wp_error( $roster ) ) {
			$roster = array();
		}

		$categories     = CourseService::get_category_labels();
		$difficulties   = CourseService::get_difficulty_labels();
		$types          = CourseService::get_course_type_labels();
		$statuses       = CourseService::get_status_labels();
		$edit_mode      = isset( $_GET['edit_course'] ) ? absint( $_GET['edit_course'] ) : 0;
		$edit_course    = $edit_mode > 0 ? $course_svc->get_course( $edit_mode, false ) : null;
		$edit_thumb_id  = $edit_course ? (int) ( $edit_course['thumbnail_id'] ?? 0 ) : 0;
		$edit_thumb_url = $edit_course ? (string) ( $edit_course['thumbnail_url'] ?? '' ) : '';
		$has_thumb      = ( $edit_thumb_id > 0 && '' !== $edit_thumb_url );

		$submitted_op     = isset( $_POST['notan_admin_op'] ) ? sanitize_key( (string) wp_unslash( $_POST['notan_admin_op'] ) ) : '';
		$open_course_draw = (bool) $edit_course || ( '' !== $error && 'save_course_admin' === $submitted_op );
		$base_list_url    = add_query_arg(
			array_filter(
				array(
					'page'          => 'notan-academy-courses',
					's'             => $search,
					'course_status' => $status_filter,
				)
			),
			admin_url( 'admin.php' )
		);

		$layout_args = array(
			'active_slug'   => 'notan-academy-courses',
			'page_title'    => __( 'دوره‌های آموزشی بومی آکادمی', 'notan-academy' ),
			'page_subtitle' => __( 'ساخت، انتشار، تصویر دوره، مدیریت سرفصل‌ها، ثبت‌نام و پیگیری پیشرفت دوره‌ها به‌صورت ۱۰۰٪ بومی', 'notan-academy' ),
			'breadcrumb'    => __( 'دوره‌های آموزشی', 'notan-academy' ),
			'notice'        => $notice,
			'error'         => $error,
		);
		if ( $is_manager ) {
			$layout_args['primary_action'] = array(
				'label'     => __( 'ایجاد دوره آموزشی جدید', 'notan-academy' ),
				'drawer_id' => 'notan-drawer-course',
			);
		}

		AdminLayout::begin( $layout_args );

		if ( $is_manager ) :
			$drawer_title = $edit_course
				? sprintf( __( 'ویرایش دوره: %s', 'notan-academy' ), (string) $edit_course['title'] )
				: __( 'ایجاد دوره آموزشی بومی جدید', 'notan-academy' );
			$close_url = $edit_course ? admin_url( 'admin.php?page=notan-academy-courses' ) : '';

			AdminLayout::begin_drawer(
				'notan-drawer-course',
				$drawer_title,
				$open_course_draw,
				__( 'تکمیل مشخصات دوره، شهریه، مربی و انتخاب یا بارگذاری تصویر دوره', 'notan-academy' ),
				$close_url
			);
			?>
			<form method="post" enctype="multipart/form-data" class="notan-form-grid">
				<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
				<input type="hidden" name="notan_admin_op" value="save_course_admin" />
				<input type="hidden" name="course_id" value="<?php echo esc_attr( $edit_course ? (string) $edit_course['id'] : '0' ); ?>" />

				<label><?php esc_html_e( 'عنوان دوره', 'notan-academy' ); ?>
					<input type="text" name="title" required value="<?php echo esc_attr( $edit_course ? (string) $edit_course['title'] : '' ); ?>" placeholder="<?php esc_attr_e( 'مثلاً دوره جامع آمادگی جسمانی و استقامت', 'notan-academy' ); ?>" />
				</label>
				<label><?php esc_html_e( 'دسته‌بندی دوره', 'notan-academy' ); ?>
					<select name="category">
						<?php foreach ( $categories as $ck => $cl ) : ?>
							<option value="<?php echo esc_attr( $ck ); ?>" <?php selected( $edit_course ? (string) $edit_course['category'] : 'general', $ck ); ?>><?php echo esc_html( $cl ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'رشته ورزشی', 'notan-academy' ); ?>
					<select name="sport_id">
						<option value="0"><?php esc_html_e( '— عمومی —', 'notan-academy' ); ?></option>
						<?php foreach ( $sports as $sp ) : ?>
							<option value="<?php echo esc_attr( (string) $sp['id'] ); ?>" <?php selected( $edit_course ? (int) $edit_course['sport_id'] : 0, (int) $sp['id'] ); ?>><?php echo esc_html( (string) $sp['name'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'مربی مدرس', 'notan-academy' ); ?>
					<select name="coach_user_id">
						<option value="0"><?php esc_html_e( '— انتخاب مربی —', 'notan-academy' ); ?></option>
						<?php foreach ( (array) ( $coaches['items'] ?? array() ) as $ch ) : ?>
							<?php if ( (int) $ch['user_id'] > 0 ) : ?>
								<option value="<?php echo esc_attr( (string) $ch['user_id'] ); ?>" <?php selected( $edit_course ? (int) $edit_course['coach_user_id'] : 0, (int) $ch['user_id'] ); ?>><?php echo esc_html( (string) $ch['full_name'] ); ?></option>
							<?php endif; ?>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'نحوه برگزاری', 'notan-academy' ); ?>
					<select name="course_type">
						<?php foreach ( $types as $tk => $tl ) : ?>
							<option value="<?php echo esc_attr( $tk ); ?>" <?php selected( $edit_course ? (string) $edit_course['course_type'] : 'online', $tk ); ?>><?php echo esc_html( $tl ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'سطح دوره', 'notan-academy' ); ?>
					<select name="difficulty">
						<?php foreach ( $difficulties as $dk => $dl ) : ?>
							<option value="<?php echo esc_attr( $dk ); ?>" <?php selected( $edit_course ? (string) $edit_course['difficulty'] : 'intermediate', $dk ); ?>><?php echo esc_html( $dl ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'وضعیت انتشار', 'notan-academy' ); ?>
					<select name="status">
						<?php foreach ( $statuses as $sk => $sl ) : ?>
							<option value="<?php echo esc_attr( $sk ); ?>" <?php selected( $edit_course ? (string) $edit_course['status'] : 'published', $sk ); ?>><?php echo esc_html( $sl ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'شهریه (تومان)', 'notan-academy' ); ?>
					<input type="number" name="price_toman" min="0" value="<?php echo esc_attr( $edit_course ? (string) $edit_course['price_toman'] : '0' ); ?>" />
				</label>
				<label><?php esc_html_e( 'ظرفیت (۰ = نامحدود)', 'notan-academy' ); ?>
					<input type="number" name="capacity" min="0" value="<?php echo esc_attr( $edit_course ? (string) $edit_course['capacity'] : '30' ); ?>" />
				</label>
				<label><?php esc_html_e( 'شناسه محصول ووکامرس (اختیاری)', 'notan-academy' ); ?>
					<input type="number" name="wc_product_id" min="0" value="<?php echo esc_attr( $edit_course ? (string) $edit_course['wc_product_id'] : '0' ); ?>" />
				</label>
				<label><?php esc_html_e( 'مدت / زمان‌بندی کل', 'notan-academy' ); ?>
					<input type="text" name="duration_label" value="<?php echo esc_attr( $edit_course ? (string) $edit_course['duration_label'] : '' ); ?>" placeholder="<?php esc_attr_e( 'مثلاً ۸ هفته · ۱۶ جلسه', 'notan-academy' ); ?>" />
				</label>
				<label><?php esc_html_e( 'برنامه زمانی جلسات', 'notan-academy' ); ?>
					<input type="text" name="schedule_text" value="<?php echo esc_attr( $edit_course ? (string) $edit_course['schedule_text'] : '' ); ?>" placeholder="<?php esc_attr_e( 'مثلاً یکشنبه‌ها و سه‌شنبه‌ها ساعت ۱۹', 'notan-academy' ); ?>" />
				</label>

				<div class="notan-col-span-2 notan-media-field" data-notan-course-media>
					<span class="notan-media-field-label"><?php esc_html_e( 'تصویر دوره', 'notan-academy' ); ?></span>
					<input type="hidden" name="thumbnail_id" value="<?php echo esc_attr( (string) $edit_thumb_id ); ?>" data-notan-media-id />
					<input type="hidden" name="remove_thumbnail" value="0" data-notan-media-remove-flag />
					<div class="notan-media-picker-inner">
						<div class="notan-media-preview-box <?php echo $has_thumb ? 'has-image' : ''; ?>" data-notan-media-preview>
							<?php if ( $has_thumb ) : ?>
								<img src="<?php echo esc_url( $edit_thumb_url ); ?>" alt="<?php echo esc_attr( $edit_course ? (string) $edit_course['title'] : __( 'پیش‌نمایش تصویر دوره', 'notan-academy' ) ); ?>" />
							<?php else : ?>
								<span class="notan-media-empty-label"><?php esc_html_e( 'هنوز تصویری برای این دوره انتخاب نشده است.', 'notan-academy' ); ?></span>
							<?php endif; ?>
						</div>
						<div class="notan-media-controls">
							<div class="notan-inline-form">
								<button type="button" class="notan-btn notan-btn--ghost" data-notan-media-select>
									<?php echo $has_thumb ? esc_html__( 'تغییر تصویر', 'notan-academy' ) : esc_html__( 'انتخاب از کتابخانه رسانه', 'notan-academy' ); ?>
								</button>
								<button type="button" class="notan-btn notan-media-remove-btn" data-notan-media-remove <?php echo $has_thumb ? '' : 'style="display:none;"'; ?>>
									<?php esc_html_e( 'حذف تصویر', 'notan-academy' ); ?>
								</button>
							</div>
							<div class="notan-media-upload-row">
								<label class="notan-media-upload-label">
									<span><?php esc_html_e( 'یا آپلود مستقیم تصویر جدید (JPG، PNG، WEBP یا GIF):', 'notan-academy' ); ?></span>
									<input type="file" name="thumbnail_file" accept="image/jpeg,image/png,image/webp,image/gif" data-notan-media-file />
								</label>
							</div>
							<div class="notan-media-filename" data-notan-media-filename style="display:none;"></div>
							<div class="notan-media-error" data-notan-media-error style="display:none;" role="alert"></div>
							<p class="description notan-media-hint"><?php esc_html_e( 'تصویر انتخاب‌شده در صفحه جزئیات دوره، کاتالوگ دوره‌ها و صفحه اصلی نمایش داده می‌شود. ابعاد پیشنهادی: ۱۶:۹ (مثلاً ۱۲۰۰×۶۷۵ پیکسل).', 'notan-academy' ); ?></p>
						</div>
					</div>
				</div>

				<label class="notan-col-span-2"><?php esc_html_e( 'معرفی کوتاه', 'notan-academy' ); ?>
					<input type="text" name="short_description" value="<?php echo esc_attr( $edit_course ? (string) $edit_course['short_description'] : '' ); ?>" />
				</label>
				<label class="notan-col-span-2"><?php esc_html_e( 'توضیحات کامل و پیش‌نیازها', 'notan-academy' ); ?>
					<textarea name="description" rows="3"><?php echo esc_textarea( $edit_course ? (string) $edit_course['description'] : '' ); ?></textarea>
				</label>
				<div class="notan-col-span-2 notan-inline-form">
					<button type="submit" class="notan-btn notan-btn--primary"><?php echo $edit_course ? esc_html__( 'ذخیره تغییرات دوره', 'notan-academy' ) : esc_html__( 'ایجاد دوره بومی', 'notan-academy' ); ?></button>
					<?php if ( $edit_course ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=notan-academy-courses' ) ); ?>" class="notan-btn notan-btn--ghost"><?php esc_html_e( 'انصراف از ویرایش', 'notan-academy' ); ?></a>
					<?php else : ?>
						<button type="button" class="notan-btn notan-btn--ghost" data-notan-drawer-close="notan-drawer-course"><?php esc_html_e( 'انصراف', 'notan-academy' ); ?></button>
					<?php endif; ?>
				</div>
			</form>
			<?php
			AdminLayout::end_drawer();
		endif;
		?>

		<div class="notan-card">
			<div class="notan-toolbar">
				<h2><?php esc_html_e( 'فهرست دوره‌های آموزشی بومی', 'notan-academy' ); ?></h2>
				<form method="get" class="notan-inline-form">
					<input type="hidden" name="page" value="notan-academy-courses" />
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'جستجو در عنوان دوره...', 'notan-academy' ); ?>" />
					<select name="course_status">
						<option value=""><?php esc_html_e( 'همه وضعیت‌ها', 'notan-academy' ); ?></option>
						<?php foreach ( $statuses as $sk => $sl ) : ?>
							<option value="<?php echo esc_attr( $sk ); ?>" <?php selected( $status_filter, $sk ); ?>><?php echo esc_html( $sl ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="submit" class="notan-btn notan-btn--ghost"><?php esc_html_e( 'فیلتر', 'notan-academy' ); ?></button>
				</form>
			</div>

			<?php if ( empty( $courses['items'] ) ) : ?>
				<?php
				AdminLayout::render_empty_state(
					__( 'دوره آموزشی یافت نشد', 'notan-academy' ),
					__( 'هنوز دوره آموزشی بومی با این مشخصات ثبت نشده است.', 'notan-academy' ),
					$is_manager ? __( 'ایجاد دوره آموزشی جدید', 'notan-academy' ) : '',
					$is_manager ? 'notan-drawer-course' : ''
				);
				?>
			<?php else : ?>
				<div class="notan-table-wrap">
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'دوره', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'دسته‌بندی / نوع / سطح', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'مربی', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'جلسات / ثبت‌نام', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'وضعیت', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'عملیات', 'notan-academy' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $courses['items'] as $crs ) : ?>
								<tr>
									<td>
										<div class="notan-admin-course-thumb-wrap">
											<?php if ( ! empty( $crs['thumbnail_url'] ) ) : ?>
												<img src="<?php echo esc_url( (string) $crs['thumbnail_url'] ); ?>" alt="<?php echo esc_attr( (string) $crs['title'] ); ?>" class="notan-admin-course-thumb" />
											<?php else : ?>
												<span class="notan-admin-course-thumb notan-admin-course-thumb--empty" aria-hidden="true">NOTAN</span>
											<?php endif; ?>
											<div>
												<strong><?php echo esc_html( (string) $crs['title'] ); ?></strong><br />
												<small><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( number_format( (int) $crs['price_toman'] ) ) . ' تومان' ); ?></small>
											</div>
										</div>
									</td>
									<td>
										<?php echo esc_html( (string) $crs['category_label'] ); ?><br />
										<small><?php echo esc_html( (string) $crs['course_type_label'] . ' · ' . (string) $crs['difficulty_label'] ); ?></small>
									</td>
									<td><?php echo esc_html( '' !== (string) $crs['coach_name'] ? (string) $crs['coach_name'] : '—' ); ?></td>
									<td>
										<?php
										echo esc_html(
											Notan_Academy_Jalali::to_persian_digits(
												sprintf(
													'%d جلسه · %d / %s هنرجو',
													(int) $crs['sessions_count'],
													(int) $crs['enrolled_count'],
													(int) $crs['capacity'] > 0 ? (string) $crs['capacity'] : '∞'
												)
											)
										);
										?>
									</td>
									<td><?php echo AdminLayout::status_badge( (string) $crs['status'], (string) ( $statuses[ $crs['status'] ] ?? $crs['status'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
									<td>
										<div class="notan-inline-form">
											<a href="<?php echo esc_url( admin_url( 'admin.php?page=notan-academy-courses&course_id=' . (int) $crs['id'] ) ); ?>" class="notan-btn notan-btn--primary notan-btn--sm"><?php esc_html_e( 'سرفصل و هنرجویان', 'notan-academy' ); ?></a>
											<?php if ( $is_manager ) : ?>
												<a href="<?php echo esc_url( admin_url( 'admin.php?page=notan-academy-courses&edit_course=' . (int) $crs['id'] . '&course_id=' . (int) $crs['id'] ) ); ?>" class="notan-btn notan-btn--ghost notan-btn--sm"><?php esc_html_e( 'ویرایش', 'notan-academy' ); ?></a>
												<?php if ( 'published' !== (string) $crs['status'] ) : ?>
													<form method="post" style="display:inline;">
														<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
														<input type="hidden" name="notan_admin_op" value="publish_course_admin" />
														<input type="hidden" name="course_id" value="<?php echo esc_attr( (string) $crs['id'] ); ?>" />
														<button type="submit" class="notan-btn notan-btn--ghost notan-btn--sm"><?php esc_html_e( 'انتشار', 'notan-academy' ); ?></button>
													</form>
												<?php elseif ( 'archived' !== (string) $crs['status'] ) : ?>
													<form method="post" style="display:inline;">
														<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
														<input type="hidden" name="notan_admin_op" value="archive_course_admin" />
														<input type="hidden" name="course_id" value="<?php echo esc_attr( (string) $crs['id'] ); ?>" />
														<button type="submit" class="notan-btn notan-btn--ghost notan-btn--sm"><?php esc_html_e( 'بایگانی', 'notan-academy' ); ?></button>
													</form>
												<?php endif; ?>
												<form method="post" style="display:inline;" data-notan-confirm="<?php esc_attr_e( 'آیا از حذف این دوره آموزشی اطمینان دارید؟', 'notan-academy' ); ?>">
													<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
													<input type="hidden" name="notan_admin_op" value="delete_course_admin" />
													<input type="hidden" name="course_id" value="<?php echo esc_attr( (string) $crs['id'] ); ?>" />
													<button type="submit" class="notan-btn notan-btn--danger notan-btn--sm"><?php esc_html_e( 'حذف', 'notan-academy' ); ?></button>
												</form>
											<?php endif; ?>
										</div>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php AdminLayout::render_pagination( $paged, (int) ( $courses['total'] ?? count( $courses['items'] ) ), $per_page, $base_list_url ); ?>
			<?php endif; ?>
		</div>

		<?php if ( $selected_course ) : ?>
			<div class="notan-card">
				<h2><?php echo esc_html( sprintf( __( 'سرفصل و جلسات دوره: %s', 'notan-academy' ), (string) $selected_course['title'] ) ); ?></h2>
				<?php if ( $this->permissions->can_manage_course( null, (int) $selected_course['id'] ) ) : ?>
					<form method="post" class="notan-form-grid notan-subbox" style="margin-bottom:16px;">
						<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
						<input type="hidden" name="notan_admin_op" value="add_course_session_admin" />
						<input type="hidden" name="course_id" value="<?php echo esc_attr( (string) $selected_course['id'] ); ?>" />
						<label><?php esc_html_e( 'عنوان فصل / ماژول', 'notan-academy' ); ?><input type="text" name="module_title" value="فصل اول" required /></label>
						<label><?php esc_html_e( 'ترتیب فصل', 'notan-academy' ); ?><input type="number" name="module_order" value="1" min="1" /></label>
						<label><?php esc_html_e( 'عنوان جلسه / درس', 'notan-academy' ); ?><input type="text" name="title" required placeholder="<?php esc_attr_e( 'مثلاً جلسه ۱: اصول تنفس و فرم صحیح', 'notan-academy' ); ?>" /></label>
						<label><?php esc_html_e( 'ترتیب جلسه', 'notan-academy' ); ?><input type="number" name="session_order" value="<?php echo esc_attr( (string) ( count( (array) ( $selected_course['sessions'] ?? array() ) ) + 1 ) ); ?>" min="1" /></label>
						<label><?php esc_html_e( 'نوع ارائه', 'notan-academy' ); ?>
							<select name="delivery_mode">
								<option value="online"><?php esc_html_e( 'آنلاین', 'notan-academy' ); ?></option>
								<option value="video"><?php esc_html_e( 'ویدئو ضبط‌شده', 'notan-academy' ); ?></option>
								<option value="in_person"><?php esc_html_e( 'حضوری', 'notan-academy' ); ?></option>
								<option value="document"><?php esc_html_e( 'جزوه / فایل تمرینی', 'notan-academy' ); ?></option>
							</select>
						</label>
						<label><?php esc_html_e( 'مدت (دقیقه)', 'notan-academy' ); ?><input type="number" name="duration_minutes" value="45" min="1" /></label>
						<label><?php esc_html_e( 'لینک ویدئو (اختیاری)', 'notan-academy' ); ?><input type="text" name="video_url" placeholder="https://..." /></label>
						<div class="notan-col-span-2 notan-checks-row">
							<label><input type="checkbox" name="is_preview" value="1" /> <?php esc_html_e( 'پیش‌نمایش رایگان برای بازدیدکنندگان', 'notan-academy' ); ?></label>
						</div>
						<label class="notan-col-span-2"><?php esc_html_e( 'شرح جلسه', 'notan-academy' ); ?><textarea name="description" rows="2"></textarea></label>
						<div class="notan-col-span-2"><button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'افزودن جلسه به سرفصل', 'notan-academy' ); ?></button></div>
					</form>
				<?php endif; ?>

				<div class="notan-table-wrap" style="margin-bottom:18px;">
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'فصل / ترتیب', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'عنوان جلسه', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'نوع / مدت', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'پیش‌نمایش', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'عملیات', 'notan-academy' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php $sessions = (array) ( $selected_course['sessions'] ?? array() ); ?>
							<?php if ( empty( $sessions ) ) : ?>
								<tr><td colspan="5"><?php esc_html_e( 'هنوز جلسه‌ای برای این دوره ثبت نشده است.', 'notan-academy' ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $sessions as $ses ) : ?>
									<tr>
										<td><?php echo esc_html( (string) $ses['module_title'] . ' (#' . Notan_Academy_Jalali::to_persian_digits( (int) $ses['session_order'] ) . ')' ); ?></td>
										<td><strong><?php echo esc_html( (string) $ses['title'] ); ?></strong><?php if ( '' !== (string) $ses['description'] ) : ?><br /><small><?php echo esc_html( (string) $ses['description'] ); ?></small><?php endif; ?></td>
										<?php
										$mode_labels = array(
											'online'    => __( 'آنلاین', 'notan-academy' ),
											'video'     => __( 'ویدئو ضبط‌شده', 'notan-academy' ),
											'in_person' => __( 'حضوری', 'notan-academy' ),
											'document'  => __( 'جزوه / فایل', 'notan-academy' ),
										);
										$m_key = (string) $ses['delivery_mode'];
										?>
										<td><?php echo esc_html( ( $mode_labels[ $m_key ] ?? $m_key ) . ' · ' . Notan_Academy_Jalali::to_persian_digits( (int) $ses['duration_minutes'] ) . ' دقیقه' ); ?></td>
										<td><?php echo ! empty( $ses['is_preview'] ) ? AdminLayout::status_badge( 'ok', __( 'رایگان', 'notan-academy' ) ) : '—'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
										<td>
											<form method="post" data-notan-confirm="<?php esc_attr_e( 'آیا از حذف این جلسه از سرفصل اطمینان دارید؟', 'notan-academy' ); ?>">
												<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
												<input type="hidden" name="notan_admin_op" value="delete_course_session_admin" />
												<input type="hidden" name="session_id" value="<?php echo esc_attr( (string) $ses['id'] ); ?>" />
												<button type="submit" class="notan-btn notan-btn--danger notan-btn--sm"><?php esc_html_e( 'حذف جلسه', 'notan-academy' ); ?></button>
											</form>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>

				<h2><?php echo esc_html( sprintf( __( 'هنرجویان ثبت‌نام‌شده در دوره (%s)', 'notan-academy' ), (string) $selected_course['title'] ) ); ?></h2>
				<?php if ( $is_manager ) : ?>
					<form method="post" class="notan-inline-form" style="margin-bottom:12px;">
						<?php wp_nonce_field( 'notan_academy_admin_action' ); ?>
						<input type="hidden" name="notan_admin_op" value="enroll_course_athlete_admin" />
						<input type="hidden" name="course_id" value="<?php echo esc_attr( (string) $selected_course['id'] ); ?>" />
						<select name="athlete_user_id" required>
							<option value=""><?php esc_html_e( 'انتخاب ورزشکار برای ثبت‌نام در دوره...', 'notan-academy' ); ?></option>
							<?php if ( ! is_wp_error( $athletes ) && ! empty( $athletes['items'] ) ) : ?>
								<?php foreach ( $athletes['items'] as $ath ) : ?>
									<option value="<?php echo esc_attr( (string) $ath['user_id'] ); ?>"><?php echo esc_html( (string) $ath['display_name'] . ' (' . (string) $ath['member_code'] . ')' ); ?></option>
								<?php endforeach; ?>
							<?php endif; ?>
						</select>
						<button type="submit" class="notan-btn notan-btn--primary"><?php esc_html_e( 'ثبت‌نام در دوره', 'notan-academy' ); ?></button>
					</form>
				<?php endif; ?>

				<div class="notan-table-wrap">
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'ورزشکار', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'منبع ثبت‌نام', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'وضعیت', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'پیشرفت', 'notan-academy' ); ?></th>
								<th><?php esc_html_e( 'تاریخ ثبت‌نام', 'notan-academy' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $roster ) ) : ?>
								<tr><td colspan="5"><?php esc_html_e( 'هنوز ورزشکاری در این دوره ثبت‌نام نکرده است.', 'notan-academy' ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $roster as $enr ) : ?>
									<tr>
										<td><strong><?php echo esc_html( (string) ( $enr->display_name ?: '#' . $enr->user_id ) ); ?></strong></td>
										<?php
										$src_labels = array(
											'manual'            => __( 'ثبت دستی', 'notan-academy' ),
											'self_enroll'       => __( 'ثبت‌نام آنلاین', 'notan-academy' ),
											'woocommerce_order' => __( 'سفارش ووکامرس', 'notan-academy' ),
										);
										$src_key = (string) $enr->source;
										?>
										<td><?php echo esc_html( $src_labels[ $src_key ] ?? $src_key ); ?></td>
										<td><?php echo AdminLayout::status_badge( (string) $enr->status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
										<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) $enr->progress_percent . '٪' ) ); ?></td>
										<td><?php echo esc_html( Notan_Academy_Jalali::format_date( (string) $enr->enrolled_at ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>
		<?php endif; ?>
		<?php
		AdminLayout::end();
	}
}
