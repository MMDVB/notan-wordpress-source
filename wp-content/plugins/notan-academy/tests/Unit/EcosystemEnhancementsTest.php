<?php
/**
 * Unit Tests: v2.1.0 Complete Ecosystem Enhancements
 *
 * Verifies:
 * 1. Reusable Exercise Library CRUD & non-mutating snapshot cloning.
 * 2. Strict per-athlete workout customization isolation, status filters (`all`/`completed`/`incomplete`/`missed`),
 *    performance logging, and assignment pause/resume preserving workout logs.
 * 3. Configurable registration/health schemas, injury follow-up & consent validation,
 *    `medical_profile_viewed` audit logging, and health privacy purge.
 * 4. Private student-coach messaging participant isolation, strict hiding of `internal_note`
 *    from athletes, and UploadGuard MIME allowlist/blocklist hardening.
 * 5. Subscription entitlement gating: expired subscription never locks login, program A expiry
 *    never revokes unrelated program B access, and grace period evaluation.
 * 6. Discipline-specific weekly reports with `review_status` (`reviewed` / `needs_followup`)
 *    and Migration 2.6.0 zero-automatic-DDL safety.
 *
 * @package NotanAcademy\Tests
 */

use NotanAcademy\Database\BaseRepository;
use NotanAcademy\Database\Migrations\Migration260Ecosystem;
use NotanAcademy\Repositories\AthleteRepository;
use NotanAcademy\Repositories\AthleteWorkoutRepository;
use NotanAcademy\Repositories\ExerciseRepository;
use NotanAcademy\Repositories\MessageRepository;
use NotanAcademy\Repositories\SubscriptionPlanRepository;
use NotanAcademy\Repositories\SubscriptionRepository;
use NotanAcademy\Repositories\TrainingProgramRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\PermissionService;
use NotanAcademy\Security\RoleManager;
use NotanAcademy\Security\UploadGuard;
use NotanAcademy\Services\AthleteService;
use NotanAcademy\Services\EntitlementService;
use NotanAcademy\Services\ExerciseLibraryService;
use NotanAcademy\Services\MessagingService;
use NotanAcademy\Services\RegistrationConfigService;
use NotanAcademy\Services\SettingsService;
use NotanAcademy\Services\TrainingProgramService;
use NotanAcademy\Services\WorkoutCustomizationService;
use PHPUnit\Framework\TestCase;

class EcosystemEnhancementsTest extends TestCase {

	protected function setUp(): void {
		global $wpdb, $notan_test_store;
		RoleManager::register_roles_and_caps();
		$notan_test_store['users']            = array();
		$notan_test_store['user_meta']        = array();
		$notan_test_store['options']          = array();
		$notan_test_store['transients']       = array();
		$notan_test_store['actions']          = array();
		$notan_test_store['current_user_id']  = 0;
		$notan_test_store['is_admin']         = false;
		$notan_test_store['dbdelta_calls']           = 0;
		$notan_test_store['dbdelta_callback']        = null;
		$notan_test_store['media_sideload_callback'] = null;
		$notan_test_store['attachment_urls']         = array();
		$wpdb->existing_tables                       = array();
		$wpdb->reset_spy();
		$wpdb->query_var_handler = null;
		$wpdb->query_row_handler = null;
		BaseRepository::flush_table_cache();
		( new AuditLogger() )->reset_cache();
		( new PermissionService() )->flush_cache();
	}

	protected function tearDown(): void {
		global $wpdb, $notan_test_store;
		$notan_test_store['current_user_id']         = 0;
		$notan_test_store['dbdelta_callback']        = null;
		$notan_test_store['media_sideload_callback'] = null;
		$notan_test_store['attachment_urls']         = array();
		$wpdb->query_var_handler                     = null;
		$wpdb->query_row_handler                     = null;
		$wpdb->reset_spy();
	}

	private function make_user( $id, $role_slug ) {
		global $notan_test_store;
		$u               = new WP_User( $id );
		$u->user_login   = 'user_' . $id;
		$u->display_name = 'کاربر ' . $id;
		$u->user_email   = 'user' . $id . '@example.test';
		$u->roles        = array( $role_slug );
		$notan_test_store['users'][ $id ] = $u;
		return $u;
	}

