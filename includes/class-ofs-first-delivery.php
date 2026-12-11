<?php
/**
 * The customer's choice of first delivery for a new filter subscription:
 *
 * - "now" (default): the first filter is paid and shipped with the order, as
 *   usual. The first renewal is the next fixed dispatch date that is at least
 *   the minimum gap away.
 * - "wait": nothing is shipped or charged now. The order only saves the
 *   Kustom token, and the first delivery is the next fixed dispatch date.
 *
 * "Wait" works like a free trial in WooCommerce Subscriptions: the item costs
 * 0 in the initial order and is left out of its shipping packages, while the
 * recurring total stays at the full subscription price.
 *
 * @package Ostberg_Filter_Subscriptions
 */

defined( 'ABSPATH' ) || exit;

class OFS_First_Delivery {

	const FIELD     = 'ofs_first_delivery'; // Posted field and cart item key.
	const NOW       = 'yes';
	const WAIT      = 'no';
	const ITEM_META = '_ofs_first_delivery'; // On order line items.

	/** @var WeakMap<WC_Product, true> Cart products that wait for the next dispatch. */
	protected static $waiting;

	public static function init() {
		self::$waiting = new WeakMap();

		// After the subscription options of WooCommerce Subscriptions (priority 100).
		add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'render_field' ), 110 );
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'add_cart_item_data' ), 20, 3 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'show_in_cart' ), 20, 2 );

		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'flag_waiting_products' ), 5 );
		add_filter( 'woocommerce_subscriptions_cart_get_price', array( __CLASS__, 'initial_price' ), 20, 2 );
		add_filter( 'woocommerce_cart_shipping_packages', array( __CLASS__, 'initial_packages' ), 0 );

		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'detach_waiting_lines' ), 150 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'detach_waiting_lines' ), 150 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'stamp_line_item' ), 20, 4 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'stamp_order' ), 20 );
	}

	/**
	 * Decide the stored choice from the posted value. Only a subscription can
	 * wait; a one-time purchase always ships now.
	 */
	public static function choice( bool $subscribed, $posted ) : string {
		return ( $subscribed && self::WAIT === $posted ) ? self::WAIT : self::NOW;
	}

	/**
	 * True if the cart or order has a waiting subscription together with
	 * anything else that ships now. Genio M3 Order Sync sends every line of
	 * an order, so the waiting lines are then taken out of the order.
	 *
	 * @param array<int, array{wait: bool, ships: bool}> $items
	 */
	public static function has_conflict( array $items ) : bool {
		$wait = false;
		$ship = false;
		foreach ( $items as $item ) {
			if ( $item['wait'] ) {
				$wait = true;
			} elseif ( $item['ships'] ) {
				$ship = true;
			}
		}
		return $wait && $ship;
	}

	/* ------------------------------------------------------------------ */
	/* Product page                                                        */
	/* ------------------------------------------------------------------ */

	public static function render_field() {
		global $product;
		if ( ! $product instanceof WC_Product || ! OFS_Settings::product_in_category( $product->get_id() ) ) {
			return;
		}

		$now       = self::now();
		$schedule  = OFS_Settings::schedule();
		$next_wait = $schedule->next_dispatch( $now );
		$after_now = $schedule->next_dispatch( $now, true );
		$dates     = OFS_Settings::dispatch_month_days();
		$selected  = isset( $_POST[ self::FIELD ] ) ? sanitize_key( wp_unslash( $_POST[ self::FIELD ] ) ) : self::NOW; // phpcs:ignore WordPress.Security.NonceVerification
		$id        = absint( $product->get_id() );
		?>
		<style>
			/* Hidden while "One-time purchase" is chosen. Pure CSS, so it also works when themes or optimisation plugins delay scripts. */
			form:has(input[name^="convert_to_sub_"][value="0"]:checked) .ofs-first-delivery { display: none; }
			.ofs-first-delivery { border: 0; padding: 0; margin: 0 0 1em; }
			.ofs-first-delivery legend { font-weight: 600; margin-bottom: .25em; }
			.ofs-first-delivery label { display: block; margin: .25em 0; }
			.ofs-first-delivery .ofs-how { margin: .75em 0 0; padding: .75em 1em; background: rgba(0,0,0,.04); border-radius: 4px; font-size: .95em; }
		</style>
		<fieldset class="ofs-first-delivery" data-product-id="<?php echo esc_attr( $id ); ?>">
			<legend><?php esc_html_e( 'First delivery', 'ostberg-filter-subscriptions' ); ?></legend>
			<label>
				<input type="radio" name="<?php echo esc_attr( self::FIELD ); ?>" value="<?php echo esc_attr( self::NOW ); ?>" <?php checked( self::WAIT !== $selected ); ?> />
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: date of the next charge, 2: date of the next delivery */
						__( 'Send the first filter now. You pay for it today. Next charge %1$s, for the delivery on %2$s.', 'ostberg-filter-subscriptions' ),
						self::format_date( $schedule->order_date_for( $after_now ) ),
						self::format_date( $after_now )
					)
				);
				?>
			</label>
			<label>
				<input type="radio" name="<?php echo esc_attr( self::FIELD ); ?>" value="<?php echo esc_attr( self::WAIT ); ?>" <?php checked( self::WAIT, $selected ); ?> />
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: date of the first delivery, 2: date of the first charge */
						__( 'Wait for the dispatch on %1$s. Nothing is charged today; the first charge is on %2$s.', 'ostberg-filter-subscriptions' ),
						self::format_date( $next_wait ),
						self::format_date( $schedule->order_date_for( $next_wait ) )
					)
				);
				?>
			</label>
			<p class="ofs-how">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: the fixed dispatch days, e.g. "15 March and 15 September" */
						__( 'How the subscription works: you get new filters twice a year, on %s. The subscription price is charged automatically to your card a few days before each dispatch, never before. You can skip a delivery under My account.', 'ostberg-filter-subscriptions' ),
						$dates
					)
				);
				?>
			</p>
		</fieldset>
		<?php
	}

	/**
	 * Runs after WooCommerce Subscriptions has stored the chosen plan
	 * (priority 10), so a one-time purchase can be told apart.
	 */
	public static function add_cart_item_data( $cart_item, $product_id, $variation_id ) {
		if ( ! is_array( $cart_item ) || ! OFS_Settings::product_in_category( (int) $product_id ) ) {
			return $cart_item;
		}
		$subscribed = ! empty( $cart_item['wcsatt_data']['active_subscription_scheme'] );
		$posted     = isset( $_POST[ self::FIELD ] ) ? sanitize_key( wp_unslash( $_POST[ self::FIELD ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( self::WAIT === self::choice( $subscribed, $posted ) ) {
			$cart_item[ self::FIELD ] = self::WAIT;
		}
		return $cart_item;
	}

	public static function show_in_cart( $data, $cart_item ) {
		if ( self::item_waits( $cart_item ) ) {
			$data[] = array(
				'key'   => __( 'First delivery', 'ostberg-filter-subscriptions' ),
				'value' => sprintf(
					/* translators: %s: date of the first delivery */
					__( '%s, charged then', 'ostberg-filter-subscriptions' ),
					self::format_date( OFS_Settings::schedule()->next_dispatch( self::now() ) )
				),
			);
		}
		return $data;
	}

	/* ------------------------------------------------------------------ */
	/* Totals and shipping of the initial order                            */
	/* ------------------------------------------------------------------ */

	/**
	 * A waiting item must still be a subscription: the customer can switch
	 * it to a one-time purchase in the cart.
	 */
	public static function item_waits( $cart_item ) : bool {
		return isset( $cart_item[ self::FIELD ] ) && self::WAIT === $cart_item[ self::FIELD ]
			&& ! empty( $cart_item['wcsatt_data']['active_subscription_scheme'] );
	}

	public static function flag_waiting_products( $cart ) {
		self::$waiting = new WeakMap();
		foreach ( $cart->get_cart() as $cart_item ) {
			if ( self::item_waits( $cart_item ) && $cart_item['data'] instanceof WC_Product ) {
				self::$waiting[ $cart_item['data'] ] = true;
			}
		}
	}

	protected static function is_initial_calculation() : bool {
		return class_exists( 'WC_Subscriptions_Cart' ) && 'none' === WC_Subscriptions_Cart::get_calculation_type();
	}

	/**
	 * Price of a subscription in the initial order. The recurring
	 * calculation keeps the full price.
	 */
	public static function initial_price( $price, $product ) {
		if ( $product instanceof WC_Product && isset( self::$waiting[ $product ] ) && self::is_initial_calculation() ) {
			return 0;
		}
		return $price;
	}

	/**
	 * Leave waiting items out of the initial order's shipping, as WooCommerce
	 * Subscriptions does for free trials. Recurring shipping is unchanged.
	 */
	public static function initial_packages( $packages ) {
		if ( ! self::is_initial_calculation() ) {
			return $packages;
		}
		foreach ( $packages as $index => $package ) {
			if ( empty( $package['contents'] ) ) {
				continue;
			}
			foreach ( $package['contents'] as $key => $cart_item ) {
				if ( self::item_waits( $cart_item ) ) {
					unset( $packages[ $index ]['contents'][ $key ] );
				}
			}
			if ( empty( $packages[ $index ]['contents'] ) ) {
				unset( $packages[ $index ] );
			}
		}
		return $packages;
	}

	/* ------------------------------------------------------------------ */
	/* Checkout                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * A subscription that waits can be bought together with products sent
	 * now. Its line stays in the cart (and in Kustom) at 0 so the
	 * subscription is created and the card saved, but it is taken out of
	 * the order before the order goes to M3, so only the products sent now
	 * are shipped. Runs after WooCommerce Subscriptions created the
	 * subscriptions from the cart (priority 100).
	 *
	 * @param int|WC_Order $order_id Order id or order.
	 */
	public static function detach_waiting_lines( $order_id ) {
		$order = $order_id instanceof WC_Order ? $order_id : wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$items = array();
		foreach ( $order->get_items() as $item_id => $item ) {
			$product           = $item->get_product();
			$items[ $item_id ] = array(
				'wait'  => self::WAIT === $item->get_meta( self::ITEM_META ),
				'ships' => $product && $product->needs_shipping(),
				'name'  => $item->get_name(),
			);
		}
		if ( ! self::has_conflict( $items ) ) {
			return; // Only waiting items (a 0-order) or none: nothing to take out.
		}
		$names = array();
		foreach ( $items as $item_id => $item ) {
			if ( $item['wait'] ) {
				$order->remove_item( $item_id );
				$names[] = $item['name'];
			}
		}
		$order->add_order_note(
			sprintf(
				/* translators: %s: product names */
				__( 'Filter subscription: %s waits for the next dispatch and was taken out of this order. It is shipped and charged with the renewal order.', 'ostberg-filter-subscriptions' ),
				implode( ', ', $names )
			)
		);
		$order->save();
	}

	public static function stamp_line_item( $item, $cart_item_key, $values, $order ) {
		if ( self::item_waits( $values ) ) {
			$item->add_meta_data( self::ITEM_META, self::WAIT, true );
		}
	}

	/**
	 * Tell OFS_Subscription_Dates and OFS_M3_Bridge what the customer chose.
	 */
	public static function stamp_order( $order ) {
		if ( ! WC()->cart ) {
			return;
		}
		$has_subscription = false;
		$wait             = false;
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			if ( empty( $cart_item['wcsatt_data']['active_subscription_scheme'] ) || ! OFS_Settings::product_in_category( (int) $cart_item['product_id'] ) ) {
				continue;
			}
			$has_subscription = true;
			$wait             = $wait || self::item_waits( $cart_item );
		}
		if ( $has_subscription ) {
			$order->update_meta_data( OFS_Subscription_Dates::META_FIRST_DELIVERY, $wait ? self::WAIT : self::NOW );
		}
	}

	/* ------------------------------------------------------------------ */

	protected static function format_date( DateTimeImmutable $date ) : string {
		return wc_format_datetime( wc_string_to_datetime( $date->format( 'Y-m-d' ) ) );
	}

	protected static function now() : DateTimeImmutable {
		return new DateTimeImmutable( 'now', wp_timezone() );
	}
}
