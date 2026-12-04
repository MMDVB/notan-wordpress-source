<?php
/**
 * Notan Academy — WooCommerce Order & Refund Sync Service (Phase 4)
 *
 * Strictly HPOS-safe (`wc_get_order`, `$order->get_meta()`, `$order->update_meta_data()`, `$order->save()`).
 * Syncs WooCommerce orders to Subscriptions, Class Enrollments, and Payments with strict
 * idempotency locks preventing duplicate subscriptions or payments when hooks re-fire.
 *
 * @package NotanAcademy\Services
 * @since   2.0.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Repositories\ClassRepository;
use NotanAcademy\Repositories\PaymentRepository;
use NotanAcademy\Repositories\SubscriptionRepository;
use NotanAcademy\Security\AuditLogger;
use Notan_Academy_Migrator;
use Notan_Academy_Roles;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WooCommerceIntegrationService {

	const ORDER_PROCESSED_META = '_notan_academy_processed';

	private $plans;
	private $subscriptions;
	private $enrollments;
	private $classes;
	private $payments;
	private $sub_repo;
	private $pay_repo;
	private $audit;
	/** @var CourseService|null */
	private $courses;

	public function __construct(
		SubscriptionPlanService $plans,
		SubscriptionService $subscriptions,
		EnrollmentService $enrollments,
		ClassRepository $classes,
		PaymentService $payments,
		SubscriptionRepository $sub_repo,
		PaymentRepository $pay_repo,
		AuditLogger $audit,
		$course_service = null
	) {
		$this->plans         = $plans;
		$this->subscriptions = $subscriptions;
		$this->enrollments   = $enrollments;
		$this->classes       = $classes;
		$this->payments      = $payments;
		$this->sub_repo      = $sub_repo;
		$this->pay_repo      = $pay_repo;
		$this->audit         = $audit;
		$this->courses       = ( $course_service instanceof CourseService ) ? $course_service : null;
	}

	/**
	 * Register HPOS-compatible WooCommerce lifecycle hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'woocommerce_order_status_completed', array( $this, 'handle_order_paid' ), 15, 1 );
		add_action( 'woocommerce_order_status_processing', array( $this, 'handle_order_paid' ), 15, 1 );
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'handle_order_cancelled' ), 15, 1 );
		add_action( 'woocommerce_order_status_failed', array( $this, 'handle_order_failed' ), 15, 1 );
		add_action( 'woocommerce_order_status_refunded', array( $this, 'handle_order_refunded' ), 15, 1 );
	}

	/**
	 * Process paid/completed WooCommerce order idempotently.
	 *
	 * @param int $order_id WooCommerce Order ID.
	 * @return void
	 */
	public function handle_order_paid( $order_id ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( absint( $order_id ) );
		if ( ! $order ) {
			return;
		}

		// Idempotency lock prevents double subscriptions/enrollments/payments across processing->completed transitions.
		if ( 'yes' === $order->get_meta( self::ORDER_PROCESSED_META ) ) {
			return;
		}

		$user_id = (int) $order->get_customer_id();
		if ( $user_id <= 0 ) {
			return;
		}

		// Ensure athlete profile & role are synced without overwriting existing roles.
		if ( class_exists( 'Notan_Academy_Migrator' ) ) {
			Notan_Academy_Migrator::sync_single_athlete_from_user( $user_id, false );
		}
		$wp_user = get_userdata( $user_id );
		if ( $wp_user instanceof WP_User && ! in_array( Notan_Academy_Roles::ROLE_ATHLETE, (array) $wp_user->roles, true ) ) {
			$wp_user->add_role( Notan_Academy_Roles::ROLE_ATHLETE );
		}

		$legacy_membership_pid = absint( get_option( 'notan_membership_product_id', 0 ) );
		$handled_item          = false;

		foreach ( $order->get_items() as $item ) {
			$product_id = (int) $item->get_product_id();
			if ( $product_id <= 0 ) {
				continue;
			}

			$line_total    = (int) round( (float) $item->get_total() );
			$line_subtotal = (int) round( (float) $item->get_subtotal() );
			$line_discount = max( 0, $line_subtotal - $line_total );
			$line_tax      = (int) round( (float) $item->get_total_tax() );

			// 1. Check configurable subscription plans linked to this WC product.
			$plan = $this->plans->find_by_wc_product( $product_id );
			if ( $plan || ( $legacy_membership_pid > 0 && $product_id === $legacy_membership_pid ) ) {
				$this->subscriptions->activate_subscription(
					array(
						'user_id'          => $user_id,
						'plan_id'          => $plan ? (int) $plan['id'] : 0,
						'plan_title'       => $plan ? $plan['title'] : sanitize_text_field( (string) $item->get_name() ),
						'wc_order_id'      => (int) $order->get_id(),
						'wc_product_id'    => $product_id,
						'duration_days'    => $plan ? (int) $plan['duration_days'] : 30,
						'sessions_total'   => $plan ? (int) $plan['sessions_count'] : 0,
						'price_paid_toman' => $line_total > 0 ? $line_total : ( $plan ? (int) $plan['price_toman'] : 0 ),
						'discount_toman'   => $line_discount,
						'tax_toman'        => $line_tax,
						'payment_method'   => 'woocommerce',
						'gateway_ref'      => (string) $order->get_transaction_id(),
						'source'           => 'woocommerce_order',
						'record_payment'   => true,
					),
					true
				);
				$handled_item = true;
				continue;
			}

			// 2. Check academy classes linked to this WC product.
			$matched_classes = $this->classes->find_all_by( array( 'wc_product_id' => $product_id ) );
			if ( ! empty( $matched_classes ) ) {
				$cls = $matched_classes[0];
				$enr = $this->enrollments->enroll_athlete( (int) $cls->id, $user_id, (int) $order->get_id(), true );
				$this->payments->record_payment(
					array(
						'user_id'        => $user_id,
						'enrollment_id'  => ( is_array( $enr ) && ! empty( $enr['enrollment_id'] ) ) ? (int) $enr['enrollment_id'] : 0,
						'wc_order_id'    => (int) $order->get_id(),
						'amount_toman'   => $line_total,
						'discount_toman' => $line_discount,
						'tax_toman'      => $line_tax,
						'payment_method' => 'woocommerce',
						'gateway_ref'    => (string) $order->get_transaction_id(),
						'status'         => 'paid',
						'notes'          => sanitize_text_field( (string) $cls->title ),
					),
					true
				);
				$handled_item = true;
				continue;
			}

			// 3. Check native Notan Academy courses linked to this WC product or item meta `_notan_course_id`.
			if ( $this->courses ) {
				$course_row      = $this->courses->find_by_wc_product( $product_id );
				$meta_course_id  = absint( method_exists( $item, 'get_meta' ) ? $item->get_meta( '_notan_course_id' ) : 0 );
				$target_course_id = $course_row ? (int) $course_row->id : $meta_course_id;
				if ( $target_course_id > 0 ) {
					$course_enr = $this->courses->enroll_athlete( $target_course_id, $user_id, (int) $order->get_id(), 'woocommerce', true );
					$this->payments->record_payment(
						array(
							'user_id'        => $user_id,
							'enrollment_id'  => ( is_array( $course_enr ) && ! empty( $course_enr['enrollment_id'] ) ) ? (int) $course_enr['enrollment_id'] : 0,
							'wc_order_id'    => (int) $order->get_id(),
							'amount_toman'   => $line_total,
							'discount_toman' => $line_discount,
							'tax_toman'      => $line_tax,
							'payment_method' => 'woocommerce',
							'gateway_ref'    => (string) $order->get_transaction_id(),
							'status'         => 'paid',
							'notes'          => $course_row ? sanitize_text_field( (string) $course_row->title ) : sanitize_text_field( (string) $item->get_name() ),
						),
						true
					);
					$handled_item = true;
				}
			}
		}

		// Record generic academy order payment if order contained an unmapped item inside academy checkout.
		if ( ! $handled_item ) {
			$this->payments->record_payment(
				array(
					'user_id'        => $user_id,
					'wc_order_id'    => (int) $order->get_id(),
					'amount_toman'   => (int) round( (float) $order->get_total() ),
					'discount_toman' => (int) round( (float) $order->get_discount_total() ),
					'tax_toman'      => (int) round( (float) $order->get_total_tax() ),
					'payment_method' => 'woocommerce',
					'gateway_ref'    => (string) $order->get_transaction_id(),
					'status'         => 'paid',
					'notes'          => sprintf( 'سفارش ووکامرس #%s', (string) $order->get_order_number() ),
				),
				true
			);
		}

		$order->update_meta_data( self::ORDER_PROCESSED_META, 'yes' );
		$order->save();

		$this->audit->log(
			'wc_order_synced',
			'wc_order',
			(int) $order->get_id(),
			array( 'user_id' => $user_id, 'handled_academy_item' => $handled_item ),
			0,
			'info'
		);

		do_action( 'notan_academy_wc_order_paid', $order, $user_id );
	}

	/**
	 * Handle cancelled WooCommerce order: cancel linked subscription & payment safely.
	 *
	 * @param int $order_id WooCommerce Order ID.
	 * @return void
	 */
	public function handle_order_cancelled( $order_id ) {
		$order_id = absint( $order_id );
		$sub      = $this->sub_repo->find_one_by( array( 'wc_order_id' => $order_id ) );
		if ( $sub && ! in_array( (string) $sub->status, array( 'cancelled', 'refunded' ), true ) ) {
			$this->subscriptions->update_status( (int) $sub->id, 'cancelled', __( 'لغو خودکار همگام با سفارش ووکامرس', 'notan-academy' ), true );
		}

		$pay = $this->pay_repo->find_by_wc_order( $order_id );
		if ( $pay && 'cancelled' !== (string) $pay->status ) {
			$this->pay_repo->update_payment( (int) $pay->id, array( 'status' => 'cancelled' ) );
		}
	}

	/**
	 * Handle failed WooCommerce order.
	 *
	 * @param int $order_id WooCommerce Order ID.
	 * @return void
	 */
	public function handle_order_failed( $order_id ) {
		$order_id = absint( $order_id );
		$pay      = $this->pay_repo->find_by_wc_order( $order_id );
		if ( $pay ) {
			$this->pay_repo->update_payment( (int) $pay->id, array( 'status' => 'failed' ) );
		}
	}

	/**
	 * Handle refunded WooCommerce order cleanly via HPOS APIs.
	 *
	 * @param int $order_id WooCommerce Order ID.
	 * @return void
	 */
	public function handle_order_refunded( $order_id ) {
		$order_id = absint( $order_id );
		$sub      = $this->sub_repo->find_one_by( array( 'wc_order_id' => $order_id ) );
		if ( $sub && 'refunded' !== (string) $sub->status ) {
			$this->subscriptions->update_status( (int) $sub->id, 'refunded', __( 'استرداد خودکار همگام با سفارش ووکامرس', 'notan-academy' ), true );
		}

		$pay = $this->pay_repo->find_by_wc_order( $order_id );
		if ( $pay && 'refunded' !== (string) $pay->status ) {
			$refund_amount = (int) ( $pay->amount_toman ?? 0 );
			if ( function_exists( 'wc_get_order' ) ) {
				$order = wc_get_order( $order_id );
				if ( $order ) {
					$refunded = (int) round( (float) $order->get_total_refunded() );
					if ( $refunded > 0 ) {
						$refund_amount = $refunded;
					}
				}
			}
			$this->pay_repo->update_payment(
				(int) $pay->id,
				array(
					'status'              => 'refunded',
					'refund_amount_toman' => $refund_amount,
					'refunded_at'         => current_time( 'mysql' ),
				)
			);
		}
	}
}
