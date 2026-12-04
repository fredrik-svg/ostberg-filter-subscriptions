<?php
/**
 * Turns "one-time purchase or subscribe" on and off by category.
 *
 * WooCommerce Subscriptions 9.0+ can sell any product on a subscription.
 * Each product has a purchase option (sell one-time only, storewide plans,
 * or custom plans), stored in `_wcsatt_schemes_status`. Instead of writing
 * that meta on every product, this class answers WooCommerce Subscriptions'
 * filter `woocommerce_subscriptions_pre_product_subscription_scheme_mode`
 * (added in 9.0.1) at runtime:
 *
 *  - product in the subscription category  -> "inherit" (storewide plans)
 *  - product outside the category           -> "disable" (one-time only),
 *    when "Only the subscription category" is on
 *
 * Nothing is stored per product, so moving a product into or out of the
 * category, or choosing another category, takes effect immediately.
 *
 * @package Ostberg_Filter_Subscriptions
 */

defined( 'ABSPATH' ) || exit;

class OFS_Purchase_Options {

	const MIN_WCS_VERSION = '9.0.1';

	const MODE_INHERIT = 'inherit';
	const MODE_DISABLE = 'disable';

	/** @var array<int,bool> Per-request cache: product id => in category. */
	protected static array $cache = array();

	public static function init() {
		if ( ! self::wcs_supported() ) {
			add_action( 'admin_notices', array( __CLASS__, 'version_notice' ) );
			return;
		}
		add_filter( 'woocommerce_subscriptions_pre_product_subscription_scheme_mode', array( __CLASS__, 'filter_mode' ), 20, 2 );

		// Category membership can change during a request (admin save).
		add_action( 'set_object_terms', array( __CLASS__, 'flush_cache' ) );
	}

	public static function wcs_supported() : bool {
		$version = class_exists( 'WC_Subscriptions' ) && isset( WC_Subscriptions::$version ) ? (string) WC_Subscriptions::$version : '';
		return '' !== $version && version_compare( $version, self::MIN_WCS_VERSION, '>=' );
	}

	public static function version_notice() {
		echo '<div class="notice notice-warning"><p>' . esc_html(
			sprintf(
				/* translators: %s: minimum version */
				__( 'Östberg Filter Subscriptions needs WooCommerce Subscriptions %s or later to offer subscriptions on products in the subscription category. Please update WooCommerce Subscriptions.', 'ostberg-filter-subscriptions' ),
				self::MIN_WCS_VERSION
			)
		) . '</p></div>';
	}

	/**
	 * @param string|null $mode    Mode forced by an earlier filter, or null.
	 * @param WC_Product  $product Product being resolved (may be a variation).
	 * @return string|null
	 */
	public static function filter_mode( $mode, $product ) {
		if ( ! OFS_Settings::category_id() || ! $product instanceof WC_Product ) {
			return $mode;
		}

		$decision = self::decide( self::in_category( $product ), OFS_Settings::restrict_to_category() );
		return null === $decision ? $mode : $decision;
	}

	/**
	 * Pure decision, kept separate so it can be unit tested.
	 *
	 * @return string|null Mode to force, or null to leave the product's own setting.
	 */
	public static function decide( bool $in_category, bool $restrict_to_category ) : ?string {
		if ( $in_category ) {
			return self::MODE_INHERIT;
		}
		return $restrict_to_category ? self::MODE_DISABLE : null;
	}

	public static function in_category( WC_Product $product ) : bool {
		$product_id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
		if ( ! $product_id ) {
			return false;
		}
		if ( ! isset( self::$cache[ $product_id ] ) ) {
			self::$cache[ $product_id ] = OFS_Settings::product_in_category( $product_id );
		}
		return self::$cache[ $product_id ];
	}

	public static function flush_cache() {
		self::$cache = array();
	}
}
