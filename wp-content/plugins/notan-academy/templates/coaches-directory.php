<?php
/**
 * Notan Academy — Public Coaches Directory & Single Coach Profile Projection
 *
 * Privacy-safe: omits private mobile/email addresses on public display.
 * Shows specialty, experience, active athletes workload, weekly availability,
 * certifications, and active public courses taught by each coach.
 *
 * @var \NotanAcademy\Core\Container $container
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sc_atts    = isset( $shortcode_atts ) && is_array( $shortcode_atts ) ? $shortcode_atts : array();
$is_compact = ! empty( $sc_atts['compact'] ) && '0' !== (string) $sc_atts['compact'];
$limit      = ! empty( $sc_atts['limit'] ) ? max( 1, min( 50, absint( $sc_atts['limit'] ) ) ) : 50;
$coach_svc  = $container->get( 'coach_service' );
$course_svc = $container->get( 'course_service' );
$single_id  = isset( $_GET['notan_coach'] ) ? absint( $_GET['notan_coach'] ) : 0;
$single     = $single_id > 0 ? $coach_svc->get_coach( $single_id, false ) : null;
$list       = $coach_svc->get_public_directory( array( 'per_page' => $limit ) );
$back_url   = function_exists( 'notan_academy_get_coaches_url' ) ? remove_query_arg( 'notan_coach', notan_academy_get_coaches_url() ) : remove_query_arg( 'notan_coach' );

$fmt_exp = static function ( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return '';
	}
	if ( ctype_digit( $raw ) ) {
		return Notan_Academy_Jalali::to_persian_digits( $raw . ' سال سابقه' );
	}
	return Notan_Academy_Jalali::to_persian_digits( $raw ) . ( false === strpos( $raw, 'سابقه' ) ? ' سابقه' : '' );
};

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
<div class="<?php echo $is_compact ? 'notan-fe-compact' : 'notan-fe-shell'; ?>" dir="rtl">
	<?php if ( $single ) : ?>
		<?php
		$coach_uid = (int) ( $single['user_id'] ?? 0 );
		$catalog   = $coach_uid > 0 ? $course_svc->get_public_catalog( array( 'coach_user_id' => $coach_uid, 'per_page' => 20 ) ) : array( 'items' => array() );
		$courses   = (array) ( $catalog['items'] ?? array() );
		$workload  = is_array( $single['workload'] ?? null ) ? $single['workload'] : array();
		$avail     = is_array( $single['availability'] ?? null ) ? $single['availability'] : array();
		?>
		<div class="notan-fe-card">
			<div class="notan-fe-head">
				<div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
					<?php if ( '' !== $single['avatar_url'] ) : ?>
						<img src="<?php echo esc_url( $single['avatar_url'] ); ?>" alt="<?php echo esc_attr( $single['full_name'] ); ?>" style="width:92px;height:92px;object-fit:cover;border-radius:12px;border:1px solid var(--nt-mist-200);" />
					<?php else : ?>
						<div style="width:92px;height:92px;border-radius:12px;background:#0F172A;color:#86EFAC;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:24px;">
							<?php echo esc_html( mb_substr( (string) $single['full_name'], 0, 2 ) ); ?>
						</div>
					<?php endif; ?>
					<div>
						<div class="notan-fe-meta" style="color:var(--nt-brand-700);font-weight:700;margin-bottom:4px;"><?php echo esc_html( (string) $single['specialty'] ); ?></div>
						<h2><?php echo esc_html( $single['full_name'] ); ?></h2>
						<div class="notan-fe-meta" style="margin-top:4px;">
							<?php
							$cred_str  = trim( (string) ( $single['credential'] ?? '' ) );
							$cred_disp = ctype_digit( $cred_str ) ? $fmt_exp( $cred_str ) : $cred_str;
							$exp_disp  = $fmt_exp( $single['experience_label'] ?? '' );
							$parts     = array_filter(
								array(
									$cred_disp,
									( $exp_disp && $exp_disp !== $cred_disp ) ? $exp_disp : '',
									isset( $workload['active_athletes'] ) ? Notan_Academy_Jalali::to_persian_digits( (int) $workload['active_athletes'] . ' شاگرد فعال' ) : '',
								)
							);
							echo esc_html( implode( ' · ', $parts ) );
							?>
						</div>
					</div>
				</div>
				<a href="<?php echo esc_url( $back_url ); ?>" class="notan-fe-btn notan-fe-btn--ghost"><?php esc_html_e( 'بازگشت به فهرست مربیان', 'notan-academy' ); ?></a>
			</div>

			<?php if ( '' !== (string) $single['bio'] ) : ?>
				<p style="line-height:1.9;color:#334155;margin:0 0 14px;"><?php echo nl2br( esc_html( $single['bio'] ) ); ?></p>
			<?php endif; ?>

			<?php if ( '' !== (string) $single['certifications'] || '' !== (string) ( $single['qualifications'] ?? '' ) ) : ?>
				<div style="background:var(--nt-mist-100);border:1px solid var(--nt-mist-200);border-radius:10px;padding:12px 14px;margin-bottom:14px;">
					<?php if ( '' !== (string) $single['certifications'] ) : ?>
						<div class="notan-fe-meta" style="margin-bottom:4px;"><strong><?php esc_html_e( 'مدارک و گواهینامه‌ها:', 'notan-academy' ); ?></strong> <?php echo esc_html( $single['certifications'] ); ?></div>
					<?php endif; ?>
					<?php if ( '' !== (string) ( $single['qualifications'] ?? '' ) ) : ?>
						<div class="notan-fe-meta"><strong><?php esc_html_e( 'سوابق حرفه‌ای:', 'notan-academy' ); ?></strong> <?php echo esc_html( (string) $single['qualifications'] ); ?></div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $avail ) ) : ?>
				<div style="margin-top:16px;">
					<h3 style="margin:0 0 10px;font-size:15px;color:var(--nt-ink-900);"><?php esc_html_e( 'زمان‌بندی حضور و مربیگری هفتگی', 'notan-academy' ); ?></h3>
					<div class="notan-fe-grid" style="grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:10px;">
						<?php foreach ( $avail as $slot ) : ?>
							<?php
							$day_k = sanitize_key( (string) ( $slot['day'] ?? '' ) );
							$day_l = $weekday_labels[ $day_k ] ?? (string) ( $slot['day'] ?? '' );
							$win_l = trim( (string) ( $slot['from'] ?? '' ) . ' تا ' . (string) ( $slot['to'] ?? '' ) );
							?>
							<div style="background:var(--nt-mist-100);border:1px solid var(--nt-mist-200);border-radius:8px;padding:10px 12px;font-size:12px;">
								<strong style="display:block;color:var(--nt-ink-900);"><?php echo esc_html( $day_l ); ?></strong>
								<span class="notan-fe-meta"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $win_l ) ); ?></span>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $courses ) ) : ?>
				<div style="margin-top:18px;padding-top:16px;border-top:1px solid var(--nt-mist-200);">
					<h3 style="margin:0 0 12px;font-size:16px;color:var(--nt-ink-900);"><?php esc_html_e( 'دوره‌های آموزشی فعال این مربی', 'notan-academy' ); ?></h3>
					<div class="notan-fe-grid">
						<?php foreach ( $courses as $crs ) : ?>
							<?php
							$course_ref = '' !== (string) $crs['slug'] ? $crs['slug'] : $crs['id'];
							$course_url = function_exists( 'notan_academy_get_course_url' ) ? notan_academy_get_course_url( $course_ref ) : add_query_arg( 'notan_course', rawurlencode( (string) $course_ref ) );
							?>
							<div style="background:#ffffff;border:1px solid var(--nt-mist-200);border-radius:10px;padding:14px;">
								<div class="notan-fe-meta" style="font-size:11px;margin-bottom:4px;"><?php echo esc_html( (string) $crs['category_label'] . ' · ' . (string) $crs['course_type_label'] ); ?></div>
								<strong style="display:block;margin-bottom:6px;"><?php echo esc_html( (string) $crs['title'] ); ?></strong>
								<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
									<span class="notan-fe-meta"><?php echo (int) $crs['price_toman'] > 0 ? esc_html( Notan_Academy_Jalali::format_toman( (int) $crs['price_toman'] ) ) : esc_html__( 'رایگان', 'notan-academy' ); ?></span>
									<a href="<?php echo esc_url( $course_url ); ?>" class="notan-fe-btn notan-fe-btn--ghost"><?php esc_html_e( 'مشاهده دوره', 'notan-academy' ); ?></a>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<?php if ( ! $is_compact ) : ?>
			<div class="notan-fe-head">
				<div>
					<h2><?php esc_html_e( 'کادر مربیان رسمی آکادمی نوتان', 'notan-academy' ); ?></h2>
					<div class="notan-fe-meta"><?php esc_html_e( 'مشاهده تخصص، سوابق و دوره‌های فعال مربیان دارای مدرک مربیگری', 'notan-academy' ); ?></div>
				</div>
			</div>
		<?php endif; ?>
		<div class="notan-fe-grid">
			<?php if ( empty( $list['items'] ) ) : ?>
				<div class="notan-empty-state"><?php esc_html_e( 'در حال حاضر مربی فعالی ثبت نشده است.', 'notan-academy' ); ?></div>
			<?php else : ?>
				<?php foreach ( $list['items'] as $coach ) : ?>
					<?php
					$coach_url = function_exists( 'notan_academy_get_coaches_url' ) ? notan_academy_get_coaches_url( (int) $coach['id'] ) : add_query_arg( 'notan_coach', (int) $coach['id'] );
					$wload     = is_array( $coach['workload'] ?? null ) ? $coach['workload'] : array();
					?>
					<div class="notan-fe-card" style="display:flex;flex-direction:column;justify-content:space-between;">
						<div>
							<?php if ( '' !== $coach['avatar_url'] ) : ?>
								<img src="<?php echo esc_url( $coach['avatar_url'] ); ?>" alt="<?php echo esc_attr( $coach['full_name'] ); ?>" style="width:100%;height:176px;object-fit:cover;border-radius:8px;margin-bottom:12px;" />
							<?php else : ?>
								<div style="width:44px;height:44px;border-radius:10px;background:#0F172A;color:#86EFAC;font-weight:800;font-size:15px;display:flex;align-items:center;justify-content:center;margin-bottom:12px;">
									<?php echo esc_html( mb_substr( (string) $coach['full_name'], 0, 2 ) ); ?>
								</div>
							<?php endif; ?>
							<h3 style="margin:0 0 4px;font-size:16px;"><?php echo esc_html( $coach['full_name'] ); ?></h3>
							<div class="notan-fe-meta" style="margin-bottom:6px;"><?php echo esc_html( $coach['specialty'] ); ?></div>
							<div class="notan-fe-meta" style="font-size:12px;margin-bottom:12px;">
								<?php
								$c_exp   = $fmt_exp( $coach['experience_label'] ?? '' );
								$c_parts = array_filter(
									array(
										$c_exp,
										isset( $wload['active_athletes'] ) ? Notan_Academy_Jalali::to_persian_digits( (int) $wload['active_athletes'] . ' شاگرد' ) : '',
									)
								);
								echo esc_html( implode( ' · ', $c_parts ) );
								?>
							</div>
						</div>
						<a href="<?php echo esc_url( $coach_url ); ?>" class="notan-fe-btn notan-fe-btn--ghost" style="margin-top:auto;"><?php esc_html_e( 'مشاهده پروفایل', 'notan-academy' ); ?></a>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</div>