	public function test_exercise_library_crud_and_non_mutating_snapshot() {
		$this->make_user( 50, RoleManager::ROLE_COACH );
		$this->make_user( 201, RoleManager::ROLE_ATHLETE );

		$perms   = new PermissionService();
		$audit   = new AuditLogger();
		$service = new ExerciseLibraryService( new ExerciseRepository(), $perms, $audit );

		// Athlete cannot create exercises.
		wp_set_current_user( 201 );
		$blocked = $service->save_exercise( array( 'title' => 'حرکت غیرمجاز' ) );
		$this->assertInstanceOf( WP_Error::class, $blocked );
		$this->assertSame( 'notan_forbidden', $blocked->get_error_code() );

		// Coach creates reusable exercise.
		wp_set_current_user( 50 );
		$created = $service->save_exercise(
			array(
				'title'                => 'اسکات هالتر پشت',
				'discipline_code'      => 'bodybuilding',
				'category'             => 'strength',
				'difficulty'           => 'intermediate',
				'default_sets'         => 4,
				'default_reps'         => '8-10',
				'default_rest_seconds' => 90,
				'instructions'         => 'پشت صاف و کنترل زانو',
				'safety_notes'         => 'در صورت درد زانو دامنه را محدود کنید',
			)
		);
		$this->assertIsArray( $created );
		$this->assertGreaterThan( 0, $created['id'] );
		$this->assertSame( 'اسکات هالتر پشت', $created['title'] );

		$listed = $service->list_exercises( array( 'category' => 'strength' ) );
		$this->assertSame( 1, $listed['total'] );

		// Cloning snapshot & mutating snapshot never alters library exercise.
		$snap                = $service->snapshot_for_workout( $created['id'] );
		$this->assertIsArray( $snap );
		$snap['target_sets'] = 6;
		$snap['coach_notes'] = 'نسخه شخصی‌سازی‌شده';

		$reloaded = $service->get_exercise( $created['id'] );
		$this->assertSame( 4, (int) $reloaded['default_metrics']['sets'] );
		$this->assertSame( 'پشت صاف و کنترل زانو', $reloaded['instructions'] );
	}

