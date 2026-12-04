<?php
/**
 * Unit Tests: Phase 6 & 7 — Theme Decoupling, Tutor Independence & NonceGuard Security
 *
 * @package NotanAcademy\Tests
 */

use NotanAcademy\Security\NonceGuard;
use NotanAcademy\Security\PermissionService;
use NotanAcademy\Security\RoleManager;
use PHPUnit\Framework\TestCase;

class ThemeDecouplingAndSecurityTest extends TestCase {

	protected function setUp(): void {
		global $notan_test_store;
		RoleManager::register_roles_and_caps();
		$notan_test_store['current_user_id'] = 0;
		$notan_test_store['users']           = array();
		$_POST                               = array();
		$_GET                                = array();
	}

	public function test_public_template_api_functions_exist_without_tutor_lms() {
		$this->assertFalse( function_exists( 'tutor_utils' ) );
		$this->assertTrue( function_exists( 'notan_academy_is_active' ) );
		$this->assertTrue( function_exists( 'notan_academy_get_coaches' ) );
		$this->assertTrue( function_exists( 'notan_academy_get_classes' ) );
		$this->assertTrue( function_exists( 'notan_academy_get_plans' ) );
		$this->assertTrue( function_exists( 'notan_academy_get_sports' ) );
		$this->assertTrue( function_exists( 'notan_academy_get_dashboard_url' ) );
		$this->assertTrue( function_exists( 'notan_academy_render_dashboard' ) );
	}

	public function test_rest_nonce_guard_fails_closed_when_header_missing() {
		$guard = new NonceGuard( new PermissionService() );
		$req   = new WP_REST_Request();

		$res = $guard->verify_rest_nonce( $req );
		$this->assertInstanceOf( WP_Error::class, $res );
		$this->assertSame( 'notan_rest_nonce_missing', $res->get_error_code() );

		$req->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$this->assertTrue( $guard->verify_rest_nonce( $req ) );
	}

	public function test_codebase_uses_zero_destructive_set_role_calls() {
		$root  = dirname( __DIR__, 2 );
		$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/src' ) );
		$found = array();
		foreach ( $it as $file ) {
			if ( $file->isFile() && 'php' === $file->getExtension() ) {
				$contents = (string) file_get_contents( $file->getPathname() );
				if ( false !== strpos( $contents, '->set_role(' ) ) {
					$found[] = $file->getPathname();
				}
			}
		}
		$this->assertEmpty( $found, 'Source files must never call destructive WP_User::set_role()' );
	}
}
