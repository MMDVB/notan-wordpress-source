<?php
/**
 * Notan Theme — Athlete Membership Engine
 *
 * مدیریت و دریافت اطلاعات واقعی عضویت ورزشکار از متادیتای کاربر در وردپرس
 * و همگام‌سازی خودکار با افزونه WooCommerce Memberships و محصول تمدید ووکامرس.
 * - بدون داده ساختگی (Mock)؛ مقادیر واقعی از دیتابیس خوانده می‌شوند.
 * - پشتیبانی از وضعیت فعال، نزدیک به انقضا (هشدار)، منقضی‌شده و بدون عضویت.
 * - ویرایش اطلاعات عضویت هر ورزشکار در صفحه پروفایل کاربر در پیشخوان وردپرس.
 *
 * @package Notan
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * دریافت شناسه محصول ووکامرس مربوط به تمدید/خرید عضویت باشگاه.
 *
 * @return int
 */
function notan_get_membership_product_id() {
	$option_id = absint( get_option( 'notan_membership_product_id', 0 ) );
	if ( $option_id > 0 ) {
		return $option_id;
	}
	return absint( get_theme_mod( 'notan_membership_product_id', 0 ) );
}

/**
 * دریافت لینک واقعی خرید یا تمدید عضویت در ووکامرس.
 *
 * @return string
 */
function notan_get_membership_renewal_url() {
	$product_id = notan_get_membership_product_id();
	if ( $product_id > 0 && function_exists( 'wc_get_checkout_url' ) && function_exists( 'wc_get_product' ) ) {
		$product = wc_get_product( $product_id );
		if ( $product && $product->is_purchasable() ) {
			return add_query_arg( 'add-to-cart', $product_id, wc_get_checkout_url() );
		}
	}

	if ( function_exists( 'wc_get_page_permalink' ) ) {
		$shop_url = wc_get_page_permalink( 'shop' );
		if ( $shop_url ) {
			return $shop_url;
		}
	}

	return home_url( '/shop/' );
}

/**
 * دریافت اطلاعات واقعی عضویت کاربر لاگین‌شده.
 *
 * @param int $user_id شناسه کاربر وردپرس.
 * @return array<string, mixed>
 */
function notan_get_athlete_membership( $user_id ) {
	$user_id = absint( $user_id );
	$user    = get_userdata( $user_id );

	$default_data = array(
		'has_membership'   => false,
		'full_name'        => $user ? $user->display_name : '',
		'member_code'      => '',
		'plan_name'        => '',
		'status'           => 'none',
		'status_label'     => __( 'بدون اشتراک فعال', 'notan' ),
		'expiry_raw'       => '',
		'expiry_jalali'    => '—',
		'days_remaining'   => 0,
		'is_expired'       => false,
		'is_expiring_soon' => false,
		'needs_renewal'    => false,
		'renewal_url'      => notan_get_membership_renewal_url(),
		'has_renewal_prod' => notan_get_membership_product_id() > 0,
		'source'           => 'user_meta',
	);

	if ( ! $user ) {
		return $default_data;
	}

	// نام کامل از first_name + last_name یا display_name
	$composed_name = trim( $user->first_name . ' ' . $user->last_name );
	$full_name     = ! empty( $composed_name ) ? $composed_name : $user->display_name;

	$member_code = get_user_meta( $user_id, '_notan_member_code', true );
	if ( empty( $member_code ) ) {
		$member_code = sprintf( 'NT-%s-%03d', wp_date( 'Y', strtotime( $user->user_registered ) ), $user_id );
	}

	$default_data['full_name']   = $full_name;
	$default_data['member_code'] = $member_code;

	// ۱. اولویت با افزونه WooCommerce Memberships در صورت فعال بودن
	if ( function_exists( 'wc_memberships_get_user_memberships' ) ) {
		$wc_memberships = wc_memberships_get_user_memberships( $user_id );
		if ( ! empty( $wc_memberships ) && is_array( $wc_memberships ) ) {
			$primary_membership = $wc_memberships[0];
			$plan               = method_exists( $primary_membership, 'get_plan' ) ? $primary_membership->get_plan() : null;
			$wc_status          = method_exists( $primary_membership, 'get_status' ) ? $primary_membership->get_status() : 'active';
			$end_date           = method_exists( $primary_membership, 'get_end_date' ) ? $primary_membership->get_end_date( 'Y-m-d' ) : '';

			return notan_build_membership_state(
				$default_data,
				$plan ? $plan->get_name() : __( 'عضویت باشگاه نوتان', 'notan' ),
				( 'active' === $wc_status || 'complimentary' === $wc_status ) ? 'active' : 'expired',
				$end_date,
				'wc_memberships'
			);
		}
	}

	// ۲. خواندن از متادیتای واقعی کاربر در وردپرس
	$plan_name   = get_user_meta( $user_id, '_notan_membership_plan', true );
	$status      = get_user_meta( $user_id, '_notan_membership_status', true );
	$expiry_date = get_user_meta( $user_id, '_notan_membership_expiry', true );

	if ( empty( $plan_name ) && empty( $status ) && empty( $expiry_date ) ) {
		return $default_data;
	}

	return notan_build_membership_state(
		$default_data,
		$plan_name ? $plan_name : __( 'عضویت باشگاه ورزشی نوتان', 'notan' ),
		$status ? $status : 'active',
		$expiry_date,
		'user_meta'
	);
}

