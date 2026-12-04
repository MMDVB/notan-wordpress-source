<?php
/**
 * Notan Theme WooCommerce Wrapper Template (woocommerce.php)
 *
 * بازطراحی فروشگاه نوتان و صفحه جزئیات محصول مطابق رفرنس ۱ و ۳:
 * - هدر هیرو فروشگاه سبز تیره همراه با فرم جستجو
 * - ردیف ۵ کارتی دسته‌بندی محصولات
 * - سایدبار فیلتر سمت راست (دسته‌بندی + فیلتر قیمت بومی ووکامرس)
 * - نوار شمارنده محصول + مرتب‌سازی ووکامرس + شبکه محصولات
 * - نمایش تکی محصول با مسیر راهنما، گالری عمودی و مشخصات
 *
 * @package Notan
 * @since 3.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$shop_url     = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' );
$cart_url     = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/cart/' );
$is_single_p  = function_exists( 'is_product' ) && is_product();
$search_val   = isset( $_GET['s'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['s'] ) ) : '';
$min_price    = isset( $_GET['min_price'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['min_price'] ) ) : '';
$max_price    = isset( $_GET['max_price'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['max_price'] ) ) : '';
$current_cat  = is_tax( 'product_cat' ) ? get_queried_object() : null;
$current_slug = ( $current_cat && isset( $current_cat->slug ) ) ? $current_cat->slug : '';

$default_cat = absint( get_option( 'default_product_cat', 0 ) );
$prod_cats   = get_terms(
	array(
		'taxonomy'   => 'product_cat',
		'hide_empty' => false,
		'number'     => 10,
		'exclude'    => $default_cat > 0 ? array( $default_cat ) : array(),
	)
);
$prod_cats = ( ! is_wp_error( $prod_cats ) && is_array( $prod_cats ) ) ? $prod_cats : array();
?>

<?php if ( ! $is_single_p ) : ?>
	<section class="py-8 bg-mist-50">
		<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
			<!-- بنر Hero فروشگاه -->
			<div class="notan-hero-banner rounded-3xl p-6 sm:p-10">
				<div class="hero-grid absolute inset-0 pointer-events-none"></div>
				<div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
					<div class="max-w-xl">
						<span class="inline-block px-3 py-1 rounded-full text-xs font-bold mb-3" style="background:rgba(25,201,154,0.16);color:#5EDAB4;">
							<?php esc_html_e( 'فروشگاه تجهیزات و مکمل‌های ورزشی', 'notan' ); ?>
						</span>
						<h1 class="text-2xl sm:text-4xl font-extrabold text-white mb-2">
							<?php
							if ( function_exists( 'woocommerce_page_title' ) && is_tax( 'product_cat' ) ) {
								woocommerce_page_title();
							} else {
								esc_html_e( 'فروشگاه نوتان', 'notan' );
							}
							?>
						</h1>
						<p class="text-xs sm:text-sm text-mist-200 leading-relaxed">
							<?php esc_html_e( 'مکمل‌ها، پوشاک و تجهیزات ورزشی منتخب آکادمی با تضمین اصالت و ارسال سریع.', 'notan' ); ?>
						</p>
					</div>
					<form method="get" action="<?php echo esc_url( $shop_url ); ?>" class="w-full max-w-md flex items-center gap-2 bg-white p-1.5 rounded-xl">
						<input type="hidden" name="post_type" value="product" />
						<input
							type="search"
							name="s"
							value="<?php echo esc_attr( $search_val ); ?>"
							placeholder="<?php esc_attr_e( 'جستجوی محصول، مکمل یا تجهیزات...', 'notan' ); ?>"
							class="flex-1 min-w-0 px-3 py-2 text-sm text-ink-900 bg-transparent"
							style="border:none;outline:none;"
						/>
						<button type="submit" class="notan-btn-primary" style="height:38px;padding:0 16px;font-size:13px;">
							<?php esc_html_e( 'جستجو', 'notan' ); ?>
						</button>
					</form>
				</div>
			</div>

			<!-- ردیف کارت‌های دسته‌بندی فروشگاه -->
			<?php if ( ! empty( $prod_cats ) ) : ?>
				<div class="notan-cat-strip">
					<?php foreach ( array_slice( $prod_cats, 0, 5 ) as $pcat ) : ?>
						<?php
						$thumb_id  = absint( get_term_meta( $pcat->term_id, 'thumbnail_id', true ) );
						$thumb_url = $thumb_id > 0 ? wp_get_attachment_image_url( $thumb_id, 'thumbnail' ) : '';
						$is_act    = ( $current_slug === $pcat->slug );
						?>
						<a href="<?php echo esc_url( get_term_link( $pcat ) ); ?>" class="notan-cat-tile <?php echo $is_act ? 'is-active' : ''; ?>">
							<span class="notan-cat-tile-thumb">
								<?php if ( $thumb_url ) : ?>
									<img src="<?php echo esc_url( $thumb_url ); ?>" alt="<?php echo esc_attr( $pcat->name ); ?>" />
								<?php else : ?>
									<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6.5 6.5h11M3 10v4M21 10v4M7 8v8M17 8v8M7 12h10"></path></svg>
								<?php endif; ?>
							</span>
							<span class="truncate w-full"><?php echo esc_html( $pcat->name ); ?></span>
						</a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<!-- سایدبار فیلتر راست + لیست محصولات چپ -->
			<div class="notan-shop-layout">
				<aside class="notan-shop-sidebar space-y-6" aria-label="<?php esc_attr_e( 'فیلتر محصولات', 'notan' ); ?>">
					<div class="flex items-center justify-between pb-3 border-b border-mist-200">
						<h2 class="text-base font-extrabold text-ink-900"><?php esc_html_e( 'فیلتر محصولات', 'notan' ); ?></h2>
						<?php if ( '' !== $current_slug || '' !== $search_val || '' !== $min_price || '' !== $max_price ) : ?>
							<a href="<?php echo esc_url( $shop_url ); ?>" class="text-xs font-bold text-brand-600 hover:text-brand-700"><?php esc_html_e( 'حذف فیلترها', 'notan' ); ?></a>
						<?php endif; ?>
					</div>

					<?php if ( ! empty( $prod_cats ) ) : ?>
						<div>
							<h3 class="text-xs font-bold text-ink-500 mb-3"><?php esc_html_e( 'دسته‌بندی', 'notan' ); ?></h3>
							<ul class="space-y-2 text-xs" style="list-style:none;margin:0;padding:0;">
								<li>
									<a href="<?php echo esc_url( $shop_url ); ?>" class="flex items-center justify-between py-1 <?php echo '' === $current_slug ? 'font-bold text-brand-600' : 'text-ink-700 hover:text-brand-600'; ?>">
										<span><?php esc_html_e( 'همه محصولات', 'notan' ); ?></span>
									</a>
								</li>
								<?php foreach ( $prod_cats as $pcat ) : ?>
									<li>
										<a href="<?php echo esc_url( get_term_link( $pcat ) ); ?>" class="flex items-center justify-between py-1 <?php echo $current_slug === $pcat->slug ? 'font-bold text-brand-600' : 'text-ink-700 hover:text-brand-600'; ?>">
											<span><?php echo esc_html( $pcat->name ); ?></span>
											<span class="tabular-nums text-ink-500">(<?php echo esc_html( function_exists( 'notan_persian_digits' ) ? notan_persian_digits( $pcat->count ) : $pcat->count ); ?>)</span>
										</a>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endif; ?>

					<div class="pt-4 border-t border-mist-200">
						<h3 class="text-xs font-bold text-ink-500 mb-3"><?php esc_html_e( 'محدوده قیمت (تومان)', 'notan' ); ?></h3>
						<form method="get" action="<?php echo esc_url( $current_cat ? get_term_link( $current_cat ) : $shop_url ); ?>" class="space-y-2.5">
							<?php if ( '' !== $search_val ) : ?>
								<input type="hidden" name="s" value="<?php echo esc_attr( $search_val ); ?>" />
								<input type="hidden" name="post_type" value="product" />
							<?php endif; ?>
							<div class="grid grid-cols-2 gap-2">
								<input type="number" name="min_price" value="<?php echo esc_attr( $min_price ); ?>" placeholder="<?php esc_attr_e( 'از قیمت', 'notan' ); ?>" class="notan-input" style="height:36px;font-size:12px;" />
								<input type="number" name="max_price" value="<?php echo esc_attr( $max_price ); ?>" placeholder="<?php esc_attr_e( 'تا قیمت', 'notan' ); ?>" class="notan-input" style="height:36px;font-size:12px;" />
							</div>
							<button type="submit" class="notan-btn-primary w-full" style="height:36px;font-size:12px;">
								<?php esc_html_e( 'اعمال محدوده قیمت', 'notan' ); ?>
							</button>
						</form>
					</div>

					<?php
					$brand_terms = taxonomy_exists( 'pa_brand' ) ? get_terms( array( 'taxonomy' => 'pa_brand', 'hide_empty' => true, 'number' => 8 ) ) : array();
					if ( ! is_wp_error( $brand_terms ) && ! empty( $brand_terms ) ) :
						?>
						<div class="pt-4 border-t border-mist-200">
							<h3 class="text-xs font-bold text-ink-500 mb-3"><?php esc_html_e( 'برند', 'notan' ); ?></h3>
							<ul class="space-y-2 text-xs" style="list-style:none;margin:0;padding:0;">
								<?php foreach ( $brand_terms as $bt ) : ?>
									<li>
										<a href="<?php echo esc_url( get_term_link( $bt ) ); ?>" class="flex items-center justify-between py-1 text-ink-700 hover:text-brand-600">
											<span><?php echo esc_html( $bt->name ); ?></span>
											<span class="tabular-nums text-ink-500">(<?php echo esc_html( function_exists( 'notan_persian_digits' ) ? notan_persian_digits( $bt->count ) : $bt->count ); ?>)</span>
										</a>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endif; ?>
				</aside>

				<div class="min-w-0 space-y-4">
					<div class="bg-white border border-mist-200 rounded-2xl p-4 flex flex-wrap items-center justify-between gap-3">
						<div class="text-sm font-bold text-ink-700 tabular-nums">
							<?php
							global $wp_query;
							$found = isset( $wp_query->found_posts ) ? absint( $wp_query->found_posts ) : 0;
							echo esc_html( sprintf( __( '%s محصول', 'notan' ), function_exists( 'notan_persian_digits' ) ? notan_persian_digits( $found ) : $found ) );
							?>
						</div>
						<div class="flex items-center gap-3 flex-wrap">
							<?php if ( function_exists( 'woocommerce_catalog_ordering' ) && ( is_shop() || is_product_taxonomy() ) ) : ?>
								<?php woocommerce_catalog_ordering(); ?>
							<?php endif; ?>
							<a href="<?php echo esc_url( $cart_url ); ?>" class="notan-btn-primary" style="height:36px;padding:0 14px;font-size:12px;">
								<?php esc_html_e( 'سبد خرید', 'notan' ); ?>
							</a>
						</div>
					</div>

					<div class="bg-white rounded-2xl border border-mist-200 p-4 sm:p-6 shadow-sm">
						<?php
						if ( function_exists( 'woocommerce_content' ) ) {
							add_filter( 'woocommerce_show_page_title', '__return_false' );
							remove_action( 'woocommerce_before_shop_loop', 'woocommerce_result_count', 20 );
							remove_action( 'woocommerce_before_shop_loop', 'woocommerce_catalog_ordering', 30 );
							woocommerce_content();
						}
						?>
					</div>
				</div>
			</div>
		</div>
	</section>
<?php else : ?>
	<!-- صفحه جزئیات محصول ووکامرس مطابق رفرنس ۱ -->
	<section class="py-8 bg-mist-50">
		<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-5">
			<div class="text-xs text-ink-500">
				<?php
				if ( function_exists( 'woocommerce_breadcrumb' ) ) {
					woocommerce_breadcrumb(
						array(
							'delimiter'   => ' <span style="margin:0 6px;opacity:0.5;">/</span> ',
							'wrap_before' => '<nav class="woocommerce-breadcrumb flex flex-wrap items-center gap-1" aria-label="Breadcrumb">',
							'wrap_after'  => '</nav>',
						)
					);
				}
				?>
			</div>
			<div class="bg-white rounded-3xl border border-mist-200 p-5 sm:p-8 shadow-sm">
				<?php
				if ( function_exists( 'woocommerce_content' ) ) {
					woocommerce_content();
				}
				?>
			</div>
		</div>
	</section>
<?php endif; ?>

<?php
get_footer();
