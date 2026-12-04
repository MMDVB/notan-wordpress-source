<?php
/**
 * Notan Academy — Configurable Registration, Health Profile & Weekly Report Schema Service
 *
 * Allows Academy Managers / Administrators to configure:
 * 1. Athlete registration & profile fields (required/optional/enabled, conditional medical follow-ups, privacy consent).
 * 2. Discipline-specific Weekly Report schemas (`running`, `bodybuilding`, `in_person`, `general`).
 * 3. Configurable weekly reminder schedule synced safely with Notan_Academy_SMS_Manager.
 *
 * @package NotanAcademy\Services
 * @since   2.1.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\InputValidator;
use NotanAcademy\Security\PermissionService;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RegistrationConfigService {

	const OPTION_FORM_SCHEMA = 'notan_academy_registration_schema';
	const OPTION_REPORT_SCHEMA = 'notan_academy_weekly_report_schema';

	private $permissions;
	private $audit;

	public function __construct( PermissionService $permissions, AuditLogger $audit ) {
		$this->permissions = $permissions;
		$this->audit       = $audit;
	}

	/**
	 * Default athlete registration & health intake field schema.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_form_schema() {
		return array(
			'require_mobile'              => true,
			'require_email'               => true,
			'require_birth_date'          => false,
			'require_gender'              => false,
			'require_height_weight'       => false,
			'require_emergency_contact'   => false,
			'require_medical_consent'     => true,
			'show_health_intake'          => true,
			'require_injury_followup'     => true,
			'medical_consent_text'        => 'تأیید می‌کنم اطلاعات سلامت و سوابق آسیب‌دیدگی را صادقانه ثبت کرده‌ام و اجازه بررسی آن را فقط به مربی اختصاصی و مدیر آکادمی می‌دهم.',
			'fields'                      => array(
				'first_name'         => array( 'label' => 'نام', 'enabled' => true, 'required' => true, 'type' => 'text', 'group' => 'identity' ),
				'last_name'          => array( 'label' => 'نام خانوادگی', 'enabled' => true, 'required' => true, 'type' => 'text', 'group' => 'identity' ),
				'mobile'             => array( 'label' => 'شماره موبایل', 'enabled' => true, 'required' => true, 'type' => 'tel', 'group' => 'identity' ),
				'email'              => array( 'label' => 'ایمیل', 'enabled' => true, 'required' => true, 'type' => 'email', 'group' => 'identity' ),
				'birth_date'         => array( 'label' => 'تاریخ تولد', 'enabled' => true, 'required' => false, 'type' => 'date', 'group' => 'identity' ),
				'gender'             => array( 'label' => 'جنسیت', 'enabled' => true, 'required' => false, 'type' => 'select', 'group' => 'identity' ),
				'height_cm'          => array( 'label' => 'قد (سانتی‌متر)', 'enabled' => true, 'required' => false, 'type' => 'number', 'group' => 'athletic' ),
				'weight_kg'          => array( 'label' => 'وزن (کیلوگرم)', 'enabled' => true, 'required' => false, 'type' => 'number', 'group' => 'athletic' ),
				'athletic_level'     => array( 'label' => 'سطح ورزشی', 'enabled' => true, 'required' => false, 'type' => 'select', 'group' => 'athletic' ),
				'primary_sport_id'   => array( 'label' => 'رشته ورزشی اصلی', 'enabled' => true, 'required' => false, 'type' => 'select', 'group' => 'athletic' ),
				'emergency_contact'  => array( 'label' => 'تماس اضطراری', 'enabled' => true, 'required' => false, 'type' => 'text', 'group' => 'identity' ),
				'injuries'           => array( 'label' => 'آسیب‌دیدگی فعلی یا قبلی', 'enabled' => true, 'required' => false, 'type' => 'textarea', 'group' => 'health' ),
				'musculoskeletal_conditions' => array( 'label' => 'مشکلات اسکلتی-عضلانی', 'enabled' => true, 'required' => false, 'type' => 'textarea', 'group' => 'health' ),
				'joint_issues'       => array( 'label' => 'درد یا آسیب مفاصل (زانو، شانه، مچ...)', 'enabled' => true, 'required' => false, 'type' => 'textarea', 'group' => 'health' ),
				'spine_back_issues'  => array( 'label' => 'سابقه دیسک یا درد کمر/ستون فقرات', 'enabled' => true, 'required' => false, 'type' => 'textarea', 'group' => 'health' ),
				'surgeries'          => array( 'label' => 'جراحی‌های قبلی', 'enabled' => true, 'required' => false, 'type' => 'textarea', 'group' => 'health' ),
				'physical_limitations' => array( 'label' => 'محدودیت‌های حرکتی', 'enabled' => true, 'required' => false, 'type' => 'textarea', 'group' => 'health' ),
				'medical_restrictions' => array( 'label' => 'ممنوعیت‌ها یا توصیه‌های پزشکی و دارویی', 'enabled' => true, 'required' => false, 'type' => 'textarea', 'group' => 'health' ),
				'allergies'          => array( 'label' => 'حساسیت‌ها / آلرژی', 'enabled' => true, 'required' => false, 'type' => 'text', 'group' => 'health' ),
				'extra_health_notes' => array( 'label' => 'توضیحات تکمیلی سلامت', 'enabled' => true, 'required' => false, 'type' => 'textarea', 'group' => 'health' ),
			),
		);
	}

	/**
	 * Default discipline-specific Weekly Report schemas.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_default_report_schemas() {
		return array(
			'running' => array(
				'label'      => 'دوومیدانی / دویدن',
				'due_day'    => 5, // Friday
				'due_time'   => '20:00',
				'fields'     => array(
					'total_distance_km'   => array( 'label' => 'مسافت کل هفته (کیلومتر)', 'type' => 'number', 'required' => true ),
					'avg_pace'            => array( 'label' => 'میانگین پیس (دقیقه:ثانیه)', 'type' => 'text', 'required' => false ),
					'total_duration_min'  => array( 'label' => 'مدت زمان کل تمرین (دقیقه)', 'type' => 'number', 'required' => false ),
					'rpe'                 => array( 'label' => 'فشار درک‌شده (RPE ۱ تا ۱۰)', 'type' => 'number', 'required' => true ),
					'pain_discomfort'     => array( 'label' => 'درد یا ناراحتی مفصلی/عضلانی', 'type' => 'text', 'required' => false ),
					'recovery_quality'    => array( 'label' => 'کیفیت خواب و ریکاوری', 'type' => 'select', 'options' => array( 'عالی', 'خوب', 'متوسط', 'ضعیف' ), 'required' => false ),
				),
			),
			'bodybuilding' => array(
				'label'      => 'بدنسازی و قدرتی',
				'due_day'    => 5,
				'due_time'   => '20:00',
				'fields'     => array(
					'sessions_completed'  => array( 'label' => 'تعداد جلسات انجام‌شده', 'type' => 'number', 'required' => true ),
					'avg_weight_load_kg'  => array( 'label' => 'میانگین/رکورد وزنه شاخص (کیلوگرم)', 'type' => 'number', 'required' => false ),
					'soreness_level'      => array( 'label' => 'میزان کوفتگی عضلانی (۱ تا ۱۰)', 'type' => 'number', 'required' => false ),
					'rpe'                 => array( 'label' => 'شدت تمرین (RPE ۱ تا ۱۰)', 'type' => 'number', 'required' => true ),
					'energy_recovery'     => array( 'label' => 'انرژی و ریکاوری عمومی', 'type' => 'select', 'options' => array( 'عالی', 'خوب', 'نیازمند استراحت', 'خسته' ), 'required' => false ),
				),
			),
			'in_person' => array(
				'label'      => 'کلاس‌های حضوری',
				'due_day'    => 5,
				'due_time'   => '20:00',
				'fields'     => array(
					'sessions_attended'   => array( 'label' => 'تعداد جلسات حضور در هفته', 'type' => 'number', 'required' => false ),
					'session_experience'  => array( 'label' => 'بازخورد کیفیت کلاس حضوری', 'type' => 'text', 'required' => true ),
					'energy_level'        => array( 'label' => 'آمادگی بدنی و انرژی', 'type' => 'number', 'required' => false ),
				),
			),
			'general' => array(
				'label'      => 'عمومی / ترکیبی',
				'due_day'    => 5,
				'due_time'   => '20:00',
				'fields'     => array(
					'rpe'                 => array( 'label' => 'شدت درک‌شده هفته (۱ تا ۱۰)', 'type' => 'number', 'required' => false ),
					'recovery_quality'    => array( 'label' => 'وضعیت ریکاوری', 'type' => 'select', 'options' => array( 'عالی', 'خوب', 'متوسط', 'ضعیف' ), 'required' => false ),
				),
			),
		);
	}

	/**
	 * Retrieve merged form schema.
	 *
	 * @return array<string, mixed>
	 */
	public function get_form_schema() {
		$defaults = self::get_default_form_schema();
		$saved    = get_option( self::OPTION_FORM_SCHEMA, array() );
		if ( ! is_array( $saved ) ) {
			return $defaults;
		}
		$merged = wp_parse_args( $saved, $defaults );
		if ( isset( $saved['fields'] ) && is_array( $saved['fields'] ) ) {
			foreach ( $defaults['fields'] as $key => $def ) {
				$merged['fields'][ $key ] = isset( $saved['fields'][ $key ] ) && is_array( $saved['fields'][ $key ] )
					? wp_parse_args( $saved['fields'][ $key ], $def )
					: $def;
			}
		}
		return $merged;
	}

	/**
	 * Save updated registration & health schema (admin/academy manager only).
	 *
	 * @param array<string, mixed> $input Schema update payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public function update_form_schema( array $input ) {
		$actor_id = get_current_user_id();
		if ( ! $this->permissions->can_manage_academy( $actor_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز ویرایش فرم ثبت‌نام و سلامت را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$current = $this->get_form_schema();
		foreach ( array( 'require_mobile', 'require_email', 'require_birth_date', 'require_gender', 'require_height_weight', 'require_emergency_contact', 'require_medical_consent', 'show_health_intake', 'require_injury_followup' ) as $bk ) {
			if ( array_key_exists( $bk, $input ) ) {
				$current[ $bk ] = ! empty( $input[ $bk ] );
			}
		}
		if ( isset( $input['medical_consent_text'] ) ) {
			$txt = InputValidator::sanitize_textarea( $input['medical_consent_text'], 1000 );
			if ( '' !== $txt ) {
				$current['medical_consent_text'] = $txt;
			}
		}
		if ( isset( $input['fields'] ) && is_array( $input['fields'] ) ) {
			foreach ( $current['fields'] as $fkey => $fmeta ) {
				if ( isset( $input['fields'][ $fkey ] ) && is_array( $input['fields'][ $fkey ] ) ) {
					$in_f = $input['fields'][ $fkey ];
					$current['fields'][ $fkey ]['enabled']  = ! empty( $in_f['enabled'] );
					$current['fields'][ $fkey ]['required'] = ! empty( $in_f['required'] );
					if ( isset( $in_f['label'] ) && '' !== trim( (string) $in_f['label'] ) ) {
						$current['fields'][ $fkey ]['label'] = InputValidator::sanitize_text( $in_f['label'], 120 );
					}
				}
			}
		}

		update_option( self::OPTION_FORM_SCHEMA, $current, false );
		$this->audit->log( 'registration_schema_updated', 'settings', self::OPTION_FORM_SCHEMA, array(), $actor_id, 'notice' );
		return $current;
	}

	/**
	 * Validate incoming athlete registration or health profile payload against active rules.
	 *
	 * @param array<string, mixed> $data       Input payload.
	 * @param bool                 $is_signup  True during registration; false during profile update.
	 * @return true|WP_Error
	 */
	public function validate_athlete_payload( array $data, $is_signup = false ) {
		$schema = $this->get_form_schema();

		if ( $is_signup && ! empty( $schema['require_mobile'] ) && empty( $data['mobile'] ) ) {
			return new WP_Error( 'mobile_required', __( 'ثبت شماره موبایل طبق تنظیمات آکادمی الزامی است.', 'notan-academy' ) );
		}
		if ( $is_signup && ! empty( $schema['require_email'] ) && empty( $data['email'] ) ) {
			return new WP_Error( 'email_required', __( 'ثبت ایمیل معتبر الزامی است.', 'notan-academy' ) );
		}
		if ( ! empty( $schema['require_birth_date'] ) && empty( $data['birth_date'] ) && empty( $data['birth_year'] ) ) {
			return new WP_Error( 'birth_date_required', __( 'ثبت تاریخ تولد الزامی است.', 'notan-academy' ) );
		}
		if ( ! empty( $schema['require_emergency_contact'] ) && empty( $data['emergency_contact'] ) ) {
			return new WP_Error( 'emergency_contact_required', __( 'شماره تماس اضطراری الزامی است.', 'notan-academy' ) );
		}
		if ( ! empty( $schema['require_injury_followup'] ) && ! empty( $data['has_injury_flag'] ) ) {
			$has_details = ! empty( $data['injuries'] ) || ! empty( $data['medical_notes'] ) || ! empty( $data['joint_issues'] ) || ! empty( $data['spine_back_issues'] );
			if ( ! $has_details ) {
				return new WP_Error( 'injury_details_required', __( 'در صورت وجود آسیب‌دیدگی، وارد کردن توضیحات آسیب برای ایمنی تمرین الزامی است.', 'notan-academy' ) );
			}
		}
		if ( ! empty( $schema['require_medical_consent'] ) && isset( $data['health_profile_submitted'] ) && empty( $data['medical_consent'] ) ) {
			return new WP_Error( 'medical_consent_required', __( 'تایید رضایت‌نامه سلامت برای ذخیره اطلاعات پزشکی الزامی است.', 'notan-academy' ) );
		}

		return true;
	}

	/**
	 * Retrieve merged discipline-specific Weekly Report schemas.
	 *
	 * @param string $discipline Optional key (`running`, `bodybuilding`, `in_person`, `general`).
	 * @return array<string, mixed>
	 */
	public function get_report_schemas( $discipline = '' ) {
		$defaults = self::get_default_report_schemas();
		$saved    = get_option( self::OPTION_REPORT_SCHEMA, array() );
		$merged   = is_array( $saved ) ? array_replace_recursive( $defaults, $saved ) : $defaults;
		if ( '' !== $discipline ) {
			$k = sanitize_key( (string) $discipline );
			return isset( $merged[ $k ] ) ? $merged[ $k ] : $merged['general'];
		}
		return $merged;
	}

	/**
	 * Update configurable weekly report due schedule & fields.
	 *
	 * @param array<string, mixed> $input Report schema updates.
	 * @return array<string, mixed>|WP_Error
	 */
	public function update_report_schemas( array $input ) {
		$actor_id = get_current_user_id();
		if ( ! $this->permissions->can_manage_academy( $actor_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز تغییر ساختار گزارش هفتگی را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$current = $this->get_report_schemas();
		foreach ( $current as $disc => $cfg ) {
			if ( isset( $input[ $disc ] ) && is_array( $input[ $disc ] ) ) {
				if ( isset( $input[ $disc ]['due_day'] ) ) {
					$current[ $disc ]['due_day'] = max( 0, min( 6, absint( $input[ $disc ]['due_day'] ) ) );
				}
				if ( isset( $input[ $disc ]['due_time'] ) && preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', trim( (string) $input[ $disc ]['due_time'] ) ) ) {
					$current[ $disc ]['due_time'] = trim( (string) $input[ $disc ]['due_time'] );
				}
			}
		}

		update_option( self::OPTION_REPORT_SCHEMA, $current, false );
		$this->audit->log( 'weekly_report_schema_updated', 'settings', self::OPTION_REPORT_SCHEMA, array(), $actor_id, 'notice' );
		return $current;
	}
}
