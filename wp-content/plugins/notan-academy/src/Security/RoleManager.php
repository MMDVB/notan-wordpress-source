<?php
/**
 * Notan Academy — Seven-Role Capability System
 *
 * Defines and synchronizes the 7 canonical Notan Academy roles and granular capabilities:
 * 1. administrator           — Full WordPress + Academy control
 * 2. notan_academy_manager   — Academy operations without unrestricted WP admin/plugin/security privileges
 * 3. notan_coach             — Scoped to assigned classes, athletes, training plans, and attendance
 * 4. notan_athlete           — Scoped to self profile, classes, programs, and weekly reports
 * 5. notan_reception         — Athlete onboarding, enrollment support, and attendance desk
 * 6. notan_financial_manager — Subscriptions, payments, refunds, and financial reports (no security/user escalation)
 * 7. notan_content_manager   — Sports, public class content, and training templates (no finance/medical/user admin)
 *
 * Strictly preserves existing user roles; never invokes set_role() on any user.
 *
 * @package NotanAcademy\Security
 * @since   1.1.0
 */

namespace NotanAcademy\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RoleManager {

	const ROLE_ADMINISTRATOR     = 'administrator';
	const ROLE_ACADEMY_MANAGER   = 'notan_academy_manager';
	const ROLE_COACH             = 'notan_coach';
	const ROLE_ATHLETE           = 'notan_athlete';
	const ROLE_RECEPTION         = 'notan_reception';
	const ROLE_FINANCIAL_MANAGER = 'notan_financial_manager';
	const ROLE_CONTENT_MANAGER   = 'notan_content_manager';

	/**
	 * Backward-compatible constant aliases mapped to canonical academy manager role.
	 */
	const ROLE_MANAGER              = self::ROLE_ACADEMY_MANAGER;
	const ROLE_SUBSCRIPTION_MANAGER = self::ROLE_ACADEMY_MANAGER;

	/**
	 * All 7 canonical role slugs managed by the platform.
	 *
	 * @return string[]
	 */
	public static function get_all_role_slugs() {
		return array(
			self::ROLE_ADMINISTRATOR,
			self::ROLE_ACADEMY_MANAGER,
			self::ROLE_COACH,
			self::ROLE_ATHLETE,
			self::ROLE_RECEPTION,
			self::ROLE_FINANCIAL_MANAGER,
			self::ROLE_CONTENT_MANAGER,
		);
	}

	/**
	 * Explicit capabilities granted to Athletes (`notan_athlete`).
	 *
	 * @return array<string, bool>
	 */
	public static function get_athlete_capabilities() {
		return array(
			'read'                       => true,
			'notan_view_athlete_panel'   => true,
			'notan_submit_weekly_report' => true,
			'notan_log_session_progress' => true,
			'notan_view_own_classes'     => true,
			'notan_view_own_finance'     => true,
		);
	}

	/**
	 * Explicit capabilities granted to Coaches (`notan_coach`).
	 *
	 * @return array<string, bool>
	 */
	public static function get_coach_capabilities() {
		return array(
			'read'                           => true,
			'upload_files'                   => true,
			'notan_view_coach_panel'         => true,
			'notan_manage_assigned_athletes' => true,
			'notan_manage_training_plans'    => true,
			'notan_manage_class_attendance'  => true,
			'notan_reply_weekly_reports'     => true,
			'notan_manage_own_availability'  => true,
		);
	}

	/**
	 * Explicit capabilities granted to Reception / Support Staff (`notan_reception`).
	 *
	 * @return array<string, bool>
	 */
	public static function get_reception_capabilities() {
		return array(
			'read'                          => true,
			'notan_access_reception_desk'   => true,
			'notan_view_athletes_basic'     => true,
			'notan_create_athletes'         => true,
			'notan_edit_athletes_basic'     => true,
			'notan_view_classes'            => true,
			'notan_manage_enrollments'      => true,
			'notan_manage_class_attendance' => true,
		);
	}

