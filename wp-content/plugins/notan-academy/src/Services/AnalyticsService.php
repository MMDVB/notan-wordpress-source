<?php
/**
 * Notan Academy — Live SQL Analytics & KPI Service (Phase 5)
 *
 * Computes real-time KPIs for Academy Admin, Coaches, and Athletes directly
 * from repository and database tables. Zero fabricated numbers or placeholders.
 *
 * @package NotanAcademy\Services
 * @since   2.0.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Repositories\AthleteWorkoutRepository;
use Notan_Academy_Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AnalyticsService {

	private $payments;
	private $workout_repo;

	public function __construct( PaymentService $payments, $workout_repo = null ) {
		$this->payments     = $payments;
		$this->workout_repo = ( $workout_repo instanceof AthleteWorkoutRepository ) ? $workout_repo : new AthleteWorkoutRepository();
	}

	/**
	 * Academy-wide KPI snapshot derived exclusively from live database queries.
	 *
	 * @return array<string, mixed>
	 */
	public function get_academy_overview_kpis() {
		$athletes_t = Notan_Academy_Schema::table( 'athletes' );
		$coaches_t  = Notan_Academy_Schema::table( 'coaches' );
		$classes_t  = Notan_Academy_Schema::table( 'classes' );
		$subs_t     = Notan_Academy_Schema::table( 'subscriptions' );
		$assign_t   = Notan_Academy_Schema::table( 'athlete_assignments' );
		$reports_t  = Notan_Academy_Schema::table( 'weekly_reports' );
		$att_t      = Notan_Academy_Schema::table( 'attendance' );

		$fin = $this->payments->calculate_financial_summary();

		$athletes_sql       = $this->has_column( $athletes_t, 'status' )
			? "SELECT COUNT(*) FROM {$athletes_t} WHERE status = 'active'"
			: "SELECT COUNT(*) FROM {$athletes_t}";
		$coaches_sql        = $this->has_column( $coaches_t, 'status' )
			? "SELECT COUNT(*) FROM {$coaches_t} WHERE status = 'active'"
			: "SELECT COUNT(*) FROM {$coaches_t} WHERE is_active = 1";
		$athletes_count     = $this->scalar_count( $athletes_sql, $athletes_t );
		$coaches_count      = $this->scalar_count( $coaches_sql, $coaches_t );
		$classes_count      = $this->scalar_count( "SELECT COUNT(*) FROM {$classes_t} WHERE status IN ('publish', 'open', 'active')", $classes_t );
		$active_subs_count  = $this->scalar_count( "SELECT COUNT(*) FROM {$subs_t} WHERE status = 'active'", $subs_t );
		$active_programs    = $this->scalar_count( "SELECT COUNT(*) FROM {$assign_t} WHERE status = 'active'", $assign_t );
		$pending_reports    = $this->scalar_count( "SELECT COUNT(*) FROM {$reports_t} WHERE replied_at IS NULL AND (coach_reply IS NULL OR coach_reply = '')", $reports_t );
		$attendance_present = $this->scalar_count( "SELECT COUNT(*) FROM {$att_t} WHERE status IN ('present', 'late')", $att_t );

		return array(
			'athletes_active'      => $athletes_count,
			'coaches_active'       => $coaches_count,
			'classes_open'         => $classes_count,
			'subscriptions_active' => $active_subs_count,
			'programs_active'      => $active_programs,
			'reports_pending'      => $pending_reports,
			'attendance_sessions'  => $attendance_present,
			'net_revenue_toman'    => (int) $fin['net_revenue_toman'],
			'transactions_count'   => (int) $fin['transactions_count'],
		);
	}

	/**
	 * Coach-scoped KPIs (zero visibility into academy-wide revenue).
	 *
	 * @param int $coach_user_id Coach WP user ID.
	 * @return array<string, int>
	 */
	public function get_coach_kpis( $coach_user_id ) {
		global $wpdb;
		$coach_user_id = absint( $coach_user_id );
		if ( $coach_user_id <= 0 ) {
			return array( 'assigned_athletes' => 0, 'classes_count' => 0, 'pending_reports' => 0, 'sessions_recorded' => 0 );
		}

		$assign_t   = Notan_Academy_Schema::table( 'athlete_assignments' );
		$athletes_t = Notan_Academy_Schema::table( 'athletes' );
		$classes_t  = Notan_Academy_Schema::table( 'classes' );
		$reports_t  = Notan_Academy_Schema::table( 'weekly_reports' );
		$att_t      = Notan_Academy_Schema::table( 'attendance' );

		$assigned_uids = array();
		if ( $this->table_exists( $athletes_t ) ) {
			$direct = $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM {$athletes_t} WHERE coach_user_id = %d AND status != 'archived'", $coach_user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( (array) $direct as $uid ) {
				if ( absint( $uid ) > 0 ) {
					$assigned_uids[] = absint( $uid );
				}
			}
		}
		if ( $this->table_exists( $assign_t ) ) {
			$prog_uids = $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM {$assign_t} WHERE coach_user_id = %d AND status = 'active'", $coach_user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( (array) $prog_uids as $uid ) {
				if ( absint( $uid ) > 0 ) {
					$assigned_uids[] = absint( $uid );
				}
			}
		}
		$assigned = count( array_unique( $assigned_uids ) );
		$classes  = $this->table_exists( $classes_t )
			? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$classes_t} WHERE coach_user_id = %d AND status != 'archived'", $coach_user_id ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			: 0;
		$pending  = ( $this->table_exists( $reports_t ) && $this->table_exists( $assign_t ) )
			? (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$reports_t} r INNER JOIN {$assign_t} a ON r.assignment_id = a.id WHERE a.coach_user_id = %d AND r.replied_at IS NULL AND (r.coach_reply IS NULL OR r.coach_reply = '')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$coach_user_id
				)
			)
			: 0;
		$recorded = $this->table_exists( $att_t )
			? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$att_t} WHERE coach_user_id = %d", $coach_user_id ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			: 0;

		return array(
			'assigned_athletes' => $assigned,
			'classes_count'     => $classes,
			'pending_reports'   => $pending,
			'sessions_recorded' => $recorded,
		);
	}

	/**
	 * Athlete-scoped KPIs.
	 *
	 * @param int $athlete_user_id Athlete WP user ID.
	 * @return array<string, int>
	 */
	public function get_athlete_kpis( $athlete_user_id ) {
		global $wpdb;
		$athlete_user_id = absint( $athlete_user_id );
		if ( $athlete_user_id <= 0 ) {
			return array( 'active_programs' => 0, 'enrolled_classes' => 0, 'remaining_sessions' => 0, 'reports_submitted' => 0 );
		}

		$assign_t  = Notan_Academy_Schema::table( 'athlete_assignments' );
		$enr_t     = Notan_Academy_Schema::table( 'class_enrollments' );
		$reports_t = Notan_Academy_Schema::table( 'weekly_reports' );

		$programs  = $this->table_exists( $assign_t )
			? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$assign_t} WHERE user_id = %d AND status = 'active'", $athlete_user_id ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			: 0;
		$classes   = $this->table_exists( $enr_t )
			? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$enr_t} WHERE user_id = %d AND status = 'active'", $athlete_user_id ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			: 0;
		$remaining = $this->table_exists( $assign_t )
			? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(remaining_sessions), 0) FROM {$assign_t} WHERE user_id = %d AND status = 'active'", $athlete_user_id ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			: 0;
		$reports   = $this->table_exists( $reports_t )
			? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$reports_t} WHERE user_id = %d", $athlete_user_id ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			: 0;

		return array(
			'active_programs'    => $programs,
			'enrolled_classes'   => $classes,
			'remaining_sessions' => $remaining,
			'reports_submitted'  => $reports,
		);
	}

	/**
	 * Real monthly revenue breakdown for lightweight SVG chart rendering (last 6 months).
	 *
	 * @return array<int, array{month: string, amount: int}>
	 */
	public function get_monthly_revenue_series() {
		$rows   = $this->payments->list_payments( array( 'limit' => 500 ) );
		$bucket = array();
		for ( $i = 5; $i >= 0; $i-- ) {
			$ym            = gmdate( 'Y-m', strtotime( "-{$i} months" ) );
			$bucket[ $ym ] = 0;
		}
		foreach ( $rows as $r ) {
			if ( in_array( (string) ( $r['status'] ?? '' ), array( 'failed', 'cancelled', 'refunded' ), true ) ) {
				continue;
			}
			$dt = substr( (string) ( $r['created_at'] ?? '' ), 0, 7 );
			if ( isset( $bucket[ $dt ] ) ) {
				$net           = max( 0, (int) ( $r['amount_toman'] ?? 0 ) - (int) ( $r['discount_toman'] ?? 0 ) + (int) ( $r['tax_toman'] ?? 0 ) - (int) ( $r['refund_amount_toman'] ?? 0 ) );
				$bucket[ $dt ] += $net;
			}
		}
		$series = array();
		foreach ( $bucket as $month => $amount ) {
			$series[] = array( 'month' => $month, 'amount' => $amount );
		}
		return $series;
	}

	/**
	 * Compute live workout completion & progress trend metrics for an athlete.
	 *
	 * @param int $athlete_user_id Athlete WP user ID.
	 * @return array<string, mixed>
	 */
	public function get_athlete_progress_metrics( $athlete_user_id ) {
		global $wpdb;
		$athlete_user_id = absint( $athlete_user_id );
		$assign_t        = Notan_Academy_Schema::table( 'athlete_assignments' );
		$reports_t       = Notan_Academy_Schema::table( 'weekly_reports' );

		$total_items     = 0;
		$completed_items = 0;
		$missed_items    = 0;

		if ( $this->table_exists( $assign_t ) ) {
			$assign_ids = $wpdb->get_col(
				$wpdb->prepare( "SELECT id FROM {$assign_t} WHERE user_id = %d AND status IN ('active', 'completed')", $athlete_user_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
			foreach ( (array) $assign_ids as $aid ) {
				foreach ( $this->workout_repo->list_by_assignment( absint( $aid ) ) as $item ) {
					$total_items++;
					if ( ! empty( $item->is_completed ) ) {
						$completed_items++;
					} else {
						$act = json_decode( (string) ( $item->actual_metrics_json ?? '{}' ), true );
						if ( is_array( $act ) && ! empty( $act['missed'] ) ) {
							$missed_items++;
						}
					}
				}
			}
		}

		$report_series = array();
		if ( $this->table_exists( $reports_t ) ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, completion_percent, created_at FROM {$reports_t} WHERE user_id = %d ORDER BY id ASC LIMIT 12", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$athlete_user_id
				)
			);
			foreach ( (array) $rows as $r ) {
				$meta            = get_option( 'notan_academy_weekly_report_meta_' . (int) $r->id, array() );
				$report_series[] = array(
					'report_id'          => (int) $r->id,
					'completion_percent' => (int) $r->completion_percent,
					'metrics'            => is_array( $meta ) && isset( $meta['metrics'] ) ? $meta['metrics'] : array(),
					'created_at'         => (string) $r->created_at,
				);
			}
		}

		$completion_pct = $total_items > 0 ? (int) round( ( $completed_items / $total_items ) * 100 ) : 0;
		return array(
			'total_items'        => $total_items,
			'completed_items'    => $completed_items,
			'incomplete_items'   => max( 0, $total_items - $completed_items ),
			'missed_items'       => $missed_items,
			'completion_percent' => $completion_pct,
			'weekly_trend'       => $report_series,
		);
	}

	/**
	 * Compute coach-scoped adherence overview across assigned athletes.
	 *
	 * @param int $coach_user_id Coach WP user ID.
	 * @return array<string, mixed>
	 */
	public function get_coach_adherence_overview( $coach_user_id ) {
		global $wpdb;
		$coach_user_id = absint( $coach_user_id );
		$assign_t      = Notan_Academy_Schema::table( 'athlete_assignments' );
		if ( $coach_user_id <= 0 || ! $this->table_exists( $assign_t ) ) {
			return array( 'assignments_count' => 0, 'avg_completion_percent' => 0 );
		}

		$assign_ids = $wpdb->get_col(
			$wpdb->prepare( "SELECT id FROM {$assign_t} WHERE coach_user_id = %d AND status = 'active'", $coach_user_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		$total_items = 0;
		$done_items  = 0;
		foreach ( (array) $assign_ids as $aid ) {
			foreach ( $this->workout_repo->list_by_assignment( absint( $aid ) ) as $item ) {
				$total_items++;
				if ( ! empty( $item->is_completed ) ) {
					$done_items++;
				}
			}
		}
		return array(
			'assignments_count'      => count( (array) $assign_ids ),
			'avg_completion_percent' => $total_items > 0 ? (int) round( ( $done_items / $total_items ) * 100 ) : 0,
		);
	}

	private function table_exists( $table_name ) {
		global $wpdb;
		return ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) === $table_name );
	}

	private function has_column( $table_name, $column_name ) {
		global $wpdb;
		if ( ! $this->table_exists( $table_name ) ) {
			return false;
		}
		$cols = $wpdb->get_col( "SHOW COLUMNS FROM {$table_name}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $cols ) && in_array( $column_name, $cols, true );
	}

	private function scalar_count( $sql, $table_name ) {
		global $wpdb;
		if ( ! $this->table_exists( $table_name ) ) {
			return 0;
		}
		return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}
}