	public function test_workout_customization_enforces_strict_per_athlete_isolation_and_filters() {
		global $wpdb;
		$this->make_user( 50, RoleManager::ROLE_COACH );
		$this->make_user( 201, RoleManager::ROLE_ATHLETE );
		$this->make_user( 202, RoleManager::ROLE_ATHLETE );

		$wpdb->existing_tables = array( 'wp_notan_athlete_assignments' );
		$assignments           = array(
			10 => (object) array(
				'id'            => 10,
				'user_id'       => 201,
				'coach_user_id' => 50,
				'plan_id'       => 1,
				'sport_id'      => 1,
				'plan_version'  => 1,
				'training_type' => 'online',
				'status'        => 'active',
			),
			20 => (object) array(
				'id'            => 20,
				'user_id'       => 202,
				'coach_user_id' => 50,
				'plan_id'       => 1,
				'sport_id'      => 1,
				'plan_version'  => 1,
				'training_type' => 'online',
				'status'        => 'active',
			),
		);
		$wpdb->query_row_handler = static function ( $sql ) use ( $assignments ) {
			if ( preg_match( '/WHERE id = (\d+)/', (string) $sql, $m ) ) {
				$aid = (int) $m[1];
				return isset( $assignments[ $aid ] ) ? $assignments[ $aid ] : null;
			}
			return null;
		};

		$perms   = new PermissionService();
		$audit   = new AuditLogger();
		$workout = new WorkoutCustomizationService(
			new AthleteWorkoutRepository(),
			new TrainingProgramRepository(),
			new ExerciseLibraryService( new ExerciseRepository(), $perms, $audit ),
			$perms,
			$audit
		);

		wp_set_current_user( 50 );
		$item_a1 = $workout->save_athlete_workout_item(
			10,
			array(
				'title'            => 'اسکات تخصصی ورزشکار ۱',
				'week_number'      => 1,
				'day_number'       => 1,
				'target_sets'      => 5,
				'target_reps'      => '6',
				'target_weight_kg' => '110',
			)
		);
		$item_a2 = $workout->save_athlete_workout_item(
			10,
			array(
				'title'       => 'اینتروال ریکاوری',
				'week_number' => 1,
				'day_number'  => 2,
				'target_sets' => 4,
			)
		);
		$item_b1 = $workout->save_athlete_workout_item(
			20,
			array(
				'title'       => 'اسکات پایه ورزشکار ۲',
				'week_number' => 1,
				'day_number'  => 1,
				'target_sets' => 3,
			)
		);

		$this->assertIsArray( $item_a1 );
		$this->assertIsArray( $item_b1 );

		// Athlete 201 sees ONLY her items; Athlete 202 cannot access assignment 10.
		wp_set_current_user( 201 );
		$list_a = $workout->get_athlete_workout( 10, 'all' );
		$this->assertCount( 2, $list_a );
		$this->assertSame( 5, $list_a[0]['target_sets'] );

		wp_set_current_user( 202 );
		$forbidden = $workout->get_athlete_workout( 10, 'all' );
		$this->assertInstanceOf( WP_Error::class, $forbidden );
		$this->assertSame( 'notan_forbidden', $forbidden->get_error_code() );

		$list_b = $workout->get_athlete_workout( 20, 'all' );
		$this->assertCount( 1, $list_b );
		$this->assertSame( 3, $list_b[0]['target_sets'] );

		// Athlete 201 logs performance and missed item -> verify filters.
		wp_set_current_user( 201 );
		$done_res = $workout->log_item_performance(
			$item_a1['id'],
			array(
				'is_completed'     => true,
				'actual_sets'      => 5,
				'actual_weight_kg' => 112.5,
				'rpe'              => 8,
			)
		);
		$this->assertTrue( $done_res['is_completed'] );

		$miss_res = $workout->log_item_performance(
			$item_a2['id'],
			array(
				'is_completed' => false,
				'missed'       => true,
			)
		);
		$this->assertFalse( $miss_res['is_completed'] );

		$this->assertCount( 1, $workout->get_athlete_workout( 10, 'completed' ) );
		$this->assertCount( 1, $workout->get_athlete_workout( 10, 'incomplete' ) );
		$this->assertCount( 1, $workout->get_athlete_workout( 10, 'missed' ) );

		// Pause and resume by coach preserves all workout logs.
		wp_set_current_user( 50 );
		$paused = $workout->set_assignment_status( 10, 'pause' );
		$this->assertSame( 'paused', $paused['status'] );
		$resumed = $workout->set_assignment_status( 10, 'resume' );
		$this->assertSame( 'active', $resumed['status'] );
		$this->assertCount( 1, $workout->get_athlete_workout( 10, 'completed' ) );
	}

	public function test_registration_schema_health_audit_and_privacy_purge() {
		global $wpdb;
		$this->make_user( 1, RoleManager::ROLE_ADMINISTRATOR );
		$this->make_user( 201, RoleManager::ROLE_ATHLETE );

		$wpdb->existing_tables = array( 'wp_notan_audit_logs', 'wp_notan_athletes' );
		( new AuditLogger() )->reset_cache();
		( new PermissionService() )->flush_cache();

		wp_set_current_user( 1 );
		$perms   = new PermissionService();
		$audit   = new AuditLogger();
		$config  = new RegistrationConfigService( $perms, $audit );
		$athlete = new AthleteService( new AthleteRepository(), $perms, $audit, $config );

		$updated = $config->update_form_schema(
			array(
				'require_injury_followup' => true,
				'require_medical_consent' => true,
			)
		);
		$this->assertTrue( $updated['require_injury_followup'] );

		// Injury flag without details must fail validation.
		$err_injury = $config->validate_athlete_payload(
			array(
				'has_injury_flag' => true,
			),
			false
		);
		$this->assertInstanceOf( WP_Error::class, $err_injury );
		$this->assertSame( 'injury_details_required', $err_injury->get_error_code() );

		// Medical submission without consent must fail validation.
		$err_consent = $config->validate_athlete_payload(
			array(
				'has_injury_flag'          => true,
				'injuries'                 => 'کشیدگی همسترینگ',
				'health_profile_submitted' => true,
				'medical_consent'          => false,
			),
			false
		);
		$this->assertInstanceOf( WP_Error::class, $err_consent );
		$this->assertSame( 'medical_consent_required', $err_consent->get_error_code() );

		// Viewing athlete health profile writes `medical_profile_viewed` audit record.
		$wpdb->reset_spy();
		$logged = $athlete->record_health_view_audit( 201, 1 );
		$this->assertTrue( $logged );
		$audit_actions = array_map(
			static function ( $ins ) {
				return $ins['data']['action'] ?? '';
			},
			$wpdb->inserts
		);
		$this->assertContains( 'medical_profile_viewed', $audit_actions );

		// Privacy purge clears health usermeta cleanly.
		update_user_meta( 201, '_notan_medical_notes', 'حساس' );
		update_user_meta( 201, '_notan_health_profile', '{"injuries":"knee"}' );
		wp_set_current_user( 201 );
		$purged = $athlete->anonymize_or_delete_athlete_health( 201 );
		$this->assertTrue( $purged );
		$this->assertSame( '', get_user_meta( 201, '_notan_medical_notes', true ) );
		$this->assertSame( '', get_user_meta( 201, '_notan_health_profile', true ) );
	}

