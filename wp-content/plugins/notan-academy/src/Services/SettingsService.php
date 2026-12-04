<?php
/**
 * Notan Academy — Validated Academy Settings Service (Phase 5)
 *
 * Manages academy-wide configuration across General, Appearance, Registration,
 * Athlete/Coach policies, Class/Waitlist rules, Subscription/Attendance defaults,
 * Notifications, WooCommerce mapping, Privacy, and Retention — validating all
 * inputs strictly BEFORE saving so invalid input never overwrites saved settings.
 *
 * @package NotanAcademy\Services
 * @since   2.0.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\InputValidator;
use NotanAcademy\Security\PermissionService;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SettingsService {

	const OPTION_ACADEMY_SETTINGS = 'notan_academy_settings';
	const OPTION_KEY              = self::OPTION_ACADEMY_SETTINGS;

	private $permissions;
	private $audit;

	public function __construct( PermissionService $permissions, AuditLogger $audit ) {
		$this->permissions = $permissions;
		$this->audit       = $audit;
	}

	/**
	 * Default academy configuration.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults() {
		return array(
			'academy_name'               => 'آکادمی ورزشی نوتان',
			'academy_tagline'            => 'توسعه علمی ورزشکاران و مربیان',
			'support_email'              => get_option( 'admin_email', '' ),
			'support_phone'              => '',
			'brand_primary_color'        => '#16A34A',
			'brand_accent_color'         => '#15803D',
			'registration_enabled'       => true,
			'require_mobile_on_register' => true,
			'require_email_on_register'  => true,
			'auto_generate_member_code'  => true,
			'member_code_prefix'         => 'NTN',
			'allow_athlete_self_checkin' => false, // Always locked false by security policy.
			'default_class_capacity'     => 20,
			'enable_waitlist_autopromote'=> true,
			'subscription_grace_days'    => 3,
			'renewal_warning_days'       => 5,
			'reminder_day_of_week'       => 5,
			'wc_membership_product_id'   => absint( get_option( 'notan_membership_product_id', 0 ) ),
			'wc_sync_enabled'            => true,
			'notify_email_enabled'       => true,
			'notify_inapp_enabled'       => true,
			'notify_sms_enabled'         => true,
			'mask_medical_in_logs'       => true,
			'audit_retention_days'       => 365,
			'sms_log_retention_days'     => 180,
			'public_directory_enabled'   => true,
			'public_catalog_enabled'     => true,
		);
	}

	/**
	 * Return merged settings.
	 *
	 * @return array<string, mixed>
	 */
	public function get_all() {
		$defaults = self::get_defaults();
		$saved    = get_option( self::OPTION_ACADEMY_SETTINGS, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$merged                               = wp_parse_args( $saved, $defaults );
		$merged['allow_athlete_self_checkin'] = false; // Immutable security invariant.
		return $merged;
	}

	/**
	 * Retrieve single setting key safely.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		$all = $this->get_all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Validate and persist settings atomically (if ANY validation fails, nothing is written).
	 *
	 * @param array<string, mixed> $input Raw settings input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function update( array $input ) {
		$actor_id = get_current_user_id();
		if ( ! $this->permissions->can_manage_academy( $actor_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز تغییر تنظیمات آکادمی را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$current = $this->get_all();
		$next    = $current;

		if ( isset( $input['academy_name'] ) ) {
			$name = InputValidator::sanitize_text( $input['academy_name'], 120 );
			if ( '' === $name ) {
				return new WP_Error( 'invalid_academy_name', __( 'نام آکادمی نمی‌تواند خالی باشد.', 'notan-academy' ) );
			}
			$next['academy_name'] = $name;
		}
		if ( isset( $input['academy_tagline'] ) ) {
			$next['academy_tagline'] = InputValidator::sanitize_text( $input['academy_tagline'], 190 );
		}
		if ( isset( $input['support_email'] ) ) {
			$email = trim( (string) $input['support_email'] );
			if ( '' !== $email && ! is_email( $email ) ) {
				return new WP_Error( 'invalid_support_email', __( 'ایمیل پشتیبانی نامعتبر است.', 'notan-academy' ) );
			}
			$next['support_email'] = '' === $email ? '' : sanitize_email( $email );
		}
		if ( isset( $input['support_phone'] ) ) {
			$raw_phone = trim( (string) $input['support_phone'] );
			if ( '' !== $raw_phone ) {
				$clean_phone = preg_replace( '/[^0-9+\-\s]/', '', $raw_phone );
				if ( '' === $clean_phone ) {
					return new WP_Error( 'invalid_support_phone', __( 'شماره تماس پشتیبانی نامعتبر است.', 'notan-academy' ) );
				}
				$next['support_phone'] = substr( $clean_phone, 0, 30 );
			} else {
				$next['support_phone'] = '';
			}
		}

		foreach ( array( 'brand_primary_color', 'brand_accent_color' ) as $color_key ) {
			if ( isset( $input[ $color_key ] ) ) {
				$hex = trim( (string) $input[ $color_key ] );
				if ( ! preg_match( '/^#[0-9a-fA-F]{6}$/', $hex ) ) {
					return new WP_Error( 'invalid_hex_color', __( 'کد رنگ باید در قالب #RRGGBB باشد.', 'notan-academy' ) );
				}
				$next[ $color_key ] = strtoupper( $hex );
			}
		}

		if ( isset( $input['member_code_prefix'] ) ) {
			$prefix = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $input['member_code_prefix'] ) );
			if ( '' === $prefix || strlen( $prefix ) > 8 ) {
				return new WP_Error( 'invalid_member_prefix', __( 'پیشوند کد عضویت باید ۱ تا ۸ کاراکتر انگلیسی/عدد باشد.', 'notan-academy' ) );
			}
			$next['member_code_prefix'] = $prefix;
		}

		$int_bounds = array(
			'default_class_capacity' => array( 1, 1000 ),
			'subscription_grace_days'=> array( 0, 90 ),
			'renewal_warning_days'   => array( 1, 60 ),
			'reminder_day_of_week'   => array( 0, 6 ),
			'audit_retention_days'   => array( 30, 3650 ),
			'sms_log_retention_days' => array( 7, 3650 ),
		);
		foreach ( $int_bounds as $key => $range ) {
			if ( isset( $input[ $key ] ) ) {
				$val = InputValidator::validate_int_range( $input[ $key ], $range[0], $range[1] );
				if ( is_wp_error( $val ) ) {
					return $val;
				}
				$next[ $key ] = $val;
			}
		}

		if ( isset( $input['wc_membership_product_id'] ) ) {
			$next['wc_membership_product_id'] = absint( $input['wc_membership_product_id'] );
		}

		$bool_keys = array(
			'registration_enabled',
			'require_mobile_on_register',
			'require_email_on_register',
			'auto_generate_member_code',
			'enable_waitlist_autopromote',
			'wc_sync_enabled',
			'notify_email_enabled',
			'notify_inapp_enabled',
			'notify_sms_enabled',
			'mask_medical_in_logs',
			'public_directory_enabled',
			'public_catalog_enabled',
		);
		foreach ( $bool_keys as $bkey ) {
			if ( array_key_exists( $bkey, $input ) ) {
				$next[ $bkey ] = ! empty( $input[ $bkey ] );
			}
		}

		// Force immutable security boundary.
		$next['allow_athlete_self_checkin'] = false;

		update_option( self::OPTION_ACADEMY_SETTINGS, $next, false );
		if ( isset( $input['wc_membership_product_id'] ) ) {
			update_option( 'notan_membership_product_id', $next['wc_membership_product_id'], false );
		}

		$this->audit->log(
			'academy_settings_updated',
			'settings',
			'academy',
			array( 'updated_keys' => array_keys( $input ) ),
			$actor_id,
			'notice'
		);

		return $next;
	}
}
