<?php
/**
 * Notan Academy — Sport & Discipline Service (Phase 2)
 *
 * Dynamic management of academy sports and child disciplines.
 * Avoids hardcoding specific sport lists; preserves legacy sports rows.
 *
 * @package NotanAcademy\Services
 * @since   2.0.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Repositories\SportRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\InputValidator;
use NotanAcademy\Security\PermissionService;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SportService {

	private $repo;
	private $permissions;
	private $audit;

	public function __construct( SportRepository $repo, PermissionService $permissions, AuditLogger $audit ) {
		$this->repo        = $repo;
		$this->permissions = $permissions;
		$this->audit       = $audit;
	}

	/**
	 * List sports enriched with usage counts and decoded custom fields.
	 *
	 * @param array<string, mixed> $args Filters.
	 * @return array<int, array<string, mixed>>
	 */
	public function list_sports( array $args = array() ) {
		$rows = $this->repo->list_all( $args );
		$out  = array();
		foreach ( $rows as $row ) {
			$out[] = $this->format_sport( $row );
		}
		return $out;
	}

	/**
	 * Create a new sport or discipline.
	 *
	 * @param array<string, mixed> $data Input data.
	 * @return array<string, mixed>|WP_Error
	 */
	public function create_sport( array $data ) {
		$allowed = $this->permissions->authorize_or_wp_error(
			$this->permissions->current_user_has_cap( 'notan_manage_sports' ) || $this->permissions->can_manage_academy(),
			__( 'شما مجوز ایجاد رشته ورزشی جدید را ندارید.', 'notan-academy' )
		);
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$name = InputValidator::sanitize_text( isset( $data['name'] ) ? $data['name'] : '', 191 );
		if ( '' === $name ) {
			return new WP_Error( 'sport_name_required', __( 'نام رشته ورزشی الزامی است.', 'notan-academy' ) );
		}

		$slug = ! empty( $data['slug'] ) ? sanitize_title( (string) $data['slug'] ) : sanitize_title( $name );
		if ( '' === $slug ) {
			$slug = 'sport-' . time();
		}
		if ( $this->repo->find_one_by( array( 'slug' => $slug ) ) ) {
			$slug .= '-' . wp_rand( 100, 999 );
		}

		$custom_fields = isset( $data['custom_fields'] ) && is_array( $data['custom_fields'] ) ? $data['custom_fields'] : array();
		$insert_data   = array(
			'name'               => $name,
			'slug'               => $slug,
			'description'        => InputValidator::sanitize_textarea( isset( $data['description'] ) ? $data['description'] : '', 1000 ),
			'sort_order'         => absint( isset( $data['sort_order'] ) ? $data['sort_order'] : 0 ),
			'discipline_code'    => sanitize_key( isset( $data['discipline_code'] ) && '' !== (string) $data['discipline_code'] ? (string) $data['discipline_code'] : $slug ),
			'parent_id'          => absint( isset( $data['parent_id'] ) ? $data['parent_id'] : 0 ),
			'icon'               => InputValidator::sanitize_text( isset( $data['icon'] ) ? $data['icon'] : '', 64 ),
			'image_id'           => absint( isset( $data['image_id'] ) ? $data['image_id'] : 0 ),
			'is_visible'         => isset( $data['is_visible'] ) ? ( ! empty( $data['is_visible'] ) ? 1 : 0 ) : 1,
			'status'             => 'active',
			'custom_fields_json' => (string) wp_json_encode( $custom_fields, JSON_UNESCAPED_UNICODE ),
			'created_at'         => current_time( 'mysql' ),
			'updated_at'         => current_time( 'mysql' ),
		);

		$id = $this->repo->insert( $insert_data );
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		if ( ! $this->repo->has_column( 'custom_fields_json' ) ) {
			update_option( 'notan_academy_sport_meta_' . (int) $id, array(
				'parent_id'     => $insert_data['parent_id'],
				'icon'          => $insert_data['icon'],
				'image_id'      => $insert_data['image_id'],
				'is_visible'    => $insert_data['is_visible'],
				'status'        => 'active',
				'custom_fields' => $custom_fields,
			), false );
		}

		$this->audit->log( 'sport_created', 'sport', (int) $id, array( 'name' => $name ), null, 'info' );
		return $this->format_sport( $this->repo->find_by_id( $id ) );
	}

	/**
	 * Update an existing sport / discipline.
	 *
	 * @param int                  $sport_id Sport ID.
	 * @param array<string, mixed> $data     Fields to update.
	 * @return array<string, mixed>|WP_Error
	 */
	public function update_sport( $sport_id, array $data ) {
		$allowed = $this->permissions->authorize_or_wp_error(
			$this->permissions->current_user_has_cap( 'notan_manage_sports' ) || $this->permissions->can_manage_academy()
		);
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$sport_id = absint( $sport_id );
		$existing = $this->repo->find_by_id( $sport_id );
		if ( ! $existing ) {
			return new WP_Error( 'sport_not_found', __( 'رشته ورزشی مورد نظر یافت نشد.', 'notan-academy' ) );
		}

		$update = array( 'updated_at' => current_time( 'mysql' ) );
		if ( isset( $data['name'] ) ) {
			$name = InputValidator::sanitize_text( $data['name'], 191 );
			if ( '' === $name ) {
				return new WP_Error( 'sport_name_required', __( 'نام رشته ورزشی نمی‌تواند خالی باشد.', 'notan-academy' ) );
			}
			$update['name'] = $name;
		}
		if ( isset( $data['description'] ) ) {
			$update['description'] = InputValidator::sanitize_textarea( $data['description'], 1000 );
		}
		if ( isset( $data['sort_order'] ) ) {
			$update['sort_order'] = absint( $data['sort_order'] );
		}
		if ( isset( $data['discipline_code'] ) ) {
			$update['discipline_code'] = sanitize_key( (string) $data['discipline_code'] );
		}
		if ( isset( $data['parent_id'] ) ) {
			$pid                 = absint( $data['parent_id'] );
			$update['parent_id'] = ( $pid === $sport_id ) ? 0 : $pid;
		}
		if ( isset( $data['icon'] ) ) {
			$update['icon'] = InputValidator::sanitize_text( $data['icon'], 64 );
		}
		if ( isset( $data['image_id'] ) ) {
			$update['image_id'] = absint( $data['image_id'] );
		}
		if ( isset( $data['is_visible'] ) ) {
			$update['is_visible'] = ! empty( $data['is_visible'] ) ? 1 : 0;
		}
		if ( isset( $data['status'] ) ) {
			$st = InputValidator::validate_enum( $data['status'], array( 'active', 'inactive', 'archived' ), 'active' );
			if ( is_wp_error( $st ) ) {
				return $st;
			}
			$update['status'] = $st;
		}
		if ( isset( $data['custom_fields'] ) && is_array( $data['custom_fields'] ) ) {
			$update['custom_fields_json'] = (string) wp_json_encode( $data['custom_fields'], JSON_UNESCAPED_UNICODE );
		}

		$res = $this->repo->update( $update, array( 'id' => $sport_id ) );
		if ( is_wp_error( $res ) && ! $this->repo->has_column( 'status' ) ) {
			$fallback = get_option( 'notan_academy_sport_meta_' . $sport_id, array() );
			$fallback = is_array( $fallback ) ? $fallback : array();
			foreach ( array( 'parent_id', 'icon', 'image_id', 'is_visible', 'status' ) as $fk ) {
				if ( isset( $update[ $fk ] ) ) {
					$fallback[ $fk ] = $update[ $fk ];
				}
			}
			if ( isset( $data['custom_fields'] ) && is_array( $data['custom_fields'] ) ) {
				$fallback['custom_fields'] = $data['custom_fields'];
			}
			update_option( 'notan_academy_sport_meta_' . $sport_id, $fallback, false );
		} elseif ( is_wp_error( $res ) ) {
			return $res;
		}

		$this->audit->log( 'sport_updated', 'sport', $sport_id, array( 'fields' => array_keys( $update ) ), null, 'info' );
		return $this->format_sport( $this->repo->find_by_id( $sport_id ) );
	}

	/**
	 * Safely archive or delete a sport only if no classes/plans depend on it.
	 *
	 * @param int  $sport_id   Sport ID.
	 * @param bool $hard_delete Attempt delete if unused; otherwise archive.
	 * @return true|WP_Error
	 */
	public function archive_or_delete( $sport_id, $hard_delete = false ) {
		$allowed = $this->permissions->authorize_or_wp_error(
			$this->permissions->current_user_has_cap( 'notan_manage_sports' ) || $this->permissions->can_manage_academy()
		);
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$sport_id = absint( $sport_id );
		$counts   = $this->repo->get_usage_counts( $sport_id );
		if ( $hard_delete && ( $counts['classes'] > 0 || $counts['plans'] > 0 ) ) {
			return new WP_Error(
				'sport_in_use',
				__( 'این رشته در کلاس‌ها یا برنامه‌های تمرینی فعال استفاده شده و قابل حذف کامل نیست؛ می‌توانید آن را بایگانی کنید.', 'notan-academy' )
			);
		}

		if ( $hard_delete ) {
			$res = $this->repo->delete_where( array( 'id' => $sport_id ) );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$this->audit->log( 'sport_deleted', 'sport', $sport_id, array(), null, 'notice' );
			return true;
		}

		$up = $this->update_sport( $sport_id, array( 'status' => 'archived', 'is_visible' => 0 ) );
		return is_wp_error( $up ) ? $up : true;
	}

	/**
	 * Normalize sport row into structured array with fallback metadata.
	 *
	 * @param object|null $row Database row.
	 * @return array<string, mixed>
	 */
	public function format_sport( $row ) {
		if ( ! $row ) {
			return array();
		}
		$meta   = get_option( 'notan_academy_sport_meta_' . (int) $row->id, array() );
		$meta   = is_array( $meta ) ? $meta : array();
		$counts = $this->repo->get_usage_counts( (int) $row->id );

		$custom = array();
		if ( isset( $row->custom_fields_json ) && '' !== (string) $row->custom_fields_json ) {
			$dec = json_decode( (string) $row->custom_fields_json, true );
			if ( is_array( $dec ) ) {
				$custom = $dec;
			}
		} elseif ( isset( $meta['custom_fields'] ) && is_array( $meta['custom_fields'] ) ) {
			$custom = $meta['custom_fields'];
		}

		return array(
			'id'              => (int) $row->id,
			'name'            => (string) $row->name,
			'slug'            => (string) $row->slug,
			'description'     => (string) $row->description,
			'sort_order'      => (int) $row->sort_order,
			'discipline_code' => (string) $row->discipline_code,
			'parent_id'       => isset( $row->parent_id ) ? (int) $row->parent_id : absint( isset( $meta['parent_id'] ) ? $meta['parent_id'] : 0 ),
			'icon'            => isset( $row->icon ) ? (string) $row->icon : (string) ( isset( $meta['icon'] ) ? $meta['icon'] : '' ),
			'image_id'        => isset( $row->image_id ) ? (int) $row->image_id : absint( isset( $meta['image_id'] ) ? $meta['image_id'] : 0 ),
			'is_visible'      => isset( $row->is_visible ) ? (int) $row->is_visible : ( isset( $meta['is_visible'] ) ? (int) $meta['is_visible'] : 1 ),
			'status'          => isset( $row->status ) ? (string) $row->status : (string) ( isset( $meta['status'] ) ? $meta['status'] : 'active' ),
			'custom_fields'   => $custom,
			'classes_count'   => $counts['classes'],
			'plans_count'     => $counts['plans'],
			'created_at'      => (string) $row->created_at,
		);
	}
}
