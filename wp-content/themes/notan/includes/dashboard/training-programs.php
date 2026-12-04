<?php
/**
 * Notan Theme — Custom Sports Training Programs Engine & AJAX Handlers
 *
 * سیستم اختصاصی مدیریت برنامه‌های ورزشی نوتان متصل به دیتابیس وردپرس:
 * - واکشی رشته‌ها، برنامه‌های آنلاین و حضوری تخصیص‌داده‌شده به ورزشکار
 * - ساختار سلسله‌مراتبی برنامه: رشته ورزشی ← ماه ← هفته ← جلسه تمرینی روزانه + حرکات
 * - ثبت و ذخیره دائمی وضعیت تکمیل جلسات در دیتابیس (بدون اتکا به localStorage)
 * - ثبت گزارش هفتگی ورزشکار همراه با پیوست فایل امن و ثبت حضور جلسات حضوری
 *
 * @package Notan
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * دریافت تمام رشته‌های ورزشی ثبت‌شده.
 *
 * @return array<int, object>
 */
function notan_get_all_sports() {
	global $wpdb;
	$table = notan_table( 'sports' );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY sort_order ASC, id ASC" );
	return is_array( $rows ) ? $rows : array();
}

/**
 * دریافت برنامه‌های تمرینی تخصیص‌داده‌شده به یک ورزشکار.
 *
 * @param int    $user_id       شناسه کاربر.
 * @param string $training_type فیلتر اختیاری ('online' یا 'in-person').
 * @return array<int, array<string, mixed>>
 */
function notan_get_athlete_assignments( $user_id, $training_type = '' ) {
	global $wpdb;

	$user_id = absint( $user_id );
	if ( ! $user_id ) {
		return array();
	}

	$assign_t = notan_table( 'athlete_assignments' );
	$plans_t  = notan_table( 'training_plans' );
	$sports_t = notan_table( 'sports' );

	$sql = "SELECT a.*, p.title AS plan_title, p.duration_label, p.description AS plan_description,
	               p.coach_name AS plan_coach_name, s.name AS sport_name, s.slug AS sport_slug
	        FROM {$assign_t} a
	        INNER JOIN {$plans_t} p ON a.plan_id = p.id
	        LEFT JOIN {$sports_t} s ON a.sport_id = s.id
	        WHERE a.user_id = %d AND a.status = 'active'";

	$params = array( $user_id );
	if ( in_array( $training_type, array( 'online', 'in-person' ), true ) ) {
		$sql     .= ' AND a.training_type = %s';
		$params[] = $training_type;
	}
	$sql .= ' ORDER BY a.id DESC';

	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
	if ( empty( $rows ) ) {
		return array();
	}

	$result = array();
	foreach ( $rows as $row ) {
		$coach_name = $row->plan_coach_name;
		if ( ! empty( $row->coach_id ) ) {
			$coach_post = get_post( absint( $row->coach_id ) );
			if ( $coach_post && 'publish' === $coach_post->post_status ) {
				$coach_name = $coach_post->post_title;
			} else {
				$coach_user = get_userdata( absint( $row->coach_id ) );
				if ( $coach_user ) {
					$coach_name = $coach_user->display_name;
				}
			}
		}

		$total     = max( 1, (int) $row->total_sessions );
		$remaining = max( 0, min( $total, (int) $row->remaining_sessions ) );
		$used      = $total - $remaining;
		$percent   = (int) round( ( $used / $total ) * 100 );

		$result[] = array(
			'id'                  => (int) $row->id,
			'plan_id'             => (int) $row->plan_id,
			'sport_id'            => (int) $row->sport_id,
			'sport_name'          => ! empty( $row->sport_name ) ? $row->sport_name : __( 'رشته عمومی', 'notan' ),
			'plan_title'          => $row->plan_title,
			'plan_description'    => $row->plan_description,
			'duration_label'      => $row->duration_label,
			'training_type'       => $row->training_type,
			'coach_name'          => ! empty( $coach_name ) ? $coach_name : __( 'کادر مربیان نوتان', 'notan' ),
			'total_sessions'      => $total,
			'remaining_sessions'  => $remaining,
			'used_sessions'       => $used,
			'progress_percent'    => $percent,
			'last_checkin_jalali' => ! empty( $row->last_checkin_at ) ? notan_format_jalali_date( $row->last_checkin_at ) : __( 'ثبت نشده', 'notan' ),
			'schedule_text'       => $row->schedule_text,
			'assigned_at_jalali'  => notan_format_jalali_date( $row->assigned_at ),
		);
	}

	return $result;
}

