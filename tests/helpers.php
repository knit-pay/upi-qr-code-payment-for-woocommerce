<?php
/**
 * Test helpers: fixtures, reflection access to gateway settings, request setup.
 */

/**
 * A fresh gateway instance (settings read from the store options).
 */
function upiwc_gateway(): UPI_WC_Payment_Gateway {
	return new UPI_WC_Payment_Gateway();
}

/**
 * Set a protected/private property without touching the stored options.
 */
function upiwc_set( $object, string $property, $value ): void {
	$ref = new ReflectionObject( $object );
	while ( $ref && ! $ref->hasProperty( $property ) ) {
		$ref = $ref->getParentClass();
	}
	if ( ! $ref ) {
		throw new RuntimeException( "Property {$property} not found" );
	}
	$prop = $ref->getProperty( $property );
	$prop->setAccessible( true );
	$prop->setValue( $object, $value );
}

function upiwc_get( $object, string $property ) {
	$ref = new ReflectionObject( $object );
	while ( $ref && ! $ref->hasProperty( $property ) ) {
		$ref = $ref->getParentClass();
	}
	if ( ! $ref ) {
		throw new RuntimeException( "Property {$property} not found" );
	}
	$prop = $ref->getProperty( $property );
	$prop->setAccessible( true );
	return $prop->getValue( $object );
}

/**
 * Simple product with stock management off, so tests never move stock.
 */
function upiwc_make_product( string $price = '10' ): WC_Product_Simple {
	$product = new WC_Product_Simple();
	$product->set_name( 'UPIWC Test Product' );
	$product->set_status( 'publish' );
	$product->set_regular_price( $price );
	$product->set_price( $price );
	$product->set_manage_stock( false );
	$product->set_virtual( true );
	$product->save();
	return $product;
}

/**
 * An order that needs payment, placed with the given payment method.
 */
function upiwc_make_order( WC_Product $product, string $method = 'wc-upi', string $status = 'pending' ): WC_Order {
	$order = wc_create_order();
	$order->add_product( $product, 1 );
	$order->set_payment_method( $method );
	$order->set_billing_first_name( 'UPIWC' );
	$order->set_billing_last_name( 'Test' );
	$order->set_billing_email( 'upiwc-test@example.com' );
	$order->calculate_totals();
	$order->update_status( $status );
	$order->save();
	return $order;
}

/**
 * Populate the superglobals capture_payment() reads.
 */
function upiwc_capture_request( WC_Order $order, array $post = array(), array $files = array() ): void {
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_GET['wc-api']            = 'upiwc-payment';

	$_POST = array_merge(
		array(
			'upiwc_order_id'  => $order->get_id(),
			'upiwc_order_key' => $order->get_order_key(),
			'upiwc_nonce'     => wp_create_nonce( 'upiwc_' . $order->get_order_key() ),
		),
		$post
	);

	$_FILES = $files;
}

/**
 * A fake upload that fails content sniffing (text content with an image name).
 */
function upiwc_fake_image_upload( string $name = 'shot.png' ): array {
	$path = tempnam( sys_get_temp_dir(), 'upiwc' );
	file_put_contents( $path, 'this is definitely not an image' );

	return array(
		'upiwc_file' => array(
			'name'     => $name,
			'type'     => 'image/png',
			'tmp_name' => $path,
			'error'    => 0,
			'size'     => filesize( $path ),
		),
	);
}

/**
 * Read an order after another process changed it.
 *
 * WooCommerce/WP caches order data in several places (OrderCache, the HPOS datastore and
 * the object cache), and clearing them individually still returned the pre-change copy in
 * testing. These are throwaway test processes, so flushing the cache outright is the
 * reliable way to see what the other process actually wrote.
 */
function upiwc_fresh_order( int $order_id ): WC_Order {
	wp_cache_flush();

	return wc_get_order( $order_id );
}

/**
 * A transaction reference that cannot collide with orders already in the database.
 */
function upiwc_unique_reference(): string {
	return (string) random_int( 100000000000, 999999999999 );
}

function upiwc_clear_notices(): void {
	WC()->session->set( 'wc_notices', array() );
}

function upiwc_notices( string $type = 'error' ): array {
	$all = WC()->session->get( 'wc_notices', array() );
	if ( empty( $all[ $type ] ) ) {
		return array();
	}
	return array_map(
		function ( $notice ) {
			return is_array( $notice ) ? ( $notice['notice'] ?? '' ) : (string) $notice;
		},
		$all[ $type ]
	);
}
