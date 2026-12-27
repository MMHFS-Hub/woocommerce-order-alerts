<?php
/**
 * Decides what is worth an alert.
 *
 * @package OrderAlerts
 */

namespace OrderAlerts;

defined( 'ABSPATH' ) || exit;

/**
 * Listens to WooCommerce and puts alerts in the queue.
 */
final class Alerts {

	/** Saved with an order, so it never gets a second alert. */
	private const SENT = '_order_alert_sent';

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
		$this->queue->register();

		// Covers every way to pay. A bank transfer, for example, is paid when
		// the shop owner changes the status by hand.
		add_action( 'woocommerce_order_status_changed', array( $this, 'on_status' ), 10, 4 );
		add_action( 'woocommerce_low_stock', array( $this, 'on_stock' ) );
		add_action( 'woocommerce_no_stock', array( $this, 'on_stock' ) );
	}

	/**
	 * Alerts once, when an order is paid.
	 *
	 * @param int       $id    Number of the order.
	 * @param string    $from  The status before.
	 * @param string    $to    The status now.
	 * @param \WC_Order $order The order.
	 */
	public function on_status( int $id, string $from, string $to, \WC_Order $order ): void {
		$settings = Settings::load();

		if (
			! $settings->wants( 'orders' ) ||
			! in_array( $to, wc_get_is_paid_statuses(), true ) ||
			$order->get_meta( self::SENT ) ||
			(float) $order->get_total() < $settings->lowest_total()
		) {
			return;
		}

		$order->update_meta_data( self::SENT, gmdate( 'c' ) );
		$order->save_meta_data();

		$this->queue->add( 'order', $id );
	}

	/**
	 * Alerts when a product is almost or completely sold out.
	 *
	 * @param \WC_Product $product The product.
	 */
	public function on_stock( \WC_Product $product ): void {
		if ( Settings::load()->wants( 'stock' ) ) {
			$this->queue->add( 'stock', $product->get_id() );
		}
	}
}
