<?php

/**
 * Order placement: what process_payment() stores when the order is created.
 */
final class ProcessPaymentTest extends PHPUnit\Framework\TestCase {

	/** @var WC_Product_Simple */
	private $product;

	/** @var UPI_WC_Payment_Gateway */
	private $gateway;

	/** @var WC_Order[] */
	private $orders = array();

	protected function setUp(): void {
		$this->product = upiwc_make_product();
		$this->gateway = upiwc_gateway();
		upiwc_set( $this->gateway, 'email_enabled', 'no' );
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

		$_POST = array();
	}

	private function place_order( array $post ): WC_Order {
		$order           = upiwc_make_order( $this->product );
		$this->orders[]  = $order;
		$_POST           = $post;

		$result = $this->gateway->process_payment( $order->get_id() );

		$this->assertIsArray( $result );
		$this->assertSame( 'success', $result['result'] );

		return wc_get_order( $order->get_id() );
	}

	public function test_stores_the_upi_id_and_the_awaiting_note(): void {
		$order = $this->place_order(
			array(
				'customer_upiwc_address' => '9876543210',
				'customer_upiwc_handle'  => 'ybl',
			)
		);

		$this->assertSame( '9876543210@ybl', $order->get_meta( '_transaction_upi_id' ) );
		$this->assertSame( 'no', $order->get_meta( '_upiwc_order_paid' ) );
		$this->assertSame( 'pending', $order->get_status() );
		$this->assertStringContainsString( 'UPI ID: 9876543210@ybl', $this->notes( $order ) );
	}

	public function test_normalises_a_leading_at(): void {
		$order = $this->place_order(
			array(
				'customer_upiwc_address' => '9876543210',
				'customer_upiwc_handle'  => '@yespop',
			)
		);

		$this->assertSame( '9876543210@yespop', $order->get_meta( '_transaction_upi_id' ) );
	}

	public function test_strips_markup_from_a_crafted_handle(): void {
		$payload = '< div/id="tagsdiv-post_tag">< /div>< div/class="tagsdiv"/id="x&quot;&gt;&lt;img/src=&quot;x&quot;/onerror=&quot;alert(document.domain)&quot;&gt;">< textarea/class="the-tags">a< /textarea>< ul/class="tagchecklist">< /ul>< /div>';

		$order  = $this->place_order(
			array(
				'customer_upiwc_address' => '9876543210',
				'customer_upiwc_handle'  => $payload,
			)
		);

		$stored = (string) $order->get_meta( '_transaction_upi_id' );

		$this->assertStringNotContainsString( '<', $stored );
		$this->assertStringNotContainsString( '>', $stored );
		$this->assertStringNotContainsString( '"', $stored );
		$this->assertStringNotContainsString( '&', $stored );
		$this->assertMatchesRegularExpression( '/^[a-z0-9._@-]+$/i', $stored );
	}

	public function test_keeps_a_full_vpa_when_no_handle_is_sent(): void {
		$order = $this->place_order( array( 'customer_upiwc_address' => '9876543210@ybl' ) );

		$this->assertSame( '9876543210@ybl', $order->get_meta( '_transaction_upi_id' ) );
	}

	private function notes( WC_Order $order ): string {
		$notes = wc_get_order_notes( array( 'order_id' => $order->get_id() ) );
		$text  = array();
		foreach ( $notes as $note ) {
			$text[] = $note->content;
		}
		return implode( "\n", $text );
	}
}
