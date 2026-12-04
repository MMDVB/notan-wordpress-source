<?php
/**
 * Unit Tests: Seven-Role Capability System & Centralized Permission Service
 *
 * @package NotanAcademy\Tests
 */

use NotanAcademy\Security\PermissionService;
use NotanAcademy\Security\RoleManager;
use PHPUnit\Framework\TestCase;

class RolesAndPermissionsTest extends TestCase {

	protected function setUp(): void {
		global $wpdb, $notan_test_store;
		RoleManager::register_roles_and_caps();
		$notan_test_store['current_user_id'] = 0;
		$notan_test_store['users']           = array();
		$wpdb->existing_tables               = array();
		$wpdb->query_var_handler             = null;
		$wpdb->query_row_handler             = null;
		$wpdb->reset_spy();
		( new PermissionService() )->flush_cache();
	}

	protected function tearDown(): void {
		global $wpdb, $notan_test_store;
		$notan_test_store['current_user_id'] = 0;
		$wpdb->existing_tables               = array();
		$wpdb->query_var_handler             = null;
		$wpdb->query_row_handler             = null;
		$wpdb->reset_spy();
		( new PermissionService() )->flush_cache();
	}

	private function register_user( $id, $role_slug ) {
		global $notan_test_store;
		$user        = new WP_User( $id );
		$user->roles = array( $role_slug );
		$notan_test_store['users'][ $id ] = $user;
		return $user;
	}

	public function test_all_seven_roles_are_registered_and_isolated() {
		foreach ( RoleManager::get_all_role_slugs() as $slug ) {
			$this->assertNotNull( get_role( $slug ), "Role {$slug} should be registered" );
			$this->assertTrue(
				RoleManager::is_role_properly_isolated( $slug ),
				"Role {$slug} must satisfy privilege/isolation invariants"
			);
		}

		$admin_role = get_role( RoleManager::ROLE_ADMINISTRATOR );
		$this->assertTrue( $admin_role->has_cap( 'manage_options' ) );
		$this->assertTrue( $admin_role->has_cap( 'notan_run_migrations' ) );
	}

	public function test_athlete_cannot_record_own_attendance() {
		$this->register_user( 101, RoleManager::ROLE_ATHLETE );

		$perms = new PermissionService();
		$this->assertFalse( $perms->can_record_attendance( 101, 1, 1 ) );
		$this->assertTrue( $perms->can_view_athlete( 101, 101 ) );
		$this->assertFalse( $perms->can_view_athlete( 101, 102 ) );
	}

	public function test_role_escalation_is_blocked_for_non_admins() {
		$this->register_user( 201, RoleManager::ROLE_ACADEMY_MANAGER );
		$this->register_user( 1, RoleManager::ROLE_ADMINISTRATOR );

		$perms = new PermissionService();
		$this->assertFalse( $perms->can_assign_role( 201, RoleManager::ROLE_ADMINISTRATOR ) );
		$this->assertFalse( $perms->can_assign_role( 201, RoleManager::ROLE_ACADEMY_MANAGER ) );
		$this->assertTrue( $perms->can_assign_role( 201, RoleManager::ROLE_COACH ) );
		$this->assertTrue( $perms->can_assign_role( 1, RoleManager::ROLE_ACADEMY_MANAGER ) );
	}

	public function test_resolve_user_id_fails_closed_for_zero_and_invalid_values() {
		global $notan_test_store;

		$this->register_user( 1, RoleManager::ROLE_ADMINISTRATOR );
		$this->register_user( 101, RoleManager::ROLE_ATHLETE );
		$notan_test_store['current_user_id'] = 1;

		$perms = new PermissionService();

		$this->assertSame( 0, $perms->resolve_user_id( 0 ) );
		$this->assertSame( 0, $perms->resolve_user_id( '0' ) );
		$this->assertSame( 0, $perms->resolve_user_id( -5 ) );
		$this->assertSame( 0, $perms->resolve_user_id( 'invalid' ) );
		$this->assertSame( 0, $perms->resolve_user_id( false ) );

		$this->assertFalse( $perms->has_cap( 0, 'manage_options' ) );
		$this->assertFalse( $perms->can_view_athlete( 0, 101 ) );
		$this->assertFalse( $perms->can_manage_academy( 0 ) );
		$this->assertFalse( $perms->can_run_migrations( 0 ) );
		$this->assertFalse( $perms->can_manage_subscriptions( 0 ) );
		$this->assertFalse( $perms->can_manage_financials( 0 ) );

		// Explicit null (and default parameters) intentionally resolve to current session user.
		$this->assertSame( 1, $perms->resolve_user_id( null ) );
		$this->assertTrue( $perms->current_user_has_cap( 'manage_options' ) );
		$this->assertTrue( $perms->can_manage_academy() );
		$this->assertTrue( $perms->can_run_migrations() );
	}

