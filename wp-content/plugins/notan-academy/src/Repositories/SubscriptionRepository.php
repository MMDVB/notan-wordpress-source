<?php
/**
 * Notan Academy — Athlete Subscription Repository
 *
 * @package NotanAcademy\Repositories
 * @since   2.0.0
 */

namespace NotanAcademy\Repositories;

use NotanAcademy\Database\BaseRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SubscriptionRepository extends BaseRepository {

	protected function get_table_suffix() {
		return 'subscriptions';
	}

	protected function get_column_formats() {
		return array(
			'user_id'              => '%d',
			'plan_id'              => '%d',
			'plan_title'           => '%s',
			'wc_order_id'          => '%d',
			'wc_product_id'        => '%d',
			'start_date'           => '%s',
			'expiry_date'          => '%s',
			'sessions_total'       => '%d',
			'sessions_remaining'   => '%d',
			'price_paid_toman'     => '%d',
			'discount_toman'       => '%d',
			'tax_toman'            => '%d',
			'grace_until'          => '%s',
			'invoice_ref'          => '%s',
			'notes'                => '%s',
			'cancelled_at'         => '%s',
			'refunded_at'          => '%s',
			'suspended_at'         => '%s',
			'status'               => '%s',
			'source'               => '%s',
			'notified_expiring_at' => '%s',
			'notified_expired_at'  => '%s',
			'created_at'           => '%s',
			'updated_at'           => '%s',
		);
	}

	/**
	 * Fetch active subscription for a user (ordered by latest expiry_date).
	 *
	 * @param int $user_id Athlete WP user ID.
	 * @return object|null
	 */
	public function find_active_for_user( $user_id ) {
		global $wpdb;
		$user_id = absint( $user_id );
		if ( $user_id <= 0 || ! $this->table_exists() ) {
			return null;
		}
		$table = $this->table();
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE user_id = %d AND status = 'active' ORDER BY expiry_date DESC, id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id
			)
		);
	}

	/**
	 * Fetch all subscriptions for a user ordered newest first.
	 *
	 * @param int $user_id Athlete WP user ID.
	 * @return array<int, object>
	 */
	public function find_by_user( $user_id ) {
		global $wpdb;
		$user_id = absint( $user_id );
		if ( $user_id <= 0 || ! $this->table_exists() ) {
			return array();
		}
		$table = $this->table();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE user_id = %d ORDER BY id DESC LIMIT 100", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id
			)
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * List subscriptions with optional user, status, source filters.
	 *
	 * @param array<string, mixed> $args Filters: user_id, status, search, page, per_page.
	 * @return array{items: array<int, object>, total: int, page: int, per_page: int, total_pages: int}
	 */
	public function search_subscriptions( array $args = array() ) {
		global $wpdb;
		$page     = max( 1, absint( isset( $args['page'] ) ? $args['page'] : 1 ) );
		$per_page = max( 1, min( 200, absint( isset( $args['per_page'] ) ? $args['per_page'] : 30 ) ) );

		if ( ! $this->table_exists() ) {
			return array( 'items' => array(), 'total' => 0, 'page' => $page, 'per_page' => $per_page, 'total_pages' => 0 );
		}

		$table  = $this->table();
		$users  = $wpdb->users;
		$where  = array( '1 = 1' );
		$params = array();

		if ( ! empty( $args['user_id'] ) ) {
			$where[]  = 'sub.user_id = %d';
			$params[] = absint( $args['user_id'] );
		}
		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'sub.status = %s';
			$params[] = sanitize_key( (string) $args['status'] );
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( sanitize_text_field( (string) $args['search'] ) ) . '%';
			$where[]  = '(sub.plan_title LIKE %s OR u.display_name LIKE %s OR u.user_email LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );
		$total     = empty( $params )
			? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} sub LEFT JOIN {$users} u ON sub.user_id = u.ID WHERE {$where_sql}" ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			: (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} sub LEFT JOIN {$users} u ON sub.user_id = u.ID WHERE {$where_sql}", $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$offset   = ( $page - 1 ) * $per_page;
		$data_sql = "SELECT sub.*, u.display_name, u.user_email
			FROM {$table} sub
			LEFT JOIN {$users} u ON sub.user_id = u.ID
			WHERE {$where_sql}
			ORDER BY sub.id DESC
			LIMIT %d OFFSET %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$items = $wpdb->get_results( $wpdb->prepare( $data_sql, array_merge( $params, array( $per_page, $offset ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return array(
			'items'       => is_array( $items ) ? $items : array(),
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => $total > 0 ? (int) ceil( $total / $per_page ) : 0,
		);
	}
}
