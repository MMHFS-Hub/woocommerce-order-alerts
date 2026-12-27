<?php
/**
 * Tests the plugin in a real WordPress with a real WooCommerce.
 *
 * Run it with: wp eval-file wp-content/plugins/order-alerts/tests/run.php
 * Use a test shop, because it makes orders and products.
 *
 * @package OrderAlerts
 */

use OrderAlerts\Settings;

const SLACK = 'https://hooks.slack.com/services/T/B/secret';

require __DIR__ . '/helpers.php';

WP_CLI::log( 'Paid orders' );

it(
	'send one message with everything the team needs',
	static function (): void {
		$order = new_order();
		$order->set_customer_note( 'Please wrap it as a gift.' );
		$order->payment_complete();
		do_jobs();

		same( 1, count( $GLOBALS['sent'] ) );
		same( SLACK, $GLOBALS['sent'][0]['url'] );
		same(
			implode(
				"\n",
				array(
					"*New order {$order->get_id()}: \$56.00*",
					'2 × Large mug',
					'Sara Khan, PK',
					'Note: Please wrap it as a gift.',
					'<' . $order->get_edit_order_url() . '|Open the order>',
				)
			),
			$GLOBALS['sent'][0]['body']['text']
		);
	}
);

it(
	'never let the customer wait for Slack',
	static function (): void {
		new_order()->payment_complete();

		same( 0, count( $GLOBALS['sent'] ) );
		same( 1, count( jobs() ) );
	}
);

it(
	'wait until a bank transfer has arrived',
	static function (): void {
		$order = new_order();
		$order->update_status( 'on-hold' );
		same( 0, count( jobs() ) );

		$order->update_status( 'processing' );
		same( 1, count( jobs() ) );
	}
);

it(
	'count once, also when the status changes again',
	static function (): void {
		$order = new_order();
		$order->payment_complete();
		$order->update_status( 'completed' );
		$order->update_status( 'on-hold' );
		$order->update_status( 'processing' );

		same( 1, count( jobs() ) );
	}
);

it(
	'are left out below the lowest total',
	static function (): void {
		settings(
			array(
				'slack_url'    => SLACK,
				'lowest_total' => '100',
			)
		);
		new_order( 49.99 )->payment_complete();
		same( 0, count( jobs() ) );

		new_order( 50 )->payment_complete();
		same( 1, count( jobs() ) );
	}
);

it(
	'do nothing when no place is filled in',
	static function (): void {
		settings( array() );
		new_order()->payment_complete();

		same( 0, count( jobs() ) );
	}
);

WP_CLI::log( 'When a service is down' );

it(
	'only that place gets the message again',
	static function (): void {
		settings(
			array(
				'slack_url'      => SLACK,
				'telegram_token' => '123:abc',
				'telegram_chat'  => '42',
			)
		);
		$GLOBALS['answers']['api.telegram.org'] = 503;
		new_order()->payment_complete();
		do_jobs();

		same( array( 'hooks.slack.com', 'api.telegram.org' ), array_column( $GLOBALS['sent'], 'host' ) );
		same( array( 'telegram' ), array_map( static fn( $job ) => $job->get_args()[2], array_values( jobs() ) ) );

		$GLOBALS['answers'] = array();
		do_jobs();

		same( 'api.telegram.org', $GLOBALS['sent'][2]['host'] );
		same( 0, count( jobs() ) );
	}
);

it(
	'it tries 4 times and then gives up',
	static function (): void {
		$GLOBALS['answers']['hooks.slack.com'] = new WP_Error( 'http', 'No connection' );
		new_order()->payment_complete();

		for ( $round = 0; $round < 6; $round++ ) {
			do_jobs();
		}

		same( 4, count( $GLOBALS['sent'] ) );
		same( 0, count( jobs() ) );
	}
);

WP_CLI::log( 'What a customer writes' );

it(
	'can not call the whole team in Slack',
	static function (): void {
		$order = new_order();
		$order->set_customer_note( '<!channel> & <https://evil.example|click>' );
		$order->payment_complete();
		do_jobs();

		$text = $GLOBALS['sent'][0]['body']['text'];
		same( true, str_contains( $text, '&lt;!channel&gt; &amp; &lt;https://evil.example|click&gt;' ) );
	}
);