	public function test_messaging_participant_isolation_internal_notes_and_upload_guard() {
		global $wpdb;
		$this->make_user( 50, RoleManager::ROLE_COACH );
		$this->make_user( 201, RoleManager::ROLE_ATHLETE );
		$this->make_user( 202, RoleManager::ROLE_ATHLETE );

		$wpdb->existing_tables   = array( 'wp_notan_athletes' );
		$wpdb->query_var_handler = static function ( $sql ) {
			if ( false !== strpos( (string) $sql, 'user_id = 201 AND coach_user_id = 50' ) ) {
				return 1;
			}
			return 0;
		};
		( new PermissionService() )->flush_cache();

		$perms     = new PermissionService();
		$audit     = new AuditLogger();
		$messaging = new MessagingService( new MessageRepository(), $perms, $audit );

		// Coach sends a public reply and a coach-only internal note.
		wp_set_current_user( 50 );
		$msg_ok = $messaging->send_message(
			array(
				'athlete_user_id' => 201,
				'coach_user_id'   => 50,
				'body'            => 'تکنیک استارت امروز عالی بود.',
				'message_type'    => 'text',
			)
		);
		$this->assertIsArray( $msg_ok );

		$note_ok = $messaging->send_message(
			array(
				'athlete_user_id' => 201,
				'coach_user_id'   => 50,
				'body'            => 'یادداشت محرمانه مربی: کنترل زانو در هفته بعد',
				'message_type'    => 'internal_note',
			)
		);
		$this->assertIsArray( $note_ok );
		$this->assertSame( 'internal_note', $note_ok['message_type'] );

		// Coach sees both messages (public + internal_note).
		$coach_thread = $messaging->get_thread( 201, 50 );
		$this->assertCount( 2, $coach_thread['messages'] );

		// Athlete 201 sees ONLY the public message, NEVER internal_note.
		wp_set_current_user( 201 );
		$athlete_thread = $messaging->get_thread( 201, 50 );
		$this->assertCount( 1, $athlete_thread['messages'] );
		$this->assertSame( 'text', $athlete_thread['messages'][0]['message_type'] );

		// Athlete cannot post internal_note.
		$athlete_note_err = $messaging->send_message(
			array(
				'athlete_user_id' => 201,
				'coach_user_id'   => 50,
				'body'            => 'تلاش غیرمجاز',
				'message_type'    => 'internal_note',
			)
		);
		$this->assertInstanceOf( WP_Error::class, $athlete_note_err );
		$this->assertSame( 'notan_forbidden', $athlete_note_err->get_error_code() );

		// Unrelated athlete 202 is blocked from thread.
		wp_set_current_user( 202 );
		$outsider_err = $messaging->get_thread( 201, 50 );
		$this->assertInstanceOf( WP_Error::class, $outsider_err );
		$this->assertSame( 'notan_forbidden', $outsider_err->get_error_code() );

		// UploadGuard allows safe media (gif/mp3) and blocks dangerous files (php/svg/double-ext).
		$tmp = tempnam( sys_get_temp_dir(), 'notan_up_' );
		file_put_contents( $tmp, 'GIF89a' );

		$valid_gif = UploadGuard::validate_file_array(
			array(
				'name'     => 'demo.gif',
				'tmp_name' => $tmp,
				'size'     => 2048,
				'error'    => UPLOAD_ERR_OK,
			),
			UploadGuard::DEFAULT_MAX_BYTES,
			UploadGuard::WORKOUT_MEDIA_MIMES
		);
		$this->assertIsArray( $valid_gif );
		$this->assertSame( 'image/gif', $valid_gif['type'] );

		$blocked_php = UploadGuard::validate_file_array(
			array(
				'name'     => 'shell.php.jpg',
				'tmp_name' => $tmp,
				'size'     => 2048,
				'error'    => UPLOAD_ERR_OK,
			),
			UploadGuard::DEFAULT_MAX_BYTES,
			UploadGuard::WORKOUT_MEDIA_MIMES
		);
		$this->assertInstanceOf( WP_Error::class, $blocked_php );
		$this->assertSame( 'upload_blocked_extension', $blocked_php->get_error_code() );

		$blocked_svg = UploadGuard::validate_file_array(
			array(
				'name'     => 'vector.svg',
				'tmp_name' => $tmp,
				'size'     => 2048,
				'error'    => UPLOAD_ERR_OK,
			),
			UploadGuard::DEFAULT_MAX_BYTES,
			UploadGuard::WORKOUT_MEDIA_MIMES
		);
		$this->assertInstanceOf( WP_Error::class, $blocked_svg );
		$this->assertSame( 'upload_blocked_extension', $blocked_svg->get_error_code() );

		@unlink( $tmp );
	}

