<?php
/**
 * Notan Academy — Nonce & Capability Request Guard
 *
 * Unified helper enforcing CSRF nonce verification AND server-side capability checks
 * for WP-Admin POST handlers, AJAX endpoints, and REST requests.
 *
 * @package NotanAcademy\Security
 * @since   1.1.0
 */

namespace NotanAcademy\Security;

use WP_Error;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NonceGuard {

	/**
	 * Permission service instance.
	 *
	 * @var PermissionService
	 */
	private $permissions;

	/**
	 * Constructor.
	 *
	 * @param PermissionService|null $permissions Permission service.
	 */
	public function __construct( $permissions = null ) {
		$this->permissions = ( $permissions instanceof PermissionService ) ? $permissions : new PermissionService();
	}

	/**
	 * Verify WP-Admin form POST nonce and optional capability, returning WP_Error instead of dying silently.
	 *
	 * @param string $nonce_action Expected nonce action.
	 * @param string $nonce_field  POST field name.
	 * @param string $required_cap Optional required capability.
	 * @return true|WP_Error
	 */
	public function verify_admin_post( $nonce_action, $nonce_field = '_wpnonce', $required_cap = '' ) {
		if ( '' !== $required_cap && ! $this->permissions->current_user_has_cap( $required_cap ) ) {
			return new WP_Error(
				'notan_forbidden',
				__( 'شما مجوز انجام این عملیات را ندارید.', 'notan-academy' ),
				array( 'status' => 403 )
			);
		}

		$nonce = isset( $_POST[ $nonce_field ] ) ? sanitize_text_field( (string) wp_unslash( $_POST[ $nonce_field ] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, $nonce_action ) ) {
			return new WP_Error(
				'notan_invalid_nonce',
				__( 'توکن امنیتی درخواست نامعتبر یا منقضی شده است. لطفاً صفحه را تازه‌سازی کنید.', 'notan-academy' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Verify AJAX nonce from POST or REQUEST and optional capability.
	 *
	 * @param string $nonce_action Expected nonce action.
	 * @param string $nonce_field  Request field name.
	 * @param string $required_cap Optional required capability.
	 * @return true|WP_Error
	 */
	public function verify_ajax( $nonce_action, $nonce_field = 'nonce', $required_cap = '' ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'notan_unauthenticated',
				__( 'لطفاً ابتدا وارد حساب کاربری خود شوید.', 'notan-academy' ),
				array( 'status' => 401 )
			);
		}

		if ( '' !== $required_cap && ! $this->permissions->current_user_has_cap( $required_cap ) ) {
			return new WP_Error(
				'notan_forbidden',
				__( 'شما مجوز انجام این عملیات را ندارید.', 'notan-academy' ),
				array( 'status' => 403 )
			);
		}

		$nonce = '';
		if ( isset( $_POST[ $nonce_field ] ) ) {
			$nonce = sanitize_text_field( (string) wp_unslash( $_POST[ $nonce_field ] ) );
		} elseif ( isset( $_REQUEST[ $nonce_field ] ) ) {
			$nonce = sanitize_text_field( (string) wp_unslash( $_REQUEST[ $nonce_field ] ) );
		}

		if ( '' === $nonce || ! wp_verify_nonce( $nonce, $nonce_action ) ) {
			return new WP_Error(
				'notan_invalid_ajax_nonce',
				__( 'اعتبارسنجی امنیتی درخواست ناموفق بود.', 'notan-academy' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Verify WP REST API nonce header (`X-WP-Nonce`) for cookie-authenticated mutating routes.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return true|WP_Error
	 */
	public function verify_rest_nonce( WP_REST_Request $request ) {
		$nonce = (string) $request->get_header( 'x_wp_nonce' );
		if ( '' === $nonce ) {
			$nonce = (string) $request->get_header( 'x-wp-nonce' );
		}
		if ( '' === $nonce ) {
			$nonce = (string) $request->get_param( '_wpnonce' );
		}
		if ( '' === $nonce ) {
			return new WP_Error(
				'notan_rest_nonce_missing',
				__( 'توکن امنیتی REST ارسال نشده است.', 'notan-academy' ),
				array( 'status' => 403 )
			);
		}
		if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error(
				'rest_cookie_invalid_nonce',
				__( 'توکن امنیتی REST نامعتبر است.', 'notan-academy' ),
				array( 'status' => 403 )
			);
		}
		return true;
	}
}
