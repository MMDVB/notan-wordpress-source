<?php
/**
 * Notan Academy — Class Waitlist Repository
 *
 * Uses `wp_notan_class_waitlist` when migration 2.3.0 is applied, with clean
 * option-based fallback (`notan_academy_waitlist_fallback`) if DB is still at 2.0.0.
 *
 * @package NotanAcademy\Repositories
 * @since   2.0.0
 */

namespace NotanAcademy\Repositories;

use NotanAcademy\Database\BaseRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WaitlistRepository extends BaseRepository {

	const FALLBACK_OPTION = 'notan_academy_waitlist_fallback';

	protected function get_table_suffix() {
		return 'class_waitlist';
	}

	protected function get_column_formats() {
		return array(
			'class_id'    => '%d',
			'user_id'     => '%d',
			'position'    => '%d',
			'status'      => '%s',
			'promoted_at' => '%s',
			'created_at'  => '%s',
		);
	}

	/**
	 * Add user to class waitlist idempotently.
	 *
	 * @param int $class_id Class ID.
	 * @param int $user_id  User ID.
	 * @return int Position in waitlist (1-based).
	 */
	public function enqueue( $class_id, $user_id ) {
		global $wpdb;
		$class_id = absint( $class_id );
		$user_id  = absint( $user_id );

		if ( $this->table_exists() ) {
			$existing = $this->find_one_by( array( 'class_id' => $class_id, 'user_id' => $user_id ) );
			if ( $existing && 'waiting' === (string) $existing->status ) {
				return (int) $existing->position;
			}
			$max_pos = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COALESCE(MAX(position), 0) FROM {$this->table()} WHERE class_id = %d", $class_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
			$pos = $max_pos + 1;
			if ( $existing ) {
				$this->update(
					array(
						'status'   => 'waiting',
						'position' => $pos,
					),
					array( 'id' => (int) $existing->id )
				);
			} else {
				$this->insert(
					array(
						'class_id'   => $class_id,
						'user_id'    => $user_id,
						'position'   => $pos,
						'status'     => 'waiting',
						'created_at' => current_time( 'mysql' ),
					)
				);
			}
			return $pos;
		}

		$list = get_option( self::FALLBACK_OPTION, array() );
		if ( ! is_array( $list ) ) {
			$list = array();
		}
		if ( ! isset( $list[ $class_id ] ) || ! is_array( $list[ $class_id ] ) ) {
			$list[ $class_id ] = array();
		}
		if ( ! in_array( $user_id, $list[ $class_id ], true ) ) {
			$list[ $class_id ][] = $user_id;
			update_option( self::FALLBACK_OPTION, $list, false );
		}
		$idx = array_search( $user_id, $list[ $class_id ], true );
		return false === $idx ? 1 : ( (int) $idx + 1 );
	}

	/**
	 * Pop next waiting user ID for promotion when a seat opens.
	 *
	 * @param int $class_id Class ID.
	 * @return int User ID or 0 if waitlist empty.
	 */
	public function pop_next_waiting( $class_id ) {
		global $wpdb;
		$class_id = absint( $class_id );

		if ( $this->table_exists() ) {
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$this->table()} WHERE class_id = %d AND status = 'waiting' ORDER BY position ASC, id ASC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$class_id
				)
			);
			if ( ! $row ) {
				return 0;
			}
			$this->update(
				array(
					'status'      => 'promoted',
					'promoted_at' => current_time( 'mysql' ),
				),
				array( 'id' => (int) $row->id )
			);
			return (int) $row->user_id;
		}

		$list = get_option( self::FALLBACK_OPTION, array() );
		if ( ! is_array( $list ) || empty( $list[ $class_id ] ) ) {
			return 0;
		}
		$next_uid = (int) array_shift( $list[ $class_id ] );
		update_option( self::FALLBACK_OPTION, $list, false );
		return $next_uid;
	}

	/**
	 * List waiting users for a class.
	 *
	 * @param int $class_id Class ID.
	 * @return array<int, object>
	 */
	public function list_waiting( $class_id ) {
		global $wpdb;
		$class_id = absint( $class_id );

		if ( $this->table_exists() ) {
			$users = $wpdb->users;
			$rows  = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT w.*, u.display_name, u.user_email FROM {$this->table()} w LEFT JOIN {$users} u ON w.user_id = u.ID WHERE w.class_id = %d AND w.status = 'waiting' ORDER BY w.position ASC, w.id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$class_id
				)
			);
			return is_array( $rows ) ? $rows : array();
		}

		$list = get_option( self::FALLBACK_OPTION, array() );
		if ( ! is_array( $list ) || empty( $list[ $class_id ] ) ) {
			return array();
		}
		$out = array();
		$pos = 1;
		foreach ( $list[ $class_id ] as $uid ) {
			$u     = get_userdata( (int) $uid );
			$out[] = (object) array(
				'id'           => 0,
				'class_id'     => $class_id,
				'user_id'      => (int) $uid,
				'position'     => $pos++,
				'status'       => 'waiting',
				'display_name' => $u ? $u->display_name : '#' . (int) $uid,
				'user_email'   => $u ? $u->user_email : '',
			);
		}
		return $out;
	}
}
