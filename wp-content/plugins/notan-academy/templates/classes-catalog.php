<?php
/**
 * Notan Academy — Public Class Catalog, Single Class & Transaction-Safe Enrollment
 *
 * @var \NotanAcademy\Core\Container $container
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sc_atts    = isset( $shortcode_atts ) && is_array( $shortcode_atts ) ? $shortcode_atts : array();
$is_compact = ! empty( $sc_atts['compact'] ) && '0' !== (string) $sc_atts['compact'];
$limit      = ! empty( $sc_atts['limit'] ) ? max( 1, min( 50, absint( $sc_atts['limit'] ) ) ) : 50;
$class_svc  = $container->get( 'class_service' );
$single_id  = isset( $_GET['notan_class'] ) ? absint( $_GET['notan_class'] ) : 0;
$single     = $single_id > 0 ? $class_svc->get_class( $single_id ) : null;
$catalog    = $class_svc->get_public_catalog( array( 'per_page' => $limit ) );
$base_url   = function_exists( 'notan_academy_get_classes_url' ) ? notan_academy_get_classes_url() : remove_query_arg( 'notan_class' );
$login_url  = function_exists( 'notan_academy_get_login_url' ) ? notan_academy_get_login_url() : home_url( '/login/' );
?>
<div class="<?php echo $is_compact ? 'notan-fe-compact' : 'notan-fe-shell'; ?>" dir="rtl">
	<?php if ( $single ) : ?>
		<div class="notan-fe-card">
			<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
			<div class="notan-fe-head">
				<div>
					<span class="notan-fe-badge is-done" style="margin-bottom:8px;"><?php echo esc_html( $single['sport_name'] ); ?> · <?php echo esc_html( Notan_Academy_Jalali::delivery_label( (string) $single['delivery_type'] ) ); ?></span>
					<h2><?php echo esc_html( $single['title'] ); ?></h2>
					<div class="notan-fe-meta" style="margin-top:4px;">
						<?php echo esc_html( $single['schedule_text'] ); ?>
						<?php if ( ! empty( $single['location_text'] ) ) : ?> · <?php echo esc_html( $single['location_text'] ); ?><?php endif; ?>
					</div>
				</div>
				<a href="<?php echo esc_url( $base_url ); ?>" class="notan-fe-btn notan-fe-btn--ghost"><?php esc_html_e( 'همه کلاس‌ها', 'notan-academy' ); ?></a>
			</div>
			<p style="line-height:1.85;color:var(--nt-ink-700);"><?php echo nl2br( esc_html( $single['description'] ) ); ?></p>
			<div class="notan-fe-meta" style="margin:14px 0;line-height:1.9;background:var(--nt-mist-100);padding:12px 14px;border-radius:12px;border:1px solid var(--nt-mist-200);">
				<?php
				$cap = (int) $single['capacity'];
				$enr = (int) $single['enrolled_count'];
				echo esc_html(
					sprintf(
						__( 'شهریه: %1$s تومان · ظرفیت ثبت‌نام‌شده: %2$s', 'notan-academy' ),
						Notan_Academy_Jalali::to_persian_digits( number_format( (int) $single['price_toman'] ) ),
						Notan_Academy_Jalali::to_persian_digits( $cap > 0 ? "{$enr} از {$cap}" : (string) $enr )
					)
				);
				if ( ! empty( $single['training_days'] ) || ! empty( $single['start_time'] ) ) {
					echo '<br>' . esc_html( trim( (string) ( $single['training_days'] ?? '' ) . ' ' . ( $single['start_time'] ?? '' ) . ( ! empty( $single['end_time'] ) ? ' تا ' . $single['end_time'] : '' ) ) );
				}
				if ( ! empty( $single['registration_deadline'] ) ) {
					echo '<br>' . esc_html( sprintf( __( 'مهلت ثبت‌نام: %s', 'notan-academy' ), Notan_Academy_Jalali::format_date( (string) $single['registration_deadline'] ) ) );
				}
				?>
			</div>
			<?php if ( is_user_logged_in() ) : ?>
				<?php $elig = $class_svc->check_enrollment_eligibility( (int) $single['id'], get_current_user_id() ); ?>
				<?php if ( is_wp_error( $elig ) ) : ?>
					<div class="notan-fe-alert notan-fe-alert--error"><?php echo esc_html( $elig->get_error_message() ); ?></div>
				<?php else : ?>
					<button type="button" class="notan-fe-btn" data-notan-enroll-class="<?php echo esc_attr( (string) $single['id'] ); ?>">
						<?php echo ( $cap > 0 && $enr >= $cap ) ? esc_html__( 'عضویت در لیست انتظار', 'notan-academy' ) : esc_html__( 'ثبت‌نام در کلاس', 'notan-academy' ); ?>
					</button>
				<?php endif; ?>
			<?php else : ?>
				<a href="<?php echo esc_url( add_query_arg( 'redirect_to', rawurlencode( add_query_arg( 'notan_class', (int) $single['id'], $base_url ) ), $login_url ) ); ?>" class="notan-fe-btn"><?php esc_html_e( 'برای ثبت‌نام وارد شوید', 'notan-academy' ); ?></a>
			<?php endif; ?>
		</div>
	<?php else : ?>
		<?php if ( ! $is_compact ) : ?>
			<div class="notan-fe-hero">
				<div>
					<span class="notan-fe-hero-kicker"><?php esc_html_e( 'کلاس‌های حضوری و آنلاین', 'notan-academy' ); ?></span>
					<h2><?php esc_html_e( 'کلاس‌های ورزشی آکادمی نوتان', 'notan-academy' ); ?></h2>
					<div class="notan-fe-hero-sub"><?php esc_html_e( 'برنامه زمانی منظم، مربیان متخصص و ظرفیت مشخص برای هر گروه تمرینی', 'notan-academy' ); ?></div>
				</div>
			</div>
		<?php endif; ?>
		<div class="notan-fe-grid">
			<?php if ( empty( $catalog['items'] ) ) : ?>
				<div class="notan-empty-state"><?php esc_html_e( 'در حال حاضر کلاس فعالی ثبت نشده است.', 'notan-academy' ); ?></div>
			<?php else : ?>
				<?php foreach ( $catalog['items'] as $cls ) : ?>
					<div class="notan-fe-card" style="display:flex;flex-direction:column;justify-content:space-between;margin-bottom:0;">
						<div data-notan-feedback class="notan-fe-alert" style="display:none;"></div>
						<div>
							<span class="notan-fe-badge is-done" style="margin-bottom:10px;"><?php echo esc_html( $cls['sport_name'] ); ?> · <?php echo esc_html( Notan_Academy_Jalali::delivery_label( (string) $cls['delivery_type'] ) ); ?></span>
							<h3 style="margin:0 0 8px;font-size:16px;font-weight:800;color:var(--nt-ink-900);"><?php echo esc_html( $cls['title'] ); ?></h3>
							<div class="notan-fe-meta" style="margin-bottom:14px;line-height:1.7;">
								<?php if ( ! empty( $cls['location_text'] ) ) : ?><?php echo esc_html( $cls['location_text'] ); ?> · <?php endif; ?>
								<?php echo esc_html( $cls['schedule_text'] ); ?>
							</div>
						</div>
						<div style="padding-top:12px;border-top:1px solid var(--nt-mist-200);display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-top:auto;">
							<strong style="font-size:14px;color:var(--nt-ink-900);"><?php echo esc_html( Notan_Academy_Jalali::format_toman( (int) $cls['price_toman'] ) ); ?></strong>
							<div style="display:flex;gap:6px;flex-wrap:wrap;">
								<a href="<?php echo esc_url( add_query_arg( 'notan_class', (int) $cls['id'], $base_url ) ); ?>" class="notan-fe-btn notan-fe-btn--ghost"><?php esc_html_e( 'جزئیات', 'notan-academy' ); ?></a>
								<?php if ( is_user_logged_in() ) : ?>
									<button type="button" class="notan-fe-btn" data-notan-enroll-class="<?php echo esc_attr( (string) $cls['id'] ); ?>"><?php esc_html_e( 'ثبت‌نام', 'notan-academy' ); ?></button>
								<?php endif; ?>
							</div>
						</div>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</div>
