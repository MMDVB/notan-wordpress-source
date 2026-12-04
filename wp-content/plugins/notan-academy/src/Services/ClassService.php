<?php
/**
 * Notan Academy — Class Service (Phase 3)
 *
 * Manages academy classes/courses (in-person, online, hybrid), capacity,
 * public catalog filters, cloning, and safe archiving.
 *
 * @package NotanAcademy\Services
 * @since   2.0.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Repositories\ClassRepository;
use NotanAcademy\Repositories\EnrollmentRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\InputValidator;
use NotanAcademy\Security\PermissionService;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ClassService {

	const ALLOWED_DELIVERY_TYPES = array( 'online', 'in-person', 'hybrid' );
	const ALLOWED_STATUSES       = array( 'publish', 'draft', 'full', 'archived' );

	private $repo;
	private $enrollments;
	private $permissions;
	private $audit;

	public function __construct(
		ClassRepository $repo,
		EnrollmentRepository $enrollments,
		PermissionService $permissions,
		AuditLogger $audit
	) {
		$this->repo        = $repo;
		$this->enrollments = $enrollments;
		$this->permissions = $permissions;
		$this->audit       = $audit;
	}

	/**
	 * Public catalog search (shows published & visible classes with remaining capacity).
	 *
	 * @param array<string, mixed> $args Filters: sport_id, coach_user_id, delivery_type, search, page, per_page.
	 * @return array<string, mixed>
	 */
	public function get_public_catalog( array $args = array() ) {
		$args['status']     = 'publish';
		$args['visibility'] = 'public';
		$res                = $this->repo->search_classes( $args );

		$items = array();
		foreach ( $res['items'] as $row ) {
			$items[] = $this->format_class( $row );
		}
		$res['items'] = $items;
		return $res;
	}

	/**
	 * Admin/staff list of classes.
	 *
	 * @param array<string, mixed> $args Filters.
	 * @return array<string, mixed>
	 */
	public function list_classes( array $args = array() ) {
		$res   = $this->repo->search_classes( $args );
		$items = array();
		foreach ( $res['items'] as $row ) {
			$items[] = $this->format_class( $row );
		}
		$res['items'] = $items;
		return $res;
	}

	/**
	 * Retrieve single class detail by ID or slug.
	 *
	 * @param int|string $id_or_slug Class ID or slug.
	 * @return array<string, mixed>|null
	 */
	public function get_class( $id_or_slug ) {
		$row = is_numeric( $id_or_slug )
			? $this->repo->find_by_id( absint( $id_or_slug ) )
			: $this->repo->find_one_by( array( 'slug' => sanitize_title( (string) $id_or_slug ) ) );
		return $row ? $this->format_class( $row ) : null;
	}

	/**
	 * Create a new academy class.
	 *
	 * @param array<string, mixed> $data Input fields.
	 * @return array<string, mixed>|WP_Error
	 */
	public function create_class( array $data ) {
		$actor_id = get_current_user_id();
		$allowed  = $this->permissions->authorize_or_wp_error(
			$this->permissions->has_cap( $actor_id, 'notan_manage_classes' ) || $this->permissions->can_manage_academy( $actor_id ),
			__( 'شما مجوز ایجاد کلاس جدید را ندارید.', 'notan-academy' )
		);
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$title = InputValidator::sanitize_text( isset( $data['title'] ) ? $data['title'] : '', 255 );
		if ( '' === $title ) {
			return new WP_Error( 'class_title_required', __( 'عنوان کلاس الزامی است.', 'notan-academy' ) );
		}

		$slug = ! empty( $data['slug'] ) ? sanitize_title( (string) $data['slug'] ) : sanitize_title( $title );
		if ( '' === $slug ) {
			$slug = 'class-' . time();
		}
		if ( $this->repo->find_one_by( array( 'slug' => $slug ) ) ) {
			$slug .= '-' . wp_rand( 100, 999 );
		}

		$delivery = 'online';
		if ( isset( $data['delivery_type'] ) && '' !== (string) $data['delivery_type'] ) {
			$delivery_ok = InputValidator::validate_enum( $data['delivery_type'], self::ALLOWED_DELIVERY_TYPES );
			if ( is_wp_error( $delivery_ok ) ) {
				return $delivery_ok;
			}
			$delivery = $delivery_ok;
		}

		$now    = current_time( 'mysql' );
		$record = array(
			'title'            => $title,
			'slug'             => $slug,
			'sport_id'         => absint( isset( $data['sport_id'] ) ? $data['sport_id'] : 0 ),
			'coach_user_id'    => absint( isset( $data['coach_user_id'] ) ? $data['coach_user_id'] : 0 ),
			'delivery_type'    => $delivery,
			'level_label'      => InputValidator::sanitize_text( isset( $data['level_label'] ) ? $data['level_label'] : '', 64 ),
			'schedule_text'    => InputValidator::sanitize_text( isset( $data['schedule_text'] ) ? $data['schedule_text'] : '', 255 ),
			'duration_label'   => InputValidator::sanitize_text( isset( $data['duration_label'] ) ? $data['duration_label'] : '', 100 ),
			'sessions_count'   => max( 0, absint( isset( $data['sessions_count'] ) ? $data['sessions_count'] : 0 ) ),
			'capacity'         => max( 0, absint( isset( $data['capacity'] ) ? $data['capacity'] : 0 ) ),
			'wc_product_id'    => absint( isset( $data['wc_product_id'] ) ? $data['wc_product_id'] : 0 ),
			'description'      => InputValidator::sanitize_textarea( isset( $data['description'] ) ? $data['description'] : '', 5000 ),
			'objectives_json'  => (string) wp_json_encode( isset( $data['objectives'] ) && is_array( $data['objectives'] ) ? $data['objectives'] : array(), JSON_UNESCAPED_UNICODE ),
			'audience_json'    => (string) wp_json_encode( isset( $data['audience'] ) && is_array( $data['audience'] ) ? $data['audience'] : array(), JSON_UNESCAPED_UNICODE ),
			'syllabus_json'    => (string) wp_json_encode( isset( $data['syllabus'] ) && is_array( $data['syllabus'] ) ? $data['syllabus'] : array(), JSON_UNESCAPED_UNICODE ),
			'thumbnail_id'     => absint( isset( $data['thumbnail_id'] ) ? $data['thumbnail_id'] : 0 ),
			'discipline_code'  => sanitize_key( isset( $data['discipline_code'] ) ? (string) $data['discipline_code'] : 'general' ),
			'start_date'       => ( ! empty( $data['start_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $data['start_date'] ) ) ? (string) $data['start_date'] : null,
			'end_date'         => ( ! empty( $data['end_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $data['end_date'] ) ) ? (string) $data['end_date'] : null,
			'price_toman'      => max( 0, absint( isset( $data['price_toman'] ) ? $data['price_toman'] : 0 ) ),
			'prerequisites'    => InputValidator::sanitize_textarea( isset( $data['prerequisites'] ) ? $data['prerequisites'] : '', 1000 ),
			'visibility'                   => in_array( sanitize_key( (string) ( $data['visibility'] ?? 'public' ) ), array( 'public', 'private' ), true ) ? sanitize_key( (string) ( $data['visibility'] ?? 'public' ) ) : 'public',
			'waitlist_enabled'             => isset( $data['waitlist_enabled'] ) ? ( ! empty( $data['waitlist_enabled'] ) ? 1 : 0 ) : 1,
			'location_text'                => InputValidator::sanitize_text( isset( $data['location_text'] ) ? $data['location_text'] : '', 255 ),
			'training_days'                => InputValidator::sanitize_text( isset( $data['training_days'] ) ? $data['training_days'] : '', 191 ),
			'start_time'                   => preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', trim( (string) ( $data['start_time'] ?? '' ) ) ) ? trim( (string) $data['start_time'] ) : '',
			'end_time'                     => preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', trim( (string) ( $data['end_time'] ?? '' ) ) ) ? trim( (string) $data['end_time'] ) : '',
			'session_duration_min'         => max( 0, absint( isset( $data['session_duration_min'] ) ? $data['session_duration_min'] : 0 ) ),
			'registration_deadline'        => ( ! empty( $data['registration_deadline'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}/', (string) $data['registration_deadline'] ) ) ? sanitize_text_field( (string) $data['registration_deadline'] ) : null,
			'required_profile_fields_json' => (string) wp_json_encode( isset( $data['required_profile_fields'] ) && is_array( $data['required_profile_fields'] ) ? array_values( array_map( 'sanitize_key', $data['required_profile_fields'] ) ) : array(), JSON_UNESCAPED_UNICODE ),
			'status'                       => in_array( sanitize_key( (string) ( $data['status'] ?? 'publish' ) ), self::ALLOWED_STATUSES, true ) ? sanitize_key( (string) ( $data['status'] ?? 'publish' ) ) : 'publish',
			'created_at'                   => $now,
			'updated_at'                   => $now,
		);

		$class_id = $this->repo->insert( $record );
		if ( is_wp_error( $class_id ) ) {
			return $class_id;
		}
		$this->sync_fallback_meta( (int) $class_id, $record );

		$this->audit->log( 'class_created', 'class', (int) $class_id, array( 'title' => $title ), $actor_id, 'notice' );
		return $this->get_class( (int) $class_id );
	}

	/**
	 * Update an existing class enforcing class ownership for coaches.
	 *
	 * @param int                  $class_id Class ID.
	 * @param array<string, mixed> $data     Fields to update.
	 * @return array<string, mixed>|WP_Error
	 */
	public function update_class( $class_id, array $data ) {
		$actor_id = get_current_user_id();
		$class_id = absint( $class_id );

		if ( ! $this->permissions->can_manage_class( $actor_id, $class_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز ویرایش این کلاس را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$existing = $this->repo->find_by_id( $class_id );
		if ( ! $existing ) {
			return new WP_Error( 'class_not_found', __( 'کلاس مورد نظر یافت نشد.', 'notan-academy' ) );
		}

		$update = array( 'updated_at' => current_time( 'mysql' ) );
		$text_fields = array(
			'title'          => 255,
			'level_label'    => 64,
			'schedule_text'  => 255,
			'duration_label' => 100,
		);
		foreach ( $text_fields as $k => $len ) {
			if ( isset( $data[ $k ] ) ) {
				$update[ $k ] = InputValidator::sanitize_text( $data[ $k ], $len );
			}
		}

		if ( isset( $data['description'] ) ) {
			$update['description'] = InputValidator::sanitize_textarea( $data['description'], 5000 );
		}
		if ( isset( $data['prerequisites'] ) ) {
			$update['prerequisites'] = InputValidator::sanitize_textarea( $data['prerequisites'], 1000 );
		}
		foreach ( array( 'sport_id', 'coach_user_id', 'sessions_count', 'capacity', 'wc_product_id', 'thumbnail_id', 'price_toman' ) as $int_k ) {
			if ( isset( $data[ $int_k ] ) ) {
				$update[ $int_k ] = max( 0, absint( $data[ $int_k ] ) );
			}
		}
		if ( isset( $data['delivery_type'] ) && '' !== (string) $data['delivery_type'] ) {
			$delivery_ok = InputValidator::validate_enum( $data['delivery_type'], self::ALLOWED_DELIVERY_TYPES );
			if ( is_wp_error( $delivery_ok ) ) {
				return $delivery_ok;
			}
			$update['delivery_type'] = $delivery_ok;
		}
		if ( isset( $data['status'] ) && in_array( sanitize_key( (string) $data['status'] ), self::ALLOWED_STATUSES, true ) ) {
			$update['status'] = sanitize_key( (string) $data['status'] );
		}
		if ( isset( $data['visibility'] ) && in_array( sanitize_key( (string) $data['visibility'] ), array( 'public', 'private' ), true ) ) {
			$update['visibility'] = sanitize_key( (string) $data['visibility'] );
		}
		if ( isset( $data['waitlist_enabled'] ) ) {
			$update['waitlist_enabled'] = ! empty( $data['waitlist_enabled'] ) ? 1 : 0;
		}
		if ( isset( $data['start_date'] ) ) {
			$update['start_date'] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $data['start_date'] ) ? (string) $data['start_date'] : null;
		}
		if ( isset( $data['end_date'] ) ) {
			$update['end_date'] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $data['end_date'] ) ? (string) $data['end_date'] : null;
		}
		if ( isset( $data['location_text'] ) ) {
			$update['location_text'] = InputValidator::sanitize_text( $data['location_text'], 255 );
		}
		if ( isset( $data['training_days'] ) ) {
			$update['training_days'] = InputValidator::sanitize_text( $data['training_days'], 191 );
		}
		if ( isset( $data['start_time'] ) ) {
			$t = trim( (string) $data['start_time'] );
			if ( '' === $t || preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $t ) ) {
				$update['start_time'] = $t;
			}
		}
		if ( isset( $data['end_time'] ) ) {
			$t = trim( (string) $data['end_time'] );
			if ( '' === $t || preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $t ) ) {
				$update['end_time'] = $t;
			}
		}
		if ( isset( $data['session_duration_min'] ) ) {
			$update['session_duration_min'] = max( 0, absint( $data['session_duration_min'] ) );
		}
		if ( isset( $data['registration_deadline'] ) ) {
			$dl = trim( (string) $data['registration_deadline'] );
			$update['registration_deadline'] = ( '' !== $dl && preg_match( '/^\d{4}-\d{2}-\d{2}/', $dl ) ) ? sanitize_text_field( $dl ) : null;
		}
		if ( isset( $data['required_profile_fields'] ) && is_array( $data['required_profile_fields'] ) ) {
			$update['required_profile_fields_json'] = (string) wp_json_encode( array_values( array_map( 'sanitize_key', $data['required_profile_fields'] ) ), JSON_UNESCAPED_UNICODE );
		}

		$res = $this->repo->update( $update, array( 'id' => $class_id ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$this->sync_fallback_meta( $class_id, $update );

		$this->audit->log( 'class_updated', 'class', $class_id, array( 'fields' => array_keys( $update ) ), $actor_id, 'info' );
		return $this->get_class( $class_id );
	}

	/**
	 * Duplicate a class cleanly without copying enrollments.
	 *
	 * @param int $class_id Source class ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public function duplicate_class( $class_id ) {
		$src = $this->get_class( $class_id );
		if ( ! $src ) {
			return new WP_Error( 'class_not_found', __( 'کلاس مبدا یافت نشد.', 'notan-academy' ) );
		}
		$src['title'] .= ' ' . __( '(کپی)', 'notan-academy' );
		unset( $src['slug'], $src['id'] );
		return $this->create_class( $src );
	}

	/**
	 * Archive or delete a class safely if no enrollments exist.
	 *
	 * @param int  $class_id    Class ID.
	 * @param bool $hard_delete True to attempt permanent delete if empty.
	 * @return true|WP_Error
	 */
	public function archive_or_delete( $class_id, $hard_delete = false ) {
		$class_id = absint( $class_id );
		$actor_id = get_current_user_id();

		if ( ! $this->permissions->can_manage_class( $actor_id, $class_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز حذف یا بایگانی این کلاس را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$occupied = $this->enrollments->count_occupied_seats( $class_id );
		if ( $hard_delete && $occupied > 0 ) {
			return new WP_Error(
				'class_has_enrollments',
				__( 'این کلاس دارای ثبت‌نام فعال است و قابل حذف نیست؛ می‌توانید وضعیت آن را بایگانی کنید.', 'notan-academy' )
			);
		}

		if ( $hard_delete ) {
			$res = $this->repo->delete_where( array( 'id' => $class_id ) );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$this->audit->log( 'class_deleted', 'class', $class_id, array(), $actor_id, 'notice' );
			return true;
		}

		$up = $this->update_class( $class_id, array( 'status' => 'archived' ) );
		return is_wp_error( $up ) ? $up : true;
	}

	/**
	 * Hydrate class row with computed seat availability & metadata.
	 *
	 * @param object $row DB row.
	 * @return array<string, mixed>
	 */
	public function format_class( $row ) {
		$cid      = (int) $row->id;
		$meta     = get_option( 'notan_academy_class_meta_' . $cid, array() );
		$meta     = is_array( $meta ) ? $meta : array();
		$capacity = (int) ( $row->capacity ?? 0 );
		$enrolled = isset( $row->enrolled_count ) ? (int) $row->enrolled_count : $this->enrollments->count_occupied_seats( $cid );
		$remaining = $capacity > 0 ? max( 0, $capacity - $enrolled ) : null;

		$coach_name = '';
		if ( (int) $row->coach_user_id > 0 ) {
			$cu         = get_userdata( (int) $row->coach_user_id );
			$coach_name = $cu ? (string) $cu->display_name : '';
		}

		$thumb_url = (int) $row->thumbnail_id > 0 && function_exists( 'wp_get_attachment_image_url' )
			? (string) wp_get_attachment_image_url( (int) $row->thumbnail_id, 'medium_large' )
			: '';

		$req_fields_raw = isset( $row->required_profile_fields_json )
			? (string) $row->required_profile_fields_json
			: (string) ( $meta['required_profile_fields_json'] ?? '[]' );
		$req_fields     = json_decode( $req_fields_raw, true );

		return array(
			'id'                      => $cid,
			'title'                   => (string) $row->title,
			'slug'                    => (string) $row->slug,
			'sport_id'                => (int) $row->sport_id,
			'sport_name'              => isset( $row->sport_name ) ? (string) $row->sport_name : '',
			'coach_user_id'           => (int) $row->coach_user_id,
			'coach_name'              => $coach_name,
			'delivery_type'           => (string) $row->delivery_type,
			'level_label'             => (string) $row->level_label,
			'schedule_text'           => (string) $row->schedule_text,
			'duration_label'          => (string) $row->duration_label,
			'sessions_count'          => (int) $row->sessions_count,
			'capacity'                => $capacity,
			'enrolled_count'          => $enrolled,
			'remaining_seats'         => $remaining,
			'is_full'                 => ( $capacity > 0 && $enrolled >= $capacity ),
			'wc_product_id'           => (int) $row->wc_product_id,
			'description'             => (string) ( $row->description ?? '' ),
			'objectives'              => json_decode( (string) ( $row->objectives_json ?? '[]' ), true ) ?: array(),
			'audience'                => json_decode( (string) ( $row->audience_json ?? '[]' ), true ) ?: array(),
			'syllabus'                => json_decode( (string) ( $row->syllabus_json ?? '[]' ), true ) ?: array(),
			'thumbnail_id'            => (int) $row->thumbnail_id,
			'thumbnail_url'           => $thumb_url,
			'discipline_code'         => isset( $row->discipline_code ) ? (string) $row->discipline_code : (string) ( $meta['discipline_code'] ?? 'general' ),
			'start_date'              => isset( $row->start_date ) ? (string) $row->start_date : (string) ( $meta['start_date'] ?? '' ),
			'end_date'                => isset( $row->end_date ) ? (string) $row->end_date : (string) ( $meta['end_date'] ?? '' ),
			'price_toman'             => isset( $row->price_toman ) ? (int) $row->price_toman : absint( $meta['price_toman'] ?? 0 ),
			'prerequisites'           => isset( $row->prerequisites ) ? (string) $row->prerequisites : (string) ( $meta['prerequisites'] ?? '' ),
			'visibility'              => isset( $row->visibility ) ? (string) $row->visibility : (string) ( $meta['visibility'] ?? 'public' ),
			'waitlist_enabled'        => isset( $row->waitlist_enabled ) ? (bool) $row->waitlist_enabled : ( isset( $meta['waitlist_enabled'] ) ? (bool) $meta['waitlist_enabled'] : true ),
			'location_text'           => isset( $row->location_text ) ? (string) $row->location_text : (string) ( $meta['location_text'] ?? '' ),
			'training_days'           => isset( $row->training_days ) ? (string) $row->training_days : (string) ( $meta['training_days'] ?? '' ),
			'start_time'              => isset( $row->start_time ) ? (string) $row->start_time : (string) ( $meta['start_time'] ?? '' ),
			'end_time'                => isset( $row->end_time ) ? (string) $row->end_time : (string) ( $meta['end_time'] ?? '' ),
			'session_duration_min'    => isset( $row->session_duration_min ) ? (int) $row->session_duration_min : absint( $meta['session_duration_min'] ?? 0 ),
			'registration_deadline'   => isset( $row->registration_deadline ) ? (string) $row->registration_deadline : (string) ( $meta['registration_deadline'] ?? '' ),
			'required_profile_fields' => is_array( $req_fields ) ? $req_fields : array(),
			'status'                  => (string) $row->status,
		);
	}

	/**
	 * Server-side eligibility evaluation before enrolling an athlete into a class.
	 *
	 * @param int $class_id Class ID.
	 * @param int $user_id  Athlete WP user ID (0 for anonymous catalog preview).
	 * @return array{eligible: bool, reason_code: string, message: string}
	 */
	public function check_enrollment_eligibility( $class_id, $user_id = 0 ) {
		$cls = $this->get_class( $class_id );
		if ( ! $cls ) {
			return array( 'eligible' => false, 'reason_code' => 'class_not_found', 'message' => __( 'کلاس مورد نظر یافت نشد.', 'notan-academy' ) );
		}
		if ( in_array( $cls['status'], array( 'archived', 'draft' ), true ) ) {
			return array( 'eligible' => false, 'reason_code' => 'class_unavailable', 'message' => __( 'ثبت‌نام برای این کلاس در حال حاضر فعال نیست.', 'notan-academy' ) );
		}
		if ( ! empty( $cls['registration_deadline'] ) ) {
			$dl_ts = strtotime( substr( (string) $cls['registration_deadline'], 0, 10 ) . ' 23:59:59' );
			if ( false !== $dl_ts && current_time( 'timestamp' ) > $dl_ts ) {
				return array( 'eligible' => false, 'reason_code' => 'deadline_passed', 'message' => __( 'مهلت ثبت‌نام این کلاس به پایان رسیده است.', 'notan-academy' ) );
			}
		}
		if ( ! empty( $cls['is_full'] ) && empty( $cls['waitlist_enabled'] ) ) {
			return array( 'eligible' => false, 'reason_code' => 'class_full', 'message' => __( 'ظرفیت کلاس تکمیل شده و لیست انتظار غیرفعال است.', 'notan-academy' ) );
		}
		$user_id = absint( $user_id );
		if ( $user_id > 0 ) {
			$existing = $this->enrollments->find_one_by( array( 'class_id' => $cls['id'], 'user_id' => $user_id ) );
			if ( $existing && in_array( (string) $existing->status, array( 'active', 'pending' ), true ) ) {
				return array( 'eligible' => false, 'reason_code' => 'already_enrolled', 'message' => __( 'شما هم‌اکنون در این کلاس ثبت‌نام هستید.', 'notan-academy' ) );
			}
		}
		return array( 'eligible' => true, 'reason_code' => 'ok', 'message' => '' );
	}

	private function sync_fallback_meta( $class_id, array $fields ) {
		$meta = get_option( 'notan_academy_class_meta_' . absint( $class_id ), array() );
		$meta = is_array( $meta ) ? $meta : array();
		$keys = array(
			'discipline_code', 'start_date', 'end_date', 'price_toman', 'prerequisites', 'visibility', 'waitlist_enabled',
			'location_text', 'training_days', 'start_time', 'end_time', 'session_duration_min', 'registration_deadline', 'required_profile_fields_json',
		);
		foreach ( $keys as $k ) {
			if ( array_key_exists( $k, $fields ) ) {
				$meta[ $k ] = $fields[ $k ];
			}
		}
		update_option( 'notan_academy_class_meta_' . absint( $class_id ), $meta, false );
	}
}
