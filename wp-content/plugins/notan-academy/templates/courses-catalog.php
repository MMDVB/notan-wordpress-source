<?php
/**
 * Notan Academy — Native Courses Catalog & Single Course View (v3.0.0)
 *
 * @var \NotanAcademy\Core\Container $container
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$course_svc   = $container->get( 'course_service' );
$single_param = isset( $_GET['notan_course'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['notan_course'] ) ) : '';
if ( '' !== $single_param ) {
	$single = $course_svc->get_course( $single_param, true );
	if ( $single ) {
		include __DIR__ . '/course-detail.php';
		return;
	}
}

$sc_atts        = isset( $shortcode_atts ) && is_array( $shortcode_atts ) ? $shortcode_atts : array();
$is_compact     = ! empty( $sc_atts['compact'] ) && '0' !== (string) $sc_atts['compact'];
$show_filters   = isset( $sc_atts['show_filters'] ) && '' !== (string) $sc_atts['show_filters']
	? ( '0' !== (string) $sc_atts['show_filters'] )
	: ! $is_compact;
$limit          = ! empty( $sc_atts['limit'] ) ? max( 1, min( 50, absint( $sc_atts['limit'] ) ) ) : 36;
$category       = isset( $_GET['course_cat'] ) ? sanitize_key( (string) wp_unslash( $_GET['course_cat'] ) ) : sanitize_key( (string) ( $sc_atts['category'] ?? '' ) );
$course_type    = isset( $_GET['course_type'] ) ? sanitize_key( (string) wp_unslash( $_GET['course_type'] ) ) : sanitize_key( (string) ( $sc_atts['course_type'] ?? '' ) );
$difficulty     = isset( $_GET['difficulty'] ) ? sanitize_key( (string) wp_unslash( $_GET['difficulty'] ) ) : sanitize_key( (string) ( $sc_atts['difficulty'] ?? '' ) );
$search_q       = isset( $_GET['q'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['q'] ) ) : '';
$only_available = ! empty( $_GET['only_available'] );

$catalog = $course_svc->get_public_catalog(
	array(
		'category'    => $category,
		'course_type' => $course_type,
		'difficulty'  => $difficulty,
		'search'      => $search_q,
		'per_page'    => $only_available ? 50 : $limit,
	)
);

$items = (array) ( $catalog['items'] ?? array() );
if ( $only_available ) {
	$items = array_values(
		array_filter(
			$items,
			function ( $item ) {
				return empty( $item['is_full'] );
			}
		)
	);
	$items = array_slice( $items, 0, $limit );
}

$categories   = \NotanAcademy\Services\CourseService::get_category_labels();
$types        = \NotanAcademy\Services\CourseService::get_course_type_labels();
$difficulties = \NotanAcademy\Services\CourseService::get_difficulty_labels();
$login_url    = function_exists( 'notan_academy_get_login_url' ) ? notan_academy_get_login_url() : home_url( '/login/' );
?>
<div class="<?php echo $is_compact ? 'notan-fe-compact' : 'notan-fe-shell'; ?>" dir="rtl">
	<?php if ( ! $is_compact ) : ?>
		<div class="notan-fe-hero">
			<div>
				<span class="notan-fe-hero-kicker"><?php esc_html_e( 'آموزش تخصصی ورزش', 'notan-academy' ); ?></span>
				<h2><?php esc_html_e( 'دوره‌های آموزشی تخصصی آکادمی نوتان', 'notan-academy' ); ?></h2>
				<div class="notan-fe-hero-sub"><?php esc_html_e( 'جستجو و فیلتر بر اساس دسته‌بندی، سطح، نحوه برگزاری، مربی، شهریه و ظرفیت باقیمانده', 'notan-academy' ); ?></div>
			</div>
			<?php if ( is_user_logged_in() ) : ?>
				<a href="<?php echo esc_url( function_exists( 'notan_academy_get_dashboard_url' ) ? notan_academy_get_dashboard_url() : home_url( '/dashboard/' ) ); ?>" class="notan-fe-btn"><?php esc_html_e( 'دوره‌های من در پنل', 'notan-academy' ); ?></a>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( $show_filters ) : ?>
		<form method="get" class="notan-fe-card notan-fe-form notan-fe-filter-form" style="display:grid;gap:12px;">
			<div class="notan-fe-grid" style="grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:10px;width:100%;">
				<label>
					<span class="notan-fe-meta"><?php esc_html_e( 'جستجو در دوره‌ها', 'notan-academy' ); ?></span>
					<input type="text" name="q" value="<?php echo esc_attr( $search_q ); ?>" placeholder="<?php esc_attr_e( 'عنوان دوره یا موضوع...', 'notan-academy' ); ?>" />
				</label>
				<label>
					<span class="notan-fe-meta"><?php esc_html_e( 'دسته‌بندی', 'notan-academy' ); ?></span>
					<select name="course_cat">
						<option value=""><?php esc_html_e( 'همه دسته‌ها', 'notan-academy' ); ?></option>
						<?php foreach ( $categories as $ck => $cl ) : ?>
							<option value="<?php echo esc_attr( $ck ); ?>" <?php selected( $category, $ck ); ?>><?php echo esc_html( $cl ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label>
					<span class="notan-fe-meta"><?php esc_html_e( 'نحوه برگزاری', 'notan-academy' ); ?></span>
					<select name="course_type">
						<option value=""><?php esc_html_e( 'حضوری و آنلاین', 'notan-academy' ); ?></option>
						<?php foreach ( $types as $tk => $tl ) : ?>
							<option value="<?php echo esc_attr( $tk ); ?>" <?php selected( $course_type, $tk ); ?>><?php echo esc_html( $tl ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label>
					<span class="notan-fe-meta"><?php esc_html_e( 'سطح دوره', 'notan-academy' ); ?></span>
					<select name="difficulty">
						<option value=""><?php esc_html_e( 'همه سطوح', 'notan-academy' ); ?></option>
						<?php foreach ( $difficulties as $dk => $dl ) : ?>
							<option value="<?php echo esc_attr( $dk ); ?>" <?php selected( $difficulty, $dk ); ?>><?php echo esc_html( $dl ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			</div>
			<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding-top:10px;border-top:1px solid var(--nt-mist-200);">
				<div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;">
					<label style="flex-direction:row;align-items:center;gap:6px;font-weight:500;cursor:pointer;">
						<input type="checkbox" name="only_available" value="1" <?php checked( $only_available ); ?> style="width:auto;height:auto;" />
						<span><?php esc_html_e( 'فقط دوره‌های دارای ظرفیت باز', 'notan-academy' ); ?></span>
					</label>
					<span class="notan-fe-meta"><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( sprintf( __( 'نمایش %d دوره', 'notan-academy' ), count( $items ) ) ) ); ?></span>
				</div>
				<div style="display:flex;gap:8px;flex-wrap:wrap;">
					<button type="submit" class="notan-fe-btn"><?php esc_html_e( 'اعمال فیلتر', 'notan-academy' ); ?></button>
					<?php if ( '' !== $category || '' !== $course_type || '' !== $difficulty || '' !== $search_q || $only_available ) : ?>
						<a href="<?php echo esc_url( remove_query_arg( array( 'course_cat', 'course_type', 'difficulty', 'q', 'only_available' ) ) ); ?>" class="notan-fe-btn notan-fe-btn--ghost"><?php esc_html_e( 'نمایش همه دوره‌ها', 'notan-academy' ); ?></a>
					<?php endif; ?>
				</div>
			</div>
		</form>
	<?php endif; ?>

	<?php if ( empty( $items ) ) : ?>
		<div class="notan-empty-state">
			<strong style="display:block;color:var(--nt-ink-900);margin-bottom:6px;"><?php esc_html_e( 'دوره‌ای با این فیلتر یافت نشد', 'notan-academy' ); ?></strong>
			<p style="margin:0 0 12px;"><?php esc_html_e( 'فیلترهای دسته‌بندی یا جستجو را بازنشانی کنید.', 'notan-academy' ); ?></p>
			<?php if ( $show_filters ) : ?>
				<a href="<?php echo esc_url( remove_query_arg( array( 'course_cat', 'course_type', 'difficulty', 'q', 'only_available' ) ) ); ?>" class="notan-fe-btn notan-fe-btn--ghost"><?php esc_html_e( 'پاک‌سازی فیلترها', 'notan-academy' ); ?></a>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<div class="<?php echo $is_compact ? 'notan-fe-grid' : 'notan-fe-grid-3'; ?>">
			<?php foreach ( $items as $crs ) : ?>
				<?php
				$course_ref = '' !== (string) $crs['slug'] ? $crs['slug'] : $crs['id'];
				$detail_url = function_exists( 'notan_academy_get_course_url' ) ? notan_academy_get_course_url( $course_ref ) : add_query_arg( 'notan_course', rawurlencode( (string) $course_ref ) );
				$cap        = (int) $crs['capacity'];
				$rem        = (int) ( $crs['remaining_seats'] ?? 0 );
				$is_full    = ! empty( $crs['is_full'] );
				?>
				<div class="notan-fe-card notan-course-card">
					<a href="<?php echo esc_url( $detail_url ); ?>" class="notan-course-card-media">
						<?php if ( ! empty( $crs['thumbnail_url'] ) ) : ?>
							<img src="<?php echo esc_url( (string) $crs['thumbnail_url'] ); ?>" alt="<?php echo esc_attr( (string) $crs['title'] ); ?>" loading="lazy" />
						<?php else : ?>
							<span style="font-family:var(--font-display,'Outfit',sans-serif);font-weight:800;font-size:18px;letter-spacing:0.1em;color:rgba(255,255,255,0.45);">NOTAN</span>
						<?php endif; ?>
						<span class="notan-course-card-badge"><?php echo esc_html( (string) ( $crs['category_label'] ?: $crs['difficulty_label'] ) ); ?></span>
					</a>

					<div class="notan-course-card-body">
						<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>

						<div class="notan-fe-meta" style="font-size:12px;margin-bottom:6px;display:flex;flex-wrap:wrap;gap:8px;">
							<span><?php echo esc_html( (string) $crs['course_type_label'] ); ?></span>
							<span>&middot;</span>
							<span><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( (int) $crs['sessions_count'] . ' جلسه' ) ); ?></span>
							<?php if ( '' !== (string) $crs['difficulty_label'] ) : ?>
								<span>&middot;</span>
								<span><?php echo esc_html( (string) $crs['difficulty_label'] ); ?></span>
							<?php endif; ?>
						</div>

						<h3 style="margin:0 0 8px;font-size:16px;font-weight:800;line-height:1.45;">
							<a href="<?php echo esc_url( $detail_url ); ?>" style="color:var(--nt-ink-900);text-decoration:none;"><?php echo esc_html( (string) $crs['title'] ); ?></a>
						</h3>

						<?php if ( '' !== (string) $crs['coach_name'] ) : ?>
							<div class="notan-fe-meta" style="font-size:12px;margin-bottom:8px;">
								<?php echo esc_html( __( 'مربی:', 'notan-academy' ) . ' ' . $crs['coach_name'] ); ?>
								<?php if ( '' !== (string) ( $crs['start_date'] ?? '' ) ) : ?>
									&middot; <?php echo esc_html( __( 'شروع:', 'notan-academy' ) . ' ' . Notan_Academy_Jalali::format_jalali_datetime( (string) $crs['start_date'], 'Y/m/d' ) ); ?>
								<?php endif; ?>
							</div>
						<?php endif; ?>

						<?php if ( '' !== (string) $crs['short_description'] ) : ?>
							<p class="notan-fe-meta" style="margin:0 0 12px;line-height:1.65;font-size:12px;"><?php echo esc_html( wp_trim_words( (string) $crs['short_description'], 16 ) ); ?></p>
						<?php endif; ?>

						<div style="padding-top:12px;border-top:1px solid var(--nt-mist-200);display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-top:auto;">
							<div>
								<div style="font-weight:800;color:var(--nt-ink-900);font-size:14px;">
									<?php
									echo (int) $crs['price_toman'] > 0
										? esc_html( Notan_Academy_Jalali::format_toman( (int) $crs['price_toman'] ) )
										: esc_html__( 'رایگان / ویژه اعضا', 'notan-academy' );
									?>
								</div>
								<?php if ( $is_full ) : ?>
									<span class="notan-status-text is-danger"><span class="notan-status-dot"></span><?php esc_html_e( 'تکمیل ظرفیت', 'notan-academy' ); ?></span>
								<?php elseif ( $cap > 0 ) : ?>
									<span class="notan-status-text is-success"><span class="notan-status-dot"></span><?php echo esc_html( Notan_Academy_Jalali::to_persian_digits( $rem . ' ظرفیت باقی‌مانده' ) ); ?></span>
								<?php else : ?>
									<span class="notan-status-text is-success"><span class="notan-status-dot"></span><?php esc_html_e( 'ثبت‌نام باز', 'notan-academy' ); ?></span>
								<?php endif; ?>
							</div>
							<div style="display:flex;gap:6px;flex-wrap:wrap;">
								<a href="<?php echo esc_url( $detail_url ); ?>" class="notan-fe-btn notan-fe-btn--ghost"><?php esc_html_e( 'مشاهده', 'notan-academy' ); ?></a>
								<?php if ( $is_full ) : ?>
									<span class="notan-fe-badge"><?php esc_html_e( 'تکمیل', 'notan-academy' ); ?></span>
								<?php elseif ( is_user_logged_in() ) : ?>
									<button type="button" class="notan-fe-btn" data-notan-enroll-course="<?php echo esc_attr( (string) $crs['id'] ); ?>"><?php esc_html_e( 'ثبت‌نام', 'notan-academy' ); ?></button>
								<?php else : ?>
									<a href="<?php echo esc_url( add_query_arg( 'redirect_to', rawurlencode( $detail_url ), $login_url ) ); ?>" class="notan-fe-btn"><?php esc_html_e( 'ثبت‌نام', 'notan-academy' ); ?></a>
								<?php endif; ?>
							</div>
						</div>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
