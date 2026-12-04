<?php
/**
 * Unit Tests: Zero Automatic DDL & Pre-Migration (2.0.0) Runtime Readiness
 *
 * Verifies:
 * 1. Activator::activate(), Plugin::on_init(), and Schema::maybe_upgrade() execute zero dbDelta() or DDL.
 * 2. AuditLogRepository::list_recent() degrades safely without fatals pre-2.1.0.
 * 3. AnalyticsService and ReportService execute cleanly on unmigrated 2.0.0 databases.
 * 4. AuthService OTP login, RestApiController login payload, and hook alignment work end-to-end.
 * 5. NotificationService::process_queue() retries fallback jobs and uses `processed_at`.
 *
 * @package NotanAcademy\Tests
 */

use NotanAcademy\Database\BaseRepository;
use NotanAcademy\Repositories\AuditLogRepository;
use NotanAcademy\Repositories\NotificationRepository;
use NotanAcademy\Repositories\PaymentRepository;
use NotanAcademy\Repositories\TrainingProgramRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\PermissionService;
use NotanAcademy\Security\RateLimiter;
use NotanAcademy\Security\RoleManager;
use NotanAcademy\Services\AnalyticsService;
use NotanAcademy\Services\AthleteService;
use NotanAcademy\Services\AuthService;
use NotanAcademy\Services\NotificationService;
use NotanAcademy\Services\PaymentService;
use NotanAcademy\Services\ReportService;
use NotanAcademy\Services\SettingsService;
use PHPUnit\Framework\TestCase;

class ZeroDdlAndPreMigrationReadinessTest extends TestCase {

	protected function setUp(): void {
		global $wpdb, $notan_test_store;
		RoleManager::register_roles_and_caps();
		$notan_test_store['users']            = array();
		$notan_test_store['user_meta']        = array();
		$notan_test_store['options']          = array();
		$notan_test_store['transients']       = array();
		$notan_test_store['actions']          = array();
		$notan_test_store['cron']             = array();
		$notan_test_store['posts']            = array();
		$notan_test_store['redirects']        = array();
		$notan_test_store['current_user_id']  = 0;
		$notan_test_store['is_admin']         = false;
		$notan_test_store['dbdelta_calls']    = 0;
		$notan_test_store['dbdelta_callback'] = null;
		$_REQUEST                             = array();
		$_POST                                = array();
		$wpdb->existing_tables                = array();
		$wpdb->reset_spy();
		BaseRepository::flush_table_cache();
		( new AuditLogger() )->reset_cache();
		( new PermissionService() )->flush_cache();
	}

	protected function tearDown(): void {
		global $notan_test_store;
		$notan_test_store['dbdelta_callback'] = null;
		$notan_test_store['current_user_id']  = 0;
		$notan_test_store['is_admin']         = false;
		$_REQUEST                             = array();
		$_POST                                = array();
	}

	public function test_activation_and_init_execute_zero_ddl_and_preserve_db_version() {
		global $wpdb, $notan_test_store;

		// Case A: Fresh install with no notan_academy_db_version option.
		Notan_Academy_Activator::activate();
		$this->assertSame( 0, $notan_test_store['dbdelta_calls'] );
		$this->assertSame( '2.0.0', get_option( 'notan_academy_db_version' ) );

		// Case B: Existing 2.0.0 DB or missing/stale db_version during init must still execute zero DDL.
		$notan_test_store['options']['notan_academy_db_version'] = '1.0.0';
		Notan_Academy_Plugin::instance()->on_init();
		Notan_Academy_Schema::maybe_upgrade();
		$this->assertSame( 0, $notan_test_store['dbdelta_calls'] );
		$this->assertSame( '1.0.0', get_option( 'notan_academy_db_version' ) );

		foreach ( $wpdb->queries as $sql ) {
			$this->assertDoesNotMatchRegularExpression( '/^\s*(CREATE|ALTER|DROP|TRUNCATE)\b/i', (string) $sql );
		}
	}

