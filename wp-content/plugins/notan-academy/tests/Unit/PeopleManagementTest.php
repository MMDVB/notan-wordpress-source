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

	protected function setUp(): void {
		global $wpdb, $notan_test_store;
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

	public function test_sport_creation_requires_academy_manage_permission() {
		$this->make_user( 30, RoleManager::ROLE_ATHLETE );
		wp_set_current_user( 30 );

		$sports = new SportService( new SportRepository(), new PermissionService(), new AuditLogger() );
		$res    = $sports->create_sport( array( 'name' => 'کراس‌فیت' ) );
		$this->assertInstanceOf( WP_Error::class, $res );
		$this->assertSame( 'notan_forbidden', $res->get_error_code() );
	}
}
