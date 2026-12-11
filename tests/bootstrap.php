<?php
// Unit tests for pure classes only; no WordPress needed.
define( 'ABSPATH', __DIR__ . '/' );
require_once dirname( __DIR__ ) . '/vendor/autoload.php';
require_once dirname( __DIR__ ) . '/includes/class-ofs-schedule.php';
require_once dirname( __DIR__ ) . '/includes/class-ofs-settings.php';
require_once dirname( __DIR__ ) . '/includes/class-ofs-purchase-options.php';
require_once dirname( __DIR__ ) . '/includes/class-ofs-first-delivery.php';
require_once dirname( __DIR__ ) . '/includes/class-ofs-my-account.php';
require_once dirname( __DIR__ ) . '/includes/class-ofs-rest-api.php';
require_once dirname( __DIR__ ) . '/includes/class-ofs-payment-info.php';

// Minimal i18n stubs for classes that build texts.
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}
