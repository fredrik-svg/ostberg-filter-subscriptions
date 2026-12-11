<?php
/**
 * Tells the customer clearly what is paid today and what is charged later:
 *
 * - Cart and checkout: rows "Paid today" and "Then charged" under the
 *   total, with amount and dates.
 * - Kustom: the subscription order line says it is a subscription and when
 *   the next charge is.
 * - Norwegian and Swedish wording for the WooCommerce Subscriptions texts
 *   customers see ("every 6 months", "Recurring totals", "Initial Shipment").
 *
 * @package Ostberg_Filter_Subscriptions
 */

defined( 'ABSPATH' ) || exit;

class OFS_Payment_Info {

	const WCS_DOMAIN = 'woocommerce-subscriptions';

	/**
	 * WooCommerce Subscriptions texts with wording for fixed-date filter
	 * subscriptions. Keyed by locale, then by "context\x04text" (or text),
	 * plurals as [singular, plural].
	 */
	const WCS_TEXTS = array(
		'nb_NO' => array(
			'One-time purchase'                                  => 'Engangskjøp',
			"Subscribe to plan\x04Subscribe for %s"              => 'Abonnement for %s',
			'Choose purchase type'                               => 'Velg kjøpstype',
			'Initial Shipment'                                   => 'Frakt i dag',
			'Recurring totals'                                   => 'Senere trekk',
			'Recurring total'                                    => 'Trekkes per levering',
			'Subtotal'                                           => 'Delsum',
			'Shipping via %s'                                    => 'Frakt: %s',
			'First renewal: %s'                                  => 'Første trekk: %s',
			'%1$s every %2$s'                                    => '%1$s hver %2$s',
			'plural:%1$s / %2$s|%1$s every %2$s'                 => array( '%1$s / %2$s', '%1$s hver %2$s' ),
			"plural:Subscription billing period.\x04month|%s months" => array( 'måned', '%s. måned' ),
			'Free'                                               => 'Gratis',
		),
		'sv_SE' => array(
			'One-time purchase'                                  => 'Engångsköp',
			"Subscribe to plan\x04Subscribe for %s"              => 'Prenumeration för %s',
			'Choose purchase type'                               => 'Välj typ av köp',
			'Initial Shipment'                                   => 'Frakt i dag',
			'Recurring totals'                                   => 'Senare dragningar',
			'Recurring total'                                    => 'Dras per leverans',
			'Subtotal'                                           => 'Delsumma',
			'Shipping via %s'                                    => 'Frakt: %s',
			'First renewal: %s'                                  => 'Första dragning: %s',
			'%1$s every %2$s'                                    => '%1$s var %2$s',
			'plural:%1$s / %2$s|%1$s every %2$s'                 => array( '%1$s / %2$s', '%1$s var %2$s' ),
			"plural:Subscription billing period.\x04month|%s months" => array( 'månad', '%s:e månad' ),
			'Free'                                               => 'Gratis',
		),
	);

	/** @var array|null Texts for the current locale. */
	protected static $texts = null;

	public static function init() {
		add_action( 'woocommerce_review_order_after_order_total', array( __CLASS__, 'render_rows' ), 5 );
		add_action( 'woocommerce_cart_totals_after_order_total', array( __CLASS__, 'render_rows' ), 5 );

		add_filter( 'kco_wc_cart_line_item', array( __CLASS__, 'kustom_line' ), 20, 2 );

		add_filter( 'gettext_' . self::WCS_DOMAIN, array( __CLASS__, 'gettext' ), 20, 2 );
		add_filter( 'gettext_with_context_' . self::WCS_DOMAIN, array( __CLASS__, 'gettext_with_context' ), 20, 3 );
		add_filter( 'ngettext_' . self::WCS_DOMAIN, array( __CLASS__, 'ngettext' ), 20, 4 );
		add_filter( 'ngettext_with_context_' . self::WCS_DOMAIN, array( __CLASS__, 'ngettext_with_context' ), 20, 5 );
	}

	/* ------------------------------------------------------------------ */
	/* Cart and checkout                                                   */
	/* ------------------------------------------------------------------ */

	/**
	 * The later charges in a cart: one row per recurring cart that holds a
	 * filter subscription.
	 *
	 * @return array<int, array{amount: float, charge: DateTimeImmutable, dispatch: DateTimeImmutable}>
	 */
	public static function later_charges( $cart ) : array {
		$out = array();
		if ( ! $cart || empty( $cart->recurring_carts ) ) {
			return $out;
		}
		foreach ( $cart->recurring_carts as $recurring_cart ) {
			$dispatch = OFS_Subscription_Dates::cart_first_dispatch( $recurring_cart );
			if ( $dispatch ) {
				$out[] = array(
					'amount'   => (float) $recurring_cart->get_total( 'edit' ),
					'charge'   => OFS_Subscription_Dates::charge_date( $dispatch ),
					'dispatch' => $dispatch,
				);
			}
		}
		return $out;
	}

