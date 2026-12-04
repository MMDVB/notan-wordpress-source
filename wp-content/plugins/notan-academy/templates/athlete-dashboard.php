<?php
/**
 * Notan Academy — Complete Athlete Frontend Ecosystem Panel (v3.0.0 DashboardShell)
 *
 * Reference-aligned Deep-Forest Sidebar + Emerald Workspace + Mobile Bottom Nav:
 * - Responsive DashboardShell Sidebar + Breadcrumb + Jalali Date + Overview Charts
 * - Entitlement & Restricted Renewal Gate (login never locked; program-scoped expiry)
 * - Discipline-Adaptive Customized Workouts with Media Badges & Logging
 * - Native Enrolled Courses Grid + SVG Adherence & Progress Analytics
 * - Discipline-Aware Weekly Reports & Private Coach Messaging
 * - Health Profile, Subscriptions, Payments History, Filterable Notifications & Settings
 *
 * @var \NotanAcademy\Core\Container $container
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$uid          = get_current_user_id();
$current_user = wp_get_current_user();
$profile      = $container->get( 'athlete_service' )->get_athlete_profile( $uid );
$kpis         = $container->get( 'analytics_service' )->get_athlete_kpis( $uid );
$progress     = $container->get( 'analytics_service' )->get_athlete_progress_metrics( $uid );
$assignments  = $container->get( 'training_repo' )->list_assignments( array( 'user_id' => $uid ) );
$enrollments  = $container->get( 'enrollment_repo' )->list_for_user( $uid );
$my_courses   = $container->get( 'course_service' )->get_my_courses( $uid );
$attendance   = $container->get( 'attendance_repo' )->list_records( array( 'athlete_user_id' => $uid, 'limit' => 30 ) );
$reports      = $container->get( 'training_service' )->list_weekly_reports( array( 'user_id' => $uid, 'limit' => 20 ) );
$active_sub   = $container->get( 'subscription_service' )->get_active_subscription( $uid );
$payments     = $container->get( 'payment_service' )->list_payments( array( 'user_id' => $uid, 'limit' => 20 ) );
$notif_data   = $container->get( 'notification_service' )->get_user_notifications( $uid, 30 );
$unread_count = (int) ( $notif_data['unread_count'] ?? 0 );

$ent_svc      = $container->get( 'entitlement_service' );
$entitlement  = $ent_svc->evaluate_user_entitlement( $uid );
$renewal_opts = $ent_svc->get_renewal_options();
$workout_svc  = $container->get( 'workout_customization_service' );
$msg_svc      = $container->get( 'messaging_service' );
$reg_cfg      = $container->get( 'registration_config_service' );
$form_schema  = $reg_cfg->get_form_schema();
$rep_schemas  = $reg_cfg->get_report_schemas();

$coach_uid = is_array( $profile ) ? (int) ( $profile['coach_user_id'] ?? 0 ) : 0;
if ( $coach_uid <= 0 && ! empty( $assignments ) ) {
	$coach_uid = (int) ( $assignments[0]->coach_user_id ?? 0 );
}
$coach_user  = $coach_uid > 0 ? get_userdata( $coach_uid ) : null;
$coach_label = $coach_user ? $coach_user->display_name : __( 'در انتظار تخصیص مربی', 'notan-academy' );
$thread_data = ( $coach_uid > 0 ) ? $msg_svc->get_thread( $uid, $coach_uid ) : null;
$hp          = ( is_array( $profile ) && is_array( $profile['health_profile'] ?? null ) ) ? $profile['health_profile'] : array();
$notify_pref = get_user_meta( $uid, '_notan_notify_prefs', true );
$notify_pref = is_array( $notify_pref ) ? $notify_pref : array(
	'sms_weekly_reminder' => 1,
	'notify_coach_reply'  => 1,
	'sms_expiry_reminder' => 1,
);

$display_name = is_array( $profile ) ? (string) $profile['display_name'] : $current_user->display_name;
$avatar_url   = get_avatar_url( $uid, array( 'size' => 96 ) );
$initials     = mb_substr( trim( $display_name ), 0, 2 );
$jalali_today = Notan_Academy_Jalali::format_date( wp_date( 'Y-m-d' ) );

$sub_days_left = 0;
if ( $active_sub && ! empty( $active_sub['expiry_date'] ) ) {
	$exp_ts = strtotime( (string) $active_sub['expiry_date'] );
	if ( $exp_ts ) {
		$sub_days_left = max( 0, (int) ceil( ( $exp_ts - time() ) / DAY_IN_SECONDS ) );
	}
}

$att_total   = count( $attendance );
$att_present = 0;
foreach ( $attendance as $att_row ) {
	if ( in_array( (string) ( $att_row->status ?? '' ), array( 'present', 'late' ), true ) ) {
		++$att_present;
	}
}
$att_rate = $att_total > 0 ? (int) round( ( $att_present / $att_total ) * 100 ) : 0;

$nav_icons = array(
	'overview'      => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>',
	'courses'       => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>',
	'programs'      => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6.5 6.5h11"/><path d="M6.5 17.5h11"/><path d="M3 10v4"/><path d="M21 10v4"/><path d="M6 8v8"/><path d="M18 8v8"/><path d="M6 12h12"/></svg>',
	'classes'       => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>',
	'reports'       => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/></svg>',
	'progress'      => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>',
	'chat'          => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
	'health'        => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>',
	'finance'       => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>',
	'notifications' => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>',
	'profile'       => '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
);

$nav_items = array(
	array( 'id' => 'overview', 'label' => __( 'پیشخوان', 'notan-academy' ), 'badge' => '' ),
	array( 'id' => 'programs', 'label' => __( 'برنامه تمرینی من', 'notan-academy' ), 'badge' => count( $assignments ) > 0 ? (string) count( $assignments ) : '' ),
	array( 'id' => 'courses', 'label' => __( 'دوره‌های من', 'notan-academy' ), 'badge' => count( $my_courses ) > 0 ? (string) count( $my_courses ) : '' ),
	array( 'id' => 'classes', 'label' => __( 'حضور و غیاب', 'notan-academy' ), 'badge' => '' ),
	array( 'id' => 'progress', 'label' => __( 'روند پیشرفت', 'notan-academy' ), 'badge' => '' ),
	array( 'id' => 'reports', 'label' => __( 'گزارش هفتگی', 'notan-academy' ), 'badge' => '' ),
	array( 'id' => 'chat', 'label' => __( 'پیام‌ها با مربی', 'notan-academy' ), 'badge' => '' ),
	array( 'id' => 'health', 'label' => __( 'پرونده سلامت', 'notan-academy' ), 'badge' => '' ),
	array( 'id' => 'finance', 'label' => __( 'اشتراک و پرداخت‌ها', 'notan-academy' ), 'badge' => '' ),
	array( 'id' => 'notifications', 'label' => __( 'اطلاعیه‌ها', 'notan-academy' ), 'badge' => $unread_count > 0 ? (string) $unread_count : '' ),
	array( 'id' => 'profile', 'label' => __( 'پروفایل و تنظیمات', 'notan-academy' ), 'badge' => '' ),
);

$trend = (array) ( $progress['weekly_trend'] ?? array() );
?>
<div class="notan-fe-shell" data-notan-shell-id="athlete" dir="rtl">
	<?php if ( ! empty( $entitlement['in_grace_period'] ) ) : ?>
		<div class="notan-fe-alert notan-fe-alert--warn">
			<?php echo esc_html( sprintf( __( 'توجه: دوره تنفس اشتراک شما فعال است (%s روز باقیمانده). برای جلوگیری از محدودیت برنامه، از بخش اشتراک تمدید نمایید.', 'notan-academy' ), Notan_Academy_Jalali::to_persian_digits( (int) $entitlement['grace_days_remaining'] ) ) ); ?>
		</div>
	<?php elseif ( ! empty( $entitlement['restricted_renewal'] ) ) : ?>
		<div class="notan-fe-alert notan-fe-alert--error">
			<strong><?php esc_html_e( 'اشتراک شما منقضی شده است.', 'notan-academy' ); ?></strong>
			<?php esc_html_e( 'حساب کاربری شما فعال است، اما برای مشاهده تمرین‌های برنامه‌های منقضی‌شده باید اشتراک خود را تمدید کنید.', 'notan-academy' ); ?>
			<button type="button" class="notan-fe-btn" style="margin-right:10px;" data-notan-jump-tab="finance"><?php esc_html_e( 'تمدید اشتراک و فاکتورها', 'notan-academy' ); ?></button>
		</div>
	<?php endif; ?>

	<div class="notan-dash-shell">
		<aside class="notan-dash-aside" aria-label="<?php esc_attr_e( 'منوی پنل ورزشکار', 'notan-academy' ); ?>">
			<div class="notan-dash-brand">
				<div class="notan-dash-brand-icon" aria-hidden="true">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6.5 6.5h11"/><path d="M6.5 17.5h11"/><path d="M3 10v4"/><path d="M21 10v4"/><path d="M6 8v8"/><path d="M18 8v8"/><path d="M6 12h12"/></svg>
				</div>
				<div>
					<div class="notan-dash-brand-title">NOTAN</div>
					<div class="notan-dash-brand-sub"><?php esc_html_e( 'پنل ورزشکار', 'notan-academy' ); ?></div>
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
							<img src="<?php echo esc_url( $avatar_url ); ?>" alt="<?php echo esc_attr( $display_name ); ?>" />
						<?php else : ?>
							<?php echo esc_html( $initials ?: 'ن' ); ?>
						<?php endif; ?>
					</div>
					<div>
						<div class="notan-fe-meta" style="color:var(--nt-brand-700);font-weight:700;font-size:12px;" data-notan-dash-breadcrumb><?php esc_html_e( 'پنل ورزشکار · پیشخوان', 'notan-academy' ); ?></div>
						<h2 style="margin:2px 0;font-size:20px;font-weight:800;"><?php echo esc_html( sprintf( __( 'سلام %s 👋', 'notan-academy' ), $display_name ) ); ?></h2>
						<div class="notan-fe-meta" style="font-size:12px;">
							<?php
							echo esc_html(
								sprintf(
									__( 'کد عضویت: %1$s · مربی مسئول: %2$s', 'notan-academy' ),
									is_array( $profile ) ? Notan_Academy_Jalali::to_persian_digits( (string) $profile['member_code'] ) : '—',
									$coach_label
								)
							);
							?>
						</div>
					</div>
				</div>

				<div class="notan-dash-header-actions">
					<span class="notan-dash-date-pill">
						<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
						<span><?php echo esc_html( $jalali_today ); ?></span>
					</span>
					<?php if ( $active_sub ) : ?>
						<span class="notan-fe-badge is-done"><?php echo esc_html( (string) $active_sub['plan_title'] ); ?></span>
					<?php endif; ?>
					<button type="button" class="notan-dash-bell-btn" data-notan-jump-tab="notifications" aria-label="<?php esc_attr_e( 'اطلاعیه‌ها', 'notan-academy' ); ?>">
						<?php echo $nav_icons['notifications']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php if ( $unread_count > 0 ) : ?>
							<span class="notan-dash-bell-dot"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (string) $unread_count ) ); ?></span>
						<?php endif; ?>
					</button>
					<button type="button" class="notan-fe-btn" data-notan-jump-tab="programs"><?php esc_html_e( 'ثبت تمرین امروز', 'notan-academy' ); ?></button>
					<button type="button" class="notan-dash-menu-trigger" data-notan-mobile-menu-toggle aria-expanded="false">
						<span><?php esc_html_e( 'فهرست پنل', 'notan-academy' ); ?></span>
					</button>
				</div>
			</div>

			<!-- 1. Overview (Reference 1 & 3 Athlete Workspace) -->
			<div class="notan-fe-pane is-active" data-notan-pane="overview">
				<div class="notan-fe-kpi-row">
					<div class="notan-fe-kpi">
						<span><?php esc_html_e( 'روز باقیمانده اشتراک', 'notan-academy' ); ?></span>
						<strong><?php echo $active_sub ? esc_html( Notan_Academy_Jalali::to_persian_digits( $sub_days_left . ' روز' ) ) : esc_html__( 'غیرفعال', 'notan-academy' ); ?></strong>
					</div>
					<div class="notan-fe-kpi">
						<span><?php esc_html_e( 'حضور ثبت‌شده', 'notan-academy' ); ?></span>
						<strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $att_rate . '%' ) ); ?></strong>
					</div>
					<div class="notan-fe-kpi">
						<span><?php esc_html_e( 'دوره‌ها و برنامه‌های فعال', 'notan-academy' ); ?></span>
						<strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) $kpis['active_programs'] + count( $my_courses ) ) ); ?></strong>
					</div>
					<div class="notan-fe-kpi">
						<span><?php esc_html_e( 'پیشرفت کلی تمرین‌ها', 'notan-academy' ); ?></span>
						<strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) ( $progress['completion_percent'] ?? 0 ) . '%' ) ); ?></strong>
					</div>
				</div>

				<div class="notan-fe-split-7-5">
					<div>
						<div class="notan-today-workout-card">
							<div class="notan-fe-head" style="margin-bottom:4px;">
								<h3 style="margin:0;font-size:16px;font-weight:800;"><?php esc_html_e( 'برنامه تمرین امروز', 'notan-academy' ); ?></h3>
								<button type="button" class="notan-fe-btn notan-fe-btn--ghost" data-notan-jump-tab="programs"><?php esc_html_e( 'همه تمرین‌ها', 'notan-academy' ); ?></button>
							</div>
							<?php if ( empty( $assignments ) && empty( $my_courses ) ) : ?>
								<div class="notan-empty-state"><?php esc_html_e( 'هنوز دوره یا برنامه فعالی برای شما ثبت نشده است.', 'notan-academy' ); ?></div>
							<?php else : ?>
								<?php if ( ! empty( $assignments ) ) : ?>
									<?php $first_asg = $assignments[0]; ?>
									<div class="notan-today-workout-row">
										<div style="display:flex;align-items:center;gap:12px;">
											<div class="notan-today-workout-thumb" aria-hidden="true">
												<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6.5 6.5h11"/><path d="M6.5 17.5h11"/><path d="M3 10v4"/><path d="M21 10v4"/><path d="M6 8v8"/><path d="M18 8v8"/><path d="M6 12h12"/></svg>
											</div>
											<div>
												<strong style="display:block;font-size:15px;color:var(--nt-ink-900);"><?php echo esc_html( (string) $first_asg->plan_title ); ?></strong>
												<div class="notan-fe-meta" style="margin-top:3px;">
													<?php echo esc_html( Notan_Academy_Jalali::delivery_label( (string) $first_asg->training_type ) . ' · ' . Notan_Academy_Jalali::to_persian_digits( (int) $first_asg->remaining_sessions . ' جلسه باقی‌مانده' ) ); ?>
												</div>
											</div>
										</div>
										<button type="button" class="notan-fe-btn" data-notan-jump-tab="programs"><?php esc_html_e( 'شروع تمرین', 'notan-academy' ); ?></button>
									</div>
								<?php endif; ?>

								<?php foreach ( array_slice( $assignments, 1, 2 ) as $asg ) : ?>
									<div style="padding:10px 0;border-bottom:1px solid var(--nt-mist-200);display:flex;justify-content:space-between;align-items:center;gap:10px;">
										<div>
											<strong><?php echo esc_html( (string) $asg->plan_title ); ?></strong>
											<div class="notan-fe-meta"><?php echo esc_html( Notan_Academy_Jalali::delivery_label( (string) $asg->training_type ) . ' · ' . Notan_Academy_Jalali::to_persian_digits( (int) $asg->remaining_sessions . ' جلسه باقی‌مانده' ) ); ?></div>
										</div>
										<button type="button" class="notan-fe-btn notan-fe-btn--ghost" data-notan-jump-tab="programs"><?php esc_html_e( 'مشاهده', 'notan-academy' ); ?></button>
									</div>
								<?php endforeach; ?>

								<?php foreach ( array_slice( $my_courses, 0, 2 ) as $mc ) : ?>
									<div style="padding:10px 0;border-bottom:1px solid var(--nt-mist-200);display:flex;justify-content:space-between;align-items:center;gap:10px;">
										<div>
											<strong><?php echo esc_html( (string) $mc['title'] ); ?></strong>
											<div class="notan-fe-meta"><?php echo esc_html( __( 'دوره آموزشی', 'notan-academy' ) . ' · ' . (string) ( $mc['schedule_text'] ?: $mc['coach_name'] ) ); ?></div>
										</div>
										<button type="button" class="notan-fe-btn notan-fe-btn--ghost" data-notan-jump-tab="courses"><?php esc_html_e( 'مشاهده', 'notan-academy' ); ?></button>
									</div>
								<?php endforeach; ?>
							<?php endif; ?>
						</div>

						<div class="notan-quick-tiles">
							<button type="button" class="notan-quick-tile" data-notan-jump-tab="classes">
								<span class="notan-quick-tile-icon"><?php echo $nav_icons['classes']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span><?php esc_html_e( 'حضور و غیاب', 'notan-academy' ); ?></span>
							</button>
							<button type="button" class="notan-quick-tile" data-notan-jump-tab="progress">
								<span class="notan-quick-tile-icon"><?php echo $nav_icons['progress']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span><?php esc_html_e( 'گزارش پیشرفت', 'notan-academy' ); ?></span>
							</button>
							<button type="button" class="notan-quick-tile" data-notan-jump-tab="finance">
								<span class="notan-quick-tile-icon"><?php echo $nav_icons['finance']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span><?php esc_html_e( 'وضعیت اشتراک', 'notan-academy' ); ?></span>
							</button>
							<button type="button" class="notan-quick-tile" data-notan-jump-tab="courses">
								<span class="notan-quick-tile-icon"><?php echo $nav_icons['courses']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span><?php esc_html_e( 'دوره‌های من', 'notan-academy' ); ?></span>
							</button>
						</div>

						<div class="notan-fe-card">
							<h3 style="margin:0 0 12px;font-size:16px;font-weight:800;"><?php esc_html_e( 'ارسال سریع گزارش هفتگی به مربی', 'notan-academy' ); ?></h3>
							<?php if ( empty( $assignments ) ) : ?>
								<p class="notan-fe-meta"><?php esc_html_e( 'پس از تخصیص برنامه تمرینی، فرم گزارش هفتگی فعال می‌شود.', 'notan-academy' ); ?></p>
							<?php else : ?>
								<form class="notan-fe-form" data-notan-ajax="notan_academy_submit_weekly_report" data-notan-reload>
									<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
									<input type="hidden" name="assignment_id" value="<?php echo esc_attr( (string) $assignments[0]->id ); ?>" />
									<input type="hidden" name="feeling" value="خوب و پرانرژی" />
									<input type="hidden" name="completion_percent" value="100" />
									<textarea name="notes" rows="3" placeholder="<?php esc_attr_e( 'وضعیت خواب، سطح انرژی، درد مفصلی یا رکوردهای جدید این هفته را بنویسید...', 'notan-academy' ); ?>" required></textarea>
									<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
										<button type="button" class="notan-fe-btn notan-fe-btn--ghost" data-notan-jump-tab="reports"><?php esc_html_e( 'فرم کامل با ضمیمه', 'notan-academy' ); ?></button>
										<button type="submit" class="notan-fe-btn"><?php esc_html_e( 'ثبت گزارش هفتگی', 'notan-academy' ); ?></button>
									</div>
								</form>
							<?php endif; ?>
						</div>
					</div>

					<div>
						<div class="notan-chart-card">
							<div class="notan-fe-head" style="margin-bottom:10px;">
								<h3 style="margin:0;font-size:16px;font-weight:800;"><?php esc_html_e( 'روند پیشرفت', 'notan-academy' ); ?></h3>
								<span class="notan-fe-badge is-done"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) ( $progress['completion_percent'] ?? 0 ) . '%' ) ); ?></span>
							</div>
							<?php if ( ! empty( $trend ) ) : ?>
								<?php
								$pts_count = count( $trend );
								$svg_w     = 380;
								$svg_h     = 155;
								$pad_x     = 26;
								$pad_top   = 18;
								$pad_bot   = 28;
								$plot_h    = $svg_h - $pad_top - $pad_bot;
								$plot_w    = $svg_w - ( $pad_x * 2 );
								$coords    = array();
								foreach ( array_values( $trend ) as $idx => $pt ) {
									$pct = max( 0, min( 100, (int) ( $pt['completion_percent'] ?? 0 ) ) );
									$cx  = $pts_count > 1 ? $pad_x + (int) round( ( $idx / ( $pts_count - 1 ) ) * $plot_w ) : (int) round( $svg_w / 2 );
									$cy  = $pad_top + (int) round( ( ( 100 - $pct ) / 100 ) * $plot_h );
									$coords[] = array( 'x' => $cx, 'y' => $cy, 'pct' => $pct );
								}
								$poly_points = implode(
									' ',
									array_map(
										static function ( $c ) {
											return $c['x'] . ',' . $c['y'];
										},
										$coords
									)
								);
								$first_x     = $coords[0]['x'];
								$last_x      = $coords[ count( $coords ) - 1 ]['x'];
								$area_points = $first_x . ',' . ( $svg_h - $pad_bot ) . ' ' . $poly_points . ' ' . $last_x . ',' . ( $svg_h - $pad_bot );
								?>
								<svg viewBox="0 0 380 155" style="width:100%;height:auto;display:block;" role="img" aria-label="<?php esc_attr_e( 'نمودار روند پیشرفت هفتگی', 'notan-academy' ); ?>">
									<defs>
										<linearGradient id="notanProgressGrad" x1="0" y1="0" x2="0" y2="1">
											<stop offset="0%" stop-color="#00A878" stop-opacity="0.28"/>
											<stop offset="100%" stop-color="#00A878" stop-opacity="0.02"/>
										</linearGradient>
									</defs>
									<line x1="20" y1="18" x2="360" y2="18" stroke="#E5ECE9" stroke-dasharray="4 4"/>
									<line x1="20" y1="72" x2="360" y2="72" stroke="#E5ECE9" stroke-dasharray="4 4"/>
									<line x1="20" y1="127" x2="360" y2="127" stroke="#E5ECE9"/>
									<?php if ( $pts_count > 1 ) : ?>
										<polygon points="<?php echo esc_attr( $area_points ); ?>" fill="url(#notanProgressGrad)"/>
										<polyline fill="none" stroke="#00A878" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" points="<?php echo esc_attr( $poly_points ); ?>"/>
									<?php endif; ?>
									<?php foreach ( $coords as $c ) : ?>
										<circle cx="<?php echo esc_attr( (string) $c['x'] ); ?>" cy="<?php echo esc_attr( (string) $c['y'] ); ?>" r="4.5" fill="#FFFFFF" stroke="#00A878" stroke-width="2.5"/>
										<text x="<?php echo esc_attr( (string) $c['x'] ); ?>" y="<?php echo esc_attr( (string) ( $svg_h - 8 ) ); ?>" text-anchor="middle" font-size="10" fill="#71817C"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $c['pct'] . '%' ) ); ?></text>
									<?php endforeach; ?>
								</svg>
							<?php else : ?>
								<div class="notan-empty-state"><?php esc_html_e( 'پس از ثبت اولین گزارش هفتگی یا تکمیل تمرین‌ها، نمودار روند پیشرفت شما نمایش داده می‌شود.', 'notan-academy' ); ?></div>
							<?php endif; ?>
						</div>

						<div class="notan-fe-card">
							<div class="notan-fe-head" style="margin-bottom:10px;">
								<h3 style="margin:0;font-size:15px;font-weight:800;"><?php esc_html_e( 'آخرین اطلاعیه‌ها', 'notan-academy' ); ?></h3>
								<button type="button" class="notan-fe-btn notan-fe-btn--ghost" data-notan-jump-tab="notifications"><?php esc_html_e( 'همه', 'notan-academy' ); ?></button>
							</div>
							<?php if ( empty( $notif_data['items'] ) ) : ?>
								<p class="notan-fe-meta"><?php esc_html_e( 'اطلاعیه جدیدی ثبت نشده است.', 'notan-academy' ); ?></p>
							<?php else : ?>
								<?php foreach ( array_slice( (array) $notif_data['items'], 0, 3 ) as $n ) : ?>
									<div style="padding:9px 12px;margin-bottom:8px;border-radius:10px;background:var(--nt-mist-100);border:1px solid var(--nt-mist-200);font-size:12px;">
										<strong style="display:block;color:var(--nt-ink-900);"><?php echo esc_html( (string) $n->title ); ?></strong>
										<span class="notan-fe-meta"><?php echo esc_html( Notan_Academy_Jalali::format_date( (string) $n->created_at, true ) ); ?></span>
									</div>
								<?php endforeach; ?>
							<?php endif; ?>
						</div>

						<div class="notan-fe-card">
							<div class="notan-fe-head" style="margin-bottom:10px;">
								<h3 style="margin:0;font-size:15px;font-weight:800;"><?php esc_html_e( 'آخرین پرداخت‌ها', 'notan-academy' ); ?></h3>
								<button type="button" class="notan-fe-btn notan-fe-btn--ghost" data-notan-jump-tab="finance"><?php esc_html_e( 'سوابق مالی', 'notan-academy' ); ?></button>
							</div>
							<?php if ( empty( $payments ) ) : ?>
								<p class="notan-fe-meta"><?php esc_html_e( 'تراکنشی ثبت نشده است.', 'notan-academy' ); ?></p>
							<?php else : ?>
								<?php foreach ( array_slice( $payments, 0, 3 ) as $pay ) : ?>
									<div style="padding:8px 0;border-bottom:1px solid var(--nt-mist-200);display:flex;justify-content:space-between;align-items:center;font-size:12px;">
										<span><?php echo esc_html( (string) ( $pay['title'] ?? $pay['invoice_ref'] ?? '#' . $pay['id'] ) ); ?></span>
										<strong style="color:var(--nt-brand-800);"><?php echo esc_html( Notan_Academy_Jalali::format_toman( (int) ( $pay['amount_toman'] ?? 0 ) ) ); ?></strong>
									</div>
								<?php endforeach; ?>
							<?php endif; ?>
						</div>
					</div>
				</div>
			</div>

			<!-- 2. Native Courses -->
			<div class="notan-fe-pane" data-notan-pane="courses">
				<div class="notan-fe-card">
					<div class="notan-fe-head">
						<h3><?php esc_html_e( 'دوره‌های آموزشی بومی ثبت‌نام‌شده', 'notan-academy' ); ?></h3>
						<a href="<?php echo esc_url( function_exists( 'notan_academy_get_course_url' ) ? notan_academy_get_course_url() : home_url( '/courses/' ) ); ?>" class="notan-fe-btn notan-fe-btn--ghost"><?php esc_html_e( 'مشاهده کاتالوگ دوره‌ها', 'notan-academy' ); ?></a>
					</div>
					<?php if ( empty( $my_courses ) ) : ?>
						<div class="notan-empty-state"><?php esc_html_e( 'هنوز در دوره آموزشی بومی ثبت‌نام نکرده‌اید.', 'notan-academy' ); ?></div>
					<?php else : ?>
						<div class="notan-fe-grid-2">
							<?php foreach ( $my_courses as $mc ) : ?>
								<?php
								$cid        = (int) $mc['course_id'];
								$pct        = (int) $mc['progress_percent'];
								$comp_list  = array_map( 'absint', (array) ( $mc['completed_sessions'] ?? array() ) );
								$course_ref = '' !== (string) ( $mc['slug'] ?? '' ) ? (string) $mc['slug'] : $cid;
								$detail_url = function_exists( 'notan_academy_get_course_url' ) ? notan_academy_get_course_url( $course_ref ) : add_query_arg( 'notan_course', $cid );
								?>
								<div class="notan-fe-card" style="background:var(--nt-mist-100);margin-bottom:0;">
									<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
									<?php if ( ! empty( $mc['thumbnail_url'] ) ) : ?>
										<a href="<?php echo esc_url( $detail_url ); ?>" style="display:block;margin-bottom:10px;">
											<img src="<?php echo esc_url( (string) $mc['thumbnail_url'] ); ?>" alt="<?php echo esc_attr( (string) $mc['title'] ); ?>" class="notan-course-cover" style="height:140px;margin-bottom:0;" loading="lazy" />
										</a>
									<?php endif; ?>
									<div class="notan-fe-head" style="margin-bottom:8px;">
										<div>
											<strong><a href="<?php echo esc_url( $detail_url ); ?>" style="color:inherit;text-decoration:none;"><?php echo esc_html( (string) $mc['title'] ); ?></a></strong>
											<div class="notan-fe-meta"><?php echo esc_html( (string) $mc['coach_name'] ); ?> · <?php echo esc_html( (string) $mc['schedule_text'] ); ?></div>
										</div>
										<span class="notan-fe-badge is-done" data-notan-course-progress="<?php echo esc_attr( (string) $cid ); ?>"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $pct . '%' ) ); ?></span>
									</div>
									<div class="notan-progress-track" style="margin-bottom:12px;">
										<div class="notan-progress-fill" data-notan-course-bar="<?php echo esc_attr( (string) $cid ); ?>" style="width:<?php echo esc_attr( (string) $pct ); ?>%;"></div>
									</div>
									<?php if ( ! empty( $mc['sessions'] ) ) : ?>
										<details class="notan-syllabus-acc" style="background:#ffffff;">
											<summary>
												<span><?php esc_html_e( 'جلسات دوره', 'notan-academy' ); ?></span>
												<span class="notan-fe-meta"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( count( $comp_list ) . ' / ' . count( (array) $mc['sessions'] ) ) ); ?></span>
											</summary>
											<div class="notan-syllabus-acc-body">
												<div class="notan-workout-list">
													<?php foreach ( $mc['sessions'] as $ses ) : ?>
														<?php
														$sid     = (int) $ses['id'];
														$is_done = in_array( $sid, $comp_list, true );
														?>
														<div class="notan-workout-item" style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
															<span><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $ses['session_order'] . '. ' ) . (string) $ses['title'] ); ?></span>
															<button type="button"
																class="notan-fe-btn <?php echo $is_done ? 'notan-fe-btn--ghost' : ''; ?>"
																data-notan-complete-course-session="<?php echo esc_attr( (string) $sid ); ?>"
																data-course-id="<?php echo esc_attr( (string) $cid ); ?>"
																data-completed="<?php echo $is_done ? '0' : '1'; ?>">
																<?php echo $is_done ? esc_html__( 'تکمیل شده ✓', 'notan-academy' ) : esc_html__( 'علامت تکمیل', 'notan-academy' ); ?>
															</button>
														</div>
													<?php endforeach; ?>
												</div>
											</div>
										</details>
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			</div>

			<!-- 3. Training Program & Session Media Execution -->
			<div class="notan-fe-pane" data-notan-pane="programs">
				<div class="notan-fe-card">
					<div class="notan-fe-head">
						<h3><?php esc_html_e( 'برنامه‌های تمرینی شخصی‌سازی‌شده شما', 'notan-academy' ); ?></h3>
						<div class="notan-fe-filter-bar">
							<button type="button" class="notan-fe-tab is-active" data-notan-workout-filter="all"><?php esc_html_e( 'همه', 'notan-academy' ); ?></button>
							<button type="button" class="notan-fe-tab" data-notan-workout-filter="incomplete"><?php esc_html_e( 'در انتظار انجام', 'notan-academy' ); ?></button>
							<button type="button" class="notan-fe-tab" data-notan-workout-filter="completed"><?php esc_html_e( 'تکمیل‌شده', 'notan-academy' ); ?></button>
							<button type="button" class="notan-fe-tab" data-notan-workout-filter="missed"><?php esc_html_e( 'جاافتاده', 'notan-academy' ); ?></button>
						</div>
					</div>

					<?php if ( empty( $assignments ) ) : ?>
						<div class="notan-empty-state"><?php esc_html_e( 'هنوز برنامه تمرینی فعالی برای شما ثبت نشده است.', 'notan-academy' ); ?></div>
					<?php else : ?>
						<?php foreach ( $assignments as $asg ) : ?>
							<?php $prog_access = $ent_svc->assert_program_access( $uid, $asg ); ?>
							<div class="notan-fe-card" style="background:var(--nt-mist-100);">
								<div class="notan-fe-head" style="margin-bottom:10px;">
									<div>
										<strong><?php echo esc_html( (string) $asg->plan_title ); ?></strong>
										<div class="notan-fe-meta">
											<?php echo esc_html( Notan_Academy_Jalali::delivery_label( (string) $asg->training_type ) ); ?> ·
											<?php echo esc_html( sprintf( __( 'وضعیت: %s', 'notan-academy' ), Notan_Academy_Jalali::status_label( (string) ( $asg->status ?? 'active' ) ) ) ); ?> ·
											<?php echo esc_html( sprintf( __( 'جلسات باقیمانده: %s', 'notan-academy' ), Notan_Academy_Jalali::to_persian_digits( (int) $asg->remaining_sessions ) ) ); ?>
										</div>
									</div>
								</div>

								<?php if ( is_wp_error( $prog_access ) ) : ?>
									<div class="notan-fe-alert notan-fe-alert--error">
										<?php echo esc_html( $prog_access->get_error_message() ); ?>
										<button type="button" class="notan-fe-btn" style="margin-right:8px;" data-notan-jump-tab="finance"><?php esc_html_e( 'تمدید همین برنامه', 'notan-academy' ); ?></button>
									</div>
								<?php else : ?>
									<?php
									$workout_svc->ensure_assignment_snapshot( (int) $asg->id );
									$items = $workout_svc->get_athlete_workout( (int) $asg->id, 'all' );
									?>
									<?php if ( is_array( $items ) && ! empty( $items ) ) : ?>
										<div class="notan-workout-list" data-notan-assignment-items="<?php echo esc_attr( (string) $asg->id ); ?>">
											<?php foreach ( $items as $it ) : ?>
												<?php
												$act    = is_array( $it['actual_metrics'] ?? null ) ? $it['actual_metrics'] : array();
												$missed = empty( $it['is_completed'] ) && ! empty( $act['missed'] );
												$state  = ! empty( $it['is_completed'] ) ? 'completed' : ( $missed ? 'missed' : 'incomplete' );
												?>
												<div class="notan-workout-item" data-item-state="<?php echo esc_attr( $state ); ?>">
													<div class="notan-workout-top">
														<div>
															<strong><?php echo esc_html( $it['title'] ); ?></strong>
															<span class="notan-fe-meta">(<?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( 'هفته ' . $it['week_number'] . ' · روز ' . $it['day_number'] ) ); ?>)</span>
															<div class="notan-fe-meta" style="color:var(--nt-brand-700);font-weight:700;margin-top:3px;">
																<?php
																$targets = array();
																if ( (int) $it['target_sets'] > 0 || '' !== $it['target_reps'] ) {
																	$targets[] = $it['target_sets'] . ' ست × ' . ( '' !== $it['target_reps'] ? $it['target_reps'] : '—' );
																}
																if ( ! empty( $it['rest_seconds'] ) ) {
																	$targets[] = 'استراحت ' . (int) $it['rest_seconds'] . ' ثانیه';
																}
																if ( null !== $it['target_weight_kg'] && '' !== (string) $it['target_weight_kg'] ) {
																	$targets[] = $it['target_weight_kg'] . ' کیلوگرم';
																}
																if ( null !== $it['target_distance_m'] && '' !== (string) $it['target_distance_m'] ) {
																	$targets[] = $it['target_distance_m'] . ' متر';
																}
																if ( '' !== $it['target_pace'] ) {
																	$targets[] = 'پیس ' . $it['target_pace'];
																}
																if ( (int) $it['target_duration_min'] > 0 ) {
																	$targets[] = $it['target_duration_min'] . ' دقیقه';
																}
																if ( '' !== $it['target_hr_zone'] ) {
																	$targets[] = 'ضربان ' . $it['target_hr_zone'];
																}
																echo esc_html( Notan_Academy_Jalali::to_persian_digits( implode( ' · ', $targets ) ) );
																?>
															</div>
															<?php if ( '' !== $it['coach_notes'] ) : ?>
																<div class="notan-fe-meta" style="margin-top:4px;"><?php echo esc_html( 'توضیح مربی: ' . $it['coach_notes'] ); ?></div>
															<?php endif; ?>
															<?php if ( ! empty( $it['media']['video_url'] ) || ! empty( $it['media']['audio_url'] ) || ! empty( $it['media']['image_url'] ) ) : ?>
																<div class="notan-media-pills">
																	<?php if ( ! empty( $it['media']['video_url'] ) ) : ?><a href="<?php echo esc_url( $it['media']['video_url'] ); ?>" target="_blank" rel="noopener" class="notan-media-pill"><?php esc_html_e( 'ویدئوی اجرای صحیح', 'notan-academy' ); ?></a><?php endif; ?>
																	<?php if ( ! empty( $it['media']['image_url'] ) ) : ?><a href="<?php echo esc_url( $it['media']['image_url'] ); ?>" target="_blank" rel="noopener" class="notan-media-pill"><?php esc_html_e( 'تصویر / GIF حرکت', 'notan-academy' ); ?></a><?php endif; ?>
																	<?php if ( ! empty( $it['media']['audio_url'] ) ) : ?><a href="<?php echo esc_url( $it['media']['audio_url'] ); ?>" target="_blank" rel="noopener" class="notan-media-pill"><?php esc_html_e( 'راهنمای صوتی مربی', 'notan-academy' ); ?></a><?php endif; ?>
																</div>
															<?php endif; ?>
														</div>
														<span class="notan-fe-badge <?php echo ! empty( $it['is_completed'] ) ? 'is-done' : ''; ?>">
															<?php echo ! empty( $it['is_completed'] ) ? esc_html__( 'تکمیل شده', 'notan-academy' ) : ( $missed ? esc_html__( 'جاافتاده', 'notan-academy' ) : esc_html__( 'در انتظار', 'notan-academy' ) ); ?>
														</span>
													</div>

													<form class="notan-fe-form notan-workout-log-form" data-notan-ajax="notan_academy_log_workout_item" data-notan-reload>
														<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
														<input type="hidden" name="item_id" value="<?php echo esc_attr( (string) $it['id'] ); ?>" />
														<div class="notan-fe-grid" style="grid-template-columns:repeat(auto-fit,minmax(125px,1fr));gap:8px;">
															<label><?php esc_html_e( 'ست انجام‌شده', 'notan-academy' ); ?><input type="number" name="actual_sets" min="0" value="<?php echo esc_attr( (string) ( $act['sets'] ?? $it['target_sets'] ) ); ?>" /></label>
															<label><?php esc_html_e( 'تکرار / رکورد', 'notan-academy' ); ?><input type="text" name="actual_reps" value="<?php echo esc_attr( (string) ( $act['reps'] ?? $it['target_reps'] ) ); ?>" /></label>
															<label><?php esc_html_e( 'وزنه (kg)', 'notan-academy' ); ?><input type="text" name="actual_weight_kg" value="<?php echo esc_attr( (string) ( $act['weight_kg'] ?? $it['target_weight_kg'] ?? '' ) ); ?>" /></label>
															<label><?php esc_html_e( 'پیس واقعی', 'notan-academy' ); ?><input type="text" name="actual_pace" value="<?php echo esc_attr( (string) ( $act['pace'] ?? $it['target_pace'] ?? '' ) ); ?>" /></label>
															<label><?php esc_html_e( 'فشار (RPE 1-10)', 'notan-academy' ); ?><input type="number" name="rpe" min="1" max="10" value="<?php echo esc_attr( (string) ( $act['rpe'] ?? 7 ) ); ?>" /></label>
														</div>
														<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
															<input type="text" name="athlete_feedback" value="<?php echo esc_attr( (string) $it['athlete_feedback'] ); ?>" placeholder="<?php esc_attr_e( 'بازخورد درباره فشار جلسه و اجرای حرکت...', 'notan-academy' ); ?>" style="flex:1;min-width:180px;" />
															<label style="flex-direction:row;align-items:center;gap:6px;font-weight:500;">
																<input type="checkbox" name="is_completed" value="1" <?php checked( ! empty( $it['is_completed'] ) ); ?> style="width:auto;" />
																<?php esc_html_e( 'انجام شد', 'notan-academy' ); ?>
															</label>
															<label style="flex-direction:row;align-items:center;gap:6px;font-weight:500;">
																<input type="checkbox" name="missed" value="1" <?php checked( $missed ); ?> style="width:auto;" />
																<?php esc_html_e( 'جاافتاده', 'notan-academy' ); ?>
															</label>
															<button type="submit" class="notan-fe-btn"><?php esc_html_e( 'ثبت تکمیل جلسه و بازخورد', 'notan-academy' ); ?></button>
														</div>
													</form>
												</div>
											<?php endforeach; ?>
										</div>
									<?php else : ?>
										<?php $hierarchy = $container->get( 'training_repo' )->get_plan_hierarchy( (int) $asg->plan_id, (int) $asg->id, $uid ); ?>
										<?php foreach ( $hierarchy as $month ) : ?>
											<?php foreach ( $month['weeks'] as $week ) : ?>
												<div style="margin-top:10px;">
													<strong><?php echo esc_html( (string) $week['title'] ); ?></strong>
													<?php foreach ( $week['sessions'] as $sess ) : ?>
														<?php $sess_done = ( 'completed' === (string) ( $sess['status'] ?? '' ) ); ?>
														<div style="display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-bottom:1px solid var(--nt-mist-200);">
															<span><?php echo esc_html( (string) $sess['title'] ); ?></span>
															<?php if ( 'online' === (string) $asg->training_type ) : ?>
																<button type="button" class="notan-fe-btn <?php echo $sess_done ? 'notan-fe-btn--ghost' : ''; ?>" data-notan-toggle-session="<?php echo esc_attr( (string) $sess['id'] ); ?>" data-assignment-id="<?php echo esc_attr( (string) $asg->id ); ?>">
																	<?php echo $sess_done ? esc_html__( 'تکمیل شده ✓', 'notan-academy' ) : esc_html__( 'علامت تکمیل', 'notan-academy' ); ?>
																</button>
															<?php else : ?>
																<span class="notan-fe-meta"><?php esc_html_e( 'ثبت حضور توسط مربی', 'notan-academy' ); ?></span>
															<?php endif; ?>
														</div>
													<?php endforeach; ?>
												</div>
											<?php endforeach; ?>
										<?php endforeach; ?>
									<?php endif; ?>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
			</div>

			<!-- 4. Classes & Attendance -->
			<div class="notan-fe-pane" data-notan-pane="classes">
				<div class="notan-fe-card">
					<h3><?php esc_html_e( 'کلاس‌های ثبت‌نام‌شده', 'notan-academy' ); ?></h3>
					<div style="overflow-x:auto;">
						<table class="notan-fe-table">
							<thead><tr><th><?php esc_html_e( 'کلاس', 'notan-academy' ); ?></th><th><?php esc_html_e( 'زمان‌بندی', 'notan-academy' ); ?></th><th><?php esc_html_e( 'وضعیت', 'notan-academy' ); ?></th></tr></thead>
							<tbody>
								<?php if ( empty( $enrollments ) ) : ?>
									<tr><td colspan="3"><?php esc_html_e( 'در هیچ کلاسی ثبت‌نام نشده‌اید.', 'notan-academy' ); ?></td></tr>
								<?php else : ?>
									<?php foreach ( $enrollments as $enr ) : ?>
										<tr>
											<td><?php echo esc_html( (string) ( $enr->class_title ?? '' ) ); ?></td>
											<td><?php echo esc_html( (string) ( $enr->schedule_text ?? '—' ) ); ?></td>
											<td><?php echo esc_html( Notan_Academy_Jalali::status_label( (string) $enr->status ) ); ?></td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</div>
				<div class="notan-fe-card">
					<h3><?php esc_html_e( 'سوابق حضوروغیاب ثبت‌شده توسط مربی و پذیرش', 'notan-academy' ); ?></h3>
					<div style="overflow-x:auto;">
						<table class="notan-fe-table">
							<thead><tr><th><?php esc_html_e( 'کلاس / دوره', 'notan-academy' ); ?></th><th><?php esc_html_e( 'تاریخ', 'notan-academy' ); ?></th><th><?php esc_html_e( 'وضعیت', 'notan-academy' ); ?></th></tr></thead>
							<tbody>
								<?php if ( empty( $attendance ) ) : ?>
									<tr><td colspan="3"><?php esc_html_e( 'هنوز رکورد حضوری ثبت نشده است.', 'notan-academy' ); ?></td></tr>
								<?php else : ?>
									<?php foreach ( $attendance as $att ) : ?>
										<?php
										$att_title = ! empty( $att->class_title )
											? (string) $att->class_title
											: ( ! empty( $att->course_title ) ? (string) $att->course_title : __( 'جلسه تمرینی اختصاصی', 'notan-academy' ) );
										?>
										<tr>
											<td><?php echo esc_html( $att_title ); ?></td>
											<td><?php echo esc_html( Notan_Academy_Jalali::format_date( (string) $att->session_date ) ); ?></td>
											<td><?php echo esc_html( Notan_Academy_Jalali::status_label( (string) $att->status ) ); ?></td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</div>
			</div>

			<!-- 5. Weekly Reports -->
			<div class="notan-fe-pane" data-notan-pane="reports">
				<div class="notan-fe-card">
					<h3><?php esc_html_e( 'ارسال گزارش هفتگی ساختاریافته به مربی', 'notan-academy' ); ?></h3>
					<?php if ( empty( $assignments ) ) : ?>
						<p class="notan-fe-meta"><?php esc_html_e( 'برای ارسال گزارش هفتگی، ابتدا باید یک برنامه تمرینی فعال به شما تخصیص داده شده باشد.', 'notan-academy' ); ?></p>
					<?php else : ?>
						<form class="notan-fe-form" data-notan-ajax="notan_academy_submit_weekly_report" data-notan-reload>
							<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
							<label><?php esc_html_e( 'برنامه تمرینی', 'notan-academy' ); ?>
								<select name="assignment_id" required>
									<?php foreach ( $assignments as $asg ) : ?>
										<option value="<?php echo esc_attr( (string) $asg->id ); ?>"><?php echo esc_html( (string) $asg->plan_title ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<label><?php esc_html_e( 'نوع شاخص‌های گزارش هفتگی', 'notan-academy' ); ?>
								<select name="program_type" data-notan-report-type>
									<?php foreach ( $rep_schemas as $rk => $rcfg ) : ?>
										<option value="<?php echo esc_attr( (string) $rk ); ?>"><?php echo esc_html( (string) ( $rcfg['label'] ?? $rk ) ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<div class="notan-fe-grid" style="grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;">
								<label><?php esc_html_e( 'احساس بدنی و آمادگی', 'notan-academy' ); ?><input type="text" name="feeling" value="سرحال و پرانرژی" required /></label>
								<label><?php esc_html_e( 'درصد انجام تمرینات هفته', 'notan-academy' ); ?><input type="number" name="completion_percent" min="0" max="100" value="100" required /></label>
							</div>
							<div class="notan-fe-grid" data-notan-report-fields style="grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;">
								<label><?php esc_html_e( 'مسافت کل هفته (km) یا جلسات انجام‌شده', 'notan-academy' ); ?><input type="text" name="metrics[total_distance_km]" placeholder="مثلاً 24" /></label>
								<label><?php esc_html_e( 'شدت درک‌شده (RPE ۱ تا ۱۰)', 'notan-academy' ); ?><input type="number" name="metrics[rpe]" min="1" max="10" value="7" /></label>
								<label><?php esc_html_e( 'درد یا کوفتگی عضلانی/مفصلی', 'notan-academy' ); ?><input type="text" name="metrics[pain_discomfort]" placeholder="ندارم / مختصر در زانو" /></label>
								<label><?php esc_html_e( 'کیفیت خواب و ریکاوری', 'notan-academy' ); ?>
									<select name="metrics[recovery_quality]">
										<option value="عالی">عالی</option>
										<option value="خوب">خوب</option>
										<option value="متوسط">متوسط</option>
										<option value="ضعیف">ضعیف</option>
									</select>
								</label>
							</div>
							<label><?php esc_html_e( 'شرح تمرینات، رکوردها و سوالات', 'notan-academy' ); ?><textarea name="notes" rows="3" required></textarea></label>
							<label><?php esc_html_e( 'فایل ضمیمه مجاز (تصویر، PDF، GIF یا صوت تا ۱۰ مگابایت)', 'notan-academy' ); ?><input type="file" name="attachment" /></label>
							<button type="submit" class="notan-fe-btn"><?php esc_html_e( 'ارسال گزارش هفتگی', 'notan-academy' ); ?></button>
						</form>
					<?php endif; ?>
				</div>
				<div class="notan-fe-card">
					<h3><?php esc_html_e( 'گزارش‌های قبلی و پاسخ مربی', 'notan-academy' ); ?></h3>
					<?php if ( empty( $reports ) ) : ?>
						<p class="notan-fe-meta"><?php esc_html_e( 'هنوز گزارشی ارسال نکرده‌اید.', 'notan-academy' ); ?></p>
					<?php else : ?>
						<?php foreach ( $reports as $rep ) : ?>
							<div style="padding:10px 0;border-bottom:1px solid var(--nt-mist-200);">
								<div class="notan-fe-meta">
									<?php echo esc_html( Notan_Academy_Jalali::format_date( (string) $rep->created_at ) ); ?> ·
									<?php echo esc_html( (string) ( $rep->feeling ?? '' ) ); ?> ·
									<?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) ( $rep->completion_percent ?? 0 ) . '%' ) ); ?>
								</div>
								<p style="margin:6px 0;"><?php echo esc_html( (string) ( $rep->notes ?? '' ) ); ?></p>
								<?php if ( ! empty( $rep->coach_reply ) ) : ?>
									<div class="notan-fe-alert notan-fe-alert--success"><strong><?php esc_html_e( 'پاسخ مربی:', 'notan-academy' ); ?></strong> <?php echo esc_html( (string) $rep->coach_reply ); ?></div>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
			</div>

			<!-- 6. Progress SVG Analytics -->
			<div class="notan-fe-pane" data-notan-pane="progress">
				<div class="notan-fe-card">
					<h3><?php esc_html_e( 'تحلیل روند اجرای تمرین‌ها و گزارش‌های هفتگی', 'notan-academy' ); ?></h3>
					<div class="notan-fe-kpi-row">
						<div class="notan-fe-kpi"><span><?php esc_html_e( 'کل تمرین‌های برنامه‌ریزی‌شده', 'notan-academy' ); ?></span><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) $progress['total_items'] ) ); ?></strong></div>
						<div class="notan-fe-kpi"><span><?php esc_html_e( 'تمرین‌های تکمیل‌شده', 'notan-academy' ); ?></span><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) $progress['completed_items'] ) ); ?></strong></div>
						<div class="notan-fe-kpi"><span><?php esc_html_e( 'در انتظار انجام', 'notan-academy' ); ?></span><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) $progress['incomplete_items'] ) ); ?></strong></div>
						<div class="notan-fe-kpi"><span><?php esc_html_e( 'جاافتاده', 'notan-academy' ); ?></span><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) $progress['missed_items'] ) ); ?></strong></div>
					</div>
					<?php if ( ! empty( $trend ) ) : ?>
						<svg viewBox="0 0 600 180" style="width:100%;max-width:600px;height:180px;background:var(--nt-mist-100);border-radius:12px;padding:10px;border:1px solid var(--nt-mist-200);" role="img" aria-label="<?php esc_attr_e( 'نمودار روند پیشرفت هفتگی', 'notan-academy' ); ?>">
							<?php
							$count_t = count( $trend );
							$step    = max( 40, (int) floor( 560 / max( 1, $count_t ) ) );
							foreach ( $trend as $idx => $pt ) :
								$pct = max( 4, min( 100, (int) ( $pt['completion_percent'] ?? 0 ) ) );
								$h   = (int) round( ( $pct / 100 ) * 120 );
								$x   = 20 + ( $idx * $step );
								$y   = 145 - $h;
							?>
								<rect x="<?php echo esc_attr( (string) $x ); ?>" y="<?php echo esc_attr( (string) $y ); ?>" width="<?php echo esc_attr( (string) max( 18, $step - 14 ) ); ?>" height="<?php echo esc_attr( (string) $h ); ?>" rx="6" fill="#00A878" />
								<text x="<?php echo esc_attr( (string) ( $x + 8 ) ); ?>" y="165" font-size="11" fill="#71817C"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (string) ( $pct . '%' ) ) ); ?></text>
							<?php endforeach; ?>
						</svg>
					<?php else : ?>
						<p class="notan-fe-meta"><?php esc_html_e( 'پس از ثبت اولین گزارش هفتگی یا تکمیل تمرین‌ها، نمودار روند پیشرفت شما ترسیم می‌شود.', 'notan-academy' ); ?></p>
					<?php endif; ?>
				</div>
			</div>

			<!-- 7. Private Coach Messaging -->
			<div class="notan-fe-pane" data-notan-pane="chat">
				<div class="notan-fe-card">
					<h3><?php esc_html_e( 'گفت‌وگوی خصوصی با مربی اختصاصی', 'notan-academy' ); ?></h3>
					<?php if ( $coach_uid <= 0 || is_wp_error( $thread_data ) ) : ?>
						<div class="notan-empty-state"><?php esc_html_e( 'پس از تخصیص مربی یا برنامه تمرینی توسط آکادمی، بخش گفت‌وگوی مستقیم با مربی شما فعال می‌شود.', 'notan-academy' ); ?></div>
					<?php else : ?>
						<div class="notan-chat-box" data-notan-thread-list>
							<?php if ( empty( $thread_data['messages'] ) ) : ?>
								<p class="notan-fe-meta"><?php esc_html_e( 'هنوز پیامی ردوبدل نشده است. اولین پیام خود را به مربی ارسال کنید.', 'notan-academy' ); ?></p>
							<?php else : ?>
								<?php foreach ( $thread_data['messages'] as $msg ) : ?>
									<div class="notan-chat-msg <?php echo ( (int) $msg['sender_user_id'] === $uid ) ? 'is-mine' : 'is-theirs'; ?>">
										<div class="notan-fe-meta"><strong><?php echo esc_html( $msg['sender_name'] ); ?></strong> · <?php echo esc_html( $msg['date_jalali'] ); ?></div>
										<div><?php echo nl2br( esc_html( $msg['body'] ) ); ?></div>
									</div>
								<?php endforeach; ?>
							<?php endif; ?>
						</div>
						<form class="notan-fe-form" data-notan-ajax="notan_academy_send_message" data-notan-reload style="margin-top:12px;">
							<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
							<input type="hidden" name="athlete_user_id" value="<?php echo esc_attr( (string) $uid ); ?>" />
							<input type="hidden" name="coach_user_id" value="<?php echo esc_attr( (string) $coach_uid ); ?>" />
							<input type="hidden" name="message_type" value="text" />
							<textarea name="body" rows="2" placeholder="<?php esc_attr_e( 'پیام یا سوال خود را برای مربی بنویسید...', 'notan-academy' ); ?>" required></textarea>
							<label><?php esc_html_e( 'فایل پیوست مجاز (تصویر، GIF، صوت یا PDF)', 'notan-academy' ); ?><input type="file" name="attachment" /></label>
							<button type="submit" class="notan-fe-btn"><?php esc_html_e( 'ارسال پیام به مربی', 'notan-academy' ); ?></button>
						</form>
					<?php endif; ?>
				</div>
			</div>

			<!-- 8. Health & Injury Profile -->
			<div class="notan-fe-pane" data-notan-pane="health">
				<div class="notan-fe-card">
					<h3><?php esc_html_e( 'پرونده سلامت، آسیب‌دیدگی و محدودیت‌های حرکتی', 'notan-academy' ); ?></h3>
					<form class="notan-fe-form" data-notan-ajax="notan_academy_save_health_profile">
						<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
						<label style="flex-direction:row;align-items:center;gap:8px;">
							<input type="checkbox" name="has_injury_flag" value="1" <?php checked( ! empty( $hp['has_injury_flag'] ) ); ?> style="width:auto;" />
							<?php esc_html_e( 'دارای سابقه آسیب‌دیدگی یا درد مفصلی/عضلانی هستم', 'notan-academy' ); ?>
						</label>
						<label><?php esc_html_e( 'آسیب‌دیدگی فعلی یا قبلی', 'notan-academy' ); ?><textarea name="injuries" rows="2"><?php echo esc_textarea( (string) ( $hp['injuries'] ?? '' ) ); ?></textarea></label>
						<label><?php esc_html_e( 'مشکلات مفاصل (زانو، شانه، مچ...)', 'notan-academy' ); ?><input type="text" name="joint_issues" value="<?php echo esc_attr( (string) ( $hp['joint_issues'] ?? '' ) ); ?>" /></label>
						<label><?php esc_html_e( 'سابقه درد کمر / ستون فقرات', 'notan-academy' ); ?><input type="text" name="spine_back_issues" value="<?php echo esc_attr( (string) ( $hp['spine_back_issues'] ?? '' ) ); ?>" /></label>
						<label><?php esc_html_e( 'جراحی‌های قبلی', 'notan-academy' ); ?><input type="text" name="surgeries" value="<?php echo esc_attr( (string) ( $hp['surgeries'] ?? '' ) ); ?>" /></label>
						<label><?php esc_html_e( 'محدودیت‌های حرکتی و توصیه‌های پزشکی', 'notan-academy' ); ?><textarea name="medical_restrictions" rows="2"><?php echo esc_textarea( (string) ( $hp['medical_restrictions'] ?? '' ) ); ?></textarea></label>
						<label><?php esc_html_e( 'حساسیت‌ها / آلرژی', 'notan-academy' ); ?><input type="text" name="allergies" value="<?php echo esc_attr( (string) ( $hp['allergies'] ?? '' ) ); ?>" /></label>
						<label style="flex-direction:row;align-items:flex-start;gap:8px;font-weight:500;">
							<input type="checkbox" name="medical_consent" value="1" <?php checked( is_array( $profile ) && ! empty( $profile['medical_consent'] ) ); ?> style="width:auto;margin-top:3px;" <?php echo ! empty( $form_schema['require_medical_consent'] ) ? 'required' : ''; ?> />
							<span><?php echo esc_html( (string) ( $form_schema['medical_consent_text'] ?? 'تایید می‌کنم اطلاعات سلامت را صادقانه ثبت کرده‌ام.' ) ); ?></span>
						</label>
						<button type="submit" class="notan-fe-btn"><?php esc_html_e( 'ذخیره پرونده سلامت', 'notan-academy' ); ?></button>
					</form>
				</div>
			</div>

			<!-- 9. Subscriptions & Payments Table -->
			<div class="notan-fe-pane" data-notan-pane="finance">
				<div class="notan-fe-card">
					<h3><?php esc_html_e( 'اشتراک فعال و گزینه‌های تمدید', 'notan-academy' ); ?></h3>
					<?php if ( $active_sub ) : ?>
						<p><strong><?php echo esc_html( (string) $active_sub['plan_title'] ); ?></strong> · <?php echo esc_html( sprintf( __( 'اعتبار تا: %s', 'notan-academy' ), Notan_Academy_Jalali::format_date( (string) ( $active_sub['expiry_date'] ?? '' ) ) ) ); ?></p>
					<?php else : ?>
						<p class="notan-fe-meta"><?php esc_html_e( 'اشتراک فعالی ثبت نشده است.', 'notan-academy' ); ?></p>
					<?php endif; ?>

					<?php if ( ! empty( $renewal_opts ) ) : ?>
						<div class="notan-fe-grid" style="margin:14px 0;">
							<?php foreach ( $renewal_opts as $opt ) : ?>
								<div class="notan-fe-card" style="background:var(--nt-mist-100);margin-bottom:0;">
									<strong><?php echo esc_html( $opt['title'] ); ?></strong>
									<div class="notan-fe-meta"><?php echo esc_html( Notan_Academy_Jalali::format_toman( (int) $opt['price_toman'] ) . ' · ' . Notan_Academy_Jalali::to_persian_digits( (int) $opt['duration_days'] . ' روز' ) ); ?></div>
									<?php if ( '' !== $opt['checkout_url'] ) : ?>
										<a href="<?php echo esc_url( $opt['checkout_url'] ); ?>" class="notan-fe-btn" style="margin-top:10px;"><?php esc_html_e( 'خرید / تمدید آنلاین', 'notan-academy' ); ?></a>
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>

					<h4 style="margin:18px 0 10px;font-size:15px;"><?php esc_html_e( 'تاریخچه پرداخت‌ها و تراکنش‌های مالی', 'notan-academy' ); ?></h4>
					<div style="overflow-x:auto;">
						<table class="notan-fe-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'کد تراکنش', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'شرح پرداخت', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'تاریخ', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'مبلغ (تومان)', 'notan-academy' ); ?></th>
									<th><?php esc_html_e( 'وضعیت', 'notan-academy' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php if ( empty( $payments ) ) : ?>
									<tr><td colspan="5"><?php esc_html_e( 'تراکنشی ثبت نشده است.', 'notan-academy' ); ?></td></tr>
								<?php else : ?>
									<?php foreach ( $payments as $pay ) : ?>
										<tr>
											<td><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (string) ( $pay['invoice_ref'] ?? '#' . $pay['id'] ) ) ); ?></td>
											<td><strong><?php echo esc_html( (string) ( $pay['title'] ?? __( 'پرداخت اشتراک / دوره آکادمی', 'notan-academy' ) ) ); ?></strong></td>
											<td><?php echo esc_html( ! empty( $pay['created_at'] ) ? Notan_Academy_Jalali::format_date( (string) $pay['created_at'] ) : '—' ); ?></td>
											<td><?php echo esc_html( Notan_Academy_Jalali::format_toman( (int) ( $pay['amount_toman'] ?? 0 ) ) ); ?></td>
											<td><?php echo esc_html( Notan_Academy_Jalali::status_label( (string) ( $pay['status'] ?? '' ) ) ); ?></td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</div>
			</div>

			<!-- 10. Notifications Center -->
			<div class="notan-fe-pane" data-notan-pane="notifications">
				<div class="notan-fe-card">
					<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
					<div class="notan-fe-head">
						<div>
							<h3><?php esc_html_e( 'مرکز اعلان‌های من', 'notan-academy' ); ?></h3>
							<div class="notan-seg-group" style="margin-top:8px;">
								<button type="button" class="notan-seg-btn is-active" data-notan-notif-filter="all"><?php esc_html_e( 'همه', 'notan-academy' ); ?></button>
								<button type="button" class="notan-seg-btn" data-notan-notif-filter="unread"><?php esc_html_e( 'خوانده‌نشده', 'notan-academy' ); ?></button>
							</div>
						</div>
						<button type="button" class="notan-fe-btn notan-fe-btn--ghost" data-notan-mark-read="0"><?php esc_html_e( 'علامت همه به‌عنوان خوانده‌شده', 'notan-academy' ); ?></button>
					</div>
					<?php if ( empty( $notif_data['items'] ) ) : ?>
						<div class="notan-empty-state"><?php esc_html_e( 'اعلان جدیدی ندارید.', 'notan-academy' ); ?></div>
					<?php else : ?>
						<?php foreach ( $notif_data['items'] as $n ) : ?>
							<?php $is_unread = empty( $n->is_read ) && empty( $n->read_at ); ?>
							<div data-notan-notif-item data-read-state="<?php echo $is_unread ? 'unread' : 'read'; ?>" style="padding:12px 0;border-bottom:1px solid var(--nt-mist-200);">
								<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
									<strong><?php echo esc_html( (string) $n->title ); ?></strong>
									<?php if ( $is_unread ) : ?><span class="notan-fe-badge is-done"><?php esc_html_e( 'جدید', 'notan-academy' ); ?></span><?php endif; ?>
								</div>
								<p style="margin:4px 0;font-size:13px;"><?php echo esc_html( (string) $n->message ); ?></p>
								<div class="notan-fe-meta"><?php echo esc_html( Notan_Academy_Jalali::format_date( (string) $n->created_at, true ) ); ?></div>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
			</div>

			<!-- 11. Athlete 360 Summary + Account Settings -->
			<div class="notan-fe-pane" data-notan-pane="profile">
				<div class="notan-fe-card">
					<h3 style="margin:0 0 14px;"><?php esc_html_e( 'نمای ۳۶۰ درجه ورزشکار', 'notan-academy' ); ?></h3>
					<div class="notan-fe-grid-3">
						<div style="background:var(--nt-mist-100);border:1px solid var(--nt-mist-200);border-radius:12px;padding:14px;font-size:12px;">
							<strong style="display:block;margin-bottom:10px;color:var(--nt-ink-900);"><?php esc_html_e( 'اطلاعات تماس و اضطراری', 'notan-academy' ); ?></strong>
							<div style="padding:5px 0;border-bottom:1px solid var(--nt-mist-200);display:flex;justify-content:space-between;"><span><?php esc_html_e( 'موبایل:', 'notan-academy' ); ?></span><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( is_array( $profile ) ? (string) ( $profile['mobile'] ?: '—' ) : '—' ) ); ?></strong></div>
							<div style="padding:5px 0;border-bottom:1px solid var(--nt-mist-200);display:flex;justify-content:space-between;"><span><?php esc_html_e( 'تماس اضطراری:', 'notan-academy' ); ?></span><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( is_array( $profile ) ? (string) ( $profile['emergency_contact'] ?: '—' ) : '—' ) ); ?></strong></div>
							<div style="padding:5px 0;display:flex;justify-content:space-between;"><span><?php esc_html_e( 'سلامت:', 'notan-academy' ); ?></span><strong><?php echo ! empty( $hp['has_injury_flag'] ) ? esc_html__( 'دارای سابقه آسیب', 'notan-academy' ) : esc_html__( 'تاییدشده', 'notan-academy' ); ?></strong></div>
						</div>
						<div style="background:var(--nt-mist-100);border:1px solid var(--nt-mist-200);border-radius:12px;padding:14px;font-size:12px;">
							<strong style="display:block;margin-bottom:10px;color:var(--nt-ink-900);"><?php esc_html_e( 'دوره‌ها و برنامه فعال', 'notan-academy' ); ?></strong>
							<div style="padding:5px 0;border-bottom:1px solid var(--nt-mist-200);display:flex;justify-content:space-between;"><span><?php esc_html_e( 'دوره‌های من:', 'notan-academy' ); ?></span><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( count( $my_courses ) . ' دوره' ) ); ?></strong></div>
							<div style="padding:5px 0;display:flex;justify-content:space-between;"><span><?php esc_html_e( 'برنامه تمرینی:', 'notan-academy' ); ?></span><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( count( $assignments ) . ' برنامه' ) ); ?></strong></div>
						</div>
						<div style="background:var(--nt-mist-100);border:1px solid var(--nt-mist-200);border-radius:12px;padding:14px;font-size:12px;">
							<strong style="display:block;margin-bottom:10px;color:var(--nt-ink-900);"><?php esc_html_e( 'اشتراک و حضور اخیر', 'notan-academy' ); ?></strong>
							<div style="padding:5px 0;border-bottom:1px solid var(--nt-mist-200);display:flex;justify-content:space-between;"><span><?php esc_html_e( 'اشتراک:', 'notan-academy' ); ?></span><strong><?php echo $active_sub ? esc_html( Notan_Academy_Jalali::format_date( (string) ( $active_sub['expiry_date'] ?? '' ) ) ) : esc_html__( 'غیرفعال', 'notan-academy' ); ?></strong></div>
							<div style="padding:5px 0;display:flex;justify-content:space-between;"><span><?php esc_html_e( 'حضور ثبت‌شده:', 'notan-academy' ); ?></span><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $att_present . ' از ' . $att_total ) ); ?></strong></div>
						</div>
					</div>
				</div>

				<div class="notan-fe-grid-2">
					<div class="notan-fe-card" style="margin-bottom:0;">
						<h3><?php esc_html_e( 'ویرایش اطلاعات شخصی و فیزیکی', 'notan-academy' ); ?></h3>
						<?php if ( is_array( $profile ) && empty( $profile['errors'] ) ) : ?>
							<form class="notan-fe-form" data-notan-ajax="notan_academy_update_profile">
								<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
								<label><?php esc_html_e( 'نام نمایشی', 'notan-academy' ); ?><input type="text" name="display_name" value="<?php echo esc_attr( (string) $profile['display_name'] ); ?>" required /></label>
								<div class="notan-fe-form-row-2">
									<label><?php esc_html_e( 'شماره موبایل', 'notan-academy' ); ?><input type="text" name="mobile" value="<?php echo esc_attr( (string) $profile['mobile'] ); ?>" /></label>
									<label><?php esc_html_e( 'تاریخ تولد', 'notan-academy' ); ?><input type="date" name="birth_date" value="<?php echo esc_attr( (string) ( $profile['birth_date'] ?? '' ) ); ?>" /></label>
								</div>
								<div class="notan-fe-form-row-2">
									<label><?php esc_html_e( 'قد (سانتی‌متر)', 'notan-academy' ); ?><input type="text" name="height_cm" value="<?php echo esc_attr( (string) ( $profile['height_cm'] ?? '' ) ); ?>" /></label>
									<label><?php esc_html_e( 'وزن (کیلوگرم)', 'notan-academy' ); ?><input type="text" name="weight_kg" value="<?php echo esc_attr( (string) ( $profile['weight_kg'] ?? '' ) ); ?>" /></label>
								</div>
								<label><?php esc_html_e( 'تماس اضطراری', 'notan-academy' ); ?><input type="text" name="emergency_contact" value="<?php echo esc_attr( (string) ( $profile['emergency_contact'] ?? '' ) ); ?>" /></label>
								<button type="submit" class="notan-fe-btn"><?php esc_html_e( 'ذخیره اطلاعات شخصی', 'notan-academy' ); ?></button>
							</form>
						<?php endif; ?>
					</div>

					<div class="notan-fe-card" style="margin-bottom:0;">
						<h3><?php esc_html_e( 'امنیت حساب و ترجیحات پیامک / اعلان‌ها', 'notan-academy' ); ?></h3>
						<form class="notan-fe-form" data-notan-ajax="notan_academy_update_account_settings">
							<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
							<input type="hidden" name="notify_prefs_submitted" value="1" />
							<label><?php esc_html_e( 'رمز عبور جدید (در صورت تغییر، حداقل ۸ کاراکتر شامل حرف انگلیسی و عدد)', 'notan-academy' ); ?>
								<input type="password" name="new_password" autocomplete="new-password" placeholder="<?php esc_attr_e( 'در صورت عدم تغییر خالی بگذارید', 'notan-academy' ); ?>" />
							</label>
							<div style="background:var(--nt-mist-100);padding:12px;border-radius:10px;border:1px solid var(--nt-mist-200);display:grid;gap:10px;">
								<label style="flex-direction:row;align-items:center;gap:8px;font-weight:500;">
									<input type="checkbox" name="sms_weekly_reminder" value="1" <?php checked( ! empty( $notify_pref['sms_weekly_reminder'] ) ); ?> style="width:auto;" />
									<?php esc_html_e( 'یادآور پیامکی گزارش هفتگی جمعه‌ها', 'notan-academy' ); ?>
								</label>
								<label style="flex-direction:row;align-items:center;gap:8px;font-weight:500;">
									<input type="checkbox" name="notify_coach_reply" value="1" <?php checked( ! empty( $notify_pref['notify_coach_reply'] ) ); ?> style="width:auto;" />
									<?php esc_html_e( 'اعلان پاسخ مربی و جلسات دوره', 'notan-academy' ); ?>
								</label>
								<label style="flex-direction:row;align-items:center;gap:8px;font-weight:500;">
									<input type="checkbox" name="sms_expiry_reminder" value="1" <?php checked( ! empty( $notify_pref['sms_expiry_reminder'] ) ); ?> style="width:auto;" />
									<?php esc_html_e( 'یادآور ۳ روز پیش از انقضای اشتراک', 'notan-academy' ); ?>
								</label>
							</div>
							<button type="submit" class="notan-fe-btn"><?php esc_html_e( 'ذخیره تنظیمات حساب و اعلان‌ها', 'notan-academy' ); ?></button>
						</form>
					</div>
				</div>
			</div>
		</div>
	</div>

	<!-- Sticky Mobile Bottom Navigation Bar (Reference 1 & 3 Mobile Dashboard) -->
	<nav class="notan-mobile-bottom-nav" aria-label="<?php esc_attr_e( 'ناوبری سریع موبایل ورزشکار', 'notan-academy' ); ?>">
		<button type="button" class="notan-mobile-nav-btn is-active" data-notan-tab="overview" data-notan-label="<?php esc_attr_e( 'پیشخوان', 'notan-academy' ); ?>">
			<?php echo $nav_icons['overview']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span><?php esc_html_e( 'خانه', 'notan-academy' ); ?></span>
		</button>
		<button type="button" class="notan-mobile-nav-btn" data-notan-tab="programs" data-notan-label="<?php esc_attr_e( 'برنامه تمرینی من', 'notan-academy' ); ?>">
			<?php echo $nav_icons['programs']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span><?php esc_html_e( 'تمرین‌ها', 'notan-academy' ); ?></span>
		</button>
		<button type="button" class="notan-mobile-nav-btn" data-notan-tab="courses" data-notan-label="<?php esc_attr_e( 'دوره‌های من', 'notan-academy' ); ?>">
			<?php echo $nav_icons['courses']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span><?php esc_html_e( 'دوره‌ها', 'notan-academy' ); ?></span>
		</button>
		<button type="button" class="notan-mobile-nav-btn" data-notan-tab="profile" data-notan-label="<?php esc_attr_e( 'پروفایل و تنظیمات', 'notan-academy' ); ?>">
			<?php echo $nav_icons['profile']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span><?php esc_html_e( 'پروفایل', 'notan-academy' ); ?></span>
		</button>
		<button type="button" class="notan-mobile-nav-btn" data-notan-mobile-menu-toggle aria-expanded="false">
			<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
			<span><?php esc_html_e( 'منو', 'notan-academy' ); ?></span>
		</button>
	</nav>
</div>
