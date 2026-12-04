<?php
/**
 * Notan Academy — Custom Post Type Ownership & Compat Registrar (Phase 6)
 *
 * Ensures academy post types (`trainer`) remain registered inside the plugin even
 * when themes are swapped or stripped of business logic, without breaking existing
 * `trainer` posts when the legacy theme registered it first.
 *
 * @package NotanAcademy\Frontend
 * @since   2.0.0
 */

namespace NotanAcademy\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PostTypeRegistrar {

	/**
	 * Register post types if not already registered.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'init', array( $this, 'register_post_types' ), 12 );
	}

	/**
	 * Register the `trainer` post type owned cleanly by the plugin.
	 *
	 * @return void
	 */
	public function register_post_types() {
		if ( ! post_type_exists( 'trainer' ) ) {
			register_post_type(
				'trainer',
				array(
					'labels'       => array(
						'name'          => __( 'مربیان آکادمی', 'notan-academy' ),
						'singular_name' => __( 'مربی', 'notan-academy' ),
					),
					'public'       => true,
					'show_in_menu' => false, // Managed via Notan Academy admin pages.
					'has_archive'  => false,
					'supports'     => array( 'title', 'editor', 'thumbnail', 'excerpt' ),
					'rewrite'      => array( 'slug' => 'trainer', 'with_front' => false ),
					'show_in_rest' => true,
				)
			);
		}
	}
}