/**
 * دریافت ساختار کامل ماه‌ها، هفته‌ها، جلسات و وضعیت تکمیل یک برنامه تخصیص‌داده‌شده.
 *
 * @param int $plan_id       شناسه برنامه.
 * @param int $user_id       شناسه کاربر.
 * @param int $assignment_id شناسه تخصیص.
 * @return array<int, array<string, mixed>>
 */
function notan_get_plan_hierarchy( $plan_id, $user_id, $assignment_id ) {
	global $wpdb;

	$plan_id       = absint( $plan_id );
	$user_id       = absint( $user_id );
	$assignment_id = absint( $assignment_id );

	if ( ! $plan_id ) {
		return array();
	}

	$months_t   = notan_table( 'plan_months' );
	$weeks_t    = notan_table( 'plan_weeks' );
	$sessions_t = notan_table( 'plan_sessions' );
	$progress_t = notan_table( 'session_progress' );

	// وضعیت جلسات تکمیل‌شده این ورزشکار از دیتابیس
	$progress_map = array();
	if ( $user_id && $assignment_id ) {
		$prog_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT session_id, status, completed_at FROM {$progress_t} WHERE user_id = %d AND assignment_id = %d",
				$user_id,
				$assignment_id
			)
		);
		if ( ! empty( $prog_rows ) ) {
			foreach ( $prog_rows as $pr ) {
				$progress_map[ (int) $pr->session_id ] = $pr;
			}
		}
	}

	$month_rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT * FROM {$months_t} WHERE plan_id = %d ORDER BY sort_order ASC, month_number ASC, id ASC",
			$plan_id
		)
	);

	if ( empty( $month_rows ) ) {
		return array();
	}

	$months = array();
	foreach ( $month_rows as $m_row ) {
		$week_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$weeks_t} WHERE month_id = %d ORDER BY sort_order ASC, week_number ASC, id ASC",
				(int) $m_row->id
			)
		);

		$weeks = array();
		foreach ( $week_rows as $w_row ) {
			$session_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$sessions_t} WHERE week_id = %d ORDER BY sort_order ASC, day_number ASC, id ASC",
					(int) $w_row->id
				)
			);

			$sessions         = array();
			$found_inprogress = false;
			$completed_count  = 0;

			foreach ( $session_rows as $s_row ) {
				$sid        = (int) $s_row->id;
				$prog       = isset( $progress_map[ $sid ] ) ? $progress_map[ $sid ] : null;
				$is_done    = ( $prog && 'completed' === $prog->status );

				if ( $is_done ) {
					$status = 'completed';
					$completed_count++;
				} elseif ( ! $found_inprogress ) {
					$status           = 'in_progress';
					$found_inprogress = true;
				} else {
					$status = 'upcoming';
				}

				$exercises = json_decode( (string) $s_row->exercises_json, true );
				if ( ! is_array( $exercises ) ) {
					$exercises = array();
				}

				$sessions[] = array(
					'id'               => $sid,
					'week_id'          => (int) $w_row->id,
					'day_number'       => (int) $s_row->day_number,
					'day_label'        => ! empty( $s_row->day_label ) ? $s_row->day_label : sprintf( 'روز %s', notan_persian_digits( $s_row->day_number ) ),
					'title'            => $s_row->title,
					'training_type'    => ! empty( $s_row->training_type ) ? $s_row->training_type : __( 'تمرین اختصاصی', 'notan' ),
					'duration_minutes' => (int) $s_row->duration_minutes,
					'description'      => $s_row->description,
					'notes'            => $s_row->notes,
					'exercises'        => $exercises,
					'video_url'        => $s_row->video_url,
					'audio_url'        => $s_row->audio_url,
					'image_url'        => $s_row->image_url,
					'status'           => $status,
					'is_completed'     => $is_done,
					'completed_at'     => ( $prog && ! empty( $prog->completed_at ) ) ? notan_format_jalali_date( $prog->completed_at ) : '',
				);
			}

			$weeks[] = array(
				'id'              => (int) $w_row->id,
				'month_id'        => (int) $m_row->id,
				'week_number'     => (int) $w_row->week_number,
				'title'           => $w_row->title,
				'focus'           => $w_row->focus,
				'sessions'        => $sessions,
				'total_count'     => count( $sessions ),
				'completed_count' => $completed_count,
			);
		}

		$months[] = array(
			'id'           => (int) $m_row->id,
			'plan_id'      => $plan_id,
			'month_number' => (int) $m_row->month_number,
			'title'        => $m_row->title,
			'focus'        => $m_row->focus,
			'weeks'        => $weeks,
		);
	}

	return $months;
}

