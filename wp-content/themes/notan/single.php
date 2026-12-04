<?php
/**
 * Notan Theme Single Post & Trainer Fallback Template (single.php)
 *
 * نمایش تکی مقالات مجله سلامت و ورزش نوتان (با دسته‌بندی، زمان مطالعه، تاریخ شمسی و مقالات مرتبط).
 *
 * @package Notan
 * @since 3.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$blog_url = function_exists( 'notan_get_blog_archive_url' ) ? notan_get_blog_archive_url() : home_url( '/blog/' );
?>

<section class="py-10 bg-mist-50">
	<div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
		<?php
		if ( have_posts() ) :
			while ( have_posts() ) :
				the_post();
				$is_trainer = ( 'trainer' === get_post_type() );
				$cats       = ! $is_trainer ? get_the_category() : array();
				$cat_name   = ! empty( $cats ) ? $cats[0]->name : __( 'مجله نوتان', 'notan' );
				$jdate      = function_exists( 'notan_format_jalali_date' ) ? notan_format_jalali_date( get_the_date( 'Y-m-d' ) ) : get_the_date();
				$rtime      = function_exists( 'notan_estimate_reading_time' ) ? notan_estimate_reading_time( get_the_ID() ) : '۴ دقیقه';
				?>
				<div class="flex items-center gap-2 text-xs text-ink-500">
					<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="hover:text-brand-600"><?php esc_html_e( 'خانه', 'notan' ); ?></a>
					<span>/</span>
					<a href="<?php echo esc_url( $blog_url ); ?>" class="hover:text-brand-600"><?php esc_html_e( 'مجله نوتان', 'notan' ); ?></a>
					<span>/</span>
					<span class="text-ink-900 font-semibold truncate"><?php the_title(); ?></span>
				</div>

				<article id="post-<?php the_ID(); ?>" <?php post_class( 'bg-white rounded-3xl border border-mist-200 overflow-hidden shadow-card' ); ?>>
					<?php if ( has_post_thumbnail() ) : ?>
						<div class="aspect-[16/9] bg-ink-900 overflow-hidden">
							<?php the_post_thumbnail( 'notan-hero', array( 'class' => 'w-full h-full object-cover' ) ); ?>
						</div>
					<?php endif; ?>

					<div class="p-6 sm:p-10">
						<?php if ( $is_trainer ) : ?>
							<?php
							$role       = get_post_meta( get_the_ID(), '_notan_trainer_role', true );
							$discipline = get_post_meta( get_the_ID(), '_notan_trainer_discipline', true );
							$experience = get_post_meta( get_the_ID(), '_notan_trainer_experience', true );
							$credential = get_post_meta( get_the_ID(), '_notan_trainer_credential', true );
							?>
							<?php if ( $discipline || $role ) : ?>
								<span class="notan-soft-pill mb-3"><?php echo esc_html( trim( $role . ( $discipline ? ' — ' . $discipline : '' ) ) ); ?></span>
							<?php endif; ?>
						<?php else : ?>
							<div class="flex flex-wrap items-center gap-3 mb-4 text-xs text-ink-500 tabular-nums">
								<span class="notan-soft-pill"><?php echo esc_html( $cat_name ); ?></span>
								<span><?php echo esc_html( get_the_author() ); ?></span>
								<span>·</span>
								<span><?php echo esc_html( $jdate ); ?></span>
								<span>·</span>
								<span><?php echo esc_html( $rtime . ' ' . __( 'مطالعه', 'notan' ) ); ?></span>
							</div>
						<?php endif; ?>

						<h1 class="text-2xl sm:text-3xl font-extrabold text-ink-900 mb-5 leading-snug">
							<?php the_title(); ?>
						</h1>

						<?php if ( $is_trainer && ( $experience || $credential ) ) : ?>
							<div class="flex flex-wrap gap-3 mb-6 pb-5 border-b border-mist-200 text-xs text-ink-700">
								<?php if ( $experience ) : ?>
									<span class="px-3 py-1.5 rounded-full bg-mist-100 font-semibold"><?php echo esc_html( $experience ); ?></span>
								<?php endif; ?>
								<?php if ( $credential ) : ?>
									<span class="notan-soft-pill"><?php echo esc_html( $credential ); ?></span>
								<?php endif; ?>
							</div>
						<?php endif; ?>

						<div class="notan-prose">
							<?php the_content(); ?>
						</div>
					</div>
				</article>

				<?php if ( ! $is_trainer ) : ?>
					<?php
					$rel_query = new WP_Query(
						array(
							'post_type'           => 'post',
							'posts_per_page'      => 3,
							'post__not_in'        => array( get_the_ID() ),
							'ignore_sticky_posts' => true,
						)
					);
					if ( $rel_query->have_posts() ) :
						?>
						<div>
							<h2 class="text-xl font-extrabold text-ink-900 mb-5"><?php esc_html_e( 'مقالات مرتبط', 'notan' ); ?></h2>
							<div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
								<?php
								while ( $rel_query->have_posts() ) :
									$rel_query->the_post();
									$rjdate = function_exists( 'notan_format_jalali_date' ) ? notan_format_jalali_date( get_the_date( 'Y-m-d' ) ) : get_the_date();
									?>
									<article class="notan-course-grid-card">
										<a href="<?php the_permalink(); ?>" class="notan-course-media block">
											<?php if ( has_post_thumbnail() ) : ?>
												<?php the_post_thumbnail( 'notan-card' ); ?>
											<?php else : ?>
												<div class="w-full h-full flex items-center justify-center text-brand-400 font-display font-bold">NOTAN</div>
											<?php endif; ?>
										</a>
										<div class="p-4">
											<h3 class="text-sm font-extrabold text-ink-900 line-clamp-2 mb-2">
												<a href="<?php the_permalink(); ?>" class="hover:text-brand-600 transition-colors"><?php the_title(); ?></a>
											</h3>
											<div class="text-[11px] text-ink-500 tabular-nums"><?php echo esc_html( $rjdate ); ?></div>
										</div>
									</article>
								<?php endwhile; ?>
								<?php wp_reset_postdata(); ?>
							</div>
						</div>
					<?php endif; ?>
				<?php endif; ?>
				<?php
			endwhile;
		endif;
		?>
	</div>
</section>

<?php
get_footer();
