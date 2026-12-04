<?php
/**
 * Notan Academy — Core Service Container
 *
 * Lightweight dependency injection container with singleton/factory bindings,
 * explicit instance registration, and circular dependency protection.
 * Compatible with PHP 8.0+ (explicit property declarations).
 *
 * @package NotanAcademy\Core
 * @since   1.1.0
 */

namespace NotanAcademy\Core;

use RuntimeException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Container {

	/**
	 * Registered bindings.
	 *
	 * @var array<string, array{concrete: callable|object, shared: bool}>
	 */
	private $bindings = array();

	/**
	 * Resolved singleton instances.
	 *
	 * @var array<string, object>
	 */
	private $instances = array();

	/**
	 * Active resolution stack for circular dependency detection.
	 *
	 * @var array<string, bool>
	 */
	private $resolving = array();

	/**
	 * Register a shared singleton service factory or object.
	 *
	 * @param string          $id       Service identifier.
	 * @param callable|object $concrete Factory callable or pre-built object.
	 * @return void
	 */
	public function singleton( $id, $concrete ) {
		$id = (string) $id;
		if ( is_object( $concrete ) && ! ( $concrete instanceof \Closure ) && ! is_callable( $concrete ) ) {
			$this->instances[ $id ] = $concrete;
			$this->bindings[ $id ]  = array(
				'concrete' => $concrete,
				'shared'   => true,
			);
			return;
		}

		unset( $this->instances[ $id ] );
		$this->bindings[ $id ] = array(
			'concrete' => $concrete,
			'shared'   => true,
		);
	}

	/**
	 * Register a transient (non-shared) service factory.
	 *
	 * @param string   $id      Service identifier.
	 * @param callable $factory Factory callable receiving the container.
	 * @return void
	 */
	public function bind( $id, callable $factory ) {
		$id = (string) $id;
		unset( $this->instances[ $id ] );
		$this->bindings[ $id ] = array(
			'concrete' => $factory,
			'shared'   => false,
		);
	}

	/**
	 * Register an already-instantiated object directly as a singleton.
	 *
	 * @param string $id       Service identifier.
	 * @param object $instance Service instance.
	 * @return object
	 */
	public function instance( $id, $instance ) {
		$id                    = (string) $id;
		$this->instances[ $id ] = $instance;
		$this->bindings[ $id ]  = array(
			'concrete' => $instance,
			'shared'   => true,
		);
		return $instance;
	}

	/**
	 * Determine whether a service ID is registered.
	 *
	 * @param string $id Service identifier.
	 * @return bool
	 */
	public function has( $id ) {
		$id = (string) $id;
		return isset( $this->instances[ $id ] ) || isset( $this->bindings[ $id ] );
	}

	/**
	 * Resolve a service from the container.
	 *
	 * @param string $id Service identifier.
	 * @return mixed
	 * @throws RuntimeException When service is unregistered or circular dependency occurs.
	 */
	public function get( $id ) {
		$id = (string) $id;

		if ( isset( $this->instances[ $id ] ) ) {
			return $this->instances[ $id ];
		}

		if ( ! isset( $this->bindings[ $id ] ) ) {
			throw new RuntimeException( sprintf( 'Notan Academy service "%s" is not registered in the container.', $id ) );
		}

		if ( isset( $this->resolving[ $id ] ) ) {
			throw new RuntimeException( sprintf( 'Circular dependency detected while resolving Notan Academy service "%s".', $id ) );
		}

		$this->resolving[ $id ] = true;
		try {
			$binding  = $this->bindings[ $id ];
			$concrete = $binding['concrete'];
			$resolved = is_callable( $concrete ) ? call_user_func( $concrete, $this ) : $concrete;

			if ( ! empty( $binding['shared'] ) && is_object( $resolved ) ) {
				$this->instances[ $id ] = $resolved;
			}

			return $resolved;
		} finally {
			unset( $this->resolving[ $id ] );
		}
	}

	/**
	 * Return all registered service keys (for diagnostics).
	 *
	 * @return string[]
	 */
	public function keys() {
		return array_values( array_unique( array_merge( array_keys( $this->bindings ), array_keys( $this->instances ) ) ) );
	}
}
