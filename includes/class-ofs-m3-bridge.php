<?php
/**
 * Connection to Genio M3 Order Sync (genio-m3os).
 *
 * Genio M3 Order Sync sends every order to M3 when it reaches "processing",
 * so renewal orders are covered without changes. The only thing to stop is
 * a sign-up order without a first delivery: it has a physical product at
 * price 0, also becomes "processing", and must not create an M3 order.
 *
 * @package Ostberg_Filter_Subscriptions
 */

defined( 'ABSPATH' ) || exit;

class OFS_M3_Bridge {

	/** Set to 'yes' on orders that must never be sent to M3. */
	const META_NO_SHIPMENT = '_ofs_no_shipment';

	public static function init() {
		add_filter( 'genio_m3os_order_in_scope', array( __CLASS__, 'filter_in_scope' ), 10, 2 );
		add_filter( 'woocommerce_payment_complete_order_status', array( __CLASS__, 'complete_without_shipment' ), 20, 3 );
	}

	/**
	 * @param bool     $in_scope Current decision.
	 * @param WC_Order $order    Order about to be queued for M3.
	 * @return bool
	 */
	public static function filter_in_scope( $in_scope, $order ) {
		if ( ! $in_scope || ! $order instanceof WC_Order ) {
			return $in_scope;
		}
		if ( self::is_no_shipment_order( $order ) ) {
			$order->add_order_note( __( 'Filter subscription: sign-up without first delivery, not sent to M3.', 'ostberg-filter-subscriptions' ) );
			return false;
		}
		return $in_scope;
	}

	/**
	 * A sign-up without first delivery has nothing to ship, so it goes
	 * straight to "completed" instead of waiting in "processing".
	 *
	 * @param string   $status   Status after payment.
	 * @param int      $order_id Order id.
	 * @param WC_Order $order    Order.
	 * @return string
	 */
	public static function complete_without_shipment( $status, $order_id, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( 'processing' === $status && $order && self::is_no_shipment_order( $order ) ) {
			return 'completed';
		}
		return $status;
	}

	public static function is_no_shipment_order( WC_Order $order ) : bool {
		if ( 'yes' === $order->get_meta( self::META_NO_SHIPMENT ) ) {
			return true;
		}
		// Sign-up order where the customer chose no first delivery.
		return 'no' === $order->get_meta( OFS_Subscription_Dates::META_FIRST_DELIVERY )
			&& 0.0 === (float) $order->get_total()
			&& function_exists( 'wcs_order_contains_subscription' )
			&& wcs_order_contains_subscription( $order, 'parent' );
	}
}
