<?php
/**
 * Notan Academy — Subscription Lifecycle Service (Phase 4)
 *
 * Manages complete subscription lifecycles (pending, active, expired, suspended,
 * cancelled, refunded, superseded), manual admin grant/extend/suspend/cancel actions,
 * atomic session-pack consumption, daily expiration/grace checks, and legacy meta sync.
 *
 * @package NotanAcademy\Services
 * @since   2.0.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Database\TransactionManager;
use NotanAcademy\Repositories\SubscriptionPlanRepository;
use NotanAcademy\Repositories\SubscriptionRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\InputValidator;
use NotanAcademy\Security\PermissionService;
use Notan_Academy_Migrator;
use Notan_Academy_Schema;
use WP_Error;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SubscriptionService {

	const ALLOWED_STATUSES = array( 'pending', 'active', 'expired', 'suspended', 'cancelled', 'refunded', 'superseded' );
	const ALLOWED_SOURCES  = array( 'manual', 'woocommerce_order', 'theme_migration', 'online_gateway', 'complimentary' );

	private $repo;
	private $plans;
	private $payments;
	private $transactions;
	private $permissions;
	private $audit;

	public function __construct(
		SubscriptionRepository $repo,
		SubscriptionPlanRepository $plans,
		PaymentService $payments,
		TransactionManager $transactions,
		PermissionService $permissions,
		AuditLogger $audit
	) {
		$this->repo         = $repo;
		$this->plans        = $plans;
		$this->payments     = $payments;
		$this->transactions = $transactions;
		$this->permissions  = $permissions;
		$this->audit        = $audit;
	}

	/**
	 * Search subscriptions cleanly.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return array<string, mixed>
	 */
	public function list_subscriptions( array $args = array() ) {
		return $this->repo->search_subscriptions( $args );
	}

	/**
	 * Fetch active subscription for a user (falls back cleanly to user meta if table empty).
	 *
	 * @param int $user_id Athlete user ID.
	 * @return array<string, mixed>|null
	 */
	public function get_active_subscription( $user_id ) {
		$user_id = absint( $user_id );
		if ( $user_id <= 0 ) {
			return null;
		}
		$row = $this->repo->find_active_for_user( $user_id );
		if ( $row ) {
			return (array) $row;
		}

		// Read-only fallback from legacy theme meta when not yet migrated.
		$legacy_status = (string) get_user_meta( $user_id, '_notan_membership_status', true );
		$legacy_expiry = (string) get_user_meta( $user_id, '_notan_membership_expiry', true );
		$legacy_plan   = (string) get_user_meta( $user_id, '_notan_membership_plan', true );
		if ( 'active' === $legacy_status || '' !== $legacy_plan ) {
			return array(
				'id'                 => 0,
				'user_id'            => $user_id,
				'plan_id'            => 0,
				'plan_title'         => '' !== $legacy_plan ? $legacy_plan : __( 'عضویت آکادمی', 'notan-academy' ),
				'start_date'         => '',
				'expiry_date'        => $legacy_expiry,
				'sessions_total'     => 0,
				'sessions_remaining' => 0,
				'status'             => '' !== $legacy_status ? $legacy_status : 'active',
				'source'             => 'legacy_meta',
			);
		}
		return null;
	}

	/**
	 * Activate or grant a subscription (manual by staff OR automated via WooCommerce order).
	 *
	 * @param array<string, mixed> $data             Subscription fields.
	 * @param bool                 $system_triggered Internal call from verified WC order hook.
	 * @return array<string, mixed>|WP_Error
	 */
	public function activate_subscription( array $data, $system_triggered = false ) {
		$actor_id = get_current_user_id();
		if ( ! $system_triggered && ! $this->permissions->can_manage_subscriptions( $actor_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز ثبت یا فعال‌سازی اشتراک را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$user_id = absint( isset( $data['user_id'] ) ? $data['user_id'] : 0 );
		if ( $user_id <= 0 || ! get_userdata( $user_id ) ) {
			return new WP_Error( 'invalid_user', __( 'کاربر مورد نظر یافت نشد.', 'notan-academy' ) );
		}

		$plan_id     = absint( isset( $data['plan_id'] ) ? $data['plan_id'] : 0 );
		$plan        = $plan_id > 0 ? $this->plans->find_by_id( $plan_id ) : null;
		$plan_title  = ! empty( $data['plan_title'] )
			? InputValidator::sanitize_text( $data['plan_title'], 190 )
			: ( $plan ? (string) $plan->title : __( 'اشتراک ویژه آکادمی', 'notan-academy' ) );

		$has_custom_days = isset( $data['duration_days'] ) && '' !== trim( (string) $data['duration_days'] ) && absint( $data['duration_days'] ) > 0;
		$duration_days   = $has_custom_days
			? absint( $data['duration_days'] )
			: ( $plan ? absint( $plan->duration_days ) : 30 );
		$sessions        = isset( $data['sessions_total'] ) && '' !== trim( (string) $data['sessions_total'] )
			? absint( $data['sessions_total'] )
			: ( $plan && isset( $plan->sessions_count ) ? absint( $plan->sessions_count ) : 0 );

		$start_date  = isset( $data['start_date'] ) ? sanitize_text_field( (string) $data['start_date'] ) : wp_date( 'Y-m-d' );
		$expiry_date = ! empty( $data['expiry_date'] )
			? sanitize_text_field( (string) $data['expiry_date'] )
			: ( $duration_days > 0 ? gmdate( 'Y-m-d', strtotime( $start_date . ' +' . $duration_days . ' days' ) ) : null );

		$grace_days  = $plan && isset( $plan->grace_period_days ) ? absint( $plan->grace_period_days ) : 0;
		$grace_until = ( null !== $expiry_date && $grace_days > 0 )
			? gmdate( 'Y-m-d', strtotime( $expiry_date . ' +' . $grace_days . ' days' ) )
			: null;

		$source = InputValidator::validate_enum( isset( $data['source'] ) ? $data['source'] : 'manual', self::ALLOWED_SOURCES );
		if ( is_wp_error( $source ) ) {
			return $source;
		}

		$wc_order_id = absint( isset( $data['wc_order_id'] ) ? $data['wc_order_id'] : 0 );
		if ( $wc_order_id > 0 ) {
			$dup = $this->repo->find_one_by( array( 'wc_order_id' => $wc_order_id ) );
			if ( $dup ) {
				return (array) $dup;
			}
		}

		$now        = current_time( 'mysql' );
		$price_paid = absint( isset( $data['price_paid_toman'] ) ? $data['price_paid_toman'] : ( $plan ? (int) $plan->price_toman : 0 ) );
		$discount   = absint( isset( $data['discount_toman'] ) ? $data['discount_toman'] : 0 );
		$tax        = absint( isset( $data['tax_toman'] ) ? $data['tax_toman'] : 0 );

		$sub_id = $this->repo->insert(
			array(
				'user_id'            => $user_id,
				'plan_id'            => $plan_id,
				'plan_title'         => $plan_title,
				'wc_order_id'        => $wc_order_id,
				'wc_product_id'      => absint( isset( $data['wc_product_id'] ) ? $data['wc_product_id'] : ( $plan ? (int) $plan->wc_product_id : 0 ) ),
				'start_date'         => $start_date,
				'expiry_date'        => $expiry_date,
				'sessions_total'     => $sessions,
				'sessions_remaining' => $sessions,
				'price_paid_toman'   => $price_paid,
				'discount_toman'     => $discount,
				'tax_toman'          => $tax,
				'grace_until'        => $grace_until,
				'notes'              => InputValidator::sanitize_textarea( isset( $data['notes'] ) ? $data['notes'] : '', 1000 ),
				'status'             => 'active',
				'source'             => $source,
				'created_at'         => $now,
				'updated_at'         => $now,
			)
		);

		if ( is_wp_error( $sub_id ) ) {
			return $sub_id;
		}

		// Record financial transaction when amount > 0 or requested.
		$payment_record = null;
		if ( ! empty( $data['record_payment'] ) || $price_paid > 0 ) {
			$payment_record = $this->payments->record_payment(
				array(
					'user_id'         => $user_id,
					'subscription_id' => (int) $sub_id,
					'wc_order_id'     => $wc_order_id,
					'amount_toman'    => $price_paid,
					'discount_toman'  => $discount,
					'tax_toman'       => $tax,
					'payment_method'  => isset( $data['payment_method'] ) ? $data['payment_method'] : ( $wc_order_id > 0 ? 'woocommerce' : 'manual' ),
					'gateway_ref'     => isset( $data['gateway_ref'] ) ? $data['gateway_ref'] : '',
					'status'          => 'paid',
					'notes'           => $plan_title,
				),
				$system_triggered
			);
			if ( is_array( $payment_record ) && ! empty( $payment_record['invoice_ref'] ) ) {
				$this->repo->update( array( 'invoice_ref' => (string) $payment_record['invoice_ref'] ), array( 'id' => (int) $sub_id ) );
			}
		}

		// Ensure user holds athlete role cleanly without overwriting existing roles.
		$wp_user = get_userdata( $user_id );
		if ( $wp_user instanceof WP_User && ! in_array( \Notan_Academy_Roles::ROLE_ATHLETE, (array) $wp_user->roles, true ) ) {
			$wp_user->add_role( \Notan_Academy_Roles::ROLE_ATHLETE );
		}

		$this->sync_legacy_usermeta( $user_id, $plan_title, 'active', (string) $expiry_date );

		if ( class_exists( 'Notan_Academy_Migrator' ) ) {
			Notan_Academy_Migrator::consolidate_user_subscriptions( $user_id );
		}

		$this->audit->log(
			'subscription_activated',
			'subscription',
			(int) $sub_id,
			array(
				'user_id'     => $user_id,
				'plan_id'     => $plan_id,
				'expiry_date' => $expiry_date,
				'source'      => $source,
			),
			$system_triggered ? 0 : $actor_id,
			'info'
		);

		$row = $this->repo->find_by_id( (int) $sub_id );
		do_action( 'notan_academy_subscription_activated', $row, $payment_record );
		return $row ? (array) $row : array( 'id' => (int) $sub_id );
	}

	/**
	 * Extend an existing subscription by N days or extra sessions.
	 *
	 * @param int    $subscription_id Subscription row ID.
	 * @param int    $extra_days      Days to add.
	 * @param int    $extra_sessions  Extra session credits to add.
	 * @param string $note            Optional audit note.
	 * @return array<string, mixed>|WP_Error
	 */
	public function extend_subscription( $subscription_id, $extra_days, $extra_sessions = 0, $note = '' ) {
		$actor_id = get_current_user_id();
		if ( ! $this->permissions->can_manage_subscriptions( $actor_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز تمدید اشتراک را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$subscription_id = absint( $subscription_id );
		$row             = $this->repo->find_by_id( $subscription_id );
		if ( ! $row ) {
			return new WP_Error( 'subscription_not_found', __( 'اشتراک یافت نشد.', 'notan-academy' ) );
		}

		$extra_days     = max( 0, min( 1095, absint( $extra_days ) ) );
		$extra_sessions = max( 0, min( 500, absint( $extra_sessions ) ) );

		$base_date  = ( ! empty( $row->expiry_date ) && strtotime( (string) $row->expiry_date ) > time() )
			? (string) $row->expiry_date
			: wp_date( 'Y-m-d' );
		$new_expiry = $extra_days > 0 ? gmdate( 'Y-m-d', strtotime( $base_date . ' +' . $extra_days . ' days' ) ) : (string) $row->expiry_date;

		$update = array(
			'expiry_date'        => $new_expiry,
			'sessions_total'     => (int) ( $row->sessions_total ?? 0 ) + $extra_sessions,
			'sessions_remaining' => (int) ( $row->sessions_remaining ?? 0 ) + $extra_sessions,
			'status'             => 'active',
			'updated_at'         => current_time( 'mysql' ),
		);
		if ( '' !== $note ) {
			$update['notes'] = trim( (string) ( $row->notes ?? '' ) . "\n[تمدید]: " . InputValidator::sanitize_text( $note, 250 ) );
		}

		$this->repo->update( $update, array( 'id' => $subscription_id ) );
		$this->sync_legacy_usermeta( (int) $row->user_id, (string) $row->plan_title, 'active', (string) $new_expiry );

		$this->audit->log(
			'subscription_extended',
			'subscription',
			$subscription_id,
			array( 'extra_days' => $extra_days, 'extra_sessions' => $extra_sessions, 'new_expiry' => $new_expiry ),
			$actor_id,
			'info'
		);

		return (array) $this->repo->find_by_id( $subscription_id );
	}

	/**
	 * Change subscription lifecycle status (suspend, cancel, reactivate, mark_refunded).
	 *
	 * @param int    $subscription_id Subscription ID.
	 * @param string $new_status      Target status.
	 * @param string $reason          Reason note.
	 * @param bool   $system_triggered True if triggered by WooCommerce refund/cancel hook.
	 * @return array<string, mixed>|WP_Error
	 */
	public function update_status( $subscription_id, $new_status, $reason = '', $system_triggered = false ) {
		$actor_id = get_current_user_id();
		if ( ! $system_triggered && ! $this->permissions->can_manage_subscriptions( $actor_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز تغییر وضعیت اشتراک را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$new_status = InputValidator::validate_enum( $new_status, self::ALLOWED_STATUSES );
		if ( is_wp_error( $new_status ) ) {
			return $new_status;
		}

		$subscription_id = absint( $subscription_id );
		$row             = $this->repo->find_by_id( $subscription_id );
		if ( ! $row ) {
			return new WP_Error( 'subscription_not_found', __( 'اشتراک یافت نشد.', 'notan-academy' ) );
		}

		$now    = current_time( 'mysql' );
		$fields = array(
			'status'     => $new_status,
			'updated_at' => $now,
		);
		if ( 'suspended' === $new_status ) {
			$fields['suspended_at'] = $now;
		} elseif ( 'cancelled' === $new_status ) {
			$fields['cancelled_at'] = $now;
		} elseif ( 'refunded' === $new_status ) {
			$fields['refunded_at'] = $now;
		}
		if ( '' !== $reason ) {
			$fields['notes'] = trim( (string) ( $row->notes ?? '' ) . "\n[{$new_status}]: " . InputValidator::sanitize_text( $reason, 250 ) );
		}

		$this->repo->update( $fields, array( 'id' => $subscription_id ) );
		$this->sync_legacy_usermeta( (int) $row->user_id, (string) $row->plan_title, $new_status, (string) $row->expiry_date );

		$this->audit->log(
			'subscription_status_changed',
			'subscription',
			$subscription_id,
			array( 'old_status' => (string) $row->status, 'new_status' => $new_status ),
			$system_triggered ? 0 : $actor_id,
			'notice'
		);

		do_action( 'notan_academy_subscription_status_changed', $subscription_id, $new_status, (int) $row->user_id );
		return (array) $this->repo->find_by_id( $subscription_id );
	}

	/**
	 * Atomically deduct 1 session credit from a session-pack subscription.
	 *
	 * @param int $subscription_id Subscription ID.
	 * @return int|WP_Error Remaining sessions count.
	 */
	public function consume_session_credit( $subscription_id ) {
		global $wpdb;
		$subscription_id = absint( $subscription_id );
		if ( $subscription_id <= 0 ) {
			return new WP_Error( 'invalid_subscription', __( 'شناسه اشتراک نامعتبر است.', 'notan-academy' ) );
		}

		$table = $this->repo->table();
		if ( ! $this->repo->has_column( 'sessions_remaining' ) ) {
			return new WP_Error( 'migration_required', __( 'ستون جلسات اشتراک هنوز به دیتابیس اضافه نشده است.', 'notan-academy' ) );
		}

		return $this->transactions->transactional(
			function () use ( $wpdb, $table, $subscription_id ) {
				$affected = $wpdb->query(
					$wpdb->prepare(
						"UPDATE {$table} SET sessions_remaining = sessions_remaining - 1, updated_at = %s WHERE id = %d AND status = 'active' AND sessions_remaining > 0", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						current_time( 'mysql' ),
						$subscription_id
					)
				);
				if ( false === $affected || 0 === (int) $affected ) {
					return new WP_Error( 'no_subscription_sessions', __( 'سهمیه جلسات اشتراک به پایان رسیده یا اشتراک فعال نیست.', 'notan-academy' ) );
				}
				return (int) $wpdb->get_var(
					$wpdb->prepare( "SELECT sessions_remaining FROM {$table} WHERE id = %d", $subscription_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				);
			}
		);
	}

	/**
	 * Daily cron processor: marks expired subscriptions cleanly respecting grace periods
	 * and triggers renewal-warning / expired events.
	 *
	 * @return array{expired_count: int, expiring_warned: int}
	 */
	public function process_daily_expirations_and_reminders() {
		global $wpdb;
		$today = wp_date( 'Y-m-d' );
		$stats = array( 'expired_count' => 0, 'expiring_warned' => 0 );

		if ( ! $this->repo->table_exists() ) {
			return $stats;
		}

		$table     = $this->repo->table();
		$has_grace = $this->repo->has_column( 'grace_until' );
		$cond_sql  = $has_grace
			? '(expiry_date IS NOT NULL AND ((grace_until IS NOT NULL AND grace_until < %s) OR (grace_until IS NULL AND expiry_date < %s)))'
			: '(expiry_date IS NOT NULL AND expiry_date < %s)';
		$params    = $has_grace ? array( $today, $today ) : array( $today );

		$to_expire = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, user_id, plan_title, expiry_date FROM {$table} WHERE status = 'active' AND {$cond_sql}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$params
			)
		);

		if ( is_array( $to_expire ) ) {
			foreach ( $to_expire as $sub ) {
				$this->update_status( (int) $sub->id, 'expired', __( 'پایان اعتبار دوره زمانی اشتراک (بررسی روزانه)', 'notan-academy' ), true );
				$this->repo->update( array( 'notified_expired_at' => current_time( 'mysql' ) ), array( 'id' => (int) $sub->id ) );
				do_action( 'notan_academy_subscription_expired', $sub );
				$stats['expired_count']++;
			}
		}

		// Expiring soon warnings (default 5 days from SMS settings / academy settings).
		$sms_settings = class_exists( 'Notan_Academy_SMS_Manager' ) ? \Notan_Academy_SMS_Manager::get_static_settings() : array();
		$warn_days    = max( 1, min( 30, absint( isset( $sms_settings['renewal_warning_days'] ) ? $sms_settings['renewal_warning_days'] : 5 ) ) );
		$target_date  = gmdate( 'Y-m-d', strtotime( $today . ' +' . $warn_days . ' days' ) );

		$expiring_soon = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, user_id, plan_title, expiry_date FROM {$table}
				 WHERE status = 'active' AND expiry_date BETWEEN %s AND %s AND (notified_expiring_at IS NULL OR notified_expiring_at = '')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$today,
				$target_date
			)
		);

		if ( is_array( $expiring_soon ) ) {
			foreach ( $expiring_soon as $sub ) {
				$days_left = max( 1, (int) floor( ( strtotime( (string) $sub->expiry_date ) - strtotime( $today ) ) / DAY_IN_SECONDS ) );
				$this->repo->update( array( 'notified_expiring_at' => current_time( 'mysql' ) ), array( 'id' => (int) $sub->id ) );
				do_action( 'notan_academy_subscription_expiring_soon', $sub, $days_left );
				$stats['expiring_warned']++;
			}
		}

		return $stats;
	}

	/**
	 * Keep theme compatibility user meta updated cleanly without breaking existing templates.
	 */
	private function sync_legacy_usermeta( $user_id, $plan_title, $status, $expiry_date ) {
		if ( class_exists( 'Notan_Academy_Theme_Compat' ) ) {
			\Notan_Academy_Theme_Compat::set_suppress_sync( true );
		}
		update_user_meta( $user_id, '_notan_membership_plan', sanitize_text_field( $plan_title ) );
		update_user_meta( $user_id, '_notan_membership_status', sanitize_key( $status ) );
		if ( '' !== $expiry_date ) {
			update_user_meta( $user_id, '_notan_membership_expiry', sanitize_text_field( $expiry_date ) );
		}
		if ( class_exists( 'Notan_Academy_Theme_Compat' ) ) {
			\Notan_Academy_Theme_Compat::set_suppress_sync( false );
		}
	}
}
