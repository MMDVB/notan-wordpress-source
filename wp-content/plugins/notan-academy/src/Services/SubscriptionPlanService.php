<?php
/**
 * Notan Academy — Subscription Plan Service (Phase 4)
 *
 * Manages configurable academy subscription plans across all 9 plan types:
 * monthly, quarterly, semiannual, annual, session_pack, online_coaching,
 * inperson_class, hybrid, and custom.
 *
 * @package NotanAcademy\Services
 * @since   2.0.0
 */

namespace NotanAcademy\Services;

use NotanAcademy\Repositories\SubscriptionPlanRepository;
use NotanAcademy\Security\AuditLogger;
use NotanAcademy\Security\InputValidator;
use NotanAcademy\Security\PermissionService;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SubscriptionPlanService {

	const ALLOWED_TYPES = array(
		'monthly',
		'quarterly',
		'semiannual',
		'annual',
		'session_pack',
		'online_coaching',
		'inperson_class',
		'hybrid',
		'custom',
	);

	const ALLOWED_VISIBILITIES = array( 'public', 'private', 'hidden' );
	const ALLOWED_STATUSES     = array( 'active', 'inactive', 'archived' );
	const OPTION_META_FALLBACK = 'notan_academy_plan_meta_fallback';

	private $repo;
	private $permissions;
	private $audit;

	public function __construct(
		SubscriptionPlanRepository $repo,
		PermissionService $permissions,
		AuditLogger $audit
	) {
		$this->repo        = $repo;
		$this->permissions = $permissions;
		$this->audit       = $audit;
	}

	/**
	 * List plans filtered by status/visibility/sport.
	 *
	 * @param array<string, mixed> $args Filters.
	 * @return array<int, array<string, mixed>>
	 */
	public function list_plans( array $args = array() ) {
		$rows = $this->repo->list_plans( $args );
		$out  = array();
		foreach ( $rows as $row ) {
			$formatted = $this->format_plan( $row );
			if ( ! empty( $args['visibility'] ) && $formatted['visibility'] !== sanitize_key( (string) $args['visibility'] ) ) {
				continue;
			}
			$out[] = $formatted;
		}
		return $out;
	}

	/**
	 * Get public storefront plans with optional WooCommerce checkout URLs.
	 *
	 * @param int $sport_id Optional sport filter.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_public_plans( $sport_id = 0 ) {
		$args = array(
			'status'     => 'active',
			'visibility' => 'public',
		);
		if ( absint( $sport_id ) > 0 ) {
			$args['sport_id'] = absint( $sport_id );
		}
		return $this->list_plans( $args );
	}

	/**
	 * Get a single plan by ID.
	 *
	 * @param int $plan_id Plan ID.
	 * @return array<string, mixed>|null
	 */
	public function get_plan( $plan_id ) {
		$row = $this->repo->find_by_id( absint( $plan_id ) );
		return $row ? $this->format_plan( $row ) : null;
	}

	/**
	 * Find plan matching a WooCommerce product ID.
	 *
	 * @param int $product_id WooCommerce product ID.
	 * @return array<string, mixed>|null
	 */
	public function find_by_wc_product( $product_id ) {
		$product_id = absint( $product_id );
		if ( $product_id <= 0 ) {
			return null;
		}
		$rows = $this->repo->list_plans( array( 'wc_product_id' => $product_id ) );
		if ( empty( $rows ) ) {
			return null;
		}
		return $this->format_plan( $rows[0] );
	}

	/**
	 * Create a subscription plan.
	 *
	 * @param array<string, mixed> $data Plan payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public function create_plan( array $data ) {
		$actor_id = get_current_user_id();
		if ( ! $this->permissions->can_manage_subscriptions( $actor_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز تعریف پلن اشتراک را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$prepared = $this->validate_plan_payload( $data, true );
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		$row_data = $prepared['db'];
		if ( '' === $row_data['slug'] ) {
			$row_data['slug'] = sanitize_title( $row_data['title'] ) . '-' . wp_rand( 100, 999 );
		}
		$row_data['created_at'] = current_time( 'mysql' );

		$plan_id = $this->repo->insert( $row_data );
		if ( is_wp_error( $plan_id ) ) {
			return $plan_id;
		}

		$this->save_fallback_meta( (int) $plan_id, $prepared['meta'] );

		$this->audit->log(
			'subscription_plan_created',
			'subscription_plan',
			(int) $plan_id,
			array( 'title' => $row_data['title'], 'plan_type' => $prepared['meta']['plan_type'], 'price_toman' => $row_data['price_toman'] ),
			$actor_id,
			'info'
		);

		return $this->get_plan( (int) $plan_id );
	}

	/**
	 * Update an existing subscription plan.
	 *
	 * @param int                  $plan_id Plan ID.
	 * @param array<string, mixed> $data    Updated payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public function update_plan( $plan_id, array $data ) {
		$actor_id = get_current_user_id();
		if ( ! $this->permissions->can_manage_subscriptions( $actor_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز ویرایش پلن اشتراک را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$plan_id  = absint( $plan_id );
		$existing = $this->repo->find_by_id( $plan_id );
		if ( ! $existing ) {
			return new WP_Error( 'plan_not_found', __( 'پلن اشتراک یافت نشد.', 'notan-academy' ) );
		}

		$prepared = $this->validate_plan_payload( $data, false );
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		if ( ! empty( $prepared['db'] ) ) {
			$res = $this->repo->update( $prepared['db'], array( 'id' => $plan_id ) );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}

		if ( ! empty( $prepared['meta'] ) ) {
			$this->save_fallback_meta( $plan_id, $prepared['meta'] );
		}

		$this->audit->log(
			'subscription_plan_updated',
			'subscription_plan',
			$plan_id,
			array( 'fields' => array_keys( $prepared['db'] ) ),
			$actor_id,
			'info'
		);

		return $this->get_plan( $plan_id );
	}

	/**
	 * Delete a plan if unused, or archive it when active/historical subscriptions reference it.
	 *
	 * @param int $plan_id Plan ID.
	 * @return array<string, mixed>|WP_Error
	 */
	public function archive_or_delete( $plan_id ) {
		global $wpdb;
		$actor_id = get_current_user_id();
		if ( ! $this->permissions->can_manage_subscriptions( $actor_id ) ) {
			return new WP_Error( 'notan_forbidden', __( 'شما مجوز حذف پلن اشتراک را ندارید.', 'notan-academy' ), array( 'status' => 403 ) );
		}

		$plan_id  = absint( $plan_id );
		$existing = $this->repo->find_by_id( $plan_id );
		if ( ! $existing ) {
			return new WP_Error( 'plan_not_found', __( 'پلن اشتراک یافت نشد.', 'notan-academy' ) );
		}

		$subs_t = \Notan_Academy_Schema::table( 'subscriptions' );
		$used   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$subs_t} WHERE plan_id = %d", $plan_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $used > 0 ) {
			$this->repo->update( array( 'status' => 'archived' ), array( 'id' => $plan_id ) );
			return array( 'action' => 'archived', 'id' => $plan_id );
		}

		$deleted = $this->repo->delete_where( array( 'id' => $plan_id ) );
		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}
		return array( 'action' => 'deleted', 'id' => $plan_id );
	}

	/**
	 * Verify whether a plan grants eligibility for a target class or sport.
	 *
	 * @param array<string, mixed> $plan     Formatted plan array.
	 * @param int                  $class_id Optional class ID.
	 * @param int                  $sport_id Optional sport ID.
	 * @return bool
	 */
	public function is_plan_eligible_for_target( array $plan, $class_id = 0, $sport_id = 0 ) {
		$class_id = absint( $class_id );
		$sport_id = absint( $sport_id );

		$raw_classes = ! empty( $plan['eligible_classes'] )
			? (array) $plan['eligible_classes']
			: ( ! empty( $plan['target_ids'] ) ? (array) $plan['target_ids'] : array() );
		$eligible_classes = array_values( array_filter( array_map( 'absint', $raw_classes ) ) );

		$raw_sports      = ! empty( $plan['eligible_sports'] ) ? (array) $plan['eligible_sports'] : array();
		$eligible_sports = array_values( array_filter( array_map( 'absint', $raw_sports ) ) );

		$scope_sport_id = ! empty( $plan['sport_id'] )
			? absint( $plan['sport_id'] )
			: absint( $plan['scope_sport_id'] ?? 0 );

		if ( ! empty( $eligible_classes ) ) {
			if ( $class_id <= 0 || ! in_array( $class_id, $eligible_classes, true ) ) {
				return false;
			}
		}

		if ( ! empty( $eligible_sports ) ) {
			if ( $sport_id <= 0 || ! in_array( $sport_id, $eligible_sports, true ) ) {
				return false;
			}
		} elseif ( $scope_sport_id > 0 ) {
			if ( $sport_id > 0 && $scope_sport_id !== $sport_id ) {
				return false;
			}
			if ( empty( $eligible_classes ) && $sport_id <= 0 ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Validate plan payload fields strictly.
	 *
	 * @param array<string, mixed> $data       Input payload.
	 * @param bool                 $is_create  Require mandatory fields on creation.
	 * @return array{db: array<string, mixed>, meta: array<string, mixed>}|WP_Error
	 */
	private function validate_plan_payload( array $data, $is_create ) {
		$db   = array();
		$meta = array();

		if ( isset( $data['title'] ) ) {
			$title = InputValidator::sanitize_text( $data['title'], 190 );
			if ( '' === $title ) {
				return new WP_Error( 'empty_plan_title', __( 'عنوان پلن اشتراک الزامی است.', 'notan-academy' ) );
			}
			$db['title'] = $title;
		} elseif ( $is_create ) {
			return new WP_Error( 'empty_plan_title', __( 'عنوان پلن اشتراک الزامی است.', 'notan-academy' ) );
		}

		if ( isset( $data['slug'] ) || $is_create ) {
			$db['slug'] = isset( $data['slug'] ) ? sanitize_title( (string) $data['slug'] ) : '';
		}
		if ( isset( $data['sport_id'] ) ) {
			$db['sport_id'] = absint( $data['sport_id'] );
		}
		if ( isset( $data['duration_days'] ) ) {
			$days = InputValidator::validate_int_range( $data['duration_days'], 0, 3650 );
			if ( is_wp_error( $days ) ) {
				return $days;
			}
			$db['duration_days'] = $days;
		} elseif ( $is_create ) {
			$db['duration_days'] = 30;
		}

		if ( isset( $data['price_toman'] ) ) {
			$price = InputValidator::validate_int_range( $data['price_toman'], 0, 2000000000 );
			if ( is_wp_error( $price ) ) {
				return $price;
			}
			$db['price_toman'] = $price;
		} elseif ( $is_create ) {
			$db['price_toman'] = 0;
		}

		if ( isset( $data['wc_product_id'] ) ) {
			$db['wc_product_id'] = absint( $data['wc_product_id'] );
		}
		if ( isset( $data['includes_online_plans'] ) ) {
			$db['includes_online_plans'] = ! empty( $data['includes_online_plans'] ) ? 1 : 0;
		} elseif ( $is_create ) {
			$db['includes_online_plans'] = 1;
		}
		if ( isset( $data['includes_inperson_classes'] ) ) {
			$db['includes_inperson_classes'] = ! empty( $data['includes_inperson_classes'] ) ? 1 : 0;
		}
		if ( isset( $data['description'] ) ) {
			$db['description'] = InputValidator::sanitize_textarea( $data['description'], 2000 );
		}

		if ( isset( $data['plan_type'] ) || $is_create ) {
			$ptype = InputValidator::validate_enum( isset( $data['plan_type'] ) ? $data['plan_type'] : 'monthly', self::ALLOWED_TYPES );
			if ( is_wp_error( $ptype ) ) {
				return $ptype;
			}
			$db['plan_type']   = $ptype;
			$meta['plan_type'] = $ptype;
		}

		if ( isset( $data['sessions_count'] ) ) {
			$sess = InputValidator::validate_int_range( $data['sessions_count'], 0, 1000 );
			if ( is_wp_error( $sess ) ) {
				return $sess;
			}
			$db['sessions_count']   = $sess;
			$meta['sessions_count'] = $sess;
		} elseif ( $is_create ) {
			$db['sessions_count']   = 0;
			$meta['sessions_count'] = 0;
		}

		if ( isset( $data['grace_period_days'] ) ) {
			$grace = InputValidator::validate_int_range( $data['grace_period_days'], 0, 90 );
			if ( is_wp_error( $grace ) ) {
				return $grace;
			}
			$db['grace_period_days']   = $grace;
			$meta['grace_period_days'] = $grace;
		} elseif ( $is_create ) {
			$db['grace_period_days']   = 0;
			$meta['grace_period_days'] = 0;
		}

		if ( isset( $data['visibility'] ) || $is_create ) {
			$vis = InputValidator::validate_enum( isset( $data['visibility'] ) ? $data['visibility'] : 'public', self::ALLOWED_VISIBILITIES );
			if ( is_wp_error( $vis ) ) {
				return $vis;
			}
			$db['visibility']   = $vis;
			$meta['visibility'] = $vis;
		}

		if ( isset( $data['is_promotional'] ) ) {
			$db['is_promotional']   = ! empty( $data['is_promotional'] ) ? 1 : 0;
			$meta['is_promotional'] = $db['is_promotional'];
		}

		if ( isset( $data['eligible_classes'] ) ) {
			$cls_ids                   = array_values( array_unique( array_filter( array_map( 'absint', (array) $data['eligible_classes'] ) ) ) );
			$db['eligible_classes_json'] = (string) wp_json_encode( $cls_ids );
			$meta['eligible_classes']    = $cls_ids;
		}
		if ( isset( $data['eligible_sports'] ) ) {
			$sp_ids                    = array_values( array_unique( array_filter( array_map( 'absint', (array) $data['eligible_sports'] ) ) ) );
			$db['eligible_sports_json']  = (string) wp_json_encode( $sp_ids );
			$meta['eligible_sports']     = $sp_ids;
		}
		if ( isset( $data['renewal_settings'] ) && is_array( $data['renewal_settings'] ) ) {
			$db['renewal_settings_json'] = (string) wp_json_encode( $data['renewal_settings'], JSON_UNESCAPED_UNICODE );
			$meta['renewal_settings']    = $data['renewal_settings'];
		}

		if ( isset( $data['status'] ) || $is_create ) {
			$st = InputValidator::validate_enum( isset( $data['status'] ) ? $data['status'] : 'active', self::ALLOWED_STATUSES );
			if ( is_wp_error( $st ) ) {
				return $st;
			}
			$db['status'] = $st;
		}

		return array( 'db' => $db, 'meta' => $meta );
	}

	/**
	 * Format plan row with option meta fallback + WooCommerce checkout link.
	 *
	 * @param object $row Database row.
	 * @return array<string, mixed>
	 */
	public function format_plan( $row ) {
		$all_meta = get_option( self::OPTION_META_FALLBACK, array() );
		$fmeta    = ( is_array( $all_meta ) && isset( $all_meta[ (int) $row->id ] ) && is_array( $all_meta[ (int) $row->id ] ) )
			? $all_meta[ (int) $row->id ]
			: array();

		$eligible_classes = ! empty( $row->eligible_classes_json )
			? json_decode( (string) $row->eligible_classes_json, true )
			: ( isset( $fmeta['eligible_classes'] ) ? (array) $fmeta['eligible_classes'] : array() );
		$eligible_sports  = ! empty( $row->eligible_sports_json )
			? json_decode( (string) $row->eligible_sports_json, true )
			: ( isset( $fmeta['eligible_sports'] ) ? (array) $fmeta['eligible_sports'] : array() );
		$renewal_settings = ! empty( $row->renewal_settings_json )
			? json_decode( (string) $row->renewal_settings_json, true )
			: ( isset( $fmeta['renewal_settings'] ) ? (array) $fmeta['renewal_settings'] : array() );

		$wc_pid       = (int) ( $row->wc_product_id ?? 0 );
		$checkout_url = '';
		if ( $wc_pid > 0 && function_exists( 'wc_get_checkout_url' ) ) {
			$checkout_url = add_query_arg( 'add-to-cart', $wc_pid, wc_get_checkout_url() );
		}

		return array(
			'id'                        => (int) $row->id,
			'title'                     => (string) ( $row->title ?? '' ),
			'slug'                      => (string) ( $row->slug ?? '' ),
			'sport_id'                  => (int) ( $row->sport_id ?? 0 ),
			'sport_name'                => (string) ( $row->sport_name ?? '' ),
			'plan_type'                 => (string) ( $row->plan_type ?? ( $fmeta['plan_type'] ?? 'monthly' ) ),
			'duration_days'             => (int) ( $row->duration_days ?? 30 ),
			'sessions_count'            => (int) ( $row->sessions_count ?? ( $fmeta['sessions_count'] ?? 0 ) ),
			'grace_period_days'         => (int) ( $row->grace_period_days ?? ( $fmeta['grace_period_days'] ?? 0 ) ),
			'price_toman'               => (int) ( $row->price_toman ?? 0 ),
			'wc_product_id'             => $wc_pid,
			'checkout_url'              => $checkout_url,
			'includes_online_plans'     => ! empty( $row->includes_online_plans ),
			'includes_inperson_classes' => ! empty( $row->includes_inperson_classes ),
			'eligible_classes'          => is_array( $eligible_classes ) ? $eligible_classes : array(),
			'eligible_sports'           => is_array( $eligible_sports ) ? $eligible_sports : array(),
			'renewal_settings'          => is_array( $renewal_settings ) ? $renewal_settings : array(),
			'visibility'                => (string) ( $row->visibility ?? ( $fmeta['visibility'] ?? 'public' ) ),
			'is_promotional'            => ! empty( $row->is_promotional ?? ( $fmeta['is_promotional'] ?? false ) ),
			'description'               => (string) ( $row->description ?? '' ),
			'status'                    => (string) ( $row->status ?? 'active' ),
			'created_at'                => (string) ( $row->created_at ?? '' ),
		);
	}

	private function save_fallback_meta( $plan_id, array $meta ) {
		$all_meta = get_option( self::OPTION_META_FALLBACK, array() );
		if ( ! is_array( $all_meta ) ) {
			$all_meta = array();
		}
		$existing             = isset( $all_meta[ $plan_id ] ) && is_array( $all_meta[ $plan_id ] ) ? $all_meta[ $plan_id ] : array();
		$all_meta[ $plan_id ] = array_merge( $existing, $meta );
		update_option( self::OPTION_META_FALLBACK, $all_meta, false );
	}
}
