<?php
/**
 * Notan Academy — Authentication & Registration Service (Phase 2)
 *
 * Handles athlete registration with duplicate & password strength checks,
 * WordPress login with suspension gate & rate limiting, password reset,
 * and OTP verification codes via Notan_Academy_SMS_Manager.
 *
 * @package NotanAcademy\Services
 * @since   2.0.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\InputValidator;
use NotanAcademy\Security\RateLimiter;
use NotanAcademy\Security\RoleManager;
use Notan_Academy_Roles;
use Notan_Academy_SMS_Manager;
use WP_Error;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AuthService {

	private $athletes;
	private $rate_limiter;
	private $audit;
	private $sms;
	private $config;

	public function __construct(
		AthleteService $athletes,
		RateLimiter $rate_limiter,
		AuditLogger $audit,
		$sms = null,
		$config = null
	) {
		$this->athletes     = $athletes;
		$this->rate_limiter = $rate_limiter;
		$this->audit        = $audit;
		$this->sms          = ( $sms instanceof Notan_Academy_SMS_Manager ) ? $sms : null;
		$this->config       = ( $config instanceof RegistrationConfigService ) ? $config : null;
	}

	/**
	 * Public athlete registration flow.
	 *
	 * @param array<string, mixed> $input Registration payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public function register_athlete( array $input ) {
		$client_ip = $this->rate_limiter->get_client_ip();
		$rate      = $this->rate_limiter->hit( 'public_register', $client_ip, 6, 300 );
		if ( is_wp_error( $rate ) ) {
			return $rate;
		}

		$first_name   = InputValidator::sanitize_text( isset( $input['first_name'] ) ? $input['first_name'] : '', 120 );
		$last_name    = InputValidator::sanitize_text( isset( $input['last_name'] ) ? $input['last_name'] : '', 120 );
		$full_name_in = InputValidator::sanitize_text( isset( $input['full_name'] ) ? $input['full_name'] : '', 240 );
		if ( '' === $first_name && '' === $last_name && '' !== $full_name_in ) {
			$parts      = preg_split( '/\s+/u', trim( $full_name_in ), 2 );
			$first_name = isset( $parts[0] ) ? (string) $parts[0] : '';
			$last_name  = isset( $parts[1] ) ? (string) $parts[1] : '';
		}
		$email      = sanitize_email( isset( $input['email'] ) ? (string) $input['email'] : '' );
		$password   = isset( $input['password'] ) ? (string) $input['password'] : '';
		$mobile_raw = isset( $input['mobile'] ) ? (string) $input['mobile'] : '';

		$schema         = $this->config ? $this->config->get_form_schema() : array();
		$require_email  = ! $this->config || ! empty( $schema['require_email'] );
		$require_mobile = ! $this->config || ! empty( $schema['require_mobile'] );

		if ( '' === $first_name || ( '' === $last_name && '' === $full_name_in ) ) {
			return new WP_Error( 'name_required', __( 'نام و نام خانوادگی الزامی است.', 'notan-academy' ) );
		}
		if ( '' !== trim( (string) ( $input['email'] ?? '' ) ) ) {
			if ( '' === $email || ! is_email( $email ) ) {
				return new WP_Error( 'invalid_email', __( 'آدرس ایمیل معتبر وارد کنید.', 'notan-academy' ) );
			}
			if ( email_exists( $email ) ) {
				return new WP_Error( 'duplicate_email', __( 'این ایمیل قبلاً ثبت شده است. لطفاً وارد شوید.', 'notan-academy' ) );
			}
		} elseif ( $require_email ) {
			return new WP_Error( 'invalid_email', __( 'آدرس ایمیل معتبر وارد کنید.', 'notan-academy' ) );
		}

		$mob_ok = '';
		if ( '' !== trim( $mobile_raw ) ) {
			$mob_res = InputValidator::validate_iran_phone( $mobile_raw );
			if ( is_wp_error( $mob_res ) ) {
				return $mob_res;
			}
			$mob_ok = $mob_res;
		} elseif ( $require_mobile ) {
			return InputValidator::validate_iran_phone( $mobile_raw );
		}

		$pw_ok = InputValidator::validate_password_strength( $password );
		if ( is_wp_error( $pw_ok ) ) {
			return $pw_ok;
		}

		if ( $this->config ) {
			$cfg_ok = $this->config->validate_athlete_payload( $input, true );
			if ( is_wp_error( $cfg_ok ) ) {
				return $cfg_ok;
			}
		}

		$repo = new \NotanAcademy\Repositories\AthleteRepository();
		if ( '' !== $mob_ok && $repo->find_by_mobile( $mob_ok ) ) {
			return new WP_Error( 'duplicate_mobile', __( 'این شماره موبایل قبلاً در سامانه ثبت شده است.', 'notan-academy' ) );
		}

		// Temporarily perform privileged athlete creation from sanitized validated public registration input.
		Notan_Academy_Roles::register_roles_and_caps();

		$username = '' !== $mob_ok ? sanitize_user( $mob_ok, true ) : '';
		if ( '' === $username || username_exists( $username ) ) {
			$username = '' !== $email ? sanitize_user( strstr( $email, '@', true ), true ) : '';
			if ( '' === $username || username_exists( $username ) ) {
				$username = 'athlete_' . wp_rand( 1000, 99999 );
			}
		}

		$user_id = wp_insert_user(
			array(
				'user_login'   => $username,
				'user_email'   => $email,
				'user_pass'    => $password,
				'display_name' => trim( $first_name . ' ' . $last_name ),
				'first_name'   => $first_name,
				'last_name'    => $last_name,
				'role'         => RoleManager::ROLE_ATHLETE,
			)
		);
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		$user_id = (int) $user_id;
		if ( '' !== $mob_ok && $repo->find_by_mobile( $mob_ok ) ) {
			// Rollback created user if mobile race conflict happened.
			if ( function_exists( 'wp_delete_user' ) ) {
				wp_delete_user( $user_id );
			}
			return new WP_Error( 'duplicate_mobile', __( 'این شماره موبایل قبلاً در سامانه ثبت شده است.', 'notan-academy' ) );
		}

		$code = $this->athletes->generate_unique_member_code( $user_id );
		$this->athletes->persist_registered_athlete_record( $user_id, $code, $first_name, $last_name, $mob_ok, $input );

		if ( function_exists( 'wp_set_current_user' ) && function_exists( 'wp_set_auth_cookie' ) ) {
			wp_set_current_user( $user_id );
			wp_set_auth_cookie( $user_id, true );
		}

		$display_name = trim( $first_name . ' ' . $last_name );
		$this->audit->log( 'athlete_registered', 'athlete', $user_id, array( 'member_code' => $code ), $user_id, 'info' );
		do_action(
			'notan_academy_athlete_registered',
			$user_id,
			array(
				'user_id'      => $user_id,
				'member_code'  => $code,
				'display_name' => $display_name,
				'email'        => $email,
				'mobile'       => $mob_ok,
			)
		);

		return array(
			'user_id'      => $user_id,
			'member_code'  => $code,
			'display_name' => $display_name,
			'email'        => $email,
			'mobile'       => $mob_ok,
		);
	}

	/**
	 * Authenticate a user by username, email, or Iranian mobile number.
	 *
	 * @param string $identifier Username, email, or mobile number.
	 * @param string $password   Plain password.
	 * @param bool   $remember   Remember cookie flag.
	 * @return WP_User|WP_Error
	 */
	public function login( $identifier, $password, $remember = true ) {
		$client_ip = $this->rate_limiter->get_client_ip();
		$rate      = $this->rate_limiter->hit( 'public_login', $client_ip, 8, 300 );
		if ( is_wp_error( $rate ) ) {
			return $rate;
		}

		$identifier = trim( (string) $identifier );
		$password   = (string) $password;
		if ( '' === $identifier || '' === $password ) {
			return new WP_Error( 'empty_credentials', __( 'نام کاربری/موبایل و رمز عبور الزامی است.', 'notan-academy' ) );
		}

		$norm_id = $this->normalize_rate_identifier( $identifier );
		if ( '' !== $norm_id ) {
			$acct_rate = $this->rate_limiter->hit( 'public_login_account', $norm_id, 8, 300 );
			if ( is_wp_error( $acct_rate ) ) {
				return $acct_rate;
			}
		}

		$login_key = $identifier;
		$mobile    = InputValidator::normalize_iran_phone( $identifier );
		if ( '' !== $mobile ) {
			$mob_uid = $this->resolve_user_id_by_mobile( $mobile );
			if ( $mob_uid > 0 ) {
				$u = get_userdata( $mob_uid );
				if ( $u instanceof WP_User ) {
					$login_key = $u->user_login;
				}
			}
		}

		if ( ! function_exists( 'wp_signon' ) ) {
			return new WP_Error( 'auth_unavailable', __( 'سرویس ورود وردپرس در دسترس نیست.', 'notan-academy' ) );
		}

		$user = wp_signon(
			array(
				'user_login'    => $login_key,
				'user_password' => $password,
				'remember'      => (bool) $remember,
			),
			is_ssl()
		);

		if ( is_wp_error( $user ) ) {
			$this->audit->log( 'login_failed', 'auth', sanitize_text_field( $identifier ), array(), 0, 'warning' );
			return new WP_Error( 'invalid_credentials', __( 'نام کاربری یا رمز عبور اشتباه است.', 'notan-academy' ) );
		}

		// Prevent suspended accounts from logging in.
		$suspended = (string) get_user_meta( (int) $user->ID, '_notan_account_suspended', true );
		if ( 'yes' === $suspended ) {
			if ( function_exists( 'wp_logout' ) ) {
				wp_logout();
			}
			return new WP_Error( 'account_suspended', __( 'حساب کاربری شما تعلیق شده است. لطفاً با پشتیبانی تماس بگیرید.', 'notan-academy' ) );
		}

		if ( '' !== $norm_id ) {
			$this->rate_limiter->reset( 'public_login_account', $norm_id );
		}

		$this->audit->log( 'user_logged_in', 'auth', (int) $user->ID, array(), (int) $user->ID, 'info' );
		return $user;
	}

	/**
	 * Send password reset email via WordPress core flow.
	 *
	 * @param string $user_login Username or email.
	 * @return true|WP_Error
	 */
	public function request_password_reset( $user_login ) {
		$client_ip = $this->rate_limiter->get_client_ip();
		$rate      = $this->rate_limiter->hit( 'password_reset', $client_ip, 4, 600 );
		if ( is_wp_error( $rate ) ) {
			return $rate;
		}
		$user_login = sanitize_text_field( (string) $user_login );
		if ( '' === $user_login ) {
			return new WP_Error( 'empty_login', __( 'ایمیل یا نام کاربری را وارد کنید.', 'notan-academy' ) );
		}
		$norm_login = $this->normalize_rate_identifier( $user_login );
		if ( '' !== $norm_login ) {
			$target_rate = $this->rate_limiter->hit( 'password_reset_target', $norm_login, 4, 600 );
			if ( is_wp_error( $target_rate ) ) {
				return $target_rate;
			}
		}
		if ( function_exists( 'retrieve_password' ) ) {
			$res = retrieve_password( $user_login );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		return true;
	}

	/**
	 * Complete password reset via WordPress reset key token safely.
	 *
	 * @param string $login        User login.
	 * @param string $key          Reset key token.
	 * @param string $new_password New strong password.
	 * @return true|WP_Error
	 */
	public function complete_password_reset( $login, $key, $new_password ) {
		$client_ip = $this->rate_limiter->get_client_ip();
		$rate      = $this->rate_limiter->hit( 'password_reset_complete', $client_ip, 5, 600 );
		if ( is_wp_error( $rate ) ) {
			return $rate;
		}
		$norm_login = $this->normalize_rate_identifier( $login );
		if ( '' !== $norm_login ) {
			$target_rate = $this->rate_limiter->hit( 'password_reset_complete_target', $norm_login, 5, 600 );
			if ( is_wp_error( $target_rate ) ) {
				return $target_rate;
			}
		}
		$pw_ok = InputValidator::validate_password_strength( (string) $new_password );
		if ( is_wp_error( $pw_ok ) ) {
			return $pw_ok;
		}
		if ( ! function_exists( 'check_password_reset_key' ) || ! function_exists( 'reset_password' ) ) {
			return new WP_Error( 'reset_unavailable', __( 'سرویس بازنشانی رمز عبور در دسترس نیست.', 'notan-academy' ) );
		}
		$user = check_password_reset_key( sanitize_text_field( (string) $key ), sanitize_user( (string) $login ) );
		if ( is_wp_error( $user ) ) {
			return $user;
		}
		reset_password( $user, (string) $new_password );
		if ( '' !== $norm_login ) {
			$this->rate_limiter->reset( 'password_reset_complete_target', $norm_login );
		}
		$this->audit->log( 'password_reset_completed', 'auth', (int) $user->ID, array(), (int) $user->ID, 'notice' );
		return true;
	}

	/**
	 * Send OTP verification code to athlete mobile.
	 *
	 * @param int    $user_id User ID.
	 * @param string $mobile  Optional mobile override.
	 * @return true|WP_Error
	 */
	public function send_mobile_otp( $user_id, $mobile = '' ) {
		$user_id   = absint( $user_id );
		$client_ip = $this->rate_limiter->get_client_ip();
		$ip_rate   = $this->rate_limiter->hit( 'otp_send_ip', $client_ip, 6, 300 );
		if ( is_wp_error( $ip_rate ) ) {
			return $ip_rate;
		}
		$rate = $this->rate_limiter->hit( 'otp_send', 'user_' . $user_id, 3, 300 );
		if ( is_wp_error( $rate ) ) {
			return $rate;
		}

		if ( '' === $mobile ) {
			$mobile = (string) get_user_meta( $user_id, 'billing_phone', true );
		}
		$mob = InputValidator::validate_iran_phone( $mobile );
		if ( is_wp_error( $mob ) ) {
			return $mob;
		}

		$code = (string) wp_rand( 100000, 999999 );
		set_transient( 'notan_otp_' . $user_id, wp_hash( $code ), 300 );

		if ( $this->sms ) {
			$this->sms->send_event( Notan_Academy_SMS_Manager::EVENT_OTP_LOGIN, $user_id, $mob, array( 'code' => $code ) );
		}

		return true;
	}

	/**
	 * Verify mobile OTP code and mark `mobile_verified = 1`.
	 *
	 * @param int    $user_id User ID.
	 * @param string $code    6-digit code.
	 * @return true|WP_Error
	 */
	public function verify_mobile_otp( $user_id, $code ) {
		$user_id = absint( $user_id );
		if ( $user_id <= 0 ) {
			return new WP_Error( 'invalid_user_id', __( 'کاربر معتبر نیست.', 'notan-academy' ) );
		}
		$rate = $this->rate_limiter->hit( 'otp_verify_user', 'user_' . $user_id, 6, 300 );
		if ( is_wp_error( $rate ) ) {
			return $rate;
		}
		$stored = get_transient( 'notan_otp_' . $user_id );
		if ( ! $stored || ! hash_equals( (string) $stored, wp_hash( trim( (string) $code ) ) ) ) {
			return new WP_Error( 'invalid_otp', __( 'کد تایید نامعتبر یا منقضی شده است.', 'notan-academy' ) );
		}
		delete_transient( 'notan_otp_' . $user_id );
		$this->rate_limiter->reset( 'otp_verify_user', 'user_' . $user_id );

		$repo = new \NotanAcademy\Repositories\AthleteRepository();
		if ( $repo->find_by_user_id( $user_id ) ) {
			$repo->update( array( 'mobile_verified' => 1, 'updated_at' => current_time( 'mysql' ) ), array( 'user_id' => $user_id ) );
		}
		update_user_meta( $user_id, '_notan_mobile_verified', 1 );
		return true;
	}

	/**
	 * Send login OTP code by Iranian mobile number when SMS OTP is enabled.
	 *
	 * @param string $mobile Mobile number.
	 * @return array<string, mixed>|WP_Error
	 */
	public function send_login_otp( $mobile ) {
		if ( $this->sms && method_exists( $this->sms, 'is_otp_enabled' ) && ! $this->sms->is_otp_enabled() ) {
			return new WP_Error( 'otp_disabled', __( 'ورود با کد یک‌بارمصرف پیامکی در تنظیمات آکادمی غیرفعال است.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$client_ip = $this->rate_limiter->get_client_ip();
		$ip_rate   = $this->rate_limiter->hit( 'otp_login_send', $client_ip, 6, 300 );
		if ( is_wp_error( $ip_rate ) ) {
			return $ip_rate;
		}

		$mob = InputValidator::validate_iran_phone( (string) $mobile );
		if ( is_wp_error( $mob ) ) {
			return $mob;
		}

		$mob_rate = $this->rate_limiter->hit( 'otp_send_mobile', $mob, 3, 300 );
		if ( is_wp_error( $mob_rate ) ) {
			return $mob_rate;
		}

		$user_id = $this->resolve_user_id_by_mobile( $mob );
		if ( $user_id <= 0 ) {
			return new WP_Error( 'mobile_not_found', __( 'حسابی با این شماره موبایل در آکادمی یافت نشد.', 'notan-academy' ), array( 'status' => 404 ) );
		}

		$suspended = (string) get_user_meta( $user_id, '_notan_account_suspended', true );
		if ( 'yes' === $suspended ) {
			return new WP_Error( 'account_suspended', __( 'حساب کاربری شما تعلیق شده است. لطفاً با پشتیبانی تماس بگیرید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$sent = $this->send_mobile_otp( $user_id, $mob );
		if ( is_wp_error( $sent ) ) {
			return $sent;
		}

		return array(
			'sent'    => true,
			'mobile'  => $mob,
			'message' => __( 'کد تایید یک‌بارمصرف به شماره موبایل شما ارسال شد.', 'notan-academy' ),
		);
	}

	/**
	 * Verify login OTP code by mobile number and establish authenticated WP session.
	 *
	 * @param string $mobile Mobile number.
	 * @param string $code   6-digit OTP code.
	 * @return array<string, mixed>|WP_Error
	 */
	public function verify_login_otp( $mobile, $code ) {
		if ( $this->sms && method_exists( $this->sms, 'is_otp_enabled' ) && ! $this->sms->is_otp_enabled() ) {
			return new WP_Error( 'otp_disabled', __( 'ورود با کد یک‌بارمصرف پیامکی در تنظیمات آکادمی غیرفعال است.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$client_ip = $this->rate_limiter->get_client_ip();
		$ip_rate   = $this->rate_limiter->hit( 'otp_verify_ip', $client_ip, 12, 300 );
		if ( is_wp_error( $ip_rate ) ) {
			return $ip_rate;
		}

		$mob = InputValidator::validate_iran_phone( (string) $mobile );
		if ( is_wp_error( $mob ) ) {
			return $mob;
		}

		$rate = $this->rate_limiter->hit( 'otp_verify', $mob, 6, 300 );
		if ( is_wp_error( $rate ) ) {
			return $rate;
		}

		$user_id = $this->resolve_user_id_by_mobile( $mob );
		if ( $user_id <= 0 ) {
			return new WP_Error( 'invalid_otp', __( 'کد تایید نامعتبر یا منقضی شده است.', 'notan-academy' ), array( 'status' => 401 ) );
		}

		$suspended = (string) get_user_meta( $user_id, '_notan_account_suspended', true );
		if ( 'yes' === $suspended ) {
			return new WP_Error( 'account_suspended', __( 'حساب کاربری شما تعلیق شده است. لطفاً با پشتیبانی تماس بگیرید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$verified = $this->verify_mobile_otp( $user_id, $code );
		if ( is_wp_error( $verified ) ) {
			$this->audit->log( 'otp_login_failed', 'auth', $user_id, array(), $user_id, 'warning' );
			return $verified;
		}

		$this->rate_limiter->reset( 'otp_verify', $mob );

		if ( function_exists( 'wp_set_current_user' ) && function_exists( 'wp_set_auth_cookie' ) ) {
			wp_set_current_user( $user_id );
			wp_set_auth_cookie( $user_id, true );
		}

		$user = get_userdata( $user_id );
		$this->audit->log( 'user_logged_in_otp', 'auth', $user_id, array(), $user_id, 'info' );

		return array(
			'verified'     => true,
			'user_id'      => $user_id,
			'display_name' => ( $user instanceof WP_User ) ? $user->display_name : '',
			'message'      => __( 'تایید موبایل و ورود با موفقیت انجام شد.', 'notan-academy' ),
		);
	}

	/**
	 * Normalize an authentication identifier (mobile, email, or login) for consistent rate limiting.
	 *
	 * @param string $identifier Raw identifier input.
	 * @return string
	 */
	private function normalize_rate_identifier( $identifier ) {
		$raw = trim( (string) $identifier );
		if ( '' === $raw ) {
			return '';
		}
		$mob = InputValidator::normalize_iran_phone( $raw );
		if ( '' !== $mob ) {
			return $mob;
		}
		$clean = sanitize_text_field( $raw );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $clean, 'UTF-8' ) : strtolower( $clean );
	}

	/**
	 * Resolve WordPress user ID by normalized Iranian mobile number.
	 *
	 * @param string $mobile Normalized 09xxxxxxxxx mobile.
	 * @return int
	 */
	private function resolve_user_id_by_mobile( $mobile ) {
		$repo    = new \NotanAcademy\Repositories\AthleteRepository();
		$athlete = $repo->find_by_mobile( $mobile );
		if ( $athlete && (int) $athlete->user_id > 0 ) {
			return (int) $athlete->user_id;
		}

		if ( function_exists( 'get_users' ) ) {
			$users = get_users(
				array(
					'meta_key'   => 'billing_phone',
					'meta_value' => $mobile,
					'number'     => 1,
					'fields'     => 'ID',
				)
			);
			if ( ! empty( $users ) ) {
				return absint( $users[0] );
			}
		}

		return 0;
	}
}