	/**
	 * Explicit capabilities granted to Financial Managers (`notan_financial_manager`).
	 *
	 * @return array<string, bool>
	 */
	public static function get_financial_manager_capabilities() {
		return array(
			'read'                           => true,
			'notan_view_athletes_basic'      => true,
			'notan_manage_subscriptions'     => true,
			'notan_manage_payments'          => true,
			'notan_process_refunds'          => true,
			'notan_view_financial_reports'   => true,
			'notan_export_financial_reports' => true,
		);
	}

	/**
	 * Explicit capabilities granted to Content Managers (`notan_content_manager`).
	 *
	 * @return array<string, bool>
	 */
	public static function get_content_manager_capabilities() {
		return array(
			'read'                           => true,
			'upload_files'                   => true,
			'notan_view_classes'             => true,
			'notan_manage_sports'            => true,
			'notan_manage_classes'           => true,
			'notan_manage_training_templates' => true,
			'notan_edit_coach_public_bios'   => true,
		);
	}

	/**
	 * Explicit capabilities granted to Academy Managers (`notan_academy_manager`).
	 * Intentionally excludes unrestricted WP admin capabilities (`manage_options`, `activate_plugins`, `promote_users`, etc.).
	 *
	 * @return array<string, bool>
	 */
	public static function get_academy_manager_capabilities() {
		return array_merge(
			self::get_coach_capabilities(),
			self::get_reception_capabilities(),
			self::get_content_manager_capabilities(),
			array(
				'notan_manage_academy'           => true,
				'notan_manage_all_athletes'      => true,
				'notan_manage_coaches'           => true,
				'notan_manage_medical_notes'     => true,
				'notan_manage_sms'               => true,
				'notan_view_operational_reports' => true,
				'notan_view_audit_logs'          => true,
				'notan_manage_subscriptions'     => true,
			)
		);
	}

	/**
	 * Full academy capabilities granted to WordPress Administrators (`administrator`).
	 *
	 * @return array<string, bool>
	 */
	public static function get_admin_capabilities() {
		return array_merge(
			self::get_athlete_capabilities(),
			self::get_academy_manager_capabilities(),
			self::get_financial_manager_capabilities(),
			array(
				'notan_run_migrations'  => true,
				'notan_manage_security' => true,
				'notan_manage_roles'    => true,
			)
		);
	}

	/**
	 * Global list of sensitive/privileged capabilities used to enforce strict denial per non-admin role.
	 *
	 * @return string[]
	 */
	public static function get_restricted_privilege_caps() {
		return array(
			'manage_options',
			'manage_woocommerce',
			'view_woocommerce_reports',
			'edit_shop_orders',
			'read_private_shop_orders',
			'activate_plugins',
			'install_plugins',
			'edit_themes',
			'edit_users',
			'delete_users',
			'create_users',
			'promote_users',
			'notan_run_migrations',
			'notan_manage_security',
			'notan_manage_roles',
		);
	}

