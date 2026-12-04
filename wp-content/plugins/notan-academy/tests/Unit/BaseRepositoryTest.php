<?php
/**
 * Unit Tests: BaseRepository SQL Preparation with NULL-only vs Parameterized Filters
 *
 * @package NotanAcademy\Tests
 */

use NotanAcademy\Database\BaseRepository;
use PHPUnit\Framework\TestCase;

class BaseRepositoryTest extends TestCase {

	private function create_repo() {
		return new class extends BaseRepository {
			protected function get_table_suffix() {
				return 'athletes';
			}

			protected function get_column_formats() {
				return array(
					'user_id'    => '%d',
					'status'     => '%s',
					'deleted_at' => '%s',
				);
			}
		};
	}

	protected function setUp(): void {
		global $wpdb;
		$wpdb->existing_tables = array( 'wp_notan_athletes' );
		$wpdb->reset_spy();
		BaseRepository::flush_table_cache();
	}

	protected function tearDown(): void {
		global $wpdb;
		$wpdb->existing_tables = array();
		$wpdb->reset_spy();
		BaseRepository::flush_table_cache();
	}

	public function test_null_only_where_skips_wpdb_prepare_while_parameterized_where_uses_prepare() {
		global $wpdb;

		$repo = $this->create_repo();
		// Prime table_exists() and get_existing_columns() caches first so spy only reflects query execution.
		$this->assertTrue( $repo->table_exists() );
		$this->assertSame( array(), $repo->get_existing_columns() );
		$wpdb->reset_spy();

		$repo->find_one_by( array( 'deleted_at' => null ) );
		$repo->count( array( 'deleted_at' => null ) );

		$this->assertCount( 0, $wpdb->prepare_calls, 'NULL-only queries must not pass empty values to $wpdb->prepare()' );
		$this->assertSame(
			array(
				'SELECT * FROM wp_notan_athletes WHERE deleted_at IS NULL LIMIT 1',
				'SELECT COUNT(*) FROM wp_notan_athletes WHERE deleted_at IS NULL',
			),
			$wpdb->queries
		);

		$wpdb->reset_spy();
		$repo->find_one_by(
			array(
				'status'     => 'active',
				'deleted_at' => null,
			)
		);
		$repo->count( array( 'status' => 'active' ) );

		$this->assertCount( 2, $wpdb->prepare_calls, 'Parameterized filters must invoke $wpdb->prepare()' );
		$this->assertSame( "SELECT * FROM wp_notan_athletes WHERE status = 'active' AND deleted_at IS NULL LIMIT 1", $wpdb->queries[0] );
		$this->assertSame( "SELECT COUNT(*) FROM wp_notan_athletes WHERE status = 'active'", $wpdb->queries[1] );

		// Refreshing columns runs SHOW COLUMNS once and omits columns absent from physical table.
		$wpdb->reset_spy();
		$wpdb->query_col_handler = static function () {
			return array( 'id', 'user_id', 'status' );
		};
		$this->assertSame( array( 'id', 'user_id', 'status' ), $repo->get_existing_columns( true ) );
		$this->assertStringStartsWith( 'SHOW COLUMNS FROM wp_notan_athletes', $wpdb->queries[1] );
		$this->assertTrue( $repo->has_column( 'status' ) );
		$this->assertFalse( $repo->has_column( 'deleted_at' ) );
	}
}
