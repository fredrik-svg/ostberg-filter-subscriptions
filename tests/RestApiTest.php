<?php
use PHPUnit\Framework\TestCase;

class RestApiTest extends TestCase {

	public function test_matching_key() {
		$this->assertTrue( OFS_Rest_Api::key_matches( 'abc123', 'abc123' ) );
	}

	public function test_wrong_or_missing_key() {
		$this->assertFalse( OFS_Rest_Api::key_matches( 'abc123', 'abc124' ) );
		$this->assertFalse( OFS_Rest_Api::key_matches( 'abc123', null ) );
		$this->assertFalse( OFS_Rest_Api::key_matches( 'abc123', '' ) );
	}

	public function test_unconfigured_key_never_matches() {
		$this->assertFalse( OFS_Rest_Api::key_matches( '', '' ) );
		$this->assertFalse( OFS_Rest_Api::key_matches( '', 'anything' ) );
	}
}
