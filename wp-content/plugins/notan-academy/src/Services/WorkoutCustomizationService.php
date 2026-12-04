<?php
/**
 * Notan Academy — Per-Athlete Workout Customization & Execution Service
 *
 * Enforces strict per-athlete plan isolation:
 * - Assigning a plan snapshots/clones template items into per-athlete customized items.
 * - Coaches customize sets, reps, weight, rest, tempo, pace, distance, HR zone, intervals,
 *   recovery, coach notes, and media for ONE athlete without touching templates or other students.
 * - Supports pause/resume/replace plan versions while preserving completed workout logs.
 * - Allows athletes to mark items completed and log actual performance metrics & media.
 *
 * @package NotanAcademy\Services
 * @since   2.1.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Repositories\AthleteWorkoutRepository;
use NotanAcademy\Repositories\TrainingProgramRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\InputValidator;
use NotanAcademy\Security\PermissionService;
use Notan_Academy_Schema;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WorkoutCustomizationService {

	private $workout_repo;
	private $training_repo;
	private $exercise_lib;
	private $permissions;
	private $audit;

	public function __construct(
		AthleteWorkoutRepository $workout_repo,
		TrainingProgramRepository $training_repo,
		ExerciseLibraryService $exercise_lib,
		PermissionService $permissions,
		AuditLogger $audit
	) {
		$this->workout_repo  = $workout_repo;
		$this->training_repo = $training_repo;
		$this->exercise_lib  = $exercise_lib;
		$this->permissions   = $permissions;
		$this->audit         = $audit;
	}

	/**
	 * Snapshot plan template hierarchy into isolated per-athlete workout items if empty.
	 *
	 * @param int $assignment_id Assignment ID.
	 * @param int $plan_version  Version number.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public function ensure_assignment_snapshot( $assignment_id, $plan_version = 1 ) {
		$actor_id      = get_current_user_id();
		$assignment_id = absint( $assignment_id );

		if ( ! $this->permissions->can_access_assignment( $actor_id, $assignment_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز دسترسی به برنامه این ورزشکار را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$assignment = $this->training_repo->find_assignment( $assignment_id );
		if ( ! $assignment ) {
			return new WP_Error( 'assignment_not_found', __( 'تخصیص برنامه یافت نشد.', 'notan-academy' ) );
		}

		$version  = max( 1, absint( $assignment->plan_version ?? $plan_version ) );
		$existing = $this->workout_repo->list_by_assignment( $assignment_id, $version );
		if ( ! empty( $existing ) ) {
			return $this->format_items( $existing );
		}

		$hierarchy = $this->training_repo->get_plan_hierarchy( (int) $assignment->plan_id );
		$now       = current_time( 'mysql' );
		$order     = 1;

		foreach ( $hierarchy as $month ) {
			$m_num = max( 1, (int) ( $month['month_number'] ?? 1 ) );
			foreach ( (array) ( $month['weeks'] ?? array() ) as $week ) {
				$w_num = max( 1, (int) ( $week['week_number'] ?? 1 ) );
				foreach ( (array) ( $week['sessions'] ?? array() ) as $sess ) {
					$exercises = ! empty( $sess['exercises'] ) && is_array( $sess['exercises'] ) ? $sess['exercises'] : array();
					if ( empty( $exercises ) ) {
						$this->workout_repo->save_item(
							array(
								'assignment_id'       => $assignment_id,
								'athlete_user_id'     => (int) $assignment->user_id,
								'coach_user_id'       => (int) $assignment->coach_user_id,
								'plan_version'        => $version,
								'source_session_id'   => (int) ( $sess['id'] ?? 0 ),
								'exercise_id'         => 0,
								'month_number'        => $m_num,
								'week_number'         => $w_num,
								'day_number'          => max( 1, (int) ( $sess['day_number'] ?? 1 ) ),
								'day_label'           => (string) ( $sess['day_label'] ?? '' ),
								'title'               => (string) ( $sess['title'] ?? 'جلسه تمرینی' ),
								'discipline_code'     => (string) ( $sess['discipline_code'] ?? 'general' ),
								'target_duration_min' => (int) ( $sess['duration_minutes'] ?? 60 ),
								'coach_notes'         => (string) ( $sess['notes'] ?? '' ),
								'media_json'          => (string) wp_json_encode(
									array(
										'video_url' => (string) ( $sess['video_url'] ?? '' ),
										'audio_url' => (string) ( $sess['audio_url'] ?? '' ),
										'image_url' => (string) ( $sess['image_url'] ?? '' ),
									),
									JSON_UNESCAPED_UNICODE
								),
								'is_completed'        => 0,
								'sort_order'          => $order++,
								'created_at'          => $now,
								'updated_at'          => $now,
							)
						);
					} else {
						foreach ( $exercises as $ex ) {
							$ex_arr = is_array( $ex ) ? $ex : array( 'title' => (string) $ex );
							$this->workout_repo->save_item(
								array(
									'assignment_id'       => $assignment_id,
									'athlete_user_id'     => (int) $assignment->user_id,
									'coach_user_id'       => (int) $assignment->coach_user_id,
									'plan_version'        => $version,
									'source_session_id'   => (int) ( $sess['id'] ?? 0 ),
									'exercise_id'         => absint( $ex_arr['exercise_id'] ?? 0 ),
									'month_number'        => $m_num,
									'week_number'         => $w_num,
									'day_number'          => max( 1, (int) ( $sess['day_number'] ?? 1 ) ),
									'day_label'           => (string) ( $sess['day_label'] ?? '' ),
									'title'               => InputValidator::sanitize_text( (string) ( $ex_arr['title'] ?? $ex_arr['name'] ?? $sess['title'] ?? 'تمرین' ), 255 ),
									'discipline_code'     => (string) ( $sess['discipline_code'] ?? 'general' ),
									'target_sets'         => absint( $ex_arr['sets'] ?? 0 ),
									'target_reps'         => InputValidator::sanitize_text( (string) ( $ex_arr['reps'] ?? '' ), 64 ),
									'target_weight_kg'    => isset( $ex_arr['weight_kg'] ) && '' !== (string) $ex_arr['weight_kg'] ? (string) $ex_arr['weight_kg'] : null,
									'rest_seconds'        => absint( $ex_arr['rest_seconds'] ?? 0 ),
									'tempo'               => InputValidator::sanitize_text( (string) ( $ex_arr['tempo'] ?? '' ), 40 ),
									'target_distance_m'   => isset( $ex_arr['distance_m'] ) && '' !== (string) $ex_arr['distance_m'] ? (string) $ex_arr['distance_m'] : null,
									'target_pace'         => InputValidator::sanitize_text( (string) ( $ex_arr['pace'] ?? '' ), 40 ),
									'target_duration_min' => absint( $ex_arr['duration_min'] ?? $sess['duration_minutes'] ?? 0 ),
									'target_hr_zone'      => InputValidator::sanitize_text( (string) ( $ex_arr['hr_zone'] ?? '' ), 40 ),
									'interval_spec'       => InputValidator::sanitize_text( (string) ( $ex_arr['interval_spec'] ?? '' ), 255 ),
									'recovery_notes'      => InputValidator::sanitize_textarea( (string) ( $ex_arr['recovery_notes'] ?? '' ), 1000 ),
									'coach_notes'         => InputValidator::sanitize_textarea( (string) ( $ex_arr['notes'] ?? $sess['notes'] ?? '' ), 1500 ),
									'media_json'          => (string) wp_json_encode(
										array(
											'video_url' => (string) ( $ex_arr['video_url'] ?? $sess['video_url'] ?? '' ),
											'audio_url' => (string) ( $ex_arr['audio_url'] ?? $sess['audio_url'] ?? '' ),
											'image_url' => (string) ( $ex_arr['image_url'] ?? $sess['image_url'] ?? '' ),
										),
										JSON_UNESCAPED_UNICODE
									),
									'is_completed'        => 0,
									'sort_order'          => $order++,
									'created_at'          => $now,
									'updated_at'          => $now,
								)
							);
						}
					}
				}
			}
		}

		return $this->get_athlete_workout( $assignment_id );
	}

	/**
	 * Fetch customized workout items for an assignment with optional status filter.
	 *
	 * @param int    $assignment_id Assignment ID.
	 * @param string $filter        'all' | 'completed' | 'incomplete' | 'missed'.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public function get_athlete_workout( $assignment_id, $filter = 'all' ) {
		$actor_id      = get_current_user_id();
		$assignment_id = absint( $assignment_id );

		if ( ! $this->permissions->can_access_assignment( $actor_id, $assignment_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز مشاهده تمرین‌های این برنامه را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$assignment = $this->training_repo->find_assignment( $assignment_id );
		if ( ! $assignment ) {
			return new WP_Error( 'assignment_not_found', __( 'تخصیص برنامه یافت نشد.', 'notan-academy' ) );
		}

		$version = max( 1, absint( $assignment->plan_version ?? 1 ) );
		$rows    = $this->workout_repo->list_by_assignment( $assignment_id, $version );
		$items   = $this->format_items( $rows );
		$filter  = sanitize_key( (string) $filter );

		if ( 'completed' === $filter ) {
			return array_values( array_filter( $items, static function ( $it ) { return ! empty( $it['is_completed'] ); } ) );
		}
		if ( 'incomplete' === $filter ) {
			return array_values( array_filter( $items, static function ( $it ) { return empty( $it['is_completed'] ); } ) );
		}
		if ( 'missed' === $filter ) {
			return array_values(
				array_filter(
					$items,
					static function ( $it ) {
						$actual = is_array( $it['actual_metrics'] ) ? $it['actual_metrics'] : array();
						return empty( $it['is_completed'] ) && ! empty( $actual['missed'] );
					}
				)
			);
		}
		return $items;
	}

	/**
	 * Coach/Admin creates or edits ONE per-athlete workout item (never mutating templates or other athletes).
	 * Optionally clones defaults from an Exercise Library item (`exercise_id`).
	 *
	 * @param int                  $assignment_id Target assignment ID.
	 * @param array<string, mixed> $data          Item fields.
	 * @return array<string, mixed>|WP_Error
	 */
	public function save_athlete_workout_item( $assignment_id, array $data ) {
		$actor_id      = get_current_user_id();
		$assignment_id = absint( $assignment_id );

		$assignment = $this->training_repo->find_assignment( $assignment_id );
		if ( ! $assignment ) {
			return new WP_Error( 'assignment_not_found', __( 'تخصیص برنامه یافت نشد.', 'notan-academy' ) );
		}

		$is_admin_or_mgr = $this->permissions->can_manage_academy( $actor_id );
		$is_owner_coach  = $this->permissions->has_cap( $actor_id, 'notan_manage_training_plans' )
			&& ( (int) $assignment->coach_user_id === $actor_id || $this->permissions->is_coach_assigned_to_athlete( $actor_id, (int) $assignment->user_id ) );

		if ( ! $is_admin_or_mgr && ! $is_owner_coach ) {
			return new WP_Error( 'notan_forbidden', __( 'فقط مربی اختصاصی یا مدیر آکادمی مجاز به شخصی‌سازی تمرین‌های این ورزشکار هستند.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$item_id = absint( $data['id'] ?? 0 );
		if ( $item_id > 0 ) {
			$existing = $this->workout_repo->get_item( $item_id );
			if ( ! $existing || (int) $existing->assignment_id !== $assignment_id ) {
				return new WP_Error( 'workout_item_mismatch', __( 'آیتم تمرینی متعلق به این برنامه ورزشکار نیست.', 'notan-academy' ), array( 'status' => 403 ) );
			}
		}

		$exercise_id = absint( $data['exercise_id'] ?? 0 );
		$ex_snap     = $exercise_id > 0 ? $this->exercise_lib->snapshot_for_workout( $exercise_id ) : null;
		$title       = InputValidator::sanitize_text( (string) ( $data['title'] ?? ( $ex_snap['title'] ?? '' ) ), 255 );
		if ( '' === $title ) {
			return new WP_Error( 'workout_title_required', __( 'عنوان آیتم تمرینی الزامی است.', 'notan-academy' ) );
		}

		$media = isset( $data['media'] ) && is_array( $data['media'] )
			? $data['media']
			: ( $ex_snap ? $ex_snap['media'] : array() );

		$now     = current_time( 'mysql' );
		$version = max( 1, absint( $assignment->plan_version ?? 1 ) );
		$record  = array(
			'assignment_id'       => $assignment_id,
			'athlete_user_id'     => (int) $assignment->user_id,
			'coach_user_id'       => (int) $assignment->coach_user_id ?: $actor_id,
			'plan_version'        => $version,
			'source_session_id'   => absint( $data['source_session_id'] ?? 0 ),
			'exercise_id'         => $exercise_id,
			'month_number'        => max( 1, absint( $data['month_number'] ?? 1 ) ),
			'week_number'         => max( 1, absint( $data['week_number'] ?? 1 ) ),
			'day_number'          => max( 1, absint( $data['day_number'] ?? 1 ) ),
			'day_label'           => InputValidator::sanitize_text( (string) ( $data['day_label'] ?? '' ), 100 ),
			'title'               => $title,
			'discipline_code'     => sanitize_key( (string) ( $data['discipline_code'] ?? ( $ex_snap['discipline_code'] ?? 'general' ) ) ),
			'target_sets'         => max( 0, absint( $data['target_sets'] ?? ( $ex_snap['target_sets'] ?? 0 ) ) ),
			'target_reps'         => InputValidator::sanitize_text( (string) ( $data['target_reps'] ?? ( $ex_snap['target_reps'] ?? '' ) ), 64 ),
			'target_weight_kg'    => isset( $data['target_weight_kg'] ) && '' !== (string) $data['target_weight_kg'] ? number_format( (float) $data['target_weight_kg'], 2, '.', '' ) : null,
			'rest_seconds'        => max( 0, absint( $data['rest_seconds'] ?? ( $ex_snap['rest_seconds'] ?? 0 ) ) ),
			'tempo'               => InputValidator::sanitize_text( (string) ( $data['tempo'] ?? ( $ex_snap['tempo'] ?? '' ) ), 40 ),
			'target_distance_m'   => isset( $data['target_distance_m'] ) && '' !== (string) $data['target_distance_m'] ? number_format( (float) $data['target_distance_m'], 2, '.', '' ) : null,
			'target_pace'         => InputValidator::sanitize_text( (string) ( $data['target_pace'] ?? '' ), 40 ),
			'target_duration_min' => max( 0, absint( $data['target_duration_min'] ?? 0 ) ),
			'target_hr_zone'      => InputValidator::sanitize_text( (string) ( $data['target_hr_zone'] ?? '' ), 40 ),
			'interval_spec'       => InputValidator::sanitize_text( (string) ( $data['interval_spec'] ?? '' ), 255 ),
			'recovery_notes'      => InputValidator::sanitize_textarea( (string) ( $data['recovery_notes'] ?? ( $ex_snap['recovery_notes'] ?? '' ) ), 1000 ),
			'coach_notes'         => InputValidator::sanitize_textarea( (string) ( $data['coach_notes'] ?? ( $ex_snap['coach_notes'] ?? '' ) ), 1500 ),
			'media_json'          => (string) wp_json_encode( $media, JSON_UNESCAPED_UNICODE ),
			'sort_order'          => max( 0, absint( $data['sort_order'] ?? 0 ) ),
			'updated_at'          => $now,
		);
		if ( $item_id <= 0 ) {
			$record['is_completed'] = 0;
			$record['created_at']   = $now;
		}

		$saved_id = $this->workout_repo->save_item( $record, $item_id );
		if ( is_wp_error( $saved_id ) ) {
			return $saved_id;
		}

		$this->audit->log(
			'athlete_workout_customized',
			'athlete_workout_item',
			(int) $saved_id,
			array( 'assignment_id' => $assignment_id, 'athlete_user_id' => (int) $assignment->user_id ),
			$actor_id,
			'info'
		);

		$row = $this->workout_repo->get_item( (int) $saved_id );
		return $row ? $this->format_item( $row ) : array( 'id' => (int) $saved_id );
	}

	/**
	 * Delete a single per-athlete workout item cleanly.
	 *
	 * @param int $assignment_id Assignment ID.
	 * @param int $item_id       Item ID.
	 * @return bool|WP_Error
	 */
	public function delete_athlete_workout_item( $assignment_id, $item_id ) {
		$actor_id      = get_current_user_id();
		$assignment_id = absint( $assignment_id );
		$item_id       = absint( $item_id );
		$assignment    = $this->training_repo->find_assignment( $assignment_id );
		if ( ! $assignment ) {
			return new WP_Error( 'assignment_not_found', __( 'تخصیص برنامه یافت نشد.', 'notan-academy' ) );
		}
		if ( ! $this->permissions->can_manage_academy( $actor_id ) && (int) $assignment->coach_user_id !== $actor_id ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز حذف تمرین این ورزشکار را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}
		$item = $this->workout_repo->get_item( $item_id );
		if ( ! $item || (int) $item->assignment_id !== $assignment_id ) {
			return new WP_Error( 'workout_item_mismatch', __( 'آیتم تمرینی متعلق به این برنامه نیست.', 'notan-academy' ), array( 'status' => 403 ) );
		}
		return $this->workout_repo->delete_item( $item_id );
	}

	/**
	 * Student (or coach) logs performance metrics & marks a customized workout item completed/missed.
	 *
	 * @param int                  $item_id Workout item ID.
	 * @param array<string, mixed> $payload Completion status, actual sets/reps/weight/distance/pace/duration/RPE/feedback/missed.
	 * @return array<string, mixed>|WP_Error
	 */
	public function log_item_performance( $item_id, array $payload ) {
		$actor_id = get_current_user_id();
		$item_id  = absint( $item_id );
		$item     = $this->workout_repo->get_item( $item_id );
		if ( ! $item ) {
			return new WP_Error( 'workout_item_not_found', __( 'آیتم تمرینی یافت نشد.', 'notan-academy' ) );
		}

		if ( ! $this->permissions->can_access_assignment( $actor_id, (int) $item->assignment_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز ثبت گزارش اجرای این تمرین را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$is_completed = array_key_exists( 'is_completed', $payload )
			? ( ! empty( $payload['is_completed'] ) ? 1 : 0 )
			: ( empty( $item->is_completed ) ? 1 : 0 );

		$existing_actual = json_decode( (string) ( $item->actual_metrics_json ?? '{}' ), true );
		$existing_actual = is_array( $existing_actual ) ? $existing_actual : array();

		$actual = array_merge(
			$existing_actual,
			array(
				'sets'         => isset( $payload['actual_sets'] ) ? absint( $payload['actual_sets'] ) : ( $existing_actual['sets'] ?? (int) ( $item->target_sets ?? 0 ) ),
				'reps'         => isset( $payload['actual_reps'] ) ? InputValidator::sanitize_text( (string) $payload['actual_reps'], 64 ) : ( $existing_actual['reps'] ?? (string) ( $item->target_reps ?? '' ) ),
				'weight_kg'    => isset( $payload['actual_weight_kg'] ) && '' !== (string) $payload['actual_weight_kg'] ? (float) $payload['actual_weight_kg'] : ( $existing_actual['weight_kg'] ?? null ),
				'distance_m'   => isset( $payload['actual_distance_m'] ) && '' !== (string) $payload['actual_distance_m'] ? (float) $payload['actual_distance_m'] : ( $existing_actual['distance_m'] ?? null ),
				'pace'         => isset( $payload['actual_pace'] ) ? InputValidator::sanitize_text( (string) $payload['actual_pace'], 40 ) : ( $existing_actual['pace'] ?? '' ),
				'duration_min' => isset( $payload['actual_duration_min'] ) ? absint( $payload['actual_duration_min'] ) : ( $existing_actual['duration_min'] ?? 0 ),
				'rpe'          => isset( $payload['rpe'] ) ? max( 1, min( 10, absint( $payload['rpe'] ) ) ) : ( $existing_actual['rpe'] ?? null ),
				'missed'       => ! empty( $payload['missed'] ),
			)
		);

		$now = current_time( 'mysql' );
		$this->workout_repo->save_item(
			array(
				'is_completed'        => $is_completed,
				'completed_at'        => $is_completed ? $now : null,
				'actual_metrics_json' => (string) wp_json_encode( $actual, JSON_UNESCAPED_UNICODE ),
				'athlete_feedback'    => isset( $payload['athlete_feedback'] ) ? InputValidator::sanitize_textarea( (string) $payload['athlete_feedback'], 1000 ) : (string) ( $item->athlete_feedback ?? '' ),
				'updated_at'          => $now,
			),
			$item_id
		);

		$updated = $this->workout_repo->get_item( $item_id );
		return $updated ? $this->format_item( $updated ) : array( 'id' => $item_id, 'is_completed' => (bool) $is_completed );
	}

	/**
	 * Pause or resume an athlete's assigned plan without losing workout logs.
	 *
	 * @param int    $assignment_id Assignment ID.
	 * @param string $action        'pause' | 'resume'.
	 * @return array<string, mixed>|WP_Error
	 */
	public function set_assignment_status( $assignment_id, $action ) {
		global $wpdb;
		$actor_id      = get_current_user_id();
		$assignment_id = absint( $assignment_id );
		$assignment    = $this->training_repo->find_assignment( $assignment_id );
		if ( ! $assignment ) {
			return new WP_Error( 'assignment_not_found', __( 'تخصیص برنامه یافت نشد.', 'notan-academy' ) );
		}
		if ( ! $this->permissions->can_manage_academy( $actor_id ) && (int) $assignment->coach_user_id !== $actor_id ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز تغییر وضعیت این برنامه را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$new_status = ( 'pause' === $action ) ? 'paused' : 'active';
		$assign_t   = Notan_Academy_Schema::table( 'athlete_assignments' );
		$cols       = (array) $wpdb->get_col( "SHOW COLUMNS FROM {$assign_t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$update     = array( 'status' => $new_status );
		$formats    = array( '%s' );
		if ( in_array( 'paused_at', $cols, true ) ) {
			$update['paused_at'] = ( 'paused' === $new_status ) ? current_time( 'mysql' ) : null;
			$formats[]           = '%s';
		}
		$wpdb->update( $assign_t, $update, array( 'id' => $assignment_id ), $formats, array( '%d' ) );

		$this->audit->log( 'assignment_status_changed', 'assignment', $assignment_id, array( 'status' => $new_status ), $actor_id, 'notice' );
		return array( 'assignment_id' => $assignment_id, 'status' => $new_status );
	}

	/**
	 * Format collection of workout items.
	 *
	 * @param array<int, object> $rows Rows.
	 * @return array<int, array<string, mixed>>
	 */
	private function format_items( array $rows ) {
		return array_map( array( $this, 'format_item' ), $rows );
	}

	/**
	 * Format single workout item.
	 *
	 * @param object $row Row.
	 * @return array<string, mixed>
	 */
	public function format_item( $row ) {
		$media  = json_decode( (string) ( $row->media_json ?? '{}' ), true );
		$actual = json_decode( (string) ( $row->actual_metrics_json ?? '{}' ), true );
		return array(
			'id'                  => (int) ( $row->id ?? 0 ),
			'assignment_id'       => (int) ( $row->assignment_id ?? 0 ),
			'athlete_user_id'     => (int) ( $row->athlete_user_id ?? 0 ),
			'coach_user_id'       => (int) ( $row->coach_user_id ?? 0 ),
			'plan_version'        => (int) ( $row->plan_version ?? 1 ),
			'exercise_id'         => (int) ( $row->exercise_id ?? 0 ),
			'month_number'        => (int) ( $row->month_number ?? 1 ),
			'week_number'         => (int) ( $row->week_number ?? 1 ),
			'day_number'          => (int) ( $row->day_number ?? 1 ),
			'day_label'           => (string) ( $row->day_label ?? '' ),
			'title'               => (string) ( $row->title ?? '' ),
			'discipline_code'     => (string) ( $row->discipline_code ?? 'general' ),
			'target_sets'         => (int) ( $row->target_sets ?? 0 ),
			'target_reps'         => (string) ( $row->target_reps ?? '' ),
			'target_weight_kg'    => $row->target_weight_kg ?? null,
			'rest_seconds'        => (int) ( $row->rest_seconds ?? 0 ),
			'tempo'               => (string) ( $row->tempo ?? '' ),
			'target_distance_m'   => $row->target_distance_m ?? null,
			'target_pace'         => (string) ( $row->target_pace ?? '' ),
			'target_duration_min' => (int) ( $row->target_duration_min ?? 0 ),
			'target_hr_zone'      => (string) ( $row->target_hr_zone ?? '' ),
			'interval_spec'       => (string) ( $row->interval_spec ?? '' ),
			'recovery_notes'      => (string) ( $row->recovery_notes ?? '' ),
			'coach_notes'         => (string) ( $row->coach_notes ?? '' ),
			'media'               => is_array( $media ) ? $media : array(),
			'is_completed'        => ! empty( $row->is_completed ),
			'completed_at'        => $row->completed_at ?? null,
			'actual_metrics'      => is_array( $actual ) ? $actual : array(),
			'athlete_feedback'    => (string) ( $row->athlete_feedback ?? '' ),
		);
	}
}