	public function test_subscription_and_financial_permissions_across_all_seven_roles() {
		$this->register_user( 1, RoleManager::ROLE_ADMINISTRATOR );
		$this->register_user( 2, RoleManager::ROLE_ACADEMY_MANAGER );
		$this->register_user( 3, RoleManager::ROLE_FINANCIAL_MANAGER );
		$this->register_user( 4, RoleManager::ROLE_COACH );
		$this->register_user( 5, RoleManager::ROLE_ATHLETE );
		$this->register_user( 6, RoleManager::ROLE_RECEPTION );
		$this->register_user( 7, RoleManager::ROLE_CONTENT_MANAGER );

		$perms = new PermissionService();

		$matrix = array(
			1 => array( true, true, true, true, true ),
			2 => array( true, false, false, false, false ), // Academy manager: subscriptions yes, financial money operations NO.
			3 => array( true, true, true, true, true ),
			4 => array( false, false, false, false, false ),
			5 => array( false, false, false, false, false ),
			6 => array( false, false, false, false, false ),
			7 => array( false, false, false, false, false ),
		);

		foreach ( $matrix as $uid => $expected ) {
			$this->assertSame( $expected[0], $perms->can_manage_subscriptions( $uid ), "can_manage_subscriptions mismatch for user {$uid}" );
			$this->assertSame( $expected[1], $perms->can_manage_financials( $uid ), "can_manage_financials mismatch for user {$uid}" );
			$this->assertSame( $expected[2], $perms->can_manage_payments( $uid ), "can_manage_payments mismatch for user {$uid}" );
			$this->assertSame( $expected[3], $perms->can_process_refunds( $uid ), "can_process_refunds mismatch for user {$uid}" );
			$this->assertSame( $expected[4], $perms->can_view_financial_reports( $uid ), "can_view_financial_reports mismatch for user {$uid}" );
		}
	}

	public function test_historical_paused_or_completed_assignments_deny_coach_access() {
		global $wpdb;

		$this->register_user( 50, RoleManager::ROLE_COACH );
		$this->register_user( 101, RoleManager::ROLE_ATHLETE );

		$wpdb->existing_tables = array( 'wp_notan_athlete_assignments' );

		$assignment_status = 'paused';
		$wpdb->query_var_handler = static function ( $sql ) use ( &$assignment_status ) {
			if ( false !== strpos( $sql, 'wp_notan_athlete_assignments' ) ) {
				return ( 'active' === $assignment_status ) ? 50 : 0;
			}
			return null;
		};
		$wpdb->query_row_handler = static function ( $sql ) use ( &$assignment_status ) {
			if ( false !== strpos( $sql, 'wp_notan_athlete_assignments' ) ) {
				return (object) array(
					'user_id'       => 101,
					'coach_user_id' => 50,
					'status'        => $assignment_status,
				);
			}
			return null;
		};

		$perms = new PermissionService();

		// Paused assignment: coach denied across ownership, assignment view, and attendance; athlete retains self-view.
		$this->assertFalse( $perms->is_coach_assigned_to_athlete( 50, 101 ) );
		$this->assertFalse( $perms->can_access_assignment( 50, 10 ) );
		$this->assertFalse( $perms->can_record_attendance( 50, 0, 10 ) );
		$this->assertTrue( $perms->can_access_assignment( 101, 10 ) );

		// Completed assignment: still denied to coach.
		$assignment_status = 'completed';
		$perms->flush_cache();
		$this->assertFalse( $perms->is_coach_assigned_to_athlete( 50, 101 ) );
		$this->assertFalse( $perms->can_access_assignment( 50, 10 ) );
		$this->assertFalse( $perms->can_record_attendance( 50, 0, 10 ) );

		// Active assignment: coach granted access.
		$assignment_status = 'active';
		$perms->flush_cache();
		$this->assertTrue( $perms->is_coach_assigned_to_athlete( 50, 101 ) );
		$this->assertTrue( $perms->can_access_assignment( 50, 10 ) );
		$this->assertTrue( $perms->can_record_attendance( 50, 0, 10 ) );
	}

