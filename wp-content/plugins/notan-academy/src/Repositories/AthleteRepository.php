<?php
/**
 * Notan Academy — Athlete Repository
 *
 * Manages `wp_notan_athletes` with safe pre-migration usermeta fallbacks for
 * extended fields (medical_notes, national_id, gender, birth_date, athletic_level, status).
 *
 * @package NotanAcademy\Repositories
 * @since   2.0.0
 */

namespace NotanAcademy\Repositories;

use NotanAcademy\Database\BaseRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AthleteRepository extends BaseRepository {

	protected function get_table_suffix() {
		return 'athletes';
	}

	protected function get_column_formats() {
		return array(
			'user_id'            => '%d',
			'member_code'        => '%s',
			'mobile'             => '%s',
			'mobile_verified'    => '%d',
			'sms_opt_in'         => '%d',
			'birth_year'         => '%d',
			'height_cm'          => '%s',
			'weight_kg'          => '%s',
			'primary_sport_id'   => '%d',
			'coach_user_id'      => '%d',
			'emergency_contact'  => '%s',
			'notes'              => '%s',
			'first_name'         => '%s',
			'last_name'          => '%s',
			'national_id'        => '%s',
			'birth_date'         => '%s',
			'gender'             => '%s',
			'address'            => '%s',
			'athletic_level'     => '%s',
			'status'             => '%s',
			'avatar_id'           => '%d',
			'medical_notes'       => '%s',
			'medical_consent'     => '%d',
			'medical_consent_at'  => '%s',
			'health_profile_json' => '%s',
			'profile_completed'   => '%d',
			'custom_fields_json'  => '%s',
			'registered_at'       => '%s',
			'created_at'          => '%s',
			'updated_at'          => '%s',
		);
	}

	/**
	 * Find athlete row by WordPress user ID.
	 *
	 * @param int $user_id WP user ID.
	 * @return object|null
	 */
	public function find_by_user_id( $user_id ) {
		return $this->find_one_by( array( 'user_id' => absint( $user_id ) ) );
	}

	/**
	 * Find athlete row by member code.
	 *
	 * @param string $member_code Member code.
	 * @return object|null
	 */
	public function find_by_member_code( $member_code ) {
		$member_code = trim( (string) $member_code );
		if ( '' === $member_code ) {
			return null;
		}
		return $this->find_one_by( array( 'member_code' => $member_code ) );
	}

	/**
	 * Find athlete row by normalized mobile number.
	 *
	 * @param string $mobile Normalized 09xxxxxxxxx mobile.
	 * @return object|null
	 */
	public function find_by_mobile( $mobile ) {
		$mobile = trim( (string) $mobile );
		if ( '' === $mobile ) {
			return null;
		}
		return $this->find_one_by( array( 'mobile' => $mobile ) );
	}

	/**
	 * Find athlete row by national ID (checks column if present or usermeta fallback).
	 *
	 * @param string $national_id 10-digit national ID.
	 * @return object|null
	 */
	public function find_by_national_id( $national_id ) {
		$national_id = trim( (string) $national_id );
		if ( '' === $national_id ) {
			return null;
		}
		if ( $this->has_column( 'national_id' ) ) {
			return $this->find_one_by( array( 'national_id' => $national_id ) );
		}
		$users = get_users(
			array(
				'meta_key'   => '_notan_national_id',
				'meta_value' => $national_id,
				'number'     => 1,
				'fields'     => 'ID',
			)
		);
		if ( ! empty( $users ) ) {
			return $this->find_by_user_id( (int) $users[0] );
		}
		return null;
	}

	/**
	 * Filter and paginate athletes joined with wp_users display_name & user_email.
	 *
	 * @param array<string, mixed> $args Filters: search, status, coach_user_id, sport_id, page, per_page.
	 * @return array{items: array<int, object>, total: int, page: int, per_page: int, total_pages: int}
	 */
	public function search_athletes( array $args = array() ) {
		global $wpdb;

		$page     = max( 1, absint( isset( $args['page'] ) ? $args['page'] : 1 ) );
		$per_page = max( 1, min( 200, absint( isset( $args['per_page'] ) ? $args['per_page'] : 25 ) ) );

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
		$users  = $wpdb->users;
		$where  = array( '1 = 1' );
		$params = array();

		if ( ! empty( $args['coach_user_id'] ) ) {
			$where[]  = 'a.coach_user_id = %d';
			$params[] = absint( $args['coach_user_id'] );
		}

		if ( ! empty( $args['sport_id'] ) ) {
			$where[]  = 'a.primary_sport_id = %d';
			$params[] = absint( $args['sport_id'] );
		}

		if ( ! empty( $args['status'] ) && $this->has_column( 'status' ) ) {
			$where[]  = 'a.status = %s';
			$params[] = sanitize_key( (string) $args['status'] );
		}

		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( sanitize_text_field( (string) $args['search'] ) ) . '%';
			$where[]  = '(a.member_code LIKE %s OR a.mobile LIKE %s OR u.display_name LIKE %s OR u.user_email LIKE %s OR u.user_login LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM {$table} a LEFT JOIN {$users} u ON a.user_id = u.ID WHERE {$where_sql}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total     = empty( $params )
			? (int) $wpdb->get_var( $count_sql ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			: (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$offset   = ( $page - 1 ) * $per_page;
		$data_sql = "SELECT a.*, u.user_login, u.display_name, u.user_email, u.user_registered
			FROM {$table} a
			LEFT JOIN {$users} u ON a.user_id = u.ID
			WHERE {$where_sql}
			ORDER BY a.id DESC
			LIMIT %d OFFSET %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$query_params = array_merge( $params, array( $per_page, $offset ) );
		$items        = $wpdb->get_results( $wpdb->prepare( $data_sql, $query_params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return array(
			'items'       => is_array( $items ) ? $items : array(),
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => $total > 0 ? (int) ceil( $total / $per_page ) : 0,
		);
	}
}
