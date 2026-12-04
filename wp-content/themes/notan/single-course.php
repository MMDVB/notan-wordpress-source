<?php
/**
 * Notan Theme Single Course Template (single-course.php — Native Notan Academy v3.0.0)
 *
 * @package Notan
 * @since 3.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$archive_url = function_exists( 'notan_get_courses_archive_url' ) ? notan_get_courses_archive_url() : home_url( '/courses/' );
?>

<div class="bg-mist-50 py-10">
	<section class="notan-single-course max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
		<nav class="notan-breadcrumb mb-6" aria-label="<?php esc_attr_e( 'مسیر صفحه', 'notan' ); ?>">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'خانه', 'notan' ); ?></a>
			<span aria-hidden="true">/</span>
			<a href="<?php echo esc_url( $archive_url ); ?>"><?php esc_html_e( 'دوره‌ها و کلاس‌ها', 'notan' ); ?></a>
			<?php if ( ! empty( $_GET['notan_course'] ) ) : ?>
				<span aria-hidden="true">/</span>
				<span class="font-bold text-ink-900"><?php esc_html_e( 'جزئیات دوره', 'notan' ); ?></span>
			<?php endif; ?>
		</nav>

		<?php if ( function_exists( 'notan_academy_is_active' ) && notan_academy_is_active() ) : ?>
			<?php
			$course_ref = isset( $_GET['notan_course'] ) ? sanitize_text_field( wp_unslash( $_GET['notan_course'] ) ) : '';
			if ( '' !== $course_ref ) {
				echo do_shortcode( '[notan_course_detail course="' . esc_attr( $course_ref ) . '"]' );
			} elseif ( have_posts() ) {
				while ( have_posts() ) {
					the_post();
					$slug   = get_post_field( 'post_name', get_the_ID() );
					$native = function_exists( 'notan_academy_get_course' ) ? notan_academy_get_course( $slug ) : null;
					if ( $native ) {
						echo do_shortcode( '[notan_course_detail course="' . esc_attr( (string) $native['id'] ) . '"]' );
					} else {
						?>
						<article class="bg-white border border-mist-200 rounded-xl p-6 sm:p-8 mb-8">
							<h1 class="text-2xl sm:text-3xl font-extrabold text-ink-900 mb-4"><?php the_title(); ?></h1>
							<div class="notan-prose text-sm sm:text-base text-ink-700 leading-relaxed"><?php the_content(); ?></div>
						</article>
						<?php echo do_shortcode( '[notan_courses limit="6"]' ); ?>
						<?php
					}
				}
			} else {
				echo do_shortcode( '[notan_courses limit="6"]' );
			}
			?>
		<?php else : ?>
			<?php if ( have_posts() ) : while ( have_posts() ) : the_post(); ?>
				<article class="bg-white border border-mist-200 rounded-xl p-6 sm:p-8 mb-8">
					<h1 class="text-2xl sm:text-3xl font-extrabold text-ink-900 mb-4"><?php the_title(); ?></h1>
					<div class="notan-prose text-sm sm:text-base text-ink-700 leading-relaxed"><?php the_content(); ?></div>
				</article>
			<?php endwhile; else : ?>
				<div class="bg-white border border-mist-200 rounded-xl p-10 text-center text-sm text-ink-700">
					<?php esc_html_e( 'برای مشاهده جزئیات دوره‌های آموزشی، افزونه Notan Academy را فعال نمایید.', 'notan' ); ?>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</section>
</div>

<?php
get_footer();
