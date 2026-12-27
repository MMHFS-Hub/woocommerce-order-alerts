<?php
/**
 * Sends alerts in the background.
 *
 * @package OrderAlerts
 */

namespace OrderAlerts;

defined( 'ABSPATH' ) || exit;

/**
 * The customer never waits for Slack: an alert is a job of the Action Scheduler
 * that comes with WooCommerce. Every place has its own jobs, so a problem with
 * one of them does not repeat the message in the others.
 */
final class Queue {

	private const HOOK  = 'order_alerts_deliver';
	private const GROUP = 'order-alerts';

	/** Minutes to wait before the next try. After the last one it gives up. */
	private const WAIT = array( 1, 10, 60 );

	/** Seconds between two messages. What comes in between arrives together. */
	private const PAUSE = 60;

	/**
	 * Creates the object.
	 *
	 * @param Letters $letters The book of all alerts.
	 */
	public function __construct( private readonly Letters $letters ) {}

	/**
	 * Listens for the jobs.
	 */
	public function register(): void {
		add_action( self::HOOK, array( $this, 'deliver' ) );
	}

	/**
	 * The time. Tests use this filter to make it night.
	 */
	public static function now(): int {
		return (int) apply_filters( 'order_alerts_now', time() );
	}

	/**
	 * Writes down an alert for every place of the rule.
	 *
	 * @param Rule $rule      The rule that rang.
	 * @param int  $object_id Number of the order or the product.
	 */
	public function add( Rule $rule, int $object_id ): void {
		$channels = Settings::load()->channels();

		foreach ( $rule->places as $place ) {
			if ( ! $channels[ $place ]->is_ready() ) {
				continue;
			}

			// The first order rings at once. In a sale, the next ones come together.
			$due     = max( self::now(), $this->letters->last( $place ) + self::PAUSE );
			$morning = self::morning( $rule, $due );

			$this->letters->add( $place, $rule->id, $object_id, $morning ?? $due, null !== $morning );
			$this->plan( $place, $morning ?? $due );
		}
	}

	/**
	 * When the team is awake again, or null when the alert does not have to wait.
	 *
	 * @param Rule $rule The rule.
	 * @param int  $due  When the alert would go.
	 */
	private static function morning( Rule $rule, int $due ): ?int {
		return $rule->is_loud ? null : Settings::load()->end_of_night( $due );
	}

	/**
	 * Sends what waits for a place, as one message.
	 *
	 * @param string $place For example "slack".
	 */
	public function deliver( string $place ): void {
		$channel  = Settings::load()->channels()[ $place ] ?? null;
		$letters  = $this->letters->take( $place );
		$messages = array();

		foreach ( $letters as $letter ) {
			$message = $this->read( $letter );

			// The rule or the order can be deleted before the job starts.
			if ( ! $message || ! $channel?->is_ready() ) {
				$this->letters->change( (int) $letter->id, array( 'state' => 'lost' ) );
				continue;
			}

			$messages[ $letter->id ] = $message;
			$this->letters->change( (int) $letter->id, array( 'title' => mb_substr( $message->title, 0, 200 ) ) );
		}

		if ( ! $messages ) {
			return;
		}

		$letters  = array_intersect_key( array_column( $letters, null, 'id' ), $messages );
		$is_night = (bool) array_filter( array_column( $letters, 'is_night' ) );

		try {
			$channel->send(
				1 === count( $messages )
					? reset( $messages )
					: Message::for_many( array_values( $messages ), $is_night )
			);
		} catch ( \RuntimeException $problem ) {
			$this->retry( $place, $letters, mb_substr( $problem->getMessage(), 0, 200 ) );
			return;
		}

		foreach ( array_keys( $letters ) as $id ) {
			$this->letters->change(
				$id,
				array(
					'state'   => 'done',
					'problem' => '',
				)
			);
		}

		$this->letters->clean();
	}

	/**
	 * Sends an alert again, because the owner wants it.
	 *
	 * @param int $id Number of the line in the book.
	 */
	public function again( int $id ): void {
		$letter = $this->letters->get( $id );

		if ( $letter && in_array( $letter->state, array( 'done', 'lost' ), true ) ) {
			$this->letters->change(
				$id,
				array(
					'state'    => 'waits',
					'due'      => self::now(),
					'tries'    => 0,
					'is_night' => 0,
				)
			);
			$this->plan( $letter->place, self::now() );
		}
	}

	/**
	 * Reads the order or the product again, so the message is up to date.
	 *
	 * @param object $letter A line of the book.
	 */
	public function read( object $letter ): ?Message {
		$rule = Rules::find( $letter->rule );

		if ( ! $rule ) {
			return null;
		}

		if ( 'stock' === $rule->event ) {
			$product = wc_get_product( $letter->object_id );

			return $product ? Message::for_stock( $product, $rule ) : null;
		}

		$order = wc_get_order( $letter->object_id );

		return $order instanceof \WC_Order ? Message::for_order( $order, $rule ) : null;
	}

	/**
	 * Plans the next try, or writes down that there is none.
	 *
	 * @param string $place   For example "slack".
	 * @param array  $letters The lines that did not arrive, by their numbers.
	 * @param string $reason  What went wrong.
	 */
	private function retry( string $place, array $letters, string $reason ): void {
		foreach ( $letters as $id => $letter ) {
			$changes = array(
				'state'   => 'waits',
				'problem' => $reason,
			);

			// A new order took this line with it before its time. That is not a try.
			if ( $letter->due <= self::now() ) {
				$minutes = self::WAIT[ (int) $letter->tries ] ?? null;
				$due     = self::now() + (int) $minutes * MINUTE_IN_SECONDS;
				$changes = array(
					'state' => null === $minutes ? 'lost' : 'waits',
					'due'   => self::morning( Rules::find( $letter->rule ), $due ) ?? $due,
					'tries' => (int) $letter->tries + 1,
				) + $changes;

				if ( null !== $minutes ) {
					$this->plan( $place, $changes['due'] );
				}
			}

			$this->letters->change( $id, $changes );
		}

		wc_get_logger()->warning(
			sprintf( '%d alerts for %s did not arrive: %s', count( $letters ), $place, $reason ),
			array( 'source' => 'order-alerts' )
		);
	}

	/**
	 * Makes one job for a place and a moment, also when a hundred orders ask for it.
	 *
	 * @param string $place For example "slack".
	 * @param int    $due   The moment.
	 */
	private function plan( string $place, int $due ): void {
		$waiting = as_get_scheduled_actions(
			array(
				'hook'         => self::HOOK,
				'args'         => array( $place ),
				'group'        => self::GROUP,
				'status'       => \ActionScheduler_Store::STATUS_PENDING,
				'date'         => $due,
				'date_compare' => '=',
				'per_page'     => 1,
			),
			'ids'
		);

		if ( ! $waiting ) {
			as_schedule_single_action( $due, self::HOOK, array( $place ), self::GROUP );
		}
	}
}
