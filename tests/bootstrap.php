<?php
/**
 * PHPUnit bootstrap.
 *
 * Loads a real WordPress + WooCommerce install so the tests exercise the plugin
 * against the framework it actually runs on. It points at a Local by Flywheel
 * site; override with UPIWC_TEST_SITE.
 *
 * Safety: the tests create and delete real orders, so they refuse to run against
 * anything that does not look like a Local site unless UPIWC_ALLOW_NON_LOCAL=1.
 */

$site = getenv( 'UPIWC_TEST_SITE' );
if ( ! $site ) {
	$site = 'C:/Users/Gautam/Local Sites/wordpress-dev/app/public';
}
$site = rtrim( str_replace( '\\', '/', $site ), '/' );

if ( ! file_exists( $site . '/wp-load.php' ) ) {
	fwrite( STDERR, "UPIWC tests: wp-load.php not found at {$site}\nSet UPIWC_TEST_SITE to a WordPress root.\n" );
	exit( 1 );
}

if ( false === stripos( $site, 'local sites' ) && '1' !== getenv( 'UPIWC_ALLOW_NON_LOCAL' ) ) {
	fwrite( STDERR, "UPIWC tests: refusing to run against {$site}\nThese tests create and delete real orders and products.\nSet UPIWC_ALLOW_NON_LOCAL=1 if you really mean it.\n" );
	exit( 1 );
}

/**
 * Local serves MySQL on a per-site port; wp-config's "localhost" does not work
 * from the CLI on Windows. Read the port out of Local's sites.json.
 */
function upiwc_test_db_port( string $site ): string {
	$port = getenv( 'UPIWC_TEST_DB_PORT' );
	if ( $port ) {
		return (string) $port;
	}

	$sites_json = rtrim( str_replace( '\\', '/', (string) getenv( 'APPDATA' ) ), '/' ) . '/Local/sites.json';
	if ( ! is_readable( $sites_json ) ) {
		return '';
	}

	$data = json_decode( (string) file_get_contents( $sites_json ), true );
	if ( ! is_array( $data ) ) {
		return '';
	}

	// .../Local Sites/wordpress-dev/app/public  ->  wordpress-dev
	$wanted = strtolower( basename( dirname( dirname( $site ) ) ) );

	foreach ( $data as $entry ) {
		if ( ! is_array( $entry ) || empty( $entry['path'] ) ) {
			continue;
		}
		$name = strtolower( basename( str_replace( '\\', '/', (string) $entry['path'] ) ) );
		if ( $name === $wanted && ! empty( $entry['services']['mysql']['ports']['MYSQL'][0] ) ) {
			return (string) $entry['services']['mysql']['ports']['MYSQL'][0];
		}
	}

	return '';
}

$port = upiwc_test_db_port( $site );
if ( '' === $port ) {
	fwrite( STDERR, "UPIWC tests: could not work out the MySQL port for {$site}\nSet UPIWC_TEST_DB_PORT (see Local > site > Database).\n" );
	exit( 1 );
}

// wp-config.php connects to "localhost"; tell mysqli which port that means instead of
// redefining the constant (which would print a warning on every run).
ini_set( 'mysqli.default_port', $port );

require $site . '/wp-load.php';

if ( ! class_exists( 'WooCommerce' ) ) {
	fwrite( STDERR, "UPIWC tests: WooCommerce is not active on {$site}\n" );
	exit( 1 );
}

if ( ! class_exists( 'UPI_WC_Payment_Gateway' ) ) {
	fwrite( STDERR, "UPIWC tests: the UPI QR plugin is not active on {$site}\n" );
	exit( 1 );
}

/**
 * Minimal in-memory session so wc_add_notice()/wc_get_notices() work outside a browser.
 */
class UPIWC_Test_Session {
	private $data = array();

	public function get( $key, $default = null ) {
		return array_key_exists( $key, $this->data ) ? $this->data[ $key ] : $default;
	}

	public function set( $key, $value ) {
		$this->data[ $key ] = $value;
		return true;
	}

	public function has_session() {
		return true;
	}

	public function __get( $key ) {
		return null;
	}

	public function __call( $method, $args ) {
		return null;
	}
}

if ( ! WC()->session ) {
	WC()->session = new UPIWC_Test_Session();
}

/**
 * wp_die() would end the test run. Turn it into an exception so tests can assert
 * on the message and inspect the order afterwards.
 */
class UPIWC_Test_Die extends Exception {}

add_filter(
	'wp_die_handler',
	function () {
		return function ( $message ) {
			if ( is_wp_error( $message ) ) {
				$message = $message->get_error_message();
			}
			throw new UPIWC_Test_Die( (string) $message );
		};
	}
);

/**
 * Remove fixtures left behind by a crashed or timed-out run.
 *
 * Only touches orders and products created by these tests (marker: the test billing
 * email / product name) and older than 30 minutes, so an in-flight run is never hit.
 */
function upiwc_purge_stale_fixtures(): void {
	$cutoff = time() - 1800;

	$orders = wc_get_orders(
		array(
			'billing_email' => 'upiwc-test@example.com',
			'limit'         => 50,
			'status'        => 'any',
		)
	);
	foreach ( $orders as $order ) {
		$created = $order->get_date_created();
		if ( $created && $created->getTimestamp() < $cutoff ) {
			$order->delete( true );
		}
	}

	$products = wc_get_products(
		array(
			'limit' => 50,
			'name'  => 'UPIWC Test Product',
			'type'  => 'simple',
		)
	);
	foreach ( $products as $product ) {
		$created = $product->get_date_created();
		if ( $created && $created->getTimestamp() < $cutoff ) {
			$product->delete( true );
		}
	}
}

upiwc_purge_stale_fixtures();

require __DIR__ . '/helpers.php';
