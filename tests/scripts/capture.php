<?php
/**
 * Runs capture_payment() in its own process.
 *
 * capture_payment() ends in wp_safe_redirect() + exit, which would kill the
 * PHPUnit process, so anything that could reach the success path runs here and
 * the parent test inspects the order afterwards.
 *
 * Usage: php capture.php <success|bad-screenshot> <order_id> <reference>
 */

require __DIR__ . '/../bootstrap.php';

$mode      = isset( $argv[1] ) ? (string) $argv[1] : 'success';
$order_id  = isset( $argv[2] ) ? (int) $argv[2] : 0;
$reference = isset( $argv[3] ) ? (string) $argv[3] : upiwc_unique_reference();

$order = $order_id ? wc_get_order( $order_id ) : false;

if ( ! $order ) {
	fwrite( STDERR, "order {$order_id} not found\n" );
	exit( 2 );
}

$gateway = upiwc_gateway();
upiwc_set( $gateway, 'transaction_id', 'show_require' );
upiwc_set( $gateway, 'payment_status', 'on-hold' );
upiwc_set( $gateway, 'default_status', 'pending' );

$files = array();

if ( 'bad-screenshot' === $mode ) {
	upiwc_set( $gateway, 'transaction_image', 'show_require' );
	$files = upiwc_fake_image_upload();
} else {
	upiwc_set( $gateway, 'transaction_image', 'hide' );
}

upiwc_capture_request( $order, array( 'upiwc_transaction_id' => $reference ), $files );

$gateway->capture_payment();

// capture_payment() always redirects and exits; getting here means it returned early.
fwrite( STDERR, "capture_payment() returned without redirecting\n" );
exit( 3 );
