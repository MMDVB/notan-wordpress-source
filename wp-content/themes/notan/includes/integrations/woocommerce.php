<?php
/**
 * Notan Theme — WooCommerce Deep Integration
 *
 * لایه یکپارچه‌سازی با افزونه ووکامرس برای داشبورد ورزشکار:
 * - دریافت تاریخچه سفارش‌های واقعی کاربر و وضعیت پرداخت هر سفارش
 * - دریافت اطلاعات پروفایل و صورت‌حساب مشتری از WC_Customer
 * - اتصال دکمه‌های خرید و تمدید عضویت به محصولات واقعی ووکامرس
 * - مدیریت ایمن در صورت غیرفعال بودن ووکامرس بدون خطای PHP
 *
 * @package Notan
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * بررسی فعال بودن ووکامرس.
 *
 * @return bool
 */
function notan_is_woocommerce_active() {
	return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_orders' );
}

/**
 * دریافت لیست سفارش‌های واقعی کاربر لاگین‌شده از ووکامرس.
 *
 * @param int $user_id شناسه کاربر.
 * @param int $limit   حداکثر تعداد سفارش‌ها.
 * @return array<int, array<string, mixed>>
 */
function notan_get_wc_customer_orders( $user_id, $limit = 15 ) {
	$user_id = absint( $user_id );
	if ( ! $user_id || ! notan_is_woocommerce_active() ) {
		return array();
	}

	$wc_orders = wc_get_orders(
		array(
			'customer_id' => $user_id,
			'limit'       => absint( $limit ),
			'orderby'     => 'date',
			'order'       => 'DESC',
		)
	);

	if ( empty( $wc_orders ) || ! is_array( $wc_orders ) ) {
		return array();
	}

	$orders = array();
	foreach ( $wc_orders as $order ) {
		if ( ! ( $order instanceof WC_Order ) ) {
			continue;
		}

		$item_names = array();
		foreach ( $order->get_items() as $item ) {
			$item_names[] = $item->get_name() . ' × ' . notan_persian_digits( $item->get_quantity() );
		}

		$date_created = $order->get_date_created();
		$status_slug  = $order->get_status();

		$orders[] = array(
			'id'            => $order->get_id(),
			'order_number'  => notan_persian_digits( $order->get_order_number() ),
			'date_jalali'   => $date_created ? notan_format_jalali_date( $date_created->getTimestamp() ) : '—',
			'status'        => $status_slug,
			'status_label'  => wc_get_order_status_name( $status_slug ),
			'total_html'    => $order->get_formatted_order_total(),
			'items_summary' => ! empty( $item_names ) ? implode( '، ', $item_names ) : __( 'سفارش فروشگاه', 'notan' ),
			'view_url'      => $order->get_view_order_url(),
			'pay_url'       => $order->needs_payment() ? $order->get_checkout_payment_url() : '',
			'is_paid'       => $order->is_paid(),
		);
	}

	return $orders;
}

/**
 * دریافت اطلاعات مشتری و لینک‌های حساب کاربری ووکامرس.
 *
 * @param int $user_id شناسه کاربر.
 * @return array<string, mixed>
 */
function notan_get_wc_customer_summary( $user_id ) {
	$user_id = absint( $user_id );
	$summary = array(
		'active'           => notan_is_woocommerce_active(),
		'phone'            => '',
		'city'             => '',
		'address'          => '',
		'orders_count'     => 0,
		'total_spent_html' => '',
		'my_account_url'   => home_url( '/my-account/' ),
		'edit_account_url' => home_url( '/my-account/edit-account/' ),
		'edit_address_url' => home_url( '/my-account/edit-address/' ),
		'orders_url'       => home_url( '/my-account/orders/' ),
	);

	if ( ! $user_id || ! notan_is_woocommerce_active() ) {
		return $summary;
	}

	try {
		$customer = new WC_Customer( $user_id );
		$summary['phone']            = $customer->get_billing_phone();
		$summary['city']             = $customer->get_billing_city();
		$summary['address']          = trim( $customer->get_billing_address_1() . ' ' . $customer->get_billing_address_2() );
		$summary['orders_count']     = (int) $customer->get_order_count();
		$summary['total_spent_html'] = wc_price( $customer->get_total_spent() );
	} catch ( Exception $e ) {
		// خطای احتمالی خواندن مشتری نادیده گرفته می‌شود تا داشبورد متوقف نشود
	}

	if ( function_exists( 'wc_get_page_permalink' ) ) {
		$summary['my_account_url'] = wc_get_page_permalink( 'myaccount' );
	}
	if ( function_exists( 'wc_get_account_endpoint_url' ) ) {
		$summary['edit_account_url'] = wc_get_account_endpoint_url( 'edit-account' );
		$summary['edit_address_url'] = wc_get_account_endpoint_url( 'edit-address' );
		$summary['orders_url']       = wc_get_account_endpoint_url( 'orders' );
	}

	return $summary;
}

/**
 * دریافت محصولات مرتبط با عضویت باشگاه در ووکامرس برای نمایش جهت خرید یا تمدید.
 *
 * @return array<int, array<string, mixed>>
 */
function notan_get_wc_membership_products() {
	if ( ! notan_is_woocommerce_active() || ! function_exists( 'wc_get_product' ) ) {
		return array();
	}

	$product_ids        = array();
	$configured_id      = notan_get_membership_product_id();
	if ( $configured_id > 0 ) {
		$product_ids[] = $configured_id;
	}

	$cat_query = new WP_Query(
		array(
			'post_type'      => 'product',
			'posts_per_page' => 4,
			'post_status'    => 'publish',
			'fields'         => 'ids',
			'tax_query'      => array(
				array(
					'taxonomy' => 'product_cat',
					'field'    => 'slug',
					'terms'    => array( 'membership', 'memberships', 'ozviyat' ),
				),
			),
		)
	);

	if ( ! empty( $cat_query->posts ) ) {
		$product_ids = array_unique( array_merge( $product_ids, array_map( 'absint', $cat_query->posts ) ) );
	}

	$items = array();
	foreach ( $product_ids as $pid ) {
		$product = wc_get_product( $pid );
		if ( ! $product || ! $product->is_purchasable() ) {
			continue;
		}
		$items[] = array(
			'id'           => $product->get_id(),
			'name'         => $product->get_name(),
			'price_html'   => $product->get_price_html(),
			'checkout_url' => function_exists( 'wc_get_checkout_url' )
				? add_query_arg( 'add-to-cart', $product->get_id(), wc_get_checkout_url() )
				: $product->add_to_cart_url(),
			'permalink'    => $product->get_permalink(),
		);
	}

	return $items;
}
