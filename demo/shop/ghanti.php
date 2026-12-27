<?php
/**
 * Plugin Name: Ghanti
 * Description: Connects the shop inside of the page with the phone and the bell beside it.
 *
 * Nothing leaves the browser: what the plugin wants to send to Slack or
 * Telegram is caught here and shown on the phone.
 *
 * @package Ghanti
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tells the page something.
 *
 * @param array $news Any data.
 */
function ghanti_tell( array $news ): void {
	if ( function_exists( 'post_message_to_js' ) ) {
		post_message_to_js( wp_json_encode( $news ) );
	}
}

// ------------------------------------------------ messages go to the phone

add_filter(
	'pre_http_request',
	static function ( $result, array $request, string $url ) {
		$host  = (string) wp_parse_url( $url, PHP_URL_HOST );
		$place = array(
			'hooks.slack.com'  => 'slack',
			'api.telegram.org' => 'telegram',
		)[ $host ] ?? null;

		$is_down = in_array( $place, (array) get_option( 'ghanti_down', array() ), true );

		if ( $place ) {
			ghanti_tell(
				array(
					'kind'  => $is_down ? 'refused' : 'arrived',
					'place' => $place,
					'text'  => json_decode( $request['body'], true )['text'] ?? '',
				)
			);
		}

		return array(
			'headers'  => array(),
			'body'     => $is_down ? 'Slack is down' : 'ok',
			'cookies'  => array(),
			'response' => array(
				'code'    => $is_down ? 503 : 200,
				'message' => '',
			),
		);
	},
	10,
	3
);

add_action(
	'woocommerce_order_status_changed',
	static function ( int $id, string $from, string $to ): void {
		if ( in_array( $to, wc_get_is_paid_statuses(), true ) ) {
			ghanti_tell( array( 'kind' => 'order' ) );
		}
	},
	20,
	3
);

// ----------------------------------------------------- the time in the shop

/** Seconds between the clock of the shop and the real one. */
function ghanti_shift(): int {
	return (int) get_option( 'ghanti_shift', 0 );
}

add_filter( 'order_alerts_now', static fn( int $now ) => $now + ghanti_shift() );

/**
 * Turns the clock forward to a time of the day.
 *
 * @param string $time For example "02:14".
 */
function ghanti_make_it( string $time ): void {
	$now  = OrderAlerts\Queue::now();
	$here = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( wp_timezone() );
	$then = $here->modify( $time );
	$then = $then <= $here ? $then->modify( '+1 day' ) : $then;

	update_option( 'ghanti_shift', ghanti_shift() + $then->getTimestamp() - $now );
}

/** Does the jobs that are due in the time of the shop. */
function ghanti_work(): void {
	do {
		$jobs = as_get_scheduled_actions(
			array(
				'group'        => 'order-alerts',
				'status'       => ActionScheduler_Store::STATUS_PENDING,
				'date'         => gmdate( 'Y-m-d H:i:s', OrderAlerts\Queue::now() ),
				'date_compare' => '<=',
				'per_page'     => 20,
			),
			'ids'
		);

		foreach ( $jobs as $id ) {
			ActionScheduler::runner()->process_action( $id );
		}
	} while ( $jobs );
}

/**
 * Lets somebody order something.
 *
 * @param array $what  Pieces by the name of the product.
 * @param array $who   First name, last name, country, email.
 * @param string $note What the customer writes.
 */
function ghanti_order( array $what, array $who, string $note = '' ): void {
	$order = wc_create_order();

	foreach ( $what as $slug => $count ) {
		$order->add_product( wc_get_product( get_page_by_path( $slug, OBJECT, 'product' ) ), $count );
	}

	list( $first, $last, $country, $email ) = $who;
	$order->set_address(
		array(
			'first_name' => $first,
			'last_name'  => $last,
			'country'    => $country,
			'email'      => $email,
		)
	);
	$order->set_payment_method( 'cod' );
	$order->set_customer_note( $note );
	$order->calculate_totals();
	$order->payment_complete();
}

// ------------------------------------------------------- a calm little shop

add_filter( 'pre_wp_mail', '__return_true' );
add_filter( 'show_admin_bar', '__return_false' );
add_filter( 'woocommerce_admin_disabled', '__return_true' );
add_filter( 'woocommerce_allow_marketplace_suggestions', '__return_false' );
add_filter( 'woocommerce_background_image_regeneration', '__return_false' );
add_filter( 'woocommerce_resize_images', '__return_false' );
add_filter( 'action_scheduler_allow_async_request_runner', '__return_false' );
add_filter( 'automatic_updater_disabled', '__return_true' );
add_filter( 'heartbeat_settings', static fn( $settings ) => array( 'interval' => 120 ) + $settings );

// The page around the shop comes from another address, and may show the admin.
add_action( 'admin_init', static fn() => remove_action( 'admin_init', 'send_frame_options_header' ), 1 );

// In the admin, only the page of the plugin is shown.
add_action(
	'admin_head',
	static function (): void {
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		echo '<style>
			html.wp-toolbar { padding-top: 0; }
			#wpadminbar, #adminmenumain, #wpfooter, .notice, .update-nag { display: none !important; }
			#wpcontent, #wpbody { margin: 0 !important; padding: 0 !important; }
			#wpbody-content { padding: 0 0 2rem; }
			.wrap { margin: 1.25rem 1.5rem; }
			.wrap > h1 { display: none; }
			.oa-tabs { display: none !important; }
		</style>';
	}
);
