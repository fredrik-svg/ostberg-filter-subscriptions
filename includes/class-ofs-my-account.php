<?php
/**
 * My Account: on a filter subscription, show the next dispatch and the last
 * day for changes, and let the customer skip the next delivery (and undo
 * that) until the cutoff.
 *
 * Skipping moves the subscription to the following fixed dispatch date, so
 * no renewal order is created or charged for the skipped one.
 *
 * @package Ostberg_Filter_Subscriptions
 */

defined( 'ABSPATH' ) || exit;

class OFS_My_Account {

	const META_SKIPPED = '_ofs_skipped_dispatch'; // On the subscription, Y-m-d of the skipped date.
	const ACTION       = 'ofs_subscription_action';
	const NONCE        = 'ofs_subscription_action';

	public static function init() {
		add_action( 'woocommerce_subscription_details_after_subscription_table', array( __CLASS__, 'render' ), 5 );
		add_action( 'template_redirect', array( __CLASS__, 'handle_post' ) );
		add_action( 'woocommerce_subscription_renewal_payment_complete', array( __CLASS__, 'clear_skip' ), 10 );
	}

	/**
	 * What the customer may do now.
	 *
	 * @param DateTimeImmutable      $now     Now.
	 * @param DateTimeImmutable      $next    Next dispatch of the subscription.
	 * @param DateTimeImmutable|null $skipped Skipped dispatch, if any.
	 * @return array{can_skip: bool, can_undo: bool}
	 */
	public static function state( DateTimeImmutable $now, DateTimeImmutable $next, ?DateTimeImmutable $skipped, OFS_Schedule $schedule ) : array {
		return array(
			'can_skip' => null === $skipped && $now < $schedule->cutoff_for( $next ),
			'can_undo' => null !== $skipped && $now < $schedule->cutoff_for( $skipped ),
		);
	}

	/* ------------------------------------------------------------------ */

