<?php
/**
 * Notan Academy — Athlete Enrolled Native Courses & Live Progress View (v3.0.0)
 *
 * @var \NotanAcademy\Core\Container $container
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$uid        = get_current_user_id();
$my_courses = $container->get( 'course_service' )->get_my_courses( $uid );
?>
<div class="notan-fe-shell" dir="rtl">
	<div class="notan-fe-hero">
		<div>
			<span class="notan-fe-hero-kicker"><?php esc_html_e( 'آموزش و پیشرفت', 'notan-academy' ); ?></span>
			<h2><?php esc_html_e( 'دوره‌های من، پیشرفت و برنامه جلسات', 'notan-academy' ); ?></h2>
			<div class="notan-fe-hero-sub"><?php esc_html_e( 'مشاهده سرفصل‌ها، ثبت تکمیل جلسات و پیگیری پیشرفت دوره‌های ثبت‌نام‌شده', 'notan-academy' ); ?></div>
		</div>
		<a href="<?php echo esc_url( function_exists( 'notan_academy_get_course_url' ) ? notan_academy_get_course_url() : home_url( '/courses/' ) ); ?>" class="notan-fe-btn"><?php esc_html_e( 'مرور همه دوره‌ها', 'notan-academy' ); ?></a>
	</div>

	<?php if ( empty( $my_courses ) ) : ?>
		<div class="notan-empty-state">
			<strong style="display:block;color:var(--nt-ink-900);margin-bottom:6px;"><?php esc_html_e( 'شما هنوز در هیچ دوره آموزشی ثبت‌نام نکرده‌اید', 'notan-academy' ); ?></strong>
			<p style="margin:0 0 12px;"><?php esc_html_e( 'برای شروع یادگیری، از فهرست دوره‌های تخصصی آکادمی دوره مناسب خود را انتخاب کنید.', 'notan-academy' ); ?></p>
			<a href="<?php echo esc_url( function_exists( 'notan_academy_get_course_url' ) ? notan_academy_get_course_url() : home_url( '/courses/' ) ); ?>" class="notan-fe-btn"><?php esc_html_e( 'مشاهده دوره‌های آموزشی', 'notan-academy' ); ?></a>
		</div>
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
				<div class="notan-fe-card" style="display:flex;flex-direction:column;height:100%;margin-bottom:0;">
					<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
					<?php if ( ! empty( $mc['thumbnail_url'] ) ) : ?>
						<a href="<?php echo esc_url( $detail_url ); ?>" style="display:block;margin-bottom:12px;">
							<img src="<?php echo esc_url( (string) $mc['thumbnail_url'] ); ?>" alt="<?php echo esc_attr( (string) $mc['title'] ); ?>" class="notan-course-cover" style="height:148px;margin-bottom:0;" loading="lazy" />
						</a>
					<?php endif; ?>
					<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:10px;">
						<div>
							<h3 style="margin:0 0 4px;font-size:17px;font-weight:800;">
								<a href="<?php echo esc_url( $detail_url ); ?>" style="color:var(--nt-ink-900);text-decoration:none;"><?php echo esc_html( (string) $mc['title'] ); ?></a>
							</h3>
							<div class="notan-fe-meta" style="font-size:12px;">
								<?php echo esc_html( (string) ( $mc['coach_name'] ?: 'مربی آکادمی' ) ); ?>
								<?php if ( '' !== (string) ( $mc['schedule_text'] ?? '' ) ) : ?> · <?php echo esc_html( (string) $mc['schedule_text'] ); ?><?php endif; ?>
							</div>
						</div>
						<span class="notan-fe-badge is-done" data-notan-course-progress="<?php echo esc_attr( (string) $cid ); ?>">
							<?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $pct . '%' ) ); ?>
						</span>
					</div>

					<div class="notan-progress-track" style="margin-bottom:14px;">
						<div class="notan-progress-fill" data-notan-course-bar="<?php echo esc_attr( (string) $cid ); ?>" style="width:<?php echo esc_attr( (string) $pct ); ?>%;"></div>
					</div>

					<?php if ( ! empty( $mc['sessions'] ) ) : ?>
						<details class="notan-syllabus-acc" style="margin-bottom:12px;">
							<summary>
								<span><?php esc_html_e( 'جلسات و تکمیل دوره', 'notan-academy' ); ?></span>
								<span class="notan-fe-meta"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( count( $comp_list ) . ' / ' . count( (array) $mc['sessions'] ) ) ); ?></span>
							</summary>
							<div class="notan-syllabus-acc-body">
								<div class="notan-workout-list">
									<?php foreach ( $mc['sessions'] as $ses ) : ?>
										<?php
										$sid     = (int) $ses['id'];
										$is_done = in_array( $sid, $comp_list, true );
										?>
										<div class="notan-workout-item" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
											<div>
												<strong><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $ses['session_order'] . '. ' ) . (string) $ses['title'] ); ?></strong>
												<div class="notan-fe-meta"><?php echo esc_html( (string) $ses['module_title'] . ' · ' . Notan_Academy_Jalali::to_persian_digits( (int) $ses['duration_minutes'] ) . ' دقیقه' ); ?></div>
											</div>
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

					<div style="margin-top:auto;display:flex;justify-content:flex-end;">
						<a href="<?php echo esc_url( $detail_url ); ?>" class="notan-fe-btn notan-fe-btn--ghost"><?php esc_html_e( 'مشاهده سرفصل کامل دوره', 'notan-academy' ); ?></a>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
