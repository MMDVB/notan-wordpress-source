<?php
/**
 * Unit Tests: Phase 3 — Classes, Enrollments/Waitlist, Training Programs & Coach-Only Attendance
 *
 * @package NotanAcademy\Tests
 */

use NotanAcademy\Database\TransactionManager;
use NotanAcademy\Repositories\AttendanceRepository;
use NotanAcademy\Repositories\ClassRepository;
use NotanAcademy\Repositories\EnrollmentRepository;
use NotanAcademy\Repositories\PaymentRepository;
use NotanAcademy\Repositories\SubscriptionPlanRepository;
use NotanAcademy\Repositories\SubscriptionRepository;
use NotanAcademy\Repositories\TrainingProgramRepository;
use NotanAcademy\Repositories\WaitlistRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\PermissionService;
use NotanAcademy\Security\RoleManager;
use NotanAcademy\Services\AttendanceService;
use NotanAcademy\Services\ClassService;
use NotanAcademy\Services\EnrollmentService;
use NotanAcademy\Services\PaymentService;
use NotanAcademy\Services\SubscriptionPlanService;
use NotanAcademy\Services\SubscriptionService;
use PHPUnit\Framework\TestCase;

class ClassesAndTrainingTest extends TestCase {

	protected function setUp(): void {
		global $wpdb, $notan_test_store;
		RoleManager::register_roles_and_caps();
		$notan_test_store['users']           = array();
		$notan_test_store['options']         = array();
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

	public function test_athlete_is_strictly_blocked_from_recording_inperson_attendance() {
		$this->make_user( 101, RoleManager::ROLE_ATHLETE );
		wp_set_current_user( 101 );

		$perms        = new PermissionService();
		$audit        = new AuditLogger();
		$transactions = new TransactionManager();
		$payments     = new PaymentService( new PaymentRepository(), $perms, $audit );
		$subs         = new SubscriptionService(
			new SubscriptionRepository(),
			new SubscriptionPlanRepository(),
			$payments,
			$transactions,
			$perms,
			$audit
		);
		$this->assertInstanceOf( SubscriptionService::class, $subs );

		$attendance = new AttendanceService(
			new AttendanceRepository(),
			$transactions,
			$perms,
			$audit
		);

		$res = $attendance->record_attendance(
			array(
				'athlete_user_id' => 101,
				'class_id'        => 5,
				'status'          => 'present',
			)
		);

		$this->assertInstanceOf( WP_Error::class, $res );
		$this->assertSame( 'notan_forbidden', $res->get_error_code() );
	}

	public function test_class_creation_rejects_invalid_delivery_type_for_manager() {
		global $wpdb;
		$wpdb->existing_tables = array( 'wp_notan_classes' );
		$this->make_user( 11, RoleManager::ROLE_MANAGER );
		wp_set_current_user( 11 );

		$classes = new ClassService(
			new ClassRepository(),
			new EnrollmentRepository(),
			new PermissionService(),
			new AuditLogger()
		);
		$res     = $classes->create_class(
			array(
				'title'         => 'کلاس تستی',
				'delivery_type' => 'teleport',
			)
		);
		$this->assertInstanceOf( WP_Error::class, $res );
		$this->assertSame( 'invalid_enum_value', $res->get_error_code() );
	}

	public function test_enrollment_fails_when_class_not_found() {
		$this->make_user( 102, RoleManager::ROLE_ATHLETE );
		wp_set_current_user( 102 );

		$enrollment = new EnrollmentService(
			new EnrollmentRepository(),
			new ClassRepository(),
			new WaitlistRepository(),
			new TransactionManager(),
			new PermissionService(),
			new AuditLogger()
		);

		$res = $enrollment->enroll_athlete( 99999, 102 );
		$this->assertInstanceOf( WP_Error::class, $res );
		$this->assertSame( 'class_not_found', $res->get_error_code() );
	}
}
