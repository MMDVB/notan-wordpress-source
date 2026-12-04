<?php
/**
 * Notan Academy — Coach Repository
 *
 * Manages `wp_notan_coaches` while preserving CPT `trainer` links and Coach Linker semantics.
 *
 * @package NotanAcademy\Repositories
 * @since   2.0.0
 */

namespace NotanAcademy\Repositories;

use NotanAcademy\Database\BaseRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CoachRepository extends BaseRepository {

	protected function get_table_suffix() {
		return 'coaches';
	}

	protected function get_column_formats() {
		return array(
			'user_id'           => '%d',
			'wp_post_id'        => '%d',
			'full_name'         => '%s',
			'specialty'         => '%s',
			'discipline_code'   => '%s',
			'experience_label'  => '%s',
			'experience_years'  => '%d',
			'credential'        => '%s',
			'mobile'            => '%s',
			'bio'               => '%s',
			'email'             => '%s',
			'avatar_id'         => '%d',
			'certifications'    => '%s',
			'qualifications'    => '%s',
			'social_links_json' => '%s',
			'availability_json' => '%s',
			'sports_ids_json'   => '%s',
			'is_public'         => '%d',
			'status'            => '%s',
			'is_active'         => '%d',
			'created_at'        => '%s',
			'updated_at'        => '%s',
		);
	}

	/**
	 * Find coach row by linked WordPress user ID.
	 *
	 * @param int $user_id WP user ID.
	 * @return object|null
	 */
	public function find_by_user_id( $user_id ) {
		$user_id = absint( $user_id );
		if ( $user_id <= 0 ) {
			return null;
		}
		return $this->find_one_by( array( 'user_id' => $user_id ) );
	}

	/**
	 * List coaches with optional search, discipline, status, and public filters.
	 *
	 * @param array<string, mixed> $args Filters: search, discipline_code, only_active, only_public, page, per_page.
	 * @return array{items: array<int, object>, total: int, page: int, per_page: int, total_pages: int}
	 */
	public function search_coaches( array $args = array() ) {
		global $wpdb;

		$page     = max( 1, absint( isset( $args['page'] ) ? $args['page'] : 1 ) );
		$per_page = max( 1, min( 200, absint( isset( $args['per_page'] ) ? $args['per_page'] : 50 ) ) );

		if ( ! $this->table_exists() ) {
			return array(
				'items'       => array(),
				'total'       => 0,
				'page'        => $page,
				'per_page'    => $per_page,
				'total_pages' => 0,
			);
		}

		$table  = $this->table();
		$where  = array( '1 = 1' );
		$params = array();

		if ( ! empty( $args['only_active'] ) ) {
			$where[] = 'is_active = 1';
		}
		if ( ! empty( $args['only_public'] ) && $this->has_column( 'is_public' ) ) {
			$where[] = 'is_public = 1';
		}
		if ( ! empty( $args['discipline_code'] ) ) {
			$where[]  = 'discipline_code = %s';
			$params[] = sanitize_key( (string) $args['discipline_code'] );
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( sanitize_text_field( (string) $args['search'] ) ) . '%';
			$where[]  = '(full_name LIKE %s OR specialty LIKE %s OR credential LIKE %s OR bio LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total     = empty( $params )
			? (int) $wpdb->get_var( $count_sql ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			: (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$offset   = ( $page - 1 ) * $per_page;
		$data_sql = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id ASC LIMIT %d OFFSET %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$items    = $wpdb->get_results( $wpdb->prepare( $data_sql, array_merge( $params, array( $per_page, $offset ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return array(
			'items'       => is_array( $items ) ? $items : array(),
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => $total > 0 ? (int) ceil( $total / $per_page ) : 0,
		);
	}
}
