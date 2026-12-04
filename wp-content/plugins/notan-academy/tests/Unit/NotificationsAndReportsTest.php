<?php
/**
 * Unit Tests: Phase 5 — Settings Atomicity, Notifications & CSV-Safe Reporting
 *
 * @package NotanAcademy\Tests
 */

use NotanAcademy\Repositories\AuditLogRepository;
use NotanAcademy\Repositories\NotificationRepository;
use NotanAcademy\Repositories\PaymentRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\PermissionService;
use NotanAcademy\Security\RoleManager;
use NotanAcademy\Services\NotificationService;
use NotanAcademy\Services\PaymentService;
use NotanAcademy\Services\ReportService;
use NotanAcademy\Services\SettingsService;
use PHPUnit\Framework\TestCase;

class NotificationsAndReportsTest extends TestCase {

	protected function setUp(): void {
		global $wpdb, $notan_test_store;
		RoleManager::register_roles_and_caps();
		$notan_test_store['users']           = array();
		$notan_test_store['options']         = array();
		$notan_test_store['mails']           = array();
		$notan_test_store['current_user_id'] = 0;
		$wpdb->existing_tables               = array();
		$wpdb->reset_spy();
		( new PermissionService() )->flush_cache();
	}

	private function make_user( $id, $role_slug ) {
		global $notan_test_store;
		$u        = new WP_User( $id );
		$u->roles = array( $role_slug );
		$u->user_email = 'user' . $id . '@example.test';
		$notan_test_store['users'][ $id ] = $u;
		return $u;
	}

	public function test_settings_update_is_atomic_and_preserves_prior_config_on_error() {
		$this->make_user( 1, RoleManager::ROLE_ADMINISTRATOR );
		wp_set_current_user( 1 );

		$settings = new SettingsService( new PermissionService(), new AuditLogger() );
		$valid    = $settings->update(
			array(
				'academy_name'        => 'آکادمی قهرمانان نوتان',
				'brand_primary_color' => '#112233',
			)
		);
		$this->assertIsArray( $valid );
		$this->assertSame( 'آکادمی قهرمانان نوتان', $settings->get( 'academy_name' ) );

		// Invalid color + updated name -> MUST reject atomically and keep previous name untouched.
		$err = $settings->update(
			array(
				'academy_name'        => 'نام تغییریافته نامعتبر',
				'brand_primary_color' => 'NOT_A_HEX',
			)
		);
		$this->assertInstanceOf( WP_Error::class, $err );
		$this->assertSame( 'invalid_hex_color', $err->get_error_code() );
		$this->assertSame( 'آکادمی قهرمانان نوتان', $settings->get( 'academy_name' ) );
		$this->assertFalse( $settings->get( 'allow_athlete_self_checkin' ) );
	}

	public function test_report_catalog_contains_all_13_reports_and_neutralizes_csv_formulas() {
		$this->assertCount( 13, ReportService::get_report_catalog() );

		$this->make_user( 1, RoleManager::ROLE_ADMINISTRATOR );
		wp_set_current_user( 1 );

		update_option(
			'notan_academy_payments_fallback',
			array(
				1 => array(
					'id'                  => 1,
					'invoice_ref'         => '=CMD("calc")',
					'user_id'             => 10,
					'amount_toman'        => 500000,
					'payment_method'      => 'manual',
					'status'              => 'paid',
					'paid_at'             => '2026-11-25 10:00:00',
					'created_at'          => '2026-11-25 10:00:00',
				),
			)
		);

		$perms   = new PermissionService();
		$audit   = new AuditLogger();
		$reports = new ReportService(
			$perms,
			new PaymentService( new PaymentRepository(), $perms, $audit ),
			new AuditLogRepository()
		);

		$csv = $reports->export_csv( 'payments_ledger' );
		$this->assertIsString( $csv );
		$this->assertStringStartsWith( "\xEF\xBB\xBF", $csv );
		$this->assertStringContainsString( "\"'=CMD(", $csv );
	}

	public function test_notification_dispatch_respects_email_channel() {
		global $notan_test_store;
		$this->make_user( 50, RoleManager::ROLE_ATHLETE );

		$perms  = new PermissionService();
		$audit  = new AuditLogger();
		$notify = new NotificationService(
			new NotificationRepository(),
			new Notan_Academy_SMS_Manager(),
			new SettingsService( $perms, $audit ),
			$audit
		);

		$notify->dispatch( 50, 'test_event', 'عنوان اعلان', 'متن آزمایشی اعلان', array( 'email' => true, 'sms' => false ) );
		$this->assertNotEmpty( $notan_test_store['mails'] );
		$this->assertSame( 'user50@example.test', $notan_test_store['mails'][0]['to'] );
	}
}
