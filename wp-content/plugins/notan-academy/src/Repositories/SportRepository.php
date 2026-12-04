<?php
/**
 * Notan Academy — Sport & Discipline Repository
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

class SportRepository extends BaseRepository {

	protected function get_table_suffix() {
		return 'sports';
	}

	protected function get_column_formats() {
		return array(
			'name'               => '%s',
			'slug'               => '%s',
			'description'        => '%s',
			'sort_order'         => '%d',
			'discipline_code'    => '%s',
			'parent_id'          => '%d',
			'icon'               => '%s',
			'image_id'           => '%d',
			'is_visible'         => '%d',
			'status'             => '%s',
			'custom_fields_json' => '%s',
			'updated_at'         => '%s',
			'created_at'         => '%s',
		);
	}

	/**
	 * List sports ordered by sort_order ASC, id ASC with optional filter criteria.
	 *
	 * @param array<string, mixed> $args Optional filters: include_archived, only_visible, parent_id, search.
	 * @return array<int, object>
	 */
	public function list_all( array $args = array() ) {
		global $wpdb;

		if ( ! $this->table_exists() ) {
			return array();
		}

		$table  = $this->table();
		$where  = array( '1 = 1' );
		$params = array();

		if ( empty( $args['include_archived'] ) && $this->has_column( 'status' ) ) {
			$where[]  = 'status != %s';
			$params[] = 'archived';
		}

		if ( ! empty( $args['only_visible'] ) && $this->has_column( 'is_visible' ) ) {
			$where[] = 'is_visible = 1';
		}

		if ( isset( $args['parent_id'] ) && $this->has_column( 'parent_id' ) ) {
			$where[]  = 'parent_id = %d';
			$params[] = absint( $args['parent_id'] );
		}

		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( sanitize_text_field( (string) $args['search'] ) ) . '%';
			$where[]  = '(name LIKE %s OR description LIKE %s OR discipline_code LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$sql = "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY sort_order ASC, id ASC'; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! empty( $params ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		} else {
			$rows = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count classes & coaches referencing a sport ID.
	 *
	 * @param int $sport_id Sport ID.
	 * @return array{classes: int, plans: int}
	 */
	public function get_usage_counts( $sport_id ) {
		global $wpdb;
		$sport_id = absint( $sport_id );
		$classes  = 0;
		$plans    = 0;

		$classes_t = Notan_Academy_Schema::table( 'classes' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $classes_t ) ) === $classes_t ) {
			$classes = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$classes_t} WHERE sport_id = %d", $sport_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		$plans_t = Notan_Academy_Schema::table( 'training_plans' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $plans_t ) ) === $plans_t ) {
			$plans = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$plans_t} WHERE sport_id = %d", $sport_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		return array(
			'classes' => $classes,
			'plans'   => $plans,
		);
	}
}
