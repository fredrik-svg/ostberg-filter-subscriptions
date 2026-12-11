<?php
/**
 * Plugin Name:       Östberg Filter Subscriptions
 * Description:       Filter subscriptions for the Norwegian B2C shop: two fixed dispatch dates per year, Kustom recurring payments via WooCommerce Subscriptions, and M3 orders via Genio M3 Order Sync.
 * Version:           0.7.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            Genio
 * Text Domain:       ostberg-filter-subscriptions
 * Domain Path:       /languages
 * Update URI:        https://github.com/fredrik-svg/ostberg-filter-subscriptions
 * WC requires at least: 8.0
 *
 * @package Ostberg_Filter_Subscriptions
 */

defined( 'ABSPATH' ) || exit;

define( 'OFS_VERSION', '0.7.0' );
define( 'OFS_FILE', __FILE__ );
define( 'OFS_DIR', plugin_dir_path( __FILE__ ) );

require_once OFS_DIR . 'includes/class-ofs-schedule.php';
require_once OFS_DIR . 'includes/class-ofs-settings.php';
require_once OFS_DIR . 'includes/class-ofs-purchase-options.php';
require_once OFS_DIR . 'includes/class-ofs-subscription-dates.php';
require_once OFS_DIR . 'includes/class-ofs-first-delivery.php';
require_once OFS_DIR . 'includes/class-ofs-payment-info.php';
require_once OFS_DIR . 'includes/class-ofs-my-account.php';
require_once OFS_DIR . 'includes/class-ofs-rest-api.php';
require_once OFS_DIR . 'includes/class-ofs-m3-bridge.php';
require_once OFS_DIR . 'includes/class-ofs-updater.php';

// Declare HPOS compatibility.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

// Updates from GitHub releases work even if WooCommerce is inactive.
OFS_Updater::init();

/**
 * Boot once all plugins are loaded and the dependencies are confirmed.
 */
function ofs_init() {
	load_plugin_textdomain( 'ostberg-filter-subscriptions', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

	$missing = array();
	if ( ! class_exists( 'WooCommerce' ) ) {
		$missing[] = 'WooCommerce';
	}
	if ( ! class_exists( 'WC_Subscriptions' ) && ! function_exists( 'wcs_get_subscription' ) ) {
		$missing[] = 'WooCommerce Subscriptions';
	}

	if ( $missing ) {
		add_action(
			'admin_notices',
			function () use ( $missing ) {
				echo '<div class="notice notice-error"><p>' . esc_html(
					sprintf(
						/* translators: %s: comma-separated list of plugin names */
						__( 'Östberg Filter Subscriptions requires: %s.', 'ostberg-filter-subscriptions' ),
						implode( ', ', $missing )
					)
				) . '</p></div>';
			}
		);
		return;
	}

	OFS_Settings::init();
	OFS_Purchase_Options::init();
	OFS_Subscription_Dates::init();
	OFS_First_Delivery::init();
	OFS_Payment_Info::init();
	OFS_My_Account::init();
	OFS_Rest_Api::init();
	OFS_M3_Bridge::init();
}
add_action( 'plugins_loaded', 'ofs_init', 20 );
