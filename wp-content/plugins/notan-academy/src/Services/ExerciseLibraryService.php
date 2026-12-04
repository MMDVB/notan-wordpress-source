<?php
/**
 * Notan Academy — Reusable Exercise Library Service
 *
 * Manages central reusable exercise definitions (`wp_notan_exercises` or option fallback),
 * supports safe multimedia uploads via UploadGuard, search/category filters, and clean
 * non-mutating snapshot extraction for per-athlete workout items.
 *
 * @package NotanAcademy\Services
 * @since   2.1.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Repositories\ExerciseRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\InputValidator;
use NotanAcademy\Security\PermissionService;
use NotanAcademy\Security\UploadGuard;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ExerciseLibraryService {

	const ALLOWED_DIFFICULTIES = array( 'beginner', 'intermediate', 'advanced', 'pro' );
	const ALLOWED_CATEGORIES   = array( 'strength', 'hypertrophy', 'running', 'speed', 'endurance', 'mobility', 'core', 'plyometrics', 'recovery', 'general' );

	private $repo;
	private $permissions;
	private $audit;

	public function __construct( ExerciseRepository $repo, PermissionService $permissions, AuditLogger $audit ) {
		$this->repo        = $repo;
		$this->permissions = $permissions;
		$this->audit       = $audit;
	}

	/**
	 * Search reusable exercises.
	 *
	 * @param array<string, mixed> $args Search filters.
	 * @return array<string, mixed>
	 */
	public function list_exercises( array $args = array() ) {
		$res   = $this->repo->search( $args );
		$items = array();
		foreach ( $res['items'] as $row ) {
			$items[] = $this->format_exercise( $row );
		}
		return array(
			'items' => $items,
			'total' => (int) $res['total'],
		);
	}

	/**
	 * Get single exercise by ID.
	 *
	 * @param int $id Exercise ID.
	 * @return array<string, mixed>|null
	 */
	public function get_exercise( $id ) {
		$row = $this->repo->get_exercise( $id );
		return $row ? $this->format_exercise( $row ) : null;
	}

	/**
	 * Create or update an exercise in the shared library (coach / academy manager / admin).
	 *
	 * @param array<string, mixed>      $data Exercise attributes.
	 * @param array<string, mixed>|null $file Optional uploaded media file (`$_FILES`).
	 * @return array<string, mixed>|WP_Error
	 */
	public function save_exercise( array $data, $file = null ) {
		$actor_id = get_current_user_id();
		$allowed  = $this->permissions->has_cap( $actor_id, 'notan_manage_training_plans' )
			|| $this->permissions->has_cap( $actor_id, 'notan_manage_training_templates' )
			|| $this->permissions->can_manage_academy( $actor_id );

		if ( ! $allowed ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز مدیریت بانک حرکات ورزشی را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$id    = absint( $data['id'] ?? 0 );
		$title = InputValidator::sanitize_text( (string) ( $data['title'] ?? '' ), 255 );
		if ( '' === $title ) {
			return new WP_Error( 'exercise_title_required', __( 'عنوان حرکت ورزشی الزامی است.', 'notan-academy' ) );
		}

		$discipline = sanitize_key( (string) ( $data['discipline_code'] ?? 'general' ) );
		$category   = sanitize_key( (string) ( $data['category'] ?? 'strength' ) );
		if ( ! in_array( $category, self::ALLOWED_CATEGORIES, true ) ) {
			$category = 'general';
		}
		$difficulty = sanitize_key( (string) ( $data['difficulty'] ?? 'intermediate' ) );
		if ( ! in_array( $difficulty, self::ALLOWED_DIFFICULTIES, true ) ) {
			$difficulty = 'intermediate';
		}

		$video_url = esc_url_raw( (string) ( $data['video_url'] ?? '' ) );
		$audio_url = esc_url_raw( (string) ( $data['audio_url'] ?? '' ) );
		$image_url = esc_url_raw( (string) ( $data['image_url'] ?? '' ) );
		$media     = isset( $data['media'] ) && is_array( $data['media'] ) ? $data['media'] : array();

		if ( is_array( $file ) && ! empty( $file['name'] ) ) {
			$valid = UploadGuard::validate_file_array( $file, 20971520, UploadGuard::WORKOUT_MEDIA_MIMES );
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
			if ( function_exists( 'media_handle_sideload' ) ) {
				$att_id = media_handle_sideload( $file, 0 );
				if ( is_wp_error( $att_id ) ) {
					return $att_id;
				}
				$url = function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( (int) $att_id ) : '';
				if ( '' !== $url ) {
					if ( 0 === strpos( $valid['type'], 'video/' ) ) {
						$video_url = $url;
					} elseif ( 0 === strpos( $valid['type'], 'audio/' ) ) {
						$audio_url = $url;
					} elseif ( 0 === strpos( $valid['type'], 'image/' ) ) {
						$image_url = $url;
					}
					$media[] = array( 'attachment_id' => (int) $att_id, 'url' => $url, 'type' => $valid['type'], 'name' => $valid['name'] );
				}
			}
		}

		$slug = ! empty( $data['slug'] ) ? sanitize_title( (string) $data['slug'] ) : sanitize_title( $title );
		if ( '' === $slug ) {
			$slug = 'exercise-' . time();
		}
		if ( $id <= 0 ) {
			$slug .= '-' . wp_rand( 100, 999 );
		}

		$default_metrics = isset( $data['default_metrics'] ) && is_array( $data['default_metrics'] )
			? $data['default_metrics']
			: array(
				'sets'         => max( 0, absint( $data['default_sets'] ?? 3 ) ),
				'reps'         => InputValidator::sanitize_text( (string) ( $data['default_reps'] ?? '10-12' ), 40 ),
				'rest_seconds' => max( 0, absint( $data['default_rest_seconds'] ?? 60 ) ),
				'tempo'        => InputValidator::sanitize_text( (string) ( $data['default_tempo'] ?? '' ), 40 ),
			);

		$now    = current_time( 'mysql' );
		$status_in = sanitize_key( (string) ( $data['status'] ?? 'active' ) );
		$record = array(
			'title'                => $title,
			'slug'                 => $slug,
			'sport_id'             => absint( $data['sport_id'] ?? 0 ),
			'discipline_code'      => $discipline,
			'category'             => $category,
			'description'          => InputValidator::sanitize_textarea( (string) ( $data['description'] ?? '' ), 3000 ),
			'instructions'         => InputValidator::sanitize_textarea( (string) ( $data['instructions'] ?? '' ), 4000 ),
			'muscle_groups'        => InputValidator::sanitize_text( (string) ( $data['muscle_groups'] ?? '' ), 255 ),
			'difficulty'           => $difficulty,
			'equipment'            => InputValidator::sanitize_text( (string) ( $data['equipment'] ?? '' ), 191 ),
			'default_metrics_json' => (string) wp_json_encode( $default_metrics, JSON_UNESCAPED_UNICODE ),
			'media_json'           => (string) wp_json_encode( $media, JSON_UNESCAPED_UNICODE ),
			'video_url'            => $video_url,
			'audio_url'            => $audio_url,
			'image_url'            => $image_url,
			'safety_notes'         => InputValidator::sanitize_textarea( (string) ( $data['safety_notes'] ?? '' ), 1500 ),
			'tags'                 => InputValidator::sanitize_text( (string) ( $data['tags'] ?? '' ), 255 ),
			'status'               => in_array( $status_in, array( 'active', 'archived' ), true ) ? $status_in : 'active',
			'updated_at'           => $now,
		);
		if ( $id <= 0 ) {
			$record['created_by'] = $actor_id;
			$record['created_at'] = $now;
		}

		$saved_id = $this->repo->save_exercise( $record, $id );
		if ( is_wp_error( $saved_id ) ) {
			return $saved_id;
		}

		$this->audit->log(
			$id > 0 ? 'exercise_updated' : 'exercise_created',
			'exercise',
			(int) $saved_id,
			array( 'title' => $title, 'category' => $category ),
			$actor_id,
			'info'
		);

		return $this->get_exercise( (int) $saved_id );
	}

	/**
	 * Delete an exercise cleanly from the library.
	 *
	 * @param int $id Exercise ID.
	 * @return bool|WP_Error
	 */
	public function delete_exercise( $id ) {
		$actor_id = get_current_user_id();
		$ex_id    = absint( $id );
		$existing = $this->repo->get_exercise( $ex_id );
		if ( ! $existing ) {
			return new WP_Error( 'exercise_not_found', __( 'حرکت ورزشی موردنظر یافت نشد.', 'notan-academy' ), array( 'status' => 404 ) );
		}

		$is_owner_coach = $this->permissions->has_cap( $actor_id, 'notan_manage_training_plans' )
			&& (int) ( $existing->created_by ?? 0 ) === (int) $actor_id;

		if (
			! $this->permissions->can_manage_academy( $actor_id )
			&& ! $this->permissions->has_cap( $actor_id, 'notan_manage_training_templates' )
			&& ! $is_owner_coach
		) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز حذف حرکت ورزشی را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}
		$res = $this->repo->delete_exercise( $ex_id );
		if ( true === $res ) {
			$this->audit->log( 'exercise_deleted', 'exercise', $ex_id, array(), $actor_id, 'notice' );
		}
		return $res;
	}

	/**
	 * Build an independent workout-item payload cloned from a reusable exercise.
	 * Modifying the returned snapshot never mutates the library exercise.
	 *
	 * @param int $exercise_id Exercise ID.
	 * @return array<string, mixed>|null
	 */
	public function snapshot_for_workout( $exercise_id ) {
		$ex = $this->get_exercise( $exercise_id );
		if ( ! $ex ) {
			return null;
		}
		$dm = is_array( $ex['default_metrics'] ) ? $ex['default_metrics'] : array();
		return array(
			'exercise_id'         => (int) $ex['id'],
			'title'               => (string) $ex['title'],
			'discipline_code'     => (string) $ex['discipline_code'],
			'target_sets'         => absint( $dm['sets'] ?? 3 ),
			'target_reps'         => (string) ( $dm['reps'] ?? '10-12' ),
			'rest_seconds'        => absint( $dm['rest_seconds'] ?? 60 ),
			'tempo'               => (string) ( $dm['tempo'] ?? '' ),
			'coach_notes'         => (string) $ex['instructions'],
			'recovery_notes'      => (string) $ex['safety_notes'],
			'media'               => array(
				'video_url' => (string) $ex['video_url'],
				'audio_url' => (string) $ex['audio_url'],
				'image_url' => (string) $ex['image_url'],
				'gallery'   => is_array( $ex['media'] ) ? $ex['media'] : array(),
			),
		);
	}

	/**
	 * Format exercise row.
	 *
	 * @param object $row Row object.
	 * @return array<string, mixed>
	 */
	public function format_exercise( $row ) {
		$dm    = json_decode( (string) ( $row->default_metrics_json ?? '{}' ), true );
		$media = json_decode( (string) ( $row->media_json ?? '[]' ), true );
		return array(
			'id'              => (int) ( $row->id ?? 0 ),
			'title'           => (string) ( $row->title ?? '' ),
			'slug'            => (string) ( $row->slug ?? '' ),
			'sport_id'        => (int) ( $row->sport_id ?? 0 ),
			'discipline_code' => (string) ( $row->discipline_code ?? 'general' ),
			'category'        => (string) ( $row->category ?? 'strength' ),
			'description'     => (string) ( $row->description ?? '' ),
			'instructions'    => (string) ( $row->instructions ?? '' ),
			'muscle_groups'   => (string) ( $row->muscle_groups ?? '' ),
			'difficulty'      => (string) ( $row->difficulty ?? 'intermediate' ),
			'equipment'       => (string) ( $row->equipment ?? '' ),
			'default_metrics' => is_array( $dm ) ? $dm : array(),
			'media'           => is_array( $media ) ? $media : array(),
			'video_url'       => (string) ( $row->video_url ?? '' ),
			'audio_url'       => (string) ( $row->audio_url ?? '' ),
			'image_url'       => (string) ( $row->image_url ?? '' ),
			'safety_notes'    => (string) ( $row->safety_notes ?? '' ),
			'tags'            => (string) ( $row->tags ?? '' ),
			'created_by'      => (int) ( $row->created_by ?? 0 ),
			'status'          => (string) ( $row->status ?? 'active' ),
		);
	}
}
