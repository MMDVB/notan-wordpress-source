<?php
/**
 * Shared Magazine / Blog Archive Template Part (template-parts/magazine-archive.php)
 *
 * بازطراحی مجله سلامت و ورزش نوتان مطابق رفرنس ۱ و ۳:
 * - بنر هیرو سبز تیره + جستجوی مقالات
 * - ردیف ۵ دسته‌بندی ورزشی مجله
 * - کارت مقاله شاخص (Split Featured Card) در صفحه اول
 * - گرید ۳ ستونه جدیدترین مقالات با تاریخ شمسی و زمان مطالعه
 *
 * @package Notan
 * @since 3.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$blog_url    = function_exists( 'notan_get_blog_archive_url' ) ? notan_get_blog_archive_url() : home_url( '/blog/' );
$search_q    = get_search_query();
$cur_cat_id  = is_category() ? absint( get_queried_object_id() ) : 0;
$categories  = get_categories(
	array(
		'hide_empty' => false,
		'number'     => 5,
		'orderby'    => 'count',
		'order'      => 'DESC',
	)
);
$categories  = is_array( $categories ) ? $categories : array();

$hero_heading = __( 'مجله سلامت و ورزش نوتان', 'notan' );
if ( is_search() ) {
	$hero_heading = sprintf( __( 'نتایج جستجو برای: %s', 'notan' ), $search_q );
} elseif ( is_category() || is_tag() ) {
	$hero_heading = single_term_title( '', false );
}
?>

<section class="py-8 bg-mist-50">
	<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
		<!-- بنر Hero مجله -->
		<div class="notan-hero-banner rounded-3xl p-6 sm:p-10">
			<div class="hero-grid absolute inset-0 pointer-events-none"></div>
			<div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
				<div class="max-w-xl">
					<span class="inline-block px-3 py-1 rounded-full text-xs font-bold mb-3" style="background:rgba(25,201,154,0.16);color:#5EDAB4;">
						<?php esc_html_e( 'مقالات علمی و آموزشی', 'notan' ); ?>
					</span>
					<h1 class="text-2xl sm:text-4xl font-extrabold text-white mb-2">
						<?php echo esc_html( (string) $hero_heading ); ?>
					</h1>
					<p class="text-xs sm:text-sm text-mist-200 leading-relaxed">
						<?php esc_html_e( 'مقالات تخصصی تمرین، تغذیه ورزشی، ریکاوری و سبک زندگی سالم زیر نظر مربیان نوتان.', 'notan' ); ?>
					</p>
				</div>
				<form method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>" class="w-full max-w-md flex items-center gap-2 bg-white p-1.5 rounded-xl">
					<input type="hidden" name="post_type" value="post" />
					<input
						type="search"
						name="s"
						value="<?php echo esc_attr( $search_q ); ?>"
						placeholder="<?php esc_attr_e( 'جستجو در مقالات...', 'notan' ); ?>"
						class="flex-1 min-w-0 px-3 py-2 text-sm text-ink-900 bg-transparent"
						style="border:none;outline:none;"
					/>
					<button type="submit" class="notan-btn-primary" style="height:38px;padding:0 16px;font-size:13px;">
						<?php esc_html_e( 'جستجو', 'notan' ); ?>
					</button>
				</form>
			</div>
		</div>

		<!-- دسته‌بندی‌های مجله -->
		<?php if ( ! empty( $categories ) ) : ?>
			<div class="notan-cat-strip">
				<?php foreach ( $categories as $cat ) : ?>
					<?php $is_act = ( $cur_cat_id === (int) $cat->term_id ); ?>
					<a href="<?php echo esc_url( get_category_link( $cat->term_id ) ); ?>" class="notan-cat-tile <?php echo $is_act ? 'is-active' : ''; ?>">
						<span class="notan-cat-tile-thumb" style="width:42px;height:42px;border-radius:9999px;">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>
						</span>
						<span class="truncate w-full"><?php echo esc_html( $cat->name ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<?php if ( have_posts() ) : ?>
			<?php
			$post_index = 0;
			$is_first_page = ! is_paged() && ! is_search();
			if ( $is_first_page ) :
				the_post();
				++$post_index;
				$cats     = get_the_category();
				$cat_name = ! empty( $cats ) ? $cats[0]->name : __( 'تغذیه و تمرین', 'notan' );
				$jdate    = function_exists( 'notan_format_jalali_date' ) ? notan_format_jalali_date( get_the_date( 'Y-m-d' ) ) : get_the_date();
				$rtime    = function_exists( 'notan_estimate_reading_time' ) ? notan_estimate_reading_time( get_the_ID() ) : '۵ دقیقه';
				?>
				<!-- مقاله ویژه بالای مجله -->
				<article id="post-<?php the_ID(); ?>" <?php post_class( 'bg-white border border-mist-200 rounded-3xl overflow-hidden shadow-card grid grid-cols-1 lg:grid-cols-12 items-stretch' ); ?>>
					<a href="<?php the_permalink(); ?>" class="lg:col-span-6 block aspect-[16/9] lg:h-full bg-ink-900 overflow-hidden">
						<?php if ( has_post_thumbnail() ) : ?>
							<?php the_post_thumbnail( 'notan-hero', array( 'class' => 'w-full h-full object-cover' ) ); ?>
						<?php else : ?>
							<div class="w-full h-full flex items-center justify-center text-brand-400 font-display font-extrabold text-2xl">NOTAN MAGAZINE</div>
						<?php endif; ?>
					</a>
					<div class="lg:col-span-6 p-6 sm:p-8 flex flex-col justify-between gap-4">
						<div>
							<span class="notan-soft-pill mb-3"><?php echo esc_html( $cat_name ); ?></span>
							<h2 class="text-xl sm:text-2xl font-extrabold text-ink-900 leading-snug mb-3">
								<a href="<?php the_permalink(); ?>" class="hover:text-brand-600 transition-colors"><?php the_title(); ?></a>
							</h2>
							<p class="text-sm text-ink-600 leading-relaxed">
								<?php echo esc_html( wp_trim_words( get_the_excerpt(), 36 ) ); ?>
							</p>
						</div>
						<div class="pt-4 border-t border-mist-200 flex flex-wrap items-center justify-between gap-3 text-xs text-ink-500 tabular-nums">
							<div class="flex items-center gap-3">
								<span><?php echo esc_html( get_the_author() ); ?></span>
								<span>·</span>
								<span><?php echo esc_html( $jdate ); ?></span>
								<span>·</span>
								<span><?php echo esc_html( $rtime . ' ' . __( 'مطالعه', 'notan' ) ); ?></span>
							</div>
							<a href="<?php the_permalink(); ?>" class="font-bold text-brand-600 hover:text-brand-700">
								<?php esc_html_e( 'مطالعه مقاله', 'notan' ); ?> &larr;
							</a>
						</div>
					</div>
				</article>
			<?php endif; ?>

			<?php if ( have_posts() ) : ?>
				<div>
					<div class="notan-section-head">
						<h2 class="text-xl font-extrabold text-ink-900"><?php esc_html_e( 'جدیدترین مقالات', 'notan' ); ?></h2>
						<a href="<?php echo esc_url( $blog_url ); ?>" class="notan-section-link">
							<span><?php esc_html_e( 'مشاهده همه', 'notan' ); ?></span>
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
						</a>
					</div>
					<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
						<?php
						while ( have_posts() ) :
							the_post();
							$cats     = get_the_category();
							$cat_name = ! empty( $cats ) ? $cats[0]->name : __( 'ورزش و سلامت', 'notan' );
							$jdate    = function_exists( 'notan_format_jalali_date' ) ? notan_format_jalali_date( get_the_date( 'Y-m-d' ) ) : get_the_date();
							$rtime    = function_exists( 'notan_estimate_reading_time' ) ? notan_estimate_reading_time( get_the_ID() ) : '۴ دقیقه';
							?>
							<article id="post-<?php the_ID(); ?>" <?php post_class( 'notan-course-grid-card' ); ?>>
								<a href="<?php the_permalink(); ?>" class="notan-course-media block">
									<?php if ( has_post_thumbnail() ) : ?>
										<?php the_post_thumbnail( 'notan-card' ); ?>
									<?php else : ?>
										<div class="w-full h-full flex items-center justify-center text-brand-400 font-display font-extrabold">NOTAN</div>
									<?php endif; ?>
									<span class="notan-emerald-pill"><?php echo esc_html( $cat_name ); ?></span>
								</a>
								<div class="p-5 flex-1 flex flex-col justify-between gap-3">
									<div>
										<h3 class="text-base font-extrabold text-ink-900 mb-2 leading-snug">
											<a href="<?php the_permalink(); ?>" class="hover:text-brand-600 transition-colors"><?php the_title(); ?></a>
										</h3>
										<p class="text-xs text-ink-600 leading-relaxed line-clamp-2">
											<?php echo esc_html( wp_trim_words( get_the_excerpt(), 22 ) ); ?>
										</p>
									</div>
									<div class="pt-3 border-t border-mist-200 flex items-center justify-between text-xs text-ink-500 tabular-nums">
										<span><?php echo esc_html( $jdate ); ?></span>
										<span><?php echo esc_html( $rtime . ' ' . __( 'مطالعه', 'notan' ) ); ?></span>
									</div>
								</div>
							</article>
						<?php endwhile; ?>
					</div>
				</div>
			<?php endif; ?>

			<?php the_posts_pagination( array( 'mid_size' => 2 ) ); ?>
		<?php else : ?>
			<div class="bg-white rounded-2xl border border-mist-200 p-12 text-center">
				<p class="text-base font-extrabold text-ink-900 mb-2"><?php esc_html_e( 'مطلبی یافت نشد.', 'notan' ); ?></p>
				<p class="text-sm text-ink-500 mb-6"><?php esc_html_e( 'در حال حاضر نوشته‌ای در این بخش منتشر نشده است.', 'notan' ); ?></p>
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="notan-btn-primary">
					<?php esc_html_e( 'بازگشت به صفحه اصلی', 'notan' ); ?>
				</a>
			</div>
		<?php endif; ?>
	</div>
</section>
