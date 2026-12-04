<?php
/**
 * Notan Theme — WordPress Administration Panel for Sports Training & Memberships
 *
 * رابط مدیریت کامل در پیشخوان وردپرس برای مدیران و مربیان مجاز:
 * ۱. مدیریت رشته‌های ورزشی (بدنسازی، آمادگی جسمانی، دو و میدانی و ...)
 * ۲. ساخت و ویرایش برنامه‌های تمرینی، برنامه‌های ماهانه، هفتگی، جلسات روزانه و جدول حرکات
 * ۳. تخصیص برنامه به ورزشکاران مشخص، تغییر تخصیص، مشاهده پیشرفت و بررسی جلسات تکمیل‌شده
 * ۴. مشاهده و پاسخ به گزارش‌های هفتگی ورزشکاران
 * ۵. تنظیم محصول ووکامرس تمدید عضویت و مدیریت وضعیت اشتراک ورزشکاران
 *
 * @package Notan
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * بررسی سطح دسترسی مجاز برای مدیریت برنامه‌های ورزشی نوتان.
 *
 * @return bool
 */
function notan_can_manage_training() {
	return current_user_can( 'edit_others_posts' ) || current_user_can( 'manage_options' );
}

/**
 * ثبت منوها و زیرمنوهای مدیریتی در پیشخوان وردپرس.
 */
function notan_register_admin_menus() {
	if ( ! notan_can_manage_training() ) {
		return;
	}

	add_menu_page(
		__( 'مدیریت ورزشی نوتان', 'notan' ),
		__( 'برنامه‌های نوتان', 'notan' ),
		'edit_others_posts',
		'notan-training-plans',
		'notan_render_admin_plans_page',
		'dashicons-awards',
		26
	);

	add_submenu_page(
		'notan-training-plans',
		__( 'رشته‌ها و برنامه‌های تمرینی', 'notan' ),
		__( 'رشته‌ها و برنامه‌ها', 'notan' ),
		'edit_others_posts',
		'notan-training-plans',
		'notan_render_admin_plans_page'
	);

	add_submenu_page(
		'notan-training-plans',
		__( 'تخصیص برنامه و پیشرفت ورزشکاران', 'notan' ),
		__( 'تخصیص و پیشرفت ورزشکاران', 'notan' ),
		'edit_others_posts',
		'notan-athlete-assignments',
		'notan_render_admin_assignments_page'
	);

	add_submenu_page(
		'notan-training-plans',
		__( 'تنظیمات عضویت و ووکامرس نوتان', 'notan' ),
		__( 'عضویت‌ها و تنظیمات', 'notan' ),
		'manage_options',
		'notan-membership-settings',
		'notan_render_admin_settings_page'
	);
}
add_action( 'admin_menu', 'notan_register_admin_menus' );

/**
 * پردازش امن درخواست‌های POST بخش رشته‌ها و برنامه‌های تمرینی.
 *
 * @return string پیام نتیجه عملیات.
 */
