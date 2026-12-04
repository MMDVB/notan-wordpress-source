<?php
/**
 * Regression Tests: Friday SMS Validation & Shared Friday Scheduling
 *
 * @package NotanAcademy\Tests
 */

use PHPUnit\Framework\TestCase;

class FridaySmsRegressionTest extends TestCase {

	public function test_friday_validation_rejects_2359_with_followup_and_equal_times() {
		$err1 = Notan_Academy_SMS_Manager::validate_friday_times( '23:59', '23:59', true );
		$this->assertInstanceOf( WP_Error::class, $err1 );
		$this->assertSame( 'no_later_followup_slot', $err1->get_error_code() );

		$err2 = Notan_Academy_SMS_Manager::validate_friday_times( '18:00', '18:00', true );
		$this->assertInstanceOf( WP_Error::class, $err2 );
		$this->assertSame( 'followup_not_after_primary', $err2->get_error_code() );
	}

	public function test_shared_friday_moves_both_events_when_friday_11am_past_10am_primary() {
		$tz  = wp_timezone();
		// 2026-11-27 is a Friday; simulate 11:00 AM local time.
		$now = new DateTimeImmutable( '2026-11-27 11:00:00', $tz );

		$schedule = Notan_Academy_SMS_Manager::calculate_friday_schedule( '10:00', '18:00', true, $now );
		$this->assertIsArray( $schedule );
		$this->assertSame( '2026-12-04', $schedule['friday_date'] );
		$this->assertGreaterThan( $schedule['primary_ts'], $schedule['followup_ts'] );
	}
}
