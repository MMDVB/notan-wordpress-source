<?php
/**
 * Notan Academy — Native Course Detail, Collapsible Syllabus & Confirmation Modal (v3.0.0)
 *
 * Displays structured syllabus modules/sessions, prerequisites, coach profile link,
 * sticky summary sidebar, interactive enrollment confirmation modal (goal + consent),
 * and live session progress tracking for enrolled athletes.
 *
 * @var \NotanAcademy\Core\Container $container
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$course_svc = $container->get( 'course_service' );
$sc_atts    = isset( $shortcode_atts ) && is_array( $shortcode_atts ) ? $shortcode_atts : array();

if ( ! isset( $single ) || ! is_array( $single ) ) {
	$id_or_slug = isset( $_GET['notan_course'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['notan_course'] ) ) : '';
	if ( '' === $id_or_slug && ! empty( $sc_atts['course'] ) ) {
		$id_or_slug = sanitize_text_field( (string) $sc_atts['course'] );
	} elseif ( '' === $id_or_slug && ! empty( $sc_atts['id'] ) ) {
		$id_or_slug = (string) absint( $sc_atts['id'] );
	} elseif ( '' === $id_or_slug && ! empty( $sc_atts['slug'] ) ) {
		$id_or_slug = sanitize_title( (string) $sc_atts['slug'] );
	}
	$single = '' !== $id_or_slug ? $course_svc->get_course( $id_or_slug, true ) : null;
}

$courses_base_url = function_exists( 'notan_academy_get_course_url' ) ? notan_academy_get_course_url() : remove_query_arg( 'notan_course' );
$login_base_url   = function_exists( 'notan_academy_get_login_url' ) ? notan_academy_get_login_url( get_permalink() ?: $courses_base_url ) : home_url( '/login/' );

$uid           = get_current_user_id();
$enrollment    = ( $single && $uid > 0 ) ? $container->get( 'course_enrollment_repo' )->find_by_course_and_user( (int) $single['id'], $uid ) : null;
$is_enrolled   = ( $enrollment && in_array( (string) $enrollment->status, array( 'active', 'completed' ), true ) );
$completed_ids = $is_enrolled ? ( json_decode( (string) ( $enrollment->completed_sessions_json ?? '[]' ), true ) ?: array() ) : array();
$completed_ids = array_map( 'absint', (array) $completed_ids );

$coach_profile_url = '';
if ( $single && ! empty( $single['coach_user_id'] ) ) {
	$coach_row = $container->get( 'coach_repo' )->find_by_user_id( (int) $single['coach_user_id'] );
	if ( $coach_row && function_exists( 'notan_academy_get_coaches_url' ) ) {
		$coach_profile_url = notan_academy_get_coaches_url( (int) $coach_row->id );
	}
}
?>
<div class="notan-fe-shell" dir="rtl">
	<?php if ( ! $single ) : ?>
		<div class="notan-fe-card">
			<p class="notan-fe-meta"><?php esc_html_e( 'دوره آموزشی مورد نظر یافت نشد.', 'notan-academy' ); ?></p>
			<a href="<?php echo esc_url( $courses_base_url ); ?>" class="notan-fe-btn"><?php esc_html_e( 'بازگشت به فهرست دوره‌ها', 'notan-academy' ); ?></a>
		</div>
	<?php else : ?>
		<?php
		$cap       = (int) $single['capacity'];
		$enr       = (int) $single['enrolled_count'];
		$rem       = (int) ( $single['remaining_seats'] ?? max( 0, $cap - $enr ) );
		$is_full   = ! empty( $single['is_full'] );
		$fee_label = (int) $single['price_toman'] > 0
			? Notan_Academy_Jalali::format_toman( (int) $single['price_toman'] )
			: __( 'رایگان', 'notan-academy' );
		?>
		<div class="notan-fe-detail-grid">
			<!-- Main Course Info + Syllabus -->
			<div>
				<div class="notan-fe-card">
					<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
					<div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:10px;">
						<div class="notan-fe-meta" style="font-size:12px;">
							<?php
							echo esc_html(
								(string) $single['category_label'] . ' · ' . (string) $single['course_type_label'] . ' · ' . __( 'سطح:', 'notan-academy' ) . ' ' . (string) $single['difficulty_label'] . ' · ' . Notan_Academy_Jalali::status_label( (string) $single['status'] )
							);
							?>
						</div>
						<a href="<?php echo esc_url( $courses_base_url ); ?>" class="notan-fe-btn notan-fe-btn--ghost"><?php esc_html_e( 'همه دوره‌ها', 'notan-academy' ); ?></a>
					</div>

					<h2 style="margin:0 0 12px;font-size:24px;color:var(--nt-ink-900);"><?php echo esc_html( (string) $single['title'] ); ?></h2>
					<?php if ( '' !== (string) $single['description'] ) : ?>
						<p style="line-height:1.9;color:#334155;margin:0 0 16px;"><?php echo nl2br( esc_html( (string) $single['description'] ) ); ?></p>
					<?php endif; ?>

					<div class="notan-fe-kpi-row" style="margin-bottom:0;padding-top:14px;border-top:1px solid var(--nt-mist-200);">
						<div class="notan-fe-kpi">
							<span><?php esc_html_e( 'مدت دوره', 'notan-academy' ); ?></span>
							<strong><?php echo '' !== (string) $single['duration_label'] ? esc_html( (string) $single['duration_label'] ) : esc_html( Notan_Academy_Jalali::to_persian_digits( (int) $single['sessions_count'] . ' جلسه' ) ); ?></strong>
						</div>
						<div class="notan-fe-kpi">
							<span><?php esc_html_e( 'تعداد جلسات', 'notan-academy' ); ?></span>
							<strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) $single['sessions_count'] . ' جلسه' ) ); ?></strong>
						</div>
						<div class="notan-fe-kpi">
							<span><?php esc_html_e( 'ظرفیت', 'notan-academy' ); ?></span>
							<strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $cap > 0 ? "{$enr} / {$cap} نفر" : "{$enr} نفر" ) ); ?></strong>
						</div>
						<?php if ( $is_enrolled ) : ?>
							<div class="notan-fe-kpi">
								<span><?php esc_html_e( 'پیشرفت شما', 'notan-academy' ); ?></span>
								<strong data-notan-course-progress="<?php echo esc_attr( (string) $single['id'] ); ?>"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) $enrollment->progress_percent . '%' ) ); ?></strong>
							</div>
						<?php endif; ?>
					</div>
				</div>

				<?php if ( '' !== (string) $single['prerequisites'] || '' !== (string) $single['schedule_text'] || '' !== (string) ( $single['location_text'] ?? '' ) ) : ?>
					<div class="notan-fe-card">
						<h3 style="margin:0 0 12px;font-size:16px;color:var(--nt-ink-900);"><?php esc_html_e( 'پیش‌نیازها و برنامه زمان‌بندی', 'notan-academy' ); ?></h3>
						<?php if ( '' !== (string) $single['prerequisites'] ) : ?>
							<p class="notan-fe-meta" style="margin:0 0 8px;"><strong><?php esc_html_e( 'پیش‌نیاز:', 'notan-academy' ); ?></strong> <?php echo esc_html( (string) $single['prerequisites'] ); ?></p>
						<?php endif; ?>
						<?php if ( '' !== (string) $single['schedule_text'] ) : ?>
							<p class="notan-fe-meta" style="margin:0 0 8px;"><strong><?php esc_html_e( 'زمان برگزاری:', 'notan-academy' ); ?></strong> <?php echo esc_html( (string) $single['schedule_text'] ); ?></p>
						<?php endif; ?>
						<?php if ( '' !== (string) ( $single['location_text'] ?? '' ) ) : ?>
							<p class="notan-fe-meta" style="margin:0;"><strong><?php esc_html_e( 'محل برگزاری:', 'notan-academy' ); ?></strong> <?php echo esc_html( (string) $single['location_text'] ); ?></p>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<div class="notan-fe-card">
					<h3 style="margin:0 0 14px;font-size:16px;color:var(--nt-ink-900);"><?php esc_html_e( 'سرفصل بومی دوره و جلسات آموزشی', 'notan-academy' ); ?></h3>
					<?php $modules = (array) ( $single['syllabus_modules'] ?? array() ); ?>
					<?php if ( empty( $modules ) ) : ?>
						<p class="notan-fe-meta"><?php esc_html_e( 'سرفصل‌های این دوره به‌زودی منتشر می‌شوند.', 'notan-academy' ); ?></p>
					<?php else : ?>
						<?php foreach ( $modules as $m_idx => $mod ) : ?>
							<details class="notan-syllabus-acc" <?php echo 0 === (int) $m_idx ? 'open' : ''; ?>>
								<summary>
									<span><?php echo esc_html( (string) $mod['module_title'] ); ?></span>
									<span class="notan-fe-meta"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( count( (array) $mod['sessions'] ) . ' جلسه' ) ); ?></span>
								</summary>
								<div class="notan-syllabus-acc-body">
									<div class="notan-workout-list">
										<?php foreach ( (array) $mod['sessions'] as $ses ) : ?>
											<?php
											$sid     = (int) $ses['id'];
											$is_done = in_array( $sid, $completed_ids, true );
											$can_see = $is_enrolled || ! empty( $ses['is_preview'] );
											?>
											<div class="notan-workout-item">
												<div class="notan-workout-top">
													<div>
														<strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $ses['session_order'] . '. ' ) . (string) $ses['title'] ); ?></strong>
														<div class="notan-fe-meta">
															<?php echo esc_html( Notan_Academy_Jalali::delivery_label( (string) $ses['delivery_mode'] ) . ' · ' . Notan_Academy_Jalali::to_persian_digits( (int) $ses['duration_minutes'] ) . ' دقیقه' ); ?>
															<?php if ( ! empty( $ses['is_preview'] ) && ! $is_enrolled ) : ?> · <span class="notan-fe-badge is-done"><?php esc_html_e( 'پیش‌نمایش رایگان', 'notan-academy' ); ?></span><?php endif; ?>
														</div>
														<?php if ( $can_see && '' !== (string) $ses['description'] ) : ?>
															<p class="notan-fe-meta" style="margin:6px 0 0;"><?php echo esc_html( (string) $ses['description'] ); ?></p>
														<?php endif; ?>
														<?php if ( $can_see && '' !== (string) $ses['video_url'] ) : ?>
															<a href="<?php echo esc_url( (string) $ses['video_url'] ); ?>" target="_blank" rel="noopener" class="notan-fe-btn notan-fe-btn--ghost" style="margin-top:8px;"><?php esc_html_e( 'مشاهده محتوای جلسه', 'notan-academy' ); ?></a>
														<?php endif; ?>
													</div>
													<?php if ( $is_enrolled ) : ?>
														<button type="button"
															class="notan-fe-btn <?php echo $is_done ? 'notan-fe-btn--ghost' : ''; ?>"
															data-notan-complete-course-session="<?php echo esc_attr( (string) $sid ); ?>"
															data-course-id="<?php echo esc_attr( (string) $single['id'] ); ?>"
															data-completed="<?php echo $is_done ? '0' : '1'; ?>">
															<?php echo $is_done ? esc_html__( 'تکمیل شده ✓', 'notan-academy' ) : esc_html__( 'علامت تکمیل', 'notan-academy' ); ?>
														</button>
													<?php endif; ?>
												</div>
											</div>
										<?php endforeach; ?>
									</div>
								</div>
							</details>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
			</div>

			<!-- Sticky Sidebar Enrollment & Coach Card -->
			<div class="notan-fe-detail-aside">
				<div class="notan-fe-card">
					<?php if ( ! empty( $single['thumbnail_url'] ) ) : ?>
						<img src="<?php echo esc_url( (string) $single['thumbnail_url'] ); ?>" alt="<?php echo esc_attr( (string) $single['title'] ); ?>" class="notan-course-cover" />
					<?php endif; ?>

					<div style="display:flex;align-items:baseline;justify-content:space-between;margin-bottom:10px;">
						<span class="notan-fe-meta"><?php esc_html_e( 'شهریه دوره', 'notan-academy' ); ?></span>
						<strong style="font-size:18px;color:var(--nt-ink-900);"><?php echo esc_html( $fee_label ); ?></strong>
					</div>

					<div style="margin-bottom:14px;">
						<?php if ( $is_full ) : ?>
							<span class="notan-status-text is-danger"><span class="notan-status-dot"></span><?php esc_html_e( 'ظرفیت این دوره تکمیل شده است', 'notan-academy' ); ?></span>
						<?php elseif ( $cap > 0 ) : ?>
							<span class="notan-status-text is-success"><span class="notan-status-dot"></span><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $rem . ' صندلی خالی باقی‌مانده' ) ); ?></span>
						<?php else : ?>
							<span class="notan-status-text is-success"><span class="notan-status-dot"></span><?php esc_html_e( 'ظرفیت ثبت‌نام باز است', 'notan-academy' ); ?></span>
						<?php endif; ?>
					</div>

					<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>

					<?php if ( $is_enrolled ) : ?>
						<div class="notan-fe-alert notan-fe-alert--success" style="margin:0 0 10px;">
							<?php esc_html_e( 'شما در این دوره ثبت‌نام شده‌اید.', 'notan-academy' ); ?>
						</div>
						<a href="<?php echo esc_url( function_exists( 'notan_academy_get_dashboard_url' ) ? notan_academy_get_dashboard_url() : home_url( '/dashboard/' ) ); ?>" class="notan-fe-btn" style="width:100%;margin-bottom:8px;"><?php esc_html_e( 'ادامه یادگیری در پنل', 'notan-academy' ); ?></a>
						<button type="button" class="notan-fe-btn notan-btn-danger-outline" style="width:100%;" data-notan-cancel-course="<?php echo esc_attr( (string) $single['id'] ); ?>"><?php esc_html_e( 'انصراف از دوره', 'notan-academy' ); ?></button>
					<?php elseif ( $is_full ) : ?>
						<button type="button" class="notan-fe-btn" style="width:100%;opacity:0.6;cursor:not-allowed;" disabled><?php esc_html_e( 'تکمیل ظرفیت', 'notan-academy' ); ?></button>
					<?php elseif ( (int) $single['wc_product_id'] > 0 && function_exists( 'wc_get_product' ) ) : ?>
						<a href="<?php echo esc_url( add_query_arg( 'add-to-cart', (int) $single['wc_product_id'], wc_get_checkout_url() ) ); ?>" class="notan-fe-btn" style="width:100%;"><?php esc_html_e( 'خرید و ثبت‌نام آنلاین', 'notan-academy' ); ?></a>
					<?php elseif ( is_user_logged_in() ) : ?>
						<button type="button" class="notan-fe-btn" style="width:100%;" data-notan-open-enroll-modal><?php esc_html_e( 'ثبت‌نام در این دوره', 'notan-academy' ); ?></button>
					<?php else : ?>
						<a href="<?php echo esc_url( $login_base_url ); ?>" class="notan-fe-btn" style="width:100%;"><?php esc_html_e( 'ورود برای ثبت‌نام', 'notan-academy' ); ?></a>
					<?php endif; ?>

					<?php if ( '' !== (string) $single['coach_name'] ) : ?>
						<div style="margin-top:16px;padding-top:12px;border-top:1px solid var(--nt-mist-200);display:flex;align-items:center;justify-content:space-between;font-size:13px;">
							<span><?php esc_html_e( 'مربی دوره:', 'notan-academy' ); ?> <strong><?php echo esc_html( (string) $single['coach_name'] ); ?></strong></span>
							<?php if ( '' !== $coach_profile_url ) : ?>
								<a href="<?php echo esc_url( $coach_profile_url ); ?>" style="color:var(--nt-brand-700);font-weight:700;text-decoration:none;"><?php esc_html_e( 'پروفایل مربی', 'notan-academy' ); ?></a>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>

		<?php if ( is_user_logged_in() && ! $is_enrolled && ! $is_full && ( (int) $single['wc_product_id'] <= 0 || ! function_exists( 'wc_get_product' ) ) ) : ?>
			<!-- Enrollment Confirmation Modal (Mockup 7) -->
			<div class="notan-modal-backdrop" data-notan-enroll-modal role="dialog" aria-modal="true" aria-labelledby="notan-enroll-modal-title">
				<div class="notan-modal-dialog">
					<div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px;">
						<h3 id="notan-enroll-modal-title" style="margin:0;font-size:18px;"><?php echo esc_html( __( 'تأیید ثبت‌نام در دوره:', 'notan-academy' ) . ' ' . $single['title'] ); ?></h3>
						<button type="button" class="notan-fe-btn notan-fe-btn--ghost" style="padding:4px 10px;" data-notan-close-enroll-modal aria-label="<?php esc_attr_e( 'بستن', 'notan-academy' ); ?>">✕</button>
					</div>
					<div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;padding-bottom:12px;margin-bottom:14px;border-bottom:1px solid var(--nt-mist-200);font-size:12px;">
						<div><span class="notan-fe-meta" style="display:block;"><?php esc_html_e( 'ظرفیت فعلی', 'notan-academy' ); ?></span><strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $cap > 0 ? "{$enr} از {$cap} نفر" : "{$enr} نفر" ) ); ?></strong></div>
						<div><span class="notan-fe-meta" style="display:block;"><?php esc_html_e( 'مربی مسئول', 'notan-academy' ); ?></span><strong><?php echo esc_html( (string) ( $single['coach_name'] ?: '—' ) ); ?></strong></div>
						<div><span class="notan-fe-meta" style="display:block;"><?php esc_html_e( 'مبلغ قابل پرداخت', 'notan-academy' ); ?></span><strong style="color:var(--nt-brand-700);"><?php echo esc_html( $fee_label ); ?></strong></div>
					</div>
					<form class="notan-fe-form" data-notan-ajax="notan_academy_enroll_course" data-notan-reload>
						<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
						<input type="hidden" name="course_id" value="<?php echo esc_attr( (string) $single['id'] ); ?>" />
						<label>
							<?php esc_html_e( 'هدف ورزشی شما از شرکت در دوره', 'notan-academy' ); ?>
							<input type="text" name="goal" placeholder="<?php esc_attr_e( 'مثلاً افزایش قدرت پایه، بهبود سرعت یا آمادگی عمومی', 'notan-academy' ); ?>" />
						</label>
						<label style="flex-direction:row;align-items:flex-start;gap:8px;font-weight:500;cursor:pointer;">
							<input type="checkbox" name="consent" value="1" required style="width:auto;margin-top:3px;" />
							<span><?php esc_html_e( 'تأیید می‌کنم پیش‌نیازهای سلامت و قوانین حضوروغیاب آکادمی را مطالعه کرده‌ام.', 'notan-academy' ); ?></span>
						</label>
						<div style="display:flex;justify-content:flex-end;gap:10px;margin-top:6px;">
							<button type="button" class="notan-fe-btn notan-fe-btn--ghost" data-notan-close-enroll-modal><?php esc_html_e( 'انصراف', 'notan-academy' ); ?></button>
							<button type="submit" class="notan-fe-btn"><?php esc_html_e( 'تأیید و تکمیل ثبت‌نام', 'notan-academy' ); ?></button>
						</div>
					</form>
				</div>
			</div>
		<?php endif; ?>
	<?php endif; ?>
</div>
