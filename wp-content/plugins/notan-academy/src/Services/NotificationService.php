<?php
/**
 * Notan Academy — Multi-Channel Notification & Retry Queue Service (Phase 5)
 *
 * Orchestrates In-App notifications, RTL Persian HTML emails via `wp_mail`, and
 * SMS delivery via `Notan_Academy_SMS_Manager` (preserving all Friday scheduling
 * and validation rules), with failed-job async retries.
 *
 * @package NotanAcademy\Services
 * @since   2.0.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Repositories\NotificationRepository;
use NotanAcademy\Security\AuditLogger;
use Notan_Academy_SMS_Manager;
use Notan_Academy_Schema;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NotificationService {

	const QUEUE_CRON_HOOK = 'notan_academy_process_notification_queue';

	private $repo;
	private $sms_manager;
	private $settings;
	private $audit;

	public function __construct(
		NotificationRepository $repo,
		Notan_Academy_SMS_Manager $sms_manager,
		SettingsService $settings,
		AuditLogger $audit
	) {
		$this->repo        = $repo;
		$this->sms_manager = $sms_manager;
		$this->settings    = $settings;
		$this->audit       = $audit;
	}

	/**
	 * Wire lifecycle event hooks & async queue runner.
	 *
	 * @return void
	 */
	public function init() {
		add_action( self::QUEUE_CRON_HOOK, array( $this, 'process_queue' ) );

		add_action( 'notan_academy_athlete_registered', array( $this, 'on_athlete_registered' ), 10, 2 );
		add_action( 'notan_academy_athlete_enrolled', array( $this, 'on_athlete_enrolled' ), 10, 1 );
		add_action( 'notan_academy_program_assigned', array( $this, 'on_program_assigned' ), 10, 3 );
		add_action( 'notan_academy_weekly_report_submitted', array( $this, 'on_weekly_report_submitted' ), 10, 3 );
		add_action( 'notan_academy_coach_report_replied', array( $this, 'on_coach_replied' ), 10, 2 );
		add_action( 'notan_academy_attendance_recorded', array( $this, 'on_attendance_recorded' ), 10, 2 );
		add_action( 'notan_academy_subscription_activated', array( $this, 'on_subscription_activated' ), 10, 2 );
		add_action( 'notan_academy_subscription_expiring_soon', array( $this, 'on_subscription_expiring_soon' ), 10, 2 );
		add_action( 'notan_academy_subscription_expired', array( $this, 'on_subscription_expired' ), 10, 1 );
		add_action( 'notan_academy_message_sent', array( $this, 'on_message_sent' ), 10, 2 );
	}

	/**
	 * Dispatch notification across enabled channels (`inapp`, `email`, `sms`).
	 *
	 * @param int                  $user_id   Recipient user ID.
	 * @param string               $event_key Event identifier.
	 * @param string               $title     Short Persian headline.
	 * @param string               $message   Body copy.
	 * @param array<string, mixed> $options   Keys: channels, sms_event, sms_tokens, action_url, severity.
	 * @return array<string, mixed>
	 */
	public function dispatch( $user_id, $event_key, $title, $message, array $options = array() ) {
		$user_id  = absint( $user_id );
		$channels = isset( $options['channels'] ) && is_array( $options['channels'] )
			? $options['channels']
			: array( 'inapp', 'email' );
		$results  = array();
		$cfg      = $this->settings->get_all();

		if ( $user_id <= 0 ) {
			return $results;
		}

		// 1. In-App notification.
		if ( in_array( 'inapp', $channels, true ) && ! empty( $cfg['notify_inapp_enabled'] ) ) {
			$results['inapp_id'] = $this->repo->add_inapp(
				$user_id,
				$event_key,
				$title,
				$message,
				isset( $options['action_url'] ) ? (string) $options['action_url'] : '',
				isset( $options['severity'] ) ? (string) $options['severity'] : 'info'
			);
		}

		// 2. HTML RTL Email via wp_mail.
		if ( in_array( 'email', $channels, true ) && ! empty( $cfg['notify_email_enabled'] ) ) {
			$user = get_userdata( $user_id );
			if ( $user instanceof WP_User && is_email( $user->user_email ) ) {
				$sent = $this->send_html_email( $user->user_email, $title, $message, isset( $options['action_url'] ) ? (string) $options['action_url'] : '' );
				$results['email_sent'] = $sent;
				if ( ! $sent ) {
					$this->repo->enqueue_job(
						array(
							'user_id'   => $user_id,
							'channel'   => 'email',
							'recipient' => $user->user_email,
							'event_key' => $event_key,
							'subject'   => $title,
							'payload'   => array(
								'message'    => $message,
								'action_url' => isset( $options['action_url'] ) ? (string) $options['action_url'] : '',
							),
						)
					);
				}
			}
		}

		// 3. SMS via Notan_Academy_SMS_Manager.
		if ( in_array( 'sms', $channels, true ) && ! empty( $cfg['notify_sms_enabled'] ) ) {
			$sms_event = isset( $options['sms_event'] ) ? (string) $options['sms_event'] : '';
			$tokens    = isset( $options['sms_tokens'] ) && is_array( $options['sms_tokens'] ) ? $options['sms_tokens'] : array();
			if ( '' !== $sms_event ) {
				$sms_res        = $this->sms_manager->send_event( $sms_event, $user_id, '', $tokens );
				$results['sms'] = $sms_res;
			}
		}

		return $results;
	}

	/**
	 * Send styled RTL HTML email safely via wp_mail.
	 *
	 * @param string $to         Email address.
	 * @param string $subject    Subject.
	 * @param string $message    Message body.
	 * @param string $action_url Optional CTA button URL.
	 * @return bool
	 */
	public function send_html_email( $to, $subject, $message, $action_url = '' ) {
		if ( ! is_email( $to ) ) {
			return false;
		}
		$academy_name = (string) $this->settings->get( 'academy_name', 'آکادمی ورزشی نوتان' );
		$cta_html     = '' !== $action_url
			? '<p style="margin-top:20px;"><a href="' . esc_url( $action_url ) . '" style="background:#16A34A;color:#ffffff;padding:10px 18px;border-radius:6px;text-decoration:none;font-weight:bold;">' . esc_html__( 'مشاهده در پنل کاربری', 'notan-academy' ) . '</a></p>'
			: '';

		$body = '<div dir="rtl" style="font-family:Vazirmatn,Tahoma,Arial,sans-serif;background:#F8FAFC;padding:24px;color:#0F172A;">'
			. '<div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #E2E8F0;border-radius:10px;padding:24px;">'
			. '<div style="font-size:13px;color:#16A34A;font-weight:bold;margin-bottom:8px;">' . esc_html( $academy_name ) . '</div>'
			. '<h2 style="margin:0 0 12px;font-size:18px;color:#0F172A;">' . esc_html( $subject ) . '</h2>'
			. '<p style="line-height:1.8;font-size:14px;color:#334155;">' . nl2br( esc_html( $message ) ) . '</p>'
			. $cta_html
			. '</div></div>';

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		return (bool) wp_mail( $to, $subject, $body, $headers );
	}

	/**
	 * Process pending/failed retry jobs from queue table or fallback option.
	 *
	 * @param int $batch_size Max jobs to attempt per tick.
	 * @return array{processed: int, succeeded: int, failed: int}
	 */
	public function process_queue( $batch_size = 20 ) {
		global $wpdb;
		$summary     = array( 'processed' => 0, 'succeeded' => 0, 'failed' => 0 );
		$queue_table = Notan_Academy_Schema::table( 'notification_queue' );
		$batch_size  = max( 1, min( 100, absint( $batch_size ) ) );

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $queue_table ) ) !== $queue_table ) {
			$fallback = get_option( NotificationRepository::OPTION_QUEUE_FALLBACK, array() );
			if ( ! is_array( $fallback ) || empty( $fallback ) ) {
				return $summary;
			}
			$now     = current_time( 'mysql' );
			$changed = false;
			foreach ( $fallback as $idx => $job ) {
				if ( $summary['processed'] >= $batch_size ) {
					break;
				}
				$status   = (string) ( $job['status'] ?? 'pending' );
				$attempts = (int) ( $job['attempts'] ?? 0 );
				$max_att  = max( 1, (int) ( $job['max_attempts'] ?? 3 ) );
				if ( ! in_array( $status, array( 'pending', 'retrying' ), true ) || $attempts >= $max_att ) {
					continue;
				}
				$summary['processed']++;
				$payload = json_decode( (string) ( $job['payload_json'] ?? '{}' ), true );
				$payload = is_array( $payload ) ? $payload : array();
				$ok      = false;
				if ( 'email' === (string) ( $job['channel'] ?? 'email' ) ) {
					$ok = $this->send_html_email(
						(string) ( $job['recipient'] ?? '' ),
						(string) ( $job['subject'] ?? '' ),
						(string) ( $payload['message'] ?? '' ),
						(string) ( $payload['action_url'] ?? '' )
					);
				}
				$attempts++;
				$fallback[ $idx ]['attempts'] = $attempts;
				if ( $ok ) {
					$summary['succeeded']++;
					$fallback[ $idx ]['status']       = 'sent';
					$fallback[ $idx ]['processed_at'] = $now;
				} else {
					$summary['failed']++;
					$fallback[ $idx ]['status']     = ( $attempts >= $max_att ) ? 'failed' : 'retrying';
					$fallback[ $idx ]['last_error'] = 'Delivery attempt failed';
				}
				$changed = true;
			}
			if ( $changed ) {
				update_option( NotificationRepository::OPTION_QUEUE_FALLBACK, $fallback, false );
			}
			return $summary;
		}

		$jobs = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$queue_table} WHERE status IN ('pending', 'retrying') AND attempts < max_attempts ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$batch_size
			)
		);
		if ( ! is_array( $jobs ) ) {
			return $summary;
		}

		foreach ( $jobs as $job ) {
			$summary['processed']++;
			$payload = json_decode( (string) $job->payload_json, true );
			$payload = is_array( $payload ) ? $payload : array();
			$ok      = false;

			if ( 'email' === (string) $job->channel ) {
				$ok = $this->send_html_email(
					(string) $job->recipient,
					(string) $job->subject,
					(string) ( $payload['message'] ?? '' ),
					(string) ( $payload['action_url'] ?? '' )
				);
			}

			$attempts = (int) $job->attempts + 1;
			if ( $ok ) {
				$summary['succeeded']++;
				$wpdb->update(
					$queue_table,
					array(
						'status'       => 'sent',
						'attempts'     => $attempts,
						'processed_at' => current_time( 'mysql' ),
					),
					array( 'id' => (int) $job->id ),
					array( '%s', '%d', '%s' ),
					array( '%d' )
				);
			} else {
				$summary['failed']++;
				$wpdb->update(
					$queue_table,
					array(
						'status'     => ( $attempts >= (int) $job->max_attempts ) ? 'failed' : 'retrying',
						'attempts'   => $attempts,
						'last_error' => 'Delivery attempt failed',
					),
					array( 'id' => (int) $job->id ),
					array( '%s', '%d', '%s' ),
					array( '%d' )
				);
			}
		}

		return $summary;
	}

	/**
	 * Fetch user's notifications and unread count.
	 *
	 * @param int $user_id User ID.
	 * @param int $limit   Limit.
	 * @return array{items: array<int, object>, unread_count: int}
	 */
	public function get_user_notifications( $user_id, $limit = 30 ) {
		$user_id = absint( $user_id );
		return array(
			'items'        => $this->repo->list_for_user( $user_id, $limit ),
			'unread_count' => $this->repo->count_unread( $user_id ),
		);
	}

	public function mark_read( $user_id, $notification_id = 0 ) {
		return $this->repo->mark_read( $user_id, $notification_id );
	}

	// =========================================================================
	// Event Hook Handlers
	// =========================================================================

	public function on_athlete_registered( $user_id, $athlete ) {
		$name = is_array( $athlete ) ? (string) ( $athlete['display_name'] ?? '' ) : '';
		$this->dispatch(
			absint( $user_id ),
			'welcome_athlete',
			__( 'خوش‌آمدگویی به آکادمی ورزشی نوتان', 'notan-academy' ),
			sprintf( __( '%s عزیز، حساب ورزشکار شما با موفقیت فعال شد.', 'notan-academy' ), $name )
		);
	}

	public function on_athlete_enrolled( $result ) {
		if ( ! is_array( $result ) || empty( $result['user_id'] ) ) {
			return;
		}
		$is_wait = ! empty( $result['waitlisted'] );
		$this->dispatch(
			absint( $result['user_id'] ),
			$is_wait ? 'class_waitlisted' : 'class_enrolled',
			$is_wait ? __( 'ثبت در لیست انتظار کلاس', 'notan-academy' ) : __( 'تایید ثبت‌نام در کلاس', 'notan-academy' ),
			$is_wait
				? sprintf( __( 'درخواست شما در صف انتظار کلاس ثبت شد (جایگاه %d).', 'notan-academy' ), (int) ( $result['position'] ?? 1 ) )
				: __( 'ثبت‌نام شما در کلاس با موفقیت انجام شد.', 'notan-academy' )
		);
	}

	public function on_program_assigned( $assignment_id, $athlete_user_id, $coach_user_id ) {
		$user = get_userdata( absint( $athlete_user_id ) );
		$name = ( $user instanceof WP_User ) ? $user->display_name : '';
		$this->dispatch(
			absint( $athlete_user_id ),
			'program_assigned',
			__( 'تخصیص برنامه تمرینی جدید', 'notan-academy' ),
			__( 'برنامه تمرینی جدید توسط مربی برای شما در پنل ورزشکار ثبت شد.', 'notan-academy' ),
			array(
				'channels'   => array( 'inapp', 'email', 'sms' ),
				'sms_event'  => Notan_Academy_SMS_Manager::EVENT_PROGRAM_ASSIGNED,
				'sms_tokens' => array( 'name' => $name, 'plan' => '#' . absint( $assignment_id ) ),
			)
		);
	}

	public function on_weekly_report_submitted( $report_id, $assignment_id, $athlete_user_id ) {
		$user = get_userdata( absint( $athlete_user_id ) );
		$name = ( $user instanceof WP_User ) ? $user->display_name : '';
		$this->dispatch(
			absint( $athlete_user_id ),
			'weekly_report_submitted',
			__( 'ثبت موفق گزارش هفتگی', 'notan-academy' ),
			__( 'گزارش تمرینی هفته شما ثبت شد و برای بررسی مربی ارسال گردید.', 'notan-academy' ),
			array(
				'channels'   => array( 'inapp', 'sms' ),
				'sms_event'  => Notan_Academy_SMS_Manager::EVENT_REPORT_SUBMITTED,
				'sms_tokens' => array( 'name' => $name ),
			)
		);
	}

	public function on_coach_replied( $report_id, $assignment ) {
		if ( ! is_object( $assignment ) || empty( $assignment->user_id ) ) {
			return;
		}
		$user = get_userdata( absint( $assignment->user_id ) );
		$name = ( $user instanceof WP_User ) ? $user->display_name : '';
		$this->dispatch(
			absint( $assignment->user_id ),
			'coach_replied',
			__( 'پاسخ مربی به گزارش هفتگی شما', 'notan-academy' ),
			__( 'مربی بازخورد جدیدی روی گزارش تمرینی هفته شما ثبت کرد.', 'notan-academy' ),
			array(
				'channels'   => array( 'inapp', 'email', 'sms' ),
				'sms_event'  => Notan_Academy_SMS_Manager::EVENT_COACH_REPLIED,
				'sms_tokens' => array( 'name' => $name ),
			)
		);
	}

	public function on_attendance_recorded( $result, $athlete_user_id ) {
		$rem = isset( $result['remaining_sessions'] ) && null !== $result['remaining_sessions']
			? sprintf( __( ' (جلسات باقیمانده: %d)', 'notan-academy' ), (int) $result['remaining_sessions'] )
			: '';
		$this->dispatch(
			absint( $athlete_user_id ),
			'attendance_recorded',
			__( 'ثبت حضور جلسه تمرینی', 'notan-academy' ),
			__( 'حضور شما در جلسه تمرینی ثبت شد.', 'notan-academy' ) . $rem,
			array( 'channels' => array( 'inapp' ) )
		);
	}

	public function on_subscription_activated( $sub, $payment_record = null ) {
		if ( ! is_object( $sub ) || empty( $sub->user_id ) ) {
			return;
		}
		$user = get_userdata( absint( $sub->user_id ) );
		$name = ( $user instanceof WP_User ) ? $user->display_name : '';
		$this->dispatch(
			absint( $sub->user_id ),
			'subscription_activated',
			__( 'تایید و فعال‌سازی اشتراک', 'notan-academy' ),
			sprintf( __( 'اشتراک «%s» با موفقیت فعال شد.', 'notan-academy' ), (string) ( $sub->plan_title ?? '' ) ),
			array(
				'channels'   => array( 'inapp', 'email', 'sms' ),
				'sms_event'  => Notan_Academy_SMS_Manager::EVENT_REGISTRATION_PAYMENT,
				'sms_tokens' => array(
					'name'     => $name,
					'order_id' => ! empty( $sub->wc_order_id ) ? (string) $sub->wc_order_id : (string) ( $sub->id ?? '' ),
				),
			)
		);
	}

	public function on_subscription_expiring_soon( $sub, $days_left ) {
		if ( ! is_object( $sub ) || empty( $sub->user_id ) ) {
			return;
		}
		$user = get_userdata( absint( $sub->user_id ) );
		$name = ( $user instanceof WP_User ) ? $user->display_name : '';
		$this->dispatch(
			absint( $sub->user_id ),
			'subscription_expiring_soon',
			__( 'هشدار نزدیک‌شدن پایان اشتراک', 'notan-academy' ),
			sprintf( __( 'تنها %1$d روز تا پایان اعتبار اشتراک «%2$s» باقی مانده است.', 'notan-academy' ), absint( $days_left ), (string) ( $sub->plan_title ?? '' ) ),
			array(
				'channels'   => array( 'inapp', 'email', 'sms' ),
				'sms_event'  => Notan_Academy_SMS_Manager::EVENT_SUBSCRIPTION_RENEWAL,
				'sms_tokens' => array( 'name' => $name, 'days' => absint( $days_left ), 'plan' => (string) ( $sub->plan_title ?? '' ) ),
				'severity'   => 'warning',
			)
		);
	}

	public function on_subscription_expired( $sub ) {
		if ( ! is_object( $sub ) || empty( $sub->user_id ) ) {
			return;
		}
		$user = get_userdata( absint( $sub->user_id ) );
		$name = ( $user instanceof WP_User ) ? $user->display_name : '';
		$this->dispatch(
			absint( $sub->user_id ),
			'subscription_expired',
			__( 'پایان اعتبار اشتراک', 'notan-academy' ),
			sprintf( __( 'اعتبار اشتراک «%s» شما به پایان رسید.', 'notan-academy' ), (string) ( $sub->plan_title ?? '' ) ),
			array(
				'channels'   => array( 'inapp', 'email', 'sms' ),
				'sms_event'  => Notan_Academy_SMS_Manager::EVENT_SUBSCRIPTION_EXPIRED,
				'sms_tokens' => array( 'name' => $name, 'plan' => (string) ( $sub->plan_title ?? '' ) ),
				'severity'   => 'warning',
			)
		);
	}

	/**
	 * Notify recipient when a new private coach-student message is posted (never triggers for internal_note).
	 *
	 * @param array<string, mixed> $record       Message record.
	 * @param int                  $recipient_id Recipient WP user ID.
	 * @return void
	 */
	public function on_message_sent( $record, $recipient_id ) {
		if ( ! is_array( $record ) || 'internal_note' === (string) ( $record['message_type'] ?? 'text' ) ) {
			return;
		}
		$recipient_id = absint( $recipient_id );
		if ( $recipient_id <= 0 ) {
			return;
		}
		$body_preview = wp_trim_words( (string) ( $record['body'] ?? '' ), 18, '...' );
		$sender_label = ( 'coach' === (string) ( $record['sender_role'] ?? '' ) )
			? __( 'پیام جدید از مربی شما', 'notan-academy' )
			: __( 'پیام جدید از ورزشکار', 'notan-academy' );
		$this->dispatch(
			$recipient_id,
			'direct_message',
			$sender_label,
			'' !== $body_preview ? $body_preview : __( 'یک فایل جدید در گفت‌وگو برای شما ارسال شد.', 'notan-academy' ),
			array( 'channels' => array( 'inapp', 'email' ) )
		);
	}
}
