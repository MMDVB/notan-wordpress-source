<?php
/**
 * Notan Academy — Subscription Plan Repository
 *
 * @package NotanAcademy\Repositories
 * @since   2.0.0
 */

namespace NotanAcademy\Repositories;

use NotanAcademy\Database\BaseRepository;
use Notan_Academy_Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SubscriptionPlanRepository extends BaseRepository {

	protected function get_table_suffix() {
		return 'subscription_plans';
	}

	protected function get_column_formats() {
		return array(
			'title'                     => '%s',
			'slug'                      => '%s',
			'sport_id'                  => '%d',
			'duration_days'             => '%d',
			'price_toman'               => '%d',
			'wc_product_id'             => '%d',
			'includes_online_plans'     => '%d',
			'includes_inperson_classes' => '%d',
			'description'               => '%s',
			'plan_type'                 => '%s',
			'sessions_count'            => '%d',
			'eligible_classes_json'     => '%s',
			'eligible_sports_json'      => '%s',
			'renewal_settings_json'     => '%s',
			'grace_period_days'         => '%d',
			'visibility'                => '%s',
			'is_promotional'            => '%d',
			'status'                    => '%s',
			'created_at'                => '%s',
		);
	}

	/**
	 * List plans optionally filtered by status, visibility, or sport.
	 *
	 * @param array<string, mixed> $args Filters: status, visibility, sport_id, wc_product_id.
	 * @return array<int, object>
	 */
	public function list_plans( array $args = array() ) {
		global $wpdb;
		if ( ! $this->table_exists() ) {
			return array();
		}

		$table   = $this->table();
		$sport_t = Notan_Academy_Schema::table( 'sports' );
		$where   = array( '1 = 1' );
		$params  = array();

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'p.status = %s';
			$params[] = sanitize_key( (string) $args['status'] );
		}
		if ( ! empty( $args['visibility'] ) && $this->has_column( 'visibility' ) ) {
			$where[]  = 'p.visibility = %s';
			$params[] = sanitize_key( (string) $args['visibility'] );
		}
		if ( ! empty( $args['sport_id'] ) ) {
			$where[]  = 'p.sport_id = %d';
			$params[] = absint( $args['sport_id'] );
		}
		if ( ! empty( $args['wc_product_id'] ) ) {
			$where[]  = 'p.wc_product_id = %d';
			$params[] = absint( $args['wc_product_id'] );
		}

		$sql = "SELECT p.*, s.name AS sport_name
			FROM {$table} p
			LEFT JOIN {$sport_t} s ON p.sport_id = s.id
			WHERE " . implode( ' AND ', $where ) . '
			ORDER BY p.price_toman ASC, p.id DESC'; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$rows = empty( $params )
			? $wpdb->get_results( $sql ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			: $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Fetch all active public subscription plans.
	 *
	 * @return array<int, object>
	 */
	public function list_active() {
		return $this->list_plans( array( 'status' => 'active' ) );
	}
}
