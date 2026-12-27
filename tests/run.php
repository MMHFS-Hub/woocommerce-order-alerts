<?php
/**
 * Tests the plugin in a real WordPress with a real WooCommerce.
 *
 * Run it with: wp eval-file wp-content/plugins/order-alerts/tests/run.php
 * Use a test shop, because it makes orders and products.
 *
 * @package OrderAlerts
 */

use OrderAlerts\Letters;
use OrderAlerts\Message;
use OrderAlerts\Rules;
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
					'Sara Khan, Pakistan',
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
	'do nothing when no place is filled in',
	static function (): void {
		places( array() );
		new_order()->payment_complete();

		same( 0, count( jobs() ) );
	}
);

it(
	'come together when many arrive in one minute',
	static function (): void {
		$first = new_order();
		$first->payment_complete();
		do_jobs();

		for ( $number = 0; $number < 12; $number++ ) {
			new_order( 10 )->payment_complete();
		}

		same( 1, count( jobs() ) );
		do_jobs();

		same( array( "New order {$first->get_id()}: \$56.00", '12 orders, $240.00' ), titles() );
		same( 1 + 8 + 1 + 1, count( explode( "\n", $GLOBALS['sent'][1]['body']['text'] ) ) );
		same( true, str_contains( $GLOBALS['sent'][1]['body']['text'], 'and 4 more' ) );
	}
);

WP_CLI::log( 'Rules' );

/**
 * Which of these orders ring?
 *
 * @param array      $when   Conditions of the rule.
 * @param WC_Order[] $orders The orders.
 */
function ringing( array $when, array $orders ): array {
	rules( array( 'when' => $when ) );
	$rule = Rules::load()[0];

	return array_map( array( $rule, 'fits' ), $orders );
}

it(
	'know the total',
	static function (): void {
		same( array( false, true ), ringing( array( when( 'total', 'yes', 100 ) ), array( new_order( 49.99 ), new_order( 50 ) ) ) );
	}
);

it(
	'know the country',
	static function (): void {
		$orders = array( new_order( 28, 'PK' ), new_order( 28, 'AE' ) );

		same( array( false, true ), ringing( array( when( 'country', 'yes', array( 'AE', 'SA' ) ) ), $orders ) );
		same( array( true, false ), ringing( array( when( 'country', 'not', array( 'AE', 'SA' ) ) ), $orders ) );
	}
);

it(
	'know a new customer from an old one',
	static function (): void {
		$mail  = wp_generate_uuid4() . '@example.com';
		$first = new_order( 28, 'PK', $mail );
		same( array( true ), ringing( array( when( 'customer' ) ), array( $first ) ) );

		// An order that was never paid does not make an old customer.
		$second = new_order( 28, 'PK', $mail );
		same( array( true ), ringing( array( when( 'customer' ) ), array( $second ) ) );

		$first->payment_complete();
		same( array( false ), ringing( array( when( 'customer' ) ), array( $second ) ) );
	}
);

it(
	'know the category, also of a product that is deeper inside',
	static function (): void {
		$parent  = wp_insert_term( 'Kitchen ' . wp_generate_uuid4(), 'product_cat' )['term_id'];
		$child   = wp_insert_term( 'Mugs ' . wp_generate_uuid4(), 'product_cat', array( 'parent' => $parent ) )['term_id'];
		$product = product();
		$product->set_category_ids( array( $child ) );
		$product->save();

		$order = wc_create_order();
		$order->add_product( $product );

		same( array( true, false ), ringing( array( when( 'category', 'yes', array( $parent ) ) ), array( $order, new_order() ) ) );
	}
);

it(
	'ring only when all conditions fit',
	static function (): void {
		$when = array( when( 'total', 'yes', 100 ), when( 'country', 'yes', array( 'AE' ) ), when( 'note' ) );
		$note = new_order( 60, 'AE' );
		$note->set_customer_note( 'A gift, please.' );

		same( array( true, false, false ), ringing( $when, array( $note, new_order( 60, 'AE' ), new_order( 60 ) ) ) );
	}
);

