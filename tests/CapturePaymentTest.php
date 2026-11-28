<?php

/**
 * Payment confirmation: every rejection path must leave the order untouched.
 */
final class CapturePaymentTest extends PHPUnit\Framework\TestCase {

	/** @var WC_Product_Simple */
	private $product;

	/** @var WC_Order[] */
	private $orders = array();

	protected function setUp(): void {
		$this->product = upiwc_make_product();
		$_GET          = array();
		$_POST         = array();
		$_FILES        = array();
		upiwc_clear_notices();
	}

	protected function tearDown(): void {
		foreach ( $this->orders as $order ) {
			$fresh = wc_get_order( $order->get_id() );
			if ( $fresh ) {
				$fresh->delete( true );
			}
		}
		$this->orders = array();

		if ( $this->product ) {
			$this->product->delete( true );
		}

		$_GET   = array();
		$_POST  = array();
		$_FILES = array();
	}

	private function gateway( array $props = array() ): UPI_WC_Payment_Gateway {
		$gateway = upiwc_gateway();

		$defaults = array(
			'transaction_id'    => 'show_require',
			'transaction_image' => 'hide',
			'payment_status'    => 'on-hold',
			'default_status'    => 'pending',
		);

		foreach ( array_merge( $defaults, $props ) as $key => $value ) {
			upiwc_set( $gateway, $key, $value );
		}

		return $gateway;
	}

	private function order( string $method = 'wc-upi' ): WC_Order {
		$order          = upiwc_make_order( $this->product, $method );
		$this->orders[] = $order;
		return $order;
	}

	/**
	 * Runs capture_payment() and returns the wp_die message, or null when it did not die.
	 */
	private function capture( UPI_WC_Payment_Gateway $gateway ): ?string {
		try {
			$gateway->capture_payment();
			return null;
		} catch ( UPIWC_Test_Die $die ) {
			return $die->getMessage();
		}
	}

	/**
	 * Runs tests/scripts/capture.php in its own process.
	 *
	 * @return array{0:int,1:string[]} Exit code and output.
	 */
	private function run_capture( string $mode, WC_Order $order, string $reference ): array {
		$command = escapeshellarg( PHP_BINARY )
			. ' -d extension_dir=' . escapeshellarg( ini_get( 'extension_dir' ) )
			. ' -d extension=mysqli'
			. ' -d memory_limit=1G'
			. ' ' . escapeshellarg( __DIR__ . '/scripts/capture.php' )
			. ' ' . escapeshellarg( $mode )
			. ' ' . (int) $order->get_id()
			. ' ' . escapeshellarg( $reference );

		$output = array();
		$code   = 0;
		exec( $command . ' 2>&1', $output, $code );

		return array( $code, $output );
	}

	private function assert_order_untouched( WC_Order $order, string $expected_status = 'pending' ): void {
		$fresh = wc_get_order( $order->get_id() );

		$this->assertSame( $expected_status, $fresh->get_status(), 'order status must not change' );
		$this->assertNotSame( 'yes', $fresh->get_meta( '_upiwc_order_paid' ), 'the paid flag must not be set' );
		$this->assertSame( '', (string) $fresh->get_transaction_id(), 'no transaction id must be stored' );
	}

	public function test_rejects_a_transaction_id_that_is_too_short(): void {
		$order = $this->order();
		upiwc_capture_request( $order, array( 'upiwc_transaction_id' => '12345' ) );

		$message = $this->capture( $this->gateway() );

		$this->assertStringContainsString( '12 digits', (string) $message );
		$this->assert_order_untouched( $order );
	}

	public function test_rejects_a_transaction_id_that_is_too_long(): void {
		$order = $this->order();
		upiwc_capture_request( $order, array( 'upiwc_transaction_id' => '1234567890123' ) );

		$message = $this->capture( $this->gateway() );

		$this->assertStringContainsString( '12 digits', (string) $message );
		$this->assert_order_untouched( $order );
	}

	public function test_rejects_an_order_placed_with_another_gateway(): void {
		$order = $this->order( 'cod' );
		upiwc_capture_request( $order, array( 'upiwc_transaction_id' => upiwc_unique_reference() ) );

		$message = $this->capture( $this->gateway() );

		$this->assertStringContainsString( 'not placed with this payment method', (string) $message );
		$this->assert_order_untouched( $order );
	}

	public function test_rejects_a_missing_required_screenshot(): void {
		$order = $this->order();
		upiwc_capture_request( $order, array( 'upiwc_transaction_id' => upiwc_unique_reference() ) );

		$message = $this->capture( $this->gateway( array( 'transaction_image' => 'show_require' ) ) );

		$this->assertStringContainsString( 'Screenshot is required', (string) $message );
		$this->assert_order_untouched( $order );
	}

	public function test_rejects_an_unreadable_screenshot_without_touching_the_order(): void {
		// Run out of process: on the old code this path reached the success `exit`,
		// which would kill the PHPUnit process instead of failing a test.
		$order     = $this->order();
		$reference = upiwc_unique_reference();

		list( $code, $output ) = $this->run_capture( 'bad-screenshot', $order, $reference );

		$this->assertNotSame( 0, $code, 'capture_payment() should stop on a bad upload: ' . implode( ' | ', $output ) );
		$this->assert_order_untouched( $order );
	}

	public function test_rejects_a_duplicate_transaction_id(): void {
		$other = $this->order();
		$other->set_transaction_id( 'ABCDEFGHIJKL' );
		$other->save();

		$order = $this->order();
		upiwc_capture_request( $order, array( 'upiwc_transaction_id' => 'ABCDEFGHIJKL' ) );

		$message = $this->capture( $this->gateway() );

		$this->assertStringContainsString( 'already used', (string) $message );
		$this->assert_order_untouched( $order );
	}

	public function test_rejects_a_wrong_order_key(): void {
		$order = $this->order();
		upiwc_capture_request( $order, array( 'upiwc_order_key' => 'wc_order_wrongwrong' ) );

		$message = $this->capture( $this->gateway() );

		$this->assertStringContainsString( 'Invalid order key', (string) $message );
		$this->assert_order_untouched( $order );
	}

	public function test_rejects_a_bad_nonce(): void {
		$order = $this->order();
		upiwc_capture_request( $order, array( 'upiwc_nonce' => 'deadbeef00' ) );

		$message = $this->capture( $this->gateway() );

		$this->assertStringContainsString( 'Security check failed', (string) $message );
		$this->assert_order_untouched( $order );
	}

	public function test_a_confirmed_order_is_moved_to_on_hold(): void {
		$order     = $this->order();
		$reference = upiwc_unique_reference();

		list( $code, $output ) = $this->run_capture( 'success', $order, $reference );

		$fresh = upiwc_fresh_order( $order->get_id() );

		$this->assertSame( 0, $code, 'subprocess output: ' . implode( ' | ', $output ) );
		$this->assertSame( 'on-hold', $fresh->get_status() );
		$this->assertSame( 'yes', $fresh->get_meta( '_upiwc_order_paid' ) );
		$this->assertSame( $reference, (string) $fresh->get_transaction_id() );
	}
}
