<?php
/**
 * Notan Academy — Athlete Service (Phase 2)
 *
 * Full athlete lifecycle management, strict permission scopes (`self_profile`, `basic`,
 * `medical`, `administrative`), duplicate validation, pre-migration usermeta fallbacks,
 * 360 profile timeline, and CSV export with formula-injection protection.
 *
 * @package NotanAcademy\Services
 * @since   2.0.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Repositories\AthleteRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\InputValidator;
use NotanAcademy\Security\PermissionService;
use NotanAcademy\Security\RoleManager;
use Notan_Academy_Jalali;
use Notan_Academy_Roles;
use WP_Error;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AthleteService {

	const ALLOWED_STATUSES = array( 'active', 'inactive', 'suspended' );
	const ALLOWED_GENDERS  = array( 'male', 'female', 'unspecified' );
	const ALLOWED_LEVELS   = array( 'beginner', 'intermediate', 'advanced', 'pro' );

	private $repo;
	private $permissions;
	private $audit;
	private $config;

	public function __construct( AthleteRepository $repo, PermissionService $permissions, AuditLogger $audit, $config = null ) {
		$this->repo        = $repo;
		$this->permissions = $permissions;
		$this->audit       = $audit;
		$this->config      = ( $config instanceof RegistrationConfigService ) ? $config : new RegistrationConfigService( $permissions, $audit );
	}

	/**
	 * Search athletes enforcing strict coach-to-athlete ownership isolation.
	 *
	 * @param array<string, mixed> $args Search & pagination args.
	 * @return array<string, mixed>|WP_Error
	 */
	public function list_athletes( array $args = array() ) {
		$actor_id = get_current_user_id();
		if ( $actor_id <= 0 ) {
			return new WP_Error( 'notan_unauthenticated', __( 'احراز هویت الزامی است.', 'notan-academy' ), array( 'status' => 401 ) );
		}

		$can_all   = $this->permissions->has_cap( $actor_id, 'notan_manage_all_athletes' )
			|| $this->permissions->has_cap( $actor_id, 'notan_view_athletes_basic' )
			|| $this->permissions->has_cap( $actor_id, 'manage_options' );
		$can_coach = $this->permissions->has_cap( $actor_id, 'notan_manage_assigned_athletes' );

		if ( ! $can_all && ! $can_coach ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز مشاهده فهرست ورزشکاران را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		if ( ! $can_all && $can_coach ) {
			$args['coach_user_id'] = $actor_id;
		}

		$result = $this->repo->search_athletes( $args );
		$items  = array();
		foreach ( $result['items'] as $row ) {
			$items[] = $this->hydrate_athlete_row( $row, $actor_id );
		}
		$result['items'] = $items;
		return $result;
	}

	/**
	 * Get a single athlete profile by athlete user ID with scope-checked fields.
	 *
	 * @param int $athlete_user_id WP User ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_athlete_profile( $athlete_user_id ) {
		$actor_id        = get_current_user_id();
		$athlete_user_id = absint( $athlete_user_id );

		if ( ! $this->permissions->can_view_athlete( $actor_id, $athlete_user_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز مشاهده پرونده این ورزشکار را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$user = get_userdata( $athlete_user_id );
		if ( ! ( $user instanceof WP_User ) ) {
			return new WP_Error( 'athlete_not_found', __( 'حساب کاربری ورزشکار یافت نشد.', 'notan-academy' ), array( 'status' => 404 ) );
		}

		$row = $this->repo->find_by_user_id( $athlete_user_id );
		if ( ! $row ) {
			$row = (object) array(
				'id'                => 0,
				'user_id'           => $athlete_user_id,
				'member_code'       => (string) get_user_meta( $athlete_user_id, '_notan_member_code', true ),
				'mobile'            => (string) get_user_meta( $athlete_user_id, 'billing_phone', true ),
				'mobile_verified'   => 0,
				'sms_opt_in'        => 1,
				'birth_year'        => 0,
				'height_cm'         => null,
				'weight_kg'         => null,
				'primary_sport_id'  => 0,
				'coach_user_id'     => 0,
				'emergency_contact' => '',
				'notes'             => '',
				'created_at'        => $user->user_registered,
				'updated_at'        => $user->user_registered,
			);
		}

		$row->user_login      = $user->user_login;
		$row->display_name    = $user->display_name;
		$row->user_email      = $user->user_email;
		$row->user_registered = $user->user_registered;

		return $this->hydrate_athlete_row( $row, $actor_id );
	}

	/**
	 * Create a new athlete (optionally creating a WordPress user account with `notan_athlete` role).
	 *
	 * @param array<string, mixed> $data Input fields.
	 * @return array<string, mixed>|WP_Error
	 */
	public function create_athlete( array $data ) {
		$actor_id = get_current_user_id();
		$allowed  = $this->permissions->authorize_or_wp_error(
			$this->permissions->has_cap( $actor_id, 'notan_create_athletes' )
			|| $this->permissions->has_cap( $actor_id, 'notan_manage_all_athletes' )
			|| $this->permissions->has_cap( $actor_id, 'manage_options' ),
			__( 'شما مجوز ثبت ورزشکار جدید را ندارید.', 'notan-academy' )
		);
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$user_id    = absint( isset( $data['user_id'] ) ? $data['user_id'] : 0 );
		$first_name = InputValidator::sanitize_text( isset( $data['first_name'] ) ? $data['first_name'] : '', 120 );
		$last_name  = InputValidator::sanitize_text( isset( $data['last_name'] ) ? $data['last_name'] : '', 120 );
		$full_name  = trim( $first_name . ' ' . $last_name );
		if ( '' === $full_name && ! empty( $data['display_name'] ) ) {
			$full_name = InputValidator::sanitize_text( $data['display_name'], 191 );
		}

		$raw_mobile = isset( $data['mobile'] ) ? (string) $data['mobile'] : '';
		$mobile     = '';
		if ( '' !== trim( $raw_mobile ) ) {
			$mob_res = InputValidator::validate_iran_phone( $raw_mobile );
			if ( is_wp_error( $mob_res ) ) {
				return $mob_res;
			}
			$mobile = $mob_res;
			if ( $this->repo->find_by_mobile( $mobile ) ) {
				return new WP_Error( 'duplicate_mobile', __( 'این شماره موبایل قبلاً برای ورزشکار دیگری ثبت شده است.', 'notan-academy' ) );
			}
		}

		$national_id = InputValidator::sanitize_text( isset( $data['national_id'] ) ? $data['national_id'] : '', 20 );
		if ( '' !== $national_id && $this->repo->find_by_national_id( $national_id ) ) {
			return new WP_Error( 'duplicate_national_id', __( 'این کد ملی قبلاً ثبت شده است.', 'notan-academy' ) );
		}

		if ( $user_id <= 0 ) {
			$email = sanitize_email( isset( $data['email'] ) ? (string) $data['email'] : '' );
			if ( '' === $email || ! is_email( $email ) ) {
				return new WP_Error( 'invalid_email', __( 'ایمیل معتبر برای ایجاد حساب ورزشکار الزامی است.', 'notan-academy' ) );
			}
			if ( email_exists( $email ) ) {
				return new WP_Error( 'duplicate_email', __( 'این ایمیل قبلاً در سایت ثبت شده است؛ می‌توانید کاربر موجود را انتخاب کنید.', 'notan-academy' ) );
			}

			$username = ! empty( $data['user_login'] ) ? sanitize_user( (string) $data['user_login'], true ) : ( '' !== $mobile ? $mobile : sanitize_user( strstr( $email, '@', true ), true ) );
			if ( '' === $username || username_exists( $username ) ) {
				$username = ( '' !== $username ? $username : 'athlete' ) . '_' . wp_rand( 100, 9999 );
			}

			$password = ! empty( $data['password'] ) ? (string) $data['password'] : wp_generate_password( 12, true, false );
			if ( ! empty( $data['password'] ) ) {
				$pw_ok = InputValidator::validate_password_strength( $password );
				if ( is_wp_error( $pw_ok ) ) {
					return $pw_ok;
				}
			}

			Notan_Academy_Roles::register_roles_and_caps();
			$new_uid = wp_insert_user(
				array(
					'user_login'   => $username,
					'user_email'   => $email,
					'user_pass'    => $password,
					'display_name' => '' !== $full_name ? $full_name : $username,
					'first_name'   => $first_name,
					'last_name'    => $last_name,
					'role'         => RoleManager::ROLE_ATHLETE,
				)
			);
			if ( is_wp_error( $new_uid ) ) {
				return $new_uid;
			}
			$user_id = (int) $new_uid;
		} else {
			$user = get_userdata( $user_id );
			if ( ! ( $user instanceof WP_User ) ) {
				return new WP_Error( 'user_not_found', __( 'کاربر وردپرس انتخاب‌شده یافت نشد.', 'notan-academy' ) );
			}
			Notan_Academy_Roles::register_roles_and_caps();
			if ( ! in_array( RoleManager::ROLE_ATHLETE, (array) $user->roles, true ) ) {
				$user->add_role( RoleManager::ROLE_ATHLETE );
			}
		}

		$existing = $this->repo->find_by_user_id( $user_id );
		if ( $existing ) {
			return new WP_Error( 'athlete_already_exists', __( 'پرونده ورزشکار برای این حساب کاربری از قبل وجود دارد.', 'notan-academy' ) );
		}

		$member_code = ! empty( $data['member_code'] ) ? sanitize_text_field( (string) $data['member_code'] ) : $this->generate_unique_member_code( $user_id );
		if ( $this->repo->find_by_member_code( $member_code ) ) {
			return new WP_Error( 'duplicate_member_code', __( 'کد عضویت واردشده تکراری است.', 'notan-academy' ) );
		}

		$health_profile = $this->sanitize_health_profile( $data );
		$med_consent    = ! empty( $data['medical_consent'] ) ? 1 : 0;
		$consent_at     = $med_consent ? current_time( 'mysql' ) : null;
		$now            = current_time( 'mysql' );
		$record         = array(
			'user_id'             => $user_id,
			'member_code'         => $member_code,
			'mobile'              => $mobile,
			'mobile_verified'     => ! empty( $data['mobile_verified'] ) ? 1 : 0,
			'sms_opt_in'          => isset( $data['sms_opt_in'] ) ? ( ! empty( $data['sms_opt_in'] ) ? 1 : 0 ) : 1,
			'birth_year'          => absint( isset( $data['birth_year'] ) ? $data['birth_year'] : 0 ),
			'height_cm'           => isset( $data['height_cm'] ) && '' !== (string) $data['height_cm'] ? number_format( (float) $data['height_cm'], 1, '.', '' ) : null,
			'weight_kg'           => isset( $data['weight_kg'] ) && '' !== (string) $data['weight_kg'] ? number_format( (float) $data['weight_kg'], 1, '.', '' ) : null,
			'primary_sport_id'    => absint( isset( $data['primary_sport_id'] ) ? $data['primary_sport_id'] : 0 ),
			'coach_user_id'       => absint( isset( $data['coach_user_id'] ) ? $data['coach_user_id'] : 0 ),
			'emergency_contact'   => InputValidator::sanitize_text( isset( $data['emergency_contact'] ) ? $data['emergency_contact'] : '', 191 ),
			'notes'               => InputValidator::sanitize_textarea( isset( $data['notes'] ) ? $data['notes'] : '', 2000 ),
			'first_name'          => $first_name,
			'last_name'           => $last_name,
			'national_id'         => $national_id,
			'birth_date'          => ( isset( $data['birth_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $data['birth_date'] ) ) ? (string) $data['birth_date'] : null,
			'gender'              => in_array( sanitize_key( (string) ( $data['gender'] ?? 'unspecified' ) ), self::ALLOWED_GENDERS, true ) ? sanitize_key( (string) ( $data['gender'] ?? 'unspecified' ) ) : 'unspecified',
			'address'             => InputValidator::sanitize_text( isset( $data['address'] ) ? $data['address'] : '', 500 ),
			'athletic_level'      => in_array( sanitize_key( (string) ( $data['athletic_level'] ?? 'beginner' ) ), self::ALLOWED_LEVELS, true ) ? sanitize_key( (string) ( $data['athletic_level'] ?? 'beginner' ) ) : 'beginner',
			'status'              => in_array( sanitize_key( (string) ( $data['status'] ?? 'active' ) ), self::ALLOWED_STATUSES, true ) ? sanitize_key( (string) ( $data['status'] ?? 'active' ) ) : 'active',
			'avatar_id'           => absint( isset( $data['avatar_id'] ) ? $data['avatar_id'] : 0 ),
			'medical_notes'       => InputValidator::sanitize_textarea( isset( $data['medical_notes'] ) ? $data['medical_notes'] : '', 2000 ),
			'medical_consent'     => $med_consent,
			'medical_consent_at'  => $consent_at,
			'health_profile_json' => (string) wp_json_encode( $health_profile, JSON_UNESCAPED_UNICODE ),
			'profile_completed'   => $this->compute_profile_completed( array_merge( $data, array( 'first_name' => $first_name, 'mobile' => $mobile ) ) ) ? 1 : 0,
			'registered_at'       => $now,
			'created_at'          => $now,
			'updated_at'          => $now,
		);

		$inserted_id = $this->repo->insert( $record );
		if ( is_wp_error( $inserted_id ) ) {
			return $inserted_id;
		}

		$this->sync_fallback_usermeta( $user_id, $record );
		if ( '' !== $mobile ) {
			update_user_meta( $user_id, 'billing_phone', $mobile );
		}
		update_user_meta( $user_id, '_notan_member_code', $member_code );

		$this->audit->log(
			'athlete_created',
			'athlete',
			$user_id,
			array( 'member_code' => $member_code, 'coach_user_id' => $record['coach_user_id'] ),
			$actor_id,
			'notice'
		);

		return $this->get_athlete_profile( $user_id );
	}

	/**
	 * Update an athlete profile respecting strict field-scope authorization.
	 *
	 * @param int                  $athlete_user_id Target athlete WP User ID.
	 * @param array<string, mixed> $data            Incoming fields.
	 * @param string               $scope           'self_profile' | 'basic' | 'medical' | 'administrative'.
	 * @return array<string, mixed>|WP_Error
	 */
	public function update_athlete( $athlete_user_id, array $data, $scope = 'basic' ) {
		$actor_id        = get_current_user_id();
		$athlete_user_id = absint( $athlete_user_id );

		if ( ! $this->permissions->can_edit_athlete( $actor_id, $athlete_user_id, $scope ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز ویرایش این بخش از پرونده ورزشکار را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$user = get_userdata( $athlete_user_id );
		if ( ! ( $user instanceof WP_User ) ) {
			return new WP_Error( 'athlete_not_found', __( 'ورزشکار یافت نشد.', 'notan-academy' ), array( 'status' => 404 ) );
		}

		$existing = $this->repo->find_by_user_id( $athlete_user_id );
		$update   = array( 'updated_at' => current_time( 'mysql' ) );

		// Basic & self-profile editable fields
		if ( in_array( $scope, array( 'self_profile', 'basic', 'administrative' ), true ) ) {
			if ( isset( $data['mobile'] ) ) {
				$raw_m = trim( (string) $data['mobile'] );
				if ( '' !== $raw_m ) {
					$mob_res = InputValidator::validate_iran_phone( $raw_m );
					if ( is_wp_error( $mob_res ) ) {
						return $mob_res;
					}
					$dup = $this->repo->find_by_mobile( $mob_res );
					if ( $dup && (int) $dup->user_id !== $athlete_user_id ) {
						return new WP_Error( 'duplicate_mobile', __( 'این شماره موبایل برای ورزشکار دیگری ثبت شده است.', 'notan-academy' ) );
					}
					$update['mobile'] = $mob_res;
					update_user_meta( $athlete_user_id, 'billing_phone', $mob_res );
				}
			}
			if ( isset( $data['first_name'] ) ) {
				$update['first_name'] = InputValidator::sanitize_text( $data['first_name'], 120 );
				update_user_meta( $athlete_user_id, 'first_name', $update['first_name'] );
			}
			if ( isset( $data['last_name'] ) ) {
				$update['last_name'] = InputValidator::sanitize_text( $data['last_name'], 120 );
				update_user_meta( $athlete_user_id, 'last_name', $update['last_name'] );
			}
			if ( isset( $data['display_name'] ) && '' !== trim( (string) $data['display_name'] ) ) {
				wp_update_user( array( 'ID' => $athlete_user_id, 'display_name' => InputValidator::sanitize_text( $data['display_name'], 191 ) ) );
			}
			if ( isset( $data['sms_opt_in'] ) ) {
				$update['sms_opt_in'] = ! empty( $data['sms_opt_in'] ) ? 1 : 0;
			}
			if ( isset( $data['emergency_contact'] ) ) {
				$update['emergency_contact'] = InputValidator::sanitize_text( $data['emergency_contact'], 191 );
			}
			if ( isset( $data['address'] ) ) {
				$update['address'] = InputValidator::sanitize_text( $data['address'], 500 );
			}
			if ( isset( $data['height_cm'] ) && '' !== (string) $data['height_cm'] ) {
				$update['height_cm'] = number_format( (float) $data['height_cm'], 1, '.', '' );
			}
			if ( isset( $data['weight_kg'] ) && '' !== (string) $data['weight_kg'] ) {
				$update['weight_kg'] = number_format( (float) $data['weight_kg'], 1, '.', '' );
			}
			if ( isset( $data['birth_year'] ) ) {
				$update['birth_year'] = absint( $data['birth_year'] );
			}
			if ( isset( $data['birth_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $data['birth_date'] ) ) {
				$update['birth_date'] = (string) $data['birth_date'];
			}
			if ( isset( $data['gender'] ) ) {
				$g = sanitize_key( (string) $data['gender'] );
				if ( in_array( $g, self::ALLOWED_GENDERS, true ) ) {
					$update['gender'] = $g;
				}
			}
			if ( isset( $data['athletic_level'] ) ) {
				$lvl = sanitize_key( (string) $data['athletic_level'] );
				if ( in_array( $lvl, self::ALLOWED_LEVELS, true ) ) {
					$update['athletic_level'] = $lvl;
				}
			}
			if ( isset( $data['primary_sport_id'] ) ) {
				$update['primary_sport_id'] = absint( $data['primary_sport_id'] );
			}
			if ( isset( $data['avatar_id'] ) ) {
				$update['avatar_id'] = absint( $data['avatar_id'] );
			}
		}

		// Medical notes & structured health profile (restricted to self_profile, medical / admin scope OR coach assigned check).
		$can_update_health = ( 'self_profile' === $scope && $actor_id === $athlete_user_id )
			|| 'medical' === $scope
			|| $this->permissions->can_edit_athlete( $actor_id, $athlete_user_id, 'medical' );
		if ( $can_update_health ) {
			$valid_health = $this->config->validate_athlete_payload( $data, false );
			if ( is_wp_error( $valid_health ) ) {
				return $valid_health;
			}
			if ( isset( $data['medical_notes'] ) ) {
				$update['medical_notes'] = InputValidator::sanitize_textarea( $data['medical_notes'], 2000 );
			}
			if ( isset( $data['medical_consent'] ) ) {
				$update['medical_consent'] = ! empty( $data['medical_consent'] ) ? 1 : 0;
				if ( $update['medical_consent'] ) {
					$update['medical_consent_at'] = current_time( 'mysql' );
				}
			}
			if ( $this->has_health_keys_in_payload( $data ) ) {
				$existing_hp                   = $this->load_health_profile( $existing, $athlete_user_id );
				$merged_hp                     = $this->sanitize_health_profile( $data, $existing_hp );
				$update['health_profile_json'] = (string) wp_json_encode( $merged_hp, JSON_UNESCAPED_UNICODE );
			}
		}

		// Administrative scope (member code, coach assignment, status, admin notes)
		if ( 'administrative' === $scope || $this->permissions->can_edit_athlete( $actor_id, $athlete_user_id, 'administrative' ) ) {
			if ( isset( $data['coach_user_id'] ) ) {
				$update['coach_user_id'] = absint( $data['coach_user_id'] );
			}
			if ( isset( $data['notes'] ) ) {
				$update['notes'] = InputValidator::sanitize_textarea( $data['notes'], 2000 );
			}
			if ( isset( $data['status'] ) ) {
				$st = sanitize_key( (string) $data['status'] );
				if ( in_array( $st, self::ALLOWED_STATUSES, true ) ) {
					$update['status'] = $st;
				}
			}
			if ( ! empty( $data['member_code'] ) ) {
				$mc  = sanitize_text_field( (string) $data['member_code'] );
				$dup = $this->repo->find_by_member_code( $mc );
				if ( $dup && (int) $dup->user_id !== $athlete_user_id ) {
					return new WP_Error( 'duplicate_member_code', __( 'کد عضویت برای کاربر دیگری ثبت شده است.', 'notan-academy' ) );
				}
				$update['member_code'] = $mc;
				update_user_meta( $athlete_user_id, '_notan_member_code', $mc );
			}
			if ( isset( $data['national_id'] ) ) {
				$nid = InputValidator::sanitize_text( $data['national_id'], 20 );
				if ( '' !== $nid ) {
					$dup = $this->repo->find_by_national_id( $nid );
					if ( $dup && (int) $dup->user_id !== $athlete_user_id ) {
						return new WP_Error( 'duplicate_national_id', __( 'این کد ملی برای کاربر دیگری ثبت شده است.', 'notan-academy' ) );
					}
				}
				$update['national_id'] = $nid;
			}
		}

		$merged_for_completion = array_merge(
			$existing ? (array) $existing : array(),
			$update
		);
		$update['profile_completed'] = $this->compute_profile_completed( $merged_for_completion ) ? 1 : 0;

		if ( $existing ) {
			$res = $this->repo->update( $update, array( 'user_id' => $athlete_user_id ) );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		} else {
			$update['user_id']     = $athlete_user_id;
			$update['member_code'] = isset( $update['member_code'] ) ? $update['member_code'] : $this->generate_unique_member_code( $athlete_user_id );
			$update['created_at']  = current_time( 'mysql' );
			$this->repo->insert( $update );
		}

		$this->sync_fallback_usermeta( $athlete_user_id, $update );

		$this->audit->log(
			'athlete_updated',
			'athlete',
			$athlete_user_id,
			array( 'scope' => $scope, 'fields' => array_keys( $update ) ),
			$actor_id,
			'info'
		);

		return $this->get_athlete_profile( $athlete_user_id );
	}

	/**
	 * Build CSV payload for authorized actors (with CSV formula-injection neutralization).
	 *
	 * @param array<string, mixed> $args Search args.
	 * @return string|WP_Error CSV content (UTF-8 with BOM).
	 */
	public function export_csv( array $args = array() ) {
		$actor_id = get_current_user_id();
		$allowed  = $this->permissions->authorize_or_wp_error(
			$this->permissions->has_cap( $actor_id, 'notan_manage_all_athletes' )
			|| $this->permissions->has_cap( $actor_id, 'notan_export_financial_reports' )
			|| $this->permissions->has_cap( $actor_id, 'manage_options' ),
			__( 'شما مجوز خروجی CSV ورزشکاران را ندارید.', 'notan-academy' )
		);
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$args['per_page'] = 200;
		$args['page']     = 1;
		$list             = $this->list_athletes( $args );
		if ( is_wp_error( $list ) ) {
			return $list;
		}

		$fh = fopen( 'php://temp', 'r+' );
		if ( ! $fh ) {
			return new WP_Error( 'csv_error', __( 'خطا در ایجاد فایل CSV.', 'notan-academy' ) );
		}

		fwrite( $fh, "\xEF\xBB\xBF" );
		fputcsv( $fh, array( 'ID', 'Member Code', 'Full Name', 'Email', 'Mobile', 'Status', 'Athletic Level', 'Registered' ) );

		foreach ( $list['items'] as $item ) {
			fputcsv(
				$fh,
				array(
					(int) $item['user_id'],
					self::escape_csv_cell( $item['member_code'] ),
					self::escape_csv_cell( $item['display_name'] ),
					self::escape_csv_cell( $item['email'] ),
					self::escape_csv_cell( $item['mobile'] ),
					self::escape_csv_cell( $item['status'] ),
					self::escape_csv_cell( $item['athletic_level'] ),
					self::escape_csv_cell( $item['created_at'] ),
				)
			);
		}

		rewind( $fh );
		$csv = (string) stream_get_contents( $fh );
		fclose( $fh );

		$this->audit->log( 'athletes_csv_exported', 'athlete', 'bulk', array( 'count' => count( $list['items'] ) ), $actor_id, 'notice' );
		return $csv;
	}

	/**
	 * Neutralize spreadsheet formula prefixes (`=`, `+`, `-`, `@`, tab, CR).
	 *
	 * @param mixed $val Cell value.
	 * @return string
	 */
	public static function escape_csv_cell( $val ) {
		$str = (string) $val;
		if ( '' !== $str && in_array( $str[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $str;
		}
		return $str;
	}

	/**
	 * Generate deterministic unique athlete member code.
	 *
	 * @param int $user_id WP user ID.
	 * @return string
	 */
	public function generate_unique_member_code( $user_id ) {
		return sprintf( 'NTN-%05d', max( 1, absint( $user_id ) ) );
	}

	/**
	 * Log an explicit audit event when a coach or admin views an athlete's sensitive medical profile.
	 *
	 * @param int      $athlete_user_id Target athlete WP user ID.
	 * @param int|null $actor_id        Viewing actor user ID (defaults to current user).
	 * @return bool
	 */
	public function record_health_view_audit( $athlete_user_id, $actor_id = null ) {
		$actor_id        = null === $actor_id ? get_current_user_id() : absint( $actor_id );
		$athlete_user_id = absint( $athlete_user_id );
		if ( $actor_id <= 0 || $athlete_user_id <= 0 || $actor_id === $athlete_user_id ) {
			return false;
		}
		if ( ! $this->permissions->can_edit_athlete( $actor_id, $athlete_user_id, 'medical' ) ) {
			return false;
		}
		$this->audit->log(
			'medical_profile_viewed',
			'athlete_health',
			$athlete_user_id,
			array( 'viewer_id' => $actor_id ),
			$actor_id,
			'info'
		);
		return true;
	}

	/**
	 * Anonymize/purge athlete sensitive health profile data for privacy/retention compliance.
	 *
	 * @param int $athlete_user_id Target athlete WP user ID.
	 * @return true|WP_Error
	 */
	public function anonymize_or_delete_athlete_health( $athlete_user_id ) {
		$actor_id        = get_current_user_id();
		$athlete_user_id = absint( $athlete_user_id );
		if ( $actor_id !== $athlete_user_id && ! $this->permissions->can_manage_academy( $actor_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز حذف اطلاعات سلامت این کاربر را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$empty_hp = (string) wp_json_encode( array(), JSON_UNESCAPED_UNICODE );
		if ( $this->repo->find_by_user_id( $athlete_user_id ) ) {
			$this->repo->update(
				array(
					'medical_notes'       => '',
					'medical_consent'     => 0,
					'medical_consent_at'  => null,
					'health_profile_json' => $empty_hp,
					'updated_at'          => current_time( 'mysql' ),
				),
				array( 'user_id' => $athlete_user_id )
			);
		}
		delete_user_meta( $athlete_user_id, '_notan_medical_notes' );
		delete_user_meta( $athlete_user_id, '_notan_medical_consent' );
		delete_user_meta( $athlete_user_id, '_notan_medical_consent_at' );
		delete_user_meta( $athlete_user_id, '_notan_health_profile' );

		$this->audit->log( 'athlete_health_purged', 'athlete_health', $athlete_user_id, array(), $actor_id, 'notice' );
		return true;
	}

	/**
	 * Hydrate athlete DB row with usermeta fallbacks and redact medical notes unless actor permitted.
	 *
	 * @param object $row      DB row.
	 * @param int    $actor_id Current actor ID.
	 * @return array<string, mixed>
	 */
	public function hydrate_athlete_row( $row, $actor_id ) {
		$uid         = (int) $row->user_id;
		$can_medical = $this->permissions->can_edit_athlete( $actor_id, $uid, 'medical' ) || $actor_id === $uid;

		$med_notes   = isset( $row->medical_notes ) ? (string) $row->medical_notes : (string) get_user_meta( $uid, '_notan_medical_notes', true );
		$status      = isset( $row->status ) ? (string) $row->status : ( (string) get_user_meta( $uid, '_notan_athlete_status', true ) ?: 'active' );
		$nat_id      = isset( $row->national_id ) ? (string) $row->national_id : (string) get_user_meta( $uid, '_notan_national_id', true );
		$gender      = isset( $row->gender ) ? (string) $row->gender : ( (string) get_user_meta( $uid, '_notan_gender', true ) ?: 'unspecified' );
		$level       = isset( $row->athletic_level ) ? (string) $row->athletic_level : ( (string) get_user_meta( $uid, '_notan_athletic_level', true ) ?: 'beginner' );
		$address     = isset( $row->address ) ? (string) $row->address : (string) get_user_meta( $uid, '_notan_address', true );
		$avatar_id   = isset( $row->avatar_id ) ? (int) $row->avatar_id : absint( get_user_meta( $uid, '_notan_avatar_id', true ) );
		$avatar_url  = ( $avatar_id > 0 && function_exists( 'wp_get_attachment_image_url' ) ) ? (string) wp_get_attachment_image_url( $avatar_id, 'thumbnail' ) : '';
		$consent_at  = isset( $row->medical_consent_at ) ? (string) $row->medical_consent_at : (string) get_user_meta( $uid, '_notan_medical_consent_at', true );
		$health_prof = $can_medical ? $this->load_health_profile( $row, $uid ) : array();
		$birth_date  = ( isset( $row->birth_date ) && '' !== (string) $row->birth_date ) ? (string) $row->birth_date : (string) get_user_meta( $uid, '_notan_birth_date', true );
		$birth_year  = (int) ( $row->birth_year ?? 0 );
		$emerg_cont  = ( isset( $row->emergency_contact ) && '' !== (string) $row->emergency_contact ) ? (string) $row->emergency_contact : (string) get_user_meta( $uid, '_notan_emergency_contact', true );
		$age         = $this->compute_age( $birth_date, $birth_year );

		return array(
			'id'                 => isset( $row->id ) ? (int) $row->id : 0,
			'user_id'            => $uid,
			'member_code'        => (string) ( $row->member_code ?? '' ),
			'display_name'       => (string) ( $row->display_name ?? '' ),
			'first_name'         => isset( $row->first_name ) ? (string) $row->first_name : (string) get_user_meta( $uid, 'first_name', true ),
			'last_name'          => isset( $row->last_name ) ? (string) $row->last_name : (string) get_user_meta( $uid, 'last_name', true ),
			'email'              => (string) ( $row->user_email ?? '' ),
			'mobile'             => (string) ( $row->mobile ?? '' ),
			'mobile_verified'    => ! empty( $row->mobile_verified ),
			'sms_opt_in'         => isset( $row->sms_opt_in ) ? (bool) $row->sms_opt_in : true,
			'national_id'        => $nat_id,
			'birth_year'         => $birth_year,
			'birth_date'         => $birth_date,
			'age'                => $age,
			'gender'             => $gender,
			'address'            => $address,
			'height_cm'          => $row->height_cm ?? null,
			'weight_kg'          => $row->weight_kg ?? null,
			'primary_sport_id'   => (int) ( $row->primary_sport_id ?? 0 ),
			'coach_user_id'      => (int) ( $row->coach_user_id ?? 0 ),
			'athletic_level'     => $level,
			'status'             => $status,
			'avatar_id'          => $avatar_id,
			'avatar_url'         => $avatar_url,
			'emergency_contact'  => $emerg_cont,
			'notes'              => $this->permissions->can_edit_athlete( $actor_id, $uid, 'administrative' ) ? (string) ( $row->notes ?? '' ) : '',
			'medical_notes'      => $can_medical ? $med_notes : '',
			'medical_consent'    => isset( $row->medical_consent ) ? (bool) $row->medical_consent : (bool) get_user_meta( $uid, '_notan_medical_consent', true ),
			'medical_consent_at' => $can_medical ? $consent_at : '',
			'health_profile'     => $health_prof,
			'profile_completed'  => isset( $row->profile_completed ) ? (bool) $row->profile_completed : (bool) get_user_meta( $uid, '_notan_profile_completed', true ),
			'created_at'         => (string) ( $row->created_at ?? '' ),
			'created_jalali'     => ! empty( $row->created_at ) ? Notan_Academy_Jalali::format_date( (string) $row->created_at ) : '—',
		);
	}

	/**
	 * Persist full athlete profile & health intake fields created during public registration.
	 *
	 * @param int                  $user_id     WP user ID.
	 * @param string               $member_code Unique member code.
	 * @param string               $first_name  First name.
	 * @param string               $last_name   Last name.
	 * @param string               $mobile      Normalized mobile or empty string.
	 * @param array<string, mixed> $input       Raw registration input.
	 * @return int|WP_Error Inserted row ID or WP_Error.
	 */
	public function persist_registered_athlete_record( $user_id, $member_code, $first_name, $last_name, $mobile, array $input ) {
		$user_id        = absint( $user_id );
		$health_profile = $this->sanitize_health_profile( $input );
		$med_consent    = ! empty( $input['medical_consent'] ) ? 1 : 0;
		$consent_at     = $med_consent ? current_time( 'mysql' ) : null;
		$now            = current_time( 'mysql' );
		$birth_date     = ( isset( $input['birth_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', trim( (string) $input['birth_date'] ) ) )
			? trim( (string) $input['birth_date'] )
			: null;
		$gender         = sanitize_key( (string) ( $input['gender'] ?? 'unspecified' ) );
		$level          = sanitize_key( (string) ( $input['athletic_level'] ?? 'beginner' ) );

		$record = array(
			'user_id'             => $user_id,
			'member_code'         => $member_code,
			'mobile'              => $mobile,
			'mobile_verified'     => 0,
			'sms_opt_in'          => isset( $input['sms_opt_in'] ) ? ( ! empty( $input['sms_opt_in'] ) ? 1 : 0 ) : 1,
			'birth_year'          => absint( $input['birth_year'] ?? 0 ),
			'height_cm'           => isset( $input['height_cm'] ) && '' !== (string) $input['height_cm'] ? number_format( (float) $input['height_cm'], 1, '.', '' ) : null,
			'weight_kg'           => isset( $input['weight_kg'] ) && '' !== (string) $input['weight_kg'] ? number_format( (float) $input['weight_kg'], 1, '.', '' ) : null,
			'primary_sport_id'    => absint( $input['primary_sport_id'] ?? 0 ),
			'coach_user_id'       => 0,
			'emergency_contact'   => InputValidator::sanitize_text( (string) ( $input['emergency_contact'] ?? '' ), 191 ),
			'first_name'          => $first_name,
			'last_name'           => $last_name,
			'national_id'         => InputValidator::sanitize_text( (string) ( $input['national_id'] ?? '' ), 20 ),
			'birth_date'          => $birth_date,
			'gender'              => in_array( $gender, self::ALLOWED_GENDERS, true ) ? $gender : 'unspecified',
			'address'             => InputValidator::sanitize_text( (string) ( $input['address'] ?? '' ), 500 ),
			'athletic_level'      => in_array( $level, self::ALLOWED_LEVELS, true ) ? $level : 'beginner',
			'status'              => 'active',
			'medical_notes'       => InputValidator::sanitize_textarea( (string) ( $input['medical_notes'] ?? '' ), 2000 ),
			'medical_consent'     => $med_consent,
			'medical_consent_at'  => $consent_at,
			'health_profile_json' => (string) wp_json_encode( $health_profile, JSON_UNESCAPED_UNICODE ),
			'profile_completed'   => $this->compute_profile_completed(
				array(
					'first_name' => $first_name,
					'mobile'     => $mobile,
					'birth_date' => $birth_date,
					'birth_year' => absint( $input['birth_year'] ?? 0 ),
				)
			) ? 1 : 0,
			'registered_at'       => $now,
			'created_at'          => $now,
			'updated_at'          => $now,
		);

		$res = $this->repo->insert( $record );
		$this->sync_fallback_usermeta( $user_id, $record );
		if ( '' !== $mobile ) {
			update_user_meta( $user_id, 'billing_phone', $mobile );
		}
		update_user_meta( $user_id, '_notan_member_code', $member_code );
		return $res;
	}

	/**
	 * Keep usermeta fallback synced for extended columns when running on pre-migration 2.0.0 DB.
	 *
	 * @param int                  $user_id WP user ID.
	 * @param array<string, mixed> $fields  Saved values.
	 * @return void
	 */
	private function sync_fallback_usermeta( $user_id, array $fields ) {
		$map = array(
			'birth_date'          => '_notan_birth_date',
			'emergency_contact'   => '_notan_emergency_contact',
			'national_id'         => '_notan_national_id',
			'gender'              => '_notan_gender',
			'address'             => '_notan_address',
			'athletic_level'      => '_notan_athletic_level',
			'status'              => '_notan_athlete_status',
			'avatar_id'           => '_notan_avatar_id',
			'medical_notes'       => '_notan_medical_notes',
			'medical_consent'     => '_notan_medical_consent',
			'medical_consent_at'  => '_notan_medical_consent_at',
			'health_profile_json' => '_notan_health_profile',
			'profile_completed'   => '_notan_profile_completed',
		);
		foreach ( $map as $col => $meta_key ) {
			if ( array_key_exists( $col, $fields ) ) {
				update_user_meta( $user_id, $meta_key, $fields[ $col ] );
			}
		}
	}

	/**
	 * Load decoded structured health profile from DB row or usermeta fallback.
	 *
	 * @param object|null $row     Athlete DB row.
	 * @param int         $user_id WP user ID.
	 * @return array<string, mixed>
	 */
	private function load_health_profile( $row, $user_id ) {
		$raw = '';
		if ( is_object( $row ) && ! empty( $row->health_profile_json ) ) {
			$raw = (string) $row->health_profile_json;
		} else {
			$raw = (string) get_user_meta( $user_id, '_notan_health_profile', true );
		}
		$decoded = '' !== $raw ? json_decode( $raw, true ) : array();
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Sanitize structured athlete health & musculoskeletal intake fields.
	 *
	 * @param array<string, mixed> $data     Incoming payload.
	 * @param array<string, mixed> $existing Existing values to preserve omitted keys.
	 * @return array<string, mixed>
	 */
	private function sanitize_health_profile( array $data, array $existing = array() ) {
		$src = isset( $data['health_profile'] ) && is_array( $data['health_profile'] )
			? array_merge( $data, $data['health_profile'] )
			: $data;

		$keys = array(
			'injuries',
			'musculoskeletal_conditions',
			'joint_issues',
			'spine_back_issues',
			'surgeries',
			'physical_limitations',
			'medical_restrictions',
			'allergies',
			'extra_health_notes',
		);
		$out = $existing;
		if ( array_key_exists( 'has_injury_flag', $src ) ) {
			$out['has_injury_flag'] = ! empty( $src['has_injury_flag'] );
		}
		foreach ( $keys as $k ) {
			if ( array_key_exists( $k, $src ) ) {
				$out[ $k ] = InputValidator::sanitize_textarea( (string) $src[ $k ], 1500 );
			} elseif ( ! isset( $out[ $k ] ) ) {
				$out[ $k ] = '';
			}
		}
		return $out;
	}

	private function has_health_keys_in_payload( array $data ) {
		if ( isset( $data['health_profile'] ) && is_array( $data['health_profile'] ) ) {
			return true;
		}
		foreach ( array( 'has_injury_flag', 'injuries', 'musculoskeletal_conditions', 'joint_issues', 'spine_back_issues', 'surgeries', 'physical_limitations', 'medical_restrictions', 'allergies', 'extra_health_notes' ) as $k ) {
			if ( array_key_exists( $k, $data ) ) {
				return true;
			}
		}
		return false;
	}

	private function compute_profile_completed( array $fields ) {
		return ! empty( $fields['first_name'] ) && ! empty( $fields['mobile'] ) && ( ! empty( $fields['birth_date'] ) || ! empty( $fields['birth_year'] ) );
	}

	private function compute_age( $birth_date, $birth_year ) {
		$now_y = (int) gmdate( 'Y' );
		if ( '' !== $birth_date && preg_match( '/^(\d{4})-\d{2}-\d{2}$/', $birth_date, $m ) ) {
			$y = (int) $m[1];
			// Handle Jalali year vs Gregorian year cleanly.
			if ( $y > 1300 && $y < 1450 ) {
				$cur_j = (int) explode( '/', Notan_Academy_Jalali::format_date( current_time( 'mysql' ) ) )[0];
				return max( 0, $cur_j - $y );
			}
			return max( 0, $now_y - $y );
		}
		if ( $birth_year > 0 ) {
			if ( $birth_year > 1300 && $birth_year < 1450 ) {
				$cur_j = (int) explode( '/', Notan_Academy_Jalali::format_date( current_time( 'mysql' ) ) )[0];
				return max( 0, $cur_j - $birth_year );
			}
			return max( 0, $now_y - $birth_year );
		}
		return 0;
	}
}
