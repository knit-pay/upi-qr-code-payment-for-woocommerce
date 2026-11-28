<?php

/**
 * Checkout validation: the UPI address and handle fields.
 */
final class ValidateFieldsTest extends PHPUnit\Framework\TestCase {

	/** @var UPI_WC_Payment_Gateway */
	private $gateway;

	protected function setUp(): void {
		$this->gateway = upiwc_gateway();
		upiwc_set( $this->gateway, 'upi_address', 'show_handle' );
		upiwc_set( $this->gateway, 'require_upi', 'yes' );
		upiwc_clear_notices();
	}

	private function validate( array $post ): bool {
		$_POST = $post;
		upiwc_clear_notices();
		return $this->gateway->validate_fields();
	}

	public function test_accepts_a_normal_handle(): void {
		$this->assertTrue( $this->validate( array( 'customer_upiwc_address' => '9876543210', 'customer_upiwc_handle' => 'ybl' ) ) );
		$this->assertSame( array(), upiwc_notices() );
	}

	public function test_accepts_a_handle_with_a_leading_at(): void {
		$this->assertTrue( $this->validate( array( 'customer_upiwc_address' => '9876543210', 'customer_upiwc_handle' => '@ybl' ) ) );
		$this->assertSame( array(), upiwc_notices() );
	}

	public function test_rejects_the_xss_payload(): void {
		$payload = '< div/id="tagsdiv-post_tag">< /div>< div/class="tagsdiv"/id="x&quot;&gt;&lt;img/src=&quot;x&quot;/onerror=&quot;alert(document.domain)&quot;&gt;">< textarea/class="the-tags">a< /textarea>< ul/class="tagchecklist">< /ul>< /div>';

		$this->assertFalse( $this->validate( array( 'customer_upiwc_address' => '9876543210', 'customer_upiwc_handle' => $payload ) ) );
		$this->assertStringContainsString( 'UPI Handle', implode( ' ', upiwc_notices() ) );
	}

	public function test_rejects_an_at_inside_the_handle(): void {
		$this->assertFalse( $this->validate( array( 'customer_upiwc_address' => '9876543210', 'customer_upiwc_handle' => 'abc@def' ) ) );
	}

	public function test_rejects_a_double_at(): void {
		$this->assertFalse( $this->validate( array( 'customer_upiwc_address' => '9876543210', 'customer_upiwc_handle' => '@@ybl' ) ) );
	}

	public function test_rejects_whitespace_in_the_handle(): void {
		$this->assertFalse( $this->validate( array( 'customer_upiwc_address' => '9876543210', 'customer_upiwc_handle' => 'ok hdfc' ) ) );
	}

	public function test_requires_the_address(): void {
		$this->assertFalse( $this->validate( array( 'customer_upiwc_address' => '', 'customer_upiwc_handle' => 'ybl' ) ) );
		$this->assertStringContainsString( 'UPI Address', implode( ' ', upiwc_notices() ) );
	}

	public function test_requires_the_handle_when_the_field_is_shown(): void {
		$this->assertFalse( $this->validate( array( 'customer_upiwc_address' => '9876543210', 'customer_upiwc_handle' => '' ) ) );
		$this->assertStringContainsString( 'UPI Handle', implode( ' ', upiwc_notices() ) );
	}

	public function test_rejects_an_invalid_address(): void {
		$this->assertFalse( $this->validate( array( 'customer_upiwc_address' => 'bad address', 'customer_upiwc_handle' => 'ybl' ) ) );
		$this->assertStringContainsString( 'valid UPI Address', implode( ' ', upiwc_notices() ) );
	}

	public function test_show_mode_accepts_a_full_vpa(): void {
		upiwc_set( $this->gateway, 'upi_address', 'show' );

		$this->assertTrue( $this->validate( array( 'customer_upiwc_address' => '9876543210@yespop' ) ) );
	}

	public function test_show_mode_rejects_a_bare_handle(): void {
		upiwc_set( $this->gateway, 'upi_address', 'show' );

		$this->assertFalse( $this->validate( array( 'customer_upiwc_address' => 'yespop' ) ) );
	}
}