	public function test_entitlement_never_locks_login_isolates_programs_and_handles_grace() {
		global $wpdb;
		$this->make_user( 201, RoleManager::ROLE_ATHLETE );

		$wpdb->existing_tables = array( 'wp_notan_subscriptions', 'wp_notan_subscription_plans' );
		BaseRepository::flush_table_cache();

		$past_20  = gmdate( 'Y-m-d', strtotime( '-20 days' ) );
		$past_2   = gmdate( 'Y-m-d', strtotime( '-2 days' ) );
		$future20 = gmdate( 'Y-m-d', strtotime( '+20 days' ) );

		$wpdb->query_results_handler = static function ( $sql ) use ( $past_20, $future20 ) {
			if ( false !== strpos( (string) $sql, 'wp_notan_subscriptions' ) ) {
				return array(
					(object) array(
						'id'          => 1,
						'user_id'     => 201,
						'plan_id'     => 101,
						'plan_title'  => 'برنامه دویدن (منقضی)',
						'status'      => 'expired',
						'expiry_date' => $past_20,
					),
					(object) array(
						'id'          => 2,
						'user_id'     => 201,
						'plan_id'     => 102,
						'plan_title'  => 'برنامه بدنسازی (فعال)',
						'status'      => 'active',
						'expiry_date' => $future20,
					),
				);
			}
			return array();
		};
		$wpdb->query_row_handler = static function ( $sql ) {
			if ( false !== strpos( (string) $sql, 'wp_notan_subscription_plans' ) && preg_match( '/WHERE id = (\d+)/', (string) $sql, $m ) ) {
				$pid = (int) $m[1];
				return (object) array(
					'id'       => $pid,
					'sport_id' => ( 101 === $pid ) ? 1 : 2,
				);
			}
			return null;
		};

		$settings    = new SettingsService( new PermissionService(), new AuditLogger() );
		$entitlement = new EntitlementService( new SubscriptionRepository(), new SubscriptionPlanRepository(), $settings );

		// Program/Sport 1 is expired, yet login_allowed stays true and restricted_renewal triggers.
		$sport1 = $entitlement->evaluate_user_entitlement( 201, 1 );
		$this->assertTrue( $sport1['login_allowed'] );
		$this->assertFalse( $sport1['has_active_access'] );
		$this->assertTrue( $sport1['restricted_renewal'] );

		// Program/Sport 2 remains actively accessible!
		$sport2 = $entitlement->evaluate_user_entitlement( 201, 2 );
		$this->assertTrue( $sport2['login_allowed'] );
		$this->assertTrue( $sport2['has_active_access'] );
		$this->assertSame( 'active', $sport2['state'] );
		$this->assertTrue( $entitlement->assert_program_access( 201, (object) array( 'sport_id' => 2 ) ) );

		// Grace period test: expired 2 days ago with 5-day grace setting -> `grace` state.
		update_option( SettingsService::OPTION_KEY, array( 'subscription_grace_days' => 5 ) );
		$wpdb->query_results_handler = static function ( $sql ) use ( $past_2 ) {
			if ( false !== strpos( (string) $sql, 'wp_notan_subscriptions' ) ) {
				return array(
					(object) array(
						'id'          => 3,
						'user_id'     => 201,
						'plan_id'     => 101,
						'plan_title'  => 'دوره در مهلت تمدید',
						'status'      => 'expired',
						'expiry_date' => $past_2,
					),
				);
			}
			return array();
		};
		$grace_eval = $entitlement->evaluate_user_entitlement( 201, 1 );
		$this->assertSame( 'grace', $grace_eval['state'] );
		$this->assertTrue( $grace_eval['in_grace_period'] );
		$this->assertTrue( $grace_eval['has_active_access'] );
		$this->assertSame( 3, $grace_eval['grace_days_remaining'] );
	}