/**
 * محاسبه دقیق روزهای باقی‌مانده و وضعیت هشدار/انقضای عضویت.
 *
 * @param array  $base_data آرایه پایه.
 * @param string $plan_name نام طرح عضویت.
 * @param string $status    وضعیت ثبت‌شده.
 * @param string $expiry    تاریخ انقضای میلادی (Y-m-d).
 * @param string $source    منبع داده.
 * @return array<string, mixed>
 */
function notan_build_membership_state( $base_data, $plan_name, $status, $expiry, $source ) {
	$now_day_ts     = strtotime( wp_date( 'Y-m-d' ) . ' 00:00:00' );
	$days_remaining = 0;
	$is_expired     = ( 'expired' === $status );
	$expiry_jalali  = '—';

	if ( ! empty( $expiry ) ) {
		$expiry_ts = strtotime( $expiry . ' 00:00:00' );
		if ( $expiry_ts ) {
			$days_remaining = (int) floor( ( $expiry_ts - $now_day_ts ) / DAY_IN_SECONDS );
			$expiry_jalali  = notan_format_jalali_date( $expiry_ts );
			if ( $days_remaining < 0 ) {
				$days_remaining = 0;
				$is_expired     = true;
				$status         = 'expired';
			}
		}
	}

	$warning_days     = absint( get_option( 'notan_membership_warning_days', 14 ) );
	$is_expiring_soon = ( ! $is_expired && ! empty( $expiry ) && $days_remaining <= $warning_days );
	$needs_renewal    = ( $is_expired || $is_expiring_soon );

	$status_labels = array(
		'active'  => __( 'فعال', 'notan' ),
		'expired' => __( 'منقضی شده', 'notan' ),
		'pending' => __( 'در انتظار تایید', 'notan' ),
		'none'    => __( 'ثبت نشده', 'notan' ),
	);

	$base_data['has_membership']   = true;
	$base_data['plan_name']        = $plan_name;
	$base_data['status']           = $status;
	$base_data['status_label']     = isset( $status_labels[ $status ] ) ? $status_labels[ $status ] : $status;
	$base_data['expiry_raw']       = $expiry;
	$base_data['expiry_jalali']    = $expiry_jalali;
	$base_data['days_remaining']   = $days_remaining;
	$base_data['is_expired']       = $is_expired;
	$base_data['is_expiring_soon'] = $is_expiring_soon;
	$base_data['needs_renewal']    = $needs_renewal;
	$base_data['source']           = $source;

	return $base_data;
}

