<?php
/**
 * Unit Tests: Phase 2 — People Management (Sports, Athletes, Coaches, Auth, Role Governance)
 *
 * @package NotanAcademy\Tests
 */

use NotanAcademy\Repositories\AthleteRepository;
use NotanAcademy\Repositories\CoachRepository;
use NotanAcademy\Repositories\SportRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\PermissionService;
use NotanAcademy\Security\RateLimiter;
use NotanAcademy\Security\RoleManager;
use NotanAcademy\Services\AthleteService;
use NotanAcademy\Services\AuthService;
use NotanAcademy\Services\CoachService;
use NotanAcademy\Services\SportService;
use NotanAcademy\Services\UserManagementService;
use PHPUnit\Framework\TestCase;

class PeopleManagementTest extends TestCase {

	private $prev_remote_addr = null;

	protected function setUp(): void {
		global $wpdb, $notan_test_store;
		$this->prev_remote_addr              = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : null;
		RoleManager::register_roles_and_caps();
		$notan_test_store['users']           = array();
		$notan_test_store['user_meta']       = array();
		$notan_test_store['options']         = array();
		$notan_test_store['transients']      = array();
		$notan_test_store['current_user_id'] = 0;
		$wpdb->existing_tables               = array();
		$wpdb->reset_spy();
		( new PermissionService() )->flush_cache();
	}

	protected function tearDown(): void {
		if ( null === $this->prev_remote_addr ) {
			unset( $_SERVER['REMOTE_ADDR'] );
		} else {
			$_SERVER['REMOTE_ADDR'] = $this->prev_remote_addr;
		}
	}

	private function make_user( $id, $role_slug ) {
		global $notan_test_store;
		$u        = new WP_User( $id );
		$u->roles = array( $role_slug );
		$notan_test_store['users'][ $id ] = $u;
		return $u;
	}

	public function test_coach_public_directory_strips_private_contact_fields() {
		$service = new CoachService( new CoachRepository(), new PermissionService(), new AuditLogger() );
		$row     = (object) array(
			'id'               => 12,
			'user_id'          => 55,
			'coach_code'       => 'NCH-055',
			'display_name'     => 'مربی نمونه',
			'specialty'        => 'بدنسازی',
			'certifications'   => 'درجه ۱ فدراسیون',
			'bio'              => 'بیوگرافی عمومی مربی',
			'experience_years' => 8,
			'mobile'           => '09121112233',
			'email'            => 'private-coach@example.test',
			'max_athletes'     => 25,
			'status'           => 'active',
			'is_public'        => 1,
		);

		$public = $service->format_coach( $row, false );
		$this->assertArrayNotHasKey( 'mobile', $public );
		$this->assertArrayNotHasKey( 'email', $public );
		$this->assertSame( 'مربی نمونه', $public['display_name'] );

		$private = $service->format_coach( $row, true );
		$this->assertSame( '09121112233', $private['mobile'] );
		$this->assertSame( 'private-coach@example.test', $private['email'] );
	}

	public function test_role_governance_forbids_coach_or_manager_from_escalating_to_administrator() {
		$this->make_user( 10, RoleManager::ROLE_MANAGER );
		$this->make_user( 15, RoleManager::ROLE_COACH );
		$this->make_user( 20, RoleManager::ROLE_ATHLETE );

		$svc = new UserManagementService( new PermissionService(), new AuditLogger() );

		wp_set_current_user( 10 );
		$res = $svc->assign_role_to_user( 20, RoleManager::ROLE_ADMINISTRATOR );
		$this->assertInstanceOf( WP_Error::class, $res );
		$this->assertSame( 'notan_forbidden', $res->get_error_code() );
		$err_data = $res->get_error_data();
		$this->assertSame( 403, $err_data['status'] ?? 0 );
		$this->assertSame( 'role_escalation_blocked', $err_data['reason'] ?? '' );

		$revoke_res = $svc->revoke_role_from_user( 20, RoleManager::ROLE_ADMINISTRATOR );
		$this->assertInstanceOf( WP_Error::class, $revoke_res );
		$this->assertSame( 'notan_forbidden', $revoke_res->get_error_code() );

		wp_set_current_user( 15 );
		$coach_res = $svc->assign_role_to_user( 20, RoleManager::ROLE_ADMINISTRATOR );
		$this->assertInstanceOf( WP_Error::class, $coach_res );
		$this->assertSame( 'notan_forbidden', $coach_res->get_error_code() );
	}

