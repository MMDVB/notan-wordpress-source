<?php
/**
 * Notan Academy — Versioned Schema Migration Contract
 *
 * All schema upgrades beyond the baseline 16 tables must implement this interface,
 * provide a non-destructive Dry Run inspection report, document rollback SQL, and
 * refuse execution unless explicitly confirmed by an authorized administrator.
 *
 * @package NotanAcademy\Database
 * @since   1.1.0
 */

namespace NotanAcademy\Database;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface SchemaMigrationInterface {

	/**
	 * Target schema version (e.g. '2.1.0').
	 *
	 * @return string
	 */
	public function get_version();

	/**
	 * Short human-readable Persian/English title.
	 *
	 * @return string
	 */
	public function get_title();

	/**
	 * Detailed impact summary.
	 *
	 * @return string
	 */
	public function get_description();

	/**
	 * Exact table(s) affected.
	 *
	 * @return string[]
	 */
	public function get_affected_tables();

	/**
	 * Return exact CREATE/ALTER SQL statement for inspection & dbDelta.
	 *
	 * @param string $charset_collate Database charset & collation string.
	 * @return string
	 */
	public function get_sql( $charset_collate );

	/**
	 * Return conservative manual rollback SQL (not auto-executed).
	 *
	 * @return string
	 */
	public function get_rollback_sql();

	/**
	 * Whether this migration has already been applied to the current database.
	 *
	 * @return bool
	 */
	public function is_applied();

	/**
	 * Perform a strictly read-only Dry Run inspection without altering the database.
	 *
	 * @return array<string, mixed>
	 */
	public function dry_run();

	/**
	 * Execute the additive schema migration strictly behind explicit confirmation.
	 *
	 * @param bool $confirmed Must be strictly true.
	 * @return array<string, mixed>|WP_Error
	 */
	public function up( $confirmed = false );
}
