<?php
/**
 * Notan Theme WooCommerce Wrapper Template (woocommerce.php)
 *
 * لایه نمایشی یکپارچه فروشگاه تجهیزات ورزشی ووکامرس (Mockups 19–21):
 * - حفظ جداسازی کامل کالاهای تجهیزات از ثبت‌نام دوره‌های آکادمی نوتان
 * - نوار جستجو و دسته‌بندی سریع در صفحه فروشگاه و آرشیو محصولات
 *
 * @package Notan
 * @since 3.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$shop_url    = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' );
$cart_url    = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/cart/' );
$courses_url = function_exists( 'notan_get_courses_archive_url' ) ? notan_get_courses_archive_url() : home_url( '/courses/' );
$is_single_p = function_exists( 'is_product' ) && is_product();
$search_val  = isset( $_GET['s'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['s'] ) ) : '';
?>

<section class="bg-ink-900 text-mist-50 py-10 border-b border-ink-800">
	<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col sm:flex-row sm:items-end justify-between gap-4">
		<div>
			<span class="inline-block px-3 py-1.5 rounded-md bg-ink-800 text-brand-300 text-xs font-bold border border-ink-700 mb-3">
				<?php esc_html_e( 'فروشگاه مستقل تجهیزات ورزشی نوتان (WooCommerce)', 'notan' ); ?>
			</span>
			<h1 class="text-2xl sm:text-3xl font-extrabold text-mist-50">
				<?php
				if ( function_exists( 'woocommerce_page_title' ) ) {
					woocommerce_page_title();
				} else {
					esc_html_e( 'تجهیزات استاندارد بدنسازی و دو و میدانی', 'notan' );
				}
				?>
			</h1>
		</div>
		<a href="<?php echo esc_url( $cart_url ); ?>" class="h-10 px-4 rounded-lg bg-brand-600 hover:bg-brand-700 text-white text-xs sm:text-sm font-semibold inline-flex items-center whitespace-nowrap shrink-0">
			<?php esc_html_e( 'مشاهده سبد خرید', 'notan' ); ?>
		</a>
	</div>
</section>

<section class="py-10 bg-mist-50">
	<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
		<div class="bg-brand-50 border border-brand-200 rounded-xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs sm:text-sm text-ink-800">
			<span><?php esc_html_e( 'این بخش ویژه خرید تجهیزات و پوشاک ورزشی است. برای ثبت‌نام دوره‌های آموزشی، اشتراک یا برنامه تمرینی اختصاصی به صفحه آکادمی مراجعه کنید.', 'notan' ); ?></span>
			<a href="<?php echo esc_url( $courses_url ); ?>" class="text-brand-700 hover:text-brand-900 font-bold whitespace-nowrap shrink-0">
				<?php esc_html_e( 'مشاهده دوره‌ها و پلن‌های آکادمی', 'notan' ); ?> &larr;
			</a>
		</div>

		<?php if ( ! $is_single_p ) : ?>
			<div class="bg-white rounded-xl border border-mist-200 p-4 flex flex-col gap-3">
				<form method="get" action="<?php echo esc_url( $shop_url ); ?>" class="flex items-center gap-2 w-full">
					<input type="hidden" name="post_type" value="product" />
					<input type="search" name="s" value="<?php echo esc_attr( $search_val ); ?>" placeholder="<?php esc_attr_e( 'جستجوی تجهیزات، کفش یا پوشاک ورزشی...', 'notan' ); ?>" class="notan-input flex-1" />
					<button type="submit" class="notan-btn-primary shrink-0"><?php esc_html_e( 'جستجو', 'notan' ); ?></button>
				</form>
				<?php
				$default_cat = absint( get_option( 'default_product_cat', 0 ) );
				$prod_cats   = get_terms(
					array(
						'taxonomy'   => 'product_cat',
						'hide_empty' => true,
						'number'     => 12,
						'exclude'    => $default_cat > 0 ? array( $default_cat ) : array(),
					)
				);
				if ( ! is_wp_error( $prod_cats ) && ! empty( $prod_cats ) ) :
					?>
					<div class="flex flex-wrap items-center gap-2">
						<a href="<?php echo esc_url( $shop_url ); ?>" class="h-9 px-3 rounded-lg border border-mist-200 bg-mist-50 hover:bg-mist-100 text-ink-800 text-xs font-semibold inline-flex items-center">
							<?php esc_html_e( 'همه محصولات', 'notan' ); ?>
						</a>
						<?php foreach ( $prod_cats as $pcat ) : ?>
							<a href="<?php echo esc_url( get_term_link( $pcat ) ); ?>" class="h-9 px-3 rounded-lg border border-mist-200 bg-white hover:bg-brand-50 text-ink-800 text-xs font-semibold inline-flex items-center">
								<?php echo esc_html( $pcat->name ); ?>
							</a>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<div class="bg-white rounded-xl border border-mist-200 p-5 sm:p-8 shadow-sm">
			<?php
			if ( function_exists( 'woocommerce_content' ) ) {
				add_filter( 'woocommerce_show_page_title', '__return_false' );
				woocommerce_content();
			}
			?>
		</div>
	</div>
</section>

<?php
get_footer();