/**
 * تمدید خودکار تاریخ عضویت کاربر پس از تکمیل واقعی سفارش ووکامرس حاوی محصول عضویت.
 *
 * @param int $order_id شناسه سفارش تکمیل‌شده ووکامرس.
 */
function notan_sync_membership_on_order_complete( $order_id ) {
	if ( ! function_exists( 'wc_get_order' ) ) {
		return;
	}

	$renewal_product_id = notan_get_membership_product_id();
	if ( $renewal_product_id <= 0 ) {
		return;
	}

	$order = wc_get_order( $order_id );
	if ( ! $order ) {
		return;
	}

	$user_id = $order->get_customer_id();
	if ( $user_id <= 0 ) {
		return;
	}

	// جلوگیری از تمدید تکراری برای یک سفارش
	if ( $order->get_meta( '_notan_membership_synced' ) === 'yes' ) {
		return;
	}

	$contains_membership = false;
	$product_title       = '';
	foreach ( $order->get_items() as $item ) {
		if ( (int) $item->get_product_id() === $renewal_product_id ) {
			$contains_membership = true;
			$product_title       = $item->get_name();
			break;
		}
	}

	if ( ! $contains_membership ) {
		return;
	}

	$duration_days = absint( get_option( 'notan_membership_duration_days', 90 ) );
	if ( $duration_days <= 0 ) {
		$duration_days = 90;
	}

	$current_expiry = get_user_meta( $user_id, '_notan_membership_expiry', true );
	$base_ts        = current_time( 'timestamp' );
	if ( ! empty( $current_expiry ) ) {
		$existing_ts = strtotime( $current_expiry );
		if ( $existing_ts && $existing_ts > $base_ts ) {
			$base_ts = $existing_ts;
		}
	}

	$new_expiry = wp_date( 'Y-m-d', $base_ts + ( $duration_days * DAY_IN_SECONDS ) );

	update_user_meta( $user_id, '_notan_membership_status', 'active' );
	update_user_meta( $user_id, '_notan_membership_expiry', $new_expiry );
	if ( ! empty( $product_title ) ) {
		update_user_meta( $user_id, '_notan_membership_plan', sanitize_text_field( $product_title ) );
	}

	if ( empty( get_user_meta( $user_id, '_notan_member_code', true ) ) ) {
		update_user_meta( $user_id, '_notan_member_code', sprintf( 'NT-%s-%03d', wp_date( 'Y' ), $user_id ) );
	}

	$order->update_meta_data( '_notan_membership_synced', 'yes' );
	$order->save();
}
add_action( 'woocommerce_order_status_completed', 'notan_sync_membership_on_order_complete' );

/**
 * نمایش فیلدهای عضویت نوتان در صفحه ویرایش کاربر پیشخوان وردپرس.
 *
 * @param WP_User $user آبجکت کاربر.
 */