it(
	'send each order to the right place, in its own words',
	static function (): void {
		places(
			array(
				'slack_url'      => SLACK,
				'telegram_token' => '123:abc',
				'telegram_chat'  => '42',
			)
		);
		rules(
			array(),
			array(
				'when'   => array( when( 'total', 'yes', 500 ) ),
				'places' => array( 'telegram' ),
				'words'  => "Call {customer} today!\n{total} from {country}",
			)
		);
		new_order()->payment_complete();
		new_order( 250 )->payment_complete();
		do_jobs();

		$telegram = array_values( array_filter( $GLOBALS['sent'], static fn( $one ) => 'api.telegram.org' === $one['host'] ) );
		same( 2, count( $GLOBALS['sent'] ) );
		same( '<b>Call Sara Khan today!</b>', strtok( $telegram[0]['body']['text'], "\n" ) );
		same( '$500.00 from Pakistan', strtok( "\n" ) );
	}
);

it(
	'also hear about failed and lost orders',
	static function (): void {
		rules( array( 'event' => 'failed' ), array( 'event' => 'lost' ) );
		$order = new_order();
		$order->update_status( 'failed' );
		do_jobs();
		$order->payment_complete();
		$order->update_status( 'refunded' );
		do_jobs();

		same(
			array(
				"The payment failed, order {$order->get_id()}: \$56.00",
				"Order {$order->get_id()} is refunded: \$56.00",
			),
			titles()
		);
	}
);

it(
	'take over the settings of version 1',
	static function (): void {
		places(
			array(
				'slack_url'    => SLACK,
				'stock'        => 'no',
				'lowest_total' => '100',
			)
		);
		new_order( 49.99 )->payment_complete();
		same( 0, count( jobs() ) );

		$before = new_order( 50 );
		$before->update_meta_data( '_order_alert_sent', '2026-12-01' );
		$before->payment_complete();
		same( 0, count( jobs() ) );

		new_order( 50 )->payment_complete();
		same( 1, count( jobs() ) );
		same( false, Rules::load()[1]->is_on );
	}
);

it(
	'forget what makes no sense',
	static function (): void {
		Rules::save(
			array(
				'nonsense',
				array(
					'id'     => '../../secret',
					'name'   => '<script>alert(1)</script>Big',
					'event'  => 'moon',
					'when'   => array( when( 'total', 'yes', '-5' ), when( 'colour' ), when( 'country' ), 'what?' ),
					'places' => array( 'slack', 'pigeon' ),
				),
			)
		);
		$rule = Rules::load()[1];

		same( 1, preg_match( '/^\w{8}$/', $rule->id ) );
		same( 'Big', $rule->name );
		same( 'paid', $rule->event );
		same( array( when( 'total', 'yes', 0.0 ) ), $rule->when );
		same( array( 'slack' ), $rule->places );
	}
);

WP_CLI::log( 'Words' );

it(
	'leave out what is not known',
	static function (): void {
		$facts = array(
			'customer' => '',
			'country'  => 'Pakistan',
			'note'     => '',
			'total'    => '$56.00',
		);

		same( array( 'Pakistan' ), Message::fill( "{customer}, {country}\nNote: {note}", $facts ) );
		same( array( 'Paid: $56.00', 'Thank you' ), Message::fill( "Paid: {total}{note}\n\nThank you", $facts ) );
		same( array( '{moon} is not a fact' ), Message::fill( '{moon} is not a fact', $facts ) );
	}
);

it(
	'are never read twice',
	static function (): void {
		$facts = array(
			'customer' => '{email}',
			'email'    => 'secret@example.com',
		);

		same( array( 'From {email}' ), Message::fill( 'From {customer}', $facts ) );
	}
);

WP_CLI::log( 'At night' );

/** The team sleeps from 22:00 to 07:00. */
const NIGHT = array(
	'slack_url'  => SLACK,
	'night_from' => '22:00',
	'night_to'   => '07:00',
);