/**
 * دریافت گزارش‌های هفتگی ثبت‌شده یک ورزشکار برای برنامه مشخص.
 *
 * @param int $user_id       شناسه کاربر.
 * @param int $assignment_id شناسه تخصیص.
 * @return array<int, array<string, mixed>>
 */
function notan_get_athlete_weekly_reports( $user_id, $assignment_id ) {
	global $wpdb;

	$user_id       = absint( $user_id );
	$assignment_id = absint( $assignment_id );
	if ( ! $user_id || ! $assignment_id ) {
		return array();
	}

	$reports_t = notan_table( 'weekly_reports' );
	$weeks_t   = notan_table( 'plan_weeks' );
	$months_t  = notan_table( 'plan_months' );

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT r.*, w.title AS week_title, m.title AS month_title
			 FROM {$reports_t} r
			 LEFT JOIN {$weeks_t} w ON r.week_id = w.id
			 LEFT JOIN {$months_t} m ON w.month_id = m.id
			 WHERE r.user_id = %d AND r.assignment_id = %d
			 ORDER BY r.id DESC
			 LIMIT 20",
			$user_id,
			$assignment_id
		)
	);

	if ( empty( $rows ) ) {
		return array();
	}

	$reports = array();
	foreach ( $rows as $row ) {
		$att_url  = '';
		$att_name = '';
		if ( ! empty( $row->attachment_id ) ) {
			$att_id   = absint( $row->attachment_id );
			$att_url  = wp_get_attachment_url( $att_id );
			$att_name = get_the_title( $att_id );
		}

		$reports[] = array(
			'id'                 => (int) $row->id,
			'week_id'            => (int) $row->week_id,
			'context_label'      => trim( ( $row->month_title ? $row->month_title . ' - ' : '' ) . ( $row->week_title ? $row->week_title : '' ) ),
			'feeling'            => $row->feeling,
			'completion_percent' => (int) $row->completion_percent,
			'notes'              => $row->notes,
			'coach_reply'        => $row->coach_reply,
			'attachment_url'     => $att_url,
			'attachment_name'    => $att_name,
			'date_jalali'        => notan_format_jalali_date( $row->created_at ),
		);
	}

	return $reports;
}

/**
 * بررسی مالکیت تخصیص و ارتباط جلسه/هفته با برنامه کاربر.
 *
 * @param int $user_id       شناسه کاربر.
 * @param int $assignment_id شناسه تخصیص.
 * @return object|null
 */
function notan_verify_user_assignment( $user_id, $assignment_id ) {
	global $wpdb;
	$assign_t = notan_table( 'athlete_assignments' );
	return $wpdb->get_row(
		$wpdb->prepare(
			"SELECT * FROM {$assign_t} WHERE id = %d AND user_id = %d AND status = 'active' LIMIT 1",
			absint( $assignment_id ),
			absint( $user_id )
		)
	);
}