	public function test_auth_registration_validates_mobile_and_password_strength() {
		$perms = new PermissionService();
		$audit = new AuditLogger();
		$auth  = new AuthService(
			new AthleteService( new AthleteRepository(), $perms, $audit ),
			new RateLimiter(),
			$audit
		);

		$bad_mobile = $auth->register_athlete(
			array(
				'full_name' => 'علی رضایی',
				'email'     => 'ali.badmobile@example.test',
				'mobile'    => '12345',
				'password'  => 'StrongPass123',
			)
		);
		$this->assertInstanceOf( WP_Error::class, $bad_mobile );
		$this->assertSame( 'invalid_iran_mobile', $bad_mobile->get_error_code() );

		$weak_pass = $auth->register_athlete(
			array(
				'full_name' => 'علی رضایی',
				'email'     => 'ali.weakpass@example.test',
				'mobile'    => '09123456789',
				'password'  => '12345',
			)
		);
		$this->assertInstanceOf( WP_Error::class, $weak_pass );
		$this->assertSame( 'weak_password', $weak_pass->get_error_code() );
	}

	public function test_auth_registration_persists_birth_date_emergency_and_health_intake() {
		global $wpdb, $notan_test_store;
		$wpdb->existing_tables[] = 'wp_notan_athletes';

		$perms   = new PermissionService();
		$audit   = new AuditLogger();
		$config  = new \NotanAcademy\Services\RegistrationConfigService( $perms, $audit );
		$ath_svc = new AthleteService( new AthleteRepository(), $perms, $audit, $config );
		$auth    = new AuthService( $ath_svc, new RateLimiter(), $audit, null, $config );

		$res = $auth->register_athlete(
			array(
				'first_name'               => 'سروش',
				'last_name'                => 'کاظمی',
				'email'                    => 'soroush.reg@example.test',
				'mobile'                   => '09129998877',
				'password'                 => 'StrongPass123',
				'birth_date'               => '1995-04-12',
				'emergency_contact'        => '09121110000',
				'has_injury_flag'          => '1',
				'injuries'                 => 'کشیدگی زانو',
				'health_profile_submitted' => '1',
				'medical_consent'          => '1',
			)
		);

		$this->assertIsArray( $res );
		$uid = (int) $res['user_id'];
		$this->assertGreaterThan( 0, $uid );
		$this->assertSame( '1995-04-12', $notan_test_store['user_meta'][ $uid ]['_notan_birth_date'] ?? '' );
		$this->assertSame( '09121110000', $notan_test_store['user_meta'][ $uid ]['_notan_emergency_contact'] ?? '' );
		$this->assertSame( 1, (int) ( $notan_test_store['user_meta'][ $uid ]['_notan_medical_consent'] ?? 0 ) );
		$hp = json_decode( (string) ( $notan_test_store['user_meta'][ $uid ]['_notan_health_profile'] ?? '{}' ), true );
		$this->assertTrue( ! empty( $hp['has_injury_flag'] ) );
		$this->assertSame( 'کشیدگی زانو', $hp['injuries'] ?? '' );
	}

