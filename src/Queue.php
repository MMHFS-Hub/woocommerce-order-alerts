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
 * that comes with WooCommerce. Every channel has its own job, so a problem with
 * one of them does not repeat the message in the others.
 */
final class Queue {

	private const HOOK = 'order_alerts_send';

	/** Minutes to wait before the next try. After the last one it gives up. */
	private const WAIT = array( 1, 10, 60 );

	/**
	 * Listens for the jobs.
	 */
	public function register(): void {
		add_action( self::HOOK, array( $this, 'send' ), 10, 4 );
	}

	/**
	 * Makes one job for every channel that is filled in.
	 *
	 * @param string $kind "order" or "stock".
	 * @param int    $id   Number of the order or the product.
	 */
	public function add( string $kind, int $id ): void {
		foreach ( Settings::load()->channels() as $channel => $sender ) {
			if ( $sender->is_ready() ) {
				WC()->queue()->add( self::HOOK, array( $kind, $id, $channel, 0 ), 'order-alerts' );
			}
		}
	}

	/**
	 * Does one job, and plans the next try when it fails.
	 *
	 * @param string $kind    "order" or "stock".
	 * @param int    $id      Number of the order or the product.
	 * @param string $channel For example "slack".
	 * @param int    $tries   How many tries failed before this one.
	 */
	public function send( string $kind, int $id, string $channel, int $tries ): void {
		$sender  = Settings::load()->channels()[ $channel ] ?? null;
		$message = $this->message( $kind, $id );

		// The settings can change, or the order can be deleted, before the job starts.
		if ( ! $sender || ! $sender->is_ready() || ! $message ) {
			return;
		}

		try {
			$sender->send( $message );
		} catch ( \RuntimeException $problem ) {
			$this->retry( array( $kind, $id, $channel, $tries ), $problem->getMessage() );
		}
	}

	/**
	 * Reads the order or the product again, so the message is up to date.
	 *
	 * @param string $kind "order" or "stock".
	 * @param int    $id   Number of the order or the product.
	 */
	private function message( string $kind, int $id ): ?Message {
		if ( 'order' === $kind ) {
			$order = wc_get_order( $id );

			return $order instanceof \WC_Order ? Message::for_order( $order ) : null;
		}

		$product = wc_get_product( $id );

		return $product ? Message::for_stock( $product ) : null;
	}

	/**
	 * Plans the next try, or writes to the log that there is none.
	 *
	 * @param array  $job    Kind, id, channel and number of failed tries.
	 * @param string $reason What went wrong.
	 */
	private function retry( array $job, string $reason ): void {
		list( $kind, $id, $channel, $tries ) = $job;

		$minutes = self::WAIT[ $tries ] ?? null;
		$logger  = wc_get_logger();
		$context = array( 'source' => 'order-alerts' );
		$text    = sprintf( 'The %s alert for %s %d did not arrive: %s', $channel, $kind, $id, $reason );

		if ( null === $minutes ) {
			$logger->error( $text . ' Gave up.', $context );
			return;
		}

		$logger->warning( $text . sprintf( ' Next try in %d min.', $minutes ), $context );

		WC()->queue()->schedule_single(
			time() + $minutes * MINUTE_IN_SECONDS,
			self::HOOK,
			array( $kind, $id, $channel, $tries + 1 ),
			'order-alerts'
		);
	}
}