function notan_handle_admin_plans_actions() {
	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] || empty( $_POST['notan_admin_action'] ) ) {
		return '';
	}

	if ( ! notan_can_manage_training() ) {
		wp_die( esc_html__( 'شما مجوز دسترسی به این بخش را ندارید.', 'notan' ) );
	}

	global $wpdb;
	$action = sanitize_key( wp_unslash( $_POST['notan_admin_action'] ) );

	// ۱. افزودن رشته ورزشی
	if ( 'add_sport' === $action ) {
		check_admin_referer( 'notan_admin_plans_nonce' );
		$name = isset( $_POST['sport_name'] ) ? sanitize_text_field( wp_unslash( $_POST['sport_name'] ) ) : '';
		$desc = isset( $_POST['sport_desc'] ) ? sanitize_textarea_field( wp_unslash( $_POST['sport_desc'] ) ) : '';
		if ( ! empty( $name ) ) {
			$slug = sanitize_title( $name );
			if ( empty( $slug ) ) {
				$slug = 'sport-' . time();
			}
			$wpdb->insert(
				notan_table( 'sports' ),
				array(
					'name'        => $name,
					'slug'        => $slug . '-' . wp_rand( 10, 99 ),
					'description' => $desc,
					'sort_order'  => 0,
				),
				array( '%s', '%s', '%s', '%d' )
			);
			return __( 'رشته ورزشی جدید با موفقیت ثبت شد.', 'notan' );
		}
	}

	// ۲. حذف رشته ورزشی
	if ( 'delete_sport' === $action ) {
		check_admin_referer( 'notan_admin_plans_nonce' );
		$sport_id = isset( $_POST['sport_id'] ) ? absint( $_POST['sport_id'] ) : 0;
		if ( $sport_id > 0 ) {
			$wpdb->delete( notan_table( 'sports' ), array( 'id' => $sport_id ), array( '%d' ) );
			return __( 'رشته ورزشی حذف شد.', 'notan' );
		}
	}

	// ۳. افزودن برنامه تمرینی
	if ( 'add_plan' === $action ) {
		check_admin_referer( 'notan_admin_plans_nonce' );
		$sport_id       = isset( $_POST['sport_id'] ) ? absint( $_POST['sport_id'] ) : 0;
		$title          = isset( $_POST['plan_title'] ) ? sanitize_text_field( wp_unslash( $_POST['plan_title'] ) ) : '';
		$training_type  = isset( $_POST['training_type'] ) ? sanitize_key( wp_unslash( $_POST['training_type'] ) ) : 'online';
		$coach_name     = isset( $_POST['coach_name'] ) ? sanitize_text_field( wp_unslash( $_POST['coach_name'] ) ) : '';
		$duration_label = isset( $_POST['duration_label'] ) ? sanitize_text_field( wp_unslash( $_POST['duration_label'] ) ) : '';
		$total_sessions = isset( $_POST['total_sessions'] ) ? max( 1, absint( $_POST['total_sessions'] ) ) : 12;
		$description    = isset( $_POST['plan_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['plan_description'] ) ) : '';

		if ( ! in_array( $training_type, array( 'online', 'in-person' ), true ) ) {
			$training_type = 'online';
		}

		if ( $sport_id > 0 && ! empty( $title ) ) {
			$wpdb->insert(
				notan_table( 'training_plans' ),
				array(
					'sport_id'       => $sport_id,
					'title'          => $title,
					'training_type'  => $training_type,
					'coach_name'     => $coach_name,
					'duration_label' => $duration_label,
					'description'    => $description,
					'total_sessions' => $total_sessions,
					'status'         => 'active',
				),
				array( '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s' )
			);
			return __( 'برنامه تمرینی جدید ایجاد شد. اکنون می‌توانید ماه‌ها، هفته‌ها و جلسات آن را اضافه کنید.', 'notan' );
		}
	}

	// ۴. حذف برنامه تمرینی و زیرمجموعه‌های آن
	if ( 'delete_plan' === $action ) {
		check_admin_referer( 'notan_admin_plans_nonce' );
		$plan_id = isset( $_POST['plan_id'] ) ? absint( $_POST['plan_id'] ) : 0;
		if ( $plan_id > 0 ) {
			$month_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . notan_table( 'plan_months' ) . ' WHERE plan_id = %d', $plan_id ) );
			if ( ! empty( $month_ids ) ) {
				foreach ( $month_ids as $mid ) {
					$week_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . notan_table( 'plan_weeks' ) . ' WHERE month_id = %d', (int) $mid ) );
					if ( ! empty( $week_ids ) ) {
						foreach ( $week_ids as $wid ) {
							$wpdb->delete( notan_table( 'plan_sessions' ), array( 'week_id' => (int) $wid ), array( '%d' ) );
						}
					}
					$wpdb->delete( notan_table( 'plan_weeks' ), array( 'month_id' => (int) $mid ), array( '%d' ) );
				}
			}
			$wpdb->delete( notan_table( 'plan_months' ), array( 'plan_id' => $plan_id ), array( '%d' ) );
			$wpdb->delete( notan_table( 'training_plans' ), array( 'id' => $plan_id ), array( '%d' ) );
			return __( 'برنامه تمرینی و زیرمجموعه‌های آن حذف شد.', 'notan' );
		}
	}

	// ۵. افزودن ماه به برنامه
	if ( 'add_month' === $action ) {
		check_admin_referer( 'notan_admin_plans_nonce' );
		$plan_id      = isset( $_POST['plan_id'] ) ? absint( $_POST['plan_id'] ) : 0;
		$month_number = isset( $_POST['month_number'] ) ? max( 1, absint( $_POST['month_number'] ) ) : 1;
		$month_title  = isset( $_POST['month_title'] ) ? sanitize_text_field( wp_unslash( $_POST['month_title'] ) ) : '';
		$month_focus  = isset( $_POST['month_focus'] ) ? sanitize_text_field( wp_unslash( $_POST['month_focus'] ) ) : '';
		if ( $plan_id > 0 && ! empty( $month_title ) ) {
			$wpdb->insert(
				notan_table( 'plan_months' ),
				array(
					'plan_id'      => $plan_id,
					'month_number' => $month_number,
					'title'        => $month_title,
					'focus'        => $month_focus,
					'sort_order'   => $month_number,
				),
				array( '%d', '%d', '%s', '%s', '%d' )
			);
			return __( 'برنامه ماهانه جدید اضافه شد.', 'notan' );
		}
	}

	// ۶. افزودن هفته به ماه
	if ( 'add_week' === $action ) {
		check_admin_referer( 'notan_admin_plans_nonce' );
		$month_id    = isset( $_POST['month_id'] ) ? absint( $_POST['month_id'] ) : 0;
		$week_number = isset( $_POST['week_number'] ) ? max( 1, absint( $_POST['week_number'] ) ) : 1;
		$week_title  = isset( $_POST['week_title'] ) ? sanitize_text_field( wp_unslash( $_POST['week_title'] ) ) : '';
		$week_focus  = isset( $_POST['week_focus'] ) ? sanitize_text_field( wp_unslash( $_POST['week_focus'] ) ) : '';
		if ( $month_id > 0 && ! empty( $week_title ) ) {
			$wpdb->insert(
				notan_table( 'plan_weeks' ),
				array(
					'month_id'    => $month_id,
					'week_number' => $week_number,
					'title'       => $week_title,
					'focus'       => $week_focus,
					'sort_order'  => $week_number,
				),
				array( '%d', '%d', '%s', '%s', '%d' )
			);
			return __( 'هفته تمرینی جدید اضافه شد.', 'notan' );
		}
	}

	// ۷. افزودن جلسه روزانه همراه با حرکات و ست/تکرار
	if ( 'add_session' === $action ) {
		check_admin_referer( 'notan_admin_plans_nonce' );
		$week_id          = isset( $_POST['week_id'] ) ? absint( $_POST['week_id'] ) : 0;
		$day_number       = isset( $_POST['day_number'] ) ? max( 1, absint( $_POST['day_number'] ) ) : 1;
		$day_label        = isset( $_POST['day_label'] ) ? sanitize_text_field( wp_unslash( $_POST['day_label'] ) ) : '';
		$title            = isset( $_POST['session_title'] ) ? sanitize_text_field( wp_unslash( $_POST['session_title'] ) ) : '';
		$training_type    = isset( $_POST['session_type'] ) ? sanitize_text_field( wp_unslash( $_POST['session_type'] ) ) : '';
		$duration_minutes = isset( $_POST['duration_minutes'] ) ? max( 5, absint( $_POST['duration_minutes'] ) ) : 60;
		$description      = isset( $_POST['session_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['session_description'] ) ) : '';
		$notes            = isset( $_POST['session_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['session_notes'] ) ) : '';
		$video_url        = isset( $_POST['video_url'] ) ? esc_url_raw( wp_unslash( $_POST['video_url'] ) ) : '';
		$image_url        = isset( $_POST['image_url'] ) ? esc_url_raw( wp_unslash( $_POST['image_url'] ) ) : '';
		$audio_url        = isset( $_POST['audio_url'] ) ? esc_url_raw( wp_unslash( $_POST['audio_url'] ) ) : '';

		// پردازش آرایه حرکات از فرم داینامیک
		$ex_names        = isset( $_POST['ex_name'] ) && is_array( $_POST['ex_name'] ) ? wp_unslash( $_POST['ex_name'] ) : array();
		$ex_sets         = isset( $_POST['ex_sets'] ) && is_array( $_POST['ex_sets'] ) ? wp_unslash( $_POST['ex_sets'] ) : array();
		$ex_reps         = isset( $_POST['ex_reps'] ) && is_array( $_POST['ex_reps'] ) ? wp_unslash( $_POST['ex_reps'] ) : array();
		$ex_rest         = isset( $_POST['ex_rest'] ) && is_array( $_POST['ex_rest'] ) ? wp_unslash( $_POST['ex_rest'] ) : array();
		$ex_instructions = isset( $_POST['ex_instructions'] ) && is_array( $_POST['ex_instructions'] ) ? wp_unslash( $_POST['ex_instructions'] ) : array();

		$exercises = array();
		foreach ( $ex_names as $idx => $raw_name ) {
			$clean_name = sanitize_text_field( $raw_name );
			if ( empty( $clean_name ) ) {
				continue;
			}
			$exercises[] = array(
				'name'         => $clean_name,
				'sets'         => isset( $ex_sets[ $idx ] ) ? sanitize_text_field( $ex_sets[ $idx ] ) : '',
				'reps'         => isset( $ex_reps[ $idx ] ) ? sanitize_text_field( $ex_reps[ $idx ] ) : '',
				'rest'         => isset( $ex_rest[ $idx ] ) ? sanitize_text_field( $ex_rest[ $idx ] ) : '',
				'instructions' => isset( $ex_instructions[ $idx ] ) ? sanitize_text_field( $ex_instructions[ $idx ] ) : '',
			);
		}

		if ( $week_id > 0 && ! empty( $title ) ) {
			$wpdb->insert(
				notan_table( 'plan_sessions' ),
				array(
					'week_id'          => $week_id,
					'day_number'       => $day_number,
					'day_label'        => $day_label ? $day_label : sprintf( 'روز %d', $day_number ),
					'title'            => $title,
					'training_type'    => $training_type,
					'duration_minutes' => $duration_minutes,
					'description'      => $description,
					'notes'            => $notes,
					'exercises_json'   => wp_json_encode( $exercises, JSON_UNESCAPED_UNICODE ),
					'video_url'        => $video_url,
					'audio_url'        => $audio_url,
					'image_url'        => $image_url,
					'sort_order'       => $day_number,
				),
				array( '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d' )
			);
			return __( 'جلسه تمرینی روزانه همراه با حرکات ثبت شد.', 'notan' );
		}
	}

	// ۸. حذف جلسه روزانه
	if ( 'delete_session' === $action ) {
		check_admin_referer( 'notan_admin_plans_nonce' );
		$session_id = isset( $_POST['session_id'] ) ? absint( $_POST['session_id'] ) : 0;
		if ( $session_id > 0 ) {
			$wpdb->delete( notan_table( 'plan_sessions' ), array( 'id' => $session_id ), array( '%d' ) );
			return __( 'جلسه تمرینی حذف شد.', 'notan' );
		}
	}

	return '';
}

/**
 * رندر صفحه مدیریت رشته‌ها و برنامه‌های تمرینی (WP-Admin).
 */
function notan_render_admin_plans_page() {
	if ( ! notan_can_manage_training() ) {
		return;
	}

	global $wpdb;
	$notice          = notan_handle_admin_plans_actions();
	$sports          = notan_get_all_sports();
	$plans_t         = notan_table( 'training_plans' );
	$sports_t        = notan_table( 'sports' );
	$plans           = $wpdb->get_results( "SELECT p.*, s.name AS sport_name FROM {$plans_t} p LEFT JOIN {$sports_t} s ON p.sport_id = s.id ORDER BY p.id DESC" );
	$selected_plan_id = isset( $_GET['edit_plan'] ) ? absint( $_GET['edit_plan'] ) : ( ! empty( $plans ) ? (int) $plans[0]->id : 0 );
	$selected_plan    = null;

	foreach ( $plans as $p ) {
		if ( (int) $p->id === $selected_plan_id ) {
			$selected_plan = $p;
			break;
		}
	}

	$hierarchy = $selected_plan ? notan_get_plan_hierarchy( $selected_plan->id, 0, 0 ) : array();
	?>
	<div class="wrap" dir="rtl">
		<h1><?php esc_html_e( 'مدیریت رشته‌ها و برنامه‌های تمرینی نوتان (NOTAN)', 'notan' ); ?></h1>

		<?php if ( ! empty( $notice ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
		<?php endif; ?>

		<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 20px; margin-top: 20px;">
			<!-- ستون ۱: مدیریت رشته‌های ورزشی -->
			<div class="card" style="max-width:none; padding: 16px;">
				<h2><?php esc_html_e( '۱. رشته‌های ورزشی', 'notan' ); ?></h2>
				<form method="post" style="margin-bottom: 16px;">
					<?php wp_nonce_field( 'notan_admin_plans_nonce' ); ?>
					<input type="hidden" name="notan_admin_action" value="add_sport" />
					<p>
						<label><strong><?php esc_html_e( 'نام رشته (مثلاً: بدنسازی، دو و میدانی، آمادگی جسمانی)', 'notan' ); ?></strong></label><br />
						<input type="text" name="sport_name" class="regular-text" style="width:100%;" required />
					</p>
					<p>
						<label><?php esc_html_e( 'توضیح کوتاه (اختیاری)', 'notan' ); ?></label><br />
						<input type="text" name="sport_desc" class="regular-text" style="width:100%;" />
					</p>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'افزودن رشته ورزشی', 'notan' ); ?></button>
				</form>

				<?php if ( ! empty( $sports ) ) : ?>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'نام رشته', 'notan' ); ?></th>
								<th><?php esc_html_e( 'عملیات', 'notan' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $sports as $sp ) : ?>
								<tr>
									<td><strong><?php echo esc_html( $sp->name ); ?></strong></td>
									<td>
										<form method="post" style="display:inline;" onsubmit="return confirm('آیا از حذف این رشته مطمئن هستید؟');">
											<?php wp_nonce_field( 'notan_admin_plans_nonce' ); ?>
											<input type="hidden" name="notan_admin_action" value="delete_sport" />
											<input type="hidden" name="sport_id" value="<?php echo esc_attr( $sp->id ); ?>" />
											<button type="submit" class="button button-small button-link-delete"><?php esc_html_e( 'حذف', 'notan' ); ?></button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>

			<!-- ستون ۲: ایجاد برنامه تمرینی جدید -->
			<div class="card" style="max-width:none; padding: 16px;">
				<h2><?php esc_html_e( '۲. ایجاد برنامه تمرینی جدید', 'notan' ); ?></h2>
				<?php if ( empty( $sports ) ) : ?>
					<p style="color:#b91c1c;"><?php esc_html_e( 'ابتدا حداقل یک رشته ورزشی در کارت مجاور ثبت کنید.', 'notan' ); ?></p>
				<?php else : ?>
					<form method="post">
						<?php wp_nonce_field( 'notan_admin_plans_nonce' ); ?>
						<input type="hidden" name="notan_admin_action" value="add_plan" />
						<p>
							<label><strong><?php esc_html_e( 'رشته ورزشی:', 'notan' ); ?></strong></label><br />
							<select name="sport_id" style="width:100%;" required>
								<?php foreach ( $sports as $sp ) : ?>
									<option value="<?php echo esc_attr( $sp->id ); ?>"><?php echo esc_html( $sp->name ); ?></option>
								<?php endforeach; ?>
							</select>
						</p>
						<p>
							<label><strong><?php esc_html_e( 'عنوان برنامه تمرینی:', 'notan' ); ?></strong></label><br />
							<input type="text" name="plan_title" placeholder="مثلاً: برنامه ۳ ماهه قدرت و هایپرتروفی" style="width:100%;" required />
						</p>
						<p>
							<label><strong><?php esc_html_e( 'نوع برنامه:', 'notan' ); ?></strong></label><br />
							<select name="training_type" style="width:100%;">
								<option value="online"><?php esc_html_e( 'برنامه آنلاین (ماه/هفته/جلسه روزانه)', 'notan' ); ?></option>
								<option value="in-person"><?php esc_html_e( 'دوره حضوری (تعداد جلسات باشگاهی)', 'notan' ); ?></option>
							</select>
						</p>
						<p>
							<label><strong><?php esc_html_e( 'نام مربی پیش‌فرض:', 'notan' ); ?></strong></label><br />
							<input type="text" name="coach_name" placeholder="مثلاً: مربی سهراب کریمی" style="width:100%;" />
						</p>
						<p>
							<label><?php esc_html_e( 'تعداد جلسات پیش‌فرض (برای حضوری) / برچسب مدت:', 'notan' ); ?></label><br />
							<input type="number" name="total_sessions" value="12" min="1" style="width:90px;" />
							<input type="text" name="duration_label" placeholder="مثلاً: ۱۲ هفته" style="width:calc(100% - 100px);" />
						</p>
						<p>
							<label><?php esc_html_e( 'توضیحات برنامه:', 'notan' ); ?></label><br />
							<textarea name="plan_description" rows="2" style="width:100%;"></textarea>
						</p>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'ساخت برنامه تمرینی', 'notan' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
		</div>

		<!-- فهرست برنامه‌ها و انتخاب برای ویرایش ساختار -->
		<div class="card" style="max-width:none; padding: 16px; margin-top: 20px;">
			<h2><?php esc_html_e( '۳. فهرست برنامه‌های تمرینی', 'notan' ); ?></h2>
			<?php if ( empty( $plans ) ) : ?>
				<p><?php esc_html_e( 'هنوز برنامه‌ای ساخته نشده است.', 'notan' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'عنوان برنامه', 'notan' ); ?></th>
							<th><?php esc_html_e( 'رشته', 'notan' ); ?></th>
							<th><?php esc_html_e( 'نوع', 'notan' ); ?></th>
							<th><?php esc_html_e( 'مربی', 'notan' ); ?></th>
							<th><?php esc_html_e( 'مدیریت ساختار', 'notan' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $plans as $pl ) : ?>
							<tr>
								<td><strong><?php echo esc_html( $pl->title ); ?></strong></td>
								<td><?php echo esc_html( $pl->sport_name ); ?></td>
								<td><?php echo ( 'in-person' === $pl->training_type ) ? esc_html__( 'حضوری', 'notan' ) : esc_html__( 'آنلاین', 'notan' ); ?></td>
								<td><?php echo esc_html( $pl->coach_name ); ?></td>
								<td>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=notan-training-plans&edit_plan=' . (int) $pl->id ) ); ?>" class="button button-small <?php echo ( $selected_plan && (int) $selected_plan->id === (int) $pl->id ) ? 'button-primary' : ''; ?>">
										<?php esc_html_e( 'مدیریت ماه، هفته و جلسات', 'notan' ); ?>
									</a>
									<form method="post" style="display:inline;" onsubmit="return confirm('حذف برنامه تمام ماه‌ها و جلسات آن را پاک می‌کند. مطمئن هستید؟');">
										<?php wp_nonce_field( 'notan_admin_plans_nonce' ); ?>
										<input type="hidden" name="notan_admin_action" value="delete_plan" />
										<input type="hidden" name="plan_id" value="<?php echo esc_attr( $pl->id ); ?>" />
										<button type="submit" class="button button-small button-link-delete"><?php esc_html_e( 'حذف', 'notan' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>

		<!-- مدیریت ساختار برنامه انتخاب‌شده: ماه ← هفته ← جلسه روزانه + حرکات -->
		<?php if ( $selected_plan ) : ?>
			<div class="card" style="max-width:none; padding: 20px; margin-top: 20px;">
				<h2>
					<?php echo esc_html( sprintf( '۴. ساختار برنامه: %s (%s)', $selected_plan->title, $selected_plan->sport_name ) ); ?>
				</h2>

				<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; margin-bottom: 24px; background:#f8fafc; padding:16px; border:1px solid #e2e8f0; border-radius:8px;">
					<!-- افزودن ماه -->
					<form method="post">
						<?php wp_nonce_field( 'notan_admin_plans_nonce' ); ?>
						<input type="hidden" name="notan_admin_action" value="add_month" />
						<input type="hidden" name="plan_id" value="<?php echo esc_attr( $selected_plan->id ); ?>" />
						<h3><?php esc_html_e( 'افزودن ماه جدید', 'notan' ); ?></h3>
						<p>
							<label><?php esc_html_e( 'شماره ماه:', 'notan' ); ?></label>
							<input type="number" name="month_number" value="<?php echo esc_attr( count( $hierarchy ) + 1 ); ?>" min="1" style="width:70px;" />
						</p>
						<p>
							<input type="text" name="month_title" placeholder="مثلاً: ماه اول: قدرت و استقامت پایه" style="width:100%;" required />
						</p>
						<p>
							<input type="text" name="month_focus" placeholder="تمرکز ماه (اختیاری)" style="width:100%;" />
						</p>
						<button type="submit" class="button button-secondary"><?php esc_html_e( 'افزودن ماه', 'notan' ); ?></button>
					</form>

					<!-- افزودن هفته -->
					<?php if ( ! empty( $hierarchy ) ) : ?>
						<form method="post">
							<?php wp_nonce_field( 'notan_admin_plans_nonce' ); ?>
							<input type="hidden" name="notan_admin_action" value="add_week" />
							<h3><?php esc_html_e( 'افزودن هفته به ماه', 'notan' ); ?></h3>
							<p>
								<select name="month_id" style="width:100%;" required>
									<?php foreach ( $hierarchy as $m ) : ?>
										<option value="<?php echo esc_attr( $m['id'] ); ?>"><?php echo esc_html( $m['title'] ); ?></option>
									<?php endforeach; ?>
								</select>
							</p>
							<p>
								<label><?php esc_html_e( 'شماره هفته:', 'notan' ); ?></label>
								<input type="number" name="week_number" value="1" min="1" style="width:70px;" />
							</p>
							<p>
								<input type="text" name="week_title" placeholder="مثلاً: هفته ۱" style="width:100%;" required />
							</p>
							<p>
								<input type="text" name="week_focus" placeholder="تمرکز هفته (مثلاً: تکنیک و فرم پایه)" style="width:100%;" />
							</p>
							<button type="submit" class="button button-secondary"><?php esc_html_e( 'افزودن هفته', 'notan' ); ?></button>
						</form>
					<?php endif; ?>
				</div>

				<!-- افزودن جلسه روزانه + جدول حرکات -->
				<?php
				$all_weeks = array();
				foreach ( $hierarchy as $m ) {
					foreach ( $m['weeks'] as $w ) {
						$all_weeks[] = array(
							'id'    => $w['id'],
							'label' => $m['title'] . ' — ' . $w['title'],
						);
					}
				}
				?>
				<?php if ( ! empty( $all_weeks ) ) : ?>
					<form method="post" style="background:#ffffff; border:1px solid #cbd5e1; border-radius:8px; padding:16px; margin-bottom:24px;">
						<?php wp_nonce_field( 'notan_admin_plans_nonce' ); ?>
						<input type="hidden" name="notan_admin_action" value="add_session" />
						<h3><?php esc_html_e( 'افزودن جلسه تمرینی روزانه و حرکات', 'notan' ); ?></h3>
						<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:12px;">
							<p>
								<label><strong><?php esc_html_e( 'انتخاب هفته:', 'notan' ); ?></strong></label><br />
								<select name="week_id" style="width:100%;" required>
									<?php foreach ( $all_weeks as $wk ) : ?>
										<option value="<?php echo esc_attr( $wk['id'] ); ?>"><?php echo esc_html( $wk['label'] ); ?></option>
									<?php endforeach; ?>
								</select>
							</p>
							<p>
								<label><strong><?php esc_html_e( 'شماره روز / عنوان کوتاه:', 'notan' ); ?></strong></label><br />
								<input type="number" name="day_number" value="1" min="1" style="width:65px;" />
								<input type="text" name="day_label" placeholder="روز ۱" style="width:calc(100% - 75px);" />
							</p>
							<p>
								<label><strong><?php esc_html_e( 'عنوان جلسه:', 'notan' ); ?></strong></label><br />
								<input type="text" name="session_title" placeholder="مثلاً: بالاتنه قدرتی و پرس" style="width:100%;" required />
							</p>
							<p>
								<label><strong><?php esc_html_e( 'نوع تمرین و مدت (دقیقه):', 'notan' ); ?></strong></label><br />
								<input type="text" name="session_type" placeholder="قدرتی / اینتروال" style="width:calc(100% - 85px);" />
								<input type="number" name="duration_minutes" value="60" min="5" style="width:75px;" />
							</p>
						</div>

						<div style="display:grid; grid-template-columns: 1fr 1fr; gap:12px;">
							<p>
								<label><?php esc_html_e( 'توضیحات جلسه:', 'notan' ); ?></label><br />
								<textarea name="session_description" rows="2" style="width:100%;"></textarea>
							</p>
							<p>
								<label><?php esc_html_e( 'یادداشت‌ها و نکات مربی:', 'notan' ); ?></label><br />
								<textarea name="session_notes" rows="2" style="width:100%;"></textarea>
							</p>
						</div>

						<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:12px;">
							<p>
								<label><?php esc_html_e( 'لینک ویدئو (MP4 اختیاری):', 'notan' ); ?></label><br />
								<input type="url" name="video_url" style="width:100%;" />
							</p>
							<p>
								<label><?php esc_html_e( 'لینک تصویر راهنما (اختیاری):', 'notan' ); ?></label><br />
								<input type="url" name="image_url" style="width:100%;" />
							</p>
							<p>
								<label><?php esc_html_e( 'لینک فایل صوتی (اختیاری):', 'notan' ); ?></label><br />
								<input type="url" name="audio_url" style="width:100%;" />
							</p>
						</div>

						<h4><?php esc_html_e( 'حرکات جلسه تمرینی', 'notan' ); ?></h4>
						<table class="widefat" id="notan-exercises-repeater" style="margin-bottom:10px;">
							<thead>
								<tr>
									<th><?php esc_html_e( 'نام حرکت', 'notan' ); ?></th>
									<th><?php esc_html_e( 'ست', 'notan' ); ?></th>
									<th><?php esc_html_e( 'تکرار / مسافت', 'notan' ); ?></th>
									<th><?php esc_html_e( 'استراحت', 'notan' ); ?></th>
									<th><?php esc_html_e( 'دستورالعمل اجرا', 'notan' ); ?></th>
									<th></th>
								</tr>
							</thead>
							<tbody>
								<tr>
									<td><input type="text" name="ex_name[]" placeholder="اسکوات هالتر" style="width:100%;" /></td>
									<td><input type="text" name="ex_sets[]" placeholder="۴" style="width:70px;" /></td>
									<td><input type="text" name="ex_reps[]" placeholder="۸ تا ۱۰" style="width:90px;" /></td>
									<td><input type="text" name="ex_rest[]" placeholder="۹۰ ثانیه" style="width:90px;" /></td>
									<td><input type="text" name="ex_instructions[]" placeholder="کنترل فاز منفی ۳ ثانیه" style="width:100%;" /></td>
									<td><button type="button" class="button button-small" onclick="this.closest('tr').remove();">×</button></td>
								</tr>
							</tbody>
						</table>
						<p>
							<button type="button" class="button button-secondary" id="notan-add-ex-row"><?php esc_html_e( '+ افزودن حرکت جدید', 'notan' ); ?></button>
							<button type="submit" class="button button-primary"><?php esc_html_e( 'ذخیره جلسه تمرینی', 'notan' ); ?></button>
						</p>
					</form>
					<script>
						document.getElementById('notan-add-ex-row')?.addEventListener('click', function () {
							var tbody = document.querySelector('#notan-exercises-repeater tbody');
							if (!tbody) return;
							var tr = document.createElement('tr');
							tr.innerHTML = '<td><input type="text" name="ex_name[]" style="width:100%;" /></td>' +
								'<td><input type="text" name="ex_sets[]" style="width:70px;" /></td>' +
								'<td><input type="text" name="ex_reps[]" style="width:90px;" /></td>' +
								'<td><input type="text" name="ex_rest[]" style="width:90px;" /></td>' +
								'<td><input type="text" name="ex_instructions[]" style="width:100%;" /></td>' +
								'<td><button type="button" class="button button-small" onclick="this.closest(\'tr\').remove();">×</button></td>';
							tbody.appendChild(tr);
						});
					</script>
				<?php endif; ?>

				<!-- نمایش درختی ساختار ماه / هفته / جلسات ثبت‌شده -->
				<?php if ( ! empty( $hierarchy ) ) : ?>
					<h3><?php esc_html_e( 'پیش‌نمایش ساختار ثبت‌شده برنامه', 'notan' ); ?></h3>
					<?php foreach ( $hierarchy as $m ) : ?>
						<div style="border:1px solid #e2e8f0; border-radius:8px; padding:12px; margin-bottom:12px; background:#f8fafc;">
							<strong><?php echo esc_html( $m['title'] ); ?></strong>
							<?php if ( ! empty( $m['focus'] ) ) : ?>
								<span style="color:#475569;">(<?php echo esc_html( $m['focus'] ); ?>)</span>
							<?php endif; ?>

							<?php foreach ( $m['weeks'] as $w ) : ?>
								<div style="margin:10px 18px 0 0; padding:10px; background:#fff; border:1px solid #e2e8f0; border-radius:6px;">
									<strong><?php echo esc_html( $w['title'] ); ?></strong>
									<?php if ( ! empty( $w['focus'] ) ) : ?>
										<span style="color:#16a34a;">— <?php echo esc_html( $w['focus'] ); ?></span>
									<?php endif; ?>
									<?php if ( ! empty( $w['sessions'] ) ) : ?>
										<ul style="margin:8px 0 0; padding-right:16px;">
											<?php foreach ( $w['sessions'] as $s ) : ?>
												<li style="margin-bottom:6px;">
													<strong><?php echo esc_html( $s['day_label'] . ': ' . $s['title'] ); ?></strong>
													(<?php echo esc_html( count( $s['exercises'] ) ); ?> حرکت · <?php echo esc_html( $s['duration_minutes'] ); ?> دقیقه)
													<form method="post" style="display:inline; margin-right:8px;" onsubmit="return confirm('جلسه حذف شود؟');">
														<?php wp_nonce_field( 'notan_admin_plans_nonce' ); ?>
														<input type="hidden" name="notan_admin_action" value="delete_session" />
														<input type="hidden" name="session_id" value="<?php echo esc_attr( $s['id'] ); ?>" />
														<button type="submit" class="button-link-delete" style="cursor:pointer; border:none; background:none; color:#b91c1c;"><?php esc_html_e( 'حذف جلسه', 'notan' ); ?></button>
													</form>
												</li>
											<?php endforeach; ?>
										</ul>
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * پردازش عملیات تخصیص برنامه، پاسخ به گزارش هفتگی و حذف تخصیص.
 *
 * @return string
 */
function notan_handle_admin_assignments_actions() {
	if ( 'POST' !== $_SERVER['REQUEST_METHOD'] || empty( $_POST['notan_assign_action'] ) ) {
		return '';
	}

	if ( ! notan_can_manage_training() ) {
		wp_die( esc_html__( 'دسترسی غیرمجاز.', 'notan' ) );
	}

	global $wpdb;
	$action   = sanitize_key( wp_unslash( $_POST['notan_assign_action'] ) );
	$assign_t = notan_table( 'athlete_assignments' );
	$plans_t  = notan_table( 'training_plans' );

	if ( 'assign_plan' === $action ) {
		check_admin_referer( 'notan_admin_assign_nonce' );
		$user_id        = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		$plan_id        = isset( $_POST['plan_id'] ) ? absint( $_POST['plan_id'] ) : 0;
		$coach_id       = isset( $_POST['coach_id'] ) ? absint( $_POST['coach_id'] ) : 0;
		$total_sessions = isset( $_POST['total_sessions'] ) ? max( 1, absint( $_POST['total_sessions'] ) ) : 12;
		$schedule_text  = isset( $_POST['schedule_text'] ) ? sanitize_text_field( wp_unslash( $_POST['schedule_text'] ) ) : '';

		$plan = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$plans_t} WHERE id = %d LIMIT 1", $plan_id ) );
		if ( $user_id > 0 && $plan ) {
			$wpdb->insert(
				$assign_t,
				array(
					'user_id'            => $user_id,
					'plan_id'            => $plan_id,
					'sport_id'           => (int) $plan->sport_id,
					'training_type'      => $plan->training_type,
					'coach_id'           => $coach_id,
					'total_sessions'     => $total_sessions,
					'remaining_sessions' => $total_sessions,
					'schedule_text'      => $schedule_text,
					'status'             => 'active',
					'assigned_by'        => get_current_user_id(),
					'assigned_at'        => current_time( 'mysql' ),
				),
				array( '%d', '%d', '%d', '%s', '%d', '%d', '%d', '%s', '%s', '%d', '%s' )
			);
			return __( 'برنامه تمرینی با موفقیت به ورزشکار تخصیص داده شد.', 'notan' );
		}
	}

	if ( 'update_assignment' === $action ) {
		check_admin_referer( 'notan_admin_assign_nonce' );
		$assignment_id = isset( $_POST['assignment_id'] ) ? absint( $_POST['assignment_id'] ) : 0;
		$status        = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'active';
		$remaining     = isset( $_POST['remaining_sessions'] ) ? max( 0, absint( $_POST['remaining_sessions'] ) ) : 0;
		if ( ! in_array( $status, array( 'active', 'paused', 'completed' ), true ) ) {
			$status = 'active';
		}
		if ( $assignment_id > 0 ) {
			$wpdb->update(
				$assign_t,
				array(
					'status'             => $status,
					'remaining_sessions' => $remaining,
				),
				array( 'id' => $assignment_id ),
				array( '%s', '%d' ),
				array( '%d' )
			);
			return __( 'وضعیت تخصیص برنامه به‌روزرسانی شد.', 'notan' );
		}
	}

	if ( 'reply_report' === $action ) {
		check_admin_referer( 'notan_admin_assign_nonce' );
		$report_id = isset( $_POST['report_id'] ) ? absint( $_POST['report_id'] ) : 0;
		$reply     = isset( $_POST['coach_reply'] ) ? sanitize_textarea_field( wp_unslash( $_POST['coach_reply'] ) ) : '';
		if ( $report_id > 0 ) {
			$wpdb->update(
				notan_table( 'weekly_reports' ),
				array( 'coach_reply' => $reply ),
				array( 'id' => $report_id ),
				array( '%s' ),
				array( '%d' )
			);
			return __( 'پاسخ مربی برای گزارش هفتگی ثبت شد.', 'notan' );
		}
	}

	return '';
}

/**
 * رندر صفحه تخصیص برنامه به ورزشکاران، مشاهده پیشرفت و گزارش‌ها.
 */
function notan_render_admin_assignments_page() {
	if ( ! notan_can_manage_training() ) {
		return;
	}

	global $wpdb;
	$notice   = notan_handle_admin_assignments_actions();
	$users    = get_users( array( 'orderby' => 'display_name', 'number' => 200 ) );
	$trainers = get_posts( array( 'post_type' => 'trainer', 'posts_per_page' => 100, 'post_status' => 'publish' ) );
	$plans_t  = notan_table( 'training_plans' );
	$sports_t = notan_table( 'sports' );
	$assign_t = notan_table( 'athlete_assignments' );
	$prog_t   = notan_table( 'session_progress' );
	$sess_t   = notan_table( 'plan_sessions' );
	$week_t   = notan_table( 'plan_weeks' );
	$month_t  = notan_table( 'plan_months' );

	$plans = $wpdb->get_results( "SELECT p.*, s.name AS sport_name FROM {$plans_t} p LEFT JOIN {$sports_t} s ON p.sport_id = s.id ORDER BY p.id DESC" );
	$assignments = $wpdb->get_results(
		"SELECT a.*, p.title AS plan_title, s.name AS sport_name
		 FROM {$assign_t} a
		 LEFT JOIN {$plans_t} p ON a.plan_id = p.id
		 LEFT JOIN {$sports_t} s ON a.sport_id = s.id
		 ORDER BY a.id DESC
		 LIMIT 100"
	);

	$reports = $wpdb->get_results(
		"SELECT r.*, w.title AS week_title
		 FROM " . notan_table( 'weekly_reports' ) . " r
		 LEFT JOIN {$week_t} w ON r.week_id = w.id
		 ORDER BY r.id DESC
		 LIMIT 40"
	);
	?>
	<div class="wrap" dir="rtl">
		<h1><?php esc_html_e( 'تخصیص برنامه و پایش پیشرفت ورزشکاران', 'notan' ); ?></h1>

		<?php if ( ! empty( $notice ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
		<?php endif; ?>

		<div class="card" style="max-width:none; padding: 16px; margin-top: 16px;">
			<h2><?php esc_html_e( 'تخصیص برنامه جدید به ورزشکار', 'notan' ); ?></h2>
			<?php if ( empty( $plans ) ) : ?>
				<p><?php esc_html_e( 'ابتدا از بخش «رشته‌ها و برنامه‌ها» حداقل یک برنامه بسازید.', 'notan' ); ?></p>
			<?php else : ?>
				<form method="post" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; align-items:end;">
					<?php wp_nonce_field( 'notan_admin_assign_nonce' ); ?>
					<input type="hidden" name="notan_assign_action" value="assign_plan" />
					<p>
						<label><strong><?php esc_html_e( 'ورزشکار:', 'notan' ); ?></strong></label><br />
						<select name="user_id" style="width:100%;" required>
							<?php foreach ( $users as $u ) : ?>
								<option value="<?php echo esc_attr( $u->ID ); ?>">
									<?php echo esc_html( $u->display_name . ' (' . $u->user_email . ')' ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</p>
					<p>
						<label><strong><?php esc_html_e( 'برنامه تمرینی:', 'notan' ); ?></strong></label><br />
						<select name="plan_id" style="width:100%;" required>
							<?php foreach ( $plans as $pl ) : ?>
								<option value="<?php echo esc_attr( $pl->id ); ?>">
									<?php echo esc_html( $pl->title . ' — ' . $pl->sport_name . ' (' . ( 'in-person' === $pl->training_type ? 'حضوری' : 'آنلاین' ) . ')' ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</p>
					<p>
						<label><strong><?php esc_html_e( 'مربی مسئول (اختیاری):', 'notan' ); ?></strong></label><br />
						<select name="coach_id" style="width:100%;">
							<option value="0"><?php esc_html_e( 'مربی پیش‌فرض برنامه', 'notan' ); ?></option>
							<?php foreach ( $trainers as $tr ) : ?>
								<option value="<?php echo esc_attr( $tr->ID ); ?>"><?php echo esc_html( $tr->post_title ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p>
						<label><strong><?php esc_html_e( 'تعداد جلسات (برای حضوری):', 'notan' ); ?></strong></label><br />
						<input type="number" name="total_sessions" value="12" min="1" style="width:100%;" />
					</p>
					<p>
						<label><strong><?php esc_html_e( 'زمان‌بندی (مثلاً زوج ۱۸ تا ۲۰):', 'notan' ); ?></strong></label><br />
						<input type="text" name="schedule_text" placeholder="روزهای زوج ۱۸:۰۰" style="width:100%;" />
					</p>
					<p>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'تخصیص برنامه', 'notan' ); ?></button>
					</p>
				</form>
			<?php endif; ?>
		</div>

		<!-- جدول پیشرفت ورزشکاران -->
		<div class="card" style="max-width:none; padding: 16px; margin-top: 20px;">
			<h2><?php esc_html_e( 'وضعیت پیشرفت ورزشکاران', 'notan' ); ?></h2>
			<?php if ( empty( $assignments ) ) : ?>
				<p><?php esc_html_e( 'هنوز برنامه‌ای به ورزشکاران تخصیص داده نشده است.', 'notan' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'ورزشکار', 'notan' ); ?></th>
							<th><?php esc_html_e( 'برنامه و رشته', 'notan' ); ?></th>
							<th><?php esc_html_e( 'نوع', 'notan' ); ?></th>
							<th><?php esc_html_e( 'پیشرفت جلسات', 'notan' ); ?></th>
							<th><?php esc_html_e( 'تغییر وضعیت / باقی‌مانده', 'notan' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $assignments as $as ) : ?>
							<?php
							$u_obj = get_userdata( (int) $as->user_id );
							$total_s = (int) $wpdb->get_var(
								$wpdb->prepare(
									"SELECT COUNT(s.id) FROM {$sess_t} s
									 INNER JOIN {$week_t} w ON s.week_id = w.id
									 INNER JOIN {$month_t} m ON w.month_id = m.id
									 WHERE m.plan_id = %d",
									(int) $as->plan_id
								)
							);
							$done_s = (int) $wpdb->get_var(
								$wpdb->prepare(
									"SELECT COUNT(*) FROM {$prog_t} WHERE assignment_id = %d AND status = 'completed'",
									(int) $as->id
								)
							);
							?>
							<tr>
								<td><strong><?php echo esc_html( $u_obj ? $u_obj->display_name : '#' . $as->user_id ); ?></strong></td>
								<td><?php echo esc_html( $as->plan_title . ' (' . $as->sport_name . ')' ); ?></td>
								<td><?php echo ( 'in-person' === $as->training_type ) ? esc_html__( 'حضوری', 'notan' ) : esc_html__( 'آنلاین', 'notan' ); ?></td>
								<td>
									<?php if ( 'in-person' === $as->training_type ) : ?>
										<?php echo esc_html( sprintf( '%d از %d جلسه باقی‌مانده', (int) $as->remaining_sessions, (int) $as->total_sessions ) ); ?>
									<?php else : ?>
										<?php echo esc_html( sprintf( '%d از %d جلسه آنلاین تکمیل شده', $done_s, $total_s ) ); ?>
									<?php endif; ?>
								</td>
								<td>
									<form method="post" style="display:flex; gap:6px; align-items:center;">
										<?php wp_nonce_field( 'notan_admin_assign_nonce' ); ?>
										<input type="hidden" name="notan_assign_action" value="update_assignment" />
										<input type="hidden" name="assignment_id" value="<?php echo esc_attr( $as->id ); ?>" />
										<select name="status">
											<option value="active" <?php selected( $as->status, 'active' ); ?>><?php esc_html_e( 'فعال', 'notan' ); ?></option>
											<option value="paused" <?php selected( $as->status, 'paused' ); ?>><?php esc_html_e( 'متوقف', 'notan' ); ?></option>
											<option value="completed" <?php selected( $as->status, 'completed' ); ?>><?php esc_html_e( 'تکمیل شده', 'notan' ); ?></option>
										</select>
										<input type="number" name="remaining_sessions" value="<?php echo esc_attr( $as->remaining_sessions ); ?>" min="0" style="width:65px;" title="جلسات باقی‌مانده" />
										<button type="submit" class="button button-small"><?php esc_html_e( 'ذخیره', 'notan' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>

		<!-- بررسی گزارش‌های هفتگی ورزشکاران -->
		<div class="card" style="max-width:none; padding: 16px; margin-top: 20px;">
			<h2><?php esc_html_e( 'گزارش‌های هفتگی ارسالی ورزشکاران', 'notan' ); ?></h2>
			<?php if ( empty( $reports ) ) : ?>
				<p><?php esc_html_e( 'هنوز گزارشی توسط ورزشکاران ارسال نشده است.', 'notan' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'ورزشکار', 'notan' ); ?></th>
							<th><?php esc_html_e( 'هفته و وضعیت', 'notan' ); ?></th>
							<th><?php esc_html_e( 'یادداشت ورزشکار', 'notan' ); ?></th>
							<th><?php esc_html_e( 'ثبت پاسخ مربی', 'notan' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $reports as $rep ) : ?>
							<?php $ru = get_userdata( (int) $rep->user_id ); ?>
							<tr>
								<td><strong><?php echo esc_html( $ru ? $ru->display_name : '#' . $rep->user_id ); ?></strong></td>
								<td><?php echo esc_html( $rep->week_title . ' (' . $rep->completion_percent . '% - ' . $rep->feeling . ')' ); ?></td>
								<td><?php echo esc_html( $rep->notes ); ?></td>
								<td>
									<form method="post" style="display:flex; gap:6px;">
										<?php wp_nonce_field( 'notan_admin_assign_nonce' ); ?>
										<input type="hidden" name="notan_assign_action" value="reply_report" />
										<input type="hidden" name="report_id" value="<?php echo esc_attr( $rep->id ); ?>" />
										<input type="text" name="coach_reply" value="<?php echo esc_attr( $rep->coach_reply ); ?>" placeholder="پاسخ مربی..." style="width:100%;" />
										<button type="submit" class="button button-small button-primary"><?php esc_html_e( 'ثبت', 'notan' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

/**
 * رندر صفحه تنظیمات عضویت و اتصال محصول تمدید ووکامرس.
 */
function notan_render_admin_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$saved = false;
	if ( 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['notan_settings_save'] ) ) {
		check_admin_referer( 'notan_admin_settings_nonce' );
		update_option( 'notan_membership_product_id', isset( $_POST['notan_membership_product_id'] ) ? absint( $_POST['notan_membership_product_id'] ) : 0 );
		update_option( 'notan_membership_duration_days', isset( $_POST['notan_membership_duration_days'] ) ? max( 1, absint( $_POST['notan_membership_duration_days'] ) ) : 90 );
		update_option( 'notan_membership_warning_days', isset( $_POST['notan_membership_warning_days'] ) ? max( 1, absint( $_POST['notan_membership_warning_days'] ) ) : 14 );
		$saved = true;
	}

	$product_id    = absint( get_option( 'notan_membership_product_id', 0 ) );
	$duration_days = absint( get_option( 'notan_membership_duration_days', 90 ) );
	$warning_days  = absint( get_option( 'notan_membership_warning_days', 14 ) );

	$wc_products = get_posts(
		array(
			'post_type'      => 'product',
			'posts_per_page' => 100,
			'post_status'    => 'publish',
		)
	);
	$users = get_users( array( 'number' => 50, 'orderby' => 'ID', 'order' => 'DESC' ) );
	?>
	<div class="wrap" dir="rtl">
		<h1><?php esc_html_e( 'تنظیمات عضویت باشگاه و اتصال به ووکامرس', 'notan' ); ?></h1>
		<?php if ( $saved ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'تنظیمات با موفقیت ذخیره شد.', 'notan' ); ?></p></div>
		<?php endif; ?>

		<div class="card" style="max-width:720px; padding:16px; margin-top:16px;">
			<form method="post">
				<?php wp_nonce_field( 'notan_admin_settings_nonce' ); ?>
				<table class="form-table">
					<tr>
						<th><label for="notan_membership_product_id"><?php esc_html_e( 'محصول ووکامرس برای تمدید عضویت:', 'notan' ); ?></label></th>
						<td>
							<select name="notan_membership_product_id" id="notan_membership_product_id" style="min-width:260px;">
								<option value="0"><?php esc_html_e( '— انتخاب محصول ووکامرس —', 'notan' ); ?></option>
								<?php foreach ( $wc_products as $prod ) : ?>
									<option value="<?php echo esc_attr( $prod->ID ); ?>" <?php selected( $product_id, $prod->ID ); ?>>
										<?php echo esc_html( $prod->post_title . ' (#' . $prod->ID . ')' ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'دکمه «تمدید عضویت» در داشبورد به تسویه‌حساب این محصول متصل می‌شود و پس از تکمیل سفارش، اعتبار عضویت کاربر به‌روز می‌شود.', 'notan' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="notan_membership_duration_days"><?php esc_html_e( 'مدت اعتبار تمدید خودکار (روز):', 'notan' ); ?></label></th>
						<td><input type="number" name="notan_membership_duration_days" id="notan_membership_duration_days" value="<?php echo esc_attr( $duration_days ); ?>" min="1" /></td>
					</tr>
					<tr>
						<th><label for="notan_membership_warning_days"><?php esc_html_e( 'نمایش هشدار تمدید از چند روز قبل انقضا:', 'notan' ); ?></label></th>
						<td><input type="number" name="notan_membership_warning_days" id="notan_membership_warning_days" value="<?php echo esc_attr( $warning_days ); ?>" min="1" /></td>
					</tr>
				</table>
				<p><button type="submit" name="notan_settings_save" value="1" class="button button-primary"><?php esc_html_e( 'ذخیره تنظیمات', 'notan' ); ?></button></p>
			</form>
		</div>

		<div class="card" style="max-width:none; padding:16px; margin-top:20px;">
			<h2><?php esc_html_e( 'وضعیت عضویت ورزشکاران (برای ویرایش روی نام کلیک کنید)', 'notan' ); ?></h2>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'ورزشکار', 'notan' ); ?></th>
						<th><?php esc_html_e( 'کد عضویت', 'notan' ); ?></th>
						<th><?php esc_html_e( 'وضعیت', 'notan' ); ?></th>
						<th><?php esc_html_e( 'تاریخ انقضا', 'notan' ); ?></th>
						<th><?php esc_html_e( 'عملیات', 'notan' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $users as $u ) : ?>
						<?php $mem = notan_get_athlete_membership( $u->ID ); ?>
						<tr>
							<td><strong><?php echo esc_html( $mem['full_name'] ); ?></strong></td>
							<td><?php echo esc_html( $mem['member_code'] ); ?></td>
							<td><?php echo esc_html( $mem['status_label'] ); ?></td>
							<td><?php echo esc_html( $mem['expiry_jalali'] ); ?></td>
							<td><a href="<?php echo esc_url( get_edit_user_link( $u->ID ) ); ?>" class="button button-small"><?php esc_html_e( 'ویرایش عضویت کاربر', 'notan' ); ?></a></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>
	<?php
}
