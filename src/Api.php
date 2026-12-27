<?php
/**
 * What the settings page talks to.
 *
 * @package OrderAlerts
 */

namespace OrderAlerts;

defined( 'ABSPATH' ) || exit;

/**
 * A few addresses under /wp-json/order-alerts/v1, only for people who manage the shop.
 */
final class Api {

	private const SPACE = 'order-alerts/v1';

	/** So many past orders are used to try a rule. */
	private const PAST = 50;

	/**
	 * Creates the object.
	 *
	 * @param Queue $queue Sends an alert again.
	 */
	public function __construct( private readonly Queue $queue ) {}

	/**
	 * Adds the addresses.
	 */
	public function register(): void {
		add_action(
			'rest_api_init',
			function (): void {
				$this->route( 'GET', '/state', fn() => $this->state() );
				$this->route( 'POST', '/rules', array( $this, 'save_rules' ) );
				$this->route( 'POST', '/places', array( $this, 'save_places' ) );
				$this->route( 'POST', '/try', array( $this, 'try_rule' ) );
				$this->route( 'POST', '/test/(?P<place>\w+)', array( $this, 'test_place' ) );
				$this->route( 'POST', '/letters/(?P<id>\d+)/again', array( $this, 'send_again' ) );
			}
		);
	}

	/**
	 * Adds one address.
	 *
	 * @param string   $method GET or POST.
	 * @param string   $path   The path.
	 * @param callable $answer Makes the answer.
	 */
	private function route( string $method, string $path, callable $answer ): void {
		register_rest_route(
			self::SPACE,
			$path,
			array(
				'methods'             => $method,
				'callback'            => $answer,
				'permission_callback' => static fn() => current_user_can( 'manage_woocommerce' ),
			)
		);
	}

	/**
	 * Everything that the page shows.
	 */
	public function state(): array {
		$rules = Rules::load();
		$names = array_column( $rules, 'name', 'id' );

		return array(
			'rules'   => array_map( 'get_object_vars', $rules ),
			'places'  => Settings::load()->for_browser(),
			'ready'   => array_keys( array_filter( Settings::load()->channels(), static fn( $channel ) => $channel->is_ready() ) ),
			'letters' => array_map(
				fn( object $letter ) => array(
					'id'      => (int) $letter->id,
					'made'    => (int) $letter->made,
					'due'     => (int) $letter->due,
					'place'   => $letter->place,
					'rule'    => $names[ $letter->rule ] ?? '',
					'state'   => 'waits' === $letter->state && $letter->is_night ? 'sleeps' : $letter->state,
					'tries'   => (int) $letter->tries,
					'title'   => $letter->title ? $letter->title : ( $this->queue->read( $letter )?->title ?? '' ),
					'problem' => $letter->problem,
				),
				( new Letters() )->newest( 50 )
			),
		);
	}

	/**
	 * Saves the rules.
	 *
	 * @param \WP_REST_Request $request With "rules".
	 */
	public function save_rules( \WP_REST_Request $request ): array {
		Rules::save( (array) $request['rules'] );

		return $this->state();
	}

	/**
	 * Saves the places and the night.
	 *
	 * @param \WP_REST_Request $request With the fields that have changed.
	 */
	public function save_places( \WP_REST_Request $request ): array|\WP_Error {
		try {
			Settings::save( $request->get_json_params() );
		} catch ( \InvalidArgumentException $problem ) {
			return new \WP_Error( 'wrong', $problem->getMessage(), array( 'status' => 400 ) );
		}

		return $this->state();
	}

	/**
	 * Tries a rule that is not saved yet with the past orders of this shop.
	 *
	 * @param \WP_REST_Request $request With "rule".
	 */
	public function try_rule( \WP_REST_Request $request ): array {
		$rule = Rules::read( (array) $request['rule'] );

		if ( 'stock' === $rule->event ) {
			$products = wc_get_products(
				array(
					'limit'   => 1,
					'orderby' => 'date',
				)
			);

			return array(
				'checked' => 0,
				'rings'   => 0,
				'message' => $products ? self::shown( Message::for_stock( $products[0], $rule ) ) : null,
			);
		}

		$orders = wc_get_orders(
			array(
				'limit'   => self::PAST,
				// In a sale, many orders have the same second. Their numbers still differ.
				'orderby' => 'ID',
				'order'   => 'DESC',
				'type'    => 'shop_order',
				'status'  => 'paid' === $rule->event ? wc_get_is_paid_statuses() : array_keys( wc_get_order_statuses() ),
			)
		);
		$fit    = array_values( array_filter( $orders, array( $rule, 'fits' ) ) );
		$order  = $fit[0] ?? $orders[0] ?? null;

		return array(
			'checked' => 'paid' === $rule->event ? count( $orders ) : 0,
			'rings'   => count( $fit ),
			'message' => $order ? self::shown( Message::for_order( $order, $rule ) ) : null,
		);
	}

	/**
	 * Sends a test message to one place.
	 *
	 * @param \WP_REST_Request $request With "place".
	 */
	public function test_place( \WP_REST_Request $request ): array|\WP_Error {
		$channel = Settings::load()->channels()[ $request['place'] ] ?? null;

		if ( ! $channel?->is_ready() ) {
			return new \WP_Error( 'empty', __( 'Fill in the fields and save them first.', 'order-alerts' ), array( 'status' => 400 ) );
		}

		try {
			$channel->send( Message::for_test() );
		} catch ( \RuntimeException $problem ) {
			return new \WP_Error( 'refused', $problem->getMessage(), array( 'status' => 502 ) );
		}

		return array( 'ok' => true );
	}

	/**
	 * Sends an alert again.
	 *
	 * @param \WP_REST_Request $request With "id".
	 */
	public function send_again( \WP_REST_Request $request ): array {
		$this->queue->again( (int) $request['id'] );

		return $this->state();
	}

	/**
	 * A message for the browser.
	 *
	 * @param Message $message The message.
	 */
	private static function shown( Message $message ): array {
		return array(
			'title' => $message->title,
			'lines' => $message->lines,
			'link'  => $message->link,
		);
	}
}
