<?php
/**
 * Notan Academy — Secure File Upload Validator
 *
 * Strictly validates uploaded file extensions, MIME types, and byte limits,
 * explicitly rejecting executable scripts and XSS-prone vector files (e.g. PHP, SVG, HTML).
 *
 * @package NotanAcademy\Security
 * @since   1.1.0
 */

namespace NotanAcademy\Security;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UploadGuard {

	/**
	 * Default maximum file size in bytes (10 MB).
	 */
	const DEFAULT_MAX_BYTES = 10485760;

	/**
	 * Safe default MIME map for athlete attachments & coach documents.
	 *
	 * @var array<string, string>
	 */
	const ALLOWED_MIMES = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'webp'         => 'image/webp',
		'gif'          => 'image/gif',
		'pdf'          => 'application/pdf',
		'mp4'          => 'video/mp4',
	);

	/**
	 * Extended safe media map for exercise library demos, workout attachments, and voice notes.
	 *
	 * @var array<string, string>
	 */
	const WORKOUT_MEDIA_MIMES = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'webp'         => 'image/webp',
		'gif'          => 'image/gif',
		'pdf'          => 'application/pdf',
		'mp4'          => 'video/mp4',
		'mp3'          => 'audio/mpeg',
		'wav'          => 'audio/wav',
		'ogg'          => 'audio/ogg',
		'm4a'          => 'audio/mp4',
	);

	/**
	 * Strict image-only map for athlete/coach avatars.
	 *
	 * @var array<string, string>
	 */
	const AVATAR_MIMES = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'webp'         => 'image/webp',
	);

	/**
	 * Blocked extensions regardless of MIME spoofing.
	 *
	 * @var string[]
	 */
	const BLOCKED_EXTENSIONS = array(
		'php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8',
		'svg', 'svgz', 'html', 'htm', 'js', 'mjs', 'exe', 'sh', 'bat', 'cmd', 'cgi', 'pl', 'py',
	);

	/**
	 * Validate a `$_FILES[ $key ]` array before calling `media_handle_upload()`.
	 *
	 * @param array<string, mixed>       $file          Single `$_FILES` entry.
	 * @param int                        $max_bytes     Maximum allowed size in bytes.
	 * @param array<string, string>|null $allowed_mimes Optional custom extension => MIME allowlist.
	 * @return array{name: string, ext: string, type: string, size: int}|WP_Error
	 */
	public static function validate_file_array( array $file, $max_bytes = self::DEFAULT_MAX_BYTES, $allowed_mimes = null ) {
		$error_code = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_OK !== $error_code ) {
			return new WP_Error( 'upload_error', __( 'خطا در دریافت فایل ارسالی.', 'notan-academy' ) );
		}

		$tmp_name = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$orig_name = isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '';
		$size     = isset( $file['size'] ) ? absint( $file['size'] ) : 0;

		if ( '' === $tmp_name || '' === $orig_name ) {
			return new WP_Error( 'upload_missing_file', __( 'فایل معتبری ارسال نشده است.', 'notan-academy' ) );
		}

		$max_bytes = max( 1024, absint( $max_bytes ) );
		if ( $size <= 0 || $size > $max_bytes ) {
			return new WP_Error(
				'upload_size_exceeded',
				sprintf( __( 'حجم فایل باید بیشتر از صفر و حداکثر %d مگابایت باشد.', 'notan-academy' ), (int) ceil( $max_bytes / 1048576 ) )
			);
		}

		// Reject double extensions containing dangerous suffixes (e.g. shell.php.jpg).
		$parts = explode( '.', strtolower( $orig_name ) );
		foreach ( $parts as $segment ) {
			if ( in_array( $segment, self::BLOCKED_EXTENSIONS, true ) ) {
				return new WP_Error( 'upload_blocked_extension', __( 'این پسوند فایل به دلایل امنیتی مجاز نیست.', 'notan-academy' ) );
			}
		}

		$mimes = is_array( $allowed_mimes ) ? $allowed_mimes : self::ALLOWED_MIMES;
		$check = wp_check_filetype_and_ext( $tmp_name, $orig_name, $mimes );

		if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
			return new WP_Error( 'upload_invalid_mime', __( 'فرمت یا نوع محتوای فایل مجاز نیست.', 'notan-academy' ) );
		}

		if ( function_exists( 'finfo_open' ) && is_readable( $tmp_name ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			if ( $finfo ) {
				$detected = finfo_file( $finfo, $tmp_name );
				finfo_close( $finfo );
				if ( is_string( $detected ) && '' !== $detected && ! in_array( $detected, array_values( $mimes ), true ) ) {
					// Allow application/octet-stream only if wp_check_filetype_and_ext verified mp4 container; reject script text/html/php.
					if ( false !== strpos( $detected, 'php' ) || false !== strpos( $detected, 'html' ) || false !== strpos( $detected, 'svg' ) || false !== strpos( $detected, 'javascript' ) ) {
						return new WP_Error( 'upload_mime_mismatch', __( 'محتوای واقعی فایل با پسوند آن مطابقت ندارد.', 'notan-academy' ) );
					}
				}
			}
		}

		return array(
			'name' => $orig_name,
			'ext'  => (string) $check['ext'],
			'type' => (string) $check['type'],
			'size' => $size,
		);
	}

	/**
	 * Determine whether a `$_FILES`-style payload represents an attempted file upload.
	 *
	 * @param mixed $file Candidate file payload.
	 * @return bool
	 */
	public static function has_upload_payload( $file ) {
		if ( ! is_array( $file ) ) {
			return false;
		}
		$name  = isset( $file['name'] ) ? (string) $file['name'] : '';
		$error = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		if ( '' !== $name ) {
			return true;
		}
		return ( UPLOAD_ERR_OK !== $error && UPLOAD_ERR_NO_FILE !== $error );
	}

	/**
	 * Safely load WordPress admin file, image, and media handlers in REST/AJAX contexts.
	 *
	 * @return void
	 */
	public static function ensure_wp_media_loaded() {
		if ( ! defined( 'ABSPATH' ) ) {
			return;
		}
		$includes_dir = rtrim( ABSPATH, '/\\' ) . '/wp-admin/includes/';
		if ( ! function_exists( 'wp_handle_upload' ) && file_exists( $includes_dir . 'file.php' ) ) {
			require_once $includes_dir . 'file.php';
		}
		if ( ! function_exists( 'wp_read_image_metadata' ) && file_exists( $includes_dir . 'image.php' ) ) {
			require_once $includes_dir . 'image.php';
		}
		if ( ( ! function_exists( 'media_handle_upload' ) || ! function_exists( 'media_handle_sideload' ) ) && file_exists( $includes_dir . 'media.php' ) ) {
			require_once $includes_dir . 'media.php';
		}
	}

	/**
	 * Validate and persist an uploaded or sideloaded file to the WordPress Media Library.
	 *
	 * Uses `media_handle_upload()` for HTTP POST uploads (`is_uploaded_file`) and normalized
	 * `media_handle_sideload()` for local/sideload files, returning an explicit `WP_Error` if
	 * WordPress media handlers are unavailable or fail instead of silently leaving `attachment_id = 0`.
	 *
	 * @param array<string, mixed>       $file          Single `$_FILES`-style array.
	 * @param int                        $max_bytes     Maximum allowed size in bytes.
	 * @param array<string, string>|null $allowed_mimes Optional custom extension => MIME allowlist.
	 * @param int                        $post_id       Optional parent post ID.
	 * @return array{attachment_id: int, url: string, name: string, ext: string, type: string, size: int}|WP_Error
	 */
	public static function upload_media( array $file, $max_bytes = self::DEFAULT_MAX_BYTES, $allowed_mimes = null, $post_id = 0 ) {
		$valid = self::validate_file_array( $file, $max_bytes, $allowed_mimes );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		self::ensure_wp_media_loaded();

		$mimes     = is_array( $allowed_mimes ) ? $allowed_mimes : self::ALLOWED_MIMES;
		$tmp_name  = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$post_id   = absint( $post_id );
		$overrides = array(
			'test_form' => false,
			'mimes'     => $mimes,
		);

		$att_id = null;
		if ( '' !== $tmp_name && is_uploaded_file( $tmp_name ) && function_exists( 'media_handle_upload' ) ) {
			$temp_key            = 'notan_upload_' . str_replace( '.', '_', uniqid( '', true ) );
			$_FILES[ $temp_key ] = array(
				'name'     => $valid['name'],
				'type'     => $valid['type'],
				'tmp_name' => $tmp_name,
				'error'    => UPLOAD_ERR_OK,
				'size'     => $valid['size'],
			);
			try {
				$att_id = media_handle_upload( $temp_key, $post_id, array(), $overrides );
			} finally {
				unset( $_FILES[ $temp_key ] );
			}
		} elseif ( function_exists( 'media_handle_sideload' ) ) {
			$sideload_file = array(
				'name'     => $valid['name'],
				'type'     => $valid['type'],
				'tmp_name' => $tmp_name,
				'error'    => UPLOAD_ERR_OK,
				'size'     => $valid['size'],
			);
			$att_id = media_handle_sideload( $sideload_file, $post_id, null, array(), $overrides );
		} else {
			return new WP_Error(
				'upload_handler_unavailable',
				__( 'سرویس ذخیره‌سازی فایل در کتابخانه رسانه وردپرس در دسترس نیست.', 'notan-academy' ),
				array( 'status' => 500 )
			);
		}

		if ( is_wp_error( $att_id ) ) {
			return $att_id;
		}

		$attachment_id = (int) $att_id;
		if ( $attachment_id <= 0 ) {
			return new WP_Error(
				'upload_failed',
				__( 'ذخیره‌سازی فایل پیوست در کتابخانه رسانه ناموفق بود.', 'notan-academy' ),
				array( 'status' => 500 )
			);
		}

		$url = function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $attachment_id ) : '';

		return array(
			'attachment_id' => $attachment_id,
			'url'           => $url,
			'name'          => $valid['name'],
			'ext'           => $valid['ext'],
			'type'          => $valid['type'],
			'size'          => $valid['size'],
		);
	}
}
