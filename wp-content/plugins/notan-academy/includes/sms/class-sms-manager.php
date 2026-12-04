<?php
/**
 * Notan Academy — Provider-Based SMS Manager & Timezone-Aware Friday Cron
 *
 * مدیریت متمرکز ارسال پیامک بر پایه رویدادها و رابط ارائه‌دهندگان (Provider-based):
 * - پشتیبانی از ۷ رویداد اصلی آکادمی + آمادگی کامل برای OTP ورود (اختیاری)
 * - زمان‌بندی یادآوری جمعه‌ها مطابق timezone وردپرس (wp_timezone) و ساعت قابل تنظیم توسط مدیر
 * - محدودیت سخت‌گیرانه ضدتکرار هفتگی: حداکثر ۱ یادآوری اصلی + حداکثر ۱ یادآوری مجدد برای هر ورزشکار در هفته
 * - ثبت تمام تلاش‌های ارسال و وضعیت هر پیامک در جدول wp_notan_sms_logs
 *
 * @package NotanAcademy
 * @since   1.0.0
 */

use NotanAcademy\Security\AuditLogger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Notan_Academy_SMS_Manager {

	const OPTION_SETTINGS          = 'notan_academy_sms_settings';
	const USER_META_FRIDAY_TRACKER = '_notan_academy_friday_reminder_state';

	const EVENT_FRIDAY_REPORT_REMINDER = 'weekly_report_reminder_friday';
	const EVENT_SUBSCRIPTION_RENEWAL   = 'subscription_renewal_reminder';
	const EVENT_SUBSCRIPTION_EXPIRED   = 'subscription_expired';
	const EVENT_REGISTRATION_PAYMENT   = 'registration_and_payment_success';
	const EVENT_PROGRAM_ASSIGNED       = 'training_program_assigned';
	const EVENT_REPORT_SUBMITTED       = 'weekly_report_submitted';
	const EVENT_COACH_REPLIED          = 'coach_report_replied';
	const EVENT_OTP_LOGIN              = 'otp_login';

	/**
	 * ثبت هوک‌های زمان‌بندی و ارسال پیامک.
	 */
	public function init() {
		add_action( 'notan_academy_daily_subscription_check', array( $this, 'handle_daily_subscription_cron' ) );
		add_action( 'notan_academy_weekly_friday_reminder', array( $this, 'handle_friday_primary_cron' ) );
		add_action( 'notan_academy_weekly_friday_followup', array( $this, 'handle_friday_followup_cron' ) );
	}

	/**
	 * فهرست رسمی رویدادهای پیامکی آکادمی نوتان.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_events_registry() {
		return array(
			self::EVENT_FRIDAY_REPORT_REMINDER => array(
				'label'            => __( 'یادآوری ارسال گزارش هفتگی (جمعه‌ها)', 'notan-academy' ),
				'description'      => __( 'ارسال خودکار به ورزشکاران دارای برنامه فعال در روز جمعه (حداکثر ۱ یادآوری اصلی + ۱ یادآوری مجدد در هفته).', 'notan-academy' ),
				'default_enabled'  => true,
				'default_template' => 'ورزشکار گرامی {name}، لطفاً گزارش تمرینی هفته جاری خود را تا پایان امروز در پنل آکادمی نوتان ثبت کنید.',
			),
			self::EVENT_SUBSCRIPTION_RENEWAL   => array(
				'label'            => __( 'یادآوری تمدید اشتراک پیش از انقضا', 'notan-academy' ),
				'description'      => __( 'اطلاع‌رسانی به ورزشکار پیش از پایان مهلت اشتراک (بر اساس آستانه روزهای هشدار).', 'notan-academy' ),
				'default_enabled'  => true,
				'default_template' => '{name} عزیز، تنها {days} روز تا پایان اشتراک «{plan}» شما در آکادمی نوتان باقی مانده است.',
			),
			self::EVENT_SUBSCRIPTION_EXPIRED   => array(
				'label'            => __( 'اطلاع‌رسانی انقضای اشتراک', 'notan-academy' ),
				'description'      => __( 'ارسال در زمان پایان اعتبار اشتراک برای یادآوری تمدید در پنل.', 'notan-academy' ),
				'default_enabled'  => true,
				'default_template' => '{name} عزیز، اعتبار اشتراک «{plan}» شما به پایان رسید. جهت تداوم دسترسی به برنامه، اشتراک خود را تمدید کنید.',
			),
			self::EVENT_REGISTRATION_PAYMENT   => array(
				'label'            => __( 'تایید ثبت‌نام و پرداخت موفق', 'notan-academy' ),
				'description'      => __( 'ارسال بلافاصله پس از تکمیل سفارش ثبت‌نام دوره یا تمدید اشتراک.', 'notan-academy' ),
				'default_enabled'  => true,
				'default_template' => '{name} عزیز، ثبت‌نام و پرداخت سفارش #{order_id} در آکادمی نوتان با موفقیت تایید شد.',
			),
			self::EVENT_PROGRAM_ASSIGNED       => array(
				'label'            => __( 'تخصیص یا بروزرسانی برنامه تمرینی', 'notan-academy' ),
				'description'      => __( 'اطلاع‌رسانی به ورزشکار پس از ثبت برنامه تمرینی جدید توسط مربی.', 'notan-academy' ),
				'default_enabled'  => true,
				'default_template' => '{name} عزیز، برنامه تمرینی جدید «{plan}» توسط مربی شما در پنل آکادمی نوتان ثبت شد.',
			),
			self::EVENT_REPORT_SUBMITTED       => array(
				'label'            => __( 'تایید ثبت گزارش هفتگی ورزشکار', 'notan-academy' ),
				'description'      => __( 'ارسال تایید ثبت گزارش و/یا اطلاع به مربی اختصاصی ورزشکار.', 'notan-academy' ),
				'default_enabled'  => true,
				'default_template' => 'گزارش هفتگی {name} در آکادمی نوتان ثبت شد و برای بررسی مربی ارسال گردید.',
			),
			self::EVENT_COACH_REPLIED          => array(
				'label'            => __( 'اطلاع‌رسانی پاسخ مربی به گزارش هفتگی', 'notan-academy' ),
				'description'      => __( 'اطلاع‌رسانی به ورزشکار هنگام ثبت بازخورد و پاسخ مربی روی گزارش.', 'notan-academy' ),
				'default_enabled'  => true,
				'default_template' => '{name} عزیز، مربی به گزارش هفتگی شما پاسخ داد. برای مشاهده بازخورد وارد پنل نوتان شوید.',
			),
			self::EVENT_OTP_LOGIN              => array(
				'label'            => __( 'کد تایید ورود با موبایل (OTP اختیاری)', 'notan-academy' ),
				'description'      => __( 'زیرساخت آماده ارسال کد یک‌بارمصرف در صورت فعال‌سازی ورود پیامکی.', 'notan-academy' ),
				'default_enabled'  => false,
				'default_template' => 'کد ورود شما به آکادمی نوتان: {code}',
			),
		);
	}

	/**
	 * دریافت تنظیمات فعلی سیستم پیامک و زمان‌بندی جمعه با مقادیر پیش‌فرض ایمن.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_static_settings() {
		$defaults = array(
			'provider'                       => 'null_log',
			'otp_enabled'                    => false,
			'renewal_warning_days'           => 5,
			'reminder_day_of_week'           => 5,
			'friday_reminder_time'           => '10:00',
			'friday_second_reminder_enabled' => true,
			'friday_second_reminder_time'    => '18:00',
			'events'                         => array(),
			'template_codes'                 => array(),
		);

		foreach ( self::get_events_registry() as $event_key => $meta ) {
			$defaults['events'][ $event_key ]         = ! empty( $meta['default_enabled'] );
			$defaults['template_codes'][ $event_key ] = '';
		}

		$saved = get_option( self::OPTION_SETTINGS, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$saved_events             = isset( $saved['events'] ) && is_array( $saved['events'] ) ? $saved['events'] : array();
		$merged                   = wp_parse_args( $saved, $defaults );
		$merged['events']         = wp_parse_args( $saved_events, $defaults['events'] );
		if ( ! empty( $merged['otp_enabled'] ) && ! array_key_exists( self::EVENT_OTP_LOGIN, $saved_events ) ) {
			$merged['events'][ self::EVENT_OTP_LOGIN ] = true;
		}
		$merged['template_codes'] = wp_parse_args( isset( $saved['template_codes'] ) && is_array( $saved['template_codes'] ) ? $saved['template_codes'] : array(), $defaults['template_codes'] );

		return $merged;
	}

	/**
	 * دریافت تنظیمات فعلی (متد نمونه).
	 *
	 * @return array<string, mixed>
	 */
	public function get_settings() {
		return self::get_static_settings();
	}

	/**
	 * اعتبارسنجی فرمت ساعت HH:MM.
	 *
	 * @param string $time     ساعت ورودی.
	 * @param string $fallback مقدار جایگزین.
	 * @return string
	 */
	public static function sanitize_hhmm( $time, $fallback = '10:00' ) {
		$clean = trim( (string) $time );
		if ( preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $clean ) ) {
			return $clean;
		}
		return $fallback;
	}

	/**
	 * اعتبارسنجی یکپارچه ساعت‌های یادآوری اصلی و دوم جمعه‌ها.
	 * در صورت فعال بودن یادآوری دوم، ساعت آن باید اکیداً بعد از یادآوری اصلی باشد و هیچ‌گاه هم‌زمان نباشند.
	 *
	 * @param string $primary_raw      ساعت یادآوری اصلی.
	 * @param string $followup_raw     ساعت یادآوری دوم.
	 * @param bool   $followup_enabled آیا یادآوری دوم فعال است؟
	 * @return array{primary_time: string, followup_time: string}|WP_Error
	 */
	public static function validate_friday_times( $primary_raw, $followup_raw, $followup_enabled = true ) {
		$primary_clean = trim( (string) $primary_raw );
		if ( ! preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $primary_clean ) ) {
			return new WP_Error(
				'invalid_primary_time',
				__( 'ساعت یادآوری اصلی جمعه‌ها نامعتبر است. لطفاً یک زمان معتبر در قالب HH:MM وارد کنید.', 'notan-academy' )
			);
		}

		$followup_clean = trim( (string) $followup_raw );
		if ( ! $followup_enabled ) {
			return array(
				'primary_time'  => $primary_clean,
				'followup_time' => preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $followup_clean ) ? $followup_clean : '18:00',
			);
		}

		if ( ! preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $followup_clean ) ) {
			return new WP_Error(
				'invalid_followup_time',
				__( 'ساعت یادآوری دوم جمعه‌ها نامعتبر است. لطفاً یک زمان معتبر در قالب HH:MM وارد کنید.', 'notan-academy' )
			);
		}

		if ( '23:59' === $primary_clean ) {
			return new WP_Error(
				'no_later_followup_slot',
				__( 'زمانی که ساعت یادآوری اصلی روی ۲۳:۵۹ تنظیم شده باشد، هیچ زمان دیرتری در همان روز جمعه برای یادآوری دوم وجود ندارد. برای فعال بودن یادآوری دوم، ساعت یادآوری اصلی را حداکثر تا ۲۳:۵۸ تنظیم کنید یا یادآوری دوم را غیرفعال نمایید.', 'notan-academy' )
			);
		}

		if ( $followup_clean <= $primary_clean ) {
			return new WP_Error(
				'followup_not_after_primary',
				__( 'ساعت یادآوری دوم جمعه‌ها باید حتماً بعد از ساعت یادآوری اصلی باشد. دو رویداد نمی‌توانند زمان یکسان یا معکوس داشته باشند.', 'notan-academy' )
			);
		}

		return array(
			'primary_time'  => $primary_clean,
			'followup_time' => $followup_clean,
		);
	}

	/**
	 * ذخیره ایمن تنظیمات پیامک و زمان‌بندی مجدد Cron جمعه‌ها مطابق timezone وردپرس.
	 * در صورت بروز خطای اعتبارسنجی، تنظیمات قبلی بدون تغییر حفظ می‌شوند.
	 *
	 * @param array<string, mixed> $new_settings تنظیمات جدید.
	 * @return bool|WP_Error
	 */
	public function update_settings( $new_settings ) {
		$current   = $this->get_settings();
		$registry  = self::get_events_registry();
		$providers = $this->get_providers();

		$followup_enabled = ! empty( $new_settings['friday_second_reminder_enabled'] );
		$raw_primary      = isset( $new_settings['friday_reminder_time'] ) ? (string) $new_settings['friday_reminder_time'] : (string) $current['friday_reminder_time'];
		$raw_followup     = isset( $new_settings['friday_second_reminder_time'] ) ? (string) $new_settings['friday_second_reminder_time'] : (string) $current['friday_second_reminder_time'];

		$validated_times = self::validate_friday_times( $raw_primary, $raw_followup, $followup_enabled );
		if ( is_wp_error( $validated_times ) ) {
			return $validated_times;
		}

		$provider_key = isset( $new_settings['provider'] ) ? sanitize_key( (string) $new_settings['provider'] ) : (string) $current['provider'];
		if ( ! isset( $providers[ $provider_key ] ) ) {
			$provider_key = 'null_log';
		}

		$events_out         = array();
		$template_codes_out = array();
		foreach ( $registry as $event_key => $meta ) {
			$events_out[ $event_key ]         = ! empty( $new_settings['events'][ $event_key ] );
			$template_codes_out[ $event_key ] = isset( $new_settings['template_codes'][ $event_key ] )
				? sanitize_text_field( (string) $new_settings['template_codes'][ $event_key ] )
				: '';
		}

		$sanitized = array(
			'provider'                       => $provider_key,
			'otp_enabled'                    => ! empty( $new_settings['otp_enabled'] ),
			'renewal_warning_days'           => max( 1, min( 60, absint( isset( $new_settings['renewal_warning_days'] ) ? $new_settings['renewal_warning_days'] : 5 ) ) ),
			'reminder_day_of_week'           => isset( $new_settings['reminder_day_of_week'] ) ? max( 0, min( 6, absint( $new_settings['reminder_day_of_week'] ) ) ) : (int) ( $current['reminder_day_of_week'] ?? 5 ),
			'friday_reminder_time'           => $validated_times['primary_time'],
			'friday_second_reminder_enabled' => $followup_enabled,
			'friday_second_reminder_time'    => $validated_times['followup_time'],
			'events'                         => $events_out,
			'template_codes'                 => $template_codes_out,
		);

		$updated = update_option( self::OPTION_SETTINGS, $sanitized );
		self::reschedule_friday_cron();

		$logger = new AuditLogger();
		$logger->log(
			'sms_settings_updated',
			'settings',
			self::OPTION_SETTINGS,
			array(
				'provider'                       => $provider_key,
				'friday_reminder_time'           => $validated_times['primary_time'],
				'friday_second_reminder_enabled' => $followup_enabled,
				'friday_second_reminder_time'    => $validated_times['followup_time'],
			),
			null,
			'notice'
		);

		return $updated;
	}

	/**
	 * محاسبه هماهنگ زمان‌بندی یک تاریخ جمعه مشترک برای یادآوری اصلی و یادآوری دوم مطابق wp_timezone().
	 * اگر زمان یادآوری اصلی در جمعه جاری گذشته باشد، هر دو رویداد به جمعه هفته آینده منتقل می‌شوند.
	 * در صورت نامعتبر بودن ساعت یادآوری دوم نسبت به اصلی (یا نبود زمان دیرتر در همان روز)، WP_Error برمی‌گرداند.
	 *
	 * @param string                 $primary_hhmm     ساعت یادآوری اصلی (HH:MM).
	 * @param string                 $followup_hhmm    ساعت یادآوری دوم (HH:MM).
	 * @param bool                   $followup_enabled آیا یادآوری دوم فعال است؟
	 * @param DateTimeImmutable|null $now              زمان مرجع اختیاری برای تست قطعی.
	 * @return array{primary_ts: int, followup_ts: int|null, friday_date: string, timezone: string}|WP_Error
	 */
	public static function calculate_friday_schedule( $primary_hhmm, $followup_hhmm, $followup_enabled = true, $now = null ) {
		$validated = self::validate_friday_times( $primary_hhmm, $followup_hhmm, $followup_enabled );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}

		$tz = wp_timezone();
		if ( $now instanceof DateTimeImmutable ) {
			$now = $now->setTimezone( $tz );
		} else {
			$now = new DateTimeImmutable( 'now', $tz );
		}

		list( $p_hour, $p_minute ) = array_map( 'intval', explode( ':', $validated['primary_time'] ) );

		$day_of_week = (int) $now->format( 'w' ); // 0 = Sunday ... 5 = Friday
		$days_ahead  = ( 5 - $day_of_week + 7 ) % 7;

		$primary_dt = $now->modify( '+' . $days_ahead . ' days' )->setTime( $p_hour, $p_minute, 0 );
		if ( $primary_dt->getTimestamp() <= $now->getTimestamp() ) {
			$primary_dt = $primary_dt->modify( '+7 days' );
		}

		$primary_ts  = $primary_dt->getTimestamp();
		$followup_ts = null;
		if ( $followup_enabled ) {
			list( $f_hour, $f_minute ) = array_map( 'intval', explode( ':', $validated['followup_time'] ) );
			$followup_dt               = $primary_dt->setTime( $f_hour, $f_minute, 0 );
			$followup_ts               = $followup_dt->getTimestamp();

			if ( $followup_ts <= $primary_ts ) {
				return new WP_Error(
					'identical_or_invalid_timestamps',
					__( 'زمان اجرای یادآوری دوم نمی‌تواند برابر یا قبل از زمان یادآوری اصلی باشد.', 'notan-academy' )
				);
			}
		}

		return array(
			'primary_ts'  => $primary_ts,
			'followup_ts' => $followup_ts,
			'friday_date' => $primary_dt->format( 'Y-m-d' ),
			'timezone'    => $tz->getName(),
		);
	}

	/**
	 * تنظیم یا بازتنظیم هماهنگ زمان‌بندی Cron یادآوری اصلی و مجدد جمعه‌ها روی یک تاریخ جمعه مشترک مطابق wp_timezone().
	 */
	public static function reschedule_friday_cron() {
		$settings = self::get_static_settings();

		wp_clear_scheduled_hook( 'notan_academy_weekly_friday_reminder' );
		wp_clear_scheduled_hook( 'notan_academy_weekly_friday_followup' );

		$followup_enabled = ! empty( $settings['friday_second_reminder_enabled'] );
		$schedule         = self::calculate_friday_schedule(
			(string) $settings['friday_reminder_time'],
			(string) $settings['friday_second_reminder_time'],
			$followup_enabled
		);

		if ( is_wp_error( $schedule ) ) {
			// محافظت احتیاطی: در صورت وجود تنظیم ناسازگار قدیمی در دیتابیس، فقط یادآوری اصلی را زمان‌بندی کن تا دو Cron هم‌زمان نشوند
			$fallback_schedule = self::calculate_friday_schedule(
				self::sanitize_hhmm( (string) $settings['friday_reminder_time'], '10:00' ),
				'18:00',
				false
			);
			if ( ! is_wp_error( $fallback_schedule ) ) {
				wp_schedule_event( $fallback_schedule['primary_ts'], 'weekly', 'notan_academy_weekly_friday_reminder' );
			}
			return;
		}

		wp_schedule_event( $schedule['primary_ts'], 'weekly', 'notan_academy_weekly_friday_reminder' );

		if ( $followup_enabled && null !== $schedule['followup_ts'] && $schedule['followup_ts'] > $schedule['primary_ts'] ) {
			wp_schedule_event( $schedule['followup_ts'], 'weekly', 'notan_academy_weekly_friday_followup' );
		}
	}

	/**
	 * دریافت تمام ارائه‌دهندگان ثبت‌شده پیامک.
	 *
	 * @return array<string, Notan_Academy_SMS_Provider_Interface>
	 */
	public function get_providers() {
		$providers = array(
			'null_log' => new Notan_Academy_SMS_Null_Log_Provider(),
		);

		$filtered = apply_filters( 'notan_academy_sms_providers', $providers );
		if ( ! is_array( $filtered ) ) {
			return $providers;
		}

		$valid = array();
		foreach ( $filtered as $key => $instance ) {
			if ( $instance instanceof Notan_Academy_SMS_Provider_Interface ) {
				$valid[ sanitize_key( (string) $key ) ] = $instance;
			}
		}

		return ! empty( $valid ) ? $valid : $providers;
	}

	/**
	 * دریافت ارائه‌دهنده فعال فعلی.
	 *
	 * @return Notan_Academy_SMS_Provider_Interface
	 */
	public function get_active_provider() {
		$settings  = $this->get_settings();
		$providers = $this->get_providers();
		$key       = isset( $settings['provider'] ) ? (string) $settings['provider'] : 'null_log';

		if ( isset( $providers[ $key ] ) ) {
			return $providers[ $key ];
		}

		return reset( $providers );
	}

	/**
	 * آیا قابلیت ورود OTP فعال است؟
	 *
	 * @return bool
	 */
	public function is_otp_enabled() {
		$settings = $this->get_settings();
		return ! empty( $settings['otp_enabled'] ) && ! empty( $settings['events'][ self::EVENT_OTP_LOGIN ] );
	}

	/**
	 * نرمال‌سازی شماره موبایل ایران به فرمت استاندارد 09xxxxxxxxx.
	 *
	 * @param string $phone شماره خام.
	 * @return string
	 */
	public static function normalize_iran_phone( $phone ) {
		$fa_en = array(
			'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
			'۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
			'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
			'٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
		);

		$clean = strtr( trim( (string) $phone ), $fa_en );
		$clean = (string) preg_replace( '/[^\d]/', '', $clean );
		if ( '' === $clean ) {
			return '';
		}

		if ( 0 === strpos( $clean, '0098' ) ) {
			$clean = '0' . substr( $clean, 4 );
		} elseif ( 0 === strpos( $clean, '98' ) && 12 === strlen( $clean ) ) {
			$clean = '0' . substr( $clean, 2 );
		} elseif ( 0 === strpos( $clean, '9' ) && 10 === strlen( $clean ) ) {
			$clean = '0' . $clean;
		}

		if ( preg_match( '/^09\d{9}$/', $clean ) ) {
			return $clean;
		}

		return '';
	}

	/**
	 * ارسال پیامک برای یک رویداد مشخص و ثبت کامل نتیجه در دیتابیس.
	 *
	 * @param string               $event_key کلید رویداد.
	 * @param int                  $user_id   شناسه کاربر مرتبط.
	 * @param string               $phone     شماره موبایل.
	 * @param array<string, mixed> $tokens    پارامترهای متن/الگو.
	 * @return array<string, mixed>
	 */
	public function send_event( $event_key, $user_id, $phone, $tokens = array() ) {
		$event_key = sanitize_key( (string) $event_key );
		$user_id   = absint( $user_id );
		$registry  = self::get_events_registry();
		$settings  = $this->get_settings();

		if ( ! isset( $registry[ $event_key ] ) ) {
			return array(
				'success' => false,
				'status'  => 'invalid_event',
				'message' => __( 'رویداد پیامکی نامعتبر است.', 'notan-academy' ),
			);
		}

		if ( empty( $settings['events'][ $event_key ] ) ) {
			return array(
				'success' => false,
				'status'  => 'disabled',
				'message' => __( 'ارسال پیامک برای این رویداد در تنظیمات غیرفعال است.', 'notan-academy' ),
			);
		}

		$normalized_phone = self::normalize_iran_phone( (string) $phone );
		if ( '' === $normalized_phone && $user_id > 0 ) {
			$normalized_phone = $this->resolve_user_phone( $user_id );
		}

		$message       = $this->render_event_message( $event_key, $tokens );
		$provider      = $this->get_active_provider();
		$template_code = isset( $settings['template_codes'][ $event_key ] ) ? (string) $settings['template_codes'][ $event_key ] : '';

		if ( '' === $normalized_phone ) {
			$this->insert_log(
				$user_id,
				'',
				$event_key,
				$provider->get_key(),
				$template_code,
				$message,
				'skipped_no_phone',
				__( 'شماره موبایل معتبر برای کاربر یافت نشد.', 'notan-academy' )
			);
			return array(
				'success' => false,
				'status'  => 'skipped_no_phone',
				'message' => __( 'شماره موبایل معتبر برای کاربر ثبت نشده است.', 'notan-academy' ),
			);
		}

		if ( '' !== $template_code ) {
			$result = $provider->send_pattern( $normalized_phone, $template_code, $tokens );
		} else {
			$result = $provider->send_text( $normalized_phone, $message );
		}

		$log_status = isset( $result['status'] ) ? sanitize_key( (string) $result['status'] ) : ( ! empty( $result['success'] ) ? 'sent' : 'failed' );
		$raw_resp   = isset( $result['raw_response'] )
			? ( is_string( $result['raw_response'] ) ? $result['raw_response'] : (string) wp_json_encode( $result['raw_response'], JSON_UNESCAPED_UNICODE ) )
			: ( isset( $result['message'] ) ? (string) $result['message'] : '' );

		$this->insert_log(
			$user_id,
			$normalized_phone,
			$event_key,
			$provider->get_key(),
			$template_code,
			$message,
			$log_status,
			$raw_resp
		);

		return $result;
	}

	/**
	 * یافتن شماره موبایل کاربر از پروفایل ورزشکار یا فیلدهای استاندارد ووکامرس/وردپرس.
	 *
	 * @param int $user_id شناسه کاربر.
	 * @return string
	 */
	public function resolve_user_phone( $user_id ) {
		global $wpdb;
		$user_id = absint( $user_id );
		if ( ! $user_id ) {
			return '';
		}

		$athletes_table = Notan_Academy_Schema::table( 'athletes' );
		$exists         = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $athletes_table ) ) === $athletes_table );
		if ( $exists ) {
			$mobile     = $wpdb->get_var(
				$wpdb->prepare( "SELECT mobile FROM {$athletes_table} WHERE user_id = %d LIMIT 1", $user_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
			$normalized = self::normalize_iran_phone( (string) $mobile );
			if ( '' !== $normalized ) {
				return $normalized;
			}
		}

		foreach ( array( 'billing_phone', 'notan_mobile', 'mobile' ) as $meta_key ) {
			$val        = (string) get_user_meta( $user_id, $meta_key, true );
			$normalized = self::normalize_iran_phone( $val );
			if ( '' !== $normalized ) {
				return $normalized;
			}
		}

		return '';
	}

	/**
	 * جایگذاری پارامترها در متن قالب رویداد.
	 *
	 * @param string               $event_key کلید رویداد.
	 * @param array<string, mixed> $tokens    توکن‌ها.
	 * @return string
	 */
	private function render_event_message( $event_key, $tokens ) {
		$registry = self::get_events_registry();
		$template = isset( $registry[ $event_key ]['default_template'] ) ? (string) $registry[ $event_key ]['default_template'] : '';

		if ( ! is_array( $tokens ) || empty( $tokens ) ) {
			return $template;
		}

		$replace = array();
		foreach ( $tokens as $k => $v ) {
			$replace[ '{' . (string) $k . '}' ] = (string) $v;
		}

		return strtr( $template, $replace );
	}

	/**
	 * ثبت ردیف لاگ در جدول wp_notan_sms_logs.
	 */
	private function insert_log( $user_id, $phone, $event_key, $provider_key, $template_code, $message, $status, $response ) {
		global $wpdb;

		$table = Notan_Academy_Schema::table( 'sms_logs' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return;
		}

		$wpdb->insert(
			$table,
			array(
				'user_id'           => absint( $user_id ),
				'phone'             => sanitize_text_field( (string) $phone ),
				'event_key'         => sanitize_key( (string) $event_key ),
				'provider_key'      => sanitize_key( (string) $provider_key ),
				'template_code'     => sanitize_text_field( (string) $template_code ),
				'message'           => sanitize_textarea_field( (string) $message ),
				'status'            => sanitize_key( (string) $status ),
				'provider_response' => (string) $response,
				'created_at'        => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * دریافت آخرین لاگ‌های پیامک از دیتابیس.
	 *
	 * @param int $limit حداکثر تعداد ردیف.
	 * @return array<int, object>
	 */
	public function get_recent_logs( $limit = 30 ) {
		global $wpdb;

		$table = Notan_Academy_Schema::table( 'sms_logs' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return array();
		}

		$limit = max( 1, min( 200, absint( $limit ) ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$limit
			)
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * هوک روزانه بررسی اشتراک‌های نزدیک به انقضا یا منقضی‌شده.
	 */
	public function handle_daily_subscription_cron() {
		global $wpdb;

		$subs_table = Notan_Academy_Schema::table( 'subscriptions' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $subs_table ) ) !== $subs_table ) {
			return;
		}

		$settings     = $this->get_settings();
		$warning_days = max( 1, absint( $settings['renewal_warning_days'] ) );
		$today        = wp_date( 'Y-m-d' );
		$warn_until   = wp_date( 'Y-m-d', current_time( 'timestamp' ) + ( $warning_days * DAY_IN_SECONDS ) );

		$expiring_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$subs_table}
				 WHERE status = 'active'
				   AND expiry_date IS NOT NULL
				   AND expiry_date >= %s
				   AND expiry_date <= %s
				   AND notified_expiring_at IS NULL", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$today,
				$warn_until
			)
		);

		if ( is_array( $expiring_rows ) ) {
			foreach ( $expiring_rows as $sub ) {
				$user = get_userdata( (int) $sub->user_id );
				if ( ! ( $user instanceof WP_User ) ) {
					continue;
				}
				$days = max( 0, (int) floor( ( strtotime( (string) $sub->expiry_date . ' 00:00:00' ) - strtotime( $today . ' 00:00:00' ) ) / DAY_IN_SECONDS ) );
				$this->send_event(
					self::EVENT_SUBSCRIPTION_RENEWAL,
					(int) $sub->user_id,
					'',
					array(
						'name' => (string) $user->display_name,
						'plan' => '' !== (string) $sub->plan_title ? (string) $sub->plan_title : __( 'اشتراک باشگاه نوتان', 'notan-academy' ),
						'days' => Notan_Academy_Jalali::to_persian_digits( $days ),
					)
				);
				$wpdb->update(
					$subs_table,
					array( 'notified_expiring_at' => current_time( 'mysql' ) ),
					array( 'id' => (int) $sub->id ),
					array( '%s' ),
					array( '%d' )
				);
			}
		}

		$expired_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$subs_table}
				 WHERE status = 'active'
				   AND expiry_date IS NOT NULL
				   AND expiry_date < %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$today
			)
		);

		if ( is_array( $expired_rows ) ) {
			foreach ( $expired_rows as $sub ) {
				$wpdb->update(
					$subs_table,
					array(
						'status'              => 'expired',
						'notified_expired_at' => current_time( 'mysql' ),
						'updated_at'          => current_time( 'mysql' ),
					),
					array( 'id' => (int) $sub->id ),
					array( '%s', '%s', '%s' ),
					array( '%d' )
				);

				if ( empty( $sub->notified_expired_at ) ) {
					$user = get_userdata( (int) $sub->user_id );
					if ( $user instanceof WP_User ) {
						$this->send_event(
							self::EVENT_SUBSCRIPTION_EXPIRED,
							(int) $sub->user_id,
							'',
							array(
								'name' => (string) $user->display_name,
								'plan' => '' !== (string) $sub->plan_title ? (string) $sub->plan_title : __( 'اشتراک باشگاه نوتان', 'notan-academy' ),
							)
						);
					}
				}
			}
		}
	}

	/**
	 * هوک یادآوری اصلی جمعه‌ها.
	 */
	public function handle_friday_primary_cron() {
		$this->handle_friday_reminder_cron( 'primary' );
	}

	/**
	 * هوک یادآوری مجدد جمعه‌ها.
	 */
	public function handle_friday_followup_cron() {
		$this->handle_friday_reminder_cron( 'followup' );
	}

	/**
	 * اجرای یادآوری جمعه مطابق timezone وردپرس با تضمین حداکثر ۱ یادآوری اصلی و ۱ یادآوری مجدد در هفته برای هر ورزشکار.
	 *
	 * @param string $stage 'primary' یا 'followup'.
	 */
	public function handle_friday_reminder_cron( $stage = 'primary' ) {
		global $wpdb;

		$stage    = ( 'followup' === $stage ) ? 'followup' : 'primary';
		$settings = $this->get_settings();

		if ( empty( $settings['events'][ self::EVENT_FRIDAY_REPORT_REMINDER ] ) ) {
			return;
		}
		if ( 'followup' === $stage && empty( $settings['friday_second_reminder_enabled'] ) ) {
			return;
		}

		$tz  = wp_timezone();
		$now = new DateTimeImmutable( 'now', $tz );

		// اطمینان از رسیدن به روز یادآوری هفتگی تنظیم‌شده (پیش‌فرض ۵ = جمعه) مطابق timezone وردپرس
		$target_dow = isset( $settings['reminder_day_of_week'] ) ? max( 0, min( 6, (int) $settings['reminder_day_of_week'] ) ) : 5;
		if ( $target_dow !== (int) $now->format( 'w' ) ) {
			return;
		}

		// اطمینان از رسیدن به ساعت تنظیم‌شده
		$target_hhmm = ( 'followup' === $stage )
			? (string) $settings['friday_second_reminder_time']
			: (string) $settings['friday_reminder_time'];
		if ( $now->format( 'H:i' ) < $target_hhmm ) {
			return;
		}

		$assignments_table = Notan_Academy_Schema::table( 'athlete_assignments' );
		$athletes_table    = Notan_Academy_Schema::table( 'athletes' );
		$reports_table     = Notan_Academy_Schema::table( 'weekly_reports' );
		$sms_logs_table    = Notan_Academy_Schema::table( 'sms_logs' );

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $assignments_table ) ) !== $assignments_table ) {
			return;
		}

		$user_ids = $wpdb->get_col(
			"SELECT DISTINCT user_id FROM {$assignments_table} WHERE status = 'active'" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		if ( ! is_array( $user_ids ) || empty( $user_ids ) ) {
			return;
		}

		$week_key         = $now->format( 'o-W' );
		$week_start_local = $now->modify( 'monday this week' )->setTime( 0, 0, 0 )->format( 'Y-m-d H:i:s' );
		$athletes_exists  = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $athletes_table ) ) === $athletes_table );
		$reports_exists   = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $reports_table ) ) === $reports_table );
		$logs_exists      = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sms_logs_table ) ) === $sms_logs_table );

		foreach ( $user_ids as $uid_raw ) {
			$uid  = absint( $uid_raw );
			$user = get_userdata( $uid );
			if ( ! ( $user instanceof WP_User ) ) {
				continue;
			}

			// بررسی عدم لغو دریافت پیامک توسط ورزشکار
			if ( $athletes_exists ) {
				$opt_in = $wpdb->get_var(
					$wpdb->prepare( "SELECT sms_opt_in FROM {$athletes_table} WHERE user_id = %d LIMIT 1", $uid ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				);
				if ( null !== $opt_in && 0 === (int) $opt_in ) {
					continue;
				}
			}

			// خواندن وضعیت ارسال هفته جاری برای این ورزشکار
			$tracker = get_user_meta( $uid, self::USER_META_FRIDAY_TRACKER, true );
			if ( ! is_array( $tracker ) || ( isset( $tracker['week'] ) ? (string) $tracker['week'] : '' ) !== $week_key ) {
				$tracker = array(
					'week'     => $week_key,
					'primary'  => false,
					'followup' => false,
				);
			}

			if ( 'primary' === $stage && ! empty( $tracker['primary'] ) ) {
				continue;
			}
			if ( 'followup' === $stage && ! empty( $tracker['followup'] ) ) {
				continue;
			}

			// کنترل مضاعف از روی جدول wp_notan_sms_logs در هفته جاری (حداکثر ۱ اصلی و ۱ مجدد = مجموعاً حداکثر ۲)
			if ( $logs_exists ) {
				$sent_count_this_week = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$sms_logs_table}
						 WHERE user_id = %d
						   AND event_key = %s
						   AND status IN ('sent', 'logged_only')
						   AND created_at >= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$uid,
						self::EVENT_FRIDAY_REPORT_REMINDER,
						$week_start_local
					)
				);
				if ( 'primary' === $stage && $sent_count_this_week >= 1 ) {
					continue;
				}
				if ( 'followup' === $stage && $sent_count_this_week >= 2 ) {
					continue;
				}
			}

			// در یادآوری مجدد: اگر ورزشکار گزارش هفته جاری را از قبل ثبت کرده، پیامک مجدد ارسال نشود
			if ( 'followup' === $stage && $reports_exists ) {
				$submitted_this_week = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$reports_table} WHERE user_id = %d AND created_at >= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$uid,
						$week_start_local
					)
				);
				if ( $submitted_this_week > 0 ) {
					continue;
				}
			}

			$result = $this->send_event(
				self::EVENT_FRIDAY_REPORT_REMINDER,
				$uid,
				'',
				array(
					'name'  => (string) $user->display_name,
					'stage' => $stage,
					'week'  => $week_key,
				)
			);

			if ( ! empty( $result['success'] ) ) {
				$tracker[ $stage ] = true;
				update_user_meta( $uid, self::USER_META_FRIDAY_TRACKER, $tracker );
			}
		}
	}
}
