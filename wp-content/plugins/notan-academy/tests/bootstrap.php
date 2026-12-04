<?php
/**
 * Notan Academy — Standalone Unit Test Bootstrap (Phase 1–7)
 *
 * Defines lightweight WordPress, WooCommerce, & $wpdb stubs when running unit tests
 * outside a full WordPress test suite, then loads the PSR-4 autoloader and core classes.
 *
 * @package NotanAcademy\Tests
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'NOTAN_ACADEMY_VERSION', '3.0.0' );
define( 'NOTAN_ACADEMY_DB_VERSION', '2.0.0' );
define( 'NOTAN_ACADEMY_FILE', dirname( __DIR__ ) . '/notan-academy.php' );
define( 'NOTAN_ACADEMY_PATH', dirname( __DIR__ ) . '/' );
define( 'NOTAN_ACADEMY_URL', 'https://example.test/wp-content/plugins/notan-academy/' );
define( 'NOTAN_ACADEMY_BASENAME', 'notan-academy/notan-academy.php' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'MB_IN_BYTES', 1048576 );
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}
if ( ! defined( 'OBJECT' ) ) {
	define( 'OBJECT', 'OBJECT' );
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $errors = array();
		public $error_data = array();
		public function __construct( $code = '', $message = '', $data = '' ) {
			if ( '' !== $code ) {
				$this->errors[ $code ][] = $message;
				if ( '' !== $data ) {
					$this->error_data[ $code ] = $data;
				}
			}
		}
		public function get_error_code() {
			$codes = array_keys( $this->errors );
			return isset( $codes[0] ) ? $codes[0] : '';
		}
		public function get_error_message( $code = '' ) {
			if ( '' === $code ) {
				$code = $this->get_error_code();
			}
			return isset( $this->errors[ $code ][0] ) ? $this->errors[ $code ][0] : '';
		}
		public function get_error_data( $code = '' ) {
			if ( '' === $code ) {
				$code = $this->get_error_code();
			}
			return isset( $this->error_data[ $code ] ) ? $this->error_data[ $code ] : null;
		}
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

if ( ! class_exists( 'WP_User' ) ) {
	class WP_User {
		public $ID = 0;
		public $user_login = '';
		public $user_pass = '';
		public $display_name = '';
		public $first_name = '';
		public $last_name = '';
		public $user_email = '';
		public $roles = array();
		public function __construct( $id = 0 ) {
			$this->ID = (int) $id;
		}
		public function add_role( $role ) {
			if ( ! in_array( $role, $this->roles, true ) ) {
				$this->roles[] = $role;
			}
		}
		public function remove_role( $role ) {
			$this->roles = array_values( array_diff( $this->roles, array( $role ) ) );
		}
	}
}

if ( ! class_exists( 'WP_REST_Request' ) ) {
	class WP_REST_Request {
		private $params = array();
		private $headers = array();
		public function set_param( $key, $val ) { $this->params[ $key ] = $val; }
		public function get_param( $key ) { return isset( $this->params[ $key ] ) ? $this->params[ $key ] : null; }
		public function get_params() { return $this->params; }
		public function get_json_params() { return $this->params; }
		public function get_file_params() { return array(); }
		public function set_header( $key, $val ) {
			$k = str_replace( '-', '_', strtolower( (string) $key ) );
			$this->headers[ $k ] = $val;
		}
		public function get_header( $key ) {
			$k = str_replace( '-', '_', strtolower( (string) $key ) );
			return isset( $this->headers[ $k ] ) ? $this->headers[ $k ] : '';
		}
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	class WP_REST_Response {
		public $data;
		public $status;
		public function __construct( $data = null, $status = 200 ) {
			$this->data   = $data;
			$this->status = (int) $status;
		}
	}
}

if ( ! class_exists( 'Notan_Test_Role' ) ) {
	class Notan_Test_Role {
		public $name;
		public $capabilities = array();
		public function __construct( $name, $caps = array() ) {
			$this->name         = $name;
			$this->capabilities = $caps;
		}
		public function add_cap( $cap, $grant = true ) {
			$this->capabilities[ $cap ] = (bool) $grant;
		}
		public function remove_cap( $cap ) {
			unset( $this->capabilities[ $cap ] );
		}
		public function has_cap( $cap ) {
			return ! empty( $this->capabilities[ $cap ] );
		}
	}
}

global $notan_test_store;
$notan_test_store = array(
	'options'          => array(),
	'transients'       => array(),
	'user_meta'        => array(),
	'post_meta'        => array(),
	'shortcodes'       => array(),
	'mails'            => array(),
	'roles'            => array(
		'administrator' => new Notan_Test_Role(
			'administrator',
			array(
				'manage_options' => true,
				'promote_users'  => true,
				'create_users'   => true,
				'read'           => true,
			)
		),
		'subscriber'    => new Notan_Test_Role( 'subscriber', array( 'read' => true ) ),
	),
	'users'            => array(),
	'next_user_id'     => 1000,
	'current_user_id'  => 0,
	'cron'             => array(),
	'actions'          => array(),
	'is_admin'         => false,
	'redirects'        => array(),
	'posts'                   => array(),
	'dbdelta_callback'        => null,
	'dbdelta_calls'           => 0,
	'media_sideload_callback' => null,
	'attachment_urls'         => array(),
);

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) { return (string) $text; }
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) { return (string) $text; }
}
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_attr_e' ) ) {
	function esc_attr_e( $text, $domain = 'default' ) { echo esc_attr( $text ); }
}
if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text, $domain = 'default' ) { echo esc_html( $text ); }
}
if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) { return filter_var( (string) $url, FILTER_SANITIZE_URL ) ?: ''; }
}
if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( $url ) { return trim( (string) $url ); }
}
if ( ! function_exists( 'wp_die' ) ) {
	function wp_die( $message = '', $title = '', $args = array() ) { throw new RuntimeException( (string) $message ); }
}
if ( ! function_exists( 'is_admin' ) ) {
	function is_admin() { global $notan_test_store; return ! empty( $notan_test_store['is_admin'] ); }
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
}
if ( ! function_exists( 'sanitize_title' ) ) {
	function sanitize_title( $title ) { return trim( preg_replace( '/[^a-z0-9\-]+/', '-', strtolower( (string) $title ) ), '-' ); }
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) { return trim( strip_tags( (string) $str ) ); }
}
if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( $str ) { return trim( strip_tags( (string) $str ) ); }
}
if ( ! function_exists( 'sanitize_file_name' ) ) {
	function sanitize_file_name( $filename ) { return preg_replace( '/[^a-zA-Z0-9._\-]/', '', (string) $filename ); }
}
if ( ! function_exists( 'sanitize_email' ) ) {
	function sanitize_email( $email ) { return filter_var( trim( (string) $email ), FILTER_SANITIZE_EMAIL ) ?: ''; }
}
if ( ! function_exists( 'sanitize_user' ) ) {
	function sanitize_user( $username, $strict = false ) { return preg_replace( '/[^a-zA-Z0-9._\-@]/', '', (string) $username ); }
}
if ( ! function_exists( 'is_email' ) ) {
	function is_email( $email ) { return false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : false; }
}
if ( ! function_exists( 'validate_username' ) ) {
	function validate_username( $username ) { return '' !== trim( (string) $username ) && ! preg_match( '/\s/', (string) $username ); }
}
if ( ! function_exists( 'wp_check_filetype_and_ext' ) ) {
	function wp_check_filetype_and_ext( $file, $filename, $mimes = null ) {
		$ext = strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) );
		if ( is_array( $mimes ) && '' !== $ext ) {
			foreach ( $mimes as $exts => $mime ) {
				$parts = explode( '|', strtolower( (string) $exts ) );
				if ( in_array( $ext, $parts, true ) ) {
					return array( 'ext' => $ext, 'type' => $mime, 'proper_filename' => false );
				}
			}
		}
		return array( 'ext' => false, 'type' => false, 'proper_filename' => false );
	}
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $string, $remove_breaks = false ) {
		$string = strip_tags( (string) $string );
		return $remove_breaks ? preg_replace( '/[\r\n\t ]+/', ' ', $string ) : trim( $string );
	}
}
if ( ! function_exists( 'wp_kses_post' ) ) {
	function wp_kses_post( $data ) { return (string) $data; }
}
if ( ! function_exists( 'absint' ) ) {
	function absint( $maybeint ) { return abs( (int) $maybeint ); }
}
if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) { return $value; }
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data, $options = 0, $depth = 512 ) { return json_encode( $data, $options, $depth ); }
}
if ( ! function_exists( 'wp_generate_uuid4' ) ) {
	function wp_generate_uuid4() {
		return sprintf(
			'%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
			mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ),
			mt_rand( 0, 0x0fff ) | 0x4000, mt_rand( 0, 0x3fff ) | 0x8000,
			mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff ), mt_rand( 0, 0xffff )
		);
	}
}
if ( ! function_exists( 'wp_parse_args' ) ) {
	function wp_parse_args( $args, $defaults = array() ) { return array_merge( $defaults, (array) $args ); }
}
if ( ! function_exists( 'wp_timezone' ) ) {
	function wp_timezone() { return new DateTimeZone( 'Asia/Tehran' ); }
}
if ( ! function_exists( 'current_time' ) ) {
	function current_time( $type ) { return ( 'timestamp' === $type ) ? time() : gmdate( 'Y-m-d H:i:s' ); }
}
if ( ! function_exists( 'wp_date' ) ) {
	function wp_date( $format, $timestamp = null ) { return date( $format, null === $timestamp ? time() : (int) $timestamp ); }
}
if ( ! function_exists( 'number_format_i18n' ) ) {
	function number_format_i18n( $number, $decimals = 0 ) { return number_format( (float) $number, (int) $decimals ); }
}
if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) { return 'https://example.test/' . ltrim( (string) $path, '/' ); }
}
if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' ); }
}
if ( ! function_exists( 'rest_url' ) ) {
	function rest_url( $path = '' ) { return 'https://example.test/wp-json/' . ltrim( (string) $path, '/' ); }
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $option, $default = false ) {
		global $notan_test_store;
		return array_key_exists( $option, $notan_test_store['options'] ) ? $notan_test_store['options'][ $option ] : $default;
	}
}
if ( ! function_exists( 'add_option' ) ) {
	function add_option( $option, $value = '', $deprecated = '', $autoload = 'yes' ) {
		global $notan_test_store;
		if ( ! array_key_exists( $option, $notan_test_store['options'] ) ) {
			$notan_test_store['options'][ $option ] = $value;
			return true;
		}
		return false;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $option, $value, $autoload = null ) {
		global $notan_test_store;
		$notan_test_store['options'][ $option ] = $value;
		return true;
	}
}
if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( $key ) {
		global $notan_test_store;
		return isset( $notan_test_store['transients'][ $key ] ) ? $notan_test_store['transients'][ $key ] : false;
	}
}
if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( $key, $value, $exp = 0 ) {
		global $notan_test_store;
		$notan_test_store['transients'][ $key ] = $value;
		return true;
	}
}
if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( $key ) {
		global $notan_test_store;
		unset( $notan_test_store['transients'][ $key ] );
		return true;
	}
}
if ( ! function_exists( 'get_user_meta' ) ) {
	function get_user_meta( $uid, $key = '', $single = false ) {
		global $notan_test_store;
		$uid = (int) $uid;
		if ( '' === $key ) {
			return isset( $notan_test_store['user_meta'][ $uid ] ) ? $notan_test_store['user_meta'][ $uid ] : array();
		}
		if ( isset( $notan_test_store['user_meta'][ $uid ][ $key ] ) ) {
			$val = $notan_test_store['user_meta'][ $uid ][ $key ];
			return $single ? $val : array( $val );
		}
		return $single ? '' : array();
	}
}
if ( ! function_exists( 'update_user_meta' ) ) {
	function update_user_meta( $uid, $key, $val ) {
		global $notan_test_store;
		$notan_test_store['user_meta'][ (int) $uid ][ $key ] = $val;
		return true;
	}
}
if ( ! function_exists( 'delete_user_meta' ) ) {
	function delete_user_meta( $uid, $key ) {
		global $notan_test_store;
		unset( $notan_test_store['user_meta'][ (int) $uid ][ $key ] );
		return true;
	}
}
if ( ! function_exists( 'get_role' ) ) {
	function get_role( $role ) {
		global $notan_test_store;
		return isset( $notan_test_store['roles'][ $role ] ) ? $notan_test_store['roles'][ $role ] : null;
	}
}
if ( ! function_exists( 'add_role' ) ) {
	function add_role( $role, $display_name, $caps = array() ) {
		global $notan_test_store;
		if ( isset( $notan_test_store['roles'][ $role ] ) ) {
			return null;
		}
		$notan_test_store['roles'][ $role ] = new Notan_Test_Role( $role, $caps );
		return $notan_test_store['roles'][ $role ];
	}
}
if ( ! function_exists( 'get_userdata' ) ) {
	function get_userdata( $uid ) {
		global $notan_test_store;
		return isset( $notan_test_store['users'][ (int) $uid ] ) ? $notan_test_store['users'][ (int) $uid ] : false;
	}
}
if ( ! function_exists( 'get_user_by' ) ) {
	function get_user_by( $field, $value ) {
		global $notan_test_store;
		foreach ( $notan_test_store['users'] as $u ) {
			if ( 'id' === $field && (int) $u->ID === (int) $value ) { return $u; }
			if ( 'login' === $field && $u->user_login === $value ) { return $u; }
			if ( 'email' === $field && $u->user_email === $value ) { return $u; }
		}
		return false;
	}
}
if ( ! function_exists( 'username_exists' ) ) {
	function username_exists( $username ) { $u = get_user_by( 'login', $username ); return $u ? $u->ID : false; }
}
if ( ! function_exists( 'email_exists' ) ) {
	function email_exists( $email ) { $u = get_user_by( 'email', $email ); return $u ? $u->ID : false; }
}
if ( ! function_exists( 'wp_insert_user' ) ) {
	function wp_insert_user( $userdata ) {
		global $notan_test_store;
		$uid = ++$notan_test_store['next_user_id'];
		$u   = new WP_User( $uid );
		$u->user_login   = isset( $userdata['user_login'] ) ? (string) $userdata['user_login'] : 'user_' . $uid;
		$u->user_pass    = isset( $userdata['user_pass'] ) ? (string) $userdata['user_pass'] : '';
		$u->user_email   = isset( $userdata['user_email'] ) ? (string) $userdata['user_email'] : '';
		$u->display_name = isset( $userdata['display_name'] ) ? (string) $userdata['display_name'] : $u->user_login;
		$u->first_name   = isset( $userdata['first_name'] ) ? (string) $userdata['first_name'] : '';
		$u->last_name    = isset( $userdata['last_name'] ) ? (string) $userdata['last_name'] : '';
		$u->roles        = array( isset( $userdata['role'] ) ? (string) $userdata['role'] : 'subscriber' );
		$notan_test_store['users'][ $uid ] = $u;
		return $uid;
	}
}
if ( ! function_exists( 'wp_update_user' ) ) {
	function wp_update_user( $userdata ) {
		global $notan_test_store;
		$uid = isset( $userdata['ID'] ) ? (int) $userdata['ID'] : 0;
		if ( ! isset( $notan_test_store['users'][ $uid ] ) ) {
			return new WP_Error( 'invalid_user_id', 'Invalid user ID' );
		}
		$u = $notan_test_store['users'][ $uid ];
		foreach ( array( 'display_name', 'first_name', 'last_name', 'user_email' ) as $f ) {
			if ( isset( $userdata[ $f ] ) ) {
				$u->$f = (string) $userdata[ $f ];
			}
		}
		return $uid;
	}
}
if ( ! function_exists( 'wp_generate_password' ) ) {
	function wp_generate_password( $length = 12, $special_chars = true ) {
		return substr( bin2hex( random_bytes( max( 8, (int) $length ) ) ), 0, (int) $length );
	}
}
if ( ! function_exists( 'wp_set_current_user' ) ) {
	function wp_set_current_user( $uid ) {
		global $notan_test_store;
		$notan_test_store['current_user_id'] = (int) $uid;
		return get_userdata( $uid );
	}
}
if ( ! function_exists( 'wp_set_auth_cookie' ) ) {
	function wp_set_auth_cookie( $uid, $remember = false ) {}
}
if ( ! function_exists( 'wp_check_password' ) ) {
	function wp_check_password( $password, $hash, $user_id = '' ) {
		return $password === $hash || password_verify( $password, $hash );
	}
}
if ( ! function_exists( 'wp_hash' ) ) {
	function wp_hash( $data, $scheme = 'auth' ) {
		return hash_hmac( 'md5', (string) $data, 'notan_test_salt_' . $scheme );
	}
}
if ( ! function_exists( 'wp_rand' ) ) {
	function wp_rand( $min = 0, $max = 0 ) {
		return ( $max > $min ) ? mt_rand( (int) $min, (int) $max ) : mt_rand();
	}
}
if ( ! function_exists( 'is_ssl' ) ) {
	function is_ssl() { return false; }
}
if ( ! function_exists( 'wp_logout' ) ) {
	function wp_logout() {
		global $notan_test_store;
		$notan_test_store['current_user_id'] = 0;
	}
}
if ( ! function_exists( 'wp_signon' ) ) {
	function wp_signon( $credentials = array(), $secure_cookie = '' ) {
		$login = isset( $credentials['user_login'] ) ? (string) $credentials['user_login'] : '';
		$pass  = isset( $credentials['user_password'] ) ? (string) $credentials['user_password'] : '';
		$user  = get_user_by( 'login', $login );
		if ( ! ( $user instanceof WP_User ) ) {
			$user = get_user_by( 'email', $login );
		}
		if ( ! ( $user instanceof WP_User ) || ! wp_check_password( $pass, (string) $user->user_pass, $user->ID ) ) {
			return new WP_Error( 'invalid_username', 'Invalid credentials' );
		}
		wp_set_current_user( $user->ID );
		return $user;
	}
}
if ( ! function_exists( 'get_users' ) ) {
	function get_users( $args = array() ) {
		global $notan_test_store;
		$meta_key = isset( $args['meta_key'] ) ? (string) $args['meta_key'] : '';
		$meta_val = isset( $args['meta_value'] ) ? (string) $args['meta_value'] : '';
		$fields   = isset( $args['fields'] ) ? (string) $args['fields'] : 'all';
		$out      = array();
		foreach ( $notan_test_store['users'] as $uid => $user ) {
			if ( '' !== $meta_key ) {
				$v = get_user_meta( $uid, $meta_key, true );
				if ( (string) $v !== $meta_val ) {
					continue;
				}
			}
			$out[] = ( 'ID' === $fields ) ? (int) $uid : $user;
		}
		return $out;
	}
}
if ( ! function_exists( 'flush_rewrite_rules' ) ) {
	function flush_rewrite_rules( $hard = true ) {}
}
if ( ! function_exists( 'wp_timezone_string' ) ) {
	function wp_timezone_string() { return 'Asia/Tehran'; }
}
if ( ! function_exists( 'is_user_logged_in' ) ) {
	function is_user_logged_in() {
		global $notan_test_store;
		return (int) $notan_test_store['current_user_id'] > 0;
	}
}
if ( ! function_exists( 'wp_get_current_user' ) ) {
	function wp_get_current_user() {
		$u = get_userdata( get_current_user_id() );
		return $u instanceof WP_User ? $u : new WP_User( 0 );
	}
}
if ( ! function_exists( 'count_users' ) ) {
	function count_users() {
		global $notan_test_store;
		$avail = array();
		foreach ( $notan_test_store['users'] as $user ) {
			if ( $user instanceof WP_User ) {
				foreach ( (array) $user->roles as $r ) {
					$avail[ $r ] = isset( $avail[ $r ] ) ? $avail[ $r ] + 1 : 1;
				}
			}
		}
		return array( 'total_users' => count( $notan_test_store['users'] ), 'avail_roles' => $avail );
	}
}
if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id() {
		global $notan_test_store;
		return (int) $notan_test_store['current_user_id'];
	}
}
if ( ! function_exists( 'user_can' ) ) {
	function user_can( $user_id, $cap ) {
		$user = get_userdata( $user_id );
		if ( ! ( $user instanceof WP_User ) ) { return false; }
		foreach ( (array) $user->roles as $r ) {
			$role_obj = get_role( $r );
			if ( $role_obj && $role_obj->has_cap( $cap ) ) { return true; }
		}
		return false;
	}
}
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $cap ) { return user_can( get_current_user_id(), $cap ); }
}
if ( ! function_exists( 'wp_create_nonce' ) ) {
	function wp_create_nonce( $action = -1 ) { return md5( 'nonce_' . $action ); }
}
if ( ! function_exists( 'wp_verify_nonce' ) ) {
	function wp_verify_nonce( $nonce, $action = -1 ) { return (string) $nonce === md5( 'nonce_' . $action ) ? 1 : false; }
}
if ( ! function_exists( 'check_admin_referer' ) ) {
	function check_admin_referer( $action = -1, $query_arg = '_wpnonce' ) {
		$nonce = isset( $_REQUEST[ $query_arg ] ) ? (string) $_REQUEST[ $query_arg ] : '';
		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			wp_die( 'Nonce verification failed' );
		}
		return 1;
	}
}
if ( ! function_exists( 'wp_safe_redirect' ) ) {
	function wp_safe_redirect( $location, $status = 302 ) {
		global $notan_test_store;
		$notan_test_store['redirects'][] = (string) $location;
		return true;
	}
}
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts( $args = array() ) {
		global $notan_test_store;
		return isset( $notan_test_store['posts'] ) && is_array( $notan_test_store['posts'] ) ? $notan_test_store['posts'] : array();
	}
}
if ( ! function_exists( 'wp_clear_scheduled_hook' ) ) {
	function wp_clear_scheduled_hook( $hook ) { global $notan_test_store; unset( $notan_test_store['cron'][ $hook ] ); }
}
if ( ! function_exists( 'wp_schedule_event' ) ) {
	function wp_schedule_event( $ts, $recurrence, $hook ) {
		global $notan_test_store;
		$notan_test_store['cron'][ $hook ] = array( 'ts' => (int) $ts, 'recurrence' => $recurrence );
		return true;
	}
}
if ( ! function_exists( 'wp_next_scheduled' ) ) {
	function wp_next_scheduled( $hook ) {
		global $notan_test_store;
		return isset( $notan_test_store['cron'][ $hook ]['ts'] ) ? $notan_test_store['cron'][ $hook ]['ts'] : false;
	}
}
if ( ! function_exists( 'do_action' ) ) {
	function do_action( $tag, ...$args ) {
		global $notan_test_store;
		$notan_test_store['actions'][] = array( 'tag' => $tag, 'args' => $args );
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $tag, $value, ...$args ) { return $value; }
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {}
}
if ( ! function_exists( 'add_shortcode' ) ) {
	function add_shortcode( $tag, $callback ) { global $notan_test_store; $notan_test_store['shortcodes'][ $tag ] = $callback; }
}
if ( ! function_exists( 'shortcode_exists' ) ) {
	function shortcode_exists( $tag ) { global $notan_test_store; return isset( $notan_test_store['shortcodes'][ $tag ] ); }
}
if ( ! function_exists( 'do_shortcode' ) ) {
	function do_shortcode( $content ) { return (string) $content; }
}
if ( ! function_exists( 'wp_mail' ) ) {
	function wp_mail( $to, $subject, $message, $headers = '' ) {
		global $notan_test_store;
		$notan_test_store['mails'][] = compact( 'to', 'subject', 'message', 'headers' );
		return true;
	}
}
if ( ! function_exists( 'get_page_by_path' ) ) {
	function get_page_by_path( $page_path ) { return null; }
}
if ( ! function_exists( 'get_permalink' ) ) {
	function get_permalink( $post = 0 ) { return home_url( '/sample/' ); }
}
if ( ! function_exists( 'dbDelta' ) ) {
	function dbDelta( $queries = '', $execute = true ) {
		global $notan_test_store;
		$notan_test_store['dbdelta_calls']++;
		if ( is_callable( $notan_test_store['dbdelta_callback'] ) ) {
			return call_user_func( $notan_test_store['dbdelta_callback'], $queries, $execute );
		}
		return array();
	}
}
if ( ! function_exists( 'media_handle_sideload' ) ) {
	function media_handle_sideload( $file_array, $post_id = 0, $desc = null, $post_data = array(), $overrides = array() ) {
		global $notan_test_store;
		if ( is_callable( $notan_test_store['media_sideload_callback'] ) ) {
			return call_user_func( $notan_test_store['media_sideload_callback'], $file_array, $post_id, $desc, $post_data, $overrides );
		}
		return new WP_Error( 'upload_handler_unavailable', 'Test media sideload handler not configured.', array( 'status' => 500 ) );
	}
}
if ( ! function_exists( 'wp_get_attachment_url' ) ) {
	function wp_get_attachment_url( $attachment_id = 0 ) {
		global $notan_test_store;
		$id = (int) $attachment_id;
		return isset( $notan_test_store['attachment_urls'][ $id ] ) ? (string) $notan_test_store['attachment_urls'][ $id ] : '';
	}
}

global $wpdb;
$wpdb = new class {
	public $prefix = 'wp_';
	public $users = 'wp_users';
	public $usermeta = 'wp_usermeta';
	public $last_error = '';
	public $insert_id = 0;
	public $existing_tables = array();
	public $prepare_calls = array();
	public $queries = array();
	public $inserts = array();
	public $updates = array();
	public $query_var_handler = null;
	public $query_row_handler = null;
	public $query_col_handler = null;
	public $query_results_handler = null;
	public $insert_handler = null;
	public $update_handler = null;

	public function reset_spy() {
		$this->prepare_calls         = array();
		$this->queries               = array();
		$this->inserts               = array();
		$this->updates               = array();
		$this->query_col_handler     = null;
		$this->query_results_handler = null;
		$this->insert_handler        = null;
		$this->update_handler        = null;
		$this->insert_id             = 0;
		$this->last_error            = '';
	}

	public function prepare( $query, ...$args ) {
		$flat = ( 1 === count( $args ) && is_array( $args[0] ) ) ? array_values( $args[0] ) : $args;
		$this->prepare_calls[] = array( 'query' => (string) $query, 'args' => $flat );
		$idx = 0;
		return (string) preg_replace_callback(
			'/%(?:d|f|s)/',
			static function ( $m ) use ( $flat, &$idx ) {
				$val = array_key_exists( $idx, $flat ) ? $flat[ $idx ] : '';
				$idx++;
				if ( '%d' === $m[0] ) { return (string) (int) $val; }
				if ( '%f' === $m[0] ) { return (string) (float) $val; }
				return "'" . addslashes( (string) $val ) . "'";
			},
			(string) $query
		);
	}

	public function get_var( $query ) {
		$sql = (string) $query;
		$this->queries[] = $sql;
		if ( preg_match( "/SHOW TABLES LIKE '([^']+)'/", $sql, $m ) ) {
			return in_array( $m[1], $this->existing_tables, true ) ? $m[1] : null;
		}
		if ( is_callable( $this->query_var_handler ) ) {
			return call_user_func( $this->query_var_handler, $sql );
		}
		return null;
	}

	public function get_row( $query, $output = OBJECT ) {
		$sql = (string) $query;
		$this->queries[] = $sql;
		if ( is_callable( $this->query_row_handler ) ) {
			return call_user_func( $this->query_row_handler, $sql, $output );
		}
		return null;
	}

	public function get_col( $query ) {
		$sql = (string) $query;
		$this->queries[] = $sql;
		if ( is_callable( $this->query_col_handler ) ) {
			return call_user_func( $this->query_col_handler, $sql );
		}
		return array();
	}

	public function get_results( $query, $output = OBJECT ) {
		$sql = (string) $query;
		$this->queries[] = $sql;
		if ( is_callable( $this->query_results_handler ) ) {
			return call_user_func( $this->query_results_handler, $sql, $output );
		}
		return array();
	}

	public function insert( $table, $data, $formats = null ) {
		$this->inserts[] = array( 'table' => $table, 'data' => $data );
		if ( is_callable( $this->insert_handler ) ) {
			return call_user_func( $this->insert_handler, $table, $data, $formats );
		}
		$this->insert_id++;
		return 1;
	}

	public function update( $table, $data, $where, $formats = null, $where_formats = null ) {
		$this->updates[] = array( 'table' => $table, 'data' => $data, 'where' => $where );
		if ( is_callable( $this->update_handler ) ) {
			return call_user_func( $this->update_handler, $table, $data, $where );
		}
		return 1;
	}

	public function delete( $table, $where, $where_formats = null ) { return 1; }
	public function query( $sql ) { $this->queries[] = (string) $sql; return true; }
	public function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'; }
	public function esc_like( $text ) { return addcslashes( (string) $text, '_%\\' ); }
};

require_once NOTAN_ACADEMY_PATH . 'src/Core/Autoloader.php';
\NotanAcademy\Core\Autoloader::register( NOTAN_ACADEMY_PATH );
require_once NOTAN_ACADEMY_PATH . 'includes/helpers/class-jalali.php';
require_once NOTAN_ACADEMY_PATH . 'includes/database/class-schema.php';
require_once NOTAN_ACADEMY_PATH . 'includes/class-roles.php';
require_once NOTAN_ACADEMY_PATH . 'includes/database/class-migrator.php';
require_once NOTAN_ACADEMY_PATH . 'includes/sms/interface-sms-provider.php';
require_once NOTAN_ACADEMY_PATH . 'includes/sms/providers/class-null-log-provider.php';
require_once NOTAN_ACADEMY_PATH . 'includes/sms/class-sms-manager.php';
require_once NOTAN_ACADEMY_PATH . 'includes/class-coach-linker.php';
require_once NOTAN_ACADEMY_PATH . 'includes/class-activator.php';
require_once NOTAN_ACADEMY_PATH . 'includes/admin/class-system-admin.php';
require_once NOTAN_ACADEMY_PATH . 'includes/class-plugin.php';
require_once NOTAN_ACADEMY_PATH . 'includes/template-functions.php';
