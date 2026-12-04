<?php
/**
 * Notan Academy — In-App Notifications & Multi-Channel Queue Repository
 *
 * Uses `wp_notan_notifications` and `wp_notan_notification_queue` when migration 2.5.0
 * is applied, with usermeta / option fallback on DB 2.0.0.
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

class NotificationRepository extends BaseRepository {

	const USER_META_INAPP_FALLBACK = '_notan_inapp_notifications';
	const OPTION_QUEUE_FALLBACK    = 'notan_academy_notification_queue_fallback';

	protected function get_table_suffix() {
		return 'notifications';
	}

	protected function get_column_formats() {
		return array(
			'user_id'    => '%d',
			'event_key'  => '%s',
			'title'      => '%s',
			'message'    => '%s',
			'action_url' => '%s',
			'severity'   => '%s',
			'is_read'    => '%d',
			'read_at'    => '%s',
			'created_at' => '%s',
		);
	}

	/**
	 * Push an in-app notification for a user.
	 *
	 * @param int    $user_id    Recipient user ID.
	 * @param string $event_key  Event identifier.
	 * @param string $title      Notification title.
	 * @param string $message    Body message.
	 * @param string $action_url Optional target URL.
	 * @param string $severity   info|success|warning|error.
	 * @return int Notification ID.
	 */
	public function add_inapp( $user_id, $event_key, $title, $message, $action_url = '', $severity = 'info' ) {
		$user_id = absint( $user_id );
		if ( $user_id <= 0 ) {
			return 0;
		}

		$data = array(
			'user_id'    => $user_id,
			'event_key'  => sanitize_key( (string) $event_key ),
			'title'      => sanitize_text_field( (string) $title ),
			'message'    => sanitize_textarea_field( (string) $message ),
			'action_url' => esc_url_raw( (string) $action_url ),
			'severity'   => sanitize_key( (string) $severity ),
			'is_read'    => 0,
			'read_at'    => null,
			'created_at' => current_time( 'mysql' ),
		);

		if ( $this->table_exists() ) {
			$res = $this->insert( $data );
			return is_wp_error( $res ) ? 0 : (int) $res;
		}

		$list = get_user_meta( $user_id, self::USER_META_INAPP_FALLBACK, true );
		if ( ! is_array( $list ) ) {
			$list = array();
		}
		$id         = time() + count( $list ) + 1;
		$data['id'] = $id;
		array_unshift( $list, $data );
		update_user_meta( $user_id, self::USER_META_INAPP_FALLBACK, array_slice( $list, 0, 100 ) );
		return $id;
	}

	/**
	 * Fetch recent notifications for a user.
	 *
	 * @param int $user_id User ID.
	 * @param int $limit   Max items.
	 * @return array<int, object>
	 */
	public function list_for_user( $user_id, $limit = 30 ) {
		global $wpdb;
		$user_id = absint( $user_id );
		$limit   = max( 1, min( 100, absint( $limit ) ) );
		if ( $user_id <= 0 ) {
			return array();
		}

		if ( $this->table_exists() ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$this->table()} WHERE user_id = %d ORDER BY id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$user_id,
					$limit
				)
			);
			return is_array( $rows ) ? $rows : array();
		}

		$list = get_user_meta( $user_id, self::USER_META_INAPP_FALLBACK, true );
		if ( ! is_array( $list ) ) {
			return array();
		}
		return array_map(
			static function ( $item ) {
				return (object) $item;
			},
			array_slice( $list, 0, $limit )
		);
	}

	/**
	 * Count unread notifications for a user.
	 *
	 * @param int $user_id User ID.
	 * @return int
	 */
	public function count_unread( $user_id ) {
		global $wpdb;
		$user_id = absint( $user_id );
		if ( $user_id <= 0 ) {
			return 0;
		}
		if ( $this->table_exists() ) {
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$this->table()} WHERE user_id = %d AND is_read = 0", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$user_id
				)
			);
		}
		$cnt = 0;
		foreach ( $this->list_for_user( $user_id, 100 ) as $item ) {
			if ( empty( $item->is_read ) ) {
				$cnt++;
			}
		}
		return $cnt;
	}

	/**
	 * Mark one notification (owned by user) or all user notifications as read.
	 *
	 * @param int $user_id         Owner user ID.
	 * @param int $notification_id Specific ID or 0 for all.
	 * @return bool
	 */
	public function mark_read( $user_id, $notification_id = 0 ) {
		global $wpdb;
		$user_id         = absint( $user_id );
		$notification_id = absint( $notification_id );
		if ( $user_id <= 0 ) {
			return false;
		}

		$now = current_time( 'mysql' );
		if ( $this->table_exists() ) {
			if ( $notification_id > 0 ) {
				$wpdb->update(
					$this->table(),
					array( 'is_read' => 1, 'read_at' => $now ),
					array( 'id' => $notification_id, 'user_id' => $user_id ),
					array( '%d', '%s' ),
					array( '%d', '%d' )
				);
			} else {
				$wpdb->update(
					$this->table(),
					array( 'is_read' => 1, 'read_at' => $now ),
					array( 'user_id' => $user_id, 'is_read' => 0 ),
					array( '%d', '%s' ),
					array( '%d', '%d' )
				);
			}
			return true;
		}

		$list = get_user_meta( $user_id, self::USER_META_INAPP_FALLBACK, true );
		if ( ! is_array( $list ) ) {
			return true;
		}
		foreach ( $list as $idx => $item ) {
			if ( 0 === $notification_id || (int) ( $item['id'] ?? 0 ) === $notification_id ) {
				$list[ $idx ]['is_read'] = 1;
				$list[ $idx ]['read_at'] = $now;
			}
		}
		update_user_meta( $user_id, self::USER_META_INAPP_FALLBACK, $list );
		return true;
	}

	/**
	 * Queue an outbound notification (email / sms) for async delivery & retry.
	 *
	 * @param array<string, mixed> $job Queue job fields.
	 * @return int Job ID.
	 */
	public function enqueue_job( array $job ) {
		global $wpdb;
		$queue_table = Notan_Academy_Schema::table( 'notification_queue' );
		$now         = current_time( 'mysql' );
		$record      = array(
			'user_id'      => absint( isset( $job['user_id'] ) ? $job['user_id'] : 0 ),
			'channel'      => sanitize_key( isset( $job['channel'] ) ? (string) $job['channel'] : 'email' ),
			'recipient'    => sanitize_text_field( isset( $job['recipient'] ) ? (string) $job['recipient'] : '' ),
			'event_key'    => sanitize_key( isset( $job['event_key'] ) ? (string) $job['event_key'] : 'custom' ),
			'subject'      => sanitize_text_field( isset( $job['subject'] ) ? (string) $job['subject'] : '' ),
			'payload_json' => (string) wp_json_encode( isset( $job['payload'] ) ? $job['payload'] : array(), JSON_UNESCAPED_UNICODE ),
			'attempts'     => 0,
			'max_attempts' => max( 1, absint( isset( $job['max_attempts'] ) ? $job['max_attempts'] : 3 ) ),
			'status'       => 'pending',
			'last_error'   => '',
			'scheduled_at' => $now,
			'created_at'   => $now,
		);

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $queue_table ) ) === $queue_table ) {
			$wpdb->insert(
				$queue_table,
				$record,
				array( '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s' )
			);
			return (int) $wpdb->insert_id;
		}

		$queue        = get_option( self::OPTION_QUEUE_FALLBACK, array() );
		$queue        = is_array( $queue ) ? $queue : array();
		$record['id'] = count( $queue ) + 1;
		$queue[]      = $record;
		update_option( self::OPTION_QUEUE_FALLBACK, array_slice( $queue, -500 ), false );
		return (int) $record['id'];
	}
}
