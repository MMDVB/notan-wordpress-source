<?php
/**
 * Unit Tests: PSR-4 Autoloader & Core DI Container
 *
 * @package NotanAcademy\Tests
 */

use NotanAcademy\Core\Autoloader;
use NotanAcademy\Core\Container;
use PHPUnit\Framework\TestCase;

class AutoloaderAndContainerTest extends TestCase {

	public function test_autoloader_is_registered_and_resolves_psr4_classes() {
		$this->assertTrue( Autoloader::is_registered() );
		$this->assertTrue( class_exists( Container::class ) );
		$this->assertTrue( class_exists( \NotanAcademy\Security\PermissionService::class ) );
		$this->assertTrue( class_exists( \NotanAcademy\Database\TransactionManager::class ) );
	}

	public function test_container_singleton_returns_same_instance() {
		$c = new Container();
		$c->singleton(
			'obj',
			static function () {
				return new stdClass();
			}
		);

		$a = $c->get( 'obj' );
		$b = $c->get( 'obj' );
		$this->assertSame( $a, $b );
	}

	public function test_container_detects_circular_dependencies() {
		$c = new Container();
		$c->singleton(
			'a',
			static function ( Container $container ) {
				return $container->get( 'b' );
			}
		);
		$c->singleton(
			'b',
			static function ( Container $container ) {
				return $container->get( 'a' );
			}
		);

		$this->expectException( RuntimeException::class );
		$c->get( 'a' );
	}
}
