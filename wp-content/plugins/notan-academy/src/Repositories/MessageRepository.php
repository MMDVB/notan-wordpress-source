<?php
/**
 * Notan Academy — Private Student-Coach Messaging Repository
 *
 * Manages `wp_notan_messages` when Migration 2.6.0 is applied, with clean
 * option-based fallback (`notan_academy_messages_fallback`) on 2.0.0 DB.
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

class MessageRepository extends BaseRepository {

	const FALLBACK_OPTION = 'notan_academy_messages_fallback';

	protected function get_table_suffix() {
		return 'messages';
	}

	protected function get_column_formats() {
		return array(
			'conversation_key'     => '%s',
			'enrollment_id'        => '%d',
			'assignment_id'        => '%d',
			'athlete_user_id'      => '%d',
			'coach_user_id'        => '%d',
			'sender_user_id'       => '%d',
			'sender_role'          => '%s',
			'message_type'         => '%s',
			'body'                 => '%s',
			'attachment_id'        => '%d',
			'attachment_meta_json' => '%s',
			'is_read'              => '%d',
			'read_at'              => '%s',
			'created_at'           => '%s',
		);
	}

	/**
	 * Insert a new message or coach internal note.
	 *
	 * @param array<string, mixed> $record Message fields.
	 * @return int|WP_Error Message ID.
	 */
	public function add_message( array $record ) {
		if ( $this->table_exists() ) {
			return $this->insert( $record );
		}

		$all = get_option( self::FALLBACK_OPTION, array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		$max = empty( $all ) ? 0 : max( array_map( 'absint', array_keys( $all ) ) );
		$id  = $max + 1;
		$record['id'] = $id;
		$all[ $id ]   = $record;
		update_option( self::FALLBACK_OPTION, $all, false );
		return $id;
	}

	/**
	 * List messages for a conversation key, optionally filtering out internal notes.
	 *
	 * @param string $conversation_key       Conversation key.
	 * @param bool   $include_internal_notes Whether coach-only internal notes are allowed.
	 * @param int    $limit                  Maximum messages.
	 * @return array<int, object>
	 */
	public function list_conversation( $conversation_key, $include_internal_notes = false, $limit = 100 ) {
		global $wpdb;
		$conversation_key = sanitize_text_field( (string) $conversation_key );
		$limit            = max( 1, min( 200, absint( $limit ) ) );

		if ( $this->table_exists() ) {
			$note_clause = $include_internal_notes ? '' : " AND message_type != 'internal_note'";
			$rows        = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$this->table()} WHERE conversation_key = %s{$note_clause} ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$conversation_key,
					$limit
				)
			);
			return is_array( $rows ) ? $rows : array();
		}

		$all = get_option( self::FALLBACK_OPTION, array() );
		if ( ! is_array( $all ) ) {
			return array();
		}
		$out = array();
		foreach ( $all as $item ) {
			$obj = (object) $item;
			if ( (string) ( $obj->conversation_key ?? '' ) !== $conversation_key ) {
				continue;
			}
			if ( ! $include_internal_notes && 'internal_note' === (string) ( $obj->message_type ?? 'text' ) ) {
				continue;
			}
			$out[] = $obj;
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return (int) ( $a->id ?? 0 ) <=> (int) ( $b->id ?? 0 );
			}
		);
		return array_slice( $out, -$limit );
	}

	/**
	 * List all conversation threads visible to an actor (or all for admin moderation).
	 *
	 * @param int    $athlete_user_id Optional filter.
	 * @param int    $coach_user_id   Optional filter.
	 * @param int    $limit           Limit rows.
	 * @return array<int, object>
	 */
	public function list_recent_messages( $athlete_user_id = 0, $coach_user_id = 0, $limit = 200 ) {
		global $wpdb;
		$athlete_user_id = absint( $athlete_user_id );
		$coach_user_id   = absint( $coach_user_id );
		$limit           = max( 1, min( 500, absint( $limit ) ) );

		if ( $this->table_exists() ) {
			$where  = array( '1=1' );
			$params = array();
			if ( $athlete_user_id > 0 ) {
				$where[]  = 'athlete_user_id = %d';
				$params[] = $athlete_user_id;
			}
			if ( $coach_user_id > 0 ) {
				$where[]  = 'coach_user_id = %d';
				$params[] = $coach_user_id;
			}
			$params[] = $limit;
			$sql      = 'SELECT * FROM ' . $this->table() . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT %d';
			$rows     = $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			return is_array( $rows ) ? $rows : array();
		}

		$all = get_option( self::FALLBACK_OPTION, array() );
		if ( ! is_array( $all ) ) {
			return array();
		}
		$out = array();
		foreach ( $all as $item ) {
			$obj = (object) $item;
			if ( $athlete_user_id > 0 && (int) ( $obj->athlete_user_id ?? 0 ) !== $athlete_user_id ) {
				continue;
			}
			if ( $coach_user_id > 0 && (int) ( $obj->coach_user_id ?? 0 ) !== $coach_user_id ) {
				continue;
			}
			$out[] = $obj;
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return (int) ( $b->id ?? 0 ) <=> (int) ( $a->id ?? 0 );
			}
		);
		return array_slice( $out, 0, $limit );
	}

	/**
	 * Mark incoming messages from the counterparty as read.
	 *
	 * @param string $conversation_key Conversation key.
	 * @param int    $reader_user_id   Reader WP user ID.
	 * @return int Number of rows updated.
	 */
	public function mark_read( $conversation_key, $reader_user_id ) {
		global $wpdb;
		$conversation_key = sanitize_text_field( (string) $conversation_key );
		$reader_user_id   = absint( $reader_user_id );
		$now              = current_time( 'mysql' );

		if ( $this->table_exists() ) {
			$res = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$this->table()} SET is_read = 1, read_at = %s WHERE conversation_key = %s AND sender_user_id != %d AND message_type != 'internal_note' AND is_read = 0", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$now,
					$conversation_key,
					$reader_user_id
				)
			);
			return false === $res ? 0 : (int) $res;
		}

		$all     = get_option( self::FALLBACK_OPTION, array() );
		$updated = 0;
		if ( is_array( $all ) ) {
			foreach ( $all as $id => $row ) {
				if (
					(string) ( $row['conversation_key'] ?? '' ) === $conversation_key
					&& (int) ( $row['sender_user_id'] ?? 0 ) !== $reader_user_id
					&& 'internal_note' !== (string) ( $row['message_type'] ?? 'text' )
					&& empty( $row['is_read'] )
				) {
					$all[ $id ]['is_read'] = 1;
					$all[ $id ]['read_at'] = $now;
					$updated++;
				}
			}
			if ( $updated > 0 ) {
				update_option( self::FALLBACK_OPTION, $all, false );
			}
		}
		return $updated;
	}
}
