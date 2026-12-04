<?php
/**
 * Unit Tests: v3.0.0 Native WordPress Courses, Ownership Isolation, Training Plan Scope & Gated Migration 3.0.0
 *
 * Verifies:
 * 1. CourseService CRUD, category/type filtering, publish/archive status transitions, and hard-delete protection.
 * 2. Syllabus session ordering & mark_session_completed() real progress_percent calculation.
 * 3. Transactional enroll_athlete() capacity enforcement, duplicate blocking & cancel_enrollment().
 * 4. Coach course ownership isolation (IDOR block with notan_forbidden) and course-linked attendance permissions.
 * 5. TrainingProgramService plan_scope ('individual' vs 'reusable') separation from Native Courses.
 * 6. Migration300NativeCourses zero automatic DDL gate, dry_run() preview, and NOTAN_ACADEMY_VERSION === '3.0.0'.
 *
 * @package NotanAcademy\Tests
 */

use NotanAcademy\Database\BaseRepository;
use NotanAcademy\Database\Migrations\Migration300NativeCourses;
use NotanAcademy\Database\SchemaMigrationManager;
use NotanAcademy\Database\TransactionManager;
use NotanAcademy\Repositories\CourseEnrollmentRepository;
use NotanAcademy\Repositories\CourseRepository;
use NotanAcademy\Repositories\CourseSessionRepository;
use NotanAcademy\Repositories\TrainingProgramRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\PermissionService;
use NotanAcademy\Security\RoleManager;
use NotanAcademy\Services\CourseService;
use NotanAcademy\Services\TrainingProgramService;
use PHPUnit\Framework\TestCase;

class NativeCoursesAndUpgradeTest extends TestCase {

	/** @var array<int, object> */
	private $courses_store = array();
	/** @var array<int, object> */
	private $sessions_store = array();
	/** @var array<int, object> */
	private $enrollments_store = array();
	/** @var array<int, object> */
	private $plans_store = array();
	/** @var int */
	private $seq = 100;

	protected function setUp(): void {
		global $wpdb, $notan_test_store;
		RoleManager::register_roles_and_caps();
		$notan_test_store['users']            = array();
		$notan_test_store['user_meta']        = array();
		$notan_test_store['options']          = array( 'notan_academy_db_version' => '2.0.0' );
		$notan_test_store['transients']       = array();
		$notan_test_store['actions']          = array();
		$notan_test_store['current_user_id']  = 0;
		$notan_test_store['is_admin']         = false;
		$notan_test_store['dbdelta_calls']    = 0;
		$notan_test_store['dbdelta_callback'] = null;

		$this->courses_store     = array();
		$this->sessions_store    = array();
		$this->enrollments_store = array();
		$this->plans_store       = array();
		$this->seq               = 100;

		$wpdb->existing_tables = array();
		$wpdb->reset_spy();
		$wpdb->query_var_handler = null;
		$wpdb->query_row_handler = null;
		BaseRepository::flush_table_cache();
		( new AuditLogger() )->reset_cache();
		( new PermissionService() )->flush_cache();
	}

