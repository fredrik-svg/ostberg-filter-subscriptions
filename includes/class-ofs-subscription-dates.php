<?php
/**
 * Keeps WooCommerce Subscriptions' next payment date on the fixed dispatch
 * schedule. WooCommerce Subscriptions can only align renewals per week,
 * month or year, so the dates are set here instead.
 *
 * Next payment = the order date (dispatch date minus the lead time) of the
 * next reachable dispatch date. WooCommerce Subscriptions then creates the
 * renewal order on that day and Kustom charges the saved token.
 *
 * @package Ostberg_Filter_Subscriptions
 */

defined( 'ABSPATH' ) || exit;

class OFS_Subscription_Dates {

	const META_NEXT_DISPATCH  = '_ofs_next_dispatch';  // On the subscription, Y-m-d.
	const META_DISPATCH_DATE  = '_ofs_dispatch_date';  // On a renewal order, Y-m-d.
	const META_SUBSCRIPTION   = '_ofs_subscription_id'; // On a renewal order.
	const META_FIRST_DELIVERY = '_ofs_first_delivery'; // On the parent order: 'yes' | 'no'.

	/** Hour of the day (shop time) when renewals run on the order date. */
	const ORDER_HOUR = 6;

	public static function init() {
		add_action( 'woocommerce_checkout_subscription_created', array( __CLASS__, 'on_subscription_created' ), 20, 2 );
		add_filter( 'woocommerce_subscription_calculated_next_payment_date', array( __CLASS__, 'filter_next_payment' ), 20, 2 );
		add_filter( 'wcs_recurring_cart_next_payment_date', array( __CLASS__, 'filter_cart_first_renewal' ), 20, 3 );
		add_filter( 'wcs_renewal_order_created', array( __CLASS__, 'stamp_renewal_order' ), 20, 2 );
		add_action( 'woocommerce_subscription_renewal_payment_complete', array( __CLASS__, 'on_renewal_paid' ), 20, 2 );
	}

