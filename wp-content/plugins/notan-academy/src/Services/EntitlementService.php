<?php
/**
 * Notan Academy — Subscription Entitlement & Restricted Renewal Gate Service
 *
 * Enforces program-scoped subscription access rules:
 * - Login is NEVER blocked when a subscription expires.
 * - Expired users see a clear Restricted Renewal Portal + payment history + checkout options.
 * - Expiring Program/Plan A NEVER revokes active access to unrelated Program/Plan B.
 * - Evaluates configurable grace period (`subscription_grace_days`).
 *
 * @package NotanAcademy\Services
 * @since   2.1.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Repositories\SubscriptionPlanRepository;
use NotanAcademy\Repositories\SubscriptionRepository;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EntitlementService {

	private $subs;
	private $plans;
	private $settings;

	public function __construct(
		SubscriptionRepository $subs,
		SubscriptionPlanRepository $plans,
		SettingsService $settings
	) {
		$this->subs     = $subs;
		$this->plans    = $plans;
		$this->settings = $settings;
	}

	/**
	 * Evaluate user's overall & per-program subscription access cleanly without locking login.
	 *
	 * @param int $user_id         Athlete WP user ID.
	 * @param int $sport_or_plan_id Optional sport/plan scope (0 = global).
	 * @return array<string, mixed>
	 */
	public function evaluate_user_entitlement( $user_id, $sport_or_plan_id = 0 ) {
		$user_id          = absint( $user_id );
		$sport_or_plan_id = absint( $sport_or_plan_id );

		if ( $user_id <= 0 ) {
			return array(
				'state'                 => 'none',
				'has_active_access'     => false,
				'in_grace_period'       => false,
				'restricted_renewal'    => true,
				'login_allowed'         => true,
				'active_subscriptions'  => array(),
				'expired_subscriptions' => array(),
				'grace_days_remaining'  => 0,
			);
		}

		$all_subs   = $this->subs->find_by_user( $user_id );
		$today_ts   = strtotime( wp_date( 'Y-m-d' ) . ' 00:00:00' );
		$grace_days = max( 0, absint( $this->settings->get( 'subscription_grace_days', 3 ) ) );

		$active  = array();
		$grace   = array();
		$expired = array();

		foreach ( $all_subs as $sub ) {
			$st          = (string) ( $sub->status ?? 'active' );
			$expiry_str  = (string) ( $sub->expiry_date ?? '' );
			$expiry_ts   = '' !== $expiry_str ? strtotime( $expiry_str . ' 23:59:59' ) : false;
			$expiry_day  = '' !== $expiry_str ? strtotime( $expiry_str . ' 00:00:00' ) : false;
			$sub_plan_id = (int) ( $sub->plan_id ?? 0 );

			if ( $sport_or_plan_id > 0 && $sub_plan_id > 0 && $sub_plan_id !== $sport_or_plan_id ) {
				// Scoped check: only count subscriptions matching requested plan/program or global bundles.
				$plan_row = $this->plans->find_by_id( $sub_plan_id );
				$plan_sport = $plan_row ? (int) ( $plan_row->sport_id ?? 0 ) : 0;
				if ( $plan_sport > 0 && $plan_sport !== $sport_or_plan_id ) {
					continue;
				}
			}

			if ( 'active' === $st ) {
				if ( false === $expiry_ts || $expiry_ts >= $today_ts ) {
					$active[] = $sub;
					continue;
				}
				// Past expiry date — check grace period against date boundary rather than 23:59:59 vs 00:00:00.
				$days_past = false !== $expiry_day ? max( 0, (int) round( ( $today_ts - $expiry_day ) / DAY_IN_SECONDS ) ) : 0;
				if ( $grace_days > 0 && $days_past <= $grace_days ) {
					$grace[] = array( 'sub' => $sub, 'days_remaining' => max( 0, $grace_days - $days_past ) );
					continue;
				}
				$expired[] = $sub;
			} elseif ( 'expired' === $st ) {
				if ( false !== $expiry_day && $grace_days > 0 ) {
					$days_past = max( 0, (int) round( ( $today_ts - $expiry_day ) / DAY_IN_SECONDS ) );
					if ( $days_past <= $grace_days ) {
						$grace[] = array( 'sub' => $sub, 'days_remaining' => max( 0, $grace_days - $days_past ) );
						continue;
					}
				}
				$expired[] = $sub;
			}
		}

		$state             = 'none';
		$has_active_access = false;
		$in_grace          = false;
		$grace_rem         = 0;

		if ( ! empty( $active ) ) {
			$state             = 'active';
			$has_active_access = true;
		} elseif ( ! empty( $grace ) ) {
			$state             = 'grace';
			$has_active_access = true;
			$in_grace          = true;
			$grace_rem         = (int) $grace[0]['days_remaining'];
		} elseif ( ! empty( $expired ) ) {
			$state = 'expired';
		}

		return array(
			'state'                 => $state,
			'has_active_access'     => $has_active_access,
			'in_grace_period'       => $in_grace,
			'restricted_renewal'    => ( 'expired' === $state ),
			'login_allowed'         => true, // Policy: expired subscription NEVER locks account login.
			'active_subscriptions'  => $active,
			'expired_subscriptions' => $expired,
			'grace_days_remaining'  => $grace_rem,
		);
	}

	/**
	 * Verify if user has active access to a specific assignment/program (isolated per program).
	 *
	 * @param int    $user_id       Athlete user ID.
	 * @param object $assignment    Assignment row.
	 * @return true|WP_Error
	 */
	public function assert_program_access( $user_id, $assignment ) {
		$all_subs = $this->subs->find_by_user( absint( $user_id ) );
		// If academy has not issued subscriptions for this user at all (legacy free/assigned program), allow access.
		if ( empty( $all_subs ) ) {
			return true;
		}

		$sport_id = is_object( $assignment ) ? absint( $assignment->sport_id ?? 0 ) : 0;
		$eval     = $this->evaluate_user_entitlement( $user_id, $sport_id );
		if ( ! empty( $eval['has_active_access'] ) ) {
			return true;
		}

		// Check if user holds ANY active global subscription that includes online plans.
		$global = $this->evaluate_user_entitlement( $user_id, 0 );
		if ( ! empty( $global['has_active_access'] ) ) {
			return true;
		}

		return new WP_Error(
			'subscription_expired_renewal_required',
			__( 'اعتبار اشتراک شما برای این برنامه به پایان رسیده است. جهت بازگشایی محتوای تمرینی لطفاً از بخش تمدید اقدام کنید.', 'notan-academy' ),
			array( 'status' => 402 )
		);
	}

	/**
	 * Build available renewal plans & WooCommerce checkout URLs for the Renewal Portal.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_renewal_options() {
		$plans = $this->plans->list_active();
		$out   = array();
		foreach ( $plans as $p ) {
			$wc_pid      = (int) ( $p->wc_product_id ?? 0 );
			$checkout_url = '';
			if ( $wc_pid > 0 ) {
				$checkout_url = function_exists( 'wc_get_checkout_url' )
					? add_query_arg( 'add-to-cart', $wc_pid, wc_get_checkout_url() )
					: home_url( '/?add-to-cart=' . $wc_pid );
			}
			$out[] = array(
				'id'            => (int) $p->id,
				'title'         => (string) $p->title,
				'duration_days' => (int) $p->duration_days,
				'price_toman'   => (int) $p->price_toman,
				'wc_product_id' => $wc_pid,
				'checkout_url'  => $checkout_url,
				'description'   => (string) ( $p->description ?? '' ),
			);
		}
		return $out;
	}
}
