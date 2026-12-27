<?php
/**
 * One rule: when it rings, where, and with which words.
 *
 * @package OrderAlerts
 */

namespace OrderAlerts;

defined( 'ABSPATH' ) || exit;

/**
 * "When an order from 200 dollars comes from Pakistan, tell Slack, also at night."
 */
final class Rule {

	/** Words for every event. The first line becomes the title. */
	public const WORDS = array(
		'paid'   => "New order {number}: {total}\n{items}\n{customer}, {country}\nNote: {note}",
		'failed' => "The payment failed, order {number}: {total}\n{items}\n{customer}, {email}",
		'lost'   => "Order {number} is {status}: {total}\n{customer}",
		'stock'  => '{stock}: {product}',
	);

	/**
	 * Creates a rule.
	 *
	 * @param string   $id      A short name that never changes.
	 * @param string   $name    What the owner calls it.
	 * @param bool     $is_on   Can be switched off without losing it.
	 * @param string   $event   "paid", "failed", "lost" or "stock".
	 * @param array[]  $when    Conditions, each with "what", "is" and "value". All have to fit.
	 * @param string[] $places  For example "slack".
	 * @param string   $words   The message, with facts such as {total}.
	 * @param bool     $is_loud Rings at night too.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $name,
		public readonly bool $is_on,
		public readonly string $event,
		public readonly array $when,
		public readonly array $places,
		public readonly string $words,
		public readonly bool $is_loud
	) {}

	/**
	 * Do all conditions fit this order?
	 *
	 * @param \WC_Order $order The order.
	 */
	public function fits( \WC_Order $order ): bool {
		foreach ( $this->when as $condition ) {
			if ( ! self::is_true( $condition, $order ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Checks one condition.
	 *
	 * @param array     $condition With "what", "is" and "value".
	 * @param \WC_Order $order     The order.
	 */
	private static function is_true( array $condition, \WC_Order $order ): bool {
		$value = $condition['value'];
		$is_in = match ( $condition['what'] ) {
			'total'    => (float) $order->get_total() >= (float) $value,
			'country'  => in_array( $order->get_billing_country(), $value, true ),
			'payment'  => in_array( $order->get_payment_method(), $value, true ),
			'category' => self::has_category( $order, array_map( 'intval', $value ) ),
			'customer' => self::is_first_order( $order ),
			'note'     => '' !== trim( $order->get_customer_note() ),
			default    => true,
		};

		return 'not' === $condition['is'] ? ! $is_in : $is_in;
	}

	/**
	 * Is one of the products in one of these categories, or in one below them?
	 *
	 * @param \WC_Order $order      The order.
	 * @param int[]     $categories Numbers of the categories.
	 */
	private static function has_category( \WC_Order $order, array $categories ): bool {
		foreach ( $order->get_items() as $item ) {
			// A variation has the categories of its product.
			foreach ( wc_get_product_term_ids( $item->get_product_id(), 'product_cat' ) as $id ) {
				if ( array_intersect( array( $id, ...get_ancestors( $id, 'product_cat' ) ), $categories ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Has nobody with this email address bought here before?
	 *
	 * @param \WC_Order $order The order.
	 */
	private static function is_first_order( \WC_Order $order ): bool {
		if ( ! $order->get_billing_email() ) {
			return true;
		}

		$others = wc_get_orders(
			array(
				'billing_email' => $order->get_billing_email(),
				'status'        => wc_get_is_paid_statuses(),
				'exclude'       => array( $order->get_id() ),
				'limit'         => 1,
				'return'        => 'ids',
			)
		);

		return ! $others;
	}
}