	/**
	 * Role definitions metadata for UI and registration.
	 *
	 * @return array<string, array{label: string, caps: array<string, bool>, denied: string[]}>
	 */
	public static function get_role_definitions() {
		$base_restricted = self::get_restricted_privilege_caps();

		return array(
			self::ROLE_ATHLETE           => array(
				'label'  => __( 'ورزشکار نوتان', 'notan-academy' ),
				'caps'   => self::get_athlete_capabilities(),
				'denied' => array_merge(
					$base_restricted,
					array(
						'notan_manage_academy',
						'notan_manage_class_attendance',
						'notan_manage_subscriptions',
						'notan_manage_payments',
						'notan_manage_sms',
						'notan_view_audit_logs',
					)
				),
			),
			self::ROLE_COACH             => array(
				'label'  => __( 'مربی نوتان', 'notan-academy' ),
				'caps'   => self::get_coach_capabilities(),
				'denied' => array_merge(
					$base_restricted,
					array(
						'notan_manage_academy',
						'notan_manage_all_athletes',
						'notan_manage_subscriptions',
						'notan_manage_payments',
						'notan_process_refunds',
						'notan_view_financial_reports',
						'notan_manage_sms',
						'notan_view_audit_logs',
					)
				),
			),
			self::ROLE_RECEPTION         => array(
				'label'  => __( 'پذیرش و پشتیبانی نوتان', 'notan-academy' ),
				'caps'   => self::get_reception_capabilities(),
				'denied' => array_merge(
					$base_restricted,
					array(
						'notan_manage_academy',
						'notan_manage_payments',
						'notan_process_refunds',
						'notan_view_financial_reports',
						'notan_manage_medical_notes',
						'notan_manage_sms',
						'notan_view_audit_logs',
					)
				),
			),
			self::ROLE_FINANCIAL_MANAGER => array(
				'label'  => __( 'مدیر مالی نوتان', 'notan-academy' ),
				'caps'   => self::get_financial_manager_capabilities(),
				'denied' => array_merge(
					$base_restricted,
					array(
						'notan_manage_academy',
						'notan_manage_sms',
						'notan_manage_medical_notes',
						'notan_manage_training_plans',
						'notan_manage_class_attendance',
						'notan_view_audit_logs',
					)
				),
			),
			self::ROLE_CONTENT_MANAGER   => array(
				'label'  => __( 'مدیر محتوای نوتان', 'notan-academy' ),
				'caps'   => self::get_content_manager_capabilities(),
				'denied' => array_merge(
					$base_restricted,
					array(
						'notan_manage_academy',
						'notan_manage_all_athletes',
						'notan_manage_subscriptions',
						'notan_manage_payments',
						'notan_process_refunds',
						'notan_view_financial_reports',
						'notan_manage_medical_notes',
						'notan_manage_sms',
						'notan_view_audit_logs',
					)
				),
			),
			self::ROLE_ACADEMY_MANAGER   => array(
				'label'  => __( 'مدیر آکادمی نوتان', 'notan-academy' ),
				'caps'   => self::get_academy_manager_capabilities(),
				'denied' => $base_restricted,
			),
		);
	}

	/**
	 * Register or synchronize all 7 roles & capabilities in WordPress (idempotent).
	 * Only modifies WP_Role capability definitions; never alters existing users' assigned roles.
	 *
	 * @return void
	 */
	public static function register_roles_and_caps() {
		foreach ( self::get_role_definitions() as $slug => $def ) {
			$role = get_role( $slug );
			if ( ! $role ) {
				add_role( $slug, $def['label'], $def['caps'] );
				$role = get_role( $slug );
			}

			if ( $role ) {
				foreach ( $def['caps'] as $cap => $grant ) {
					$role->add_cap( $cap, (bool) $grant );
				}
				foreach ( $def['denied'] as $rcap ) {
					if ( ! isset( $def['caps'][ $rcap ] ) && $role->has_cap( $rcap ) ) {
						$role->remove_cap( $rcap );
					}
				}
			}
		}

		$admin_role = get_role( self::ROLE_ADMINISTRATOR );
		if ( $admin_role ) {
			foreach ( self::get_admin_capabilities() as $cap => $grant ) {
				$admin_role->add_cap( $cap, (bool) $grant );
			}
		}
	}

	/**
	 * Verify whether a role definition is properly configured and isolated.
	 * For `administrator`, verifies core WordPress admin and academy admin capabilities remain intact.
	 * For the 6 non-admin academy roles, verifies all restricted/denied capabilities remain absent.
	 *
	 * @param string $role_slug Role slug.
	 * @return bool
	 */
	public static function is_role_properly_isolated( $role_slug ) {
		if ( self::ROLE_ADMINISTRATOR === $role_slug ) {
			$admin_role = get_role( self::ROLE_ADMINISTRATOR );
			if ( ! $admin_role || ! $admin_role->has_cap( 'manage_options' ) ) {
				return false;
			}
			foreach ( self::get_admin_capabilities() as $cap => $grant ) {
				if ( $grant && ! $admin_role->has_cap( $cap ) ) {
					return false;
				}
			}
			return true;
		}

		$defs = self::get_role_definitions();
		if ( ! isset( $defs[ $role_slug ] ) ) {
			return false;
		}
		$role = get_role( $role_slug );
		if ( ! $role ) {
			return false;
		}
		foreach ( $defs[ $role_slug ]['denied'] as $denied_cap ) {
			if ( $role->has_cap( $denied_cap ) ) {
				return false;
			}
		}
		return true;
	}
}