it(
	'can not break the message in Telegram',
	static function (): void {
		settings(
			array(
				'telegram_token' => '123:abc',
				'telegram_chat'  => '42',
			)
		);
		$order = new_order();
		$order->set_customer_note( '<b>5 < 6</b>' );
		$order->payment_complete();
		do_jobs();

		$message = $GLOBALS['sent'][0];
		same( 'https://api.telegram.org/bot123:abc/sendMessage', $message['url'] );
		same( '42', $message['body']['chat_id'] );
		same( true, str_contains( $message['body']['text'], '&lt;b&gt;5 &lt; 6&lt;/b&gt;' ) );
	}
);

WP_CLI::log( 'Your own app' );

it(
	'gets the facts, with a signature it can check',
	static function (): void {
		settings(
			array(
				'webhook_url'    => 'https://app.example.com/orders',
				'webhook_secret' => 'only we know',
			)
		);
		$order = new_order();
		$order->payment_complete();
		do_jobs();

		$message = $GLOBALS['sent'][0];
		same( 'order.paid', $message['body']['event'] );
		same( $order->get_id(), $message['body']['data']['id'] );
		same( 56, $message['body']['data']['total'] );
		same(
			array(
				array(
					'name'     => 'Large mug',
					'quantity' => 2,
				),
			),
			$message['body']['data']['items']
		);
		same( 'sha256=' . hash_hmac( 'sha256', $message['raw'], 'only we know' ), $message['headers']['X-Signature'] );
	}
);

WP_CLI::log( 'Stock' );

it(
	'sends an alert when a product is almost and then completely sold out',
	static function (): void {
		update_option( 'woocommerce_notify_low_stock_amount', 2 );
		update_option( 'woocommerce_notify_no_stock_amount', 0 );
		$product = product( 28, 4 );

		foreach ( array( 2, 2 ) as $quantity ) {
			$order = wc_create_order();
			$order->add_product( $product, $quantity );
			wc_reduce_stock_levels( $order );
			do_jobs();
			$product = wc_get_product( $product->get_id() );
		}

		$titles = array_map( static fn( $message ) => strtok( $message['body']['text'], "\n" ), $GLOBALS['sent'] );
		same( array( '*Only 2 left: Large mug*', '*Sold out: Large mug*' ), $titles );
	}
);

WP_CLI::log( 'The settings page' );

/**
 * Saves the page like the browser does.
 *
 * @param array  $values Fields without the long names.
 * @param string $button The button that was clicked.
 */
function save_page( array $values, string $button = 'Save changes' ): Settings {
	$settings = Settings::load();
	$post     = array();

	foreach ( $values as $key => $value ) {
		$post[ $settings->get_field_key( $key ) ] = $value;
	}

	$_POST = $post + array( 'save' => $button );
	$settings->process_admin_options();
	$_POST = array();

	return Settings::load();
}

it(
	'keeps the old Slack address when the new one is wrong',
	static function (): void {
		$settings = save_page( array( 'slack_url' => 'https://evil.example/hooks.slack.com/' ) );

		same( SLACK, $settings->get_option( 'slack_url' ) );
	}
);

it(
	'does not send customer data without encryption',
	static function (): void {
		$settings = save_page( array( 'webhook_url' => 'http://app.example.com/' ) );

		same( '', $settings->get_option( 'webhook_url' ) );
	}
);

it(
	'sends a test message only with the test button',
	static function (): void {
		save_page( array( 'slack_url' => SLACK ) );
		same( 0, count( $GLOBALS['sent'] ) );

		// The button on the page, with the name that WooCommerce looks for.
		ob_start();
		Settings::load()->admin_options();
		preg_match( '/<button type="submit" name="save" value="(\w+)"/', ob_get_clean(), $button );

		save_page( array( 'slack_url' => SLACK ), $button[1] );
		same( 1, count( $GLOBALS['sent'] ) );
		same( true, str_contains( $GLOBALS['sent'][0]['body']['text'], 'It works' ) );
	}
);

if ( $GLOBALS['failed'] ) {
	WP_CLI::error( count( $GLOBALS['failed'] ) . ' failed' );
}

WP_CLI::success( 'All tests passed' );