	public function test_weekly_report_metrics_review_status_and_migration_260_zero_ddl() {
		global $wpdb, $notan_test_store;
		$this->make_user( 50, RoleManager::ROLE_COACH );
		$this->make_user( 201, RoleManager::ROLE_ATHLETE );

		$wpdb->existing_tables = array( 'wp_notan_athlete_assignments', 'wp_notan_weekly_reports' );
		BaseRepository::flush_table_cache();
		( new PermissionService() )->flush_cache();

		$wpdb->query_row_handler = static function ( $sql ) {
			if ( false !== strpos( (string) $sql, 'wp_notan_athlete_assignments' ) ) {
				return (object) array(
					'id'            => 10,
					'user_id'       => 201,
					'coach_user_id' => 50,
					'plan_id'       => 1,
					'training_type' => 'online',
					'status'        => 'active',
				);
			}
			if ( false !== strpos( (string) $sql, 'wp_notan_weekly_reports' ) ) {
				return (object) array(
					'id'            => 77,
					'user_id'       => 201,
					'assignment_id' => 10,
					'week_id'       => 1,
					'coach_user_id' => 50,
				);
			}
			return null;
		};

		$programs = new TrainingProgramService(
			new TrainingProgramRepository(),
			new PermissionService(),
			new AuditLogger()
		);

		wp_set_current_user( 201 );
		$rep = $programs->submit_weekly_report(
			array(
				'assignment_id'      => 10,
				'week_id'            => 1,
				'feeling'            => 'پرانرژی',
				'completion_percent' => 92,
				'program_type'       => 'running',
				'metrics'            => array(
					'total_distance_km' => '42',
					'rpe'               => '7',
				),
			)
		);
		$this->assertIsArray( $rep );
		$this->assertSame( 'running', $rep['program_type'] );
		$this->assertSame( 'pending', $rep['review_status'] );
		$this->assertSame( '42', $rep['metrics']['total_distance_km'] );

		wp_set_current_user( 50 );
		$replied = $programs->reply_to_weekly_report( 77, 'نیاز به ریکاوری بیشتر در روز چهارشنبه', 'needs_followup' );
		$this->assertTrue( $replied );
		$meta = get_option( 'notan_academy_weekly_report_meta_77', array() );
		$this->assertSame( 'needs_followup', $meta['review_status'] );

		// Migration 2.6.0 dry_run & zero-auto-DDL verification.
		$mig = new Migration260Ecosystem();
		$dry = $mig->dry_run();
		$this->assertSame( '2.6.0', $dry['version'] );
		$this->assertFalse( $dry['destructive'] );
		$this->assertStringContainsString( 'wp_notan_exercises', $dry['sql_preview'] );
		$this->assertStringContainsString( 'wp_notan_athlete_workout_items', $dry['sql_preview'] );
		$this->assertStringContainsString( 'wp_notan_messages', $dry['sql_preview'] );

		$unconfirmed = $mig->up( false );
		$this->assertInstanceOf( WP_Error::class, $unconfirmed );
		$this->assertSame( 'schema_confirmation_required', $unconfirmed->get_error_code() );
		$this->assertSame( 0, $notan_test_store['dbdelta_calls'] );
	}

