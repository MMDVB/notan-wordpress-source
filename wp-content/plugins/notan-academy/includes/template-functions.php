<?php
/**
 * Notan Academy — Public Theme Integration & Template API (Phase 6)
 *
 * Clean presentation helpers allowing the `notan` theme (or any theme) to display
 * academy coaches, classes, plans, and dashboards without owning business logic,
 * database queries, or Tutor LMS dependencies.
 *
 * @package NotanAcademy
 * @since   2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'notan_academy_is_active' ) ) {
	function notan_academy_is_active() {
		return class_exists( 'Notan_Academy_Plugin' );
	}
}

if ( ! function_exists( 'notan_academy_get_service' ) ) {
	function notan_academy_get_service( $id ) {
		return notan_academy()->container()->get( $id );
	}
}

if ( ! function_exists( 'notan_academy_get_coaches' ) ) {
	/**
	 * Retrieve public coach directory items (private mobile/email stripped).
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return array<int, array<string, mixed>>
	 */
	function notan_academy_get_coaches( array $args = array() ) {
		$res = notan_academy()->container()->get( 'coach_service' )->get_public_directory( $args );
		return isset( $res['items'] ) ? (array) $res['items'] : array();
	}
}

if ( ! function_exists( 'notan_academy_get_classes' ) ) {
	/**
	 * Retrieve public class catalog items with seat availability.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return array<int, array<string, mixed>>
	 */
	function notan_academy_get_classes( array $args = array() ) {
		$res = notan_academy()->container()->get( 'class_service' )->get_public_catalog( $args );
		return isset( $res['items'] ) ? (array) $res['items'] : array();
	}
}

if ( ! function_exists( 'notan_academy_get_plans' ) ) {
	/**
	 * Retrieve public subscription plans.
	 *
	 * @param int $sport_id Optional sport filter.
	 * @return array<int, array<string, mixed>>
	 */
	function notan_academy_get_plans( $sport_id = 0 ) {
		return notan_academy()->container()->get( 'plan_service' )->get_public_plans( absint( $sport_id ) );
	}
}

if ( ! function_exists( 'notan_academy_get_sports' ) ) {
	/**
	 * Retrieve active public academy sports/disciplines.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	function notan_academy_get_sports() {
		return notan_academy()->container()->get( 'sport_service' )->list_sports( array( 'status' => 'active' ) );
	}
}

if ( ! function_exists( 'notan_academy_get_dashboard_url' ) ) {
	/**
	 * Resolve appropriate frontend dashboard URL for current user.
	 *
	 * @return string
	 */
	function notan_academy_get_dashboard_url() {
		$perms = notan_academy()->permissions;
		if ( is_user_logged_in() && $perms->should_route_to_coach_dashboard( null ) ) {
			$coach_page = get_page_by_path( 'coach-dashboard' );
			if ( $coach_page ) {
				return get_permalink( $coach_page );
			}
		}
		$dash_page = get_page_by_path( 'dashboard' );
		return $dash_page ? get_permalink( $dash_page ) : home_url( '/dashboard/' );
	}
}

if ( ! function_exists( 'notan_academy_render_dashboard' ) ) {
	/**
	 * Render appropriate role-scoped frontend dashboard for current user cleanly.
	 *
	 * @return string
	 */
	function notan_academy_render_dashboard() {
		if ( ! is_user_logged_in() ) {
			return do_shortcode( '[notan_login]' );
		}
		$perms = notan_academy()->permissions;
		if ( $perms->should_route_to_coach_dashboard( null ) ) {
			return do_shortcode( '[notan_coach_dashboard]' );
		}
		return do_shortcode( '[notan_athlete_dashboard]' );
	}
}

if ( ! function_exists( 'notan_academy_get_entitlement' ) ) {
	/**
	 * Evaluate active/grace/expired subscription entitlement for current user.
	 *
	 * @param int $user_id          Optional WP user ID (defaults to current user).
	 * @param int $sport_or_plan_id Optional sport or plan ID.
	 * @return array<string, mixed>
	 */
	function notan_academy_get_entitlement( $user_id = 0, $sport_or_plan_id = 0 ) {
		$uid = $user_id > 0 ? absint( $user_id ) : get_current_user_id();
		return notan_academy()->container()->get( 'entitlement_service' )->evaluate_user_entitlement( $uid, absint( $sport_or_plan_id ) );
	}
}

if ( ! function_exists( 'notan_academy_get_program_url' ) ) {
	/**
	 * Resolve public catalog or detail URL for an academy class/program.
	 *
	 * @param int|string $class_id_or_slug Class ID or slug.
	 * @return string
	 */
	function notan_academy_get_program_url( $class_id_or_slug = 0 ) {
		$classes_page = get_page_by_path( 'classes' );
		$base         = $classes_page ? get_permalink( $classes_page ) : home_url( '/classes/' );
		return $class_id_or_slug ? add_query_arg( 'notan_class', rawurlencode( (string) $class_id_or_slug ), $base ) : $base;
	}
}

if ( ! function_exists( 'notan_academy_render_renewal_portal' ) ) {
	function notan_academy_render_renewal_portal() {
		return do_shortcode( '[notan_renewal_portal]' );
	}
}

if ( ! function_exists( 'notan_academy_render_password_reset' ) ) {
	function notan_academy_render_password_reset() {
		return do_shortcode( '[notan_password_reset]' );
	}
}

