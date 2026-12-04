<?php
/**
 * Notan Academy — Payment & Refund Ledger Repository
 *
 * Stores payments in `wp_notan_payments` when migration 2.4.0 is applied,
 * or safely in option ledger `notan_academy_payments_fallback` when DB is still 2.0.0.
 *
 * @package NotanAcademy\Repositories
 * @since   2.0.0
 */

namespace NotanAcademy\Repositories;

use NotanAcademy\Database\BaseRepository;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PaymentRepository extends BaseRepository {

	const FALLBACK_OPTION = 'notan_academy_payments_fallback';

	protected function get_table_suffix() {
		return 'payments';
	}

	protected function get_column_formats() {
		return array(
			'user_id'             => '%d',
			'subscription_id'     => '%d',
			'enrollment_id'       => '%d',
			'wc_order_id'         => '%d',
			'invoice_ref'         => '%s',
			'amount_toman'        => '%d',
			'discount_toman'      => '%d',
			'tax_toman'           => '%d',
			'refund_amount_toman' => '%d',
			'currency'            => '%s',
			'payment_method'      => '%s',
			'gateway_ref'         => '%s',
			'status'              => '%s',
			'notes'               => '%s',
			'paid_at'             => '%s',
			'refunded_at'         => '%s',
			'created_by'          => '%d',
			'created_at'          => '%s',
			'updated_at'          => '%s',
		);
	}

	/**
	 * Record a payment entry using DB table or safe fallback option.
	 *
	 * @param array<string, mixed> $data Payment data.
	 * @return int|WP_Error Inserted payment ID.
	 */
	public function record_payment( array $data ) {
		$now = current_time( 'mysql' );
		$row = array_merge(
			array(
				'user_id'             => 0,
				'subscription_id'     => 0,
				'enrollment_id'       => 0,
				'wc_order_id'         => 0,
				'invoice_ref'         => '',
				'amount_toman'        => 0,
				'discount_toman'      => 0,
				'tax_toman'           => 0,
				'refund_amount_toman' => 0,
				'currency'            => 'IRT',
				'payment_method'      => 'manual',
				'gateway_ref'         => '',
				'status'              => 'paid',
				'notes'               => '',
				'paid_at'             => $now,
				'refunded_at'         => null,
				'created_by'          => get_current_user_id(),
				'created_at'          => $now,
				'updated_at'          => $now,
			),
			$data
		);

		if ( $this->table_exists() ) {
			return $this->insert( $row );
		}

		$items = get_option( self::FALLBACK_OPTION, array() );
		if ( ! is_array( $items ) ) {
			$items = array();
		}
		$next_id        = count( $items ) + 1;
		$row['id']      = $next_id;
		$items[]        = $row;
		update_option( self::FALLBACK_OPTION, array_slice( $items, -1000 ), false );
		return $next_id;
	}

	/**
	 * Find payment by WooCommerce order ID (for idempotency).
	 *
	 * @param int $wc_order_id Order ID.
	 * @return object|null
	 */
	public function find_by_wc_order( $wc_order_id ) {
		$wc_order_id = absint( $wc_order_id );
		if ( $wc_order_id <= 0 ) {
			return null;
		}
		if ( $this->table_exists() ) {
			return $this->find_one_by( array( 'wc_order_id' => $wc_order_id ) );
		}
		$items = get_option( self::FALLBACK_OPTION, array() );
		if ( is_array( $items ) ) {
			foreach ( $items as $it ) {
				if ( (int) ( $it['wc_order_id'] ?? 0 ) === $wc_order_id ) {
					return (object) $it;
				}
			}
		}
		return null;
	}

	/**
	 * Update payment status / refund fields safely across table or fallback.
	 *
	 * @param int                  $payment_id Payment ID.
	 * @param array<string, mixed> $fields     Updated fields.
	 * @return bool|WP_Error
	 */
	public function update_payment( $payment_id, array $fields ) {
		$payment_id           = absint( $payment_id );
		$fields['updated_at'] = current_time( 'mysql' );

		if ( $this->table_exists() ) {
			$res = $this->update( $fields, array( 'id' => $payment_id ) );
			return is_wp_error( $res ) ? $res : true;
		}

		$items = get_option( self::FALLBACK_OPTION, array() );
		if ( is_array( $items ) ) {
			foreach ( $items as $idx => $it ) {
				if ( (int) ( $it['id'] ?? 0 ) === $payment_id ) {
					$items[ $idx ] = array_merge( $it, $fields );
					update_option( self::FALLBACK_OPTION, $items, false );
					return true;
				}
			}
		}
		return new WP_Error( 'payment_not_found', __( 'رکورد پرداخت یافت نشد.', 'notan-academy' ) );
	}

	/**
	 * List payments filtered by user_id, status, from_date, to_date, payment_method.
	 *
	 * @param array<string, mixed> $args Filters.
	 * @return array<int, object>
	 */
	public function list_payments( array $args = array() ) {
		global $wpdb;

		if ( $this->table_exists() ) {
			$table  = $this->table();
			$users  = $wpdb->users;
			$where  = array( '1 = 1' );
			$params = array();

			if ( ! empty( $args['user_id'] ) ) {
				$where[]  = 'p.user_id = %d';
				$params[] = absint( $args['user_id'] );
			}
			if ( ! empty( $args['status'] ) ) {
				$where[]  = 'p.status = %s';
				$params[] = sanitize_key( (string) $args['status'] );
			}
			if ( ! empty( $args['payment_method'] ) ) {
				$where[]  = 'p.payment_method = %s';
				$params[] = sanitize_key( (string) $args['payment_method'] );
			}
			if ( ! empty( $args['from_date'] ) ) {
				$where[]  = 'p.created_at >= %s';
				$params[] = sanitize_text_field( (string) $args['from_date'] ) . ' 00:00:00';
			}
			if ( ! empty( $args['to_date'] ) ) {
				$where[]  = 'p.created_at <= %s';
				$params[] = sanitize_text_field( (string) $args['to_date'] ) . ' 23:59:59';
			}

			$limit    = max( 1, min( 500, absint( isset( $args['limit'] ) ? $args['limit'] : 100 ) ) );
			$sql      = "SELECT p.*, u.display_name, u.user_email
				FROM {$table} p
				LEFT JOIN {$users} u ON p.user_id = u.ID
				WHERE " . implode( ' AND ', $where ) . '
				ORDER BY p.id DESC
				LIMIT %d'; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$params[] = $limit;
			$rows     = $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			return is_array( $rows ) ? $rows : array();
		}

		$items = get_option( self::FALLBACK_OPTION, array() );
		if ( ! is_array( $items ) ) {
			return array();
		}
		$out = array();
		foreach ( array_reverse( $items ) as $it ) {
			if ( ! empty( $args['user_id'] ) && (int) ( $it['user_id'] ?? 0 ) !== absint( $args['user_id'] ) ) {
				continue;
			}
			if ( ! empty( $args['status'] ) && (string) ( $it['status'] ?? '' ) !== sanitize_key( (string) $args['status'] ) ) {
				continue;
			}
			$u                  = get_userdata( (int) ( $it['user_id'] ?? 0 ) );
			$it['display_name'] = $u ? $u->display_name : '';
			$it['user_email']   = $u ? $u->user_email : '';
			$out[]              = (object) $it;
		}
		return $out;
	}
}