	public function test_auth_service_enforces_lockouts_for_registration_login_and_password_reset() {
		global $notan_test_store;

		$perms = new PermissionService();
		$audit = new AuditLogger();
		$auth  = new AuthService(
			new AthleteService( new AthleteRepository(), $perms, $audit ),
			new RateLimiter(),
			$audit
		);

		$user               = $this->make_user( 88, RoleManager::ROLE_ATHLETE );
		$user->user_login   = 'athlete_rl';
		$user->user_email   = 'athlete.rl@example.test';
		$user->user_pass    = 'StrongPass123!';
		$user->display_name = 'ورزشکار تست';

		// 1. Registration rate limit (6 hits per IP).
		$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
		for ( $i = 0; $i < 6; $i++ ) {
			$attempt = $auth->register_athlete(
				array(
					'full_name' => 'تست',
					'email'     => 'bad',
					'mobile'    => '123',
					'password'  => '123',
				)
			);
			$this->assertInstanceOf( WP_Error::class, $attempt );
			$this->assertNotSame( 'notan_rate_limited', $attempt->get_error_code() );
		}
		$reg_locked = $auth->register_athlete(
			array(
				'first_name' => 'امین',
				'last_name'  => 'احمدی',
				'email'      => 'amin.rl@example.test',
				'mobile'     => '09127770011',
				'password'   => 'StrongPass123!',
			)
		);
		$this->assertInstanceOf( WP_Error::class, $reg_locked );
		$this->assertSame( 'notan_rate_limited', $reg_locked->get_error_code() );
		$this->assertSame( 429, $reg_locked->get_error_data()['status'] ?? 0 );

		// Separate IP remains unaffected.
		$_SERVER['REMOTE_ADDR'] = '203.0.113.11';
		$reg_ok = $auth->register_athlete(
			array(
				'first_name' => 'امین',
				'last_name'  => 'احمدی',
				'email'      => 'amin.rl@example.test',
				'mobile'     => '09127770011',
				'password'   => 'StrongPass123!',
			)
		);
		$this->assertIsArray( $reg_ok );

		// 2. Login rate limit: resets account bucket on valid login, blocks on 9th failure across IPs.
		$_SERVER['REMOTE_ADDR'] = '203.0.113.20';
		for ( $i = 0; $i < 5; $i++ ) {
			$fail = $auth->login( 'Athlete.RL@Example.test', 'WrongPass' );
			$this->assertInstanceOf( WP_Error::class, $fail );
			$this->assertSame( 'invalid_credentials', $fail->get_error_code() );
		}
		$ok_login = $auth->login( 'athlete.rl@example.test', 'StrongPass123!' );
		$this->assertInstanceOf( WP_User::class, $ok_login );

		// After reset, 8 failed attempts across rotating IPs are allowed before 9th triggers account lockout.
		for ( $i = 0; $i < 8; $i++ ) {
			$_SERVER['REMOTE_ADDR'] = '203.0.113.' . ( 30 + $i );
			$fail = $auth->login( 0 === $i % 2 ? 'Athlete.RL@Example.test' : 'athlete.rl@example.test', 'WrongPass' );
			$this->assertInstanceOf( WP_Error::class, $fail );
			$this->assertSame( 'invalid_credentials', $fail->get_error_code() );
		}
		$_SERVER['REMOTE_ADDR'] = '203.0.113.39';
		$acct_locked = $auth->login( 'athlete.rl@example.test', 'StrongPass123!' );
		$this->assertInstanceOf( WP_Error::class, $acct_locked );
		$this->assertSame( 'notan_rate_limited', $acct_locked->get_error_code() );
		$this->assertSame( 429, $acct_locked->get_error_data()['status'] ?? 0 );

		// Single IP brute-force across distinct accounts locks out on 9th hit.
		$_SERVER['REMOTE_ADDR'] = '203.0.113.40';
		for ( $i = 0; $i < 8; $i++ ) {
			$fail = $auth->login( 'unknown_' . $i . '@example.test', 'WrongPass' );
			$this->assertInstanceOf( WP_Error::class, $fail );
			$this->assertSame( 'invalid_credentials', $fail->get_error_code() );
		}
		$ip_locked = $auth->login( 'unknown_99@example.test', 'WrongPass' );
		$this->assertInstanceOf( WP_Error::class, $ip_locked );
		$this->assertSame( 'notan_rate_limited', $ip_locked->get_error_code() );
		$this->assertSame( 429, $ip_locked->get_error_data()['status'] ?? 0 );

		// 3. Password reset request rate limit (4 hits per normalized target across IPs).
		for ( $i = 0; $i < 4; $i++ ) {
			$_SERVER['REMOTE_ADDR'] = '203.0.113.' . ( 50 + $i );
			$req = $auth->request_password_reset( 0 === $i % 2 ? 'Athlete.RL@Example.test' : 'athlete.rl@example.test' );
			$this->assertTrue( $req );
		}
		$_SERVER['REMOTE_ADDR'] = '203.0.113.59';
		$reset_req_locked = $auth->request_password_reset( 'athlete.rl@example.test' );
		$this->assertInstanceOf( WP_Error::class, $reset_req_locked );
		$this->assertSame( 'notan_rate_limited', $reset_req_locked->get_error_code() );
		$this->assertSame( 429, $reset_req_locked->get_error_data()['status'] ?? 0 );

		// 4. Password reset completion rate limit (5 hits per normalized target across IPs).
		for ( $i = 0; $i < 5; $i++ ) {
			$_SERVER['REMOTE_ADDR'] = '203.0.113.' . ( 60 + $i );
			$comp = $auth->complete_password_reset( 'Athlete_RL', 'bad-token-' . $i, 'StrongNewPass123!' );
			$this->assertInstanceOf( WP_Error::class, $comp );
			$this->assertNotSame( 'notan_rate_limited', $comp->get_error_code() );
		}
		$_SERVER['REMOTE_ADDR'] = '203.0.113.69';
		$reset_comp_locked = $auth->complete_password_reset( 'athlete_rl', 'bad-token-final', 'StrongNewPass123!' );
		$this->assertInstanceOf( WP_Error::class, $reset_comp_locked );
		$this->assertSame( 'notan_rate_limited', $reset_comp_locked->get_error_code() );
		$this->assertSame( 429, $reset_comp_locked->get_error_data()['status'] ?? 0 );
	}