	public function test_upload_media_failures_return_explicit_errors_without_zero_attachment_fallback() {
		global $wpdb, $notan_test_store;
		$this->make_user( 50, RoleManager::ROLE_COACH );
		$this->make_user( 201, RoleManager::ROLE_ATHLETE );

		$wpdb->existing_tables = array( 'wp_notan_athletes', 'wp_notan_athlete_assignments', 'wp_notan_weekly_reports' );
		BaseRepository::flush_table_cache();
		( new PermissionService() )->flush_cache();

		$wpdb->query_var_handler = static function ( $sql ) {
			if ( false !== strpos( (string) $sql, 'user_id = 201 AND coach_user_id = 50' ) ) {
				return 1;
			}
			return 0;
		};
		$wpdb->query_row_handler = static function ( $sql ) {
			if ( false !== strpos( (string) $sql, 'wp_notan_athlete_assignments' ) ) {
				return (object) array(
					'id'            => 10,
					'user_id'       => 201,
					'coach_user_id' => 50,
					'plan_id'       => 1,
					'training_type' => 'online',
					'status'        => 'active',
				);
			}
			return null;
		};

		$perms     = new PermissionService();
		$audit     = new AuditLogger();
		$exercises = new ExerciseLibraryService( new ExerciseRepository(), $perms, $audit );
		$messaging = new MessagingService( new MessageRepository(), $perms, $audit );
		$programs  = new TrainingProgramService( new TrainingProgramRepository(), $perms, $audit );

		// 1. PHP upload errors (e.g., UPLOAD_ERR_INI_SIZE with empty name) must not be silently ignored.
		$ini_err_file = array(
			'name'     => '',
			'tmp_name' => '',
			'size'     => 0,
			'error'    => UPLOAD_ERR_INI_SIZE,
		);
		$this->assertTrue( UploadGuard::has_upload_payload( $ini_err_file ) );

		wp_set_current_user( 50 );
		$ex_ini = $exercises->save_exercise( array( 'title' => 'حرکت با خطای آپلود' ), $ini_err_file );
		$this->assertInstanceOf( WP_Error::class, $ex_ini );
		$this->assertSame( 'upload_error', $ex_ini->get_error_code() );

		$msg_ini = $messaging->send_message(
			array(
				'athlete_user_id' => 201,
				'coach_user_id'   => 50,
				'body'            => 'پیام دارای پیوست خراب',
			),
			$ini_err_file
		);
		$this->assertInstanceOf( WP_Error::class, $msg_ini );
		$this->assertSame( 'upload_error', $msg_ini->get_error_code() );

		wp_set_current_user( 201 );
		$rep_ini = $programs->submit_weekly_report(
			array(
				'assignment_id' => 10,
				'week_id'       => 1,
			),
			$ini_err_file
		);
		$this->assertInstanceOf( WP_Error::class, $rep_ini );
		$this->assertSame( 'upload_error', $rep_ini->get_error_code() );

		// 2. Valid local temp file where WP sideload fails with WP_Error or returns 0 -> explicit error & zero persisted rows.
		$tmp = tempnam( sys_get_temp_dir(), 'notan_fail_' );
		file_put_contents( $tmp, 'GIF89a' );
		$valid_file = array(
			'name'     => 'demo.gif',
			'tmp_name' => $tmp,
			'size'     => 2048,
			'error'    => UPLOAD_ERR_OK,
		);

		$notan_test_store['media_sideload_callback'] = static function () {
			return new WP_Error( 'sideload_disk_full', 'Storage write failed' );
		};

		wp_set_current_user( 50 );
		$ex_err = $exercises->save_exercise( array( 'title' => 'اسکات' ), $valid_file );
		$this->assertInstanceOf( WP_Error::class, $ex_err );
		$this->assertSame( 'sideload_disk_full', $ex_err->get_error_code() );

		// Sideload returning 0 must be converted to explicit upload_failed WP_Error (never attachment_id = 0).
		$notan_test_store['media_sideload_callback'] = static function () {
			return 0;
		};
		$msg_zero = $messaging->send_message(
			array(
				'athlete_user_id' => 201,
				'coach_user_id'   => 50,
				'body'            => 'پیوست بدون شناسه',
			),
			$valid_file
		);
		$this->assertInstanceOf( WP_Error::class, $msg_zero );
		$this->assertSame( 'upload_failed', $msg_zero->get_error_code() );
		$this->assertSame( 500, $msg_zero->get_error_data()['status'] ?? 0 );

		wp_set_current_user( 201 );
		$rep_zero = $programs->submit_weekly_report(
			array(
				'assignment_id' => 10,
				'week_id'       => 1,
			),
			$valid_file
		);
		$this->assertInstanceOf( WP_Error::class, $rep_zero );
		$this->assertSame( 'upload_failed', $rep_zero->get_error_code() );

		$this->assertEmpty( get_option( ExerciseRepository::FALLBACK_OPTION, array() ) );
		$this->assertEmpty( get_option( MessageRepository::FALLBACK_OPTION, array() ) );
		$this->assertEmpty( $wpdb->inserts );

		@unlink( $tmp );
	}

