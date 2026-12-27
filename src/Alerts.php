<?php
/**
 * Listens to the shop.
 *
 * @package OrderAlerts
 */

namespace OrderAlerts;

defined( 'ABSPATH' ) || exit;

/**
 * Asks every rule about every order, and puts the alerts in the queue.
 */
final class Alerts {

	/** Saved with an order: the events that had their alerts already. */
	private const DONE = '_order_alerts_done';

	/** The mark of version 1, for orders that had their alert before the update. */
	private const DONE_BEFORE = '_order_alert_sent';

	/**
	 * Creates the object.
	 *
	 * @param Queue $queue Sends the alerts.
	 */
	public function __construct( private readonly Queue $queue ) {}

	/**
	 * Starts to listen.
	 */
	public function register(): void {
		// Covers every way to pay. A bank transfer, for example, is paid when
		// the shop owner changes the status by hand.
		add_action( 'woocommerce_order_status_changed', array( $this, 'on_status' ), 10, 4 );
		add_action( 'woocommerce_low_stock', array( $this, 'on_stock' ) );
		add_action( 'woocommerce_no_stock', array( $this, 'on_stock' ) );
	}

	/**
	 * Knows what a new status means.
	 *
	 * @param int       $id    Number of the order.
	 * @param string    $from  The status before.
	 * @param string    $to    The status now.
	 * @param \WC_Order $order The order.
	 */
	public function on_status( int $id, string $from, string $to, \WC_Order $order ): void {
		$event = match ( true ) {
			in_array( $to, wc_get_is_paid_statuses(), true ) => 'paid',
			'failed' === $to => 'failed',
			'refunded' === $to, 'cancelled' === $to => 'lost',
			default => null,
		};

		if ( ! $event ) {
			return;
		}

		$done = array_filter( (array) $order->get_meta( self::DONE ) );

		if ( $order->get_meta( self::DONE_BEFORE ) ) {
			$done[] = 'paid';
		}

		// An order can change its status ten times. Each event counts once.
		if ( in_array( $event, $done, true ) ) {
			return;
		}

		$rules = array_filter(
			Rules::load(),
			static fn( Rule $rule ) => $rule->is_on && $event === $rule->event && $rule->fits( $order )
		);

		if ( ! $rules ) {
			return;
		}

		$order->update_meta_data( self::DONE, array( ...$done, $event ) );
		$order->save_meta_data();

		foreach ( $rules as $rule ) {
			$this->queue->add( $rule, $id );
		}
	}

	/**
	 * Alerts when a product is almost or completely sold out.
	 *
	 * @param \WC_Product $product The product.
	 */
	public function on_stock( \WC_Product $product ): void {
		foreach ( Rules::load() as $rule ) {
			if ( $rule->is_on && 'stock' === $rule->event ) {
				$this->queue->add( $rule, $product->get_id() );
			}
		}
	}
}
