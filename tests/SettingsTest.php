<?php
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase {

	public function test_join_month_day_pads_and_clamps() : void {
		$this->assertSame( '03-15', OFS_Settings::join_month_day( 3, 15 ) );
		$this->assertSame( '04-30', OFS_Settings::join_month_day( 4, 31 ) );
		$this->assertSame( '02-28', OFS_Settings::join_month_day( 2, 29 ) );
		$this->assertNull( OFS_Settings::join_month_day( 13, 1 ) );
		$this->assertNull( OFS_Settings::join_month_day( 0, 1 ) );
		$this->assertNull( OFS_Settings::join_month_day( 5, 0 ) );
	}

	public function test_split_month_day() : void {
		$this->assertSame( array( 9, 15 ), OFS_Settings::split_month_day( '09-15' ) );
		$this->assertNull( OFS_Settings::split_month_day( '02-29' ) );
		$this->assertNull( OFS_Settings::split_month_day( 'x' ) );
	}

	public function test_purchase_option_decision() : void {
		$this->assertSame( 'inherit', OFS_Purchase_Options::decide( true, true ) );
		$this->assertSame( 'inherit', OFS_Purchase_Options::decide( true, false ) );
		$this->assertSame( 'disable', OFS_Purchase_Options::decide( false, true ) );
		$this->assertNull( OFS_Purchase_Options::decide( false, false ) );
	}
}