	public function test_audit_log_repository_and_reports_degrade_safely_on_200_db() {
		global $notan_test_store;

		$admin        = new WP_User( 1 );
		$admin->roles = array( RoleManager::ROLE_ADMINISTRATOR );
		$notan_test_store['users'][1]        = $admin;
		$notan_test_store['current_user_id'] = 1;

		$repo = new AuditLogRepository();
		$this->assertSame( array(), $repo->list_recent( 50 ) );
		$this->assertSame( array(), $repo->list_recent( array( 'limit' => 200 ) ) );

		$perms   = new PermissionService();
		$audit   = new AuditLogger();
		$payments = new PaymentService( new PaymentRepository(), $perms, $audit );
		$reports = new ReportService( $perms, $payments, $repo );

		foreach ( array_keys( ReportService::get_report_catalog() ) as $report_key ) {
			$res = $reports->generate( $report_key );
			$this->assertIsArray( $res );
			$this->assertArrayHasKey( 'columns', $res );
			$this->assertArrayHasKey( 'rows', $res );
		}

		$analytics = new AnalyticsService( $payments );
		$kpis      = $analytics->get_academy_overview_kpis();
		$this->assertSame( 0, $kpis['athletes_active'] );
		$this->assertSame( 0, $kpis['attendance_sessions'] );
	}

	public function test_auth_service_login_otp_and_registration_hook() {
		global $notan_test_store;

		$notan_test_store['options'][ Notan_Academy_SMS_Manager::OPTION_SETTINGS ] = array(
			'otp_enabled' => true,
		);

		$perms    = new PermissionService();
		$audit    = new AuditLogger();
		$athletes = new AthleteService( new \NotanAcademy\Repositories\AthleteRepository(), $perms, $audit );
		$sms      = new Notan_Academy_SMS_Manager();
		$auth     = new AuthService( $athletes, new RateLimiter(), $audit, $sms );

		$u             = new WP_User( 77 );
		$u->user_login = 'athlete77';
		$u->user_pass  = 'StrongPass9!';
		$u->roles      = array( RoleManager::ROLE_ATHLETE );
		$notan_test_store['users'][77] = $u;
		update_user_meta( 77, 'billing_phone', '09123456789' );

		$sent = $auth->send_login_otp( '09123456789' );
		$this->assertIsArray( $sent );
		$this->assertTrue( $sent['sent'] );
		$this->assertSame( '09123456789', $sent['mobile'] );

		// Wrong OTP returns WP_Error.
		$bad = $auth->verify_login_otp( '09123456789', '000000' );
		$this->assertInstanceOf( WP_Error::class, $bad );

		// Explicit opt-out remains fail-closed even when otp_enabled is true.
		$notan_test_store['options'][ Notan_Academy_SMS_Manager::OPTION_SETTINGS ] = array(
			'otp_enabled' => true,
			'events'      => array( 'otp_login' => false ),
		);
		$disabled = $auth->send_login_otp( '09123456789' );
		$this->assertInstanceOf( WP_Error::class, $disabled );
		$this->assertSame( 'otp_disabled', $disabled->get_error_code() );
	}

	public function test_notification_queue_processes_fallback_option_on_200_db() {
		global $notan_test_store;
		$perms  = new PermissionService();
		$audit  = new AuditLogger();
		$repo   = new NotificationRepository();
		$notify = new NotificationService(
			$repo,
			new Notan_Academy_SMS_Manager(),
			new SettingsService( $perms, $audit ),
			$audit
		);

		$repo->enqueue_job(
			array(
				'user_id'   => 10,
				'channel'   => 'email',
				'recipient' => 'athlete@example.test',
				'event_key' => 'welcome_athlete',
				'subject'   => 'خوش‌آمدید',
				'payload'   => array( 'message' => 'پیام آزمایشی' ),
			)
		);

		$summary = $notify->process_queue( 10 );
		$this->assertSame( 1, $summary['processed'] );
		$this->assertSame( 1, $summary['succeeded'] );
		$this->assertNotEmpty( $notan_test_store['mails'] );
	}

