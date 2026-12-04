<?php
/**
 * Notan Theme Standard Page Template (page.php)
 *
 * این فایل قالب پیش‌فرض تمام برگه‌های استاندارد وردپرس و برگه‌های شورتکد ووکامرس
 * (مانند برگه سبد خرید، تسویه‌حساب، حساب کاربری، درباره ما و تماس با ما) است.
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
				?>
				<article id="post-<?php the_ID(); ?>" <?php post_class( 'bg-white rounded-xl border border-mist-200 p-6 sm:p-8 shadow-sm' ); ?>>
					<header class="pb-5 mb-6 border-b border-mist-200">
						<h1 class="text-2xl sm:text-3xl font-extrabold text-ink-900">
							<?php the_title(); ?>
						</h1>
					</header>

					<div class="notan-prose">
						<?php
						the_content();

						wp_link_pages(
							array(
								'before' => '<div class="mt-6 pt-4 border-t border-mist-200 text-xs font-semibold text-ink-600">' . esc_html__( 'صفحه‌ها:', 'notan' ),
								'after'  => '</div>',
							)
						);
						?>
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
