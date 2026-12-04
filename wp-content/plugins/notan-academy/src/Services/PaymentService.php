<?php
/**
 * Notan Academy — Payment & Refund Ledger Service (Phase 4)
 *
 * Manages manual & gateway payments, deterministic NTN-YYYYMMDD-ID invoice references,
 * strict permission-checked full/partial refunds, and real net revenue computation:
 * net_revenue = gross_sales - discounts + taxes - refunds - cancelled_amount.
 *
 * @package NotanAcademy\Services
 * @since   2.0.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Repositories\PaymentRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\InputValidator;
use NotanAcademy\Security\PermissionService;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PaymentService {

	const ALLOWED_METHODS  = array( 'woocommerce', 'card_to_card', 'cash', 'pos', 'online_gateway', 'manual' );
	const ALLOWED_STATUSES = array( 'pending', 'paid', 'failed', 'refunded', 'partially_refunded', 'cancelled' );

	private $repo;
	private $permissions;
	private $audit;

	public function __construct(
		PaymentRepository $repo,
		PermissionService $permissions,
		AuditLogger $audit
	) {
		$this->repo        = $repo;
		$this->permissions = $permissions;
		$this->audit       = $audit;
	}

	/**
	 * Record a payment entry (manual staff recording or automated WooCommerce sync).
	 *
	 * @param array<string, mixed> $data             Payment payload.
	 * @param bool                 $system_triggered Bypass user capability check only for verified backend webhook/WC hooks.
	 * @return array<string, mixed>|WP_Error
	 */
	public function record_payment( array $data, $system_triggered = false ) {
		$actor_id = get_current_user_id();
		if ( ! $system_triggered && ! $this->permissions->can_manage_payments( $actor_id ) && ! $this->permissions->can_manage_academy( $actor_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز ثبت پرداخت را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$user_id = absint( isset( $data['user_id'] ) ? $data['user_id'] : 0 );
		if ( $user_id <= 0 ) {
			return new WP_Error( 'invalid_payment_user', __( 'شناسه کاربر پرداخت‌کننده نامعتبر است.', 'notan-academy' ) );
		}

		$amount = InputValidator::validate_int_range( isset( $data['amount_toman'] ) ? $data['amount_toman'] : 0, 0, 2000000000 );
		if ( is_wp_error( $amount ) ) {
			return $amount;
		}
		$discount = InputValidator::validate_int_range( isset( $data['discount_toman'] ) ? $data['discount_toman'] : 0, 0, 2000000000 );
		if ( is_wp_error( $discount ) ) {
			return $discount;
		}
		$tax = InputValidator::validate_int_range( isset( $data['tax_toman'] ) ? $data['tax_toman'] : 0, 0, 2000000000 );
		if ( is_wp_error( $tax ) ) {
			return $tax;
		}

		$method = InputValidator::validate_enum( isset( $data['payment_method'] ) ? $data['payment_method'] : 'manual', self::ALLOWED_METHODS );
		if ( is_wp_error( $method ) ) {
			return $method;
		}

		$status = InputValidator::validate_enum( isset( $data['status'] ) ? $data['status'] : 'paid', self::ALLOWED_STATUSES );
		if ( is_wp_error( $status ) ) {
			return $status;
		}

		$wc_order_id = absint( isset( $data['wc_order_id'] ) ? $data['wc_order_id'] : 0 );
		if ( $wc_order_id > 0 ) {
			$existing = $this->repo->find_by_wc_order( $wc_order_id );
			if ( $existing ) {
				return (array) $existing;
			}
		}

		$now        = current_time( 'mysql' );
		$payment_id = $this->repo->record_payment(
			array(
				'user_id'             => $user_id,
				'subscription_id'     => absint( isset( $data['subscription_id'] ) ? $data['subscription_id'] : 0 ),
				'enrollment_id'       => absint( isset( $data['enrollment_id'] ) ? $data['enrollment_id'] : 0 ),
				'wc_order_id'         => $wc_order_id,
				'invoice_ref'         => ! empty( $data['invoice_ref'] ) ? InputValidator::sanitize_text( $data['invoice_ref'], 64 ) : '',
				'amount_toman'        => $amount,
				'discount_toman'      => $discount,
				'tax_toman'           => $tax,
				'refund_amount_toman' => 0,
				'currency'            => 'IRT',
				'payment_method'      => $method,
				'gateway_ref'         => InputValidator::sanitize_text( isset( $data['gateway_ref'] ) ? $data['gateway_ref'] : '', 120 ),
				'status'              => $status,
				'notes'               => InputValidator::sanitize_textarea( isset( $data['notes'] ) ? $data['notes'] : '', 1000 ),
				'paid_at'             => 'paid' === $status ? ( ! empty( $data['paid_at'] ) ? sanitize_text_field( (string) $data['paid_at'] ) : $now ) : null,
				'created_by'          => $actor_id,
			)
		);

		if ( is_wp_error( $payment_id ) ) {
			return $payment_id;
		}

		$invoice_ref = ! empty( $data['invoice_ref'] )
			? InputValidator::sanitize_text( $data['invoice_ref'], 64 )
			: sprintf( 'NTN-%s-%d', wp_date( 'Ymd' ), (int) $payment_id );
		$this->repo->update_payment( (int) $payment_id, array( 'invoice_ref' => $invoice_ref ) );

		$this->audit->log(
			'payment_recorded',
			'payment',
			(int) $payment_id,
			array(
				'user_id'      => $user_id,
				'amount_toman' => $amount,
				'method'       => $method,
				'status'       => $status,
				'invoice_ref'  => $invoice_ref,
			),
			$system_triggered ? 0 : $actor_id,
			'info'
		);

		$record = $this->find_payment( (int) $payment_id );
		do_action( 'notan_academy_payment_recorded', $record );
		return $record ? $record : array( 'id' => (int) $payment_id, 'invoice_ref' => $invoice_ref );
	}

	/**
	 * Process a full or partial refund strictly via `PermissionService::can_process_refunds()`.
	 *
	 * @param int    $payment_id   Payment row ID.
	 * @param int    $refund_toman Refund amount in Toman (0 = full remaining amount).
	 * @param string $reason       Audit note.
	 * @return array<string, mixed>|WP_Error
	 */
	public function process_refund( $payment_id, $refund_toman = 0, $reason = '' ) {
		$actor_id = get_current_user_id();
		if ( ! $this->permissions->can_process_refunds( $actor_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'فقط مدیر مالی یا مدیر کل مجاز به ثبت استرداد وجه هستند.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$payment_id = absint( $payment_id );
		$payment    = $this->find_payment( $payment_id );
		if ( ! $payment ) {
			return new WP_Error( 'payment_not_found', __( 'تراکنش پرداخت یافت نشد.', 'notan-academy' ) );
		}

		$gross      = (int) ( $payment['amount_toman'] ?? 0 );
		$already    = (int) ( $payment['refund_amount_toman'] ?? 0 );
		$refundable = max( 0, $gross - $already );
		if ( $refundable <= 0 ) {
			return new WP_Error( 'already_fully_refunded', __( 'کل مبلغ این پرداخت قبلاً مسترد شده است.', 'notan-academy' ) );
		}

		$req_refund = absint( $refund_toman );
		$apply      = ( 0 === $req_refund ) ? $refundable : $req_refund;
		if ( $apply > $refundable ) {
			return new WP_Error( 'refund_exceeds_paid', __( 'مبلغ استرداد نمی‌تواند از مبلغ قابل استرداد تراکنش بیشتر باشد.', 'notan-academy' ) );
		}

		$new_total  = $already + $apply;
		$new_status = ( $new_total >= $gross ) ? 'refunded' : 'partially_refunded';
		$notes      = trim( (string) ( $payment['notes'] ?? '' ) . "\n[استرداد " . number_format_i18n( $apply ) . ' تومان]: ' . InputValidator::sanitize_text( $reason, 200 ) );

		$res = $this->repo->update_payment(
			$payment_id,
			array(
				'refund_amount_toman' => $new_total,
				'status'              => $new_status,
				'refunded_at'         => current_time( 'mysql' ),
				'notes'               => $notes,
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$this->audit->log(
			'payment_refunded',
			'payment',
			$payment_id,
			array( 'refund_amount_toman' => $apply, 'total_refunded' => $new_total, 'status' => $new_status ),
			$actor_id,
			'warning'
		);

		do_action( 'notan_academy_payment_refunded', $payment_id, $apply, (int) $payment['subscription_id'] );
		return $this->find_payment( $payment_id );
	}

	/**
	 * List formatted payment ledger entries.
	 *
	 * @param array<string, mixed> $args Filters (`user_id`, `status`, `from_date`, `to_date`).
	 * @return array<int, array<string, mixed>>
	 */
	public function list_payments( array $args = array() ) {
		$actor_id = get_current_user_id();
		$is_fin   = $this->permissions->can_manage_financials( $actor_id ) || $this->permissions->can_manage_academy( $actor_id );
		if ( ! $is_fin ) {
			if ( empty( $args['user_id'] ) || absint( $args['user_id'] ) !== $actor_id ) {
				return array();
			}
		}

		$rows = $this->repo->list_payments( $args );
		return array_map(
			static function ( $r ) {
				return (array) $r;
			},
			$rows
		);
	}

	/**
	 * Compute real revenue summary from stored ledger records.
	 * Formula: net_revenue = gross_sales - discounts + taxes - refunds - cancelled_amount.
	 *
	 * @param string $from_date Optional YYYY-MM-DD.
	 * @param string $to_date   Optional YYYY-MM-DD.
	 * @return array<string, int>
	 */
	public function calculate_financial_summary( $from_date = '', $to_date = '' ) {
		$rows = $this->repo->list_payments(
			array(
				'from_date' => $from_date,
				'to_date'   => $to_date,
				'limit'     => 500,
			)
		);

		$gross     = 0;
		$discounts = 0;
		$taxes     = 0;
		$refunds   = 0;
		$cancelled = 0;
		$count     = 0;

		foreach ( $rows as $row ) {
			$st = (string) ( $row->status ?? '' );
			if ( 'failed' === $st ) {
				continue;
			}
			$count++;
			$amt        = (int) ( $row->amount_toman ?? 0 );
			$disc       = (int) ( $row->discount_toman ?? 0 );
			$tx         = (int) ( $row->tax_toman ?? 0 );
			$ref        = (int) ( $row->refund_amount_toman ?? 0 );
			$gross     += $amt;
			$discounts += $disc;
			$taxes     += $tx;
			$refunds   += $ref;
			if ( 'cancelled' === $st ) {
				$cancelled += $amt;
			}
		}

		$net = $gross - $discounts + $taxes - $refunds - $cancelled;

		return array(
			'transactions_count' => $count,
			'gross_toman'        => $gross,
			'discounts_toman'    => $discounts,
			'taxes_toman'        => $taxes,
			'refunds_toman'      => $refunds,
			'cancelled_toman'    => $cancelled,
			'net_revenue_toman'  => max( 0, $net ),
		);
	}

	/**
	 * Find single payment entry by ID.
	 *
	 * @param int $payment_id Payment ID.
	 * @return array<string, mixed>|null
	 */
	public function find_payment( $payment_id ) {
		$payment_id = absint( $payment_id );
		if ( $payment_id <= 0 ) {
			return null;
		}
		if ( $this->repo->table_exists() ) {
			$row = $this->repo->find_by_id( $payment_id );
			return $row ? (array) $row : null;
		}
		foreach ( $this->repo->list_payments( array( 'limit' => 500 ) ) as $row ) {
			if ( (int) ( $row->id ?? 0 ) === $payment_id ) {
				return (array) $row;
			}
		}
		return null;
	}
}