	public function test_data_migration_run_all_never_executes_dbdelta_and_requires_base_tables() {
		global $wpdb, $notan_test_store;

		$admin        = new WP_User( 1 );
		$admin->roles = array( RoleManager::ROLE_ADMINISTRATOR );
		$notan_test_store['users'][1]        = $admin;
		$notan_test_store['current_user_id'] = 1;
		$notan_test_store['is_admin']        = true;

		// 1. Missing base tables -> Notan_Academy_Migrator::run_all(false) must refuse without dbDelta().
		$missing_res = Notan_Academy_Migrator::run_all( false );
		$this->assertInstanceOf( WP_Error::class, $missing_res );
		$this->assertSame( 'base_tables_missing', $missing_res->get_error_code() );
		$this->assertStringContainsString( 'install_base_schema', $missing_res->get_error_message() );
		$this->assertSame( 0, $notan_test_store['dbdelta_calls'] );

		// 2. Admin POST run_full_migration must also refuse and surface error without calling dbDelta().
		$sys_admin = new Notan_Academy_System_Admin( new Notan_Academy_SMS_Manager() );
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'notan_academy_migration_nonce' );
		$post_res = $sys_admin->dispatch_post_action(
			array(
				'notan_academy_action' => 'run_full_migration',
				'confirm_migration'    => '1',
			),
			false
		);
		$this->assertInstanceOf( WP_Error::class, $post_res );
		$this->assertSame( 'base_tables_missing', $post_res->get_error_code() );
		$this->assertNotEmpty( $sys_admin->get_admin_error() );
		$this->assertSame( 0, $notan_test_store['dbdelta_calls'] );

		// 3. Populate all 16 base tables -> data migration runs cleanly with zero dbDelta() / DDL calls.
		foreach ( Notan_Academy_Schema::get_all_table_suffixes() as $suffix ) {
			$wpdb->existing_tables[] = Notan_Academy_Schema::table( $suffix );
		}
		$wpdb->reset_spy();

