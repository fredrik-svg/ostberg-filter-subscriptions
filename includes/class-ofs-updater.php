<?php
/**
 * Updates from GitHub releases via Plugin Update Checker.
 *
 * The repository is private, so the shop needs a read-only token. Put it in
 * wp-config.php, never in the database or the code:
 *
 *     define( 'OFS_GITHUB_TOKEN', 'github_pat_...' );
 *
 * Use a fine-grained token with "Contents: Read-only" on this repository only.
 *
 * @package Ostberg_Filter_Subscriptions
 */

defined( 'ABSPATH' ) || exit;

class OFS_Updater {

	const REPOSITORY = 'https://github.com/fredrik-svg/ostberg-filter-subscriptions/';

	public static function init() {
		$autoload = OFS_DIR . 'vendor/autoload.php';
		if ( ! file_exists( $autoload ) ) {
			return; // Development checkout without Composer: no update checks.
		}
		require_once $autoload;

		if ( ! class_exists( \YahnisElsts\PluginUpdateChecker\v5\PucFactory::class ) ) {
			return;
		}

		$checker = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
			self::REPOSITORY,
			OFS_FILE,
			'ostberg-filter-subscriptions'
		);

		// Install the zip attached to the GitHub release (built by CI with
		// vendor/ included), not GitHub's source archive.
		$checker->getVcsApi()->enableReleaseAssets( '/ostberg-filter-subscriptions\.zip$/' );

		if ( defined( 'OFS_GITHUB_TOKEN' ) && OFS_GITHUB_TOKEN ) {
			$checker->setAuthentication( OFS_GITHUB_TOKEN );
		}
	}
}
