<?php
/**
 * Notan Academy — Class / Course Repository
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

class ClassRepository extends BaseRepository {

	protected function get_table_suffix() {
		return 'classes';
	}

	protected function get_column_formats() {
		return array(
			'title'                 => '%s',
			'slug'                  => '%s',
			'sport_id'              => '%d',
			'coach_user_id'         => '%d',
			'delivery_type'         => '%s',
			'level_label'           => '%s',
			'schedule_text'         => '%s',
			'duration_label'        => '%s',
			'sessions_count'        => '%d',
			'capacity'              => '%d',
			'wc_product_id'         => '%d',
			'tutor_course_id'       => '%d',
			'description'           => '%s',
			'objectives_json'       => '%s',
			'audience_json'         => '%s',
			'syllabus_json'         => '%s',
			'thumbnail_id'          => '%d',
			'discipline_code'       => '%s',
			'start_date'            => '%s',
			'end_date'              => '%s',
			'price_toman'           => '%d',
			'enrollment_rules_json' => '%s',
			'prerequisites'         => '%s',
			'gallery_json'          => '%s',
			'visibility'                   => '%s',
			'waitlist_enabled'             => '%d',
			'location_text'                => '%s',
			'training_days'                => '%s',
			'start_time'                   => '%s',
			'end_time'                     => '%s',
			'session_duration_min'         => '%d',
			'registration_deadline'        => '%s',
			'required_profile_fields_json' => '%s',
			'status'                       => '%s',
			'created_at'                   => '%s',
			'updated_at'                   => '%s',
		);
	}

	/**
	 * Search and filter classes with enrolled active counts.
	 *
	 * @param array<string, mixed> $args Filters: sport_id, coach_user_id, delivery_type, status, visibility, search, page, per_page.
	 * @return array{items: array<int, object>, total: int, page: int, per_page: int, total_pages: int}
	 */
	public function search_classes( array $args = array() ) {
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
		$enr_t   = Notan_Academy_Schema::table( 'class_enrollments' );
		$sport_t = Notan_Academy_Schema::table( 'sports' );
		$enr_ok  = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $enr_t ) ) === $enr_t );
		$sp_ok   = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sport_t ) ) === $sport_t );

		$where  = array( '1 = 1' );
		$params = array();

		if ( ! empty( $args['sport_id'] ) ) {
			$where[]  = 'c.sport_id = %d';
			$params[] = absint( $args['sport_id'] );
		}
		if ( ! empty( $args['coach_user_id'] ) ) {
			$where[]  = 'c.coach_user_id = %d';
			$params[] = absint( $args['coach_user_id'] );
		}
		if ( ! empty( $args['delivery_type'] ) ) {
			$where[]  = 'c.delivery_type = %s';
			$params[] = sanitize_key( (string) $args['delivery_type'] );
		}
		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'c.status = %s';
			$params[] = sanitize_key( (string) $args['status'] );
		} elseif ( empty( $args['include_archived'] ) ) {
			$where[]  = 'c.status != %s';
			$params[] = 'archived';
		}
		if ( ! empty( $args['visibility'] ) && $this->has_column( 'visibility' ) ) {
			$where[]  = 'c.visibility = %s';
			$params[] = sanitize_key( (string) $args['visibility'] );
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( sanitize_text_field( (string) $args['search'] ) ) . '%';
			$where[]  = '(c.title LIKE %s OR c.description LIKE %s OR c.schedule_text LIKE %s)';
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
			? "(SELECT COUNT(*) FROM {$enr_t} e WHERE e.class_id = c.id AND e.status IN ('active','pending')) AS enrolled_count"
			: '0 AS enrolled_count';
		$sport_select    = $sp_ok ? 's.name AS sport_name' : "'' AS sport_name";
		$sport_join      = $sp_ok ? "LEFT JOIN {$sport_t} s ON c.sport_id = s.id" : '';

		$offset   = ( $page - 1 ) * $per_page;
		$data_sql = "SELECT c.*, {$sport_select}, {$enrolled_select}
			FROM {$table} c
			{$sport_join}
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
