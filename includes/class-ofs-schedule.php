<?php
/**
 * Pure date logic for the fixed dispatch dates. No WordPress calls, so it
 * can be unit tested on its own.
 *
 * Terms:
 *  - dispatch date: the day the filter should leave the warehouse (e.g. 15 March).
 *  - order date:    dispatch date minus the order lead time. This is when the
 *                   renewal order is created and the customer is charged, so
 *                   M3 and the warehouse have time before the dispatch date.
 *  - cutoff:        the customer can change or skip a delivery until
 *                   dispatch date minus cutoff days.
 *
 * @package Ostberg_Filter_Subscriptions
 */

defined( 'ABSPATH' ) || exit;

class OFS_Schedule {

	/** @var string[] Dispatch dates as MM-DD, sorted. */
	protected array $dates;

	protected int $cutoff_days;

	protected int $lead_days;

	protected int $min_gap_days;

	protected DateTimeZone $tz;

	/**
	 * @param string[]     $dates        Dispatch dates as "MM-DD", e.g. ['03-15', '09-15'].
	 * @param int          $cutoff_days  Days before dispatch when changes lock.
	 * @param int          $lead_days    Days before dispatch when the renewal order is created.
	 * @param int          $min_gap_days Minimum days between a first delivery at checkout and the next fixed dispatch.
	 * @param DateTimeZone $tz           Shop time zone.
	 */
	public function __construct( array $dates, int $cutoff_days, int $lead_days, int $min_gap_days, DateTimeZone $tz ) {
		$valid = array_values( array_filter( $dates, array( self::class, 'is_valid_month_day' ) ) );
		if ( ! $valid ) {
			throw new InvalidArgumentException( 'At least one valid dispatch date (MM-DD) is required.' );
		}
		sort( $valid );
		$this->dates        = array_values( array_unique( $valid ) );
		$this->cutoff_days  = max( 0, $cutoff_days );
		$this->lead_days    = max( 0, $lead_days );
		$this->min_gap_days = max( 0, $min_gap_days );
		$this->tz           = $tz;
	}

	public static function is_valid_month_day( $value ) : bool {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{2})-(\d{2})$/', $value, $m ) ) {
			return false;
		}
		// Leap day is not allowed: it does not exist every year.
		return checkdate( (int) $m[1], (int) $m[2], 2023 );
	}

	/**
	 * Next dispatch date that a NEW subscription (or a subscription whose
	 * current delivery is done) can still make.
	 *
	 * A date is reachable when its order date is still ahead of $now and
	 * $now is before its cutoff. With $first_delivery_now, dates closer than
	 * min_gap_days are skipped so the customer does not get two deliveries
	 * close together.
	 */
	public function next_dispatch( DateTimeImmutable $now, bool $first_delivery_now = false ) : DateTimeImmutable {
		$now = $now->setTimezone( $this->tz );

		foreach ( $this->candidates( $now ) as $dispatch ) {
			if ( $now >= $this->cutoff_for( $dispatch ) || $now >= $this->order_date_for( $dispatch ) ) {
				continue;
			}
			if ( $first_delivery_now && $this->days_between( $now, $dispatch ) < $this->min_gap_days ) {
				continue;
			}
			return $dispatch;
		}

		// Unreachable with valid settings (two years of candidates), but be safe.
		throw new RuntimeException( 'No reachable dispatch date found.' );
	}

	/**
	 * The fixed dispatch date that follows $dispatch.
	 */
	public function following_dispatch( DateTimeImmutable $dispatch ) : DateTimeImmutable {
		$dispatch = $dispatch->setTimezone( $this->tz );
		foreach ( $this->candidates( $dispatch ) as $candidate ) {
			if ( $candidate > $dispatch ) {
				return $candidate;
			}
		}
		throw new RuntimeException( 'No following dispatch date found.' );
	}

	public function order_date_for( DateTimeImmutable $dispatch ) : DateTimeImmutable {
		return $dispatch->modify( '-' . $this->lead_days . ' days' );
	}

	public function cutoff_for( DateTimeImmutable $dispatch ) : DateTimeImmutable {
		return $dispatch->modify( '-' . $this->cutoff_days . ' days' );
	}

	/**
	 * Dispatch dates from the start of $from's year through the next two
	 * years, at 00:00 shop time, ascending.
	 *
	 * @return DateTimeImmutable[]
	 */
	protected function candidates( DateTimeImmutable $from ) : array {
		$year = (int) $from->format( 'Y' );
		$out  = array();
		for ( $y = $year; $y <= $year + 2; $y++ ) {
			foreach ( $this->dates as $md ) {
				$out[] = new DateTimeImmutable( sprintf( '%04d-%s 00:00:00', $y, $md ), $this->tz );
			}
		}
		return $out;
	}

	protected function days_between( DateTimeImmutable $a, DateTimeImmutable $b ) : int {
		return (int) floor( ( $b->getTimestamp() - $a->getTimestamp() ) / DAY_IN_SECONDS );
	}
}

if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
