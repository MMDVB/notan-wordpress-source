<?php
/**
 * Notan Academy — Frontend Shortcodes & Asset Loader
 *
 * Renders modular RTL templates for Login, Registration, Athlete Dashboard,
 * Coach Dashboard, Public Coaches Directory, Public Class Catalog, and Plans.
 *
 * @package NotanAcademy\Frontend
 * @since   2.0.0
 */

namespace NotanAcademy\Frontend;

use NotanAcademy\API\AjaxController;
use NotanAcademy\Core\Container;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ShortcodeController {

	private $container;

	public function __construct( Container $container ) {
		$this->container = $container;
	}

	/**
	 * Register all shortcodes & frontend assets.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );

		add_shortcode( 'notan_login', array( $this, 'render_login' ) );
		add_shortcode( 'notan_register', array( $this, 'render_register' ) );
		add_shortcode( 'notan_password_reset', array( $this, 'render_password_reset' ) );
		add_shortcode( 'notan_athlete_dashboard', array( $this, 'render_athlete_dashboard' ) );
		add_shortcode( 'notan_coach_dashboard', array( $this, 'render_coach_dashboard' ) );
		add_shortcode( 'notan_coaches', array( $this, 'render_coaches' ) );
		add_shortcode( 'notan_classes', array( $this, 'render_classes' ) );
		add_shortcode( 'notan_courses', array( $this, 'render_courses' ) );
		add_shortcode( 'notan_course_detail', array( $this, 'render_course_detail' ) );
		add_shortcode( 'notan_my_courses', array( $this, 'render_my_courses' ) );
		add_shortcode( 'notan_program_detail', array( $this, 'render_classes' ) );
		add_shortcode( 'notan_plans', array( $this, 'render_plans' ) );
		add_shortcode( 'notan_renewal_portal', array( $this, 'render_renewal_portal' ) );
	}

	/**
	 * Register (lazy-enqueue) frontend CSS & JS with localized AJAX endpoint & nonce.
	 *
	 * @return void
	 */
	public function register_assets() {
		$css_path = NOTAN_ACADEMY_PATH . 'assets/css/academy-frontend.css';
		$js_path  = NOTAN_ACADEMY_PATH . 'assets/js/academy-frontend.js';
		wp_register_style(
			'notan-academy-frontend',
			NOTAN_ACADEMY_URL . 'assets/css/academy-frontend.css',
			array(),
			file_exists( $css_path ) ? (string) filemtime( $css_path ) : NOTAN_ACADEMY_VERSION
		);
		wp_register_script(
			'notan-academy-frontend',
			NOTAN_ACADEMY_URL . 'assets/js/academy-frontend.js',
			array(),
			file_exists( $js_path ) ? (string) filemtime( $js_path ) : NOTAN_ACADEMY_VERSION,
			true
		);
		$rep_schemas = array();
		if ( $this->container->has( 'registration_config_service' ) ) {
			$rep_schemas = $this->container->get( 'registration_config_service' )->get_report_schemas();
		}
		wp_localize_script(
			'notan-academy-frontend',
			'NotanAcademyConfig',
			array(
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'restUrl'       => esc_url_raw( rest_url( 'notan-academy/v1/' ) ),
				'nonce'         => wp_create_nonce( AjaxController::NONCE_ACTION ),
				'wpNonce'       => wp_create_nonce( 'wp_rest' ),
				'reportSchemas' => $rep_schemas,
				'i18n'          => array(
					'loading' => __( 'در حال پردازش...', 'notan-academy' ),
					'error'   => __( 'خطایی رخ داد. لطفاً دوباره تلاش کنید.', 'notan-academy' ),
				),
			)
		);
	}

	private function enqueue() {
		if ( ! wp_style_is( 'notan-fonts', 'enqueued' ) ) {
			wp_enqueue_style(
				'notan-academy-fonts',
				NOTAN_ACADEMY_URL . 'assets/css/fonts.css',
				array(),
				NOTAN_ACADEMY_VERSION
			);
		}
		wp_enqueue_style( 'notan-academy-frontend' );
		wp_enqueue_script( 'notan-academy-frontend' );
	}

	private function render_template( $template_name, array $vars = array() ) {
		$this->enqueue();
		$file = NOTAN_ACADEMY_PATH . 'templates/' . $template_name . '.php';
		if ( ! file_exists( $file ) ) {
			return '';
		}
		$container = $this->container; // Available inside templates cleanly.
		extract( $vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
		ob_start();
		include $file;
		return (string) ob_get_clean();
	}

	public function render_login( $atts = array() ) {
		if ( ! is_user_logged_in() && ( ! empty( $_GET['notan_reset'] ) || ( ! empty( $_GET['login'] ) && ! empty( $_GET['key'] ) ) ) ) {
			return $this->render_template( 'auth-password-reset' );
		}
		if ( is_user_logged_in() ) {
			$perms = $this->container->get( 'permissions' );
			if ( $perms->should_route_to_coach_dashboard( null ) ) {
				return $this->render_coach_dashboard();
			}
			return $this->render_athlete_dashboard();
		}
		return $this->render_template( 'auth-login' );
	}

	public function render_register( $atts = array() ) {
		if ( is_user_logged_in() ) {
			$perms = $this->container->get( 'permissions' );
			if ( $perms->should_route_to_coach_dashboard( null ) ) {
				return $this->render_coach_dashboard();
			}
			return $this->render_athlete_dashboard();
		}
		return $this->render_template( 'auth-register' );
	}

	public function render_password_reset( $atts = array() ) {
		return $this->render_template( 'auth-password-reset' );
	}

	public function render_athlete_dashboard( $atts = array() ) {
		if ( ! is_user_logged_in() ) {
			return $this->render_template( 'auth-login' );
		}
		return $this->render_template( 'athlete-dashboard' );
	}

	public function render_coach_dashboard( $atts = array() ) {
		if ( ! is_user_logged_in() ) {
			return $this->render_template( 'auth-login' );
		}
		$perms = $this->container->get( 'permissions' );
		if ( ! $perms->current_user_has_cap( 'notan_view_coach_panel' ) && ! $perms->can_manage_academy( null ) ) {
			return '<div class="notan-fe-alert notan-fe-alert--error" dir="rtl">' . esc_html__( 'شما مجوز دسترسی به پنل مربی را ندارید.', 'notan-academy' ) . '</div>';
		}
		return $this->render_template( 'coach-dashboard' );
	}

	public function render_coaches( $atts = array() ) {
		$atts = shortcode_atts( array( 'limit' => 50, 'compact' => '0' ), (array) $atts, 'notan_coaches' );
		return $this->render_template( 'coaches-directory', array( 'shortcode_atts' => $atts ) );
	}

	public function render_classes( $atts = array() ) {
		$atts = shortcode_atts( array( 'limit' => 50, 'compact' => '0' ), (array) $atts, 'notan_classes' );
		return $this->render_template( 'classes-catalog', array( 'shortcode_atts' => $atts ) );
	}

	public function render_courses( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'category'     => '',
				'course_type'  => '',
				'difficulty'   => '',
				'limit'        => 36,
				'compact'      => '0',
				'show_filters' => '',
			),
			(array) $atts,
			'notan_courses'
		);
		return $this->render_template( 'courses-catalog', array( 'shortcode_atts' => $atts ) );
	}

	public function render_course_detail( $atts = array() ) {
		$atts = shortcode_atts( array( 'id' => 0, 'slug' => '', 'course' => '' ), (array) $atts, 'notan_course_detail' );
		return $this->render_template( 'course-detail', array( 'shortcode_atts' => $atts ) );
	}

	public function render_my_courses( $atts = array() ) {
		if ( ! is_user_logged_in() ) {
			return $this->render_template( 'auth-login' );
		}
		return $this->render_template( 'my-courses' );
	}

	public function render_plans( $atts = array() ) {
		$atts = shortcode_atts( array( 'limit' => 20, 'compact' => '0' ), (array) $atts, 'notan_plans' );
		return $this->render_template( 'plans-catalog', array( 'shortcode_atts' => $atts ) );
	}

	public function render_renewal_portal( $atts = array() ) {
		return $this->render_template( 'renewal-portal' );
	}
}