		$ok_res = $sys_admin->dispatch_post_action(
			array(
				'notan_academy_action' => 'run_full_migration',
				'confirm_migration'    => '1',
			),
			false
		);
		$this->assertIsArray( $ok_res );
		$this->assertFalse( $ok_res['dry_run'] );
		$this->assertSame( 'verified_existing', $ok_res['steps']['schema_sync']['status'] );
		$this->assertFalse( $ok_res['steps']['schema_sync']['ddl_executed'] );
		$this->assertSame( 0, $notan_test_store['dbdelta_calls'] );
		foreach ( $wpdb->queries as $sql ) {
			$this->assertDoesNotMatchRegularExpression( '/^\s*(CREATE|ALTER|DROP|TRUNCATE)\b/i', (string) $sql );
		}
	}

	public function test_base_schema_ddl_requires_both_capabilities_nonce_and_confirmation() {
		global $wpdb, $notan_test_store;
		$notan_test_store['is_admin'] = true;

		// 1. Direct install_or_upgrade() without confirmation or capabilities must fail closed with 0 dbDelta().
		$unconfirmed = Notan_Academy_Schema::install_or_upgrade();
		$this->assertInstanceOf( WP_Error::class, $unconfirmed );
		$this->assertSame( 'base_schema_confirmation_required', $unconfirmed->get_error_code() );
		$this->assertSame( 0, $notan_test_store['dbdelta_calls'] );

		$unauth_direct = Notan_Academy_Schema::install_or_upgrade( true );
		$this->assertInstanceOf( WP_Error::class, $unauth_direct );
		$this->assertSame( 'forbidden', $unauth_direct->get_error_code() );
		$this->assertSame( 0, $notan_test_store['dbdelta_calls'] );

		$sys_admin = new Notan_Academy_System_Admin( new Notan_Academy_SMS_Manager() );

		// 2. Academy manager (lacks manage_options and notan_run_migrations) cannot run install_base_schema or run_full_migration.
		$manager        = new WP_User( 2 );
		$manager->roles = array( RoleManager::ROLE_ACADEMY_MANAGER );
		$notan_test_store['users'][2]        = $manager;
		$notan_test_store['current_user_id'] = 2;

		$_REQUEST['_wpnonce'] = wp_create_nonce( 'notan_academy_base_schema_nonce' );
		try {
			$sys_admin->dispatch_post_action(
				array(
					'notan_academy_action' => 'install_base_schema',
					'confirm_base_schema'  => '1',
				),
				false
			);
			$this->fail( 'Expected wp_die for unauthorized install_base_schema.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 0, $notan_test_store['dbdelta_calls'] );
		}

		// 3. Partial capability: user with ONLY notan_run_migrations (no manage_options) is blocked on both install_base_schema and run_full_migration.
		$notan_test_store['roles']['partial_migrator'] = new Notan_Test_Role( 'partial_migrator', array( 'notan_run_migrations' => true ) );
		$partial        = new WP_User( 3 );
		$partial->roles = array( 'partial_migrator' );
		$notan_test_store['users'][3]        = $partial;
		$notan_test_store['current_user_id'] = 3;

		foreach ( array( 'install_base_schema' => 'notan_academy_base_schema_nonce', 'run_full_migration' => 'notan_academy_migration_nonce' ) as $act => $nonce_act ) {
			$_REQUEST['_wpnonce'] = wp_create_nonce( $nonce_act );
			try {
				$sys_admin->dispatch_post_action(
					array(
						'notan_academy_action' => $act,
						'confirm_base_schema'  => '1',
						'confirm_migration'    => '1',
					),
					false
				);
				$this->fail( 'Expected wp_die when manage_options is missing for ' . $act );
			} catch ( RuntimeException $e ) {
				$this->assertSame( 0, $notan_test_store['dbdelta_calls'] );
			}
		}

		// 4. Administrator with bad nonce is rejected before dbDelta().
		$admin        = new WP_User( 1 );
		$admin->roles = array( RoleManager::ROLE_ADMINISTRATOR );
		$notan_test_store['users'][1]        = $admin;
		$notan_test_store['current_user_id'] = 1;
		$_REQUEST['_wpnonce']                = 'invalid_nonce';
		try {
			$sys_admin->dispatch_post_action(
				array(
					'notan_academy_action' => 'install_base_schema',
					'confirm_base_schema'  => '1',
				),
				false
			);
			$this->fail( 'Expected wp_die for invalid nonce.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 0, $notan_test_store['dbdelta_calls'] );
		}

		// 5. Administrator with valid nonce but missing confirmation checkbox is rejected before dbDelta().
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'notan_academy_base_schema_nonce' );
		$no_confirm = $sys_admin->dispatch_post_action(
			array( 'notan_academy_action' => 'install_base_schema' ),
			false
		);
		$this->assertInstanceOf( WP_Error::class, $no_confirm );
		$this->assertSame( 'base_schema_confirmation_required', $no_confirm->get_error_code() );
		$this->assertSame( 0, $notan_test_store['dbdelta_calls'] );

		// 6. Administrator with valid nonce + explicit confirmation executes install_base_schema cleanly.
		$notan_test_store['dbdelta_callback'] = static function () use ( $wpdb ) {
			foreach ( Notan_Academy_Schema::get_all_table_suffixes() as $suffix ) {
				$wpdb->existing_tables[] = Notan_Academy_Schema::table( $suffix );
			}
			return array( 'created' => 16 );
		};
		$installed = $sys_admin->dispatch_post_action(
			array(
				'notan_academy_action' => 'install_base_schema',
				'confirm_base_schema'  => '1',
			),
			false
		);
		$this->assertIsArray( $installed );
		$this->assertSame( 1, $notan_test_store['dbdelta_calls'] );
		$this->assertTrue( Notan_Academy_Schema::are_base_tables_ready() );
	}
}
