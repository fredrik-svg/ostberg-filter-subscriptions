<?php
use PHPUnit\Framework\TestCase;

class PaymentInfoTest extends TestCase {

	private function d( string $s ) : DateTimeImmutable {
		return new DateTimeImmutable( $s, new DateTimeZone( 'Europe/Oslo' ) );
	}

	public function test_kustom_name_when_shipped_now() {
		$this->assertSame(
			'Filtersett HERU (subscription, next charge 10.03.2027)',
			OFS_Payment_Info::kustom_name( 'Filtersett HERU', false, $this->d( '2027-03-10' ), $this->d( '2027-03-15' ) )
		);
	}

	public function test_kustom_name_when_waiting() {
		$this->assertSame(
			'Filtersett HERU (subscription, first delivery 15.03.2027, charged 10.03.2027)',
			OFS_Payment_Info::kustom_name( 'Filtersett HERU', true, $this->d( '2027-03-10' ), $this->d( '2027-03-15' ) )
		);
	}

	public function test_kustom_name_is_capped() {
		$name = OFS_Payment_Info::kustom_name( str_repeat( 'x', 300 ), false, $this->d( '2027-03-10' ), $this->d( '2027-03-15' ) );
		$this->assertSame( 255, mb_strlen( $name ) );
	}

	public function test_norwegian_period_wording_reads_naturally() {
		$texts  = OFS_Payment_Info::WCS_TEXTS['nb_NO'];
		$period = sprintf( $texts[ "plural:Subscription billing period.\x04month|%s months" ][1], 6 );
		$price  = sprintf( $texts['plural:%1$s / %2$s|%1$s every %2$s'][1], '1080 kr', $period );
		$this->assertSame( '1080 kr hver 6. måned', $price );
	}

	public function test_every_locale_has_the_same_keys() {
		$this->assertSame( array_keys( OFS_Payment_Info::WCS_TEXTS['nb_NO'] ), array_keys( OFS_Payment_Info::WCS_TEXTS['sv_SE'] ) );
	}
}
