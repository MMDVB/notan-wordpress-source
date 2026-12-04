<?php
/**
 * Regression Tests: Coach Linker Policy & Confirmation Gates
 *
 * @package NotanAcademy\Tests
 */

use PHPUnit\Framework\TestCase;

class CoachLinkerRegressionTest extends TestCase {

	public function test_multi_coach_policy_defaults_to_disabled_and_toggles_cleanly() {
		update_option( Notan_Academy_Coach_Linker::OPTION_ALLOW_MULTI_COACH, 'no' );
		$this->assertFalse( Notan_Academy_Coach_Linker::is_multi_coach_user_allowed() );

		Notan_Academy_Coach_Linker::set_multi_coach_user_policy( true );
		$this->assertTrue( Notan_Academy_Coach_Linker::is_multi_coach_user_allowed() );
	}

	public function test_create_and_link_user_requires_explicit_confirmation() {
		$res = Notan_Academy_Coach_Linker::create_and_link_user(
			1,
			array(
				'user_login' => 'coach_test',
				'user_email' => 'coach@example.test',
			),
			false
		);
		$this->assertInstanceOf( WP_Error::class, $res );
		$this->assertSame( 'confirmation_required', $res->get_error_code() );
	}
}
