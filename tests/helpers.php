<?php
/**
 * A few words to write tests with, and a shop to use them on.
 *
 * @package OrderAlerts
 */

/** Everything that the plugin sent, instead of sending it. */
$GLOBALS['sent'] = array();

/** What Slack and the others answer: a status, or an error. */
$GLOBALS['answers'] = array();

/** Names of the tests that failed. */
$GLOBALS['failed'] = array();

// The shop sends no emails while it is tested.
add_filter( 'pre_wp_mail', '__return_true' );

add_filter(
	'pre_http_request',
	static function ( $result, array $request, string $url ) {
		$host   = wp_parse_url( $url, PHP_URL_HOST );
		$answer = $GLOBALS['answers'][ $host ] ?? 200;

		$GLOBALS['sent'][] = array(
			'url'     => $url,
			'host'    => $host,
			'headers' => $request['headers'],
			'raw'     => $request['body'],
			'body'    => json_decode( $request['body'], true ),
		);

		return $answer instanceof WP_Error ? $answer : array(
			'headers'  => array(),
			'body'     => 'answer',
			'cookies'  => array(),
			'response' => array(
				'code'    => $answer,
				'message' => '',
			),
		);
	},
	10,
	3
);

/**
 * Runs one test in a clean shop.
 *
 * @param string   $name What should happen.
 * @param callable $test Throws an exception when it does not.
 */
function it( string $name, callable $test ): void {
	$GLOBALS['sent']    = array();
	$GLOBALS['answers'] = array();
	as_unschedule_all_actions( '', array(), 'order-alerts' );
	settings( array( 'slack_url' => SLACK ) );

	try {
		$test();
		WP_CLI::log( "  ✔ $name" );
	} catch ( Throwable $problem ) {
		$GLOBALS['failed'][] = $name;
		WP_CLI::log( "  ✖ $name\n    " . str_replace( "\n", "\n    ", $problem->getMessage() ) );
	}
}

/**
 * Stops the test when two values are not the same.
 *
 * @param mixed $expected What it should be.
 * @param mixed $actual   What it is.
 * @throws Exception When they differ.
 */
function same( $expected, $actual ): void {
	if ( $expected !== $actual ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- This is a test.
		throw new Exception( 'Expected ' . var_export( $expected, true ) . "\nbut got  " . var_export( $actual, true ) );
	}
}

/**
 * Fills in the settings of the plugin.
 *
 * @param array $values Only what differs from an empty page.
 */
function settings( array $values ): void {
	$switches = array(
		'orders' => 'yes',
		'stock'  => 'yes',
	);

	update_option( 'woocommerce_order_alerts_settings', $values + $switches );
}

/**
 * Makes an order that waits for the payment.
 *
 * @param float $price Price of the mug. The order has two of them.
 */
function new_order( float $price = 28 ): WC_Order {
	$order = wc_create_order();
	$order->add_product( product( $price ), 2 );
	$order->set_address(
		array(
			'first_name' => 'Sara',
			'last_name'  => 'Khan',
			'email'      => 'sara@example.com',
			'country'    => 'PK',
		)
	);
	$order->set_currency( 'USD' );
	$order->calculate_totals();
	$order->save();

	return $order;
}

/**
 * Makes a product.
 *
 * @param float    $price The price.
 * @param int|null $stock Pieces in stock, or null when nobody counts them.
 */
function product( float $price = 28, ?int $stock = null ): WC_Product {
	$product = new WC_Product_Simple();
	$product->set_name( 'Large mug' );
	$product->set_regular_price( (string) $price );
	$product->set_manage_stock( null !== $stock );
	$product->set_stock_quantity( $stock );
	$product->save();

	return $product;
}

/**
 * The jobs that wait, oldest first.
 *
 * @return array<int, ActionScheduler_Action>
 */
function jobs(): array {
	return as_get_scheduled_actions(
		array(
			'group'    => 'order-alerts',
			'status'   => ActionScheduler_Store::STATUS_PENDING,
			'per_page' => 50,
			'orderby'  => 'date',
		)
	);
}

/**
 * Does the jobs that wait, like WordPress does in the background.
 */
function do_jobs(): void {
	foreach ( array_keys( jobs() ) as $id ) {
		ActionScheduler::runner()->process_action( $id );
	}
}
