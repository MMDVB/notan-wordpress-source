<?php
/**
 * Notan Academy — Per-Athlete Customized Workout Items Repository
 *
 * Stores strictly isolated per-athlete/per-assignment workout items so coach
 * edits for Athlete A NEVER mutate reusable exercises, training plan templates,
 * or Athlete B's customized workout items.
 *
 * Uses `wp_notan_athlete_workout_items` on 2.6.0 DB, or `notan_academy_athlete_workouts_fallback`
 * on unmigrated 2.0.0 DBs.
 *
 * @package NotanAcademy\Repositories
 * @since   2.1.0
 */

namespace NotanAcademy\Repositories;

use NotanAcademy\Database\BaseRepository;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AthleteWorkoutRepository extends BaseRepository {

	const FALLBACK_OPTION = 'notan_academy_athlete_workouts_fallback';

	protected function get_table_suffix() {
		return 'athlete_workout_items';
	}

	protected function get_column_formats() {
		return array(
			'assignment_id'       => '%d',
			'athlete_user_id'     => '%d',
			'coach_user_id'       => '%d',
			'plan_version'        => '%d',
			'source_session_id'   => '%d',
			'exercise_id'         => '%d',
			'month_number'        => '%d',
			'week_number'         => '%d',
			'day_number'          => '%d',
			'day_label'           => '%s',
			'title'               => '%s',
			'discipline_code'     => '%s',
			'target_sets'         => '%d',
			'target_reps'         => '%s',
			'target_weight_kg'    => '%s',
			'rest_seconds'        => '%d',
			'tempo'               => '%s',
			'target_distance_m'   => '%s',
			'target_pace'         => '%s',
			'target_duration_min' => '%d',
			'target_hr_zone'      => '%s',
			'interval_spec'       => '%s',
			'recovery_notes'      => '%s',
			'coach_notes'         => '%s',
			'media_json'          => '%s',
			'is_completed'        => '%d',
			'completed_at'        => '%s',
			'actual_metrics_json' => '%s',
			'athlete_feedback'    => '%s',
			'sort_order'          => '%d',
			'created_at'          => '%s',
			'updated_at'          => '%s',
		);
	}

	/**
	 * List customized workout items strictly scoped to a single assignment & athlete.
	 *
	 * @param int      $assignment_id   Assignment ID.
	 * @param int|null $plan_version    Optional version filter.
	 * @return array<int, object>
	 */
	public function list_by_assignment( $assignment_id, $plan_version = null ) {
		global $wpdb;
		$assignment_id = absint( $assignment_id );
		if ( $assignment_id <= 0 ) {
			return array();
		}

		if ( $this->table_exists() ) {
			if ( null !== $plan_version ) {
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT * FROM {$this->table()} WHERE assignment_id = %d AND plan_version = %d ORDER BY month_number ASC, week_number ASC, day_number ASC, sort_order ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$assignment_id,
						absint( $plan_version )
					)
				);
			} else {
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT * FROM {$this->table()} WHERE assignment_id = %d ORDER BY month_number ASC, week_number ASC, day_number ASC, sort_order ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$assignment_id
					)
				);
			}
			return is_array( $rows ) ? $rows : array();
		}

		$all = get_option( self::FALLBACK_OPTION, array() );
		if ( ! is_array( $all ) ) {
			return array();
		}
		$out = array();
		foreach ( $all as $row ) {
			$obj = (object) $row;
			if ( (int) ( $obj->assignment_id ?? 0 ) !== $assignment_id ) {
				continue;
			}
			if ( null !== $plan_version && (int) ( $obj->plan_version ?? 1 ) !== absint( $plan_version ) ) {
				continue;
			}
			$out[] = $obj;
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return array( (int) ( $a->month_number ?? 1 ), (int) ( $a->week_number ?? 1 ), (int) ( $a->day_number ?? 1 ), (int) ( $a->sort_order ?? 0 ), (int) ( $a->id ?? 0 ) )
					<=> array( (int) ( $b->month_number ?? 1 ), (int) ( $b->week_number ?? 1 ), (int) ( $b->day_number ?? 1 ), (int) ( $b->sort_order ?? 0 ), (int) ( $b->id ?? 0 ) );
			}
		);
		return $out;
	}

	/**
	 * Fetch single item by ID.
	 *
	 * @param int $item_id Item ID.
	 * @return object|null
	 */
	public function get_item( $item_id ) {
		$item_id = absint( $item_id );
		if ( $item_id <= 0 ) {
			return null;
		}
		if ( $this->table_exists() ) {
			return $this->find_by_id( $item_id );
		}
		$all = get_option( self::FALLBACK_OPTION, array() );
		if ( is_array( $all ) && isset( $all[ $item_id ] ) ) {
			return (object) $all[ $item_id ];
		}
		return null;
	}

	/**
	 * Save (insert or update) a per-athlete workout item.
	 *
	 * @param array<string, mixed> $record Item payload.
	 * @param int                  $id     Optional existing item ID.
	 * @return int|WP_Error Item ID.
	 */
	public function save_item( array $record, $id = 0 ) {
		$id = absint( $id );
		if ( $this->table_exists() ) {
			if ( $id > 0 ) {
				$res = $this->update( $record, array( 'id' => $id ) );
				return is_wp_error( $res ) ? $res : $id;
			}
			return $this->insert( $record );
		}

		$all = get_option( self::FALLBACK_OPTION, array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		if ( $id <= 0 ) {
			$max = empty( $all ) ? 0 : max( array_map( 'absint', array_keys( $all ) ) );
			$id  = $max + 1;
			$record['id'] = $id;
		} else {
			$existing = isset( $all[ $id ] ) && is_array( $all[ $id ] ) ? $all[ $id ] : array();
			$record   = array_merge( $existing, $record, array( 'id' => $id ) );
		}
		$all[ $id ] = $record;
		update_option( self::FALLBACK_OPTION, $all, false );
		return $id;
	}

	/**
	 * Delete a per-athlete workout item by ID.
	 *
	 * @param int $item_id Item ID.
	 * @return bool|WP_Error
	 */
	public function delete_item( $item_id ) {
		$item_id = absint( $item_id );
		if ( $item_id <= 0 ) {
			return false;
		}
		if ( $this->table_exists() ) {
			$res = $this->delete_where( array( 'id' => $item_id ) );
			return is_wp_error( $res ) ? $res : ( $res > 0 );
		}
		$all = get_option( self::FALLBACK_OPTION, array() );
		if ( ! is_array( $all ) || ! isset( $all[ $item_id ] ) ) {
			return false;
		}
		unset( $all[ $item_id ] );
		update_option( self::FALLBACK_OPTION, $all, false );
		return true;
	}
}