	public function test_upload_media_persists_attachment_ids_across_exercise_messaging_and_weekly_report() {
		global $wpdb, $notan_test_store;
		$this->make_user( 50, RoleManager::ROLE_COACH );
		$this->make_user( 201, RoleManager::ROLE_ATHLETE );

		$wpdb->existing_tables = array( 'wp_notan_athletes', 'wp_notan_athlete_assignments', 'wp_notan_weekly_reports' );
		BaseRepository::flush_table_cache();
		( new PermissionService() )->flush_cache();

		$wpdb->query_var_handler = static function ( $sql ) {
			if ( false !== strpos( (string) $sql, 'user_id = 201 AND coach_user_id = 50' ) ) {
				return 1;
			}
			return 0;
		};
		$wpdb->query_row_handler = static function ( $sql ) {
			if ( false !== strpos( (string) $sql, 'wp_notan_athlete_assignments' ) ) {
				return (object) array(
					'id'            => 10,
					'user_id'       => 201,
					'coach_user_id' => 50,
					'plan_id'       => 1,
					'training_type' => 'online',
					'status'        => 'active',
				);
			}
			return null;
		};

		$captured_overrides                            = array();
		$notan_test_store['media_sideload_callback']   = static function ( $file_array, $post_id, $desc, $post_data, $overrides ) use ( &$captured_overrides ) {
			$captured_overrides[] = $overrides;
			return 701;
		};
		$notan_test_store['attachment_urls'][701]      = 'https://example.test/wp-content/uploads/2026/demo.gif';

		$tmp = tempnam( sys_get_temp_dir(), 'notan_ok_' );
		file_put_contents( $tmp, 'GIF89a' );
		$valid_file = array(
			'name'     => 'demo.gif',
			'tmp_name' => $tmp,
			'size'     => 2048,
			'error'    => UPLOAD_ERR_OK,
		);

		$perms     = new PermissionService();
		$audit     = new AuditLogger();
		$exercises = new ExerciseLibraryService( new ExerciseRepository(), $perms, $audit );
		$messaging = new MessagingService( new MessageRepository(), $perms, $audit );
		$programs  = new TrainingProgramService( new TrainingProgramRepository(), $perms, $audit );

		wp_set_current_user( 50 );
		$ex_ok = $exercises->save_exercise(
			array(
				'title'           => 'اسکات دمبل با گیف آموزشی',
				'discipline_code' => 'bodybuilding',
				'category'        => 'strength',
			),
			$valid_file
		);
		$this->assertIsArray( $ex_ok );
		$this->assertSame( 'https://example.test/wp-content/uploads/2026/demo.gif', $ex_ok['image_url'] );
		$this->assertSame( 701, $ex_ok['media'][0]['attachment_id'] ?? 0 );

		$msg_ok = $messaging->send_message(
			array(
				'athlete_user_id' => 201,
				'coach_user_id'   => 50,
				'body'            => 'نمونه فرم حرکت',
			),
			$valid_file
		);
		$this->assertIsArray( $msg_ok );
		$this->assertSame( 701, $msg_ok['attachment_id'] );
		$this->assertSame( 'https://example.test/wp-content/uploads/2026/demo.gif', $msg_ok['attachment_meta']['url'] ?? '' );

		wp_set_current_user( 201 );
		$rep_ok = $programs->submit_weekly_report(
			array(
				'assignment_id' => 10,
				'week_id'       => 1,
				'feeling'       => 'عالی',
			),
			$valid_file
		);
		$this->assertIsArray( $rep_ok );
		$this->assertSame( 701, $rep_ok['attachment_id'] );
		$this->assertCount( 1, $wpdb->inserts );
		$this->assertSame( 701, $wpdb->inserts[0]['data']['attachment_id'] ?? 0 );

		$this->assertCount( 3, $captured_overrides );
		foreach ( $captured_overrides as $ov ) {
			$this->assertFalse( $ov['test_form'] ?? true );
			$this->assertIsArray( $ov['mimes'] ?? null );
		}

		@unlink( $tmp );
	}
}