	protected function tearDown(): void {
		global $wpdb, $notan_test_store;
		$notan_test_store['current_user_id']  = 0;
		$notan_test_store['dbdelta_callback'] = null;
		$wpdb->query_var_handler              = null;
		$wpdb->query_row_handler              = null;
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

	private function wire_in_memory_course_db() {
		global $wpdb;
		$courses_t     = 'wp_notan_courses';
		$sessions_t    = 'wp_notan_course_sessions';
		$enrollments_t = 'wp_notan_course_enrollments';
		$plans_t       = 'wp_notan_training_plans';
		$assign_t      = 'wp_notan_athlete_assignments';

		$wpdb->existing_tables = array_values(
			array_unique(
				array_merge(
					$wpdb->existing_tables,
					array( $courses_t, $sessions_t, $enrollments_t, $plans_t, $assign_t )
				)
			)
		);
		BaseRepository::flush_table_cache();

		$courses_store     = &$this->courses_store;
		$sessions_store    = &$this->sessions_store;
		$enrollments_store = &$this->enrollments_store;
		$plans_store       = &$this->plans_store;
		$seq               = &$this->seq;

		$wpdb->insert_handler = static function ( $table, $data ) use ( $wpdb, &$courses_store, &$sessions_store, &$enrollments_store, &$plans_store, &$seq, $courses_t, $sessions_t, $enrollments_t, $plans_t ) {
			$id           = ++$seq;
			$row          = (object) array_merge( array( 'id' => $id ), $data );
			$wpdb->insert_id = $id;
			if ( $table === $courses_t ) {
				$courses_store[ $id ] = $row;
			} elseif ( $table === $sessions_t ) {
				$sessions_store[ $id ] = $row;
			} elseif ( $table === $enrollments_t ) {
				$enrollments_store[ $id ] = $row;
			} elseif ( $table === $plans_t ) {
				$plans_store[ $id ] = $row;
			}
			return 1;
		};

		$wpdb->update_handler = static function ( $table, $data, $where ) use ( &$courses_store, &$sessions_store, &$enrollments_store, $courses_t, $sessions_t, $enrollments_t ) {
			$id = isset( $where['id'] ) ? (int) $where['id'] : 0;
			if ( $table === $courses_t && isset( $courses_store[ $id ] ) ) {
				foreach ( $data as $k => $v ) {
					$courses_store[ $id ]->$k = $v;
				}
				return 1;
			}
			if ( $table === $sessions_t && isset( $sessions_store[ $id ] ) ) {
				foreach ( $data as $k => $v ) {
					$sessions_store[ $id ]->$k = $v;
				}
				return 1;
			}
			if ( $table === $enrollments_t && isset( $enrollments_store[ $id ] ) ) {
				foreach ( $data as $k => $v ) {
					$enrollments_store[ $id ]->$k = $v;
				}
				return 1;
			}
			return 0;
		};

		$wpdb->query_row_handler = static function ( $sql ) use ( &$courses_store, &$sessions_store, &$enrollments_store, &$plans_store, $courses_t, $sessions_t, $enrollments_t, $plans_t ) {
			if ( false !== strpos( $sql, "FROM {$courses_t}" ) ) {
				if ( preg_match( '/slug\s*=\s*\'([^\']+)\'/', $sql, $m ) ) {
					foreach ( $courses_store as $row ) {
						if ( $row->slug === $m[1] ) {
							return $row;
						}
					}
					return null;
				}
				if ( preg_match( '/id\s*=\s*(\d+)/', $sql, $m ) ) {
					$id = (int) $m[1];
					return isset( $courses_store[ $id ] ) ? $courses_store[ $id ] : null;
				}
			}
			if ( false !== strpos( $sql, "FROM {$sessions_t}" ) && preg_match( '/id\s*=\s*(\d+)/', $sql, $m ) ) {
				$id = (int) $m[1];
				return isset( $sessions_store[ $id ] ) ? $sessions_store[ $id ] : null;
			}
			if ( false !== strpos( $sql, "FROM {$enrollments_t}" ) ) {
				if ( preg_match( '/course_id\s*=\s*(\d+).*user_id\s*=\s*(\d+)/', $sql, $m ) ) {
					$cid = (int) $m[1];
					$uid = (int) $m[2];
					foreach ( $enrollments_store as $row ) {
						if ( (int) $row->course_id === $cid && (int) $row->user_id === $uid ) {
							return $row;
						}
					}
					return null;
				}
				if ( preg_match( '/id\s*=\s*(\d+)/', $sql, $m ) ) {
					$id = (int) $m[1];
					return isset( $enrollments_store[ $id ] ) ? $enrollments_store[ $id ] : null;
				}
			}
			if ( false !== strpos( $sql, "FROM {$plans_t}" ) && preg_match( '/id\s*=\s*(\d+)/', $sql, $m ) ) {
				$id = (int) $m[1];
				return isset( $plans_store[ $id ] ) ? $plans_store[ $id ] : null;
			}
			return null;
		};

		$wpdb->query_var_handler = static function ( $sql ) use ( &$courses_store, &$sessions_store, &$enrollments_store, $courses_t, $sessions_t, $enrollments_t ) {
			if ( false !== strpos( $sql, 'COUNT(*)' ) && false !== strpos( $sql, "FROM {$enrollments_t}" ) ) {
				$cid = 0;
				if ( preg_match( '/course_id\s*=\s*(\d+)/', $sql, $m ) ) {
					$cid = (int) $m[1];
				}
				$active_only = ( false !== strpos( $sql, "'active'" ) );
				$cnt         = 0;
				foreach ( $enrollments_store as $row ) {
					if ( (int) $row->course_id === $cid ) {
						if ( ! $active_only || in_array( (string) $row->status, array( 'active', 'pending' ), true ) ) {
							$cnt++;
						}
					}
				}
				return (string) $cnt;
			}
			if ( false !== strpos( $sql, 'COUNT(*)' ) && false !== strpos( $sql, "FROM {$sessions_t}" ) ) {
				$cid = 0;
				if ( preg_match( '/course_id\s*=\s*(\d+)/', $sql, $m ) ) {
					$cid = (int) $m[1];
				}
				$cnt = 0;
				foreach ( $sessions_store as $row ) {
					if ( (int) $row->course_id === $cid && 'active' === (string) $row->status ) {
						$cnt++;
					}
				}
				return (string) $cnt;
			}
			if ( false !== strpos( $sql, 'COUNT(*)' ) && false !== strpos( $sql, "FROM {$courses_t}" ) ) {
				return (string) count( $courses_store );
			}
			if ( false !== strpos( $sql, "SELECT coach_user_id FROM {$courses_t}" ) && preg_match( '/id\s*=\s*(\d+)/', $sql, $m ) ) {
				$id = (int) $m[1];
				return isset( $courses_store[ $id ] ) ? (string) $courses_store[ $id ]->coach_user_id : null;
			}
			if ( false !== strpos( $sql, "SELECT id FROM {$enrollments_t}" ) && preg_match( '/course_id\s*=\s*(\d+).*user_id\s*=\s*(\d+)/', $sql, $m ) ) {
				$cid = (int) $m[1];
				$uid = (int) $m[2];
				foreach ( $enrollments_store as $row ) {
					if ( (int) $row->course_id === $cid && (int) $row->user_id === $uid && in_array( (string) $row->status, array( 'active', 'completed' ), true ) ) {
						return (string) $row->id;
					}
				}
				return null;
			}
			return null;
		};

		$wpdb->query_results_handler = static function ( $sql ) use ( &$courses_store, &$sessions_store, &$enrollments_store, $courses_t, $sessions_t, $enrollments_t ) {
			if ( false !== strpos( $sql, "FROM {$sessions_t}" ) && preg_match( '/course_id\s*=\s*(\d+)/', $sql, $m ) ) {
				$cid = (int) $m[1];
				$out = array();
				foreach ( $sessions_store as $row ) {
					if ( (int) $row->course_id === $cid && 'active' === (string) $row->status ) {
						$out[] = $row;
					}
				}
				usort(
					$out,
					static function ( $a, $b ) {
						return ( (int) $a->module_order <=> (int) $b->module_order )
							?: ( (int) $a->session_order <=> (int) $b->session_order );
					}
				);
				return $out;
			}
			if ( false !== strpos( $sql, "FROM {$courses_t}" ) ) {
				return array_values( $courses_store );
			}
			if ( false !== strpos( $sql, "FROM {$enrollments_t}" ) && preg_match( '/user_id\s*=\s*(\d+)/', $sql, $m ) ) {
				$uid = (int) $m[1];
				$out = array();
				foreach ( $enrollments_store as $row ) {
					if ( (int) $row->user_id === $uid ) {
						$c                  = isset( $courses_store[ (int) $row->course_id ] ) ? $courses_store[ (int) $row->course_id ] : null;
						$copy               = clone $row;
						$copy->course_title = $c ? $c->title : '';
						$copy->course_slug  = $c ? $c->slug : '';
						$copy->category     = $c ? $c->category : 'general';
						$copy->course_type  = $c ? $c->course_type : 'online';
						$copy->difficulty   = $c ? $c->difficulty : 'intermediate';
						$copy->thumbnail_id = $c ? (int) ( $c->thumbnail_id ?? 0 ) : 0;
						$out[]              = $copy;
					}
				}
				return $out;
			}
			return array();
		};
	}

	private function make_course_service() {
		return new CourseService(
			new CourseRepository(),
			new CourseSessionRepository(),
			new CourseEnrollmentRepository(),
			new TransactionManager(),
			new PermissionService(),
			new AuditLogger()
		);
	}

	public function test_course_crud_lifecycle_syllabus_enrollment_capacity_and_progress() {
		$this->wire_in_memory_course_db();
		$this->make_user( 10, RoleManager::ROLE_ACADEMY_MANAGER );
		$this->make_user( 50, RoleManager::ROLE_COACH );
		$this->make_user( 201, RoleManager::ROLE_ATHLETE );
		$this->make_user( 202, RoleManager::ROLE_ATHLETE );

		$service = $this->make_course_service();

		// Athlete cannot create a native course.
		wp_set_current_user( 201 );
		$denied = $service->create_course( array( 'title' => 'دوره غیرمجاز' ) );
		$this->assertInstanceOf( WP_Error::class, $denied );
		$this->assertSame( 'notan_forbidden', $denied->get_error_code() );

		// Academy manager creates course with capacity = 1 and status = draft.
		wp_set_current_user( 10 );
		$course = $service->create_course(
			array(
				'title'         => 'دوره تخصصی دو سرعت پایه',
				'slug'          => 'sprint-foundations',
				'category'      => 'athletics',
				'course_type'   => 'hybrid',
				'difficulty'    => 'beginner',
				'coach_user_id' => 50,
				'capacity'      => 1,
				'price_toman'   => 950000,
				'status'        => 'draft',
			)
		);
		$this->assertIsArray( $course );
		$this->assertSame( 'draft', $course['status'] );
		$cid = (int) $course['id'];

		// Add 2 syllabus sessions.
		$s1 = $service->add_session(
			$cid,
			array(
				'module_title'     => 'فصل اول',
				'module_order'     => 1,
				'session_order'    => 1,
				'title'            => 'مکانیک استارت',
				'duration_minutes' => 40,
			)
		);
		$s2 = $service->add_session(
			$cid,
			array(
				'module_title'     => 'فصل اول',
				'module_order'     => 1,
				'session_order'    => 2,
				'title'            => 'تکنیک شتاب‌گیری',
				'duration_minutes' => 50,
			)
		);
		$this->assertIsArray( $s1 );
		$this->assertIsArray( $s2 );

		// Draft course rejects athlete self-enrollment.
		wp_set_current_user( 201 );
		$draft_enroll = $service->enroll_athlete( $cid, 201, 0, 'self_enroll' );
		$this->assertInstanceOf( WP_Error::class, $draft_enroll );
		$this->assertSame( 'course_not_published', $draft_enroll->get_error_code() );

		// Publish course.
		wp_set_current_user( 10 );
		$published = $service->publish_course( $cid );
		$this->assertSame( 'published', $published['status'] );

		// Athlete 201 enrolls cleanly.
		wp_set_current_user( 201 );
		$enr1 = $service->enroll_athlete( $cid, 201, 0, 'self_enroll' );
		$this->assertIsArray( $enr1 );
		$this->assertSame( 'active', $enr1['status'] );

		// Duplicate enrollment blocked.
		$dup = $service->enroll_athlete( $cid, 201, 0, 'self_enroll' );
		$this->assertInstanceOf( WP_Error::class, $dup );
		$this->assertSame( 'already_enrolled', $dup->get_error_code() );

		// Athlete 202 blocked by capacity = 1.
		wp_set_current_user( 202 );
		$full = $service->enroll_athlete( $cid, 202, 0, 'self_enroll' );
		$this->assertInstanceOf( WP_Error::class, $full );
		$this->assertSame( 'course_full', $full->get_error_code() );

		// Session progress recalculates 50% then 100% + completed.
		wp_set_current_user( 201 );
		$p1 = $service->mark_session_completed( $cid, (int) $s1['id'], 201, true );
		$this->assertSame( 50, $p1['progress_percent'] );
		$this->assertSame( 'active', $p1['enrollment_status'] );

		$p2 = $service->mark_session_completed( $cid, (int) $s2['id'], 201, true );
		$this->assertSame( 100, $p2['progress_percent'] );
		$this->assertSame( 'completed', $p2['enrollment_status'] );

		// Hard delete blocked when enrollment history exists.
		wp_set_current_user( 10 );
		$hard_del = $service->delete_or_archive_course( $cid, true );
		$this->assertInstanceOf( WP_Error::class, $hard_del );
		$this->assertSame( 'course_has_enrollments', $hard_del->get_error_code() );

		// Archive succeeds cleanly without removing records.
		$archived = $service->archive_course( $cid );
		$this->assertSame( 'archived', $archived['status'] );
	}

	public function test_coach_course_ownership_idor_and_attendance_permission() {
		$this->wire_in_memory_course_db();
		$this->make_user( 10, RoleManager::ROLE_ACADEMY_MANAGER );
		$this->make_user( 50, RoleManager::ROLE_COACH );
		$this->make_user( 51, RoleManager::ROLE_COACH );
		$this->make_user( 201, RoleManager::ROLE_ATHLETE );

		$service = $this->make_course_service();
		$perms   = new PermissionService();

		wp_set_current_user( 10 );
		$course = $service->create_course(
			array(
				'title'         => 'دوره بدنسازی اختصاصی',
				'coach_user_id' => 50,
				'status'        => 'published',
			)
		);
		$cid    = (int) $course['id'];

		// Coach 50 owns course -> permitted to update and record course attendance.
		wp_set_current_user( 50 );
		$this->assertTrue( $perms->can_manage_course( 50, $cid ) );
		$this->assertTrue( $perms->can_record_attendance( 50, 201, 0, $cid ) );
		$updated = $service->update_course( $cid, array( 'duration_label' => '۶ هفته' ) );
		$this->assertIsArray( $updated );
		$this->assertSame( '۶ هفته', $updated['duration_label'] );

		// Coach 51 does NOT own course -> strict IDOR block.
		wp_set_current_user( 51 );
		$this->assertFalse( $perms->can_manage_course( 51, $cid ) );
		$this->assertFalse( $perms->can_record_attendance( 51, 201, 0, $cid ) );
		$idor = $service->update_course( $cid, array( 'title' => 'تغییر غیرمجاز' ) );
		$this->assertInstanceOf( WP_Error::class, $idor );
		$this->assertSame( 'notan_forbidden', $idor->get_error_code() );

		// Athlete strictly blocked from recording course attendance.
		wp_set_current_user( 201 );
		$this->assertFalse( $perms->can_record_attendance( 201, 201, 0, $cid ) );
	}

	public function test_training_program_plan_scope_separation() {
		$this->wire_in_memory_course_db();
		$this->make_user( 50, RoleManager::ROLE_COACH );
		$this->make_user( 201, RoleManager::ROLE_ATHLETE );

		$training = new TrainingProgramService(
			new TrainingProgramRepository(),
			new PermissionService(),
			new AuditLogger()
		);

		wp_set_current_user( 50 );
		$plan_id = $training->create_program(
			array(
				'title'         => 'برنامه فصلی قدرت پایه',
				'training_type' => 'online',
				'is_template'   => 1,
			)
		);
		$this->assertIsInt( $plan_id );

		$assign_reusable = $training->assign_program(
			array(
				'user_id'    => 201,
				'plan_id'    => $plan_id,
				'plan_scope' => 'reusable',
			)
		);
		$this->assertIsInt( $assign_reusable );
		$this->assertSame( 'reusable', get_option( 'notan_academy_assignment_scope_' . $assign_reusable ) );

		$assign_individual = $training->assign_program(
			array(
				'user_id'    => 201,
				'plan_id'    => $plan_id,
				'plan_scope' => 'individual',
			)
		);
		$this->assertIsInt( $assign_individual );
		$this->assertSame( 'individual', get_option( 'notan_academy_assignment_scope_' . $assign_individual ) );
	}

	public function test_migration_300_dry_run_gate_and_version_isolation() {
		global $wpdb, $notan_test_store;

		$this->assertSame( '3.0.0', NOTAN_ACADEMY_VERSION );
		$this->assertSame( '2.0.0', NOTAN_ACADEMY_DB_VERSION );
		$this->assertFalse( function_exists( 'tutor_utils' ) );

		$mig     = new Migration300NativeCourses();
		$preview = $mig->dry_run();
		$this->assertFalse( $preview['destructive'] );
		$this->assertSame( '3.0.0', $preview['version'] );
		$this->assertStringContainsString( 'wp_notan_courses', $preview['sql_preview'] );
		$this->assertStringContainsString( 'wp_notan_course_sessions', $preview['sql_preview'] );
		$this->assertStringContainsString( 'wp_notan_course_enrollments', $preview['sql_preview'] );
		$this->assertStringContainsString( 'plan_scope', $preview['sql_preview'] );

		// Unconfirmed migration 3.0.0 must be blocked with zero dbDelta calls.
		$mgr         = new SchemaMigrationManager();
		$unconfirmed = $mgr->execute( '3.0.0', false );
		$this->assertInstanceOf( WP_Error::class, $unconfirmed );
		$this->assertSame( 'schema_confirmation_required', $unconfirmed->get_error_code() );
		$this->assertSame( 0, $notan_test_store['dbdelta_calls'] );

		// Confirmed admin execution verifies created tables and advances option cleanly.
		$admin        = $this->make_user( 1, RoleManager::ROLE_ADMINISTRATOR );
		$admin->roles = array( RoleManager::ROLE_ADMINISTRATOR );
		wp_set_current_user( 1 );

		$wpdb->query_col_handler = static function ( $sql ) {
			if ( false !== strpos( $sql, 'wp_notan_attendance' ) ) {
				return array( 'id', 'class_id', 'course_id', 'course_session_id' );
			}
			if ( false !== strpos( $sql, 'wp_notan_athlete_assignments' ) ) {
				return array( 'id', 'user_id', 'plan_id', 'plan_scope' );
			}
			return array();
		};
		$notan_test_store['dbdelta_callback'] = static function () use ( $wpdb ) {
			$wpdb->existing_tables = array_merge(
				$wpdb->existing_tables,
				array(
					'wp_notan_courses',
					'wp_notan_course_sessions',
					'wp_notan_course_enrollments',
					'wp_notan_coaches',
					'wp_notan_attendance',
					'wp_notan_athlete_assignments',
				)
			);
			return array( 'wp_notan_courses' => 'Created table wp_notan_courses' );
		};

		$applied = $mgr->execute( '3.0.0', true );
		$this->assertIsArray( $applied );
		$this->assertTrue( $applied['applied'] );
		$this->assertSame( '3.0.0', get_option( 'notan_academy_db_version' ) );
	}

	public function test_course_featured_image_upload_selection_update_and_removal() {
		global $notan_test_store;

		$this->wire_in_memory_course_db();
		$this->make_user( 10, RoleManager::ROLE_ACADEMY_MANAGER );
		$this->make_user( 201, RoleManager::ROLE_ATHLETE );

		$notan_test_store['attachment_urls'][501] = 'https://example.test/wp-content/uploads/course-cover-1.jpg';
		$notan_test_store['attachment_urls'][502] = 'https://example.test/wp-content/uploads/course-cover-2.png';
		$notan_test_store['attachment_urls'][503] = 'https://example.test/wp-content/uploads/course-cover-upload.png';

		$service = $this->make_course_service();
		wp_set_current_user( 10 );

		// 1. Create course with Media Library thumbnail_id = 501.
		$created = $service->create_course(
			array(
				'title'        => 'دوره بدنسازی با تصویر شاخص',
				'status'       => 'published',
				'thumbnail_id' => 501,
			)
		);
		$this->assertIsArray( $created );
		$this->assertSame( 501, $created['thumbnail_id'] );
		$this->assertSame( 'https://example.test/wp-content/uploads/course-cover-1.jpg', $created['thumbnail_url'] );
		$cid = (int) $created['id'];

		// 2. Enrolled athlete retrieves hydrated thumbnail_id & thumbnail_url in get_my_courses().
		wp_set_current_user( 201 );
		$enr = $service->enroll_athlete( $cid, 201, 0, 'self_enroll' );
		$this->assertIsArray( $enr );
		$my_courses = $service->get_my_courses( 201 );
		$this->assertCount( 1, $my_courses );
		$this->assertSame( 501, $my_courses[0]['thumbnail_id'] );
		$this->assertSame( 'https://example.test/wp-content/uploads/course-cover-1.jpg', $my_courses[0]['thumbnail_url'] );

		// 3. Edit course with a new Media Library selection (502).
		wp_set_current_user( 10 );
		$updated = $service->update_course( $cid, array( 'thumbnail_id' => 502 ) );
		$this->assertIsArray( $updated );
		$this->assertSame( 502, $updated['thumbnail_id'] );
		$this->assertSame( 'https://example.test/wp-content/uploads/course-cover-2.png', $updated['thumbnail_url'] );

		// 4. Direct image upload stores returned attachment_id and rejects unsafe files explicitly.
		$tmp_img = tempnam( sys_get_temp_dir(), 'notan_crs_img_' );
		file_put_contents( $tmp_img, "\x89PNG\r\n\x1a\nfake-png-content" );

		$notan_test_store['media_sideload_callback'] = static function () {
			return 503;
		};

		try {
			$uploaded_update = $service->update_course(
				$cid,
				array(),
				array(
					'name'     => 'course-banner.png',
					'type'     => 'image/png',
					'tmp_name' => $tmp_img,
					'error'    => UPLOAD_ERR_OK,
					'size'     => filesize( $tmp_img ),
				)
			);
			$this->assertIsArray( $uploaded_update );
			$this->assertSame( 503, $uploaded_update['thumbnail_id'] );
			$this->assertSame( 'https://example.test/wp-content/uploads/course-cover-upload.png', $uploaded_update['thumbnail_url'] );

			$bad_upload = $service->update_course(
				$cid,
				array(),
				array(
					'name'     => 'malicious.svg',
					'type'     => 'image/svg+xml',
					'tmp_name' => $tmp_img,
					'error'    => UPLOAD_ERR_OK,
					'size'     => filesize( $tmp_img ),
				)
			);
			$this->assertInstanceOf( WP_Error::class, $bad_upload );
			$this->assertSame( 'upload_blocked_extension', $bad_upload->get_error_code() );
		} finally {
			@unlink( $tmp_img );
		}

		// 5. Removing course featured image clears thumbnail_id = 0 and empty thumbnail_url.
		$removed = $service->update_course(
			$cid,
			array(
				'thumbnail_id'     => 0,
				'remove_thumbnail' => 1,
			)
		);
		$this->assertIsArray( $removed );
		$this->assertSame( 0, $removed['thumbnail_id'] );
		$this->assertSame( '', $removed['thumbnail_url'] );
	}
}