	public static function render_rows() {
		$cart    = WC()->cart;
		$charges = self::later_charges( $cart );
		if ( ! $charges ) {
			return;
		}
		?>
		<tr class="ofs-paid-today">
			<th><?php esc_html_e( 'Paid today', 'ostberg-filter-subscriptions' ); ?></th>
			<td data-title="<?php esc_attr_e( 'Paid today', 'ostberg-filter-subscriptions' ); ?>"><strong><?php echo wp_kses_post( wc_price( (float) $cart->get_total( 'edit' ) ) ); ?></strong></td>
		</tr>
		<?php foreach ( $charges as $charge ) : ?>
			<tr class="ofs-later-charge">
				<th><?php esc_html_e( 'Then charged', 'ostberg-filter-subscriptions' ); ?></th>
				<td data-title="<?php esc_attr_e( 'Then charged', 'ostberg-filter-subscriptions' ); ?>">
					<?php
					echo wp_kses_post(
						sprintf(
							/* translators: 1: amount, 2: charge date, 3: dispatch date, 4: the two dispatch days */
							__( '%1$s on %2$s, for the delivery on %3$s. After that the same amount before each delivery on %4$s.', 'ostberg-filter-subscriptions' ),
							wc_price( $charge['amount'] ),
							esc_html( self::format_date( $charge['charge'] ) ),
							esc_html( self::format_date( $charge['dispatch'] ) ),
							esc_html( OFS_Settings::dispatch_month_days() )
						)
					);
					?>
				</td>
			</tr>
		<?php endforeach; ?>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Kustom order lines                                                  */
	/* ------------------------------------------------------------------ */

	/**
	 * Name the subscription line in Kustom so the customer sees it is a
	 * subscription and when the next charge is.
	 *
	 * @param array $line      Kustom order line.
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	public static function kustom_line( $line, $cart_item ) {
		if ( ! is_array( $line ) || empty( $line['name'] ) || empty( $cart_item['wcsatt_data']['active_subscription_scheme'] )
			|| empty( $cart_item['product_id'] ) || ! OFS_Settings::product_in_category( (int) $cart_item['product_id'] ) ) {
			return $line;
		}
		$wait     = OFS_First_Delivery::item_waits( $cart_item );
		$dispatch = OFS_Settings::schedule()->next_dispatch( new DateTimeImmutable( 'now', wp_timezone() ), ! $wait );
		$line['name'] = self::kustom_name( (string) $line['name'], $wait, OFS_Subscription_Dates::charge_date( $dispatch ), $dispatch );
		return $line;
	}

	public static function kustom_name( string $name, bool $wait, DateTimeImmutable $charge, DateTimeImmutable $dispatch ) : string {
		$suffix = $wait
			/* translators: 1: dispatch date, 2: charge date (short dates) */
			? sprintf( __( 'subscription, first delivery %1$s, charged %2$s', 'ostberg-filter-subscriptions' ), $dispatch->format( 'd.m.Y' ), $charge->format( 'd.m.Y' ) )
			/* translators: %s: charge date (short date) */
			: sprintf( __( 'subscription, next charge %s', 'ostberg-filter-subscriptions' ), $charge->format( 'd.m.Y' ) );
		$full = $name . ' (' . $suffix . ')';
		// Kustom accepts at most 255 characters.
		return function_exists( 'mb_substr' ) ? mb_substr( $full, 0, 255 ) : substr( $full, 0, 255 );
	}

	/* ------------------------------------------------------------------ */
	/* WooCommerce Subscriptions texts                                     */
	/* ------------------------------------------------------------------ */

	public static function texts() : array {
		if ( null === self::$texts ) {
			$locale      = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
			self::$texts = self::WCS_TEXTS[ $locale ] ?? array();
		}
		return self::$texts;
	}

	public static function gettext( $translation, $text ) {
		$texts = self::texts();
		return isset( $texts[ $text ] ) && is_string( $texts[ $text ] ) ? $texts[ $text ] : $translation;
	}

	public static function gettext_with_context( $translation, $text, $context ) {
		$texts = self::texts();
		$key   = $context . "\x04" . $text;
		if ( isset( $texts[ $key ] ) ) {
			return $texts[ $key ];
		}
		return self::gettext( $translation, $text );
	}

	public static function ngettext( $translation, $single, $plural, $number ) {
		return self::plural( $translation, 'plural:' . $single . '|' . $plural, $number );
	}

	public static function ngettext_with_context( $translation, $single, $plural, $number, $context ) {
		return self::plural( $translation, 'plural:' . $context . "\x04" . $single . '|' . $plural, $number );
	}

	protected static function plural( $translation, string $key, $number ) {
		$texts = self::texts();
		if ( ! isset( $texts[ $key ] ) || ! is_array( $texts[ $key ] ) ) {
			return $translation;
		}
		return 1 === (int) $number ? $texts[ $key ][0] : $texts[ $key ][1];
	}

	/* ------------------------------------------------------------------ */

	protected static function format_date( DateTimeImmutable $date ) : string {
		return wc_format_datetime( wc_string_to_datetime( $date->format( 'Y-m-d' ) ) );
	}
}
