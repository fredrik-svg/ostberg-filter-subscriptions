<?php
use PHPUnit\Framework\TestCase;

final class ScheduleTest extends TestCase {

	private DateTimeZone $tz;

	protected function setUp() : void {
		$this->tz = new DateTimeZone( 'Europe/Oslo' );
	}

	private function schedule( int $cutoff = 14, int $lead = 5, int $gap = 60 ) : OFS_Schedule {
		return new OFS_Schedule( array( '09-15', '03-15' ), $cutoff, $lead, $gap, $this->tz );
	}

	private function at( string $when ) : DateTimeImmutable {
		return new DateTimeImmutable( $when, $this->tz );
	}

	public function test_next_dispatch_is_nearest_reachable_date() : void {
		$this->assertSame( '2027-03-15', $this->schedule()->next_dispatch( $this->at( '2026-12-04 10:00' ) )->format( 'Y-m-d' ) );
	}

	public function test_date_after_cutoff_is_skipped() : void {
		// Cutoff for 15 March is 1 March.
		$this->assertSame( '2027-03-15', $this->schedule()->next_dispatch( $this->at( '2027-02-28 23:59' ) )->format( 'Y-m-d' ) );
		$this->assertSame( '2027-09-15', $this->schedule()->next_dispatch( $this->at( '2027-03-01 00:00' ) )->format( 'Y-m-d' ) );
	}

	public function test_year_wraps_after_last_date() : void {
		$this->assertSame( '2028-03-15', $this->schedule()->next_dispatch( $this->at( '2027-09-10 12:00' ) )->format( 'Y-m-d' ) );
	}

	public function test_first_delivery_skips_dates_closer_than_min_gap() : void {
		// 4 Dec -> 15 Mar is 101 days: kept with a 60-day gap.
		$this->assertSame( '2027-03-15', $this->schedule()->next_dispatch( $this->at( '2026-12-04' ), true )->format( 'Y-m-d' ) );
		// 1 Feb -> 15 Mar is 42 days: skipped.
		$this->assertSame( '2027-09-15', $this->schedule()->next_dispatch( $this->at( '2027-02-01' ), true )->format( 'Y-m-d' ) );
	}

	public function test_renewal_day_moves_to_following_date() : void {
		$s        = $this->schedule();
		$dispatch = $this->at( '2027-03-15' );
		$order    = $s->order_date_for( $dispatch )->setTime( 6, 0 );
		$this->assertSame( '2027-03-10', $order->format( 'Y-m-d' ) );
		// When the renewal runs on the order date, the next one is September.
		$this->assertSame( '2027-09-15', $s->next_dispatch( $order )->format( 'Y-m-d' ) );
	}

	public function test_following_dispatch() : void {
		$s = $this->schedule();
		$this->assertSame( '2027-09-15', $s->following_dispatch( $this->at( '2027-03-15' ) )->format( 'Y-m-d' ) );
		$this->assertSame( '2028-03-15', $s->following_dispatch( $this->at( '2027-09-15' ) )->format( 'Y-m-d' ) );
	}

	public function test_invalid_dates_are_rejected() : void {
		$this->assertFalse( OFS_Schedule::is_valid_month_day( '02-29' ) );
		$this->assertFalse( OFS_Schedule::is_valid_month_day( '13-01' ) );
		$this->assertFalse( OFS_Schedule::is_valid_month_day( '3-15' ) );
		$this->assertTrue( OFS_Schedule::is_valid_month_day( '09-15' ) );
		$this->expectException( InvalidArgumentException::class );
		new OFS_Schedule( array( 'x', '' ), 14, 5, 60, $this->tz );
	}
}
