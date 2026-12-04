<?php
/**
 * Notan Theme Main Index Fallback Template (index.php)
 *
 * این فایل قالب پایه و جایگزین وردپرس است و هنگام نبودن قالب اختصاصی برای
 * فهرست مطالب وبلاگ یا نتایج جستجو اجرا می‌شود.
 *
 * @package Notan
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>

<section class="bg-ink-900 text-mist-50 py-10 border-b border-ink-800">
	<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
		<h1 class="text-2xl sm:text-3xl font-extrabold text-mist-50">
			<?php
			if ( is_search() ) {
				/* translators: %s: search query */
				printf( esc_html__( 'نتایج جستجو برای: %s', 'notan' ), esc_html( get_search_query() ) );
			} elseif ( is_home() && ! is_front_page() ) {
				single_post_title();
			} else {
				esc_html_e( 'مجله و اطلاعیه‌های نوتان', 'notan' );
			}
			?>
		</h1>
	</div>
</section>

<section class="py-12 bg-mist-50">
	<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
		<?php if ( have_posts() ) : ?>
			<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
				<?php
				while ( have_posts() ) :
					the_post();
					?>
					<article id="post-<?php the_ID(); ?>" <?php post_class( 'bg-white rounded-xl border border-mist-200 overflow-hidden flex flex-col shadow-sm' ); ?>>
						<?php if ( has_post_thumbnail() ) : ?>
							<a href="<?php the_permalink(); ?>" class="block aspect-[16/9] bg-mist-100 overflow-hidden">
								<?php the_post_thumbnail( 'notan-card', array( 'class' => 'w-full h-full object-cover' ) ); ?>
							</a>
						<?php endif; ?>

						<div class="p-5 flex-1 flex flex-col">
							<div class="text-xs text-ink-600 mb-2 tabular-nums">
								<?php echo esc_html( get_the_date() ); ?>
							</div>
							<h2 class="text-lg font-bold text-ink-900 mb-2 leading-snug">
								<a href="<?php the_permalink(); ?>" class="hover:text-brand-600 transition-colors">
									<?php the_title(); ?>
								</a>
							</h2>
							<p class="text-sm text-ink-600 leading-relaxed mb-5 line-clamp-2">
								<?php echo esc_html( wp_trim_words( get_the_excerpt(), 24 ) ); ?>
							</p>
							<div class="mt-auto pt-4 border-t border-mist-200">
								<a href="<?php the_permalink(); ?>" class="text-sm font-semibold text-brand-600 hover:text-brand-700">
									<?php esc_html_e( 'ادامه مطلب', 'notan' ); ?> &larr;
								</a>
							</div>
						</div>
					</article>
				<?php endwhile; ?>
			</div>

			<?php the_posts_pagination( array( 'mid_size' => 2 ) ); ?>
		<?php else : ?>
			<div class="bg-white rounded-xl border border-mist-200 p-12 text-center">
				<p class="text-base font-bold text-ink-800 mb-2"><?php esc_html_e( 'مطلبی یافت نشد.', 'notan' ); ?></p>
				<p class="text-sm text-ink-600 mb-6"><?php esc_html_e( 'در حال حاضر نوشته‌ای در این بخش منتشر نشده است.', 'notan' ); ?></p>
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="notan-btn-primary">
					<?php esc_html_e( 'بازگشت به صفحه اصلی', 'notan' ); ?>
				</a>
			</div>
		<?php endif; ?>
	</div>
</section>

<?php
get_footer();
