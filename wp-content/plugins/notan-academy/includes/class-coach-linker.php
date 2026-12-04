<?php
/**
 * Notan Academy — Coach-to-WordPress User Linker
 *
 * مدیریت اتصال رکوردهای مربیان (wp_notan_coaches) به حساب‌های کاربری وردپرس:
 * - اتصال به حساب کاربری موجود وردپرس
 * - جلوگیری از اتصال یک حساب کاربری به چند مربی به‌صورت پیش‌فرض (قابل کنترل با سیاست مشخص)
 * - حفظ کامل اطلاعات CPT مربی (trainer) و متافیلدهای قبلی
 * - ساخت حساب کاربری جدید وردپرس صرفاً با تأیید صریح مدیر کل
 * - تخصیص نقش ایزوله notan_coach پس از اتصال موفق (با حفظ نقش‌های قبلی)
 *
 * @package NotanAcademy
 * @since   1.0.0
 */

use NotanAcademy\Security\AuditLogger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Notan_Academy_Coach_Linker {

	const OPTION_ALLOW_MULTI_COACH = 'notan_academy_allow_multi_coach_user';

	/**
	 * آیا سیاست فعلی اجازه اتصال یک حساب کاربری وردپرس به چند رکورد مربی را می‌دهد؟
	 * پیش‌فرض: خیر (false).
	 *
	 * @return bool
	 */
	public static function is_multi_coach_user_allowed() {
		return 'yes' === get_option( self::OPTION_ALLOW_MULTI_COACH, 'no' );
	}

	/**
	 * ذخیره سیاست اتصال یک حساب کاربری به چند مربی.
	 *
	 * @param bool $allow مجاز باشد یا خیر.
	 * @return bool
	 */
	public static function set_multi_coach_user_policy( $allow ) {
		$updated = update_option( self::OPTION_ALLOW_MULTI_COACH, $allow ? 'yes' : 'no' );
		$logger  = new AuditLogger();
		$logger->log(
			'coach_multi_user_policy_updated',
			'settings',
			self::OPTION_ALLOW_MULTI_COACH,
			array( 'allow_multi_coach_user' => (bool) $allow ),
			null,
			'notice'
		);
		return $updated;
	}

	/**
	 * دریافت فهرست کامل مربیان از جدول wp_notan_coaches همراه با اطلاعات حساب متصل و وضعیت CPT.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_coaches_with_links() {
		global $wpdb;

		$coaches_table = Notan_Academy_Schema::table( 'coaches' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $coaches_table ) ) !== $coaches_table ) {
			return array();
		}

		$rows = $wpdb->get_results(
			"SELECT * FROM {$coaches_table} ORDER BY id ASC" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$items = array();
		foreach ( $rows as $row ) {
			$uid  = (int) $row->user_id;
			$user = $uid > 0 ? get_userdata( $uid ) : false;
			$post = ( (int) $row->wp_post_id > 0 ) ? get_post( (int) $row->wp_post_id ) : null;

			$items[] = array(
				'id'               => (int) $row->id,
				'user_id'          => $uid,
				'wp_post_id'       => (int) $row->wp_post_id,
				'cpt_exists'       => ( $post instanceof WP_Post && 'trainer' === $post->post_type ),
				'cpt_status'       => ( $post instanceof WP_Post ) ? (string) $post->post_status : '',
				'full_name'        => (string) $row->full_name,
				'specialty'        => (string) $row->specialty,
				'discipline_code'  => (string) $row->discipline_code,
				'experience_label' => (string) $row->experience_label,
				'credential'       => (string) $row->credential,
				'is_active'        => (int) $row->is_active,
				'linked_user'      => ( $user instanceof WP_User ) ? array(
					'id'           => (int) $user->ID,
					'user_login'   => (string) $user->user_login,
					'display_name' => (string) $user->display_name,
					'user_email'   => (string) $user->user_email,
					'roles'        => (array) $user->roles,
					'has_coach_role' => in_array( Notan_Academy_Roles::ROLE_COACH, (array) $user->roles, true ),
				) : null,
			);
		}

		return $items;
	}

	/**
	 * دریافت فهرست کاربران وردپرس قابل انتخاب برای اتصال به مربی.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_wp_users_for_linking() {
		global $wpdb;

		$coaches_table = Notan_Academy_Schema::table( 'coaches' );
		$linked_map    = array();
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $coaches_table ) ) === $coaches_table ) {
			$linked_rows = $wpdb->get_results(
				"SELECT id, user_id, full_name FROM {$coaches_table} WHERE user_id > 0" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
			if ( is_array( $linked_rows ) ) {
				foreach ( $linked_rows as $lr ) {
					$linked_map[ (int) $lr->user_id ] = array(
						'coach_id'   => (int) $lr->id,
						'coach_name' => (string) $lr->full_name,
					);
				}
			}
		}

		$users = get_users(
			array(
				'orderby' => 'display_name',
				'order'   => 'ASC',
				'number'  => 500,
			)
		);

		$out = array();
		foreach ( $users as $u ) {
			if ( ! ( $u instanceof WP_User ) ) {
				continue;
			}
			$out[] = array(
				'id'           => (int) $u->ID,
				'user_login'   => (string) $u->user_login,
				'display_name' => (string) $u->display_name,
				'user_email'   => (string) $u->user_email,
				'roles'        => (array) $u->roles,
				'linked_coach' => isset( $linked_map[ (int) $u->ID ] ) ? $linked_map[ (int) $u->ID ] : null,
			);
		}

		return $out;
	}

	/**
	 * اتصال رکورد مربی به یک حساب کاربری موجود وردپرس.
	 * اطلاعات CPT مربی دست‌نخورده حفظ می‌شود و نقش notan_coach به حساب متصل اضافه می‌گردد.
	 *
	 * @param int $coach_id شناسه رکورد مربی در wp_notan_coaches.
	 * @param int $user_id  شناسه کاربر وردپرس.
	 * @return true|WP_Error
	 */
	public static function link_existing_user( $coach_id, $user_id ) {
		global $wpdb;

		$coach_id      = absint( $coach_id );
		$user_id       = absint( $user_id );
		$coaches_table = Notan_Academy_Schema::table( 'coaches' );

		if ( $coach_id <= 0 || $user_id <= 0 ) {
			return new WP_Error( 'invalid_params', __( 'شناسه مربی یا کاربر وردپرس نامعتبر است.', 'notan-academy' ) );
		}

		$coach = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$coaches_table} WHERE id = %d LIMIT 1", $coach_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		if ( ! $coach ) {
			return new WP_Error( 'coach_not_found', __( 'رکورد مربی مورد نظر در دیتابیس یافت نشد.', 'notan-academy' ) );
		}

		$user = get_userdata( $user_id );
		if ( ! ( $user instanceof WP_User ) ) {
			return new WP_Error( 'user_not_found', __( 'حساب کاربری وردپرس انتخاب‌شده یافت نشد.', 'notan-academy' ) );
		}

		// جلوگیری از اتصال یک حساب کاربری به چند مربی مگر با سیاست صریح
		if ( ! self::is_multi_coach_user_allowed() ) {
			$conflict = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT id, full_name FROM {$coaches_table} WHERE user_id = %d AND id != %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$user_id,
					$coach_id
				)
			);
			if ( $conflict ) {
				return new WP_Error(
					'user_already_linked',
					sprintf(
						/* translators: 1: user login, 2: coach name */
						__( 'حساب کاربری «%1$s» قبلاً به مربی «%2$s» متصل شده است. طبق سیاست فعلی امکان اتصال یک حساب به چند مربی وجود ندارد.', 'notan-academy' ),
						$user->user_login,
						$conflict->full_name
					)
				);
			}
		}

		// بروزرسانی اتصال بدون دست‌کاری فیلدهای CPT (wp_post_id، نام، تخصص و سوابق حفظ می‌شوند)
		$updated = $wpdb->update(
			$coaches_table,
			array(
				'user_id'    => $user_id,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $coach_id ),
			array( '%d', '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return new WP_Error( 'db_error', __( 'خطا در ذخیره‌سازی اتصال مربی در دیتابیس.', 'notan-academy' ) );
		}

		// اعطای نقش notan_coach و حذف نقش متعارض ورزشکار برای کاربران غیرمدیر (با حفظ سایر نقش‌های ایمن)
		Notan_Academy_Roles::register_roles_and_caps();
		if ( ! in_array( Notan_Academy_Roles::ROLE_COACH, (array) $user->roles, true ) ) {
			$user->add_role( Notan_Academy_Roles::ROLE_COACH );
		}

		$removed_athlete_role = false;
		if (
			! user_can( $user->ID, 'manage_options' )
			&& ! user_can( $user->ID, 'notan_manage_academy' )
			&& in_array( Notan_Academy_Roles::ROLE_ATHLETE, (array) $user->roles, true )
		) {
			$user->remove_role( Notan_Academy_Roles::ROLE_ATHLETE );
			$removed_athlete_role = true;
		}

		$logger = new AuditLogger();
		$logger->log(
			'coach_linked_existing_user',
			'coach',
			$coach_id,
			array(
				'linked_user_id'       => $user_id,
				'removed_athlete_role' => $removed_athlete_role,
			),
			null,
			'notice'
		);

		return true;
	}

	/**
	 * ساخت حساب کاربری جدید وردپرس برای مربی (فقط با تأیید صریح مدیر) و اتصال خودکار آن.
	 *
	 * @param int                  $coach_id  شناسه مربی در جدول wp_notan_coaches.
	 * @param array<string, mixed> $args      اطلاعات حساب جدید (user_login, user_email, display_name, notify).
	 * @param bool                 $confirmed تأیید صریح مدیر کل.
	 * @return int|WP_Error شناسه کاربر ساخته‌شده یا خطا.
	 */
	public static function create_and_link_user( $coach_id, $args, $confirmed = false ) {
		global $wpdb;

		if ( true !== $confirmed ) {
			return new WP_Error( 'confirmation_required', __( 'ساخت حساب کاربری جدید تنها با تأیید صریح مدیر مجاز است.', 'notan-academy' ) );
		}

		if ( ! current_user_can( 'create_users' ) || ! current_user_can( 'notan_manage_academy' ) ) {
			return new WP_Error( 'insufficient_caps', __( 'شما مجوز ساخت حساب کاربری جدید را ندارید.', 'notan-academy' ) );
		}

		$coach_id      = absint( $coach_id );
		$coaches_table = Notan_Academy_Schema::table( 'coaches' );
		$coach         = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$coaches_table} WHERE id = %d LIMIT 1", $coach_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		if ( ! $coach ) {
			return new WP_Error( 'coach_not_found', __( 'رکورد مربی یافت نشد.', 'notan-academy' ) );
		}

		if ( (int) $coach->user_id > 0 ) {
			return new WP_Error( 'already_linked', __( 'این مربی هم‌اکنون به یک حساب کاربری متصل است. ابتدا اتصال قبلی را بررسی یا جدا کنید.', 'notan-academy' ) );
		}

		$user_login   = isset( $args['user_login'] ) ? sanitize_user( (string) $args['user_login'], true ) : '';
		$user_email   = isset( $args['user_email'] ) ? sanitize_email( (string) $args['user_email'] ) : '';
		$display_name = isset( $args['display_name'] ) && '' !== trim( (string) $args['display_name'] )
			? sanitize_text_field( (string) $args['display_name'] )
			: (string) $coach->full_name;
		$notify       = ! empty( $args['notify'] );

		if ( '' === $user_login || ! validate_username( $user_login ) ) {
			return new WP_Error( 'invalid_username', __( 'نام کاربری واردشده معتبر نیست.', 'notan-academy' ) );
		}
		if ( '' === $user_email || ! is_email( $user_email ) ) {
			return new WP_Error( 'invalid_email', __( 'ایمیل واردشده معتبر نیست.', 'notan-academy' ) );
		}
		if ( username_exists( $user_login ) ) {
			return new WP_Error( 'username_exists', __( 'این نام کاربری قبلاً ثبت شده است؛ می‌توانید از بخش «اتصال به حساب موجود» آن را انتخاب کنید.', 'notan-academy' ) );
		}
		if ( email_exists( $user_email ) ) {
			return new WP_Error( 'email_exists', __( 'این ایمیل قبلاً در وردپرس ثبت شده است؛ می‌توانید از بخش «اتصال به حساب موجود» کاربر متناظر را متصل کنید.', 'notan-academy' ) );
		}

		Notan_Academy_Roles::register_roles_and_caps();

		$new_user_id = wp_insert_user(
			array(
				'user_login'   => $user_login,
				'user_email'   => $user_email,
				'user_pass'    => wp_generate_password( 16, true, true ),
				'display_name' => $display_name,
				'first_name'   => $display_name,
				'role'         => Notan_Academy_Roles::ROLE_COACH,
			)
		);

		if ( is_wp_error( $new_user_id ) ) {
			return $new_user_id;
		}

		$link_result = self::link_existing_user( $coach_id, (int) $new_user_id );
		if ( is_wp_error( $link_result ) ) {
			// This ID was created immediately above by this request; never delete an existing account.
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( (int) $new_user_id );
			// wp_delete_user() has no reliable return value across supported WP versions.
			if ( get_userdata( (int) $new_user_id ) ) {
				return new WP_Error(
					'coach_user_link_failed_cleanup_failed',
					sprintf(
						/* translators: 1: original error, 2: newly-created user ID. */
						__( '%1$s همچنین حذف حساب تازه‌ساخته‌شده با شناسه %2$d ناموفق بود؛ لطفاً آن را بررسی کنید.', 'notan-academy' ),
						$link_result->get_error_message(),
						(int) $new_user_id
					)
				);
			}
			return $link_result;
		}

		if ( $notify && function_exists( 'wp_new_user_notification' ) ) {
			wp_new_user_notification( (int) $new_user_id, null, 'user' );
		}

		$logger = new AuditLogger();
		$logger->log(
			'coach_created_new_user',
			'coach',
			$coach_id,
			array( 'created_user_id' => (int) $new_user_id ),
			null,
			'notice'
		);

		return (int) $new_user_id;
	}

	/**
	 * قطع اتصال مربی از حساب کاربری بدون حذف کاربر وردپرس یا پست CPT مربی.
	 *
	 * @param int $coach_id شناسه رکورد مربی.
	 * @return bool
	 */
	public static function unlink_coach_user( $coach_id ) {
		global $wpdb;

		$coach_id      = absint( $coach_id );
		$coaches_table = Notan_Academy_Schema::table( 'coaches' );

		$updated = $wpdb->update(
			$coaches_table,
			array(
				'user_id'    => 0,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $coach_id ),
			array( '%d', '%s' ),
			array( '%d' )
		);

		if ( false !== $updated ) {
			$logger = new AuditLogger();
			$logger->log( 'coach_unlinked_user', 'coach', $coach_id, array(), null, 'notice' );
		}

		return false !== $updated;
	}
}