function notan_render_user_membership_fields( $user ) {
	if ( ! current_user_can( 'edit_users' ) ) {
		return;
	}

	$member_code = get_user_meta( $user->ID, '_notan_member_code', true );
	$plan_name   = get_user_meta( $user->ID, '_notan_membership_plan', true );
	$status      = get_user_meta( $user->ID, '_notan_membership_status', true );
	$expiry      = get_user_meta( $user->ID, '_notan_membership_expiry', true );
	?>
	<h2><?php esc_html_e( 'اطلاعات عضویت آکادمی نوتان (NOTAN)', 'notan' ); ?></h2>
	<?php wp_nonce_field( 'notan_save_user_membership_' . $user->ID, 'notan_user_membership_nonce' ); ?>
	<table class="form-table" role="presentation">
		<tr>
			<th><label for="notan_member_code"><?php esc_html_e( 'کد عضویت ورزشکار', 'notan' ); ?></label></th>
			<td><input type="text" name="notan_member_code" id="notan_member_code" value="<?php echo esc_attr( $member_code ); ?>" placeholder="NT-2026-001" class="regular-text" /></td>
		</tr>
		<tr>
			<th><label for="notan_membership_plan"><?php esc_html_e( 'عنوان اشتراک / طرح عضویت', 'notan' ); ?></label></th>
			<td><input type="text" name="notan_membership_plan" id="notan_membership_plan" value="<?php echo esc_attr( $plan_name ); ?>" placeholder="اشتراک فصلی بدنسازی + پلتفرم آنلاین" class="regular-text" /></td>
		</tr>
		<tr>
			<th><label for="notan_membership_status"><?php esc_html_e( 'وضعیت عضویت', 'notan' ); ?></label></th>
			<td>
				<select name="notan_membership_status" id="notan_membership_status">
					<option value=""><?php esc_html_e( '— انتخاب وضعیت —', 'notan' ); ?></option>
					<option value="active" <?php selected( $status, 'active' ); ?>><?php esc_html_e( 'فعال', 'notan' ); ?></option>
					<option value="pending" <?php selected( $status, 'pending' ); ?>><?php esc_html_e( 'در انتظار تایید', 'notan' ); ?></option>
					<option value="expired" <?php selected( $status, 'expired' ); ?>><?php esc_html_e( 'منقضی شده', 'notan' ); ?></option>
				</select>
			</td>
		</tr>
		<tr>
			<th><label for="notan_membership_expiry"><?php esc_html_e( 'تاریخ انقضا (میلادی YYYY-MM-DD)', 'notan' ); ?></label></th>
			<td>
				<input type="date" name="notan_membership_expiry" id="notan_membership_expiry" value="<?php echo esc_attr( $expiry ); ?>" />
				<?php if ( ! empty( $expiry ) ) : ?>
					<p class="description"><?php echo esc_html( sprintf( 'معادل شمسی: %s', notan_format_jalali_date( $expiry ) ) ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
	</table>
	<?php
}
add_action( 'show_user_profile', 'notan_render_user_membership_fields' );
add_action( 'edit_user_profile', 'notan_render_user_membership_fields' );

/**
 * ذخیره فیلدهای عضویت نوتان از صفحه ویرایش کاربر پیشخوان.
 *
 * @param int $user_id شناسه کاربر.
 */
function notan_save_user_membership_fields( $user_id ) {
	if ( ! current_user_can( 'edit_users' ) ) {
		return;
	}

	if ( ! isset( $_POST['notan_user_membership_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['notan_user_membership_nonce'] ) ), 'notan_save_user_membership_' . $user_id ) ) {
		return;
	}

	if ( isset( $_POST['notan_member_code'] ) ) {
		update_user_meta( $user_id, '_notan_member_code', sanitize_text_field( wp_unslash( $_POST['notan_member_code'] ) ) );
	}
	if ( isset( $_POST['notan_membership_plan'] ) ) {
		update_user_meta( $user_id, '_notan_membership_plan', sanitize_text_field( wp_unslash( $_POST['notan_membership_plan'] ) ) );
	}
	if ( isset( $_POST['notan_membership_status'] ) ) {
		$allowed = array( '', 'active', 'pending', 'expired' );
		$status  = sanitize_key( wp_unslash( $_POST['notan_membership_status'] ) );
		if ( in_array( $status, $allowed, true ) ) {
			update_user_meta( $user_id, '_notan_membership_status', $status );
		}
	}
	if ( isset( $_POST['notan_membership_expiry'] ) ) {
		$expiry = sanitize_text_field( wp_unslash( $_POST['notan_membership_expiry'] ) );
		if ( empty( $expiry ) || preg_match( '/^\d{4}-\d{2}-\d{2}$/', $expiry ) ) {
			update_user_meta( $user_id, '_notan_membership_expiry', $expiry );
		}
	}
}
add_action( 'personal_options_update', 'notan_save_user_membership_fields' );
add_action( 'edit_user_profile_update', 'notan_save_user_membership_fields' );
