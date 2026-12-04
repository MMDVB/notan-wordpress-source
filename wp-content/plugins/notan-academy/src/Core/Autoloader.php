<?php
/**
 * Notan Academy — Backward-Compatible PSR-4 Autoloader
 *
 * Maps the `NotanAcademy\` namespace cleanly to `src/` while maintaining a
 * legacy classmap fallback for `Notan_Academy_*` procedural-named classes.
 * Guarded against duplicate autoloader registration and missing files.
 *
 * @package NotanAcademy\Core
 * @since   1.1.0
 */

namespace NotanAcademy\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Autoloader {

	/**
	 * Namespace prefix mapped to src/.
	 */
	const NAMESPACE_PREFIX = 'NotanAcademy\\';

	/**
	 * Whether the autoloader has already been registered.
	 *
	 * @var bool
	 */
	private static $registered = false;

	/**
	 * Base directory for PSR-4 classes.
	 *
	 * @var string
	 */
	private static $base_dir = '';

	/**
	 * Optional legacy class map (absolute paths relative to plugin root).
	 *
	 * @var array<string, string>
	 */
	private static $legacy_classmap = array(
		'Notan_Academy_Jalali'                 => 'includes/helpers/class-jalali.php',
		'Notan_Academy_Schema'                 => 'includes/database/class-schema.php',
		'Notan_Academy_Roles'                  => 'includes/class-roles.php',
		'Notan_Academy_Migrator'               => 'includes/database/class-migrator.php',
		'Notan_Academy_Coach_Linker'           => 'includes/class-coach-linker.php',
		'Notan_Academy_SMS_Provider_Interface' => 'includes/sms/interface-sms-provider.php',
		'Notan_Academy_SMS_Null_Log_Provider'  => 'includes/sms/providers/class-null-log-provider.php',
		'Notan_Academy_SMS_Manager'            => 'includes/sms/class-sms-manager.php',
		'Notan_Academy_Theme_Compat'           => 'includes/class-theme-compat.php',
		'Notan_Academy_Activator'              => 'includes/class-activator.php',
		'Notan_Academy_System_Admin'           => 'includes/admin/class-system-admin.php',
		'Notan_Academy_Plugin'                 => 'includes/class-plugin.php',
	);

	/**
	 * Register the SPL autoloader safely (idempotent).
	 *
	 * @param string $plugin_path Absolute plugin root path with trailing slash.
	 * @return void
	 */
	public static function register( $plugin_path ) {
		if ( self::$registered ) {
			return;
		}

		self::$base_dir = rtrim( (string) $plugin_path, '/\\' ) . DIRECTORY_SEPARATOR;

		spl_autoload_register( array( __CLASS__, 'autoload' ), true, false );
		self::$registered = true;
	}

	/**
	 * Resolve PSR-4 classes under `NotanAcademy\` and legacy `Notan_Academy_*` classes.
	 *
	 * @param string $class_name Fully-qualified class name.
	 * @return void
	 */
	public static function autoload( $class_name ) {
		if ( class_exists( $class_name, false ) || interface_exists( $class_name, false ) || trait_exists( $class_name, false ) ) {
			return;
		}

		if ( isset( self::$legacy_classmap[ $class_name ] ) ) {
			$legacy_file = self::$base_dir . str_replace( '/', DIRECTORY_SEPARATOR, self::$legacy_classmap[ $class_name ] );
			if ( is_readable( $legacy_file ) ) {
				require_once $legacy_file;
			}
			return;
		}

		$prefix_len = strlen( self::NAMESPACE_PREFIX );
		if ( 0 !== strncmp( $class_name, self::NAMESPACE_PREFIX, $prefix_len ) ) {
			return;
		}

		$relative_class = substr( $class_name, $prefix_len );
		if ( false === $relative_class || '' === $relative_class ) {
			return;
		}

		// Reject path traversal characters just in case.
		if ( false !== strpos( $relative_class, '..' ) ) {
			return;
		}

		$file = self::$base_dir . 'src' . DIRECTORY_SEPARATOR . str_replace( '\\', DIRECTORY_SEPARATOR, $relative_class ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}

	/**
	 * Check whether the autoloader is currently registered.
	 *
	 * @return bool
	 */
	public static function is_registered() {
		return self::$registered;
	}
}
