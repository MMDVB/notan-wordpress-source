<?php
/**
 * Unit Tests: Phase 4 — Subscription Plans, Lifecycle, Payments, Refunds & WC Idempotency
 *
 * @package NotanAcademy\Tests
 */

use NotanAcademy\Database\TransactionManager;
use NotanAcademy\Repositories\PaymentRepository;
use NotanAcademy\Repositories\SubscriptionPlanRepository;
use NotanAcademy\Repositories\SubscriptionRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\PermissionService;
use NotanAcademy\Security\RoleManager;
use NotanAcademy\Services\PaymentService;
use NotanAcademy\Services\SubscriptionPlanService;
use NotanAcademy\Services\SubscriptionService;
use PHPUnit\Framework\TestCase;

class SubscriptionsAndFinanceTest extends TestCase {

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

	public function test_plan_service_supports_all_nine_plan_types_and_target_eligibility() {
		$perms = new PermissionService();
		$audit = new AuditLogger();
		$plans = new SubscriptionPlanService( new SubscriptionPlanRepository(), $perms, $audit );

		$this->assertCount( 9, SubscriptionPlanService::ALLOWED_TYPES );

		$plan = array(
			'plan_type'      => 'single_class',
			'target_ids'     => array( 15, 22 ),
			'scope_sport_id' => 0,
		);
		$this->assertTrue( $plans->is_plan_eligible_for_target( $plan, 15, 0 ) );
		$this->assertFalse( $plans->is_plan_eligible_for_target( $plan, 99, 0 ) );

		$sport_plan = array(
			'plan_type'      => 'category_bundle',
			'target_ids'     => array(),
			'scope_sport_id' => 7,
		);
		$this->assertTrue( $plans->is_plan_eligible_for_target( $sport_plan, 0, 7 ) );
		$this->assertFalse( $plans->is_plan_eligible_for_target( $sport_plan, 0, 8 ) );
	}

	public function test_subscription_manager_cannot_process_refunds_but_financial_manager_can_reach_validation() {
		$this->make_user( 41, RoleManager::ROLE_SUBSCRIPTION_MANAGER );
		$this->make_user( 42, RoleManager::ROLE_FINANCIAL_MANAGER );

		$perms    = new PermissionService();
		$audit    = new AuditLogger();
		$payments = new PaymentService( new PaymentRepository(), $perms, $audit );

		wp_set_current_user( 41 );
		$denied = $payments->process_refund( 1, 100000, 'test' );
		$this->assertInstanceOf( WP_Error::class, $denied );
		$this->assertSame( 'notan_forbidden', $denied->get_error_code() );

		wp_set_current_user( 42 );
		$allowed_lookup = $payments->process_refund( 9999, 100000, 'test' );
		$this->assertInstanceOf( WP_Error::class, $allowed_lookup );
		$this->assertSame( 'payment_not_found', $allowed_lookup->get_error_code() );
	}

	public function test_net_revenue_formula_computes_exact_amount() {
		global $wpdb;
		$perms = new PermissionService();
		$audit = new AuditLogger();
		$repo  = new PaymentRepository();
		$svc   = new PaymentService( $repo, $perms, $audit );

		// Using option fallback store on PaymentRepository when table does not exist.
		update_option(
			'notan_academy_payments_fallback',
			array(
				1 => array(
					'id'                  => 1,
					'status'              => 'paid',
					'amount_toman'        => 1000000,
					'discount_toman'      => 100000,
					'tax_toman'           => 90000,
					'refund_amount_toman' => 50000,
					'created_at'          => '2026-11-20 10:00:00',
				),
				2 => array(
					'id'                  => 2,
					'status'              => 'cancelled',
					'amount_toman'        => 200000,
					'discount_toman'      => 0,
					'tax_toman'           => 0,
					'refund_amount_toman' => 0,
					'created_at'          => '2026-11-21 10:00:00',
				),
				3 => array(
					'id'                  => 3,
					'status'              => 'failed',
					'amount_toman'        => 500000,
					'discount_toman'      => 0,
					'tax_toman'           => 0,
					'refund_amount_toman' => 0,
					'created_at'          => '2026-11-22 10:00:00',
				),
			)
		);

		$summary = $svc->calculate_financial_summary();
		// gross = 1,200,000; discounts = 100,000; tax = 90,000; refunds = 50,000; cancelled = 200,000; failed excluded
		// net = 1,200,000 - 100,000 + 90,000 - 50,000 - 200,000 = 940,000
		$this->assertSame( 940000, $summary['net_revenue_toman'] );
		$this->assertSame( 2, $summary['transactions_count'] );
	}
}
