<?php
/**
 * REST API for Östberg's panel (Lovable "Bridge Builder Suite").
 *
 * Namespace ostberg-subs/v1. Server-to-server only (the panel calls it from
 * a Supabase edge function), so no CORS. Authentication is a shared key in
 * a header, the same model as Genio M3 Order Sync:
 *
 * - X-OFS-Panel-Key with this plugin's key (WooCommerce > Settings >
 *   Filter subscriptions > Panel API), or
 * - X-M3OS-Panel-Key with Genio M3 Order Sync's panel key, so the panel can
 *   reuse the key it already has.
 *
 * Routes:
 *   GET  /subscriptions                  List (status, dispatch, page, per_page)
 *   GET  /subscriptions/{id}             One subscription with its orders
 *   POST /subscriptions/{id}/skip        Skip the next delivery
 *   POST /subscriptions/{id}/undo-skip   Undo a skip
 *   GET  /dispatches                     Coming dispatch dates with counts
 *   GET  /settings                       Category and schedule settings
 *
 * @package Ostberg_Filter_Subscriptions
 */

defined( 'ABSPATH' ) || exit;

class OFS_Rest_Api {

	const NAMESPACE_     = 'ostberg-subs/v1';
	const OPT_KEY        = 'ofs_panel_api_key';
	const HEADER         = 'X-OFS-Panel-Key';
	const M3OS_OPT_KEY   = 'genio_m3os_panel_api_key';
	const M3OS_HEADER    = 'X-M3OS-Panel-Key';
	const MAX_PER_PAGE   = 100;
	const DISPATCH_LIMIT = 4;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'admin_init', array( __CLASS__, 'ensure_key' ) );
	}

	/** Create the panel key the first time an admin page loads. */
	public static function ensure_key() {
		if ( ! get_option( self::OPT_KEY ) ) {
			update_option( self::OPT_KEY, wp_generate_password( 40, false, false ), false );
		}
	}

	public static function register_routes() {
		$auth = array( __CLASS__, 'authenticate' );
		$id   = array(
			'id' => array(
				'type'     => 'integer',
				'required' => true,
			),
		);

		register_rest_route(
			self::NAMESPACE_,
			'/subscriptions',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'list_subscriptions' ),
				'permission_callback' => $auth,
				'args'                => array(
					'status'   => array(
						'type'    => 'string',
						'default' => 'any',
						'enum'    => array( 'any', 'active', 'on-hold', 'pending-cancel', 'cancelled', 'expired', 'pending' ),
					),
					'dispatch' => array(
						'type'    => 'string',
						'pattern' => '^\d{4}-\d{2}-\d{2}$',
					),
					'page'     => array(
						'type'    => 'integer',
						'default' => 1,
						'minimum' => 1,
					),
					'per_page' => array(
						'type'    => 'integer',
						'default' => 25,
						'minimum' => 1,
						'maximum' => self::MAX_PER_PAGE,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE_,
			'/subscriptions/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_subscription' ),
				'permission_callback' => $auth,
				'args'                => $id,
			)
		);
		register_rest_route(
			self::NAMESPACE_,
			'/subscriptions/(?P<id>\d+)/skip',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'skip' ),
				'permission_callback' => $auth,
				'args'                => $id,
			)
		);
		register_rest_route(
			self::NAMESPACE_,
			'/subscriptions/(?P<id>\d+)/undo-skip',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'undo_skip' ),
				'permission_callback' => $auth,
				'args'                => $id,
			)
		);
		register_rest_route(
			self::NAMESPACE_,
			'/dispatches',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'list_dispatches' ),
				'permission_callback' => $auth,
			)
		);
		register_rest_route(
			self::NAMESPACE_,
			'/settings',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_settings' ),
				'permission_callback' => $auth,
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Authentication                                                      */
	/* ------------------------------------------------------------------ */

	public static function authenticate( WP_REST_Request $request ) {
		$own  = (string) get_option( self::OPT_KEY );
		$m3os = (string) get_option( self::M3OS_OPT_KEY );

		if ( ! self::key_matches( $own, $request->get_header( self::HEADER ) ) && ! self::key_matches( $m3os, $request->get_header( self::M3OS_HEADER ) ) ) {
			return new WP_Error( 'ofs_unauthorized', 'Invalid or missing key.', array( 'status' => 401 ) );
		}
		return true;
	}

	/** Constant-time compare; an empty expected key never matches. */
	public static function key_matches( string $expected, $provided ) : bool {
		return '' !== $expected && is_string( $provided ) && '' !== $provided && hash_equals( $expected, $provided );
	}

	/* ------------------------------------------------------------------ */
	/* Routes                                                              */
	/* ------------------------------------------------------------------ */

	public static function list_subscriptions( WP_REST_Request $request ) {
		$meta_query = array(
			array(
				'key'     => OFS_Subscription_Dates::META_NEXT_DISPATCH,
				'compare' => 'EXISTS',
			),
		);
		if ( $request['dispatch'] ) {
			$meta_query = array(
				array(
					'key'   => OFS_Subscription_Dates::META_NEXT_DISPATCH,
					'value' => $request['dispatch'],
				),
			);
		}

		$status = 'any' === $request['status'] ? array_keys( wcs_get_subscription_statuses() ) : array( 'wc-' . $request['status'] );
		$result = wc_get_orders(
			array(
				'type'       => 'shop_subscription',
				'status'     => $status,
				'limit'      => (int) $request['per_page'],
				'page'       => (int) $request['page'],
				'paginate'   => true,
				'orderby'    => 'date',
				'order'      => 'DESC',
				'meta_query' => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);

		$response = rest_ensure_response( array_map( array( __CLASS__, 'subscription_summary' ), $result->orders ) );
		$response->header( 'X-WP-Total', (string) $result->total );
		$response->header( 'X-WP-TotalPages', (string) $result->max_num_pages );
		return $response;
	}

	public static function get_subscription( WP_REST_Request $request ) {
		$subscription = self::find( (int) $request['id'] );
		if ( is_wp_error( $subscription ) ) {
			return $subscription;
		}

		$data           = self::subscription_summary( $subscription );
		$data['orders'] = array();
		foreach ( array( 'parent', 'renewal' ) as $type ) {
			foreach ( $subscription->get_related_orders( 'all', $type ) as $order ) {
				$data['orders'][] = self::order_summary( $order, $type );
			}
		}
		usort(
			$data['orders'],
			function ( $a, $b ) {
				return strcmp( (string) $b['created'], (string) $a['created'] );
			}
		);
		return rest_ensure_response( $data );
	}

	public static function skip( WP_REST_Request $request ) {
		return self::change_skip( (int) $request['id'], true );
	}

	public static function undo_skip( WP_REST_Request $request ) {
		return self::change_skip( (int) $request['id'], false );
	}

	/**
	 * The panel may change a delivery until its renewal order is created
	 * (the order date), a little later than customers (the cutoff).
	 */
	protected static function change_skip( int $id, bool $skip ) {
		$subscription = self::find( $id );
		if ( is_wp_error( $subscription ) ) {
			return $subscription;
		}
		if ( ! $subscription->has_status( 'active' ) ) {
			return new WP_Error( 'ofs_not_active', 'Only active subscriptions can be changed.', array( 'status' => 409 ) );
		}

		$schedule = OFS_Settings::schedule();
		$now      = self::now();
		$next     = OFS_My_Account::next_dispatch( $subscription, $schedule, $now );
		$skipped  = OFS_My_Account::skipped_dispatch( $subscription );

		if ( $skip ) {
			if ( $skipped ) {
				return new WP_Error( 'ofs_already_skipped', 'A delivery is already skipped.', array( 'status' => 409 ) );
			}
			if ( $now >= $schedule->order_date_for( $next ) ) {
				return new WP_Error( 'ofs_too_late', 'The renewal order for this dispatch has already been created.', array( 'status' => 409 ) );
			}
			$new = $schedule->following_dispatch( $next );
			$subscription->update_meta_data( OFS_My_Account::META_SKIPPED, $next->format( 'Y-m-d' ) );
			OFS_Subscription_Dates::apply_dispatch( $subscription, $new, $schedule );
			/* translators: 1: skipped date, 2: new date */
			$subscription->add_order_note( sprintf( __( 'Skipped the delivery on %1$s from the panel. Next dispatch %2$s.', 'ostberg-filter-subscriptions' ), $next->format( 'Y-m-d' ), $new->format( 'Y-m-d' ) ) );
		} else {
			if ( ! $skipped ) {
				return new WP_Error( 'ofs_not_skipped', 'No delivery is skipped.', array( 'status' => 409 ) );
			}
			if ( $now >= $schedule->order_date_for( $skipped ) ) {
				return new WP_Error( 'ofs_too_late', 'The skipped dispatch can no longer be restored.', array( 'status' => 409 ) );
			}
			$subscription->delete_meta_data( OFS_My_Account::META_SKIPPED );
			OFS_Subscription_Dates::apply_dispatch( $subscription, $skipped, $schedule );
			/* translators: %s: date */
			$subscription->add_order_note( sprintf( __( 'Undid the skip from the panel. Next dispatch %s.', 'ostberg-filter-subscriptions' ), $skipped->format( 'Y-m-d' ) ) );
		}

		return rest_ensure_response( self::subscription_summary( wcs_get_subscription( $id ) ) );
	}

	/**
	 * The next few dispatch dates, with how many active subscriptions are
	 * on each and what they add up to.
	 */
	public static function list_dispatches() {
		$schedule = OFS_Settings::schedule();
		$dispatch = $schedule->next_dispatch( self::now() );
		$dates    = array();
		for ( $i = 0; $i < self::DISPATCH_LIMIT; $i++ ) {
			$dates[ $dispatch->format( 'Y-m-d' ) ] = array(
				'dispatch'      => $dispatch->format( 'Y-m-d' ),
				'order_date'    => $schedule->order_date_for( $dispatch )->format( 'Y-m-d' ),
				'cutoff'        => $schedule->cutoff_for( $dispatch )->format( 'Y-m-d' ),
				'subscriptions' => 0,
				'items'         => 0,
				'total'         => 0.0,
				'skipped'       => 0,
			);
			$dispatch = $schedule->following_dispatch( $dispatch );
		}

		$page = 1;
		do {
			$result = wc_get_orders(
				array(
					'type'       => 'shop_subscription',
					'status'     => array( 'wc-active' ),
					'limit'      => 200,
					'page'       => $page,
					'paginate'   => true,
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'     => OFS_Subscription_Dates::META_NEXT_DISPATCH,
							'value'   => array_keys( $dates ),
							'compare' => 'IN',
						),
					),
				)
			);
			foreach ( $result->orders as $subscription ) {
				$key = (string) $subscription->get_meta( OFS_Subscription_Dates::META_NEXT_DISPATCH );
				if ( isset( $dates[ $key ] ) ) {
					++$dates[ $key ]['subscriptions'];
					$dates[ $key ]['items'] += (int) $subscription->get_item_count();
					$dates[ $key ]['total'] += (float) $subscription->get_total();
				}
				$skipped = (string) $subscription->get_meta( OFS_My_Account::META_SKIPPED );
				if ( isset( $dates[ $skipped ] ) ) {
					++$dates[ $skipped ]['skipped'];
				}
			}
			++$page;
		} while ( $page <= $result->max_num_pages );

		foreach ( $dates as &$row ) {
			$row['total'] = round( $row['total'], 2 );
		}
		return rest_ensure_response(
			array(
				'currency'   => get_woocommerce_currency(),
				'dispatches' => array_values( $dates ),
			)
		);
	}

	public static function get_settings() {
		$category = OFS_Settings::category_id();
		$term     = $category ? get_term( $category, 'product_cat' ) : null;
		return rest_ensure_response(
			array(
				'category'           => $term && ! is_wp_error( $term ) ? array(
					'id'   => $term->term_id,
					'name' => $term->name,
					'slug' => $term->slug,
				) : null,
				'dispatch_dates'     => array_values( array_filter( array( get_option( OFS_Settings::OPT_DATE_1 ), get_option( OFS_Settings::OPT_DATE_2 ) ) ) ),
				'order_lead_days'    => OFS_Settings::lead_days(),
				'change_cutoff_days' => OFS_Settings::cutoff_days(),
				'timezone'           => wp_timezone_string(),
				'plugin_version'     => OFS_VERSION,
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Shapes                                                              */
	/* ------------------------------------------------------------------ */

	public static function subscription_summary( $subscription ) : array {
		$items = array();
		foreach ( $subscription->get_items() as $item ) {
			$product = $item->get_product();
			$items[] = array(
				'product_id' => $item->get_product_id(),
				'sku'        => $product ? $product->get_sku() : '',
				'name'       => $item->get_name(),
				'quantity'   => $item->get_quantity(),
				'total'      => round( (float) $item->get_total() + (float) $item->get_total_tax(), 2 ),
			);
		}
		$parent = $subscription->get_parent();

		return array(
			'id'              => $subscription->get_id(),
			'status'          => $subscription->get_status(),
			'customer'        => array(
				'id'       => $subscription->get_customer_id(),
				'name'     => trim( $subscription->get_billing_first_name() . ' ' . $subscription->get_billing_last_name() ),
				'email'    => $subscription->get_billing_email(),
				'phone'    => $subscription->get_billing_phone(),
				'postcode' => $subscription->get_shipping_postcode() ?: $subscription->get_billing_postcode(),
				'city'     => $subscription->get_shipping_city() ?: $subscription->get_billing_city(),
			),
			'items'           => $items,
			'total'           => round( (float) $subscription->get_total(), 2 ),
			'currency'        => $subscription->get_currency(),
			'billing_period'  => $subscription->get_billing_interval() . ' ' . $subscription->get_billing_period(),
			'payment_method'  => $subscription->get_payment_method_title(),
			'next_dispatch'   => (string) $subscription->get_meta( OFS_Subscription_Dates::META_NEXT_DISPATCH ) ?: null,
			'skipped'         => (string) $subscription->get_meta( OFS_My_Account::META_SKIPPED ) ?: null,
			'next_payment'    => self::date_out( $subscription->get_date( 'next_payment', 'site' ) ),
			'first_delivery'  => $parent ? ( (string) $parent->get_meta( OFS_Subscription_Dates::META_FIRST_DELIVERY ) ?: null ) : null,
			'parent_order_id' => $subscription->get_parent_id() ?: null,
			'created'         => self::date_out( $subscription->get_date( 'start', 'site' ) ),
			'edit_url'        => admin_url( 'post.php?post=' . $subscription->get_id() . '&action=edit' ),
		);
	}

	protected static function order_summary( WC_Order $order, string $type ) : array {
		return array(
			'id'            => $order->get_id(),
			'type'          => $type,
			'status'        => $order->get_status(),
			'total'         => round( (float) $order->get_total(), 2 ),
			'dispatch_date' => (string) $order->get_meta( OFS_Subscription_Dates::META_DISPATCH_DATE ) ?: null,
			'kustom_id'     => (string) $order->get_meta( '_wc_klarna_order_id' ) ?: null,
			'created'       => $order->get_date_created() ? $order->get_date_created()->format( 'c' ) : null,
		);
	}

	/* ------------------------------------------------------------------ */

	protected static function find( int $id ) {
		$subscription = wcs_get_subscription( $id );
		if ( ! $subscription || ! $subscription->get_meta( OFS_Subscription_Dates::META_NEXT_DISPATCH ) ) {
			return new WP_Error( 'ofs_not_found', 'Filter subscription not found.', array( 'status' => 404 ) );
		}
		return $subscription;
	}

	/** WCS 'site' dates are 'Y-m-d H:i:s' in shop time; return ISO 8601. */
	protected static function date_out( $value ) : ?string {
		if ( ! $value ) {
			return null;
		}
		return ( new DateTimeImmutable( (string) $value, wp_timezone() ) )->format( 'c' );
	}

	protected static function now() : DateTimeImmutable {
		return new DateTimeImmutable( 'now', wp_timezone() );
	}
}