/**
 * AJAX: تغییر وضعیت تکمیل یک جلسه تمرینی روزانه و ذخیره دائمی در دیتابیس.
 */
function notan_ajax_toggle_session_complete() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( array( 'message' => __( 'لطفاً ابتدا وارد حساب کاربری خود شوید.', 'notan' ) ), 401 );
	}

	check_ajax_referer( 'notan_dashboard_nonce', 'nonce' );

	global $wpdb;
	$user_id       = get_current_user_id();
	$assignment_id = isset( $_POST['assignment_id'] ) ? absint( $_POST['assignment_id'] ) : 0;
	$session_id    = isset( $_POST['session_id'] ) ? absint( $_POST['session_id'] ) : 0;

	$assignment = notan_verify_user_assignment( $user_id, $assignment_id );
	if ( ! $assignment ) {
		wp_send_json_error( array( 'message' => __( 'دسترسی به این برنامه مجاز نیست.', 'notan' ) ), 403 );
	}

	// بررسی تعلق جلسه به برنامه تخصیص‌داده‌شده
	$sessions_t = notan_table( 'plan_sessions' );
	$weeks_t    = notan_table( 'plan_weeks' );
	$months_t   = notan_table( 'plan_months' );

	$valid_session = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT s.id, s.week_id FROM {$sessions_t} s
			 INNER JOIN {$weeks_t} w ON s.week_id = w.id
			 INNER JOIN {$months_t} m ON w.month_id = m.id
			 WHERE s.id = %d AND m.plan_id = %d LIMIT 1",
			$session_id,
			absint( $assignment->plan_id )
		)
	);

	if ( ! $valid_session ) {
		wp_send_json_error( array( 'message' => __( 'جلسه تمرینی معتبر نیست.', 'notan' ) ), 400 );
	}

	$progress_t = notan_table( 'session_progress' );
	$existing   = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT id, status FROM {$progress_t} WHERE user_id = %d AND assignment_id = %d AND session_id = %d LIMIT 1",
			$user_id,
			$assignment_id,
			$session_id
		)
	);

	$now        = current_time( 'mysql' );
	$new_status = ( $existing && 'completed' === $existing->status ) ? 'in_progress' : 'completed';

	if ( $existing ) {
		$wpdb->update(
			$progress_t,
			array(
				'status'       => $new_status,
				'completed_at' => ( 'completed' === $new_status ) ? $now : null,
				'updated_at'   => $now,
			),
			array( 'id' => (int) $existing->id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
	} else {
		$wpdb->insert(
			$progress_t,
			array(
				'user_id'       => $user_id,
				'assignment_id' => $assignment_id,
				'session_id'    => $session_id,
				'status'        => $new_status,
				'completed_at'  => ( 'completed' === $new_status ) ? $now : null,
				'updated_at'    => $now,
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s' )
		);
	}

	$is_completed = ( 'completed' === $new_status );

	wp_send_json_success(
		array(
			'completed'    => $is_completed,
			'status'       => $new_status,
			'button_label' => $is_completed ? __( 'تمرین تکمیل شده', 'notan' ) : __( 'ثبت تکمیل تمرین امروز', 'notan' ),
			'badge_label'  => $is_completed ? __( 'تکمیل شده', 'notan' ) : __( 'در حال انجام', 'notan' ),
			'message'      => $is_completed ? __( 'تکمیل جلسه با موفقیت در پرونده تمرینی شما ذخیره شد.', 'notan' ) : __( 'وضعیت جلسه به در حال انجام تغییر یافت.', 'notan' ),
		)
	);
}
add_action( 'wp_ajax_notan_toggle_session_complete', 'notan_ajax_toggle_session_complete' );

/**
 * AJAX: ثبت گزارش هفتگی ورزشکار و ذخیره فایل پیوست در رسانه وردپرس.
 */
function notan_ajax_submit_weekly_report() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( array( 'message' => __( 'لطفاً ابتدا وارد حساب کاربری خود شوید.', 'notan' ) ), 401 );
	}

	check_ajax_referer( 'notan_dashboard_nonce', 'nonce' );

	global $wpdb;
	$user_id       = get_current_user_id();
	$assignment_id = isset( $_POST['assignment_id'] ) ? absint( $_POST['assignment_id'] ) : 0;
	$week_id       = isset( $_POST['week_id'] ) ? absint( $_POST['week_id'] ) : 0;
	$feeling       = isset( $_POST['feeling'] ) ? sanitize_text_field( wp_unslash( $_POST['feeling'] ) ) : '';
	$completion    = isset( $_POST['completion_percent'] ) ? absint( $_POST['completion_percent'] ) : 100;
	$notes         = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '';

	$completion = min( 100, max( 0, $completion ) );

	$assignment = notan_verify_user_assignment( $user_id, $assignment_id );
	if ( ! $assignment ) {
		wp_send_json_error( array( 'message' => __( 'دسترسی به این برنامه مجاز نیست.', 'notan' ) ), 403 );
	}

	// بررسی تعلق هفته به برنامه کاربر
	$weeks_t  = notan_table( 'plan_weeks' );
	$months_t = notan_table( 'plan_months' );
	$week_row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT w.id, w.title AS week_title, m.title AS month_title
			 FROM {$weeks_t} w
			 INNER JOIN {$months_t} m ON w.month_id = m.id
			 WHERE w.id = %d AND m.plan_id = %d LIMIT 1",
			$week_id,
			absint( $assignment->plan_id )
		)
	);

	if ( ! $week_row ) {
		wp_send_json_error( array( 'message' => __( 'هفته انتخاب‌شده معتبر نیست.', 'notan' ) ), 400 );
	}

	if ( empty( $notes ) && empty( $feeling ) ) {
		wp_send_json_error( array( 'message' => __( 'لطفاً وضعیت انرژی یا یادداشت خود را وارد کنید.', 'notan' ) ), 400 );
	}

	// پردازش امن فایل پیوست اختیاری
	$attachment_id = 0;
	if ( ! empty( $_FILES['report_file']['name'] ) ) {
		$allowed_mimes = array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'webp'         => 'image/webp',
			'pdf'          => 'application/pdf',
			'mp4'          => 'video/mp4',
			'mov'          => 'video/quicktime',
		);

		$file_size = isset( $_FILES['report_file']['size'] ) ? (int) $_FILES['report_file']['size'] : 0;
		if ( $file_size > 10 * MB_IN_BYTES ) {
			wp_send_json_error( array( 'message' => __( 'حجم فایل پیوست نباید بیشتر از ۱۰ مگابایت باشد.', 'notan' ) ), 400 );
		}

		$file_check = wp_check_filetype_and_ext(
			$_FILES['report_file']['tmp_name'],
			sanitize_file_name( $_FILES['report_file']['name'] ),
			$allowed_mimes
		);

		if ( empty( $file_check['type'] ) ) {
			wp_send_json_error( array( 'message' => __( 'فرمت فایل مجاز نیست. فرمت‌های مجاز: JPG, PNG, PDF, MP4', 'notan' ) ), 400 );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		$uploaded = media_handle_upload( 'report_file', 0 );
		if ( is_wp_error( $uploaded ) ) {
			wp_send_json_error( array( 'message' => $uploaded->get_error_message() ), 400 );
		}
		$attachment_id = absint( $uploaded );
	}

	$reports_t = notan_table( 'weekly_reports' );
	$now       = current_time( 'mysql' );

	$wpdb->insert(
		$reports_t,
		array(
			'user_id'            => $user_id,
			'assignment_id'      => $assignment_id,
			'week_id'            => $week_id,
			'feeling'            => $feeling,
			'completion_percent' => $completion,
			'notes'              => $notes,
			'attachment_id'      => $attachment_id,
			'created_at'         => $now,
		),
		array( '%d', '%d', '%d', '%s', '%d', '%s', '%d', '%s' )
	);

	wp_send_json_success(
		array(
			'message' => __( 'گزارش هفتگی شما با موفقیت ثبت و برای مربی ارسال شد.', 'notan' ),
			'report'  => array(
				'id'                 => (int) $wpdb->insert_id,
				'context_label'      => trim( $week_row->month_title . ' - ' . $week_row->week_title ),
				'feeling'            => $feeling,
				'completion_percent' => $completion,
				'notes'              => $notes,
				'date_jalali'        => notan_format_jalali_date( $now ),
				'attachment_url'     => $attachment_id ? wp_get_attachment_url( $attachment_id ) : '',
				'attachment_name'    => $attachment_id ? get_the_title( $attachment_id ) : '',
			),
		)
	);
}
add_action( 'wp_ajax_notan_submit_weekly_report', 'notan_ajax_submit_weekly_report' );

