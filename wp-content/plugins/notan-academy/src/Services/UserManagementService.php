<?php
/**
 * Notan Academy — Admin User & Role Management Service (Phase 2)
 *
 * Enforces PermissionService::can_assign_role() anti-escalation checks,
 * preserves multi-role WordPress assignments (never uses set_role()),
 * and records every change in AuditLogger.
 *
 * @package NotanAcademy\Services
 * @since   2.0.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\PermissionService;
use NotanAcademy\Security\RoleManager;
use Notan_Academy_Roles;
use WP_Error;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UserManagementService {

	private $permissions;
	private $audit;

	public function __construct( PermissionService $permissions, AuditLogger $audit ) {
		$this->permissions = $permissions;
		$this->audit       = $audit;
	}

	/**
	 * Grant an academy role cleanly without overwriting existing user roles.
	 *
	 * @param int    $target_user_id Target WP user ID.
	 * @param string $role_slug      Role slug.
	 * @return true|WP_Error
	 */
	public function assign_role_to_user( $target_user_id, $role_slug ) {
		$actor_id       = get_current_user_id();
		$target_user_id = absint( $target_user_id );
		$role_slug      = sanitize_key( (string) $role_slug );

		if ( ! $this->permissions->can_assign_role( $actor_id, $role_slug ) ) {
			return new WP_Error(
				'notan_forbidden',
				__( 'شما مجوز تخصیص این نقش کاربری را ندارید.', 'notan-academy' ),
				array(
					'status' => 403,
					'reason' => 'role_escalation_blocked',
				)
			);
		}

		$user = get_userdata( $target_user_id );
		if ( ! ( $user instanceof WP_User ) ) {
			return new WP_Error( 'user_not_found', __( 'کاربر مورد نظر یافت نشد.', 'notan-academy' ), array( 'status' => 404 ) );
		}

		Notan_Academy_Roles::register_roles_and_caps();
		if ( ! in_array( $role_slug, (array) $user->roles, true ) ) {
			$user->add_role( $role_slug );
		}

		if (
			RoleManager::ROLE_COACH === $role_slug
			&& ! user_can( $user->ID, 'manage_options' )
			&& ! user_can( $user->ID, 'notan_manage_academy' )
			&& in_array( RoleManager::ROLE_ATHLETE, (array) $user->roles, true )
		) {
			$user->remove_role( RoleManager::ROLE_ATHLETE );
		}

		$this->audit->log(
			'user_role_assigned',
			'user',
			$target_user_id,
			array( 'role' => $role_slug ),
			$actor_id,
			'notice'
		);

		return true;
	}

	/**
	 * Revoke an academy role safely (refuses removing administrator or self-demotion).
	 *
	 * @param int    $target_user_id Target WP user ID.
	 * @param string $role_slug      Role slug.
	 * @return true|WP_Error
	 */
	public function revoke_role_from_user( $target_user_id, $role_slug ) {
		$actor_id       = get_current_user_id();
		$target_user_id = absint( $target_user_id );
		$role_slug      = sanitize_key( (string) $role_slug );

		if ( RoleManager::ROLE_ADMINISTRATOR === $role_slug && $actor_id === $target_user_id ) {
			return new WP_Error( 'self_demotion_blocked', __( 'امکان حذف نقش مدیر کل از حساب خودتان وجود ندارد.', 'notan-academy' ) );
		}

		if ( ! $this->permissions->can_assign_role( $actor_id, $role_slug ) ) {
			return new WP_Error(
				'notan_forbidden',
				__( 'شما مجوز لغو این نقش کاربری را ندارید.', 'notan-academy' ),
				array(
					'status' => 403,
					'reason' => 'role_escalation_blocked',
				)
			);
		}

		$user = get_userdata( $target_user_id );
		if ( ! ( $user instanceof WP_User ) ) {
			return new WP_Error( 'user_not_found', __( 'کاربر یافت نشد.', 'notan-academy' ) );
		}

		if ( method_exists( $user, 'remove_role' ) ) {
			$user->remove_role( $role_slug );
		}

		$this->audit->log( 'user_role_revoked', 'user', $target_user_id, array( 'role' => $role_slug ), $actor_id, 'notice' );
		return true;
	}

	/**
	 * Suspend or reactivate an academy user account without deleting WordPress records.
	 *
	 * @param int  $target_user_id Target WP user ID.
	 * @param bool $suspended      True to suspend, false to reactivate.
	 * @return true|WP_Error
	 */
	public function set_account_suspension( $target_user_id, $suspended ) {
		$actor_id       = get_current_user_id();
		$target_user_id = absint( $target_user_id );

		if ( $actor_id === $target_user_id && $suspended ) {
			return new WP_Error( 'cannot_suspend_self', __( 'امکان تعلیق حساب کاربری خودتان وجود ندارد.', 'notan-academy' ) );
		}

		if ( ! $this->permissions->has_cap( $actor_id, 'notan_manage_roles' ) && ! $this->permissions->has_cap( $actor_id, 'manage_options' ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز تعلیق یا فعال‌سازی حساب‌های کاربری را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		update_user_meta( $target_user_id, '_notan_account_suspended', $suspended ? 'yes' : 'no' );
		$this->audit->log(
			$suspended ? 'user_suspended' : 'user_reactivated',
			'user',
			$target_user_id,
			array(),
			$actor_id,
			'warning'
		);

		return true;
	}
}
