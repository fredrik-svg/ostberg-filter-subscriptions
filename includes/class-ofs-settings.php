<?php
/**
 * Settings tab under WooCommerce > Settings > Filter subscriptions.
 *
 * @package Ostberg_Filter_Subscriptions
 */

defined( 'ABSPATH' ) || exit;

class OFS_Settings {

	const TAB = 'ofs_subscriptions';

	const OPT_CATEGORY       = 'ofs_category_id';
	const OPT_DATE_1         = 'ofs_dispatch_date_1';
	const OPT_DATE_2         = 'ofs_dispatch_date_2';
	const OPT_CUTOFF_DAYS    = 'ofs_cutoff_days';
	const OPT_LEAD_DAYS      = 'ofs_order_lead_days';
	const OPT_MIN_GAP_DAYS   = 'ofs_min_gap_days';
	const OPT_SHIPPING_CLASS = 'ofs_shipping_class_id';

	const DEFAULTS = array(
		self::OPT_DATE_1       => '03-15',
		self::OPT_DATE_2       => '09-15',
		self::OPT_CUTOFF_DAYS  => 14,
		self::OPT_LEAD_DAYS    => 5,
		self::OPT_MIN_GAP_DAYS => 60,
	);

	public static function init() {
		add_filter( 'woocommerce_settings_tabs_array', array( __CLASS__, 'add_tab' ), 60 );
		add_action( 'woocommerce_settings_tabs_' . self::TAB, array( __CLASS__, 'render' ) );
		add_action( 'woocommerce_update_options_' . self::TAB, array( __CLASS__, 'save' ) );
	}

	public static function add_tab( array $tabs ) : array {
		$tabs[ self::TAB ] = __( 'Filter subscriptions', 'ostberg-filter-subscriptions' );
		return $tabs;
	}

	public static function render() {
		woocommerce_admin_fields( self::fields() );
	}

	public static function save() {
		woocommerce_update_options( self::fields() );

		foreach ( array( self::OPT_DATE_1, self::OPT_DATE_2 ) as $key ) {
			$value = trim( (string) get_option( $key ) );
			if ( '' !== $value && ! OFS_Schedule::is_valid_month_day( $value ) ) {
				update_option( $key, self::DEFAULTS[ $key ] );
				WC_Admin_Settings::add_error(
					sprintf(
						/* translators: %s: the invalid value */
						__( 'Invalid dispatch date "%s". Use MM-DD, for example 03-15. The default was restored.', 'ostberg-filter-subscriptions' ),
						$value
					)
				);
			}
		}

		// Changes must lock before the renewal order is created and charged.
		if ( self::cutoff_days() < self::lead_days() ) {
			update_option( self::OPT_CUTOFF_DAYS, self::lead_days() );
			WC_Admin_Settings::add_error( __( 'The cutoff cannot be shorter than the order lead time. The cutoff was set to the lead time.', 'ostberg-filter-subscriptions' ) );
		}
	}

