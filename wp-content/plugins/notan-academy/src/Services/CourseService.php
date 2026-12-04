<?php
/**
 * Notan Academy — Native WordPress Course Service (v3.0.0)
 *
 * Implements native Notan Academy course management completely independent of Tutor LMS
 * and cleanly separated from Training Plans:
 * - Course CRUD, status transitions (draft / published / completed / archived), delete protection
 * - Category, discipline, difficulty, delivery type, price & capacity catalog search
 * - Structured syllabus modules & sessions CRUD
 * - Transaction-safe enrollment, capacity enforcement, duplicate blocking, cancellation
 * - Session completion tracking & real progress percentage calculation
 *
 * @package NotanAcademy\Services
 * @since   3.0.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Database\TransactionManager;
use NotanAcademy\Repositories\CourseEnrollmentRepository;
use NotanAcademy\Repositories\CourseRepository;
use NotanAcademy\Repositories\CourseSessionRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\InputValidator;
use NotanAcademy\Security\PermissionService;
use NotanAcademy\Security\UploadGuard;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CourseService {

	const ALLOWED_COURSE_TYPES = array( 'online', 'in_person', 'hybrid', 'self_paced' );
	const ALLOWED_DIFFICULTIES = array( 'beginner', 'intermediate', 'advanced' );
	const ALLOWED_STATUSES     = array( 'draft', 'published', 'completed', 'archived' );
	const ALLOWED_DELIVERY     = array( 'online', 'in_person', 'video', 'document' );
	const COURSE_IMAGE_MIMES   = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'webp'         => 'image/webp',
		'gif'          => 'image/gif',
	);

	private $courses;
	private $sessions;
	private $enrollments;
	private $transactions;
	private $permissions;
	private $audit;

	public function __construct(
		CourseRepository $courses,
		CourseSessionRepository $sessions,
		CourseEnrollmentRepository $enrollments,
		TransactionManager $transactions,
		PermissionService $permissions,
		AuditLogger $audit
	) {
		$this->courses      = $courses;
		$this->sessions     = $sessions;
		$this->enrollments  = $enrollments;
		$this->transactions = $transactions;
		$this->permissions  = $permissions;
		$this->audit        = $audit;
	}

	/**
	 * Canonical native course categories with Persian labels.
	 *
	 * @return array<string, string>
	 */
	public static function get_category_labels() {
		return array(
			'general'      => __( 'عمومی آکادمی', 'notan-academy' ),
			'bodybuilding' => __( 'بدنسازی و فیتنس', 'notan-academy' ),
			'athletics'    => __( 'دوومیدانی تخصصی', 'notan-academy' ),
			'conditioning' => __( 'آمادگی جسمانی و استقامت', 'notan-academy' ),
			'nutrition'    => __( 'تغذیه ورزشی', 'notan-academy' ),
			'recovery'     => __( 'ریکاوری و پیشگیری از آسیب', 'notan-academy' ),
		);
	}

	/**
	 * Canonical difficulty labels.
	 *
	 * @return array<string, string>
	 */
	public static function get_difficulty_labels() {
		return array(
			'beginner'     => __( 'مبتدی', 'notan-academy' ),
			'intermediate' => __( 'متوسط', 'notan-academy' ),
			'advanced'     => __( 'پیشرفته', 'notan-academy' ),
		);
	}

	/**
	 * Canonical course delivery type labels.
	 *
	 * @return array<string, string>
	 */
	public static function get_course_type_labels() {
		return array(
			'online'     => __( 'آنلاین زنده', 'notan-academy' ),
			'in_person'  => __( 'حضوری', 'notan-academy' ),
			'hybrid'     => __( 'ترکیبی (حضوری + آنلاین)', 'notan-academy' ),
			'self_paced' => __( 'ویدیویی / خودآموز', 'notan-academy' ),
		);
	}

	/**
	 * Canonical course status labels.
	 *
	 * @return array<string, string>
	 */
	public static function get_status_labels() {
		return array(
			'draft'     => __( 'پیش‌نویس', 'notan-academy' ),
			'published' => __( 'منتشرشده', 'notan-academy' ),
			'completed' => __( 'تکمیل‌شده', 'notan-academy' ),
			'archived'  => __( 'بایگانی‌شده', 'notan-academy' ),
		);
	}

	/**
	 * Find native course linked to a WooCommerce product ID.
	 *
	 * @param int $wc_product_id WooCommerce product ID.
	 * @return object|null
	 */
	public function find_by_wc_product( $wc_product_id ) {
		return $this->courses->find_by_wc_product( $wc_product_id );
	}

	/**
	 * Public catalog search showing published & visible native courses.
	 *
	 * @param array<string, mixed> $args Search & filter criteria.
	 * @return array<string, mixed>
	 */
	public function get_public_catalog( array $args = array() ) {
		$args['status']     = 'published';
		$args['visibility'] = 'public';
		$res                = $this->courses->search_courses( $args );

		$items = array();
		foreach ( $res['items'] as $row ) {
			$items[] = $this->format_course( $row, false );
		}
		$res['items'] = $items;
		return $res;
	}

	/**
	 * Admin/staff list of courses across statuses.
	 *
	 * @param array<string, mixed> $args Search & filter criteria.
	 * @return array<string, mixed>
	 */
	public function list_courses( array $args = array() ) {
		$res   = $this->courses->search_courses( $args );
		$items = array();
		foreach ( $res['items'] as $row ) {
			$items[] = $this->format_course( $row, false );
		}
		$res['items'] = $items;
		return $res;
	}

	/**
	 * Retrieve a single native course by numeric ID or slug.
	 *
	 * @param int|string $id_or_slug       Course ID or slug.
	 * @param bool       $include_sessions Whether to include structured syllabus modules & sessions.
	 * @return array<string, mixed>|null
	 */
	public function get_course( $id_or_slug, $include_sessions = true ) {
		$row = is_numeric( $id_or_slug )
			? $this->courses->find_by_id( absint( $id_or_slug ) )
			: $this->courses->find_by_slug( (string) $id_or_slug );

		if ( ! $row ) {
			return null;
		}
		return $this->format_course( $row, (bool) $include_sessions );
	}

	/**
	 * Create a native course.
	 *
	 * @param array<string, mixed>      $data Course attributes.
	 * @param array<string, mixed>|null $file Optional uploaded image file (`$_FILES['thumbnail_file']`).
	 * @return array<string, mixed>|WP_Error
	 */
	public function create_course( array $data, $file = null ) {
		$actor_id = get_current_user_id();
		$allowed  = $this->permissions->authorize_or_wp_error(
			$this->permissions->has_cap( $actor_id, 'notan_manage_classes' ) || $this->permissions->can_manage_academy( $actor_id ),
			__( 'شما مجوز ایجاد دوره آموزشی جدید را ندارید.', 'notan-academy' )
		);
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$title = InputValidator::sanitize_text( isset( $data['title'] ) ? $data['title'] : '', 255 );
		if ( '' === $title ) {
			return new WP_Error( 'course_title_required', __( 'عنوان دوره آموزشی الزامی است.', 'notan-academy' ) );
		}

		$slug = ! empty( $data['slug'] ) ? sanitize_title( (string) $data['slug'] ) : sanitize_title( $title );
		if ( '' === $slug ) {
			$slug = 'course-' . time();
		}
		if ( $this->courses->find_by_slug( $slug ) ) {
			$slug .= '-' . wp_rand( 100, 999 );
		}

		$course_type = 'online';
		if ( isset( $data['course_type'] ) && '' !== (string) $data['course_type'] ) {
			$ct_ok = InputValidator::validate_enum( $data['course_type'], self::ALLOWED_COURSE_TYPES );
			if ( is_wp_error( $ct_ok ) ) {
				return $ct_ok;
			}
			$course_type = $ct_ok;
		}

		$difficulty = 'intermediate';
		if ( isset( $data['difficulty'] ) && '' !== (string) $data['difficulty'] ) {
			$df_ok = InputValidator::validate_enum( $data['difficulty'], self::ALLOWED_DIFFICULTIES );
			if ( is_wp_error( $df_ok ) ) {
				return $df_ok;
			}
			$difficulty = $df_ok;
		}

		$status = 'draft';
		if ( isset( $data['status'] ) && '' !== (string) $data['status'] ) {
			$st_ok = InputValidator::validate_enum( $data['status'], self::ALLOWED_STATUSES );
			if ( is_wp_error( $st_ok ) ) {
				return $st_ok;
			}
			$status = $st_ok;
		}

		$thumbnail_id = $this->resolve_thumbnail_id( $data, $file, 0 );
		if ( is_wp_error( $thumbnail_id ) ) {
			return $thumbnail_id;
		}

		$category = ! empty( $data['category'] ) ? sanitize_key( (string) $data['category'] ) : 'general';
		$now      = current_time( 'mysql' );

		$record = array(
			'title'             => $title,
			'slug'              => $slug,
			'category'          => $category,
			'sport_id'          => absint( isset( $data['sport_id'] ) ? $data['sport_id'] : 0 ),
			'discipline_code'   => sanitize_key( isset( $data['discipline_code'] ) ? (string) $data['discipline_code'] : 'general' ),
			'coach_user_id'     => absint( isset( $data['coach_user_id'] ) ? $data['coach_user_id'] : 0 ),
			'course_type'       => $course_type,
			'difficulty'        => $difficulty,
			'description'       => InputValidator::sanitize_textarea( isset( $data['description'] ) ? $data['description'] : '', 8000 ),
			'short_description' => InputValidator::sanitize_textarea( isset( $data['short_description'] ) ? $data['short_description'] : '', 600 ),
			'prerequisites'     => InputValidator::sanitize_textarea( isset( $data['prerequisites'] ) ? $data['prerequisites'] : '', 1500 ),
			'objectives_json'   => (string) wp_json_encode( $this->sanitize_string_list( isset( $data['objectives'] ) ? $data['objectives'] : array() ), JSON_UNESCAPED_UNICODE ),
			'audience_json'     => (string) wp_json_encode( $this->sanitize_string_list( isset( $data['audience'] ) ? $data['audience'] : array() ), JSON_UNESCAPED_UNICODE ),
			'schedule_text'     => InputValidator::sanitize_text( isset( $data['schedule_text'] ) ? $data['schedule_text'] : '', 255 ),
			'location_text'     => InputValidator::sanitize_text( isset( $data['location_text'] ) ? $data['location_text'] : '', 255 ),
			'duration_label'    => InputValidator::sanitize_text( isset( $data['duration_label'] ) ? $data['duration_label'] : '', 100 ),
			'start_date'        => ( ! empty( $data['start_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $data['start_date'] ) ) ? (string) $data['start_date'] : null,
			'end_date'          => ( ! empty( $data['end_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $data['end_date'] ) ) ? (string) $data['end_date'] : null,
			'capacity'          => max( 0, absint( isset( $data['capacity'] ) ? $data['capacity'] : 0 ) ),
			'price_toman'       => max( 0, absint( isset( $data['price_toman'] ) ? $data['price_toman'] : 0 ) ),
			'wc_product_id'     => max( 0, absint( isset( $data['wc_product_id'] ) ? $data['wc_product_id'] : 0 ) ),
			'thumbnail_id'      => (int) $thumbnail_id,
			'visibility'        => ( static function ( $v ) {
				$v = sanitize_key( (string) $v );
				return in_array( $v, array( 'public', 'private' ), true ) ? $v : 'public';
			} )( $data['visibility'] ?? 'public' ),
			'status'            => $status,
			'created_by'        => $actor_id,
			'created_at'        => $now,
			'updated_at'        => $now,
		);

		$course_id = $this->courses->insert( $record );
		if ( is_wp_error( $course_id ) ) {
			return $course_id;
		}

		if ( ! empty( $data['sessions'] ) && is_array( $data['sessions'] ) ) {
			foreach ( $data['sessions'] as $idx => $s_item ) {
				if ( is_array( $s_item ) ) {
					if ( ! isset( $s_item['session_order'] ) ) {
						$s_item['session_order'] = $idx + 1;
					}
					$this->create_session_row( (int) $course_id, $s_item );
				}
			}
		}

		$this->audit->log( 'course_created', 'course', (int) $course_id, array( 'title' => $title, 'status' => $status ), $actor_id, 'notice' );
		return $this->get_course( (int) $course_id, true );
	}

	/**
	 * Update an existing native course enforcing course management or coach ownership.
	 *
	 * @param int                       $course_id Course ID.
	 * @param array<string, mixed>      $data      Fields to update.
	 * @param array<string, mixed>|null $file      Optional uploaded image file (`$_FILES['thumbnail_file']`).
	 * @return array<string, mixed>|WP_Error
	 */
	public function update_course( $course_id, array $data, $file = null ) {
		$actor_id  = get_current_user_id();
		$course_id = absint( $course_id );

		if ( ! $this->permissions->can_manage_course( $actor_id, $course_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز ویرایش این دوره را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$existing = $this->courses->find_by_id( $course_id );
		if ( ! $existing ) {
			return new WP_Error( 'course_not_found', __( 'دوره آموزشی یافت نشد.', 'notan-academy' ) );
		}

		$update = array( 'updated_at' => current_time( 'mysql' ) );

		foreach ( array( 'title' => 255, 'schedule_text' => 255, 'location_text' => 255, 'duration_label' => 100 ) as $field => $max_len ) {
			if ( isset( $data[ $field ] ) ) {
				$clean = InputValidator::sanitize_text( $data[ $field ], $max_len );
				if ( 'title' === $field && '' === $clean ) {
					continue;
				}
				$update[ $field ] = $clean;
			}
		}

		if ( isset( $data['category'] ) && '' !== (string) $data['category'] ) {
			$update['category'] = sanitize_key( (string) $data['category'] );
		}
		if ( isset( $data['discipline_code'] ) && '' !== (string) $data['discipline_code'] ) {
			$update['discipline_code'] = sanitize_key( (string) $data['discipline_code'] );
		}
		if ( isset( $data['description'] ) ) {
			$update['description'] = InputValidator::sanitize_textarea( $data['description'], 8000 );
		}
		if ( isset( $data['short_description'] ) ) {
			$update['short_description'] = InputValidator::sanitize_textarea( $data['short_description'], 600 );
		}
		if ( isset( $data['prerequisites'] ) ) {
			$update['prerequisites'] = InputValidator::sanitize_textarea( $data['prerequisites'], 1500 );
		}
		if ( isset( $data['objectives'] ) ) {
			$update['objectives_json'] = (string) wp_json_encode( $this->sanitize_string_list( $data['objectives'] ), JSON_UNESCAPED_UNICODE );
		}
		if ( isset( $data['audience'] ) ) {
			$update['audience_json'] = (string) wp_json_encode( $this->sanitize_string_list( $data['audience'] ), JSON_UNESCAPED_UNICODE );
		}
		foreach ( array( 'sport_id', 'coach_user_id', 'capacity', 'price_toman', 'wc_product_id' ) as $int_field ) {
			if ( isset( $data[ $int_field ] ) ) {
				$update[ $int_field ] = max( 0, absint( $data[ $int_field ] ) );
			}
		}
		if ( UploadGuard::has_upload_payload( $file ) || ! empty( $data['remove_thumbnail'] ) || isset( $data['thumbnail_id'] ) ) {
			$resolved_thumb = $this->resolve_thumbnail_id( $data, $file, (int) ( $existing->thumbnail_id ?? 0 ) );
			if ( is_wp_error( $resolved_thumb ) ) {
				return $resolved_thumb;
			}
			$update['thumbnail_id'] = (int) $resolved_thumb;
		}
		if ( isset( $data['course_type'] ) && '' !== (string) $data['course_type'] ) {
			$ct_ok = InputValidator::validate_enum( $data['course_type'], self::ALLOWED_COURSE_TYPES );
			if ( is_wp_error( $ct_ok ) ) {
				return $ct_ok;
			}
			$update['course_type'] = $ct_ok;
		}
		if ( isset( $data['difficulty'] ) && '' !== (string) $data['difficulty'] ) {
			$df_ok = InputValidator::validate_enum( $data['difficulty'], self::ALLOWED_DIFFICULTIES );
			if ( is_wp_error( $df_ok ) ) {
				return $df_ok;
			}
			$update['difficulty'] = $df_ok;
		}
		if ( isset( $data['status'] ) && '' !== (string) $data['status'] ) {
			$st_ok = InputValidator::validate_enum( $data['status'], self::ALLOWED_STATUSES );
			if ( is_wp_error( $st_ok ) ) {
				return $st_ok;
			}
			$update['status'] = $st_ok;
		}
		if ( isset( $data['visibility'] ) && in_array( sanitize_key( (string) $data['visibility'] ), array( 'public', 'private' ), true ) ) {
			$update['visibility'] = sanitize_key( (string) $data['visibility'] );
		}
		if ( isset( $data['start_date'] ) ) {
			$update['start_date'] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $data['start_date'] ) ? (string) $data['start_date'] : null;
		}
		if ( isset( $data['end_date'] ) ) {
			$update['end_date'] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $data['end_date'] ) ? (string) $data['end_date'] : null;
		}

		$res = $this->courses->update( $update, array( 'id' => $course_id ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$this->audit->log( 'course_updated', 'course', $course_id, array( 'fields' => array_keys( $update ) ), $actor_id, 'info' );
		return $this->get_course( $course_id, true );
	}

	/**
	 * Publish a draft/archived course.
	 *
	 * @param int $course_id Course ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public function publish_course( $course_id ) {
		return $this->update_course( $course_id, array( 'status' => 'published' ) );
	}

	/**
	 * Archive a course safely without removing existing enrollment history.
	 *
	 * @param int $course_id Course ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public function archive_course( $course_id ) {
		return $this->update_course( $course_id, array( 'status' => 'archived' ) );
	}

	/**
	 * Delete or archive a native course cleanly (blocks permanent deletion when enrollments exist).
	 *
	 * @param int  $course_id   Course ID.
	 * @param bool $hard_delete True to permanently delete empty courses.
	 * @return true|WP_Error
	 */
	public function delete_or_archive_course( $course_id, $hard_delete = false ) {
		$actor_id  = get_current_user_id();
		$course_id = absint( $course_id );

		if ( ! $this->permissions->can_manage_course( $actor_id, $course_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز حذف یا بایگانی این دوره را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$existing = $this->courses->find_by_id( $course_id );
		if ( ! $existing ) {
			return new WP_Error( 'course_not_found', __( 'دوره آموزشی یافت نشد.', 'notan-academy' ) );
		}

		if ( $hard_delete ) {
			$total_enrollments = $this->enrollments->count( array( 'course_id' => $course_id ) );
			if ( $total_enrollments > 0 ) {
				return new WP_Error(
					'course_has_enrollments',
					__( 'این دوره دارای سابقه ثبت‌نام ورزشکار است و قابل حذف نیست؛ برای توقف ثبت‌نام آن را بایگانی کنید.', 'notan-academy' )
				);
			}

			$this->sessions->delete_where( array( 'course_id' => $course_id ) );
			$res = $this->courses->delete_where( array( 'id' => $course_id ) );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$this->audit->log( 'course_deleted', 'course', $course_id, array(), $actor_id, 'notice' );
			return true;
		}

		$up = $this->archive_course( $course_id );
		return is_wp_error( $up ) ? $up : true;
	}

	/**
	 * Add a syllabus session to a native course.
	 *
	 * @param int                  $course_id Course ID.
	 * @param array<string, mixed> $data      Session payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public function add_session( $course_id, array $data ) {
		$actor_id  = get_current_user_id();
		$course_id = absint( $course_id );

		if ( ! $this->permissions->can_manage_course( $actor_id, $course_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز افزودن جلسه به این دوره را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}
		if ( ! $this->courses->find_by_id( $course_id ) ) {
			return new WP_Error( 'course_not_found', __( 'دوره آموزشی یافت نشد.', 'notan-academy' ) );
		}

		$session_id = $this->create_session_row( $course_id, $data );
		if ( is_wp_error( $session_id ) ) {
			return $session_id;
		}

		$this->audit->log( 'course_session_added', 'course_session', (int) $session_id, array( 'course_id' => $course_id ), $actor_id, 'info' );
		$row = $this->sessions->find_by_id( (int) $session_id );
		return $row ? $this->format_session( $row ) : array( 'id' => (int) $session_id );
	}

	/**
	 * Update an existing course session.
	 *
	 * @param int                  $session_id Session ID.
	 * @param array<string, mixed> $data       Fields to update.
	 * @return array<string, mixed>|WP_Error
	 */
	public function update_session( $session_id, array $data ) {
		$actor_id   = get_current_user_id();
		$session_id = absint( $session_id );
		$existing   = $this->sessions->find_by_id( $session_id );
		if ( ! $existing ) {
			return new WP_Error( 'session_not_found', __( 'جلسه دوره یافت نشد.', 'notan-academy' ) );
		}
		if ( ! $this->permissions->can_manage_course( $actor_id, (int) $existing->course_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز ویرایش این جلسه دوره را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$update = array( 'updated_at' => current_time( 'mysql' ) );
		if ( isset( $data['module_title'] ) ) {
			$update['module_title'] = InputValidator::sanitize_text( $data['module_title'], 255 );
		}
		if ( isset( $data['title'] ) ) {
			$clean_title = InputValidator::sanitize_text( $data['title'], 255 );
			if ( '' !== $clean_title ) {
				$update['title'] = $clean_title;
			}
		}
		if ( isset( $data['description'] ) ) {
			$update['description'] = InputValidator::sanitize_textarea( $data['description'], 4000 );
		}
		if ( isset( $data['content_html'] ) ) {
			$update['content_html'] = wp_kses_post( (string) $data['content_html'] );
		}
		if ( isset( $data['delivery_mode'] ) && in_array( sanitize_key( (string) $data['delivery_mode'] ), self::ALLOWED_DELIVERY, true ) ) {
			$update['delivery_mode'] = sanitize_key( (string) $data['delivery_mode'] );
		}
		foreach ( array( 'module_order', 'session_order', 'duration_minutes', 'attachment_id' ) as $ik ) {
			if ( isset( $data[ $ik ] ) ) {
				$update[ $ik ] = max( 0, absint( $data[ $ik ] ) );
			}
		}
		if ( isset( $data['is_preview'] ) ) {
			$update['is_preview'] = ! empty( $data['is_preview'] ) ? 1 : 0;
		}
		if ( isset( $data['video_url'] ) ) {
			$update['video_url'] = esc_url_raw( (string) $data['video_url'] );
		}
		if ( isset( $data['session_date'] ) ) {
			$update['session_date'] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $data['session_date'] ) ? (string) $data['session_date'] : null;
		}
		if ( isset( $data['status'] ) && in_array( sanitize_key( (string) $data['status'] ), array( 'active', 'archived' ), true ) ) {
			$update['status'] = sanitize_key( (string) $data['status'] );
		}

		$res = $this->sessions->update( $update, array( 'id' => $session_id ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$row = $this->sessions->find_by_id( $session_id );
		return $row ? $this->format_session( $row ) : array( 'id' => $session_id );
	}

	/**
	 * Delete a course session cleanly.
	 *
	 * @param int $session_id Session ID.
	 * @return true|WP_Error
	 */
	public function delete_session( $session_id ) {
		$actor_id   = get_current_user_id();
		$session_id = absint( $session_id );
		$existing   = $this->sessions->find_by_id( $session_id );
		if ( ! $existing ) {
			return new WP_Error( 'session_not_found', __( 'جلسه دوره یافت نشد.', 'notan-academy' ) );
		}
		if ( ! $this->permissions->can_manage_course( $actor_id, (int) $existing->course_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز حذف این جلسه را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$res = $this->sessions->delete_where( array( 'id' => $session_id ) );
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * List ordered sessions for a course.
	 *
	 * @param int $course_id Course ID.
	 * @return array<int, array<string, mixed>>
	 */
	public function list_sessions( $course_id ) {
		$rows = $this->sessions->list_for_course( absint( $course_id ), true );
		$out  = array();
		foreach ( $rows as $row ) {
			$out[] = $this->format_session( $row );
		}
		return $out;
	}

	/**
	 * Transaction-safe athlete enrollment into a native course.
	 *
	 * @param int    $course_id         Course ID.
	 * @param int    $athlete_user_id   Athlete WP user ID.
	 * @param int    $wc_order_id       Optional WooCommerce Order ID.
	 * @param string $source            Enrollment source ('manual', 'self_enroll', 'woocommerce', 'subscription').
	 * @param bool   $allow_system_sync True only for trusted internal WooCommerce order sync hooks.
	 * @return array<string, mixed>|WP_Error
	 */
	public function enroll_athlete( $course_id, $athlete_user_id, $wc_order_id = 0, $source = 'manual', $allow_system_sync = false ) {
		global $wpdb;

		$actor_id        = get_current_user_id();
		$course_id       = absint( $course_id );
		$athlete_user_id = absint( $athlete_user_id );

		if ( $course_id <= 0 || $athlete_user_id <= 0 ) {
			return new WP_Error( 'invalid_enrollment_params', __( 'شناسه دوره یا ورزشکار نامعتبر است.', 'notan-academy' ) );
		}

		$is_self  = ( $actor_id > 0 && $actor_id === $athlete_user_id );
		$is_staff = $this->permissions->has_cap( $actor_id, 'notan_manage_enrollments' )
			|| $this->permissions->can_manage_academy( $actor_id );

		if ( ! $allow_system_sync && ! $is_self && ! $is_staff ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز ثبت‌نام این ورزشکار در دوره را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$source_clean = in_array( sanitize_key( (string) $source ), array( 'manual', 'self_enroll', 'woocommerce', 'subscription' ), true )
			? sanitize_key( (string) $source )
			: 'manual';

		$result = $this->transactions->transactional(
			function () use ( $wpdb, $course_id, $athlete_user_id, $wc_order_id, $source_clean ) {
				$courses_t = $this->courses->table();
				$enr_t     = $this->enrollments->table();

				$course_row = $wpdb->get_row(
					$wpdb->prepare( "SELECT * FROM {$courses_t} WHERE id = %d LIMIT 1 FOR UPDATE", $course_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				);
				if ( ! $course_row ) {
					$course_row = $this->courses->find_by_id( $course_id );
				}
				if ( ! $course_row ) {
					return new WP_Error( 'course_not_found', __( 'دوره آموزشی مورد نظر یافت نشد.', 'notan-academy' ) );
				}
				if ( 'archived' === (string) $course_row->status ) {
					return new WP_Error( 'course_archived', __( 'این دوره بایگانی شده و امکان ثبت‌نام در آن وجود ندارد.', 'notan-academy' ) );
				}
				if ( 'draft' === (string) $course_row->status ) {
					return new WP_Error( 'course_not_published', __( 'این دوره هنوز منتشر نشده است.', 'notan-academy' ) );
				}

				$existing = $this->enrollments->find_by_course_and_user( $course_id, $athlete_user_id );
				if ( $existing && in_array( (string) $existing->status, array( 'active', 'pending', 'completed' ), true ) ) {
					return new WP_Error( 'already_enrolled', __( 'شما پیش‌تر در این دوره ثبت‌نام کرده‌اید.', 'notan-academy' ) );
				}

				$capacity = (int) $course_row->capacity;
				$occupied = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$enr_t} WHERE course_id = %d AND status IN ('active', 'pending')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$course_id
					)
				);

				if ( $capacity > 0 && $occupied >= $capacity ) {
					return new WP_Error( 'course_full', __( 'ظرفیت ثبت‌نام این دوره تکمیل شده است.', 'notan-academy' ) );
				}

				$now = current_time( 'mysql' );
				if ( $existing ) {
					$this->enrollments->update(
						array(
							'wc_order_id'             => absint( $wc_order_id ),
							'source'                  => $source_clean,
							'status'                  => 'active',
							'progress_percent'        => 0,
							'completed_sessions_json' => '[]',
							'last_session_id'         => 0,
							'enrolled_at'             => $now,
							'completed_at'            => null,
							'updated_at'              => $now,
						),
						array( 'id' => (int) $existing->id )
					);
					$enr_id = (int) $existing->id;
				} else {
					$enr_id = $this->enrollments->insert(
						array(
							'course_id'               => $course_id,
							'user_id'                 => $athlete_user_id,
							'wc_order_id'             => absint( $wc_order_id ),
							'source'                  => $source_clean,
							'status'                  => 'active',
							'progress_percent'        => 0,
							'completed_sessions_json' => '[]',
							'last_session_id'         => 0,
							'enrolled_at'             => $now,
							'updated_at'              => $now,
						)
					);
					if ( is_wp_error( $enr_id ) ) {
						return $enr_id;
					}
				}

				return array(
					'enrollment_id'    => (int) $enr_id,
					'course_id'        => $course_id,
					'user_id'          => $athlete_user_id,
					'status'           => 'active',
					'progress_percent' => 0,
					'source'           => $source_clean,
				);
			}
		);

		if ( ! is_wp_error( $result ) ) {
			$this->audit->log( 'course_enrolled', 'course_enrollment', (int) $result['enrollment_id'], $result, $actor_id, 'info' );
			do_action( 'notan_academy_course_enrolled', $result );
		}

		return $result;
	}

	/**
	 * Cancel a course enrollment safely without deleting audit history.
	 *
	 * @param int $course_id       Course ID.
	 * @param int $athlete_user_id Athlete WP user ID (defaults to current user).
	 * @return array<string, mixed>|WP_Error
	 */
	public function cancel_enrollment( $course_id, $athlete_user_id = 0 ) {
		$actor_id        = get_current_user_id();
		$course_id       = absint( $course_id );
		$athlete_user_id = $athlete_user_id > 0 ? absint( $athlete_user_id ) : $actor_id;

		$enr = $this->enrollments->find_by_course_and_user( $course_id, $athlete_user_id );
		if ( ! $enr ) {
			return new WP_Error( 'enrollment_not_found', __( 'ثبت‌نام دوره یافت نشد.', 'notan-academy' ) );
		}

		$is_owner = ( $actor_id > 0 && (int) $enr->user_id === $actor_id );
		$is_staff = $this->permissions->has_cap( $actor_id, 'notan_manage_enrollments' )
			|| $this->permissions->can_manage_academy( $actor_id );
		if ( ! $is_owner && ! $is_staff ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز لغو این ثبت‌نام دوره را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$res = $this->enrollments->update(
			array(
				'status'     => 'cancelled',
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => (int) $enr->id )
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$this->audit->log(
			'course_enrollment_cancelled',
			'course_enrollment',
			(int) $enr->id,
			array( 'course_id' => $course_id, 'user_id' => $athlete_user_id ),
			$actor_id,
			'notice'
		);

		return array(
			'cancelled'     => true,
			'enrollment_id' => (int) $enr->id,
			'course_id'     => $course_id,
			'user_id'       => $athlete_user_id,
		);
	}

	/**
	 * Toggle completion for a native course session and recalculate real progress percentage.
	 *
	 * @param int  $course_id       Course ID.
	 * @param int  $session_id      Session ID.
	 * @param int  $athlete_user_id Athlete WP user ID (0 = current user).
	 * @param bool $completed       Whether session is completed.
	 * @return array<string, mixed>|WP_Error
	 */
	public function mark_session_completed( $course_id, $session_id, $athlete_user_id = 0, $completed = true ) {
		$actor_id        = get_current_user_id();
		$course_id       = absint( $course_id );
		$session_id      = absint( $session_id );
		$athlete_user_id = $athlete_user_id > 0 ? absint( $athlete_user_id ) : $actor_id;

		if ( $course_id <= 0 || $session_id <= 0 || $athlete_user_id <= 0 ) {
			return new WP_Error( 'invalid_progress_params', __( 'پارامترهای پیشرفت دوره نامعتبر است.', 'notan-academy' ) );
		}

		$is_owner   = ( $actor_id > 0 && $actor_id === $athlete_user_id );
		$is_manager = $this->permissions->can_manage_course( $actor_id, $course_id );
		if ( ! $is_owner && ! $is_manager ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز ثبت پیشرفت این دوره را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$enr = $this->enrollments->find_by_course_and_user( $course_id, $athlete_user_id );
		if ( ! $enr || ! in_array( (string) $enr->status, array( 'active', 'completed' ), true ) ) {
			return new WP_Error( 'course_not_enrolled', __( 'ثبت‌نام فعال در این دوره یافت نشد.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$session_row = $this->sessions->find_by_id( $session_id );
		if ( ! $session_row || (int) $session_row->course_id !== $course_id ) {
			return new WP_Error( 'session_not_in_course', __( 'جلسه انتخاب‌شده متعلق به این دوره نیست.', 'notan-academy' ) );
		}

		$active_sessions = $this->sessions->list_for_course( $course_id, true );
		$valid_ids       = array();
		foreach ( $active_sessions as $s ) {
			$valid_ids[] = (int) $s->id;
		}
		if ( empty( $valid_ids ) ) {
			$valid_ids[] = $session_id;
		}

		$current_completed = json_decode( (string) ( $enr->completed_sessions_json ?? '[]' ), true );
		$current_completed = is_array( $current_completed ) ? array_values( array_unique( array_map( 'absint', $current_completed ) ) ) : array();

		if ( $completed ) {
			if ( ! in_array( $session_id, $current_completed, true ) ) {
				$current_completed[] = $session_id;
			}
		} else {
			$current_completed = array_values(
				array_filter(
					$current_completed,
					static function ( $id ) use ( $session_id ) {
						return (int) $id !== $session_id;
					}
				)
			);
		}

		// Only count IDs that exist among active course sessions.
		$valid_completed  = array_values( array_intersect( $current_completed, $valid_ids ) );
		$total_sessions   = max( 1, count( $valid_ids ) );
		$progress_percent = (int) min( 100, round( ( count( $valid_completed ) / $total_sessions ) * 100 ) );
		$now              = current_time( 'mysql' );
		$new_status       = ( $progress_percent >= 100 ) ? 'completed' : 'active';

		$res = $this->enrollments->update(
			array(
				'completed_sessions_json' => (string) wp_json_encode( $valid_completed ),
				'progress_percent'        => $progress_percent,
				'last_session_id'         => $session_id,
				'status'                  => $new_status,
				'completed_at'            => ( 'completed' === $new_status ) ? ( ! empty( $enr->completed_at ) ? (string) $enr->completed_at : $now ) : null,
				'updated_at'              => $now,
			),
			array( 'id' => (int) $enr->id )
		);

		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return array(
			'course_id'          => $course_id,
			'session_id'         => $session_id,
			'completed'          => (bool) $completed,
			'completed_sessions' => $valid_completed,
			'total_sessions'     => count( $valid_ids ),
			'progress_percent'   => $progress_percent,
			'enrollment_status'  => $new_status,
		);
	}

	/**
	 * Retrieve all enrolled native courses for an athlete with live progress & sessions.
	 *
	 * @param int $user_id Athlete WP user ID (0 = current user).
	 * @return array<int, array<string, mixed>>
	 */
	public function get_my_courses( $user_id = 0 ) {
		$user_id = $user_id > 0 ? absint( $user_id ) : get_current_user_id();
		if ( $user_id <= 0 ) {
			return array();
		}

		$actor_id = get_current_user_id();
		if ( $actor_id !== $user_id && ! $this->permissions->can_view_athlete( $actor_id, $user_id ) ) {
			return array();
		}

		$enrollments = $this->enrollments->list_for_user( $user_id );
		$out         = array();
		foreach ( $enrollments as $enr ) {
			if ( 'cancelled' === (string) $enr->status ) {
				continue;
			}
			$sessions      = $this->list_sessions( (int) $enr->course_id );
			$completed_ids = json_decode( (string) ( $enr->completed_sessions_json ?? '[]' ), true );
			$completed_ids = is_array( $completed_ids ) ? array_map( 'absint', $completed_ids ) : array();
			$thumb_id      = (int) ( $enr->thumbnail_id ?? 0 );

			$out[] = array(
				'enrollment_id'      => (int) $enr->id,
				'course_id'          => (int) $enr->course_id,
				'title'              => (string) ( $enr->course_title ?? '' ),
				'slug'               => (string) ( $enr->course_slug ?? '' ),
				'category'           => (string) ( $enr->category ?? 'general' ),
				'course_type'        => (string) ( $enr->course_type ?? 'online' ),
				'difficulty'         => (string) ( $enr->difficulty ?? 'intermediate' ),
				'schedule_text'      => (string) ( $enr->schedule_text ?? '' ),
				'duration_label'     => (string) ( $enr->duration_label ?? '' ),
				'coach_user_id'      => (int) ( $enr->coach_user_id ?? 0 ),
				'coach_name'         => (string) ( $enr->coach_name ?? '' ),
				'sport_name'         => (string) ( $enr->sport_name ?? '' ),
				'thumbnail_id'       => $thumb_id,
				'thumbnail_url'      => $this->resolve_thumbnail_url( $thumb_id, 'medium_large' ),
				'status'             => (string) $enr->status,
				'progress_percent'   => (int) $enr->progress_percent,
				'completed_sessions' => $completed_ids,
				'last_session_id'    => (int) ( $enr->last_session_id ?? 0 ),
				'enrolled_at'        => (string) ( $enr->enrolled_at ?? '' ),
				'sessions'           => $sessions,
			);
		}

		return $out;
	}

	/**
	 * Retrieve enrolled athlete roster for a native course (coach owner or academy manager).
	 *
	 * @param int $course_id Course ID.
	 * @return array<int, object>|WP_Error
	 */
	public function get_course_roster( $course_id ) {
		$actor_id  = get_current_user_id();
		$course_id = absint( $course_id );
		if ( ! $this->permissions->can_manage_course( $actor_id, $course_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز مشاهده فهرست هنرجویان این دوره را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}
		return $this->enrollments->list_for_course( $course_id );
	}

	/**
	 * Insert a validated session row into `wp_notan_course_sessions`.
	 *
	 * @param int                  $course_id Course ID.
	 * @param array<string, mixed> $data      Session payload.
	 * @return int|WP_Error
	 */
	private function create_session_row( $course_id, array $data ) {
		$title = InputValidator::sanitize_text( isset( $data['title'] ) ? $data['title'] : '', 255 );
		if ( '' === $title ) {
			return new WP_Error( 'session_title_required', __( 'عنوان جلسه دوره الزامی است.', 'notan-academy' ) );
		}

		$delivery = isset( $data['delivery_mode'] ) ? sanitize_key( (string) $data['delivery_mode'] ) : 'online';
		if ( ! in_array( $delivery, self::ALLOWED_DELIVERY, true ) ) {
			$delivery = 'online';
		}

		$now = current_time( 'mysql' );
		return $this->sessions->insert(
			array(
				'course_id'        => absint( $course_id ),
				'module_title'     => InputValidator::sanitize_text( isset( $data['module_title'] ) ? $data['module_title'] : __( 'سرفصل اصلی', 'notan-academy' ), 255 ),
				'module_order'     => max( 1, absint( isset( $data['module_order'] ) ? $data['module_order'] : 1 ) ),
				'session_order'    => max( 1, absint( isset( $data['session_order'] ) ? $data['session_order'] : 1 ) ),
				'title'            => $title,
				'description'      => InputValidator::sanitize_textarea( isset( $data['description'] ) ? $data['description'] : '', 4000 ),
				'content_html'     => wp_kses_post( isset( $data['content_html'] ) ? (string) $data['content_html'] : '' ),
				'delivery_mode'    => $delivery,
				'duration_minutes' => max( 1, absint( isset( $data['duration_minutes'] ) ? $data['duration_minutes'] : 45 ) ),
				'session_date'     => ( ! empty( $data['session_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $data['session_date'] ) ) ? (string) $data['session_date'] : null,
				'start_time'       => InputValidator::sanitize_text( isset( $data['start_time'] ) ? $data['start_time'] : '', 20 ),
				'end_time'         => InputValidator::sanitize_text( isset( $data['end_time'] ) ? $data['end_time'] : '', 20 ),
				'video_url'        => ! empty( $data['video_url'] ) ? esc_url_raw( (string) $data['video_url'] ) : '',
				'attachment_id'    => max( 0, absint( isset( $data['attachment_id'] ) ? $data['attachment_id'] : 0 ) ),
				'is_preview'       => ! empty( $data['is_preview'] ) ? 1 : 0,
				'status'           => 'active',
				'created_at'       => $now,
				'updated_at'       => $now,
			)
		);
	}

	/**
	 * Hydrate course DB row into clean frontend/API structure.
	 *
	 * @param object $row              DB row.
	 * @param bool   $include_sessions Include modules & sessions list.
	 * @return array<string, mixed>
	 */
	public function format_course( $row, $include_sessions = false ) {
		$cid       = (int) $row->id;
		$capacity  = (int) ( $row->capacity ?? 0 );
		$enrolled  = isset( $row->enrolled_count ) ? (int) $row->enrolled_count : $this->enrollments->count_occupied_seats( $cid );
		$remaining = $capacity > 0 ? max( 0, $capacity - $enrolled ) : null;
		$ses_count = isset( $row->sessions_count ) ? (int) $row->sessions_count : $this->sessions->count_for_course( $cid );

		$coach_name = isset( $row->coach_name ) ? (string) $row->coach_name : '';
		if ( '' === $coach_name && (int) ( $row->coach_user_id ?? 0 ) > 0 ) {
			$cu         = get_userdata( (int) $row->coach_user_id );
			$coach_name = $cu ? (string) $cu->display_name : '';
		}

		$thumb_id  = (int) ( $row->thumbnail_id ?? 0 );
		$thumb_url = $this->resolve_thumbnail_url( $thumb_id, 'medium_large' );

		$categories = self::get_category_labels();
		$diffs      = self::get_difficulty_labels();
		$types      = self::get_course_type_labels();
		$cat_key    = (string) ( $row->category ?? 'general' );
		$diff_key   = (string) ( $row->difficulty ?? 'intermediate' );
		$type_key   = (string) ( $row->course_type ?? 'online' );

		$out = array(
			'id'                => $cid,
			'title'             => (string) $row->title,
			'slug'              => (string) $row->slug,
			'category'          => $cat_key,
			'category_label'    => isset( $categories[ $cat_key ] ) ? $categories[ $cat_key ] : $cat_key,
			'sport_id'          => (int) ( $row->sport_id ?? 0 ),
			'sport_name'        => isset( $row->sport_name ) ? (string) $row->sport_name : '',
			'discipline_code'   => (string) ( $row->discipline_code ?? 'general' ),
			'coach_user_id'     => (int) ( $row->coach_user_id ?? 0 ),
			'coach_name'        => $coach_name,
			'course_type'       => $type_key,
			'course_type_label' => isset( $types[ $type_key ] ) ? $types[ $type_key ] : $type_key,
			'difficulty'        => $diff_key,
			'difficulty_label'  => isset( $diffs[ $diff_key ] ) ? $diffs[ $diff_key ] : $diff_key,
			'short_description' => (string) ( $row->short_description ?? '' ),
			'description'       => (string) ( $row->description ?? '' ),
			'prerequisites'     => (string) ( $row->prerequisites ?? '' ),
			'objectives'        => json_decode( (string) ( $row->objectives_json ?? '[]' ), true ) ?: array(),
			'audience'          => json_decode( (string) ( $row->audience_json ?? '[]' ), true ) ?: array(),
			'schedule_text'     => (string) ( $row->schedule_text ?? '' ),
			'location_text'     => (string) ( $row->location_text ?? '' ),
			'duration_label'    => (string) ( $row->duration_label ?? '' ),
			'start_date'        => (string) ( $row->start_date ?? '' ),
			'end_date'          => (string) ( $row->end_date ?? '' ),
			'capacity'          => $capacity,
			'enrolled_count'    => $enrolled,
			'remaining_seats'   => $remaining,
			'is_full'           => ( $capacity > 0 && $enrolled >= $capacity ),
			'sessions_count'    => $ses_count,
			'price_toman'       => (int) ( $row->price_toman ?? 0 ),
			'wc_product_id'     => (int) ( $row->wc_product_id ?? 0 ),
			'thumbnail_id'      => (int) ( $row->thumbnail_id ?? 0 ),
			'thumbnail_url'     => $thumb_url,
			'visibility'        => (string) ( $row->visibility ?? 'public' ),
			'status'            => (string) ( $row->status ?? 'draft' ),
			'url'               => function_exists( 'notan_academy_get_course_url' ) ? notan_academy_get_course_url( (string) $row->slug ) : '',
		);

		if ( $include_sessions ) {
			$sessions_list = $this->list_sessions( $cid );
			$modules       = array();
			foreach ( $sessions_list as $s ) {
				$m_key = $s['module_order'] . '::' . $s['module_title'];
				if ( ! isset( $modules[ $m_key ] ) ) {
					$modules[ $m_key ] = array(
						'module_order' => $s['module_order'],
						'module_title' => $s['module_title'],
						'sessions'     => array(),
					);
				}
				$modules[ $m_key ]['sessions'][] = $s;
			}
			$out['sessions']         = $sessions_list;
			$out['sessions_count']   = count( $sessions_list );
			$out['syllabus_modules'] = array_values( $modules );
		}

		return $out;
	}

	private function format_session( $row ) {
		return array(
			'id'               => (int) $row->id,
			'course_id'        => (int) $row->course_id,
			'module_title'     => (string) ( $row->module_title ?? '' ),
			'module_order'     => (int) ( $row->module_order ?? 1 ),
			'session_order'    => (int) ( $row->session_order ?? 1 ),
			'title'            => (string) $row->title,
			'description'      => (string) ( $row->description ?? '' ),
			'content_html'     => (string) ( $row->content_html ?? '' ),
			'delivery_mode'    => (string) ( $row->delivery_mode ?? 'online' ),
			'duration_minutes' => (int) ( $row->duration_minutes ?? 45 ),
			'session_date'     => (string) ( $row->session_date ?? '' ),
			'start_time'       => (string) ( $row->start_time ?? '' ),
			'end_time'         => (string) ( $row->end_time ?? '' ),
			'video_url'        => (string) ( $row->video_url ?? '' ),
			'attachment_id'    => (int) ( $row->attachment_id ?? 0 ),
			'is_preview'       => ! empty( $row->is_preview ),
			'status'           => (string) ( $row->status ?? 'active' ),
		);
	}

	private function sanitize_string_list( $raw ) {
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/\r\n|\r|\n/', $raw );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( $raw as $item ) {
			$clean = InputValidator::sanitize_text( (string) $item, 300 );
			if ( '' !== $clean ) {
				$out[] = $clean;
			}
		}
		return $out;
	}

	/**
	 * Resolve and validate the course featured image attachment ID from uploaded file, Media Library ID, or explicit removal.
	 *
	 * @param array<string, mixed>      $data        Submitted course payload.
	 * @param array<string, mixed>|null $file        Optional uploaded image (`$_FILES['thumbnail_file']`).
	 * @param int                       $fallback_id Existing attachment ID to preserve when no media change was requested.
	 * @return int|WP_Error
	 */
	private function resolve_thumbnail_id( array $data, $file = null, $fallback_id = 0 ) {
		if ( ! empty( $data['remove_thumbnail'] ) && ! UploadGuard::has_upload_payload( $file ) ) {
			return 0;
		}

		if ( UploadGuard::has_upload_payload( $file ) ) {
			$uploaded = UploadGuard::upload_media( $file, UploadGuard::DEFAULT_MAX_BYTES, self::COURSE_IMAGE_MIMES );
			if ( is_wp_error( $uploaded ) ) {
				return $uploaded;
			}
			return (int) $uploaded['attachment_id'];
		}

		if ( isset( $data['thumbnail_id'] ) ) {
			$thumb_id = max( 0, absint( $data['thumbnail_id'] ) );
			if ( $thumb_id > 0 && function_exists( 'get_post' ) && function_exists( 'wp_attachment_is_image' ) ) {
				$post = get_post( $thumb_id );
				if ( $post ) {
					if ( 'attachment' !== (string) $post->post_type || ! wp_attachment_is_image( $thumb_id ) ) {
						return new WP_Error(
							'invalid_course_thumbnail',
							__( 'فایل انتخاب‌شده یک تصویر معتبر در کتابخانه رسانه نیست.', 'notan-academy' )
						);
					}
				}
			}
			return $thumb_id;
		}

		return max( 0, absint( $fallback_id ) );
	}

	/**
	 * Resolve the public image URL for a WordPress attachment ID with safe fallback.
	 *
	 * @param int    $attachment_id WordPress media attachment ID.
	 * @param string $size          Registered image size.
	 * @return string
	 */
	private function resolve_thumbnail_url( $attachment_id, $size = 'medium_large' ) {
		$attachment_id = absint( $attachment_id );
		if ( $attachment_id <= 0 ) {
			return '';
		}
		$url = '';
		if ( function_exists( 'wp_get_attachment_image_url' ) ) {
			$url = (string) wp_get_attachment_image_url( $attachment_id, $size );
		}
		if ( '' === $url && function_exists( 'wp_get_attachment_url' ) ) {
			$url = (string) wp_get_attachment_url( $attachment_id );
		}
		return $url;
	}
}
