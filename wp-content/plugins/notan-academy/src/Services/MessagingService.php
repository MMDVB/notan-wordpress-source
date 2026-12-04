<?php
/**
 * Notan Academy — Private Student-Coach Messaging Service
 *
 * Implements enrollment/assignment-scoped private conversations between an athlete
 * and their assigned coach, with coach-only internal notes (`internal_note`) strictly
 * hidden from students, UploadGuard attachment validation, read tracking, and admin oversight.
 *
 * @package NotanAcademy\Services
 * @since   2.1.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Repositories\MessageRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\InputValidator;
use NotanAcademy\Security\PermissionService;
use NotanAcademy\Security\UploadGuard;
use Notan_Academy_Jalali;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MessagingService {

	private $repo;
	private $permissions;
	private $audit;

	public function __construct( MessageRepository $repo, PermissionService $permissions, AuditLogger $audit ) {
		$this->repo        = $repo;
		$this->permissions = $permissions;
		$this->audit       = $audit;
	}

	/**
	 * Build deterministic conversation key for an athlete-coach pair (and optional assignment/enrollment).
	 *
	 * @param int $athlete_user_id Athlete WP user ID.
	 * @param int $coach_user_id   Coach WP user ID.
	 * @return string
	 */
	public static function build_conversation_key( $athlete_user_id, $coach_user_id ) {
		return sprintf( 'ath_%d_coach_%d', absint( $athlete_user_id ), absint( $coach_user_id ) );
	}

	/**
	 * Verify whether actor is authorized to read/post in this athlete-coach conversation.
	 *
	 * @param int $actor_id        Current WP user ID.
	 * @param int $athlete_user_id Athlete user ID.
	 * @param int $coach_user_id   Coach user ID.
	 * @return array{allowed: bool, role: string, can_see_internal: bool}
	 */
	public function resolve_thread_access( $actor_id, $athlete_user_id, $coach_user_id ) {
		$actor_id        = absint( $actor_id );
		$athlete_user_id = absint( $athlete_user_id );
		$coach_user_id   = absint( $coach_user_id );

		if ( $actor_id <= 0 || $athlete_user_id <= 0 ) {
			return array( 'allowed' => false, 'role' => 'guest', 'can_see_internal' => false );
		}

		if ( $this->permissions->can_manage_academy( $actor_id ) ) {
			return array( 'allowed' => true, 'role' => 'admin', 'can_see_internal' => true );
		}

		if ( $actor_id === $athlete_user_id ) {
			// Ensure coach_user_id matches an assigned coach or admin-approved relationship if provided.
			if ( $coach_user_id > 0 && ! $this->permissions->is_coach_assigned_to_athlete( $coach_user_id, $athlete_user_id ) ) {
				return array( 'allowed' => false, 'role' => 'athlete', 'can_see_internal' => false );
			}
			return array( 'allowed' => true, 'role' => 'athlete', 'can_see_internal' => false );
		}

		if ( $coach_user_id > 0 && $actor_id === $coach_user_id && $this->permissions->is_coach_assigned_to_athlete( $actor_id, $athlete_user_id ) ) {
			return array( 'allowed' => true, 'role' => 'coach', 'can_see_internal' => true );
		}

		return array( 'allowed' => false, 'role' => 'unauthorized', 'can_see_internal' => false );
	}

	/**
	 * Retrieve conversation messages for an authorized participant, stripping internal notes for students.
	 *
	 * @param int $athlete_user_id Athlete WP user ID.
	 * @param int $coach_user_id   Coach WP user ID.
	 * @param int $limit           Max messages.
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_thread( $athlete_user_id, $coach_user_id, $limit = 100 ) {
		$actor_id        = get_current_user_id();
		$athlete_user_id = absint( $athlete_user_id );
		$coach_user_id   = absint( $coach_user_id );

		$access = $this->resolve_thread_access( $actor_id, $athlete_user_id, $coach_user_id );
		if ( empty( $access['allowed'] ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز مشاهده این گفت‌وگو را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$key  = self::build_conversation_key( $athlete_user_id, $coach_user_id );
		$rows = $this->repo->list_conversation( $key, ! empty( $access['can_see_internal'] ), $limit );
		$this->repo->mark_read( $key, $actor_id );

		$messages = array();
		foreach ( $rows as $r ) {
			// Defense-in-depth: double-check internal_note filtering before formatting.
			if ( empty( $access['can_see_internal'] ) && 'internal_note' === (string) ( $r->message_type ?? 'text' ) ) {
				continue;
			}
			$messages[] = $this->format_message( $r );
		}

		return array(
			'conversation_key' => $key,
			'athlete_user_id'  => $athlete_user_id,
			'coach_user_id'    => $coach_user_id,
			'viewer_role'      => $access['role'],
			'messages'         => $messages,
		);
	}

	/**
	 * Send a message or coach-only internal note inside a verified thread.
	 *
	 * @param array<string, mixed>      $data Message fields (`athlete_user_id`, `coach_user_id`, `body`, `message_type`, `assignment_id`, `enrollment_id`).
	 * @param array<string, mixed>|null $file Optional `$_FILES['attachment']`.
	 * @return array<string, mixed>|WP_Error
	 */
	public function send_message( array $data, $file = null ) {
		$actor_id        = get_current_user_id();
		$athlete_user_id = absint( $data['athlete_user_id'] ?? 0 );
		$coach_user_id   = absint( $data['coach_user_id'] ?? 0 );
		$msg_type        = ( 'internal_note' === sanitize_key( (string) ( $data['message_type'] ?? 'text' ) ) ) ? 'internal_note' : 'text';

		$access = $this->resolve_thread_access( $actor_id, $athlete_user_id, $coach_user_id );
		if ( empty( $access['allowed'] ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز ارسال پیام در این گفت‌وگو را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		if ( 'internal_note' === $msg_type && empty( $access['can_see_internal'] ) ) {
			return new WP_Error( 'notan_forbidden', __( 'فقط مربی یا مدیر می‌تواند یادداشت داخلی ثبت کند.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$body = InputValidator::sanitize_textarea( (string) ( $data['body'] ?? '' ), 4000 );
		if ( '' === $body && empty( $file['name'] ) ) {
			return new WP_Error( 'empty_message', __( 'متن پیام یا فایل پیوست الزامی است.', 'notan-academy' ) );
		}

		$attachment_id   = 0;
		$attachment_meta = array();
		if ( is_array( $file ) && ! empty( $file['name'] ) ) {
			$valid = UploadGuard::validate_file_array( $file, UploadGuard::DEFAULT_MAX_BYTES, UploadGuard::WORKOUT_MEDIA_MIMES );
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
			$attachment_meta = $valid;
			if ( function_exists( 'media_handle_sideload' ) ) {
				$att = media_handle_sideload( $file, 0 );
				if ( is_wp_error( $att ) ) {
					return $att;
				}
				$attachment_id          = (int) $att;
				$attachment_meta['url'] = function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $attachment_id ) : '';
			}
		}

		$now = current_time( 'mysql' );
		$key = self::build_conversation_key( $athlete_user_id, $coach_user_id );
		$id  = $this->repo->add_message(
			array(
				'conversation_key'     => $key,
				'enrollment_id'        => absint( $data['enrollment_id'] ?? 0 ),
				'assignment_id'        => absint( $data['assignment_id'] ?? 0 ),
				'athlete_user_id'      => $athlete_user_id,
				'coach_user_id'        => $coach_user_id,
				'sender_user_id'       => $actor_id,
				'sender_role'          => $access['role'],
				'message_type'         => $msg_type,
				'body'                 => $body,
				'attachment_id'        => $attachment_id,
				'attachment_meta_json' => (string) wp_json_encode( $attachment_meta, JSON_UNESCAPED_UNICODE ),
				'is_read'              => 0,
				'created_at'           => $now,
			)
		);

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$record = array(
			'id'               => (int) $id,
			'conversation_key' => $key,
			'athlete_user_id'  => $athlete_user_id,
			'coach_user_id'    => $coach_user_id,
			'sender_user_id'   => $actor_id,
			'sender_role'      => $access['role'],
			'message_type'     => $msg_type,
			'body'             => $body,
			'attachment_id'    => $attachment_id,
			'attachment_meta'  => $attachment_meta,
			'is_read'          => false,
			'created_at'       => $now,
			'date_jalali'      => Notan_Academy_Jalali::format_date( $now, true ),
		);

		if ( 'internal_note' !== $msg_type ) {
			$recipient_id = ( $actor_id === $athlete_user_id ) ? $coach_user_id : $athlete_user_id;
			do_action( 'notan_academy_message_sent', $record, $recipient_id );
		}

		return $record;
	}

	/**
	 * Admin moderation summary of recent conversations.
	 *
	 * @param int $limit Max rows.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public function list_all_for_admin( $limit = 100 ) {
		$actor_id = get_current_user_id();
		if ( ! $this->permissions->can_manage_academy( $actor_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'دسترسی غیرمجاز.', 'notan-academy' ), array( 'status' => 403 ) );
		}
		$rows = $this->repo->list_recent_messages( 0, 0, $limit );
		return array_map( array( $this, 'format_message' ), $rows );
	}

	/**
	 * Format message row safely.
	 *
	 * @param object $row Row object.
	 * @return array<string, mixed>
	 */
	public function format_message( $row ) {
		$sender_id = (int) ( $row->sender_user_id ?? 0 );
		$sender_u  = $sender_id > 0 ? get_userdata( $sender_id ) : null;
		$att_meta  = json_decode( (string) ( $row->attachment_meta_json ?? '{}' ), true );
		$created   = (string) ( $row->created_at ?? '' );

		return array(
			'id'               => (int) ( $row->id ?? 0 ),
			'conversation_key' => (string) ( $row->conversation_key ?? '' ),
			'athlete_user_id'  => (int) ( $row->athlete_user_id ?? 0 ),
			'coach_user_id'    => (int) ( $row->coach_user_id ?? 0 ),
			'sender_user_id'   => $sender_id,
			'sender_name'      => $sender_u ? (string) $sender_u->display_name : '#' . $sender_id,
			'sender_role'      => (string) ( $row->sender_role ?? 'athlete' ),
			'message_type'     => (string) ( $row->message_type ?? 'text' ),
			'body'             => (string) ( $row->body ?? '' ),
			'attachment_id'    => (int) ( $row->attachment_id ?? 0 ),
			'attachment_meta'  => is_array( $att_meta ) ? $att_meta : array(),
			'is_read'          => ! empty( $row->is_read ),
			'created_at'       => $created,
			'date_jalali'      => '' !== $created ? Notan_Academy_Jalali::format_date( $created, true ) : '—',
		);
	}
}
