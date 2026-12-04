<?php
/**
 * Notan Academy — Coach Service (Phase 2)
 *
 * Full coach profile CRUD, integration with Notan_Academy_Coach_Linker,
 * weekly availability slots, workload stats, and sanitized public projections.
 *
 * @package NotanAcademy\Services
 * @since   2.0.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Repositories\CoachRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\InputValidator;
use NotanAcademy\Security\PermissionService;
use Notan_Academy_Coach_Linker;
use Notan_Academy_Schema;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CoachService {

	private $repo;
	private $permissions;
	private $audit;

	public function __construct( CoachRepository $repo, PermissionService $permissions, AuditLogger $audit ) {
		$this->repo        = $repo;
		$this->permissions = $permissions;
		$this->audit       = $audit;
	}

	/**
	 * Public coach directory projection (exposes strictly public fields; omits private mobile/email).
	 *
	 * @param array<string, mixed> $args Filters: discipline_code, search, page, per_page.
	 * @return array<string, mixed>
	 */
	public function get_public_directory( array $args = array() ) {
		$args['only_active'] = true;
		$args['only_public'] = true;

		$res   = $this->repo->search_coaches( $args );
		$items = array();
		foreach ( $res['items'] as $row ) {
			$hydrated = $this->format_coach( $row, false );
			if ( ! empty( $hydrated['is_public'] ) ) {
				$items[] = $hydrated;
			}
		}
		$res['items'] = $items;
		return $res;
	}

	/**
	 * Retrieve single public or full coach profile by ID or linked user_id.
	 *
	 * @param int  $coach_id       Coach table ID.
	 * @param bool $include_private Only true for authorized admin/self.
	 * @return array<string, mixed>|null
	 */
	public function get_coach( $coach_id, $include_private = false ) {
		$row = $this->repo->find_by_id( absint( $coach_id ) );
		if ( ! $row ) {
			return null;
		}
		if ( $include_private ) {
			$actor_id        = get_current_user_id();
			$include_private = $this->permissions->can_manage_coach( $actor_id, (int) ( $row->user_id ?? 0 ) );
		}
		return $this->format_coach( $row, $include_private );
	}

	/**
	 * Create a new coach record and optionally link to an existing WP user.
	 *
	 * @param array<string, mixed> $data Coach fields.
	 * @return array<string, mixed>|WP_Error
	 */
	public function create_coach( array $data ) {
		$allowed = $this->permissions->authorize_or_wp_error(
			$this->permissions->can_manage_coach( get_current_user_id(), 0 ),
			__( 'شما مجوز ایجاد پرونده مربی جدید را ندارید.', 'notan-academy' )
		);
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$full_name = InputValidator::sanitize_text( isset( $data['full_name'] ) ? $data['full_name'] : '', 191 );
		if ( '' === $full_name ) {
			return new WP_Error( 'coach_name_required', __( 'نام کامل مربی الزامی است.', 'notan-academy' ) );
		}

		$mobile = '';
		if ( ! empty( $data['mobile'] ) ) {
			$m = InputValidator::validate_iran_phone( (string) $data['mobile'] );
			if ( is_wp_error( $m ) ) {
				return $m;
			}
			$mobile = $m;
		}

		$now    = current_time( 'mysql' );
		$record = array(
			'user_id'           => 0,
			'wp_post_id'        => absint( isset( $data['wp_post_id'] ) ? $data['wp_post_id'] : 0 ),
			'full_name'         => $full_name,
			'specialty'         => InputValidator::sanitize_text( isset( $data['specialty'] ) ? $data['specialty'] : '', 191 ),
			'discipline_code'   => sanitize_key( isset( $data['discipline_code'] ) ? (string) $data['discipline_code'] : 'general' ),
			'experience_label'  => InputValidator::sanitize_text( isset( $data['experience_label'] ) ? $data['experience_label'] : '', 120 ),
			'experience_years'  => max( 0, absint( isset( $data['experience_years'] ) ? $data['experience_years'] : 0 ) ),
			'credential'        => InputValidator::sanitize_text( isset( $data['credential'] ) ? $data['credential'] : '', 191 ),
			'mobile'            => $mobile,
			'bio'               => InputValidator::sanitize_textarea( isset( $data['bio'] ) ? $data['bio'] : '', 3000 ),
			'email'             => ! empty( $data['email'] ) ? sanitize_email( (string) $data['email'] ) : '',
			'avatar_id'         => absint( isset( $data['avatar_id'] ) ? $data['avatar_id'] : 0 ),
			'certifications'    => InputValidator::sanitize_textarea( isset( $data['certifications'] ) ? $data['certifications'] : '', 2000 ),
			'qualifications'    => InputValidator::sanitize_textarea( isset( $data['qualifications'] ) ? $data['qualifications'] : '', 2000 ),
			'is_public'         => isset( $data['is_public'] ) ? ( ! empty( $data['is_public'] ) ? 1 : 0 ) : 1,
			'status'            => 'active',
			'is_active'         => isset( $data['is_active'] ) ? ( ! empty( $data['is_active'] ) ? 1 : 0 ) : 1,
			'created_at'        => $now,
			'updated_at'        => $now,
		);

		$coach_id = $this->repo->insert( $record );
		if ( is_wp_error( $coach_id ) ) {
			return $coach_id;
		}

		$this->sync_fallback_meta( (int) $coach_id, $record );

		$account_mode = sanitize_key( (string) ( $data['account_mode'] ?? ( ! empty( $data['user_id'] ) ? 'existing' : 'none' ) ) );
		if ( ! in_array( $account_mode, array( 'none', 'existing', 'new' ), true ) ) {
			$this->cleanup_created_coach( (int) $coach_id );
			return new WP_Error( 'invalid_coach_account_mode', __( 'روش ساخت حساب مربی معتبر نیست.', 'notan-academy' ) );
		}

		if ( 'existing' === $account_mode ) {
			$existing_user_id = absint( $data['existing_user_id'] ?? $data['user_id'] ?? 0 );
			if ( $existing_user_id <= 0 ) {
				$this->cleanup_created_coach( (int) $coach_id );
				return new WP_Error( 'coach_user_required', __( 'برای اتصال حساب موجود، انتخاب یک کاربر الزامی است.', 'notan-academy' ) );
			}
			$link = Notan_Academy_Coach_Linker::link_existing_user( (int) $coach_id, $existing_user_id );
			if ( is_wp_error( $link ) ) {
				$this->cleanup_created_coach( (int) $coach_id );
				return $link;
			}
		} elseif ( 'new' === $account_mode ) {
			$confirmed = ! empty( $data['confirm_create_user'] );
			$new_user_id = Notan_Academy_Coach_Linker::create_and_link_user(
				(int) $coach_id,
				array(
					'user_login'   => $data['new_user_login'] ?? '',
					'user_email'   => $data['new_user_email'] ?? '',
					'display_name' => $data['new_user_display_name'] ?? $full_name,
					'notify'       => ! empty( $data['notify_new_user'] ),
				),
				$confirmed
			);
			if ( is_wp_error( $new_user_id ) ) {
				$this->cleanup_created_coach( (int) $coach_id );
				return $new_user_id;
			}
		}

		$this->audit->log( 'coach_created', 'coach', (int) $coach_id, array( 'full_name' => $full_name, 'account_mode' => $account_mode ), null, 'notice' );
		return $this->get_coach( (int) $coach_id, true );
	}

	/**
	 * Update coach profile (admin/academy manager or the coach editing own profile).
	 *
	 * @param int                  $coach_id Coach table ID.
	 * @param array<string, mixed> $data     Fields to update.
	 * @return array<string, mixed>|WP_Error
	 */
	public function update_coach( $coach_id, array $data ) {
		$coach_id = absint( $coach_id );
		$existing = $this->repo->find_by_id( $coach_id );
		if ( ! $existing ) {
			return new WP_Error( 'coach_not_found', __( 'پرونده مربی یافت نشد.', 'notan-academy' ) );
		}

		$actor_id = get_current_user_id();
		if ( ! $this->permissions->can_manage_coach( $actor_id, (int) $existing->user_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز ویرایش اطلاعات این مربی را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$update = array( 'updated_at' => current_time( 'mysql' ) );

		if ( isset( $data['full_name'] ) ) {
			$fn = InputValidator::sanitize_text( $data['full_name'], 191 );
			if ( '' !== $fn ) {
				$update['full_name'] = $fn;
			}
		}
		if ( isset( $data['specialty'] ) ) {
			$update['specialty'] = InputValidator::sanitize_text( $data['specialty'], 191 );
		}
		if ( isset( $data['discipline_code'] ) ) {
			$update['discipline_code'] = sanitize_key( (string) $data['discipline_code'] );
		}
		if ( isset( $data['experience_label'] ) ) {
			$update['experience_label'] = InputValidator::sanitize_text( $data['experience_label'], 120 );
		}
		if ( isset( $data['experience_years'] ) ) {
			$update['experience_years'] = max( 0, absint( $data['experience_years'] ) );
		}
		if ( isset( $data['credential'] ) ) {
			$update['credential'] = InputValidator::sanitize_text( $data['credential'], 191 );
		}
		if ( isset( $data['bio'] ) ) {
			$update['bio'] = InputValidator::sanitize_textarea( $data['bio'], 3000 );
		}
		if ( isset( $data['certifications'] ) ) {
			$update['certifications'] = InputValidator::sanitize_textarea( $data['certifications'], 2000 );
		}
		if ( isset( $data['qualifications'] ) ) {
			$update['qualifications'] = InputValidator::sanitize_textarea( $data['qualifications'], 2000 );
		}
		if ( isset( $data['mobile'] ) ) {
			$raw_m = trim( (string) $data['mobile'] );
			if ( '' === $raw_m ) {
				$update['mobile'] = '';
			} else {
				$m = InputValidator::validate_iran_phone( $raw_m );
				if ( is_wp_error( $m ) ) {
					return $m;
				}
				$update['mobile'] = $m;
			}
		}
		if ( isset( $data['email'] ) ) {
			$update['email'] = sanitize_email( (string) $data['email'] );
		}
		if ( isset( $data['avatar_id'] ) ) {
			$update['avatar_id'] = absint( $data['avatar_id'] );
		}
		if ( isset( $data['availability'] ) && is_array( $data['availability'] ) ) {
			$update['availability_json'] = (string) wp_json_encode( $data['availability'], JSON_UNESCAPED_UNICODE );
		}
		if ( isset( $data['social_links'] ) && is_array( $data['social_links'] ) ) {
			$update['social_links_json'] = (string) wp_json_encode( $data['social_links'], JSON_UNESCAPED_UNICODE );
		}
		if ( isset( $data['sports_ids'] ) && is_array( $data['sports_ids'] ) ) {
			$update['sports_ids_json'] = (string) wp_json_encode( array_map( 'absint', $data['sports_ids'] ) );
		}
		if ( $this->permissions->can_manage_academy( $actor_id ) ) {
			if ( isset( $data['is_active'] ) ) {
				$update['is_active'] = ! empty( $data['is_active'] ) ? 1 : 0;
				$update['status']    = $update['is_active'] ? 'active' : 'inactive';
			}
			if ( isset( $data['is_public'] ) ) {
				$update['is_public'] = ! empty( $data['is_public'] ) ? 1 : 0;
			}
		}

		$res = $this->repo->update( $update, array( 'id' => $coach_id ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$this->sync_fallback_meta( $coach_id, $update );

		$this->audit->log( 'coach_updated', 'coach', $coach_id, array( 'fields' => array_keys( $update ) ), $actor_id, 'info' );
		return $this->get_coach( $coach_id, true );
	}

	/**
	 * Compute live workload metrics for a coach (active classes, active athletes, recent attendance).
	 *
	 * @param int $coach_user_id Coach WP user ID.
	 * @return array{classes_count: int, active_athletes_count: int, active_assignments_count: int}
	 */
	public function get_coach_workload( $coach_user_id ) {
		global $wpdb;
		$coach_user_id = absint( $coach_user_id );
		if ( $coach_user_id <= 0 ) {
			return array( 'classes_count' => 0, 'active_athletes_count' => 0, 'active_assignments_count' => 0 );
		}

		$classes_t  = Notan_Academy_Schema::table( 'classes' );
		$courses_t  = Notan_Academy_Schema::table( 'courses' );
		$assign_t   = Notan_Academy_Schema::table( 'athlete_assignments' );
		$athletes_t = Notan_Academy_Schema::table( 'athletes' );

		$classes_cnt = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $classes_t ) ) === $classes_t )
			? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$classes_t} WHERE coach_user_id = %d AND status = 'publish'", $coach_user_id ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			: 0;
		$courses_cnt = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $courses_t ) ) === $courses_t )
			? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$courses_t} WHERE coach_user_id = %d AND status = 'published'", $coach_user_id ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			: 0;
		$assign_cnt = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $assign_t ) ) === $assign_t )
			? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$assign_t} WHERE coach_user_id = %d AND status = 'active'", $coach_user_id ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			: 0;
		$athletes_cnt = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $athletes_t ) ) === $athletes_t )
			? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT user_id) FROM {$athletes_t} WHERE coach_user_id = %d", $coach_user_id ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			: 0;

		return array(
			'classes_count'            => $classes_cnt,
			'courses_count'            => $courses_cnt,
			'active_athletes_count'    => $athletes_cnt,
			'active_assignments_count' => $assign_cnt,
		);
	}

	/**
	 * Format coach DB row with optional private data filtering.
	 *
	 * @param object $row             Coach DB row.
	 * @param bool   $include_private Whether to include private contact fields.
	 * @return array<string, mixed>
	 */
	public function format_coach( $row, $include_private = false ) {
		$cid     = (int) ( $row->id ?? 0 );
		$user_id = (int) ( $row->user_id ?? 0 );
		$post_id = (int) ( $row->wp_post_id ?? 0 );
		$meta    = get_option( 'notan_academy_coach_meta_' . $cid, array() );
		$meta    = is_array( $meta ) ? $meta : array();

		$availability = array();
		if ( ! empty( $row->availability_json ) ) {
			$dec = json_decode( (string) $row->availability_json, true );
			if ( is_array( $dec ) ) {
				$availability = $dec;
			}
		} elseif ( ! empty( $meta['availability_json'] ) ) {
			$dec = json_decode( (string) $meta['availability_json'], true );
			if ( is_array( $dec ) ) {
				$availability = $dec;
			}
		}

		$is_public  = isset( $row->is_public ) ? (bool) $row->is_public : ( isset( $meta['is_public'] ) ? (bool) $meta['is_public'] : true );
		$is_active  = isset( $row->is_active ) ? (bool) $row->is_active : ( 'active' === (string) ( $row->status ?? 'active' ) );
		$avatar_id  = isset( $row->avatar_id ) ? (int) $row->avatar_id : absint( $meta['avatar_id'] ?? 0 );
		$avatar_url = $avatar_id > 0 && function_exists( 'wp_get_attachment_image_url' ) ? (string) wp_get_attachment_image_url( $avatar_id, 'medium' ) : '';
		if ( '' === $avatar_url && $post_id > 0 && function_exists( 'get_the_post_thumbnail_url' ) ) {
			$avatar_url = (string) get_the_post_thumbnail_url( $post_id, 'medium' );
		}

		$full_name    = isset( $row->full_name ) && '' !== (string) $row->full_name
			? (string) $row->full_name
			: ( isset( $row->display_name ) ? (string) $row->display_name : '' );
		$display_name = isset( $row->display_name ) && '' !== (string) $row->display_name
			? (string) $row->display_name
			: $full_name;
		$exp_years    = isset( $row->experience_years )
			? absint( $row->experience_years )
			: absint( $meta['experience_years'] ?? 0 );
		$exp_label    = isset( $row->experience_label ) && '' !== (string) $row->experience_label
			? (string) $row->experience_label
			: ( $exp_years > 0 ? (string) $exp_years . ' سال' : '' );

		$out = array(
			'id'               => $cid,
			'user_id'          => $user_id,
			'wp_post_id'       => $post_id,
			'full_name'        => $full_name,
			'display_name'     => $display_name,
			'specialty'        => (string) ( $row->specialty ?? '' ),
			'discipline_code'  => (string) ( $row->discipline_code ?? '' ),
			'experience_label' => $exp_label,
			'experience_years' => $exp_years,
			'credential'       => (string) ( $row->credential ?? '' ),
			'bio'              => (string) ( $row->bio ?? '' ),
			'certifications'   => isset( $row->certifications ) ? (string) $row->certifications : (string) ( $meta['certifications'] ?? '' ),
			'qualifications'   => isset( $row->qualifications ) ? (string) $row->qualifications : (string) ( $meta['qualifications'] ?? '' ),
			'availability'     => $availability,
			'avatar_id'        => $avatar_id,
			'avatar_url'       => $avatar_url,
			'is_active'        => $is_active,
			'is_public'        => $is_public,
			'workload'         => $this->get_coach_workload( $user_id ),
		);

		if ( $include_private ) {
			$out['mobile'] = (string) ( $row->mobile ?? '' );
			$out['email']  = isset( $row->email ) ? (string) $row->email : (string) ( $meta['email'] ?? '' );
		}

		return $out;
	}

	/**
	 * Remove only the coach profile created by the current failed request.
	 *
	 * @param int $coach_id Newly-created coach ID.
	 * @return void
	 */
	private function cleanup_created_coach( $coach_id ) {
		$coach_id = absint( $coach_id );
		if ( $coach_id <= 0 ) {
			return;
		}
		$this->repo->delete_where( array( 'id' => $coach_id ) );
		delete_option( 'notan_academy_coach_meta_' . $coach_id );
	}

	private function sync_fallback_meta( $coach_id, array $fields ) {
		$meta = get_option( 'notan_academy_coach_meta_' . absint( $coach_id ), array() );
		$meta = is_array( $meta ) ? $meta : array();
		foreach ( array( 'email', 'avatar_id', 'experience_years', 'certifications', 'qualifications', 'social_links_json', 'availability_json', 'sports_ids_json', 'is_public', 'status' ) as $k ) {
			if ( array_key_exists( $k, $fields ) ) {
				$meta[ $k ] = $fields[ $k ];
			}
		}
		update_option( 'notan_academy_coach_meta_' . absint( $coach_id ), $meta, false );
	}
}