	public static function render( $subscription ) {
		if ( ! OFS_Subscription_Dates::is_filter_subscription( $subscription ) || ! $subscription->has_status( 'active' ) ) {
			return;
		}
		$schedule = OFS_Settings::schedule();
		$now      = self::now();
		$next     = self::next_dispatch( $subscription, $schedule, $now );
		$skipped  = self::skipped_dispatch( $subscription );
		$state    = self::state( $now, $next, $skipped, $schedule );
		?>
		<section class="ofs-subscription-delivery">
			<h2><?php esc_html_e( 'Filter deliveries', 'ostberg-filter-subscriptions' ); ?></h2>
			<table class="shop_table">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Next dispatch', 'ostberg-filter-subscriptions' ); ?></th>
						<td><?php echo esc_html( self::format_date( $next ) ); ?></td>
					</tr>
					<?php if ( $skipped ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Skipped', 'ostberg-filter-subscriptions' ); ?></th>
							<td><?php echo esc_html( self::format_date( $skipped ) ); ?></td>
						</tr>
					<?php endif; ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Last day for changes', 'ostberg-filter-subscriptions' ); ?></th>
						<td><?php echo esc_html( self::format_date( $schedule->cutoff_for( $skipped ?: $next )->modify( '-1 day' ) ) ); ?></td>
					</tr>
				</tbody>
			</table>
			<?php if ( $state['can_skip'] || $state['can_undo'] ) : ?>
				<form method="post">
					<?php wp_nonce_field( self::NONCE . '_' . $subscription->get_id(), '_ofs_nonce' ); ?>
					<input type="hidden" name="ofs_subscription_id" value="<?php echo esc_attr( $subscription->get_id() ); ?>" />
					<?php if ( $state['can_skip'] ) : ?>
						<p><?php echo esc_html( sprintf( /* translators: %s: date of the following dispatch */ __( 'Skip this delivery and get the next one on %s instead.', 'ostberg-filter-subscriptions' ), self::format_date( $schedule->following_dispatch( $next ) ) ) ); ?></p>
						<button type="submit" class="button" name="<?php echo esc_attr( self::ACTION ); ?>" value="skip"><?php esc_html_e( 'Skip next delivery', 'ostberg-filter-subscriptions' ); ?></button>
					<?php else : ?>
						<button type="submit" class="button" name="<?php echo esc_attr( self::ACTION ); ?>" value="undo"><?php esc_html_e( 'Undo skip', 'ostberg-filter-subscriptions' ); ?></button>
					<?php endif; ?>
				</form>
			<?php endif; ?>
		</section>
		<?php
	}

	public static function handle_post() {
		if ( empty( $_POST[ self::ACTION ] ) || empty( $_POST['ofs_subscription_id'] ) || ! is_user_logged_in() ) {
			return;
		}
		$id     = absint( $_POST['ofs_subscription_id'] );
		$action = sanitize_key( wp_unslash( $_POST[ self::ACTION ] ) );
		$nonce  = isset( $_POST['_ofs_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_ofs_nonce'] ) ) : '';

		$subscription = function_exists( 'wcs_get_subscription' ) ? wcs_get_subscription( $id ) : null;
		if ( ! $subscription || ! wp_verify_nonce( $nonce, self::NONCE . '_' . $id )
			|| (int) $subscription->get_user_id() !== get_current_user_id()
			|| ! $subscription->has_status( 'active' )
			|| ! OFS_Subscription_Dates::is_filter_subscription( $subscription ) ) {
			wc_add_notice( __( 'The subscription could not be changed.', 'ostberg-filter-subscriptions' ), 'error' );
			return;
		}

		$schedule = OFS_Settings::schedule();
		$now      = self::now();
		$next     = self::next_dispatch( $subscription, $schedule, $now );
		$skipped  = self::skipped_dispatch( $subscription );
		$state    = self::state( $now, $next, $skipped, $schedule );

		if ( 'skip' === $action && $state['can_skip'] ) {
			$new = $schedule->following_dispatch( $next );
			$subscription->update_meta_data( self::META_SKIPPED, $next->format( 'Y-m-d' ) );
			OFS_Subscription_Dates::apply_dispatch( $subscription, $new, $schedule );
			$subscription->add_order_note( sprintf( /* translators: 1: skipped date, 2: new date */ __( 'Customer skipped the delivery on %1$s. Next dispatch %2$s.', 'ostberg-filter-subscriptions' ), $next->format( 'Y-m-d' ), $new->format( 'Y-m-d' ) ) );
			wc_add_notice( sprintf( /* translators: %s: date */ __( 'The delivery is skipped. Your next delivery is on %s.', 'ostberg-filter-subscriptions' ), self::format_date( $new ) ) );
		} elseif ( 'undo' === $action && $state['can_undo'] ) {
			$subscription->delete_meta_data( self::META_SKIPPED );
			OFS_Subscription_Dates::apply_dispatch( $subscription, $skipped, $schedule );
			$subscription->add_order_note( sprintf( /* translators: %s: date */ __( 'Customer undid the skip. Next dispatch %s.', 'ostberg-filter-subscriptions' ), $skipped->format( 'Y-m-d' ) ) );
			wc_add_notice( sprintf( /* translators: %s: date */ __( 'The skip is undone. Your next delivery is on %s.', 'ostberg-filter-subscriptions' ), self::format_date( $skipped ) ) );
		} else {
			wc_add_notice( __( 'The last day for changes has passed.', 'ostberg-filter-subscriptions' ), 'error' );
		}

		wp_safe_redirect( $subscription->get_view_order_url() );
		exit;
	}

	public static function clear_skip( $subscription ) {
		if ( $subscription && $subscription->get_meta( self::META_SKIPPED ) ) {
			$subscription->delete_meta_data( self::META_SKIPPED );
			$subscription->save();
		}
	}

	/* ------------------------------------------------------------------ */

	public static function next_dispatch( $subscription, OFS_Schedule $schedule, DateTimeImmutable $now ) : DateTimeImmutable {
		$stored = self::date_meta( $subscription, OFS_Subscription_Dates::META_NEXT_DISPATCH );
		$fresh  = $schedule->next_dispatch( $now );
		return ( $stored && $stored >= $fresh ) ? $stored : $fresh;
	}

	public static function skipped_dispatch( $subscription ) : ?DateTimeImmutable {
		return self::date_meta( $subscription, self::META_SKIPPED );
	}

	protected static function date_meta( $subscription, string $key ) : ?DateTimeImmutable {
		$value = (string) $subscription->get_meta( $key );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return null;
		}
		return new DateTimeImmutable( $value . ' 00:00:00', wp_timezone() );
	}

	protected static function format_date( DateTimeImmutable $date ) : string {
		return wc_format_datetime( wc_string_to_datetime( $date->format( 'Y-m-d' ) ) );
	}

	protected static function now() : DateTimeImmutable {
		return new DateTimeImmutable( 'now', wp_timezone() );
	}
}