/**
 * Sets the clock of the shop.
 *
 * @param string $time For example "2027-01-05 23:30", in the time zone of the shop.
 */
function it_is( string $time ): void {
	$GLOBALS['now'] = ( new DateTimeImmutable( $time, wp_timezone() ) )->getTimestamp();
}

it(
	'orders wait, and come as one message in the morning',
	static function (): void {
		update_option( 'timezone_string', 'Asia/Karachi' );
		places( NIGHT );

		it_is( '2027-01-05 23:30' );
		new_order( 10 )->payment_complete();
		it_is( '2027-01-06 06:59' );
		new_order( 20 )->payment_complete();

		same( 1, count( jobs() ) );
		same( '2027-01-06 07:00', wp_date( 'Y-m-d H:i', array_values( jobs() )[0]->get_schedule()->get_date()->getTimestamp() ) );

		do_jobs();
		same( array( 'While you slept: 2 orders, $60.00' ), titles() );

		it_is( '2027-01-06 07:01' );
		new_order()->payment_complete();
		same( '2027-01-06 07:01', wp_date( 'Y-m-d H:i', array_values( jobs() )[0]->get_schedule()->get_date()->getTimestamp() ) );
	}
);

it(
	'a rule can ring all the same',
	static function (): void {
		places( NIGHT );
		rules(
			array(),
			array(
				'when'    => array( when( 'total', 'yes', 500 ) ),
				'is_loud' => true,
			)
		);
		it_is( '2027-01-06 02:00' );
		new_order( 250 )->payment_complete();
		$job = array_key_first( jobs() );
		ActionScheduler::runner()->process_action( $job );

		same( 1, count( $GLOBALS['sent'] ) );
		same( 1, count( jobs() ) );
	}
);

it(
	'the clock change in spring is no problem',
	static function (): void {
		update_option( 'timezone_string', 'Europe/Berlin' );
		places( array( 'night_to' => '02:30' ) + NIGHT );
		$settings = Settings::load();

		it_is( '2027-03-27 23:00' );
		$end = $settings->end_of_night( $GLOBALS['now'] );
		same( '03:30', wp_date( 'H:i', $end ) );
		same( null, $settings->end_of_night( $end ) );
		update_option( 'timezone_string', 'Asia/Karachi' );
	}
);

WP_CLI::log( 'When a service is down' );

