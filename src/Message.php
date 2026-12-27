<?php
/**
 * What an alert says.
 *
 * @package OrderAlerts
 */

namespace OrderAlerts;

defined( 'ABSPATH' ) || exit;

/**
 * One alert, without the format of a certain channel. All texts are plain
 * text: each channel makes them safe in its own way.
 */
final class Message {

	/**
	 * Creates a message.
	 *
	 * @param string   $event Name for other apps, for example "order.paid".
	 * @param string   $title The first line.
	 * @param string[] $lines The other lines.
	 * @param string   $url   Where to read more, or an empty text.
	 * @param string   $link  The words of that link.
	 * @param array    $data  The same facts for other apps.
	 */
	public function __construct(
		public readonly string $event,
		public readonly string $title,
		public readonly array $lines,
		public readonly string $url,
		public readonly string $link,
		public readonly array $data
	) {}

	/**
	 * Writes the alert for a paid order.
	 *
	 * @param \WC_Order $order The order.
	 */
	public static function for_order( \WC_Order $order ): self {
		$items = array();
		$lines = array();

		foreach ( $order->get_items() as $item ) {
			$items[] = array(
				'name'     => $item->get_name(),
				'quantity' => $item->get_quantity(),
			);
			$lines[] = sprintf( '%s × %s', $item->get_quantity(), $item->get_name() );
		}

		$customer = $order->get_formatted_billing_full_name();
		$country  = $order->get_billing_country();
		$total    = self::price( $order->get_total(), $order->get_currency() );

		$lines[] = implode( ', ', array_filter( array( trim( $customer ), $country ) ) );

		if ( $order->get_customer_note() ) {
			/* translators: %s: what the customer wrote */
			$lines[] = sprintf( __( 'Note: %s', 'order-alerts' ), $order->get_customer_note() );
		}

		return new self(
			'order.paid',
			/* translators: 1: order number, 2: total price */
			sprintf( __( 'New order %1$s: %2$s', 'order-alerts' ), $order->get_order_number(), $total ),
			array_filter( $lines ),
			$order->get_edit_order_url(),
			__( 'Open the order', 'order-alerts' ),
			array(
				'id'       => $order->get_id(),
				'number'   => $order->get_order_number(),
				'total'    => (float) $order->get_total(),
				'currency' => $order->get_currency(),
				'customer' => trim( $customer ),
				'email'    => $order->get_billing_email(),
				'country'  => $country,
				'items'    => $items,
			)
		);
	}

	/**
	 * Writes the alert for a product that is almost or completely sold out.
	 *
	 * @param \WC_Product $product The product.
	 */
	public static function for_stock( \WC_Product $product ): self {
		$left = max( 0, (int) $product->get_stock_quantity() );
		$name = wp_strip_all_tags( $product->get_name() );

		$title = 0 === $left
			/* translators: %s: name of the product */
			? sprintf( __( 'Sold out: %s', 'order-alerts' ), $name )
			/* translators: 1: number of pieces, 2: name of the product */
			: sprintf( __( 'Only %1$d left: %2$s', 'order-alerts' ), $left, $name );

		// A variation is edited on the page of its product.
		$page = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();

		return new self(
			'stock.low',
			$title,
			array(),
			admin_url( 'post.php?post=' . $page . '&action=edit' ),
			__( 'Open the product', 'order-alerts' ),
			array(
				'id'   => $product->get_id(),
				'name' => $name,
				'sku'  => $product->get_sku(),
				'left' => $left,
			)
		);
	}

	/**
	 * Writes the message of the test button.
	 */
	public static function for_test(): self {
		return new self(
			'test',
			/* translators: %s: name of the shop */
			sprintf( __( 'It works: alerts from %s arrive here', 'order-alerts' ), self::shop_name() ),
			array(),
			Settings::url(),
			__( 'Open the settings', 'order-alerts' ),
			array( 'shop' => self::shop_name() )
		);
	}

	/**
	 * "$120.00" as plain text.
	 *
	 * @param string|float $amount   The amount.
	 * @param string       $currency For example "USD".
	 */
	private static function price( $amount, string $currency ): string {
		$html = wc_price( $amount, array( 'currency' => $currency ) );

		return html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * WordPress saves the name with HTML codes such as &amp;.
	 */
	private static function shop_name(): string {
		return html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
	}
}
