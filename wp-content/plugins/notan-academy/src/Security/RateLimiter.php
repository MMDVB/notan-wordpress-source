<?php
/**
 * Notan Academy — Transient-Backed Rate Limiter
 *
 * Protects login, registration, OTP, and sensitive AJAX/REST endpoints
 * using hashed bucket+identifier transient counters without storing raw PII in option keys.
 *
 * @package NotanAcademy\Security
 * @since   1.1.0
 */

namespace NotanAcademy\Security;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RateLimiter {

	const TRANSIENT_PREFIX = 'notan_rl_';

	/**
	 * Check whether an identifier has remaining quota in a bucket without incrementing.
	 *
	 * @param string $bucket         Logical action bucket (e.g. 'login', 'register', 'otp_request').
	 * @param string $identifier     Identifier (e.g. client IP or user ID).
	 * @param int    $max_attempts   Maximum allowed attempts inside window.
	 * @param int    $window_seconds Window length in seconds.
	 * @return array{allowed: bool, remaining: int, retry_after: int}
	 */
	public function check( $bucket, $identifier, $max_attempts = 10, $window_seconds = 300 ) {
		$max_attempts   = max( 1, absint( $max_attempts ) );
		$window_seconds = max( 10, absint( $window_seconds ) );
		$state          = $this->read_state( $bucket, $identifier, $window_seconds );
		$remaining      = max( 0, $max_attempts - $state['count'] );
		$retry_after    = max( 0, $state['expires_at'] - time() );

		return array(
			'allowed'     => ( $state['count'] < $max_attempts ),
			'remaining'   => $remaining,
			'retry_after' => ( $state['count'] >= $max_attempts ) ? $retry_after : 0,
		);
	}

	/**
	 * Record one hit in the bucket and enforce quota, returning WP_Error (429) if exceeded.
	 *
	 * @param string $bucket         Logical action bucket.
	 * @param string $identifier     Identifier (IP / user key).
	 * @param int    $max_attempts   Max allowed attempts in window.
	 * @param int    $window_seconds Window duration in seconds.
	 * @return array{allowed: bool, remaining: int, retry_after: int}|WP_Error
	 */
	public function hit( $bucket, $identifier, $max_attempts = 10, $window_seconds = 300 ) {
		$max_attempts   = max( 1, absint( $max_attempts ) );
		$window_seconds = max( 10, absint( $window_seconds ) );
		$key            = $this->transient_key( $bucket, $identifier );
		$state          = $this->read_state( $bucket, $identifier, $window_seconds );

		if ( $state['count'] >= $max_attempts ) {
			$retry_after = max( 1, $state['expires_at'] - time() );
			return new WP_Error(
				'notan_rate_limited',
				sprintf( __( 'تعداد درخواست‌های شما بیش از حد مجاز است. لطفاً %d ثانیه دیگر دوباره تلاش کنید.', 'notan-academy' ), $retry_after ),
				array(
					'status'      => 429,
					'retry_after' => $retry_after,
				)
			);
		}

		$state['count']++;
		$ttl = max( 1, $state['expires_at'] - time() );
		set_transient( $key, $state, $ttl );

		return array(
			'allowed'     => true,
			'remaining'   => max( 0, $max_attempts - $state['count'] ),
			'retry_after' => 0,
		);
	}

	/**
	 * Reset a rate-limit bucket (e.g. after successful login).
	 *
	 * @param string $bucket     Action bucket.
	 * @param string $identifier Identifier.
	 * @return bool
	 */
	public function reset( $bucket, $identifier ) {
		return delete_transient( $this->transient_key( $bucket, $identifier ) );
	}

	/**
	 * Resolve client IP address safely (`REMOTE_ADDR`).
	 *
	 * @return string
	 */
	public function get_client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}

	/**
	 * Read or initialize window state.
	 *
	 * @param string $bucket         Bucket.
	 * @param string $identifier     Identifier.
	 * @param int    $window_seconds Window length.
	 * @return array{count: int, expires_at: int}
	 */
	private function read_state( $bucket, $identifier, $window_seconds ) {
		$key   = $this->transient_key( $bucket, $identifier );
		$state = get_transient( $key );
		$now   = time();

		if ( ! is_array( $state ) || empty( $state['expires_at'] ) || (int) $state['expires_at'] <= $now ) {
			return array(
				'count'      => 0,
				'expires_at' => $now + $window_seconds,
			);
		}

		return array(
			'count'      => max( 0, (int) $state['count'] ),
			'expires_at' => (int) $state['expires_at'],
		);
	}

	/**
	 * Build bounded, non-PII transient key.
	 *
	 * @param string $bucket     Bucket name.
	 * @param string $identifier Raw identifier.
	 * @return string
	 */
	private function transient_key( $bucket, $identifier ) {
		$bucket_clean = sanitize_key( (string) $bucket );
		$hash         = substr( hash( 'sha256', $bucket_clean . '|' . (string) $identifier ), 0, 24 );
		return self::TRANSIENT_PREFIX . $bucket_clean . '_' . $hash;
	}
}
