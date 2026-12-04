<?php
use PHPUnit\Framework\TestCase;

class MyAccountTest extends TestCase {

	private function schedule() : OFS_Schedule {
		return new OFS_Schedule( array( '03-15', '09-15' ), 14, 5, 60, new DateTimeZone( 'Europe/Oslo' ) );
	}

	private function d( string $s ) : DateTimeImmutable {
		return new DateTimeImmutable( $s, new DateTimeZone( 'Europe/Oslo' ) );
	}

	public function test_can_skip_before_cutoff() {
		$state = OFS_My_Account::state( $this->d( '2027-02-28 23:59' ), $this->d( '2027-03-15' ), null, $this->schedule() );
		$this->assertTrue( $state['can_skip'] );
		$this->assertFalse( $state['can_undo'] );
	}

	public function test_cannot_skip_from_cutoff() {
		$state = OFS_My_Account::state( $this->d( '2027-03-01 00:00' ), $this->d( '2027-03-15' ), null, $this->schedule() );
		$this->assertFalse( $state['can_skip'] );
	}

	public function test_only_one_skip_and_undo_until_cutoff_of_skipped_date() {
		$schedule = $this->schedule();
		$skipped  = $this->d( '2027-03-15' );
		$next     = $schedule->following_dispatch( $skipped );
		$this->assertSame( '2027-09-15', $next->format( 'Y-m-d' ) );

		$state = OFS_My_Account::state( $this->d( '2027-02-01' ), $next, $skipped, $schedule );
		$this->assertFalse( $state['can_skip'] );
		$this->assertTrue( $state['can_undo'] );

		$late = OFS_My_Account::state( $this->d( '2027-03-02' ), $next, $skipped, $schedule );
		$this->assertFalse( $late['can_undo'] );
	}
}
