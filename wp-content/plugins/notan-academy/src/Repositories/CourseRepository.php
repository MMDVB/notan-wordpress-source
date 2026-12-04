<?php
/**
 * Notan Academy — Native Course Repository
 *
 * Manages native `wp_notan_courses` independently of Tutor LMS and Training Plans.
 *
 * @package NotanAcademy\Repositories
 * @since   3.0.0
 */

namespace NotanAcademy\Repositories;

use NotanAcademy\Database\BaseRepository;
use Notan_Academy_Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CourseRepository extends BaseRepository {

	protected function get_table_suffix() {
		return 'courses';
	}

	protected function get_column_formats() {
		return array(
			'title'             => '%s',
			'slug'              => '%s',
			'category'          => '%s',
			'sport_id'          => '%d',
			'discipline_code'   => '%s',
			'coach_user_id'     => '%d',
			'course_type'       => '%s',
			'difficulty'        => '%s',
			'description'       => '%s',
			'short_description' => '%s',
			'prerequisites'     => '%s',
			'objectives_json'   => '%s',
			'audience_json'     => '%s',
			'schedule_text'     => '%s',
			'location_text'     => '%s',
			'duration_label'    => '%s',
			'start_date'        => '%s',
			'end_date'          => '%s',
			'capacity'          => '%d',
			'price_toman'       => '%d',
			'wc_product_id'     => '%d',
			'thumbnail_id'      => '%d',
			'visibility'        => '%s',
			'status'            => '%s',
			'created_by'        => '%d',
			'created_at'        => '%s',
			'updated_at'        => '%s',
		);
	}

	/**
	 * Find a native course by unique slug.
	 *
	 * @param string $slug Course slug.
	 * @return object|null
	 */
	public function find_by_slug( $slug ) {
		$slug = sanitize_title( (string) $slug );
		if ( '' === $slug || ! $this->table_exists() ) {
			return null;
		}
		return $this->find_one_by( array( 'slug' => $slug ) );
	}

	/**
	 * Find a native course linked to a WooCommerce product ID.
	 *
	 * @param int $wc_product_id WooCommerce product ID.
	 * @return object|null
	 */
	public function find_by_wc_product( $wc_product_id ) {
		$wc_product_id = absint( $wc_product_id );
		if ( $wc_product_id <= 0 || ! $this->table_exists() ) {
			return null;
		}
		return $this->find_one_by( array( 'wc_product_id' => $wc_product_id ) );
	}

	/**
	 * Search and filter native courses with session and active enrollment counts.
	 *
	 * @param array<string, mixed> $args Search & filter criteria.
	 * @return array{items: array<int, object>, total: int, page: int, per_page: int, total_pages: int}
	 */
	public function search_courses( array $args = array() ) {
		global $wpdb;

		$page     = max( 1, absint( isset( $args['page'] ) ? $args['page'] : 1 ) );
		$per_page = max( 1, min( 200, absint( isset( $args['per_page'] ) ? $args['per_page'] : 24 ) ) );

		if ( ! $this->table_exists() ) {
			return array(
				'items'       => array(),
				'total'       => 0,
				'page'        => $page,
				'per_page'    => $per_page,
				'total_pages' => 0,
			);
		}

		$table   = $this->table();
		$enr_t   = Notan_Academy_Schema::table( 'course_enrollments' );
		$ses_t   = Notan_Academy_Schema::table( 'course_sessions' );
		$sport_t = Notan_Academy_Schema::table( 'sports' );
		$users_t = $wpdb->users;

		$enr_ok = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $enr_t ) ) === $enr_t );
		$ses_ok = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ses_t ) ) === $ses_t );
		$sp_ok  = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sport_t ) ) === $sport_t );

		$where  = array( '1 = 1' );
		$params = array();

		if ( ! empty( $args['category'] ) ) {
			$where[]  = 'c.category = %s';
			$params[] = sanitize_key( (string) $args['category'] );
		}
		if ( ! empty( $args['sport_id'] ) ) {
			$where[]  = 'c.sport_id = %d';
			$params[] = absint( $args['sport_id'] );
		}
		if ( ! empty( $args['discipline_code'] ) ) {
			$where[]  = 'c.discipline_code = %s';
			$params[] = sanitize_key( (string) $args['discipline_code'] );
		}
		if ( ! empty( $args['coach_user_id'] ) ) {
			$where[]  = 'c.coach_user_id = %d';
			$params[] = absint( $args['coach_user_id'] );
		}
		if ( ! empty( $args['course_type'] ) ) {
			$where[]  = 'c.course_type = %s';
			$params[] = sanitize_key( (string) $args['course_type'] );
		}
		if ( ! empty( $args['difficulty'] ) ) {
			$where[]  = 'c.difficulty = %s';
			$params[] = sanitize_key( (string) $args['difficulty'] );
		}
		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'c.status = %s';
			$params[] = sanitize_key( (string) $args['status'] );
		} elseif ( empty( $args['include_archived'] ) ) {
			$where[]  = 'c.status != %s';
			$params[] = 'archived';
		}
		if ( ! empty( $args['visibility'] ) ) {
			$where[]  = 'c.visibility = %s';
			$params[] = sanitize_key( (string) $args['visibility'] );
		}
		if ( isset( $args['min_price'] ) && '' !== (string) $args['min_price'] && is_numeric( $args['min_price'] ) ) {
			$where[]  = 'c.price_toman >= %d';
			$params[] = max( 0, absint( $args['min_price'] ) );
		}
		if ( isset( $args['max_price'] ) && '' !== (string) $args['max_price'] && is_numeric( $args['max_price'] ) ) {
			$where[]  = 'c.price_toman <= %d';
			$params[] = max( 0, absint( $args['max_price'] ) );
		}
		if ( ! empty( $args['available_only'] ) && $enr_ok ) {
			$where[] = "(c.capacity = 0 OR c.capacity > (SELECT COUNT(*) FROM {$enr_t} e_cap WHERE e_cap.course_id = c.id AND e_cap.status IN ('active','pending')))";
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( sanitize_text_field( (string) $args['search'] ) ) . '%';
			$where[]  = '(c.title LIKE %s OR c.short_description LIKE %s OR c.description LIKE %s OR c.schedule_text LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );
		$total_sql = "SELECT COUNT(*) FROM {$table} c WHERE {$where_sql}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total     = empty( $params )
			? (int) $wpdb->get_var( $total_sql ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			: (int) $wpdb->get_var( $wpdb->prepare( $total_sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$enrolled_select = $enr_ok
			? "(SELECT COUNT(*) FROM {$enr_t} e WHERE e.course_id = c.id AND e.status IN ('active','pending')) AS enrolled_count"
			: '0 AS enrolled_count';
		$sessions_select = $ses_ok
			? "(SELECT COUNT(*) FROM {$ses_t} cs WHERE cs.course_id = c.id AND cs.status = 'active') AS sessions_count"
			: '0 AS sessions_count';
		$sport_select    = $sp_ok ? 's.name AS sport_name' : "'' AS sport_name";
		$sport_join      = $sp_ok ? "LEFT JOIN {$sport_t} s ON c.sport_id = s.id" : '';

		$offset   = ( $page - 1 ) * $per_page;
		$data_sql = "SELECT c.*, {$sport_select}, u.display_name AS coach_name, {$enrolled_select}, {$sessions_select}
			FROM {$table} c
			{$sport_join}
			LEFT JOIN {$users_t} u ON c.coach_user_id = u.ID
			WHERE {$where_sql}
			ORDER BY c.id DESC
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
