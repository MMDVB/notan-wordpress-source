<?php
/**
 * Notan Academy — Reusable Exercise Library Repository
 *
 * Manages `wp_notan_exercises` when Migration 2.6.0 is applied, with clean
 * option-based fallback (`notan_academy_exercises_fallback`) when running on 2.0.0 DB.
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

class ExerciseRepository extends BaseRepository {

	const FALLBACK_OPTION = 'notan_academy_exercises_fallback';

	protected function get_table_suffix() {
		return 'exercises';
	}

	protected function get_column_formats() {
		return array(
			'title'                => '%s',
			'slug'                 => '%s',
			'sport_id'             => '%d',
			'discipline_code'      => '%s',
			'category'             => '%s',
			'description'          => '%s',
			'instructions'         => '%s',
			'muscle_groups'        => '%s',
			'difficulty'           => '%s',
			'equipment'            => '%s',
			'default_metrics_json' => '%s',
			'media_json'           => '%s',
			'video_url'            => '%s',
			'audio_url'            => '%s',
			'image_url'            => '%s',
			'safety_notes'         => '%s',
			'tags'                 => '%s',
			'created_by'           => '%d',
			'status'               => '%s',
			'created_at'           => '%s',
			'updated_at'           => '%s',
		);
	}

	/**
	 * Search exercises with discipline/category/status/search filters.
	 *
	 * @param array<string, mixed> $args Filters.
	 * @return array{items: array<int, object>, total: int}
	 */
	public function search( array $args = array() ) {
		global $wpdb;

		$discipline = sanitize_key( (string) ( $args['discipline_code'] ?? '' ) );
		$category   = sanitize_key( (string) ( $args['category'] ?? '' ) );
		$status     = sanitize_key( (string) ( $args['status'] ?? 'active' ) );
		$search     = trim( (string) ( $args['search'] ?? '' ) );
		$limit      = max( 1, min( 200, absint( $args['limit'] ?? 100 ) ) );

		if ( $this->table_exists() ) {
			$where  = array( '1=1' );
			$params = array();

			if ( '' !== $status && 'all' !== $status ) {
				$where[]  = 'status = %s';
				$params[] = $status;
			}
			if ( '' !== $discipline ) {
				$where[]  = 'discipline_code = %s';
				$params[] = $discipline;
			}
			if ( '' !== $category ) {
				$where[]  = 'category = %s';
				$params[] = $category;
			}
			if ( '' !== $search ) {
				$like     = '%' . $wpdb->esc_like( $search ) . '%';
				$where[]  = '(title LIKE %s OR muscle_groups LIKE %s OR tags LIKE %s OR equipment LIKE %s)';
				$params[] = $like;
				$params[] = $like;
				$params[] = $like;
				$params[] = $like;
			}

			$sql = 'SELECT * FROM ' . $this->table() . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT %d';
			$params[] = $limit;
			$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$items = is_array( $rows ) ? $rows : array();
			return array( 'items' => $items, 'total' => count( $items ) );
		}

		$all = get_option( self::FALLBACK_OPTION, array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		$filtered = array();
		foreach ( $all as $item ) {
			$obj = (object) $item;
			if ( '' !== $status && 'all' !== $status && (string) ( $obj->status ?? 'active' ) !== $status ) {
				continue;
			}
			if ( '' !== $discipline && (string) ( $obj->discipline_code ?? '' ) !== $discipline ) {
				continue;
			}
			if ( '' !== $category && (string) ( $obj->category ?? '' ) !== $category ) {
				continue;
			}
			if ( '' !== $search ) {
				$haystack = strtolower( (string) ( $obj->title ?? '' ) . ' ' . (string) ( $obj->muscle_groups ?? '' ) . ' ' . (string) ( $obj->tags ?? '' ) );
				if ( false === strpos( $haystack, strtolower( $search ) ) ) {
					continue;
				}
			}
			$filtered[] = $obj;
		}
		usort(
			$filtered,
			static function ( $a, $b ) {
				return (int) ( $b->id ?? 0 ) <=> (int) ( $a->id ?? 0 );
			}
		);
		return array(
			'items' => array_slice( $filtered, 0, $limit ),
			'total' => count( $filtered ),
		);
	}

	/**
	 * Find exercise by ID across DB or fallback option.
	 *
	 * @param int $id Exercise ID.
	 * @return object|null
	 */
	public function get_exercise( $id ) {
		$id = absint( $id );
		if ( $id <= 0 ) {
			return null;
		}
		if ( $this->table_exists() ) {
			return $this->find_by_id( $id );
		}
		$all = get_option( self::FALLBACK_OPTION, array() );
		if ( is_array( $all ) && isset( $all[ $id ] ) ) {
			return (object) $all[ $id ];
		}
		return null;
	}

	/**
	 * Save (insert or update) an exercise record safely across 2.0.0 and 2.6.0 DBs.
	 *
	 * @param array<string, mixed> $record Exercise row payload.
	 * @param int                  $id     Optional existing exercise ID.
	 * @return int|WP_Error Exercise ID.
	 */
	public function save_exercise( array $record, $id = 0 ) {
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
	 * Delete or archive an exercise.
	 *
	 * @param int $id Exercise ID.
	 * @return bool|WP_Error
	 */
	public function delete_exercise( $id ) {
		$id = absint( $id );
		if ( $id <= 0 ) {
			return new WP_Error( 'invalid_exercise', __( 'شناسه حرکت ورزشی نامعتبر است.', 'notan-academy' ) );
		}
		if ( $this->table_exists() ) {
			$res = $this->delete_where( array( 'id' => $id ) );
			return is_wp_error( $res ) ? $res : ( $res > 0 );
		}
		$all = get_option( self::FALLBACK_OPTION, array() );
		if ( ! is_array( $all ) || ! isset( $all[ $id ] ) ) {
			return false;
		}
		unset( $all[ $id ] );
		update_option( self::FALLBACK_OPTION, $all, false );
		return true;
	}
}
