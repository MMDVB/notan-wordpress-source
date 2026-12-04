<?php
/**
 * Notan Academy — Audit Logger
 *
 * Records important security, role, migration, coach-linking, and administrative events
 * in `wp_notan_audit_logs` once migrated, while scrubbing passwords, API keys, tokens,
 * and sensitive medical data before persistence. Degrades safely (zero SQL errors) if the
 * additive `2.1.0` schema migration has not yet been approved and executed on UAT.
 *
 * @package NotanAcademy\Security
 * @since   1.1.0
 */

namespace NotanAcademy\Security;

use NotanAcademy\Database\BaseRepository;
use Notan_Academy_Schema;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AuditLogger {

	/**
	 * Exact normalized tokens whose presence as a whole word-token indicates sensitive data.
	 * Prevents false-positive redaction of benign keys like `verification_passed` or `author_id`.
	 *
	 * @var string[]
	 */
	const SENSITIVE_KEY_TOKENS = array(
		'password',
		'passwd',
		'user_pass',
		'pass',
		'pwd',
		'secret',
		'secrets',
		'api_key',
		'apikey',
		'token',
		'tokens',
		'auth',
		'authorization',
		'otp',
		'nonce',
		'private_key',
		'secret_key',
		'access_key',
		'credential',
		'credentials',
		'medical',
		'health',
		'diagnosis',
		'diagnoses',
		'injury',
		'injuries',
		'prescription',
		'prescriptions',
		'blood',
		'emergency_contact',
	);

	/**
	 * Unambiguous compound stems matched as substrings within normalized snake_case keys.
	 *
	 * @var string[]
	 */
	const SENSITIVE_COMPOUND_STEMS = array(
		'password',
		'passwd',
		'user_pass',
		'secret',
		'api_key',
		'apikey',
		'private_key',
		'secret_key',
		'access_key',
		'token',
		'nonce',
		'credential',
		'medical',
		'diagnosis',
		'injury',
		'prescription',
		'emergency_contact',
		'blood_type',
		'blood_group',
	);

	/**
	 * Allowed severity levels.
	 *
	 * @var string[]
	 */
	const SEVERITIES = array( 'info', 'notice', 'warning', 'critical' );

	/**
	 * Static per-request cache of audit_logs table existence shared across instances.
	 *
	 * @var bool|null
	 */
	private static $table_ready = null;

	/**
	 * Determine whether `wp_notan_audit_logs` exists in the current database.
	 *
	 * @param bool $refresh Force fresh SHOW TABLES check.
	 * @return bool
	 */
	public function is_table_ready( $refresh = false ) {
		global $wpdb;

		if ( ! $refresh && null !== self::$table_ready ) {
			return self::$table_ready;
		}

		$table             = Notan_Academy_Schema::table( 'audit_logs' );
		self::$table_ready = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table );

		return self::$table_ready;
	}

	/**
	 * Reset shared table readiness cache (e.g. immediately after approved 2.1.0 migration).
	 *
	 * @return void
	 */
	public function reset_cache() {
		self::$table_ready = null;
		BaseRepository::flush_table_cache();
	}

	/**
	 * Write a sanitized audit record.
	 *
	 * @param string               $action        Canonical action key (e.g. 'coach_linked', 'sms_settings_updated').
	 * @param string               $target_type   Entity type (e.g. 'coach', 'athlete', 'migration', 'settings').
	 * @param int|string           $target_id     Entity identifier.
	 * @param array<string, mixed> $metadata      Non-sensitive structured context (automatically scrubbed).
	 * @param int|null             $actor_user_id Explicit actor user ID (null = current user).
	 * @param string               $severity      One of info, notice, warning, critical.
	 * @return int|false Inserted audit row ID, or false when table is pending approval / unavailable.
	 */
	public function log( $action, $target_type = '', $target_id = 0, array $metadata = array(), $actor_user_id = null, $severity = 'info' ) {
		global $wpdb;

		$action_clean = sanitize_key( (string) $action );
		if ( '' === $action_clean ) {
			return false;
		}

		$actor_id = ( null === $actor_user_id ) ? get_current_user_id() : absint( $actor_user_id );
		$role     = $this->resolve_primary_role( $actor_id );
		$severity = in_array( $severity, self::SEVERITIES, true ) ? $severity : 'info';

		$clean_meta = $this->sanitize_metadata( $metadata );
		$meta_json  = ! empty( $clean_meta ) ? (string) wp_json_encode( $clean_meta, JSON_UNESCAPED_UNICODE ) : null;
		if ( null !== $meta_json && strlen( $meta_json ) > 16000 ) {
			$meta_json = substr( $meta_json, 0, 16000 );
		}

		$entry = array(
			'actor_user_id' => $actor_id,
			'actor_role'    => sanitize_key( $role ),
			'action'        => $action_clean,
			'target_type'   => sanitize_key( (string) $target_type ),
			'target_id'     => sanitize_text_field( (string) $target_id ),
			'severity'      => $severity,
			'metadata_json' => $meta_json,
			'ip_address'    => $this->get_sanitized_ip(),
			'user_agent'    => $this->get_sanitized_user_agent(),
			'created_at'    => current_time( 'mysql' ),
		);

		if ( ! $this->is_table_ready() ) {
			/**
			 * Fires when an audit event occurs before the optional `wp_notan_audit_logs` table migration is approved.
			 *
			 * @param array<string, mixed> $entry Sanitized audit payload.
			 */
			do_action( 'notan_academy_audit_pending_table', $entry );
			return false;
		}

		$table    = Notan_Academy_Schema::table( 'audit_logs' );
		$inserted = $wpdb->insert(
			$table,
			$entry,
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return false;
		}

		$insert_id = (int) $wpdb->insert_id;
		do_action( 'notan_academy_audit_logged', $insert_id, $entry );
		return $insert_id;
	}

	/**
	 * Query recent audit logs safely with optional filters.
	 *
	 * @param array<string, mixed> $args Optional filters (`action`, `actor_user_id`, `severity`, `limit`, `offset`).
	 * @return array<int, object>
	 */
	public function query_logs( array $args = array() ) {
		global $wpdb;

		if ( ! $this->is_table_ready() ) {
			return array();
		}

		$table  = Notan_Academy_Schema::table( 'audit_logs' );
		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['action'] ) ) {
			$where[]  = 'action = %s';
			$params[] = sanitize_key( (string) $args['action'] );
		}
		if ( ! empty( $args['actor_user_id'] ) ) {
			$where[]  = 'actor_user_id = %d';
			$params[] = absint( $args['actor_user_id'] );
		}
		if ( ! empty( $args['severity'] ) && in_array( $args['severity'], self::SEVERITIES, true ) ) {
			$where[]  = 'severity = %s';
			$params[] = (string) $args['severity'];
		}

		$limit  = isset( $args['limit'] ) ? max( 1, min( 200, absint( $args['limit'] ) ) ) : 50;
		$offset = isset( $args['offset'] ) ? max( 0, absint( $args['offset'] ) ) : 0;

		$where_sql = implode( ' AND ', $where );
		$sql       = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$params[]  = $limit;
		$params[]  = $offset;

		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Recursively scrub passwords, tokens, API keys, and sensitive medical keys from metadata.
	 *
	 * @param array<string|int, mixed> $data Raw metadata array.
	 * @return array<string|int, mixed>
	 */
	public function sanitize_metadata( array $data ) {
		$clean = array();
		foreach ( $data as $key => $value ) {
			$key_str = (string) $key;

			if ( $this->is_sensitive_key( $key_str ) ) {
				$clean[ $key_str ] = '[REDACTED]';
				continue;
			}

			if ( is_array( $value ) ) {
				$clean[ $key_str ] = $this->sanitize_metadata( $value );
			} elseif ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || null === $value ) {
				$clean[ $key_str ] = $value;
			} elseif ( is_scalar( $value ) ) {
				$clean[ $key_str ] = sanitize_text_field( (string) $value );
			}
		}
		return $clean;
	}

	/**
	 * Check whether a metadata key represents a sensitive/secret/medical field
	 * using camelCase-aware tokenization plus unambiguous compound stems.
	 *
	 * @param string $raw_key Metadata key name.
	 * @return bool
	 */
	private function is_sensitive_key( $raw_key ) {
		$snake      = (string) preg_replace( '/([a-z0-9])([A-Z])/', '$1_$2', (string) $raw_key );
		$normalized = trim( (string) preg_replace( '/[^a-z0-9]+/', '_', strtolower( $snake ) ), '_' );
		if ( '' === $normalized ) {
			return false;
		}

		if ( in_array( $normalized, self::SENSITIVE_KEY_TOKENS, true ) ) {
			return true;
		}

		$tokens = explode( '_', $normalized );
		foreach ( $tokens as $token ) {
			if ( in_array( $token, self::SENSITIVE_KEY_TOKENS, true ) ) {
				return true;
			}
		}

		foreach ( self::SENSITIVE_COMPOUND_STEMS as $stem ) {
			if ( false !== strpos( $normalized, $stem ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Resolve primary role label for actor.
	 *
	 * @param int $actor_id Actor user ID.
	 * @return string
	 */
	private function resolve_primary_role( $actor_id ) {
		if ( $actor_id <= 0 ) {
			return ( defined( 'WP_CLI' ) && WP_CLI ) ? 'wp_cli' : 'system';
		}
		$user = get_userdata( $actor_id );
		if ( ! ( $user instanceof WP_User ) || empty( $user->roles ) ) {
			return 'unknown';
		}
		$roles = array_values( (array) $user->roles );
		return (string) $roles[0];
	}

	/**
	 * Extract sanitized IP address without trusting arbitrary spoofed headers.
	 *
	 * @return string
	 */
	private function get_sanitized_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Extract truncated, sanitized User-Agent string.
	 *
	 * @return string
	 */
	private function get_sanitized_user_agent() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return substr( $ua, 0, 250 );
	}
}
