<?php
/**
 * Notan Academy — Coach Frontend Panel (v3.0.0 DashboardShell, Ownership-Isolated)
 *
 * Reference-aligned Deep-Forest Sidebar + Emerald Workspace + Donut Overview + Mobile Bottom Nav:
 * - Assigned Athletes List + Health Alert Summary
 * - Training Plans Manager (Individual vs Reusable + Create/Duplicate/Assign)
 * - Per-Athlete Customized Workout Editor with Inline Item Edit
 * - Exercise Library CRUD + Search/Filter + Direct Pick to Workout
 * - Bulk Attendance Roster Desk by Class/Course + Private Session Fallback
 * - Weekly Report Review Queue & Native Courses Table
 * - 2-Column Private Coach Messaging & Confidential Internal Notes
 * - Filterable Notifications & Coach Profile / Weekly Availability Editor
 *
 * @var \NotanAcademy\Core\Container $container
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$coach_uid    = get_current_user_id();
$coach_user   = get_userdata( $coach_uid );
$coach_row    = $container->get( 'coach_repo' )->find_by_user_id( $coach_uid );
$coach_prof   = $coach_row ? $container->get( 'coach_service' )->get_coach( (int) $coach_row->id, true ) : null;
$kpis         = $container->get( 'analytics_service' )->get_coach_kpis( $coach_uid );
$adherence    = $container->get( 'analytics_service' )->get_coach_adherence_overview( $coach_uid );
$athletes     = $container->get( 'athlete_service' )->list_athletes( array( 'per_page' => 100 ) );
$classes      = $container->get( 'class_service' )->list_classes( array( 'coach_user_id' => $coach_uid, 'per_page' => 50 ) );
$courses      = $container->get( 'course_service' )->list_courses( array( 'coach_user_id' => $coach_uid, 'per_page' => 50 ) );
$plans        = $container->get( 'training_repo' )->list_plans( array( 'coach_user_id' => $coach_uid ) );
$assignments  = $container->get( 'training_repo' )->list_assignments( array( 'coach_user_id' => $coach_uid ) );
$exercises    = $container->get( 'exercise_library_service' )->list_exercises( array( 'per_page' => 100 ) );
$reports      = $container->get( 'training_service' )->list_weekly_reports( array( 'coach_user_id' => $coach_uid, 'limit' => 30 ) );
$notif_data   = $container->get( 'notification_service' )->get_user_notifications( $coach_uid, 30 );
$unread_count = (int) ( $notif_data['unread_count'] ?? 0 );
$sports       = function_exists( 'notan_academy_get_sports' ) ? notan_academy_get_sports() : array();

$athlete_list  = ( ! is_wp_error( $athletes ) && ! empty( $athletes['items'] ) ) ? $athletes['items'] : array();
$course_items  = (array) ( $courses['items'] ?? array() );
$class_items   = (array) ( $classes['items'] ?? array() );
$exercise_list = (array) ( $exercises['items'] ?? array() );

$pending_reports = array_values(
	array_filter(
		(array) $reports,
		function ( $r ) {
			return empty( $r->coach_reply );
		}
	)
);

// Real Athlete Status Distribution for SVG Donut Chart.
$ath_active_cnt   = 0;
$ath_inactive_cnt = 0;
foreach ( $athlete_list as $ath_item ) {
	if ( 'active' === (string) ( $ath_item['status'] ?? 'active' ) ) {
		++$ath_active_cnt;
	} else {
		++$ath_inactive_cnt;
	}
}
$assigned_uids = array();
foreach ( (array) $assignments as $asg_row ) {
	if ( in_array( (string) ( $asg_row->status ?? 'active' ), array( 'active', 'in_progress' ), true ) ) {
		$assigned_uids[ (int) $asg_row->user_id ] = true;
	}
}
$ath_in_program_cnt = count( $assigned_uids );
$ath_no_program_cnt = max( 0, $ath_active_cnt - $ath_in_program_cnt );
$ath_total_cnt      = max( 1, count( $athlete_list ) );

$donut_radius = 44;
$donut_circ   = 2 * M_PI * $donut_radius;
$seg_prog_len = ( $ath_in_program_cnt / $ath_total_cnt ) * $donut_circ;
$seg_idle_len = ( $ath_no_program_cnt / $ath_total_cnt ) * $donut_circ;
$seg_inact_len = ( $ath_inactive_cnt / $ath_total_cnt ) * $donut_circ;

$coach_name   = $coach_user ? $coach_user->display_name : __( 'مربی آکادمی', 'notan-academy' );
$avatar_url   = get_avatar_url( $coach_uid, array( 'size' => 96 ) );
$initials     = mb_substr( trim( $coach_name ), 0, 2 );
$jalali_today = Notan_Academy_Jalali::format_date( wp_date( 'Y-m-d' ) );

$nav_icons = array(
	'overview'      => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>',
	'athletes'      => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
	'plans'         => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/></svg>',
	'customizer'    => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>',
	'exercises'     => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6.5 6.5h11"/><path d="M6.5 17.5h11"/><path d="M3 10v4"/><path d="M21 10v4"/><path d="M6 8v8"/><path d="M18 8v8"/><path d="M6 12h12"/></svg>',
	'attendance'    => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="M9 16l2 2 4-4"/></svg>',
	'courses'       => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>',
	'reports'       => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>',
	'chat'          => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
	'notifications' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>',
	'coach_profile' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
);

$nav_items = array(
	array( 'id' => 'overview', 'label' => __( 'داشبورد', 'notan-academy' ), 'badge' => '' ),
	array( 'id' => 'athletes', 'label' => __( 'ورزشکاران', 'notan-academy' ), 'badge' => count( $athlete_list ) > 0 ? (string) count( $athlete_list ) : '' ),
	array( 'id' => 'plans', 'label' => __( 'برنامه‌های تمرینی', 'notan-academy' ), 'badge' => '' ),
	array( 'id' => 'customizer', 'label' => __( 'شخصی‌سازی تمرین شاگرد', 'notan-academy' ), 'badge' => '' ),
	array( 'id' => 'exercises', 'label' => __( 'کتابخانه تمرین', 'notan-academy' ), 'badge' => count( $exercise_list ) > 0 ? (string) count( $exercise_list ) : '' ),
	array( 'id' => 'attendance', 'label' => __( 'حضور و غیاب', 'notan-academy' ), 'badge' => '' ),
	array( 'id' => 'courses', 'label' => __( 'دوره‌های آموزشی من', 'notan-academy' ), 'badge' => '' ),
	array( 'id' => 'reports', 'label' => __( 'گزارش‌ها', 'notan-academy' ), 'badge' => count( $pending_reports ) > 0 ? (string) count( $pending_reports ) : '' ),
	array( 'id' => 'chat', 'label' => __( 'پیام‌ها', 'notan-academy' ), 'badge' => '' ),
	array( 'id' => 'notifications', 'label' => __( 'اطلاعیه‌ها', 'notan-academy' ), 'badge' => $unread_count > 0 ? (string) $unread_count : '' ),
	array( 'id' => 'coach_profile', 'label' => __( 'پروفایل و دسترس‌پذیری', 'notan-academy' ), 'badge' => '' ),
);

$weekday_labels = array(
	'saturday'  => 'شنبه',
	'sunday'    => 'یکشنبه',
	'monday'    => 'دوشنبه',
	'tuesday'   => 'سه‌شنبه',
	'wednesday' => 'چهارشنبه',
	'thursday'  => 'پنج‌شنبه',
	'friday'    => 'جمعه',
);
?>
<div class="notan-fe-shell" data-notan-shell-id="coach" dir="rtl">
	<div class="notan-dash-shell">
		<aside class="notan-dash-aside" aria-label="<?php esc_attr_e( 'منوی پنل مربی', 'notan-academy' ); ?>">
			<div class="notan-dash-brand">
				<div class="notan-dash-brand-icon" aria-hidden="true">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6.5 6.5h11"/><path d="M6.5 17.5h11"/><path d="M3 10v4"/><path d="M21 10v4"/><path d="M6 8v8"/><path d="M18 8v8"/><path d="M6 12h12"/></svg>
				</div>
				<div>
					<div class="notan-dash-brand-title">NOTAN</div>
					<div class="notan-dash-brand-sub"><?php esc_html_e( 'پنل مربی نوتان', 'notan-academy' ); ?></div>
				</div>
			</div>

			<?php foreach ( $nav_items as $nidx => $nitem ) : ?>
				<button type="button"
					class="notan-dash-nav-btn <?php echo 0 === $nidx ? 'is-active' : ''; ?>"
					data-notan-tab="<?php echo esc_attr( $nitem['id'] ); ?>"
					data-notan-label="<?php echo esc_attr( $nitem['label'] ); ?>">
					<span class="notan-dash-nav-item-main">
						<span class="notan-dash-nav-icon"><?php echo $nav_icons[ $nitem['id'] ] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span><?php echo esc_html( $nitem['label'] ); ?></span>
					</span>
					<?php if ( '' !== $nitem['badge'] ) : ?>
						<span class="notan-dash-nav-badge"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $nitem['badge'] ) ); ?></span>
					<?php endif; ?>
				</button>
			<?php endforeach; ?>

			<div class="notan-dash-aside-foot">
				<a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>" class="notan-dash-logout-btn">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
					<span><?php esc_html_e( 'خروج از حساب', 'notan-academy' ); ?></span>
				</a>
			</div>
		</aside>

		<div class="notan-dash-main">
			<div class="notan-dash-header">
				<div class="notan-dash-header-user">
					<div class="notan-dash-avatar">
						<?php if ( $avatar_url ) : ?>
							<img src="<?php echo esc_url( $avatar_url ); ?>" alt="<?php echo esc_attr( $coach_name ); ?>" />
						<?php else : ?>
							<?php echo esc_html( $initials ?: 'م' ); ?>
						<?php endif; ?>
					</div>
					<div>
						<div class="notan-fe-meta" style="color:var(--nt-brand-700);font-weight:700;font-size:12px;" data-notan-dash-breadcrumb><?php esc_html_e( 'پنل مربی رسمی · داشبورد', 'notan-academy' ); ?></div>
						<h2 style="margin:2px 0;font-size:20px;font-weight:800;"><?php echo esc_html( sprintf( __( 'سلام %s', 'notan-academy' ), $coach_name ) ); ?></h2>
						<div class="notan-fe-meta" style="font-size:12px;"><?php echo esc_html( $coach_prof ? (string) ( $coach_prof['specialty'] ?: __( 'به پنل مربی نوتان خوش آمدید', 'notan-academy' ) ) : __( 'به پنل مربی نوتان خوش آمدید', 'notan-academy' ) ); ?></div>
					</div>
				</div>

				<div class="notan-dash-header-actions">
					<span class="notan-dash-date-pill">
						<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
						<span><?php echo esc_html( $jalali_today ); ?></span>
					</span>
					<button type="button" class="notan-dash-bell-btn" data-notan-jump-tab="notifications" aria-label="<?php esc_attr_e( 'اطلاعیه‌ها', 'notan-academy' ); ?>">
						<?php echo $nav_icons['notifications']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php if ( $unread_count > 0 ) : ?>
							<span class="notan-dash-bell-dot"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (string) $unread_count ) ); ?></span>
						<?php endif; ?>
					</button>
					<button type="button" class="notan-fe-btn" data-notan-jump-tab="plans">+ <?php esc_html_e( 'برنامه جدید', 'notan-academy' ); ?></button>
					<button type="button" class="notan-dash-menu-trigger" data-notan-mobile-menu-toggle aria-expanded="false">
						<span><?php esc_html_e( 'فهرست پنل', 'notan-academy' ); ?></span>
					</button>
				</div>
			</div>

			<!-- 1. Overview (Reference 1 & 3 Coach Workspace) -->
			<div class="notan-fe-pane is-active" data-notan-pane="overview">
				<div class="notan-fe-kpi-row">
					<div class="notan-fe-kpi"><span><?php esc_html_e( 'ورزشکاران فعال', 'notan-academy' ); ?></span><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $kpis['assigned_athletes'] ) ); ?></strong></div>
					<div class="notan-fe-kpi"><span><?php esc_html_e( 'کلاس‌ها و دوره‌های فعال', 'notan-academy' ); ?></span><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( count( $course_items ) + count( $class_items ) ) ); ?></strong></div>
					<div class="notan-fe-kpi"><span><?php esc_html_e( 'برنامه‌های فعال', 'notan-academy' ); ?></span><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( count( $assignments ) ) ); ?></strong></div>
					<div class="notan-fe-kpi"><span><?php esc_html_e( 'گزارش‌های جدید بی‌پاسخ', 'notan-academy' ); ?></span><strong style="color:<?php echo count( $pending_reports ) > 0 ? '#B91C1C' : 'var(--nt-brand-700)'; ?>;"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $kpis['pending_reports'] ) ); ?></strong></div>
				</div>

				<div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px;">
					<button type="button" class="notan-fe-btn notan-fe-btn--ghost" data-notan-jump-tab="attendance"><?php esc_html_e( 'ثبت حضور کلاس امروز', 'notan-academy' ); ?></button>
					<button type="button" class="notan-fe-btn notan-fe-btn--ghost" data-notan-jump-tab="exercises"><?php esc_html_e( 'انتخاب حرکت از بانک', 'notan-academy' ); ?></button>
					<button type="button" class="notan-fe-btn notan-fe-btn--ghost" data-notan-jump-tab="chat"><?php esc_html_e( 'پاسخ پیام شاگردان', 'notan-academy' ); ?></button>
					<button type="button" class="notan-fe-btn notan-fe-btn--ghost" data-notan-jump-tab="customizer"><?php esc_html_e( 'ویرایش برنامه اختصاصی شاگرد', 'notan-academy' ); ?></button>
				</div>

				<div class="notan-fe-split-7-5">
					<div class="notan-chart-card">
						<div class="notan-fe-head" style="margin-bottom:10px;">
							<h3 style="margin:0;font-size:16px;font-weight:800;"><?php esc_html_e( 'وضعیت ورزشکاران', 'notan-academy' ); ?></h3>
							<span class="notan-fe-badge is-done"><?php echo esc_html( sprintf( __( 'پایبندی: %s', 'notan-academy' ), Notan_Academy_Jalali::to_persian_digits( (int) ( $adherence['avg_completion_percent'] ?? 0 ) . '%' ) ) ); ?></span>
						</div>
						<div class="notan-donut-wrap">
							<svg width="132" height="132" viewBox="0 0 120 120" role="img" aria-label="<?php esc_attr_e( 'توزیع وضعیت ورزشکاران', 'notan-academy' ); ?>">
								<circle cx="60" cy="60" r="44" fill="none" stroke="#E5ECE9" stroke-width="14" />
								<?php if ( count( $athlete_list ) > 0 ) : ?>
									<?php if ( $seg_prog_len > 0 ) : ?>
										<circle cx="60" cy="60" r="44" fill="none" stroke="#00A878" stroke-width="14" stroke-dasharray="<?php echo esc_attr( round( $seg_prog_len, 2 ) . ' ' . round( $donut_circ, 2 ) ); ?>" transform="rotate(-90 60 60)" />
									<?php endif; ?>
									<?php if ( $seg_idle_len > 0 ) : ?>
										<circle cx="60" cy="60" r="44" fill="none" stroke="#19C99A" stroke-width="14" stroke-dasharray="<?php echo esc_attr( round( $seg_idle_len, 2 ) . ' ' . round( $donut_circ, 2 ) ); ?>" stroke-dashoffset="<?php echo esc_attr( (string) ( -round( $seg_prog_len, 2 ) ) ); ?>" transform="rotate(-90 60 60)" />
									<?php endif; ?>
									<?php if ( $seg_inact_len > 0 ) : ?>
										<circle cx="60" cy="60" r="44" fill="none" stroke="#D1DDD8" stroke-width="14" stroke-dasharray="<?php echo esc_attr( round( $seg_inact_len, 2 ) . ' ' . round( $donut_circ, 2 ) ); ?>" stroke-dashoffset="<?php echo esc_attr( (string) ( -round( $seg_prog_len + $seg_idle_len, 2 ) ) ); ?>" transform="rotate(-90 60 60)" />
									<?php endif; ?>
								<?php endif; ?>
								<text x="60" y="57" text-anchor="middle" font-size="20" font-weight="800" fill="#152522"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (string) count( $athlete_list ) ) ); ?></text>
								<text x="60" y="75" text-anchor="middle" font-size="11" fill="#71817C"><?php esc_html_e( 'نفر', 'notan-academy' ); ?></text>
							</svg>

							<div class="notan-donut-legend">
								<div class="notan-donut-legend-row">
									<span><span class="notan-donut-dot" style="background:#00A878;"></span><?php esc_html_e( 'در برنامه فعال', 'notan-academy' ); ?></span>
									<strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (string) $ath_in_program_cnt ) ); ?></strong>
								</div>
								<div class="notan-donut-legend-row">
									<span><span class="notan-donut-dot" style="background:#19C99A;"></span><?php esc_html_e( 'فعال بدون برنامه', 'notan-academy' ); ?></span>
									<strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (string) $ath_no_program_cnt ) ); ?></strong>
								</div>
								<div class="notan-donut-legend-row">
									<span><span class="notan-donut-dot" style="background:#D1DDD8;"></span><?php esc_html_e( 'متوقف / غیرفعال', 'notan-academy' ); ?></span>
									<strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (string) $ath_inactive_cnt ) ); ?></strong>
								</div>
							</div>
						</div>
					</div>

					<div class="notan-fe-card">
						<div class="notan-fe-head" style="margin-bottom:10px;">
							<h3 style="margin:0;font-size:16px;font-weight:800;"><?php esc_html_e( 'کلاس‌ها و گزارش‌های در انتظار', 'notan-academy' ); ?></h3>
							<button type="button" class="notan-fe-btn notan-fe-btn--ghost" data-notan-jump-tab="reports"><?php esc_html_e( 'همه گزارش‌ها', 'notan-academy' ); ?></button>
						</div>

						<?php if ( empty( $class_items ) && empty( $course_items ) && empty( $pending_reports ) ) : ?>
							<div class="notan-empty-state"><?php esc_html_e( 'هنوز کلاس، دوره یا گزارش بی‌پاسخی برای شما ثبت نشده است.', 'notan-academy' ); ?></div>
						<?php else : ?>
							<?php foreach ( array_slice( $class_items, 0, 2 ) as $cls ) : ?>
								<div style="padding:10px 12px;margin-bottom:8px;border-radius:10px;background:var(--nt-mist-100);border:1px solid var(--nt-mist-200);display:flex;justify-content:space-between;align-items:center;gap:8px;">
									<div>
										<strong style="display:block;font-size:13px;"><?php echo esc_html( (string) $cls['title'] ); ?></strong>
										<span class="notan-fe-meta" style="font-size:11px;"><?php echo esc_html( (string) ( $cls['schedule_text'] ?? '' ) ); ?></span>
									</div>
									<button type="button" class="notan-fe-btn" data-notan-jump-tab="attendance"><?php esc_html_e( 'ثبت حضور', 'notan-academy' ); ?></button>
								</div>
							<?php endforeach; ?>

							<?php foreach ( array_slice( $pending_reports, 0, 3 ) as $rep ) : ?>
								<div style="padding:10px 0;border-bottom:1px solid var(--nt-mist-200);display:flex;justify-content:space-between;align-items:center;gap:10px;">
									<div>
										<strong><?php echo esc_html( (string) ( $rep->athlete_name ?? '#' . $rep->user_id ) ); ?></strong>
										<span class="notan-fe-meta">· <?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) ( $rep->completion_percent ?? 0 ) . '%' ) ); ?></span>
										<div class="notan-fe-meta" style="margin-top:3px;"><?php echo esc_html( wp_trim_words( (string) ( $rep->notes ?? '' ), 12 ) ); ?></div>
									</div>
									<button type="button" class="notan-fe-btn notan-fe-btn--ghost" data-notan-jump-tab="reports"><?php esc_html_e( 'پاسخ', 'notan-academy' ); ?></button>
								</div>
							<?php endforeach; ?>
						<?php endif; ?>
					</div>
				</div>
			</div>

			<!-- 2. Assigned Athletes & Health Alerts -->
			<div class="notan-fe-pane" data-notan-pane="athletes">
				<div class="notan-fe-card">
					<h3><?php esc_html_e( 'ورزشکاران تحت نظر مربی و وضعیت آسیب‌دیدگی', 'notan-academy' ); ?></h3>
					<div style="overflow-x:auto;">
						<table class="notan-fe-table">
							<thead><tr><th><?php esc_html_e( 'کد عضویت', 'notan-academy' ); ?></th><th><?php esc_html_e( 'نام ورزشکار', 'notan-academy' ); ?></th><th><?php esc_html_e( 'هشدار سلامت / آسیب', 'notan-academy' ); ?></th><th><?php esc_html_e( 'وضعیت', 'notan-academy' ); ?></th></tr></thead>
							<tbody>
								<?php if ( empty( $athlete_list ) ) : ?>
									<tr><td colspan="4"><?php esc_html_e( 'هنوز شاگردی به شما تخصیص داده نشده است.', 'notan-academy' ); ?></td></tr>
								<?php else : ?>
									<?php foreach ( $athlete_list as $ath ) : ?>
										<?php
										$hp     = is_array( $ath['health_profile'] ?? null ) ? $ath['health_profile'] : array();
										$injury = trim( (string) ( $hp['injuries'] ?? '' ) . ' ' . ( $hp['joint_issues'] ?? '' ) . ' ' . ( $hp['spine_back_issues'] ?? '' ) );
										?>
										<tr>
											<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (string) $ath['member_code'] ) ); ?></td>
											<td><strong><?php echo esc_html( (string) $ath['display_name'] ); ?></strong></td>
											<td><?php echo '' !== $injury ? esc_html( $injury ) : ( ! empty( $hp['has_injury_flag'] ) ? esc_html__( 'نیازمند احتیاط', 'notan-academy' ) : '—' ); ?></td>
											<td><?php echo esc_html( Notan_Academy_Jalali::status_label( (string) $ath['status'] ) ); ?></td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</div>
			</div>

			<!-- 3. Training Plans Manager & Assignment -->
			<div class="notan-fe-pane" data-notan-pane="plans">
				<div class="notan-fe-card">
					<div class="notan-fe-head">
						<div>
							<h3><?php esc_html_e( 'مدیریت برنامه‌های تمرینی (فردی و الگوهای قابل تکرار)', 'notan-academy' ); ?></h3>
							<div class="notan-seg-group" style="margin-top:8px;">
								<button type="button" class="notan-seg-btn is-active" data-notan-plan-filter="all"><?php esc_html_e( 'همه برنامه‌ها', 'notan-academy' ); ?></button>
								<button type="button" class="notan-seg-btn" data-notan-plan-filter="individual"><?php esc_html_e( 'اختصاصی ورزشکار', 'notan-academy' ); ?></button>
								<button type="button" class="notan-seg-btn" data-notan-plan-filter="reusable"><?php esc_html_e( 'الگوهای قابل تکرار', 'notan-academy' ); ?></button>
							</div>
						</div>
						<button type="button" class="notan-fe-btn" data-notan-jump-tab="exercises">+ <?php esc_html_e( 'انتخاب حرکت از بانک', 'notan-academy' ); ?></button>
					</div>

					<?php if ( empty( $plans ) ) : ?>
						<div class="notan-empty-state"><?php esc_html_e( 'هنوز برنامه‌ای نساخته‌اید. از فرم پایین اولین برنامه تمرینی خود را ایجاد کنید.', 'notan-academy' ); ?></div>
					<?php else : ?>
						<div class="notan-fe-grid">
							<?php foreach ( $plans as $pl ) : ?>
								<?php $kind = ! empty( $pl->is_template ) ? 'reusable' : 'individual'; ?>
								<div class="notan-fe-card" data-notan-plan-card data-plan-kind="<?php echo esc_attr( $kind ); ?>" style="background:var(--nt-mist-100);margin-bottom:0;">
									<div class="notan-fe-meta" style="font-size:11px;margin-bottom:4px;"><?php echo 'reusable' === $kind ? esc_html__( 'الگوی قابل تکرار', 'notan-academy' ) : esc_html__( 'اختصاصی ورزشکار', 'notan-academy' ); ?> · <?php echo esc_html( Notan_Academy_Jalali::delivery_label( (string) $pl->training_type ) ); ?></div>
									<strong style="display:block;margin-bottom:6px;"><?php echo esc_html( (string) $pl->title ); ?></strong>
									<div class="notan-fe-meta" style="margin-bottom:10px;"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) ( $pl->total_sessions ?? 12 ) . ' جلسه' ) ); ?><?php if ( ! empty( $pl->duration_label ) ) : ?> · <?php echo esc_html( (string) $pl->duration_label ); ?><?php endif; ?></div>
									<form class="notan-fe-form" data-notan-ajax="notan_academy_save_training_plan" data-notan-reload style="display:inline-flex;gap:6px;align-items:center;">
										<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
										<input type="hidden" name="source_plan_id" value="<?php echo esc_attr( (string) $pl->id ); ?>" />
										<button type="submit" class="notan-fe-btn notan-fe-btn--ghost"><?php esc_html_e( 'تکثیر برنامه', 'notan-academy' ); ?></button>
									</form>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>

				<div class="notan-fe-grid-2">
					<div class="notan-fe-card" style="margin-bottom:0;">
						<h3><?php esc_html_e( 'ایجاد برنامه تمرینی جدید', 'notan-academy' ); ?></h3>
						<form class="notan-fe-form" data-notan-ajax="notan_academy_save_training_plan" data-notan-reload>
							<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
							<label><?php esc_html_e( 'عنوان برنامه', 'notan-academy' ); ?><input type="text" name="title" required placeholder="<?php esc_attr_e( 'مثلاً هایپرتروفی ۳ ماهه — فاز اول', 'notan-academy' ); ?>" /></label>
							<div class="notan-fe-form-row-2">
								<label><?php esc_html_e( 'نوع اجرا', 'notan-academy' ); ?>
									<select name="training_type">
										<option value="online"><?php esc_html_e( 'آنلاین', 'notan-academy' ); ?></option>
										<option value="in-person"><?php esc_html_e( 'حضوری', 'notan-academy' ); ?></option>
									</select>
								</label>
								<label><?php esc_html_e( 'تعداد کل جلسات', 'notan-academy' ); ?><input type="number" name="total_sessions" value="12" min="1" /></label>
							</div>
							<div class="notan-fe-form-row-2">
								<label><?php esc_html_e( 'مدت زمان (برچسب)', 'notan-academy' ); ?><input type="text" name="duration_label" placeholder="۱۲ هفته" /></label>
								<label style="flex-direction:row;align-items:center;gap:6px;align-self:end;padding-bottom:8px;font-weight:500;">
									<input type="checkbox" name="is_template" value="1" style="width:auto;" />
									<?php esc_html_e( 'ذخیره به‌عنوان الگوی قابل تکرار', 'notan-academy' ); ?>
								</label>
							</div>
							<label><?php esc_html_e( 'توضیحات کلی برنامه', 'notan-academy' ); ?><textarea name="description" rows="2"></textarea></label>
							<button type="submit" class="notan-fe-btn"><?php esc_html_e( 'ساخت برنامه تمرینی', 'notan-academy' ); ?></button>
						</form>
					</div>

					<div class="notan-fe-card" style="margin-bottom:0;">
						<h3><?php esc_html_e( 'تخصیص برنامه تمرینی به شاگرد', 'notan-academy' ); ?></h3>
						<form class="notan-fe-form" data-notan-ajax="notan_academy_assign_program" data-notan-reload>
							<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
							<label><?php esc_html_e( 'شاگرد', 'notan-academy' ); ?>
								<select name="user_id" required>
									<?php foreach ( $athlete_list as $ath ) : ?>
										<option value="<?php echo esc_attr( (string) $ath['user_id'] ); ?>"><?php echo esc_html( (string) $ath['display_name'] ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<label><?php esc_html_e( 'برنامه تمرینی', 'notan-academy' ); ?>
								<select name="plan_id" required>
									<?php foreach ( $plans as $pl ) : ?>
										<option value="<?php echo esc_attr( (string) $pl->id ); ?>"><?php echo esc_html( (string) $pl->title ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<button type="submit" class="notan-fe-btn"><?php esc_html_e( 'تخصیص برنامه به ورزشکار', 'notan-academy' ); ?></button>
						</form>
					</div>
				</div>
			</div>

			<!-- 4. Per-Athlete Workout Customizer -->
			<div class="notan-fe-pane" data-notan-pane="customizer">
				<div class="notan-fe-card">
					<h3><?php esc_html_e( 'شخصی‌سازی تمرین برای یک شاگرد (کاملاً ایزوله از الگوها و سایر ورزشکاران)', 'notan-academy' ); ?></h3>
					<?php if ( empty( $assignments ) ) : ?>
						<div class="notan-empty-state"><?php esc_html_e( 'ابتدا از بخش «برنامه‌های تمرینی» یک برنامه به شاگرد خود اختصاص دهید.', 'notan-academy' ); ?></div>
					<?php else : ?>
						<form class="notan-fe-form" data-notan-ajax="notan_academy_save_workout_item" data-notan-customizer-form>
							<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
							<input type="hidden" name="id" value="0" />
							<label><?php esc_html_e( 'برنامه و شاگرد هدف', 'notan-academy' ); ?>
								<select name="assignment_id" required data-notan-customizer-assignment>
									<?php foreach ( $assignments as $asg ) : ?>
										<?php $au = get_userdata( (int) $asg->user_id ); ?>
										<option value="<?php echo esc_attr( (string) $asg->id ); ?>">
											<?php echo esc_html( ( $au ? $au->display_name : '#' . $asg->user_id ) . ' — ' . ( $asg->plan_title ?? 'برنامه' ) . ' (' . Notan_Academy_Jalali::status_label( (string) $asg->status ) . ')' ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</label>
							<div class="notan-fe-grid" style="grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;">
								<label><?php esc_html_e( 'انتخاب از بانک حرکات', 'notan-academy' ); ?>
									<select name="exercise_id">
										<option value="0">— حرکت دلخواه —</option>
										<?php foreach ( $exercise_list as $ex ) : ?>
											<?php
											$opt_dm   = is_array( $ex['default_metrics'] ?? null ) ? $ex['default_metrics'] : array();
											$opt_sets = (int) ( $opt_dm['sets'] ?? ( $ex['default_sets'] ?? 3 ) );
											$opt_reps = (string) ( $opt_dm['reps'] ?? ( $ex['default_reps'] ?? '10' ) );
											?>
											<option value="<?php echo esc_attr( (string) $ex['id'] ); ?>"
												data-title="<?php echo esc_attr( (string) $ex['title'] ); ?>"
												data-sets="<?php echo esc_attr( (string) $opt_sets ); ?>"
												data-reps="<?php echo esc_attr( $opt_reps ); ?>">
												<?php echo esc_html( $ex['title'] ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</label>
								<label><?php esc_html_e( 'عنوان تمرین اختصاصی', 'notan-academy' ); ?><input type="text" name="title" placeholder="مثلاً اسکوات / دویدن تمپو" /></label>
								<label><?php esc_html_e( 'هفته', 'notan-academy' ); ?><input type="number" name="week_number" value="1" min="1" /></label>
								<label><?php esc_html_e( 'روز', 'notan-academy' ); ?><input type="number" name="day_number" value="1" min="1" /></label>
								<label><?php esc_html_e( 'ست هدف', 'notan-academy' ); ?><input type="number" name="target_sets" value="4" min="0" /></label>
								<label><?php esc_html_e( 'تکرار هدف', 'notan-academy' ); ?><input type="text" name="target_reps" value="10" /></label>
								<label><?php esc_html_e( 'وزنه هدف (kg)', 'notan-academy' ); ?><input type="text" name="target_weight_kg" /></label>
								<label><?php esc_html_e( 'پیس / سرعت', 'notan-academy' ); ?><input type="text" name="target_pace" /></label>
							</div>
							<label><?php esc_html_e( 'نکته اختصاصی مربی برای همین ورزشکار', 'notan-academy' ); ?><input type="text" name="coach_notes" /></label>
							<div style="display:flex;gap:8px;flex-wrap:wrap;">
								<button type="submit" class="notan-fe-btn" data-notan-customizer-submit><?php esc_html_e( 'افزودن / بروزرسانی تمرین شاگرد', 'notan-academy' ); ?></button>
								<button type="button" class="notan-fe-btn notan-fe-btn--ghost" style="display:none;" data-notan-customizer-reset><?php esc_html_e( 'انصراف از ویرایش', 'notan-academy' ); ?></button>
								<button type="button" class="notan-fe-btn notan-fe-btn--ghost" data-notan-status-btn="pause"><?php esc_html_e( 'توقف موقت برنامه', 'notan-academy' ); ?></button>
								<button type="button" class="notan-fe-btn notan-fe-btn--ghost" data-notan-status-btn="resume"><?php esc_html_e( 'فعال‌سازی مجدد', 'notan-academy' ); ?></button>
							</div>
						</form>
						<div data-notan-customizer-list style="margin-top:14px;"></div>
					<?php endif; ?>
				</div>
			</div>

			<!-- 5. Exercise Library CRUD -->
			<div class="notan-fe-pane" data-notan-pane="exercises">
				<div class="notan-fe-card">
					<div class="notan-fe-head">
						<div>
							<h3><?php esc_html_e( 'بانک حرکات و تمرین‌ها', 'notan-academy' ); ?></h3>
							<div class="notan-fe-meta"><?php esc_html_e( 'پشتیبانی از ویدئو، GIF، صوت، تصویر شاخص و افزودن مستقیم به برنامه شاگرد', 'notan-academy' ); ?></div>
						</div>
					</div>
					<div class="notan-fe-form-row-2" style="margin-bottom:14px;">
						<input type="text" data-notan-ex-search placeholder="<?php esc_attr_e( 'جستجوی نام حرکت یا عضله هدف...', 'notan-academy' ); ?>" style="padding:9px 11px;border:1px solid var(--nt-mist-300);border-radius:10px;" />
						<select data-notan-ex-cat style="padding:9px 11px;border:1px solid var(--nt-mist-300);border-radius:10px;">
							<option value="all"><?php esc_html_e( 'همه دسته‌ها و رشته‌ها', 'notan-academy' ); ?></option>
							<option value="bodybuilding"><?php esc_html_e( 'بدنسازی', 'notan-academy' ); ?></option>
							<option value="athletics"><?php esc_html_e( 'دو و میدانی', 'notan-academy' ); ?></option>
							<option value="mobility"><?php esc_html_e( 'اصلاحی و تحرک', 'notan-academy' ); ?></option>
							<option value="general"><?php esc_html_e( 'عمومی', 'notan-academy' ); ?></option>
						</select>
					</div>

					<?php if ( empty( $exercise_list ) ) : ?>
						<div class="notan-empty-state" style="margin-bottom:16px;"><?php esc_html_e( 'هنوز حرکتی در بانک ثبت نشده است. از فرم زیر حرکت جدید بسازید.', 'notan-academy' ); ?></div>
					<?php else : ?>
						<div class="notan-fe-grid-2" style="margin-bottom:18px;">
							<?php foreach ( $exercise_list as $ex ) : ?>
								<?php
								$ex_id   = (int) $ex['id'];
								$ex_cat  = (string) ( $ex['discipline_code'] ?? $ex['category'] ?? 'general' );
								$ex_dm   = is_array( $ex['default_metrics'] ?? null ) ? $ex['default_metrics'] : array();
								$ex_sets = (int) ( $ex_dm['sets'] ?? ( $ex['default_sets'] ?? 3 ) );
								$ex_reps = (string) ( $ex_dm['reps'] ?? ( $ex['default_reps'] ?? '10' ) );
								$can_del = ( (int) ( $ex['created_by'] ?? 0 ) === (int) $coach_uid )
									|| current_user_can( 'notan_manage_academy' )
									|| current_user_can( 'notan_manage_training_templates' )
									|| current_user_can( 'manage_options' );
								$ex_json = wp_json_encode( $ex, JSON_UNESCAPED_UNICODE );
								?>
								<div class="notan-fe-card" data-notan-ex-card data-ex-cat="<?php echo esc_attr( $ex_cat ); ?>" data-ex-text="<?php echo esc_attr( mb_strtolower( (string) $ex['title'] . ' ' . (string) ( $ex['muscle_groups'] ?? '' ) ) ); ?>" style="background:var(--nt-mist-100);margin-bottom:0;">
									<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;">
										<div>
											<div class="notan-fe-meta" style="font-size:11px;"><?php echo esc_html( (string) ( $ex['category'] ?: $ex_cat ) . ' · ' . (string) ( $ex['equipment'] ?? '' ) ); ?></div>
											<strong style="display:block;margin:4px 0;"><?php echo esc_html( (string) $ex['title'] ); ?></strong>
											<div class="notan-fe-meta" style="font-size:12px;"><?php echo esc_html( (string) ( $ex['muscle_groups'] ?? '' ) ); ?></div>
										</div>
										<span class="notan-fe-badge"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $ex_sets . '×' . $ex_reps ) ); ?></span>
									</div>
									<?php if ( ! empty( $ex['instructions'] ) ) : ?>
										<p class="notan-fe-meta" style="margin:8px 0;font-size:12px;"><?php echo esc_html( wp_trim_words( (string) $ex['instructions'], 16 ) ); ?></p>
									<?php endif; ?>
									<div style="display:flex;gap:6px;flex-wrap:wrap;padding-top:10px;border-top:1px solid var(--nt-mist-200);">
										<button type="button" class="notan-fe-btn" data-notan-pick-ex="<?php echo esc_attr( (string) $ex_id ); ?>"><?php esc_html_e( 'افزودن به جلسه', 'notan-academy' ); ?></button>
										<button type="button" class="notan-fe-btn notan-fe-btn--ghost" data-notan-edit-ex="<?php echo esc_attr( (string) $ex_json ); ?>"><?php esc_html_e( 'ویرایش', 'notan-academy' ); ?></button>
										<?php if ( $can_del ) : ?>
											<button type="button" class="notan-fe-btn notan-btn-danger-outline" data-notan-del-ex="<?php echo esc_attr( (string) $ex_id ); ?>"><?php esc_html_e( 'حذف', 'notan-academy' ); ?></button>
										<?php endif; ?>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>

				<div class="notan-fe-card">
					<h3 id="notan-ex-form-title"><?php esc_html_e( 'افزودن / ویرایش حرکت در بانک حرکات', 'notan-academy' ); ?></h3>
					<form class="notan-fe-form" data-notan-ajax="notan_academy_save_exercise" data-notan-ex-form data-notan-reload>
						<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
						<input type="hidden" name="id" value="0" />
						<div class="notan-fe-form-row-2">
							<label><?php esc_html_e( 'عنوان حرکت', 'notan-academy' ); ?><input type="text" name="title" required /></label>
							<label><?php esc_html_e( 'رشته / شاخه', 'notan-academy' ); ?>
								<select name="discipline_code">
									<option value="bodybuilding"><?php esc_html_e( 'بدنسازی', 'notan-academy' ); ?></option>
									<option value="athletics"><?php esc_html_e( 'دو و میدانی', 'notan-academy' ); ?></option>
									<option value="mobility"><?php esc_html_e( 'اصلاحی و تحرک', 'notan-academy' ); ?></option>
									<option value="general"><?php esc_html_e( 'عمومی', 'notan-academy' ); ?></option>
								</select>
							</label>
						</div>
						<div class="notan-fe-grid" style="grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;">
							<label><?php esc_html_e( 'عضلات هدف', 'notan-academy' ); ?><input type="text" name="muscle_groups" placeholder="چهارسر ران، سرینی" /></label>
							<label><?php esc_html_e( 'تجهیزات', 'notan-academy' ); ?><input type="text" name="equipment" placeholder="هالتر / وزن بدن" /></label>
							<label><?php esc_html_e( 'ست پیش‌فرض', 'notan-academy' ); ?><input type="number" name="default_sets" value="3" min="0" /></label>
							<label><?php esc_html_e( 'تکرار پیش‌فرض', 'notan-academy' ); ?><input type="text" name="default_reps" value="10" /></label>
							<label><?php esc_html_e( 'استراحت (ثانیه)', 'notan-academy' ); ?><input type="number" name="default_rest_seconds" value="90" min="0" /></label>
						</div>
						<div class="notan-fe-grid" style="grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;">
							<label><?php esc_html_e( 'لینک ویدئو (اختیاری)', 'notan-academy' ); ?><input type="url" name="video_url" /></label>
							<label><?php esc_html_e( 'لینک تصویر / GIF (اختیاری)', 'notan-academy' ); ?><input type="url" name="image_url" /></label>
							<label><?php esc_html_e( 'لینک فایل صوتی (اختیاری)', 'notan-academy' ); ?><input type="url" name="audio_url" /></label>
						</div>
						<label><?php esc_html_e( 'دستورالعمل اجرا', 'notan-academy' ); ?><textarea name="instructions" rows="2"></textarea></label>
						<label><?php esc_html_e( 'آپلود رسانه حرکت (تصویر، GIF یا ویدئو)', 'notan-academy' ); ?><input type="file" name="media_file" /></label>
						<div style="display:flex;gap:8px;flex-wrap:wrap;">
							<button type="submit" class="notan-fe-btn"><?php esc_html_e( 'ذخیره حرکت در بانک', 'notan-academy' ); ?></button>
							<button type="button" class="notan-fe-btn notan-fe-btn--ghost" style="display:none;" data-notan-ex-reset><?php esc_html_e( 'حرکت جدید', 'notan-academy' ); ?></button>
						</div>
					</form>
				</div>
			</div>

			<!-- 6. Bulk Attendance Desk + Single Session Fallback -->
			<div class="notan-fe-pane" data-notan-pane="attendance">
				<div class="notan-fe-card">
					<h3><?php esc_html_e( 'ثبت حضور و غیاب گروهی کلاس یا دوره', 'notan-academy' ); ?></h3>
					<form class="notan-fe-form" data-notan-bulk-att-form>
						<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
						<div class="notan-fe-form-row-2">
							<label><?php esc_html_e( 'کلاس یا دوره هدف', 'notan-academy' ); ?>
								<select name="target" data-notan-roster-target>
									<option value=""><?php esc_html_e( 'انتخاب کلاس یا دوره برای بارگذاری لیست...', 'notan-academy' ); ?></option>
									<?php foreach ( $class_items as $cls ) : ?>
										<option value="<?php echo esc_attr( 'class_' . $cls['id'] ); ?>"><?php echo esc_html( __( 'کلاس:', 'notan-academy' ) . ' ' . $cls['title'] ); ?></option>
									<?php endforeach; ?>
									<?php foreach ( $course_items as $crs ) : ?>
										<option value="<?php echo esc_attr( 'course_' . $crs['id'] ); ?>"><?php echo esc_html( __( 'دوره:', 'notan-academy' ) . ' ' . $crs['title'] ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<label><?php esc_html_e( 'تاریخ جلسه', 'notan-academy' ); ?><input type="date" name="session_date" value="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" required /></label>
						</div>
						<div data-notan-roster-box>
							<div class="notan-empty-state"><?php esc_html_e( 'پس از انتخاب کلاس یا دوره، اسامی ورزشکاران ثبت‌نام‌شده با دکمه‌های حاضر/تاخیر/غایب نمایش داده می‌شود.', 'notan-academy' ); ?></div>
						</div>
						<button type="submit" class="notan-fe-btn" style="display:none;" data-notan-bulk-att-submit><?php esc_html_e( 'ذخیره لیست حضور امروز', 'notan-academy' ); ?></button>
					</form>
				</div>

				<div class="notan-fe-card">
					<h3><?php esc_html_e( 'ثبت حضور تکی / جلسه اختصاصی شاگرد', 'notan-academy' ); ?></h3>
					<form class="notan-fe-form" data-notan-ajax="notan_academy_record_attendance" data-notan-reload>
						<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
						<div class="notan-fe-grid" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;">
							<label><?php esc_html_e( 'ورزشکار', 'notan-academy' ); ?>
								<select name="athlete_user_id" required>
									<?php foreach ( $athlete_list as $ath ) : ?>
										<option value="<?php echo esc_attr( (string) $ath['user_id'] ); ?>"><?php echo esc_html( (string) $ath['display_name'] ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<label><?php esc_html_e( 'تاریخ', 'notan-academy' ); ?><input type="date" name="session_date" value="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" required /></label>
							<label><?php esc_html_e( 'وضعیت', 'notan-academy' ); ?>
								<select name="status">
									<option value="present"><?php esc_html_e( 'حاضر', 'notan-academy' ); ?></option>
									<option value="late"><?php esc_html_e( 'تاخیر', 'notan-academy' ); ?></option>
									<option value="absent"><?php esc_html_e( 'غایب', 'notan-academy' ); ?></option>
									<option value="excused"><?php esc_html_e( 'موجه', 'notan-academy' ); ?></option>
								</select>
							</label>
						</div>
						<button type="submit" class="notan-fe-btn notan-fe-btn--ghost"><?php esc_html_e( 'ثبت حضور تکی', 'notan-academy' ); ?></button>
					</form>
				</div>
			</div>

			<!-- 7. Coach Courses -->
			<div class="notan-fe-pane" data-notan-pane="courses">
				<div class="notan-fe-card">
					<h3><?php esc_html_e( 'دوره‌های آموزشی بومی تحت تدریس شما', 'notan-academy' ); ?></h3>
					<?php if ( empty( $course_items ) ) : ?>
						<div class="notan-empty-state"><?php esc_html_e( 'در حال حاضر دوره آموزشی بومی به شما تخصیص داده نشده است.', 'notan-academy' ); ?></div>
					<?php else : ?>
						<div style="overflow-x:auto;">
							<table class="notan-fe-table">
								<thead>
									<tr>
										<th><?php esc_html_e( 'عنوان دوره', 'notan-academy' ); ?></th>
										<th><?php esc_html_e( 'نوع / سطح', 'notan-academy' ); ?></th>
										<th><?php esc_html_e( 'جلسات', 'notan-academy' ); ?></th>
										<th><?php esc_html_e( 'هنرجویان فعال', 'notan-academy' ); ?></th>
										<th><?php esc_html_e( 'وضعیت', 'notan-academy' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $course_items as $crs ) : ?>
										<tr>
											<td><strong><?php echo esc_html( (string) $crs['title'] ); ?></strong></td>
											<td><?php echo esc_html( (string) $crs['course_type_label'] . ' · ' . (string) $crs['difficulty_label'] ); ?></td>
											<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) $crs['sessions_count'] ) ); ?></td>
											<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) $crs['enrolled_count'] ) ); ?></td>
											<td><?php echo esc_html( Notan_Academy_Jalali::status_label( (string) $crs['status'] ) ); ?></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
				</div>
			</div>

			<!-- 8. Weekly Reports Review Queue -->
			<div class="notan-fe-pane" data-notan-pane="reports">
				<div class="notan-fe-card">
					<h3><?php esc_html_e( 'صف بررسی گزارش‌های هفتگی شاگردان', 'notan-academy' ); ?></h3>
					<?php if ( empty( $reports ) ) : ?>
						<div class="notan-empty-state"><?php esc_html_e( 'هنوز گزارشی از طرف شاگردان ثبت نشده است.', 'notan-academy' ); ?></div>
					<?php else : ?>
						<?php foreach ( $reports as $rep ) : ?>
							<div style="padding:12px 0;border-bottom:1px solid var(--nt-mist-200);">
								<strong><?php echo esc_html( (string) ( $rep->athlete_name ?? '#' . $rep->user_id ) ); ?></strong>
								<div class="notan-fe-meta">
									<?php echo esc_html( Notan_Academy_Jalali::format_date( (string) $rep->created_at ) ); ?> ·
									<?php echo esc_html( (string) ( $rep->feeling ?? '' ) ); ?> ·
									<?php echo esc_html( Notan_Academy_Jalali::status_label( (string) ( $rep->review_status ?? 'pending' ) ) ); ?>
								</div>
								<p><?php echo esc_html( (string) ( $rep->notes ?? '' ) ); ?></p>
								<?php if ( ! empty( $rep->coach_reply ) ) : ?>
									<div class="notan-fe-alert notan-fe-alert--success"><?php echo esc_html( (string) $rep->coach_reply ); ?></div>
								<?php else : ?>
									<form class="notan-fe-form" data-notan-ajax="notan_academy_coach_reply_report" data-notan-reload>
										<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
										<input type="hidden" name="report_id" value="<?php echo esc_attr( (string) $rep->id ); ?>" />
										<label><?php esc_html_e( 'وضعیت بررسی', 'notan-academy' ); ?>
											<select name="review_status">
												<option value="reviewed"><?php esc_html_e( 'تایید و بررسی‌شده', 'notan-academy' ); ?></option>
												<option value="needs_followup"><?php esc_html_e( 'نیازمند پیگیری مربی', 'notan-academy' ); ?></option>
											</select>
										</label>
										<textarea name="coach_reply" rows="2" placeholder="<?php esc_attr_e( 'پاسخ و اصلاحیه مربی...', 'notan-academy' ); ?>" required></textarea>
										<button type="submit" class="notan-fe-btn"><?php esc_html_e( 'ثبت پاسخ مربی', 'notan-academy' ); ?></button>
									</form>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
			</div>

			<!-- 9. 2-Column Messaging & Internal Notes -->
			<div class="notan-fe-pane" data-notan-pane="chat">
				<div class="notan-fe-card">
					<h3><?php esc_html_e( 'گفت‌وگو با شاگرد و یادداشت محرمانه مربی', 'notan-academy' ); ?></h3>
					<?php if ( empty( $athlete_list ) ) : ?>
						<div class="notan-empty-state"><?php esc_html_e( 'هنوز شاگردی برای گفت‌وگو اختصاص نیافته است.', 'notan-academy' ); ?></div>
					<?php else : ?>
						<div class="notan-msg-shell">
							<div class="notan-msg-list">
								<div class="notan-fe-meta" style="font-weight:700;margin-bottom:4px;"><?php esc_html_e( 'گفت‌وگوهای فعال', 'notan-academy' ); ?></div>
								<?php foreach ( $athlete_list as $aidx => $ath ) : ?>
									<button type="button"
										class="notan-msg-thread-btn <?php echo 0 === $aidx ? 'is-active' : ''; ?>"
										data-notan-chat-pick="<?php echo esc_attr( (string) $ath['user_id'] ); ?>">
										<?php echo esc_html( (string) $ath['display_name'] ); ?>
									</button>
								<?php endforeach; ?>
							</div>
							<div>
								<form class="notan-fe-form" data-notan-ajax="notan_academy_send_message" data-notan-coach-chat-form>
									<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
									<input type="hidden" name="coach_user_id" value="<?php echo esc_attr( (string) $coach_uid ); ?>" />
									<label><?php esc_html_e( 'شاگرد فعال در گفت‌وگو', 'notan-academy' ); ?>
										<select name="athlete_user_id" data-notan-chat-athlete required>
											<?php foreach ( $athlete_list as $ath ) : ?>
												<option value="<?php echo esc_attr( (string) $ath['user_id'] ); ?>"><?php echo esc_html( (string) $ath['display_name'] ); ?></option>
											<?php endforeach; ?>
										</select>
									</label>
									<div class="notan-chat-box" data-notan-coach-thread style="margin:6px 0;"></div>
									<label><?php esc_html_e( 'نوع پیام', 'notan-academy' ); ?>
										<select name="message_type">
											<option value="text"><?php esc_html_e( 'پیام به ورزشکار (قابل مشاهده برای شاگرد)', 'notan-academy' ); ?></option>
											<option value="internal_note"><?php esc_html_e( 'یادداشت محرمانه مربی (کاملاً مخفی از ورزشکار)', 'notan-academy' ); ?></option>
										</select>
									</label>
									<textarea name="body" rows="2" placeholder="<?php esc_attr_e( 'متن پیام یا یادداشت محرمانه...', 'notan-academy' ); ?>" required></textarea>
									<label><?php esc_html_e( 'فایل پیوست مجاز', 'notan-academy' ); ?><input type="file" name="attachment" /></label>
									<button type="submit" class="notan-fe-btn"><?php esc_html_e( 'ارسال پیام', 'notan-academy' ); ?></button>
								</form>
							</div>
						</div>
					<?php endif; ?>
				</div>
			</div>

			<!-- 10. Notifications Center -->
			<div class="notan-fe-pane" data-notan-pane="notifications">
				<div class="notan-fe-card">
					<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
					<div class="notan-fe-head">
						<div>
							<h3><?php esc_html_e( 'اعلان‌ها', 'notan-academy' ); ?></h3>
							<div class="notan-seg-group" style="margin-top:8px;">
								<button type="button" class="notan-seg-btn is-active" data-notan-notif-filter="all"><?php esc_html_e( 'همه', 'notan-academy' ); ?></button>
								<button type="button" class="notan-seg-btn" data-notan-notif-filter="unread"><?php esc_html_e( 'خوانده‌نشده', 'notan-academy' ); ?></button>
							</div>
						</div>
						<button type="button" class="notan-fe-btn notan-fe-btn--ghost" data-notan-mark-read="0"><?php esc_html_e( 'خواندن همه', 'notan-academy' ); ?></button>
					</div>
					<?php if ( empty( $notif_data['items'] ) ) : ?>
						<div class="notan-empty-state"><?php esc_html_e( 'اعلان جدیدی ندارید.', 'notan-academy' ); ?></div>
					<?php else : ?>
						<?php foreach ( $notif_data['items'] as $n ) : ?>
							<?php $is_unread = empty( $n->is_read ) && empty( $n->read_at ); ?>
							<div data-notan-notif-item data-read-state="<?php echo $is_unread ? 'unread' : 'read'; ?>" style="padding:10px 0;border-bottom:1px solid var(--nt-mist-200);">
								<strong><?php echo esc_html( (string) $n->title ); ?></strong>
								<p style="margin:4px 0;font-size:13px;"><?php echo esc_html( (string) $n->message ); ?></p>
								<div class="notan-fe-meta"><?php echo esc_html( Notan_Academy_Jalali::format_date( (string) $n->created_at, true ) ); ?></div>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
			</div>

			<!-- 11. Coach Profile & Availability -->
			<div class="notan-fe-pane" data-notan-pane="coach_profile">
				<div class="notan-fe-card">
					<h3><?php esc_html_e( 'پروفایل عمومی و زمان‌بندی دسترس‌پذیری مربی', 'notan-academy' ); ?></h3>
					<?php if ( ! $coach_prof ) : ?>
						<div class="notan-empty-state"><?php esc_html_e( 'حساب کاربری شما هنوز به پرونده مربی آکادمی متصل نشده است. با مدیر آکادمی هماهنگ کنید.', 'notan-academy' ); ?></div>
					<?php else : ?>
						<?php $avail = is_array( $coach_prof['availability'] ?? null ) ? $coach_prof['availability'] : array(); ?>
						<form class="notan-fe-form" data-notan-ajax="notan_academy_save_coach_profile" data-notan-reload>
							<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
							<div class="notan-fe-form-row-2">
								<label><?php esc_html_e( 'نام کامل مربی', 'notan-academy' ); ?><input type="text" name="full_name" value="<?php echo esc_attr( (string) $coach_prof['full_name'] ); ?>" required /></label>
								<label><?php esc_html_e( 'تخصص اصلی', 'notan-academy' ); ?><input type="text" name="specialty" value="<?php echo esc_attr( (string) $coach_prof['specialty'] ); ?>" /></label>
							</div>
							<div class="notan-fe-form-row-2">
								<label><?php esc_html_e( 'عنوان مدرک مربیگری', 'notan-academy' ); ?><input type="text" name="credential" value="<?php echo esc_attr( (string) $coach_prof['credential'] ); ?>" /></label>
								<label><?php esc_html_e( 'سال‌های سابقه', 'notan-academy' ); ?><input type="number" name="experience_years" value="<?php echo esc_attr( (string) (int) ( $coach_prof['experience_years'] ?? 0 ) ); ?>" min="0" /></label>
							</div>
							<label><?php esc_html_e( 'معرفی و بیوگرافی کوتاه', 'notan-academy' ); ?><textarea name="bio" rows="3"><?php echo esc_textarea( (string) $coach_prof['bio'] ); ?></textarea></label>
							<label><?php esc_html_e( 'مدارک و گواهینامه‌ها', 'notan-academy' ); ?><textarea name="certifications" rows="2"><?php echo esc_textarea( (string) $coach_prof['certifications'] ); ?></textarea></label>
							<div>
								<strong style="display:block;font-size:13px;margin-bottom:8px;"><?php esc_html_e( 'ساعات حضور و پاسخ‌گویی هفتگی', 'notan-academy' ); ?></strong>
								<div class="notan-fe-grid" style="grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:8px;">
									<?php for ( $si = 0; $si < 3; $si++ ) : ?>
										<?php $slot = $avail[ $si ] ?? array( 'day' => '', 'from' => '16:00', 'to' => '20:00' ); ?>
										<div style="background:var(--nt-mist-100);border:1px solid var(--nt-mist-200);border-radius:8px;padding:10px;display:grid;gap:6px;">
											<select name="avail_days[]">
												<option value=""><?php esc_html_e( '— روز هفته —', 'notan-academy' ); ?></option>
												<?php foreach ( $weekday_labels as $dk => $dl ) : ?>
													<option value="<?php echo esc_attr( $dk ); ?>" <?php selected( (string) ( $slot['day'] ?? '' ), $dk ); ?>><?php echo esc_html( $dl ); ?></option>
												<?php endforeach; ?>
											</select>
											<div style="display:flex;gap:6px;">
												<input type="text" name="avail_from[]" value="<?php echo esc_attr( (string) ( $slot['from'] ?? '16:00' ) ); ?>" placeholder="16:00" />
												<input type="text" name="avail_to[]" value="<?php echo esc_attr( (string) ( $slot['to'] ?? '20:00' ) ); ?>" placeholder="20:00" />
											</div>
										</div>
									<?php endfor; ?>
								</div>
							</div>
							<button type="submit" class="notan-fe-btn"><?php esc_html_e( 'ذخیره پروفایل مربی', 'notan-academy' ); ?></button>
						</form>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>

	<!-- Sticky Mobile Bottom Navigation Bar (Coach Mobile View) -->
	<nav class="notan-mobile-bottom-nav" aria-label="<?php esc_attr_e( 'ناوبری سریع موبایل مربی', 'notan-academy' ); ?>">
		<button type="button" class="notan-mobile-nav-btn is-active" data-notan-tab="overview" data-notan-label="<?php esc_attr_e( 'داشبورد', 'notan-academy' ); ?>">
			<?php echo $nav_icons['overview']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span><?php esc_html_e( 'داشبورد', 'notan-academy' ); ?></span>
		</button>
		<button type="button" class="notan-mobile-nav-btn" data-notan-tab="athletes" data-notan-label="<?php esc_attr_e( 'ورزشکاران', 'notan-academy' ); ?>">
			<?php echo $nav_icons['athletes']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span><?php esc_html_e( 'ورزشکاران', 'notan-academy' ); ?></span>
		</button>
		<button type="button" class="notan-mobile-nav-btn" data-notan-tab="plans" data-notan-label="<?php esc_attr_e( 'برنامه‌های تمرینی', 'notan-academy' ); ?>">
			<?php echo $nav_icons['plans']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span><?php esc_html_e( 'برنامه‌ها', 'notan-academy' ); ?></span>
		</button>
		<button type="button" class="notan-mobile-nav-btn" data-notan-tab="attendance" data-notan-label="<?php esc_attr_e( 'حضور و غیاب', 'notan-academy' ); ?>">
			<?php echo $nav_icons['attendance']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span><?php esc_html_e( 'حضور', 'notan-academy' ); ?></span>
		</button>
		<button type="button" class="notan-mobile-nav-btn" data-notan-mobile-menu-toggle aria-expanded="false">
			<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
			<span><?php esc_html_e( 'منو', 'notan-academy' ); ?></span>
		</button>
	</nav>
</div>
