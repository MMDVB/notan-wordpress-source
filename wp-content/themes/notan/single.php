<?php
/**
 * Notan Theme Single Post & Trainer Fallback Template (single.php)
 *
 * این فایل برای نمایش تکی نوشته‌های وبلاگ و صفحه معرفی اختصاصی مربیان (CPT trainer)
 * استفاده می‌شود. جزئیات دوره‌های آموزشی به صورت خودکار به single-course.php می‌روند.
 *
 * @package Notan
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>

<section class="py-12 bg-mist-50">
	<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
		<?php
		if ( have_posts() ) :
			while ( have_posts() ) :
				the_post();
				$is_trainer = ( 'trainer' === get_post_type() );
				?>
				<article id="post-<?php the_ID(); ?>" <?php post_class( 'max-w-4xl mx-auto bg-white rounded-xl border border-mist-200 overflow-hidden shadow-sm' ); ?>>
					<?php if ( has_post_thumbnail() ) : ?>
						<div class="aspect-[16/9] bg-mist-100 overflow-hidden">
							<?php the_post_thumbnail( 'notan-hero', array( 'class' => 'w-full h-full object-cover' ) ); ?>
						</div>
					<?php endif; ?>

					<div class="p-6 sm:p-8">
						<?php if ( $is_trainer ) : ?>
							<?php
							$role       = get_post_meta( get_the_ID(), '_notan_trainer_role', true );
							$discipline = get_post_meta( get_the_ID(), '_notan_trainer_discipline', true );
							$experience = get_post_meta( get_the_ID(), '_notan_trainer_experience', true );
							$credential = get_post_meta( get_the_ID(), '_notan_trainer_credential', true );
							?>
							<?php if ( $discipline || $role ) : ?>
								<div class="text-xs font-bold text-brand-700 mb-2">
									<?php echo esc_html( trim( $role . ( $discipline ? ' — ' . $discipline : '' ) ) ); ?>
								</div>
							<?php endif; ?>
						<?php else : ?>
							<div class="text-xs text-ink-600 mb-2 tabular-nums">
								<?php echo esc_html( get_the_date() ); ?>
							</div>
						<?php endif; ?>

						<h1 class="text-2xl sm:text-3xl font-extrabold text-ink-900 mb-4">
							<?php the_title(); ?>
						</h1>

						<?php if ( $is_trainer && ( $experience || $credential ) ) : ?>
							<div class="flex flex-wrap gap-3 mb-6 pb-5 border-b border-mist-200 text-xs text-ink-700">
								<?php if ( $experience ) : ?>
									<span class="px-3 py-1.5 rounded-md bg-mist-100 font-semibold">
										<?php echo esc_html( $experience ); ?>
									</span>
								<?php endif; ?>
								<?php if ( $credential ) : ?>
									<span class="px-3 py-1.5 rounded-md bg-brand-50 text-brand-700 border border-brand-100 font-semibold">
										<?php echo esc_html( $credential ); ?>
									</span>
								<?php endif; ?>
							</div>
						<?php endif; ?>

						<div class="notan-prose">
							<?php the_content(); ?>
						</div>
					</div>
				</article>
				<?php
			endwhile;
		endif;
		?>
	</div>
</section>

<?php
get_footer();