	public static function fields() : array {
		$categories = array( '' => __( '— Select —', 'ostberg-filter-subscriptions' ) );
		foreach ( get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) ) as $term ) {
			$categories[ $term->term_id ] = $term->name;
		}

		$shipping_classes = array( '' => __( '— None —', 'ostberg-filter-subscriptions' ) );
		foreach ( WC()->shipping()->get_shipping_classes() as $class ) {
			$shipping_classes[ $class->term_id ] = $class->name;
		}

		return array(
			array(
				'title' => __( 'Filter subscriptions', 'ostberg-filter-subscriptions' ),
				'type'  => 'title',
				'desc'  => __( 'Subscriptions are delivered on two fixed dates per year. The renewal order is created and charged a few days before each dispatch date.', 'ostberg-filter-subscriptions' ),
				'id'    => 'ofs_section',
			),
			array(
				'title'   => __( 'Subscription category', 'ostberg-filter-subscriptions' ),
				'id'      => self::OPT_CATEGORY,
				'type'    => 'select',
				'options' => $categories,
				'desc'    => __( 'Products in this category can be bought as a subscription.', 'ostberg-filter-subscriptions' ),
			),
			array(
				'title'       => __( 'First dispatch date (MM-DD)', 'ostberg-filter-subscriptions' ),
				'id'          => self::OPT_DATE_1,
				'type'        => 'text',
				'default'     => self::DEFAULTS[ self::OPT_DATE_1 ],
				'placeholder' => '03-15',
			),
			array(
				'title'       => __( 'Second dispatch date (MM-DD)', 'ostberg-filter-subscriptions' ),
				'id'          => self::OPT_DATE_2,
				'type'        => 'text',
				'default'     => self::DEFAULTS[ self::OPT_DATE_2 ],
				'placeholder' => '09-15',
			),
			array(
				'title'             => __( 'Order lead time (days)', 'ostberg-filter-subscriptions' ),
				'id'                => self::OPT_LEAD_DAYS,
				'type'              => 'number',
				'default'           => self::DEFAULTS[ self::OPT_LEAD_DAYS ],
				'custom_attributes' => array( 'min' => 0, 'max' => 60 ),
				'desc'              => __( 'How many days before the dispatch date the renewal order is created and charged.', 'ostberg-filter-subscriptions' ),
			),
			array(
				'title'             => __( 'Change cutoff (days)', 'ostberg-filter-subscriptions' ),
				'id'                => self::OPT_CUTOFF_DAYS,
				'type'              => 'number',
				'default'           => self::DEFAULTS[ self::OPT_CUTOFF_DAYS ],
				'custom_attributes' => array( 'min' => 0, 'max' => 90 ),
				'desc'              => __( 'Customers can change or skip a delivery until this many days before the dispatch date.', 'ostberg-filter-subscriptions' ),
			),
			array(
				'title'             => __( 'Minimum gap after first delivery (days)', 'ostberg-filter-subscriptions' ),
				'id'                => self::OPT_MIN_GAP_DAYS,
				'type'              => 'number',
				'default'           => self::DEFAULTS[ self::OPT_MIN_GAP_DAYS ],
				'custom_attributes' => array( 'min' => 0, 'max' => 180 ),
				'desc'              => __( 'If the customer gets a first delivery at checkout, the next fixed date is skipped when it is closer than this.', 'ostberg-filter-subscriptions' ),
			),
			array(
				'title'   => __( 'Subscription shipping class', 'ostberg-filter-subscriptions' ),
				'id'      => self::OPT_SHIPPING_CLASS,
				'type'    => 'select',
				'options' => $shipping_classes,
				'desc'    => __( 'Shipping class used for subscription deliveries. Connect it to a shipping method in the Norway shipping zone.', 'ostberg-filter-subscriptions' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'ofs_section',
			),
		);
	}

	public static function category_id() : int {
		return (int) get_option( self::OPT_CATEGORY, 0 );
	}

	public static function cutoff_days() : int {
		return (int) get_option( self::OPT_CUTOFF_DAYS, self::DEFAULTS[ self::OPT_CUTOFF_DAYS ] );
	}

	public static function lead_days() : int {
		return (int) get_option( self::OPT_LEAD_DAYS, self::DEFAULTS[ self::OPT_LEAD_DAYS ] );
	}

	/**
	 * Schedule built from the saved settings.
	 */
	public static function schedule() : OFS_Schedule {
		return new OFS_Schedule(
			array(
				(string) get_option( self::OPT_DATE_1, self::DEFAULTS[ self::OPT_DATE_1 ] ),
				(string) get_option( self::OPT_DATE_2, self::DEFAULTS[ self::OPT_DATE_2 ] ),
			),
			self::cutoff_days(),
			self::lead_days(),
			(int) get_option( self::OPT_MIN_GAP_DAYS, self::DEFAULTS[ self::OPT_MIN_GAP_DAYS ] ),
			wp_timezone()
		);
	}
}
