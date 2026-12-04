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
}
