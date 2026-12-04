<?php
/**
 * Unit Tests: Gated Schema Migration (2.1.0 audit_logs) & Admin Confirmation Gates
 *
 * Verifies that additive schema migrations never auto-execute without explicit confirmation,
 * fail cleanly when dbDelta does not create the target table, and gate Tutor Import & Verifier execution.
 *
 * @package NotanAcademy\Tests
 */

use NotanAcademy\Database\BaseRepository;
use NotanAcademy\Database\Migrations\Migration210AuditLogs;
use NotanAcademy\Database\SchemaMigrationManager;
use NotanAcademy\Security\RoleManager;
use PHPUnit\Framework\TestCase;

class SchemaMigrationGateTest extends TestCase {

	protected function setUp(): void {
		global $wpdb, $notan_test_store;
		RoleManager::register_roles_and_caps();
		$notan_test_store['current_user_id']                 = 0;
		$notan_test_store['users']                           = array();
		$notan_test_store['options']['notan_academy_db_version'] = '2.0.0';
		$notan_test_store['dbdelta_callback']                = null;
		$wpdb->existing_tables                               = array();
		$wpdb->reset_spy();
		BaseRepository::flush_table_cache();
	}

	protected function tearDown(): void {
		global $wpdb, $notan_test_store;
		$notan_test_store['current_user_id']  = 0;
		$notan_test_store['dbdelta_callback'] = null;
		$wpdb->existing_tables                = array();
		$wpdb->reset_spy();
		BaseRepository::flush_table_cache();
	}

	public function test_schema_migration_refuses_unconfirmed_execution() {
		$mgr = new SchemaMigrationManager();
		$res = $mgr->execute( '2.1.0', false );

		$this->assertInstanceOf( WP_Error::class, $res );
		$this->assertSame( 'schema_confirmation_required', $res->get_error_code() );
	}

	public function test_migration_210_dry_run_is_non_destructive_and_contains_sql() {
		$mig     = new Migration210AuditLogs();
		$preview = $mig->dry_run();

		$this->assertFalse( $preview['destructive'] );
		$this->assertStringContainsString( 'CREATE TABLE wp_notan_audit_logs', $preview['sql_preview'] );
		$this->assertStringContainsString( 'DROP TABLE IF EXISTS wp_notan_audit_logs', $preview['rollback_sql'] );
	}

	public function test_failed_dbdelta_returns_error_and_preserves_db_version() {
		global $wpdb, $notan_test_store;

		$admin        = new WP_User( 1 );
		$admin->roles = array( RoleManager::ROLE_ADMINISTRATOR );
		$notan_test_store['users'][1]         = $admin;
		$notan_test_store['current_user_id']  = 1;
		$notan_test_store['dbdelta_callback'] = static function () {
			return array(); // Simulate dbDelta failure: table wp_notan_audit_logs is NOT added to $wpdb->existing_tables.
		};

		$mgr = new SchemaMigrationManager();
		$res = $mgr->execute( '2.1.0', true );

		$this->assertInstanceOf( WP_Error::class, $res );
		$this->assertSame( 'schema_migration_failed', $res->get_error_code() );
		$this->assertSame( '2.0.0', get_option( 'notan_academy_db_version' ) );

		$admin_check = Notan_Academy_System_Admin::validate_schema_migration_result( $res );
		$this->assertInstanceOf( WP_Error::class, $admin_check );
		$this->assertSame( 'schema_migration_failed', $admin_check->get_error_code() );

		$false_applied = Notan_Academy_System_Admin::validate_schema_migration_result( array( 'applied' => false ) );
		$this->assertInstanceOf( WP_Error::class, $false_applied );
		$this->assertSame( 'schema_migration_failed', $false_applied->get_error_code() );

		// When dbDelta succeeds and creates the table, validation and version update pass.
		$notan_test_store['dbdelta_callback'] = static function () use ( $wpdb ) {
			$wpdb->existing_tables[] = 'wp_notan_audit_logs';
			return array( 'wp_notan_audit_logs' => 'Created table wp_notan_audit_logs' );
		};

		$ok = $mgr->execute( '2.1.0', true );
		$this->assertIsArray( $ok );
		$this->assertTrue( $ok['applied'] );
		$this->assertSame( '2.1.0', get_option( 'notan_academy_db_version' ) );
		$this->assertSame( $ok, Notan_Academy_System_Admin::validate_schema_migration_result( $ok ) );
	}

	public function test_tutor_import_requires_explicit_confirmation_unless_dry_run() {
		$missing = Notan_Academy_System_Admin::validate_tutor_import_confirmation( array(), false );
		$this->assertInstanceOf( WP_Error::class, $missing );
		$this->assertSame( 'tutor_import_confirmation_required', $missing->get_error_code() );

		$dry_run_ok = Notan_Academy_System_Admin::validate_tutor_import_confirmation( array(), true );
		$this->assertTrue( $dry_run_ok );

		$confirmed_ok = Notan_Academy_System_Admin::validate_tutor_import_confirmation( array( 'confirm_tutor_import' => '1' ), false );
		$this->assertTrue( $confirmed_ok );
	}
}