	public function test_auth_service_enforces_lockouts_for_mobile_and_login_otp_flows() {
		global $notan_test_store;

		$notan_test_store['options'][ Notan_Academy_SMS_Manager::OPTION_SETTINGS ] = array(
			'otp_enabled' => true,
		);

		$perms = new PermissionService();
		$audit = new AuditLogger();
		$sms   = new Notan_Academy_SMS_Manager();
		$auth  = new AuthService(
			new AthleteService( new AthleteRepository(), $perms, $audit ),
			new RateLimiter(),
			$audit,
			$sms
		);

		$user               = $this->make_user( 99, RoleManager::ROLE_ATHLETE );
		$user->user_login   = 'athlete_otp_rl';
		$user->display_name = 'ورزشکار پیامکی';
		update_user_meta( 99, 'billing_phone', '09125556677' );

		// 5. Login OTP send rate limit across phone formatting variants & rotating IPs (max 3).
		$variants = array( '09125556677', '۰۹۱۲۵۵۵۶۶۷۷', '+989125556677' );
		foreach ( $variants as $idx => $variant ) {
			$_SERVER['REMOTE_ADDR'] = '203.0.113.' . ( 70 + $idx );
			$sent = $auth->send_login_otp( $variant );
			$this->assertIsArray( $sent );
			$this->assertTrue( $sent['sent'] );
		}
		$_SERVER['REMOTE_ADDR'] = '203.0.113.79';
		$otp_send_locked = $auth->send_login_otp( '989125556677' );
		$this->assertInstanceOf( WP_Error::class, $otp_send_locked );
		$this->assertSame( 'notan_rate_limited', $otp_send_locked->get_error_code() );
		$this->assertSame( 429, $otp_send_locked->get_error_data()['status'] ?? 0 );

		// Unknown numbers also share normalized rate limits to prevent enumeration (max 3).
		foreach ( array( '09128889900', '۰۹۱۲۸۸۸۹۹۰۰', '+989128889900' ) as $idx => $variant ) {
			$_SERVER['REMOTE_ADDR'] = '203.0.113.' . ( 80 + $idx );
			$miss = $auth->send_login_otp( $variant );
			$this->assertInstanceOf( WP_Error::class, $miss );
			$this->assertSame( 'mobile_not_found', $miss->get_error_code() );
		}
		$_SERVER['REMOTE_ADDR'] = '203.0.113.89';
		$enum_locked = $auth->send_login_otp( '09128889900' );
		$this->assertInstanceOf( WP_Error::class, $enum_locked );
		$this->assertSame( 'notan_rate_limited', $enum_locked->get_error_code() );
		$this->assertSame( 429, $enum_locked->get_error_data()['status'] ?? 0 );

		// 6. Login OTP verify rate limit: valid code resets bucket; 7th failure locks with 429.
		set_transient( 'notan_otp_99', wp_hash( '135790' ), 300 );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.90';
		for ( $i = 0; $i < 3; $i++ ) {
			$bad_otp = $auth->verify_login_otp( $variants[ $i ], '000000' );
			$this->assertInstanceOf( WP_Error::class, $bad_otp );
			$this->assertSame( 'invalid_otp', $bad_otp->get_error_code() );
		}
		$ok_otp = $auth->verify_login_otp( '۰۹۱۲۵۵۵۶۶۷۷', '135790' );
		$this->assertIsArray( $ok_otp );
		$this->assertTrue( $ok_otp['verified'] );

		// After reset, 6 wrong attempts across formatting variants/IPs return invalid_otp, 7th locks out.
		set_transient( 'notan_otp_99', wp_hash( '246810' ), 300 );
		for ( $i = 0; $i < 6; $i++ ) {
			$_SERVER['REMOTE_ADDR'] = '203.0.113.' . ( 100 + $i );
			$bad_otp = $auth->verify_login_otp( $variants[ $i % 3 ], '999999' );
			$this->assertInstanceOf( WP_Error::class, $bad_otp );
			$this->assertSame( 'invalid_otp', $bad_otp->get_error_code() );
		}
		$_SERVER['REMOTE_ADDR'] = '203.0.113.109';
		$otp_verify_locked = $auth->verify_login_otp( '09125556677', '246810' );
		$this->assertInstanceOf( WP_Error::class, $otp_verify_locked );
		$this->assertSame( 'notan_rate_limited', $otp_verify_locked->get_error_code() );
		$this->assertSame( 429, $otp_verify_locked->get_error_data()['status'] ?? 0 );
	}

	public function test_sport_creation_requires_academy_manage_permission() {
		$this->make_user( 30, RoleManager::ROLE_ATHLETE );
		wp_set_current_user( 30 );

		$sports = new SportService( new SportRepository(), new PermissionService(), new AuditLogger() );
		$res    = $sports->create_sport( array( 'name' => 'کراس‌فیت' ) );
		$this->assertInstanceOf( WP_Error::class, $res );
		$this->assertSame( 'notan_forbidden', $res->get_error_code() );
	}
}