if ( ! function_exists( 'notan_academy_get_courses' ) ) {
	/**
	 * Retrieve published native Notan Academy courses with optional filters.
	 *
	 * @param array<string, mixed> $args Search & filter criteria.
	 * @return array<int, array<string, mixed>>
	 */
	function notan_academy_get_courses( array $args = array() ) {
		$res = notan_academy()->container()->get( 'course_service' )->get_public_catalog( $args );
		return isset( $res['items'] ) ? (array) $res['items'] : array();
	}
}

if ( ! function_exists( 'notan_academy_get_course' ) ) {
	/**
	 * Retrieve a single native Notan Academy course with structured syllabus sessions.
	 *
	 * @param int|string $id_or_slug Course ID or slug.
	 * @return array<string, mixed>|null
	 */
	function notan_academy_get_course( $id_or_slug ) {
		return notan_academy()->container()->get( 'course_service' )->get_course( $id_or_slug, true );
	}
}

if ( ! function_exists( 'notan_academy_append_query_arg' ) ) {
	/**
	 * Safely append a single query argument even in test contexts without full WP rewrite helpers.
	 *
	 * @param string          $key Query key.
	 * @param string|int      $val Raw value (will be URL-encoded if string).
	 * @param string          $url Base URL.
	 * @return string
	 */
	function notan_academy_append_query_arg( $key, $val, $url ) {
		if ( function_exists( 'add_query_arg' ) ) {
			return add_query_arg( $key, is_int( $val ) ? $val : rawurlencode( (string) $val ), $url );
		}
		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . rawurlencode( (string) $key ) . '=' . rawurlencode( (string) $val );
	}
}

if ( ! function_exists( 'notan_academy_get_course_url' ) ) {
	/**
	 * Resolve public detail URL for a native course without Tutor LMS.
	 *
	 * @param int|string $course_id_or_slug Course ID or slug.
	 * @return string
	 */
	function notan_academy_get_course_url( $course_id_or_slug = 0 ) {
		$courses_page = get_page_by_path( 'courses' );
		$base         = $courses_page ? get_permalink( $courses_page ) : home_url( '/courses/' );
		return $course_id_or_slug ? notan_academy_append_query_arg( 'notan_course', (string) $course_id_or_slug, $base ) : $base;
	}
}

if ( ! function_exists( 'notan_academy_get_my_courses' ) ) {
	/**
	 * Retrieve enrolled native courses for the given or current athlete.
	 *
	 * @param int $user_id Optional WP user ID.
	 * @return array<int, array<string, mixed>>
	 */
	function notan_academy_get_my_courses( $user_id = 0 ) {
		return notan_academy()->container()->get( 'course_service' )->get_my_courses( absint( $user_id ) );
	}
}

if ( ! function_exists( 'notan_academy_render_my_courses' ) ) {
	/**
	 * Render native enrolled courses shortcode cleanly.
	 *
	 * @return string
	 */
	function notan_academy_render_my_courses() {
		return do_shortcode( '[notan_my_courses]' );
	}
}

if ( ! function_exists( 'notan_academy_get_course_categories' ) ) {
	/**
	 * Return canonical native course categories map.
	 *
	 * @return array<string, string>
	 */
	function notan_academy_get_course_categories() {
		return \NotanAcademy\Services\CourseService::get_category_labels();
	}
}

if ( ! function_exists( 'notan_academy_get_login_url' ) ) {
	/**
	 * Resolve public login URL safely without hardcoding slug assumptions.
	 *
	 * @param string $redirect_to Optional safe redirect URL after login.
	 * @return string
	 */
	function notan_academy_get_login_url( $redirect_to = '' ) {
		$page = get_page_by_path( 'login' );
		$url  = ( $page && 'publish' === $page->post_status ) ? get_permalink( $page ) : home_url( '/login/' );
		if ( '' !== $redirect_to ) {
			$url = notan_academy_append_query_arg( 'redirect_to', $redirect_to, $url );
		}
		return $url;
	}
}

if ( ! function_exists( 'notan_academy_get_register_url' ) ) {
	/**
	 * Resolve public registration URL safely.
	 *
	 * @return string
	 */
	function notan_academy_get_register_url() {
		$page = get_page_by_path( 'register' );
		return ( $page && 'publish' === $page->post_status ) ? get_permalink( $page ) : home_url( '/register/' );
	}
}

if ( ! function_exists( 'notan_academy_get_coaches_url' ) ) {
	/**
	 * Resolve public coaches directory URL safely.
	 *
	 * @param int $coach_id Optional coach ID.
	 * @return string
	 */
	function notan_academy_get_coaches_url( $coach_id = 0 ) {
		$page = get_page_by_path( 'coaches' );
		if ( $page && 'publish' === $page->post_status ) {
			$base = get_permalink( $page );
			return $coach_id > 0 ? notan_academy_append_query_arg( 'notan_coach', absint( $coach_id ), $base ) : $base;
		}
		if ( $coach_id > 0 ) {
			return notan_academy_append_query_arg( 'notan_coach', absint( $coach_id ), home_url( '/' ) );
		}
		return notan_academy_append_query_arg( 'notan_coaches', '1', home_url( '/' ) );
	}
}

if ( ! function_exists( 'notan_academy_get_classes_url' ) ) {
	/**
	 * Resolve public classes catalog URL safely.
	 *
	 * @param int $class_id Optional class ID.
	 * @return string
	 */
	function notan_academy_get_classes_url( $class_id = 0 ) {
		$base = home_url( '/courses/' );
		foreach ( array( 'classes', 'courses' ) as $slug ) {
			$page = get_page_by_path( $slug );
			if ( $page && 'publish' === $page->post_status ) {
				$base = get_permalink( $page );
				break;
			}
		}
		return $class_id > 0 ? notan_academy_append_query_arg( 'notan_class', absint( $class_id ), $base ) : $base;
	}
}