	public function test_can_edit_athlete_fails_closed_for_unknown_scopes_and_non_self_profile() {
		$this->register_user( 1, RoleManager::ROLE_ADMINISTRATOR );
		$this->register_user( 201, RoleManager::ROLE_ACADEMY_MANAGER );
		$this->register_user( 301, RoleManager::ROLE_RECEPTION );
		$this->register_user( 101, RoleManager::ROLE_ATHLETE );

		$perms = new PermissionService();

		// Unknown or empty scopes fail closed even for administrators.
		$this->assertFalse( $perms->can_edit_athlete( 1, 101, 'bogus_scope' ) );
		$this->assertFalse( $perms->can_edit_athlete( 1, 101, '' ) );
		$this->assertFalse( $perms->can_edit_athlete( 201, 101, 'arbitrary' ) );

		// self_profile is strictly restricted to self.
		$this->assertFalse( $perms->can_edit_athlete( 1, 101, 'self_profile' ) );
		$this->assertFalse( $perms->can_edit_athlete( 201, 101, 'self_profile' ) );
		$this->assertTrue( $perms->can_edit_athlete( 101, 101, 'self_profile' ) );

		// Valid explicit scopes behave per RBAC rules.
		$this->assertTrue( $perms->can_edit_athlete( 301, 101, 'basic' ) );
		$this->assertFalse( $perms->can_edit_athlete( 301, 101, 'medical' ) );
		$this->assertFalse( $perms->can_edit_athlete( 301, 101, 'administrative' ) );
		$this->assertTrue( $perms->can_edit_athlete( 201, 101, 'administrative' ) );
		$this->assertFalse( $perms->can_edit_athlete( 101, 101, 'basic' ) );
	}

	public function test_permission_service_caches_table_existence_per_request() {
		global $wpdb;

		$this->register_user( 50, RoleManager::ROLE_COACH );
		$wpdb->existing_tables = array( 'wp_notan_classes' );
		$wpdb->query_var_handler = static function ( $sql ) {
			return ( false !== strpos( $sql, 'SELECT coach_user_id FROM wp_notan_classes' ) ) ? 50 : null;
		};

		$perms = new PermissionService();
		$perms->flush_cache();
		$wpdb->reset_spy();

		$this->assertTrue( $perms->can_manage_class( 50, 7 ) );
		$this->assertTrue( $perms->can_manage_class( 50, 8 ) );

		$show_tables_count = count(
			array_filter(
				$wpdb->queries,
				static function ( $q ) {
					return false !== strpos( $q, 'SHOW TABLES LIKE' );
				}
			)
		);
		$this->assertSame( 1, $show_tables_count );

		$perms->flush_cache();
		$this->assertTrue( $perms->can_manage_class( 50, 9 ) );

		$show_tables_after_flush = count(
			array_filter(
				$wpdb->queries,
				static function ( $q ) {
					return false !== strpos( $q, 'SHOW TABLES LIKE' );
				}
			)
		);
		$this->assertSame( 2, $show_tables_after_flush );
	}

	public function test_should_route_to_coach_dashboard_precedence_and_admin_policy() {
		$this->register_user( 61, RoleManager::ROLE_ATHLETE );
		$this->register_user( 62, RoleManager::ROLE_COACH );
		$this->register_user(
			63,
			RoleManager::ROLE_COACH,
			array(
				'notan_view_coach_panel'   => true,
				'notan_view_athlete_panel' => true,
			)
		);
		$this->register_user(
			64,
			RoleManager::ROLE_ADMINISTRATOR,
			array(
				'manage_options'           => true,
				'notan_manage_academy'     => true,
				'notan_view_coach_panel'   => true,
				'notan_view_athlete_panel' => true,
			)
		);

		$perms = new PermissionService();

		$this->assertFalse( $perms->should_route_to_coach_dashboard( 0 ) );
		$this->assertFalse( $perms->should_route_to_coach_dashboard( 61 ) );
		$this->assertTrue( $perms->should_route_to_coach_dashboard( 62 ) );
		$this->assertTrue( $perms->should_route_to_coach_dashboard( 63 ) );
		$this->assertFalse( $perms->should_route_to_coach_dashboard( 64 ) );
	}

	public function test_assign_role_to_user_coach_removes_conflicting_athlete_role_for_non_admin() {
		$this->register_user( 201, RoleManager::ROLE_ADMINISTRATOR );
		wp_set_current_user( 201 );

		$target = $this->register_user( 77, RoleManager::ROLE_ATHLETE );
		$target->roles = array( RoleManager::ROLE_ATHLETE );

		$perms = new PermissionService();
		$svc   = new \NotanAcademy\Services\UserManagementService( $perms, new \NotanAcademy\Security\AuditLogger() );
		$res   = $svc->assign_role_to_user( 77, RoleManager::ROLE_COACH );

		$this->assertTrue( $res );
		$this->assertContains( RoleManager::ROLE_COACH, $target->roles );
		$this->assertNotContains( RoleManager::ROLE_ATHLETE, $target->roles );
	}
}