/**
 * AJAX: ثبت حضور جلسه حضوری برای ورزشکار.
 */
function notan_ajax_record_inperson_checkin() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( array( 'message' => __( 'لطفاً ابتدا وارد شوید.', 'notan' ) ), 401 );
	}

	check_ajax_referer( 'notan_dashboard_nonce', 'nonce' );

	// جلوگیری اکید از کسر جلسه توسط خود ورزشکار؛ فقط مدیر یا مربی مجاز است.
	if ( ! current_user_can( 'notan_record_attendance' ) && ! current_user_can( 'edit_others_posts' ) && ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'ثبت حضور و کسر جلسه حضوری فقط توسط مربی یا پذیرش باشگاه مجاز است.', 'notan' ) ), 403 );
	}

	global $wpdb;
	$target_user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
	$assignment_id  = isset( $_POST['assignment_id'] ) ? absint( $_POST['assignment_id'] ) : 0;

	if ( $target_user_id <= 0 || $assignment_id <= 0 ) {
		wp_send_json_error( array( 'message' => __( 'شناسه ورزشکار یا برنامه نامعتبر است.', 'notan' ) ), 400 );
	}

	$assignment = notan_verify_user_assignment( $target_user_id, $assignment_id );
	if ( ! $assignment || 'in-person' !== $assignment->training_type ) {
		wp_send_json_error( array( 'message' => __( 'دوره حضوری معتبری یافت نشد.', 'notan' ) ), 403 );
	}

	if ( (int) $assignment->remaining_sessions <= 0 ) {
		wp_send_json_error( array( 'message' => __( 'تمام جلسات این دوره حضوری استفاده شده است.', 'notan' ) ), 400 );
	}

	$assign_t = notan_table( 'athlete_assignments' );
	$now      = current_time( 'mysql' );

	$updated = $wpdb->query(
		$wpdb->prepare(
			"UPDATE {$assign_t}
			 SET remaining_sessions = GREATEST(0, remaining_sessions - 1), last_checkin_at = %s
			 WHERE id = %d AND user_id = %d AND remaining_sessions > 0",
			$now,
			$assignment_id,
			$target_user_id
		)
	);

	if ( false === $updated ) {
		wp_send_json_error( array( 'message' => __( 'خطا در ثبت حضور جلسه.', 'notan' ) ), 500 );
	}

	$fresh_remaining = max( 0, (int) $assignment->remaining_sessions - 1 );
	$total           = max( 1, (int) $assignment->total_sessions );
	$used            = $total - $fresh_remaining;
	$percent         = (int) round( ( $used / $total ) * 100 );

	wp_send_json_success(
		array(
			'message'             => __( 'حضور جلسه امروز شما ثبت شد.', 'notan' ),
			'remaining_sessions'  => $fresh_remaining,
			'total_sessions'      => $total,
			'progress_percent'    => $percent,
			'last_checkin_jalali' => notan_format_jalali_date( $now ),
		)
	);
}
add_action( 'wp_ajax_notan_record_inperson_checkin', 'notan_ajax_record_inperson_checkin' );
