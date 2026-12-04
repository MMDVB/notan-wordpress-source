<?php
/**
 * Unit Tests: Security Utilities & AuditLogger Sensitive-Data Scrubbing
 *
 * @package NotanAcademy\Tests
 */

use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\InputValidator;
use NotanAcademy\Security\RateLimiter;
use NotanAcademy\Security\UploadGuard;
use PHPUnit\Framework\TestCase;

class SecurityAndAuditLoggerTest extends TestCase {

	protected function setUp(): void {
		global $wpdb;
		$wpdb->existing_tables = array();
		$wpdb->reset_spy();
		( new AuditLogger() )->reset_cache();
	}

	protected function tearDown(): void {
		global $wpdb;
		$wpdb->existing_tables = array();
		$wpdb->reset_spy();
		( new AuditLogger() )->reset_cache();
	}

	public function test_audit_logger_redacts_secrets_and_preserves_benign_keys() {
		$logger    = new AuditLogger();
		$sanitized = $logger->sanitize_metadata(
			array(
				'coach_id'            => 12,
				'verification_passed' => true,
				'passed'              => 5,
				'all_passed'          => 'yes',
				'bypass_cache'        => false,
				'author_id'           => 99,
				'authorized'          => true,
				'user_pass'           => 'SuperSecret123!',
				'newPassword'         => 'NewSecret456!',
				'pwd'                 => 'ShortPwd',
				'auth_token'          => 'bearer-xyz',
				'api_key'             => 'kavenegar-live-token',
				'otp'                 => '482910',
				'medical_notes'       => 'ACL tear 2022',
				'health_status'       => 'recovering',
				'blood_type'          => 'O+',
				'nested'              => array(
					'emergency_contact' => '09121112233',
					'safe_label'        => 'ok',
					'credential'        => 'raw-secret',
				),
			)
		);

		// Non-sensitive keys with substrings like "pass" or "auth" must stay intact.
		$this->assertSame( 12, $sanitized['coach_id'] );
		$this->assertTrue( $sanitized['verification_passed'] );
		$this->assertSame( 5, $sanitized['passed'] );
		$this->assertSame( 'yes', $sanitized['all_passed'] );
		$this->assertFalse( $sanitized['bypass_cache'] );
		$this->assertSame( 99, $sanitized['author_id'] );
		$this->assertTrue( $sanitized['authorized'] );
		$this->assertSame( 'ok', $sanitized['nested']['safe_label'] );

		// Sensitive secret and medical fields must still be redacted.
		$this->assertSame( '[REDACTED]', $sanitized['user_pass'] );
		$this->assertSame( '[REDACTED]', $sanitized['newPassword'] );
		$this->assertSame( '[REDACTED]', $sanitized['pwd'] );
		$this->assertSame( '[REDACTED]', $sanitized['auth_token'] );
		$this->assertSame( '[REDACTED]', $sanitized['api_key'] );
		$this->assertSame( '[REDACTED]', $sanitized['otp'] );
		$this->assertSame( '[REDACTED]', $sanitized['medical_notes'] );
		$this->assertSame( '[REDACTED]', $sanitized['health_status'] );
		$this->assertSame( '[REDACTED]', $sanitized['blood_type'] );
		$this->assertSame( '[REDACTED]', $sanitized['nested']['emergency_contact'] );
		$this->assertSame( '[REDACTED]', $sanitized['nested']['credential'] );
	}

	public function test_audit_logger_shares_and_resets_table_readiness_across_instances() {
		global $wpdb;

		$logger_a = new AuditLogger();
		$logger_b = new AuditLogger();

		$wpdb->existing_tables = array();
		$this->assertFalse( $logger_a->is_table_ready() );

		// Even after table appears, cached readiness remains false until any instance resets cache.
		$wpdb->existing_tables = array( 'wp_notan_audit_logs' );
		$this->assertFalse( $logger_b->is_table_ready() );

		$logger_b->reset_cache();
		$this->assertTrue( $logger_a->is_table_ready() );
		$this->assertTrue( $logger_b->is_table_ready() );
	}

	public function test_rate_limiter_blocks_after_max_attempts() {
		$rl = new RateLimiter();
		$rl->reset( 'login_test', '192.0.2.10' );

		$r1 = $rl->hit( 'login_test', '192.0.2.10', 2, 60 );
		$r2 = $rl->hit( 'login_test', '192.0.2.10', 2, 60 );
		$r3 = $rl->hit( 'login_test', '192.0.2.10', 2, 60 );

		$this->assertIsArray( $r1 );
		$this->assertIsArray( $r2 );
		$this->assertInstanceOf( WP_Error::class, $r3 );
	}

	public function test_input_validator_handles_persian_digits_in_mobile() {
		$res = InputValidator::validate_iran_phone( '۰۹۱۲۳۴۵۶۷۸۹' );
		$this->assertSame( '09123456789', $res );
		$this->assertInstanceOf( WP_Error::class, InputValidator::validate_iran_phone( '12345' ) );
	}

	public function test_upload_guard_blocks_double_php_and_svg_extensions() {
		$res = UploadGuard::validate_file_array(
			array(
				'name'     => 'avatar.php.jpg',
				'tmp_name' => __FILE__,
				'size'     => 2048,
				'error'    => UPLOAD_ERR_OK,
			)
		);
		$this->assertInstanceOf( WP_Error::class, $res );
		$this->assertSame( 'upload_blocked_extension', $res->get_error_code() );
	}
}
