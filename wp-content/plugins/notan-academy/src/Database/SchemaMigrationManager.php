<?php
/**
 * Notan Academy — Versioned Schema Migration Registry & Gated Runner
 *
 * Ensures additive schema migrations are registered, inspectable via Dry Run,
 * captured in pre/post snapshots, and NEVER executed automatically during activation
 * or page requests without explicit administrator approval.
 *
 * @package NotanAcademy\Database
 * @since   1.1.0
 */

namespace NotanAcademy\Database;

use NotanAcademy\Database\Migrations\Migration210AuditLogs;
use NotanAcademy\Database\Migrations\Migration220PeopleAndSports;
use NotanAcademy\Database\Migrations\Migration230ClassesAndTraining;
use NotanAcademy\Database\Migrations\Migration240SubscriptionsAndFinance;
use NotanAcademy\Database\Migrations\Migration250Notifications;
use NotanAcademy\Database\Migrations\Migration260Ecosystem;
use NotanAcademy\Database\Migrations\Migration300NativeCourses;
use NotanAcademy\Security\AuditLogger;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SchemaMigrationManager {

	/**
	 * Ordered list of registered additive migrations keyed by version.
	 *
	 * @var array<string, SchemaMigrationInterface>
	 */
	private $migrations = array();

	/**
	 * Optional audit logger.
	 *
	 * @var AuditLogger|null
	 */
	private $audit_logger;

	/**
	 * Constructor.
	 *
	 * @param AuditLogger|null $audit_logger Optional audit logger.
	 */
	public function __construct( $audit_logger = null ) {
		$this->audit_logger = ( $audit_logger instanceof AuditLogger ) ? $audit_logger : null;
		$this->register( new Migration210AuditLogs() );
		$this->register( new Migration220PeopleAndSports() );
		$this->register( new Migration230ClassesAndTraining() );
		$this->register( new Migration240SubscriptionsAndFinance() );
		$this->register( new Migration250Notifications() );
		$this->register( new Migration260Ecosystem() );
		$this->register( new Migration300NativeCourses() );
	}

	/**
	 * Register a schema migration instance.
	 *
	 * @param SchemaMigrationInterface $migration Migration definition.
	 * @return void
	 */
	public function register( SchemaMigrationInterface $migration ) {
		$this->migrations[ $migration->get_version() ] = $migration;
	}

	/**
	 * Get all registered migrations.
	 *
	 * @return array<string, SchemaMigrationInterface>
	 */
	public function get_migrations() {
		return $this->migrations;
	}

	/**
	 * Get all migrations that have not yet been applied to the active database.
	 *
	 * @return array<string, SchemaMigrationInterface>
	 */
	public function get_pending_migrations() {
		$pending = array();
		foreach ( $this->migrations as $version => $migration ) {
			if ( ! $migration->is_applied() ) {
				$pending[ $version ] = $migration;
			}
		}
		return $pending;
	}

	/**
	 * Return read-only Dry Run reports for all registered additive migrations.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function dry_run_all() {
		$reports = array();
		foreach ( $this->migrations as $version => $migration ) {
			$reports[ $version ] = $migration->dry_run();
		}
		return $reports;
	}

	/**
	 * Execute a single prepared migration ONLY when explicitly confirmed.
	 *
	 * @param string $version   Target schema version (e.g. '2.1.0').
	 * @param bool   $confirmed Must be strictly true.
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute( $version, $confirmed = false ) {
		$version = (string) $version;
		if ( ! isset( $this->migrations[ $version ] ) ) {
			return new WP_Error( 'unknown_schema_migration', __( 'نسخه مهاجرت دیتابیس مورد نظر یافت نشد.', 'notan-academy' ) );
		}

		if ( true !== $confirmed ) {
			return new WP_Error( 'schema_confirmation_required', __( 'تأیید صریح مدیر کل برای اجرای تغییر دیتابیس الزامی است.', 'notan-academy' ) );
		}

		$migration    = $this->migrations[ $version ];
		$pre_snapshot = MigrationSnapshot::capture( 'pre_schema_' . $version, false );
		$result       = $migration->up( true );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( empty( $result['applied'] ) ) {
			return new WP_Error(
				'schema_migration_verification_failed',
				__( 'تغییر ساختار دیتابیس اعمال و تأیید نشد.', 'notan-academy' )
			);
		}

		$post_snapshot = MigrationSnapshot::capture( 'post_schema_' . $version, true );

		if ( $this->audit_logger ) {
			$this->audit_logger->reset_cache();
			$this->audit_logger->log(
				'schema_migration_executed',
				'database_schema',
				$version,
				array(
					'version'     => $version,
					'applied'     => ! empty( $result['applied'] ),
					'tables'      => $migration->get_affected_tables(),
					'pre_tables'  => count( $pre_snapshot['tables'] ),
					'post_tables' => count( $post_snapshot['tables'] ),
				),
				null,
				'notice'
			);
		}

		$result['pre_snapshot']  = $pre_snapshot;
		$result['post_snapshot'] = $post_snapshot;
		return $result;
	}
}