it(
	'only that place gets the message again',
	static function (): void {
		places(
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
		same( array( array( 'telegram' ) ), array_map( static fn( $job ) => $job->get_args(), array_values( jobs() ) ) );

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

		$letter = ( new Letters() )->newest( 1 )[0];
		same( array( 'lost', 'No connection' ), array( $letter->state, $letter->problem ) );
	}
);

it(
	'everything that waits arrives as one message',
	static function (): void {
		$GLOBALS['answers']['hooks.slack.com'] = 500;
		new_order( 10 )->payment_complete();
		do_jobs();
		new_order( 20 )->payment_complete();
		$GLOBALS['answers'] = array();
		do_jobs();

		same( '2 orders, $60.00', titles()[1] );
		same( 2, count( $GLOBALS['sent'] ) );
	}
);

it(
	'a new order does not use up the tries of the others',
	static function (): void {
		$GLOBALS['answers']['hooks.slack.com'] = 500;

		for ( $number = 0; $number < 6; $number++ ) {
			new_order()->payment_complete();
			ActionScheduler::runner()->process_action( array_key_first( jobs() ) );
		}

		same( array( 'waits' ), array_values( array_unique( array_column( ( new Letters() )->newest( 6 ), 'state' ) ) ) );
		same( array( '1' ), array_values( array_unique( array_map( 'strval', array_column( ( new Letters() )->newest( 6 ), 'tries' ) ) ) ) );
	}
);

it(
	'nothing is lost when the server stops in the middle',
	static function (): void {
		$letters = new Letters();
		new_order()->payment_complete();
		$GLOBALS['now'] = time() + 1;

		// Somebody else took the line and never came back.
		same( 1, count( $letters->take( 'slack' ) ) );
		same( 0, count( $letters->take( 'slack' ) ) );

		$GLOBALS['now'] += 601;
		same( 1, count( $letters->take( 'slack' ) ) );
	}
);

it(
	'the owner can send an alert again',
	static function (): void {
		new_order()->payment_complete();
		do_jobs();
		$id = ( new Letters() )->newest( 1 )[0]->id;

		wp_set_current_user( 1 );
		$answer = rest_do_request( new WP_REST_Request( 'POST', "/order-alerts/v1/letters/$id/again" ) );
		same( 'waits', $answer->get_data()['letters'][0]['state'] );
		do_jobs();

		same( 2, count( $GLOBALS['sent'] ) );
		same( titles()[0], titles()[1] );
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
		places(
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
		places(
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
 * Asks the shop like the page does.
 *
 * @param string $method GET or POST.
 * @param string $path   The end of the address.
 * @param array  $body   What to send.
 */
function ask( string $method, string $path, array $body = array() ): WP_REST_Response {
	$request = new WP_REST_Request( $method, '/order-alerts/v1' . $path );
	$request->set_header( 'content-type', 'application/json' );
	$request->set_body( wp_json_encode( $body ) );

	return rest_do_request( $request );
}

it(
	'is closed for customers',
	static function (): void {
		wp_set_current_user( 0 );

		foreach ( array( 'GET /state', 'POST /rules', 'POST /places', 'POST /try', 'POST /test/slack', 'POST /letters/1/again' ) as $door ) {
			same( 401, ask( ...explode( ' ', $door ) )->get_status() );
		}

		wp_set_current_user( 1 );
	}
);

it(
	'never shows a secret again',
	static function (): void {
		places(
			array(
				'slack_url'      => SLACK,
				'webhook_secret' => 'only we know',
			)
		);
		$text = wp_json_encode( ask( 'GET', '/state' )->get_data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		same( false, str_contains( $text, 'services/T/B' ) || str_contains( $text, 'only we' ) );
		same( true, str_contains( $text, '•••• cret' ) );
	}
);

it(
	'keeps the old Slack address when the new one is wrong',
	static function (): void {
		$answer = ask( 'POST', '/places', array( 'slack_url' => 'https://evil.example/hooks.slack.com/' ) );

		same( 400, $answer->get_status() );
		same( SLACK, Settings::load()->get( 'slack_url' ) );
	}
);

it(
	'does not send customer data without encryption',
	static function (): void {
		ask( 'POST', '/places', array( 'webhook_url' => 'http://app.example.com/' ) );

		same( '', Settings::load()->get( 'webhook_url' ) );
	}
);

it(
	'tries a rule with the orders of the past',
	static function (): void {
		// Fifty orders, and three of them are big.
		for ( $number = 0; $number < 50; $number++ ) {
			new_order( $number < 3 ? 200 : 10 )->payment_complete();
		}

		$rule   = array(
			'event' => 'paid',
			'when'  => array( when( 'total', 'yes', 300 ) ),
			'words' => 'Big one: {total}',
		);
		$answer = ask( 'POST', '/try', array( 'rule' => $rule ) )->get_data();

		same( array( 50, 3, 'Big one: $400.00' ), array( $answer['checked'], $answer['rings'], $answer['message']['title'] ) );
	}
);

it(
	'sends a test message, or says why it can not',
	static function (): void {
		same( 200, ask( 'POST', '/test/slack' )->get_status() );
		same( true, str_starts_with( titles()[0], 'It works' ) );

		$GLOBALS['answers']['hooks.slack.com'] = 404;
		same( 'Status 404: answer', ask( 'POST', '/test/slack' )->get_data()['message'] );
		same( 400, ask( 'POST', '/test/telegram' )->get_status() );
	}
);

if ( $GLOBALS['failed'] ) {
	WP_CLI::error( count( $GLOBALS['failed'] ) . ' failed' );
}

WP_CLI::success( 'All tests passed' );
