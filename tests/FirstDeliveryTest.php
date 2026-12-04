<?php
use PHPUnit\Framework\TestCase;

class FirstDeliveryTest extends TestCase {

	public function test_only_a_subscription_can_wait() {
		$this->assertSame( 'no', OFS_First_Delivery::choice( true, 'no' ) );
		$this->assertSame( 'yes', OFS_First_Delivery::choice( false, 'no' ) );
		$this->assertSame( 'yes', OFS_First_Delivery::choice( true, 'yes' ) );
		$this->assertSame( 'yes', OFS_First_Delivery::choice( true, '' ) );
	}

	public function test_waiting_subscription_alone_is_fine() {
		$this->assertFalse( OFS_First_Delivery::has_conflict( array( array( 'wait' => true, 'ships' => true ) ) ) );
		$this->assertFalse(
			OFS_First_Delivery::has_conflict(
				array(
					array( 'wait' => true, 'ships' => true ),
					array( 'wait' => false, 'ships' => false ), // Virtual product.
				)
			)
		);
	}

	public function test_waiting_subscription_with_shipped_product_conflicts() {
		$this->assertTrue(
			OFS_First_Delivery::has_conflict(
				array(
					array( 'wait' => true, 'ships' => true ),
					array( 'wait' => false, 'ships' => true ),
				)
			)
		);
	}

	public function test_no_waiting_item_never_conflicts() {
		$this->assertFalse(
			OFS_First_Delivery::has_conflict(
				array(
					array( 'wait' => false, 'ships' => true ),
					array( 'wait' => false, 'ships' => true ),
				)
			)
		);
	}
}