	/**
	 * True if the subscription holds at least one product from the
	 * subscription category.
	 */
	public static function is_filter_subscription( $subscription ) : bool {
		if ( ! OFS_Settings::category_id() || ! $subscription ) {
			return false;
		}
		foreach ( $subscription->get_items() as $item ) {
			$product_id = $item->get_product_id(); // Parent id for variations.
			if ( $product_id && OFS_Settings::product_in_category( $product_id ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * New subscription from checkout: move the first renewal to the next
	 * fixed dispatch date.
	 */
	public static function on_subscription_created( $subscription, $order ) {
		if ( ! self::is_filter_subscription( $subscription ) ) {
			return;
		}

		$first_delivery_now = 'no' !== $order->get_meta( self::META_FIRST_DELIVERY );
		$schedule           = OFS_Settings::schedule();
		$dispatch           = $schedule->next_dispatch( self::now(), $first_delivery_now );

		self::apply_dispatch( $subscription, $dispatch, $schedule );
		$subscription->add_order_note(
			sprintf(
				/* translators: %s: dispatch date */
				__( 'Filter subscription: next dispatch set to %s.', 'ostberg-filter-subscriptions' ),
				wc_format_datetime( wc_string_to_datetime( $dispatch->format( 'Y-m-d' ) ) )
			)
		);
	}

	/**
	 * Whenever WooCommerce Subscriptions recalculates the next payment
	 * (for example after a renewal), return the next fixed order date instead
	 * of "+6 months", so the dates never drift.
	 *
	 * @param int|string      $next_payment Timestamp (0 if none).
	 * @param WC_Subscription $subscription Subscription.
	 * @return int|string
	 */
	public static function filter_next_payment( $next_payment, $subscription ) {
		if ( ! $next_payment || ! self::is_filter_subscription( $subscription ) ) {
			return $next_payment;
		}
		$schedule = OFS_Settings::schedule();
		// Keeps a later stored date, for example after the customer skipped a delivery.
		$dispatch = OFS_My_Account::next_dispatch( $subscription, $schedule, self::now() );
		return self::order_timestamp( $schedule, $dispatch );
	}

	/**
	 * Show the right "First renewal" date in the cart and checkout. It is
	 * also the date WooCommerce Subscriptions gives the new subscription.
	 *
	 * @param string     $date           GMT 'Y-m-d H:i:s' (or 0).
	 * @param WC_Cart    $recurring_cart Recurring cart.
	 * @param WC_Product $product        First product in the cart.
	 * @return string
	 */
	public static function filter_cart_first_renewal( $date, $recurring_cart = null, $product = null ) {
		if ( ! $date || ! $recurring_cart ) {
			return $date;
		}
		$dispatch = self::cart_first_dispatch( $recurring_cart );
		if ( ! $dispatch ) {
			return $date;
		}
		return gmdate( 'Y-m-d H:i:s', self::order_timestamp( OFS_Settings::schedule(), $dispatch ) );
	}

	/**
	 * First fixed dispatch a (recurring) cart with filter subscriptions will
	 * be charged for, or null if the cart has none. Honours the
	 * first-delivery choice.
	 *
	 * @param WC_Cart $cart Cart or recurring cart.
	 */
	public static function cart_first_dispatch( $cart ) : ?DateTimeImmutable {
		if ( ! OFS_Settings::category_id() || ! $cart ) {
			return null;
		}
		$ours = false;
		$wait = false;
		foreach ( $cart->get_cart() as $cart_item ) {
			if ( ! empty( $cart_item['product_id'] ) && OFS_Settings::product_in_category( (int) $cart_item['product_id'] ) ) {
				$ours = true;
				$wait = $wait || OFS_First_Delivery::item_waits( $cart_item );
			}
		}
		return $ours ? OFS_Settings::schedule()->next_dispatch( self::now(), ! $wait ) : null;
	}

	/** Order (charge) date of a dispatch, as shop-time midnight. */
	public static function charge_date( DateTimeImmutable $dispatch ) : DateTimeImmutable {
		return OFS_Settings::schedule()->order_date_for( $dispatch );
	}

	/**
	 * Mark a renewal order with its dispatch date and subscription, so the
	 * panel and M3 can see that it is a subscription delivery.
	 *
	 * @param WC_Order        $renewal_order Renewal order.
	 * @param WC_Subscription $subscription  Subscription.
	 * @return WC_Order
	 */
	public static function stamp_renewal_order( $renewal_order, $subscription ) {
		if ( $renewal_order instanceof WC_Order && self::is_filter_subscription( $subscription ) ) {
			$renewal_order->update_meta_data( self::META_SUBSCRIPTION, $subscription->get_id() );
			$dispatch = (string) $subscription->get_meta( self::META_NEXT_DISPATCH );
			if ( $dispatch ) {
				$renewal_order->update_meta_data( self::META_DISPATCH_DATE, $dispatch );
			}
			$renewal_order->save();
		}
		return $renewal_order;
	}

	/**
	 * After a paid renewal, point the subscription at the following
	 * dispatch date.
	 */
	public static function on_renewal_paid( $subscription, $renewal_order ) {
		if ( ! self::is_filter_subscription( $subscription ) ) {
			return;
		}
		$schedule = OFS_Settings::schedule();
		self::apply_dispatch( $subscription, $schedule->next_dispatch( self::now() ), $schedule );
	}

	public static function apply_dispatch( $subscription, DateTimeImmutable $dispatch, OFS_Schedule $schedule ) {
		$subscription->update_meta_data( self::META_NEXT_DISPATCH, $dispatch->format( 'Y-m-d' ) );
		$subscription->update_dates(
			array( 'next_payment' => gmdate( 'Y-m-d H:i:s', self::order_timestamp( $schedule, $dispatch ) ) )
		);
		$subscription->save();
	}

	protected static function order_timestamp( OFS_Schedule $schedule, DateTimeImmutable $dispatch ) : int {
		return $schedule->order_date_for( $dispatch )->setTime( self::ORDER_HOUR, 0 )->getTimestamp();
	}

	protected static function now() : DateTimeImmutable {
		return new DateTimeImmutable( 'now', wp_timezone() );
	}
}
