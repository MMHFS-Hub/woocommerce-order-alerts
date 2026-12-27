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

	/** A message about many things lists only so many of them. */
	private const MOST = 8;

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
	 * Writes the alert for an order, in the words of the rule.
	 *
	 * @param \WC_Order $order The order.
	 * @param Rule      $rule  The rule.
	 */
	public static function for_order( \WC_Order $order, Rule $rule ): self {
		$items = array();

		foreach ( $order->get_items() as $item ) {
			$items[] = array(
				'name'     => $item->get_name(),
				'quantity' => $item->get_quantity(),
			);
		}

		$country  = $order->get_billing_country();
		$customer = trim( $order->get_formatted_billing_full_name() );

		$lines = self::fill(
			$rule->words,
			array(
				'number'   => $order->get_order_number(),
				'total'    => self::price( (float) $order->get_total(), $order->get_currency() ),
				'items'    => implode( "\n", array_map( static fn( $item ) => $item['quantity'] . ' × ' . $item['name'], $items ) ),
				'customer' => $customer,
				'email'    => $order->get_billing_email(),
				'phone'    => $order->get_billing_phone(),
				'country'  => WC()->countries->get_countries()[ $country ] ?? $country,
				'payment'  => $order->get_payment_method_title(),
				'note'     => $order->get_customer_note(),
				'status'   => mb_strtolower( wc_get_order_status_name( $order->get_status() ) ),
				'shop'     => self::shop_name(),
			)
		);

		return new self(
			'order.' . $rule->event,
			array_shift( $lines ) ?? '',
			$lines,
			$order->get_edit_order_url(),
			__( 'Open the order', 'order-alerts' ),
			array(
				'id'       => $order->get_id(),
				'number'   => $order->get_order_number(),
				'total'    => (float) $order->get_total(),
				'currency' => $order->get_currency(),
				'customer' => $customer,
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
	 * @param Rule        $rule    The rule.
	 */
	public static function for_stock( \WC_Product $product, Rule $rule ): self {
		$left = max( 0, (int) $product->get_stock_quantity() );
		$name = wp_strip_all_tags( $product->get_name() );

		$lines = self::fill(
			$rule->words,
			array(
				'product' => $name,
				'left'    => (string) $left,
				'stock'   => 0 === $left
					? __( 'Sold out', 'order-alerts' )
					/* translators: %d: number of pieces */
					: sprintf( __( 'Only %d left', 'order-alerts' ), $left ),
				'sku'     => $product->get_sku(),
				'shop'    => self::shop_name(),
			)
		);

		// A variation is edited on the page of its product.
		$page = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();

		return new self(
			'stock.low',
			array_shift( $lines ) ?? '',
			$lines,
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
	 * Writes one alert for many: after a sale, or in the morning.
	 *
	 * @param self[] $messages More than one message.
	 * @param bool   $is_night Did they wait for the morning?
	 */
	public static function for_many( array $messages, bool $is_night ): self {
		$paid = array_filter( $messages, static fn( self $one ) => 'order.paid' === $one->event );
		$more = count( $messages ) - count( $paid );
		$sums = array();

		foreach ( $paid as $one ) {
			$currency          = $one->data['currency'];
			$sums[ $currency ] = ( $sums[ $currency ] ?? 0 ) + $one->data['total'];
		}

		$prices = array_map( array( self::class, 'price' ), $sums, array_keys( $sums ) );
		$parts  = array();

		if ( $paid ) {
			$parts[] = sprintf(
				/* translators: 1: number of orders, 2: all their totals together */
				_n( '%1$d order, %2$s', '%1$d orders, %2$s', count( $paid ), 'order-alerts' ),
				count( $paid ),
				implode( ' + ', $prices )
			);
		}

		if ( $more ) {
			$parts[] = $paid
				/* translators: %d: number of alerts */
				? sprintf( __( '%d more', 'order-alerts' ), $more )
				/* translators: %d: number of alerts */
				: sprintf( _n( '%d alert', '%d alerts', $more, 'order-alerts' ), $more );
		}

		$title = implode( ', ', $parts );
		$lines = array_map( static fn( self $one ) => $one->title, array_slice( $messages, 0, self::MOST ) );

		if ( count( $messages ) > self::MOST ) {
			/* translators: %d: number of alerts that are not in the list */
			$lines[] = sprintf( __( 'and %d more', 'order-alerts' ), count( $messages ) - self::MOST );
		}

		return new self(
			'many',
			/* translators: %s: for example "7 orders, $812.00" */
			$is_night ? sprintf( __( 'While you slept: %s', 'order-alerts' ), $title ) : $title,
			$lines,
			admin_url( 'admin.php?page=wc-orders' ),
			__( 'Open the orders', 'order-alerts' ),
			array(
				'alerts' => array_map(
					static fn( self $one ) => array(
						'event' => $one->event,
						'text'  => $one->title,
						'url'   => $one->url,
						'data'  => $one->data,
					),
					$messages
				),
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
			Page::url(),
			__( 'Open the settings', 'order-alerts' ),
			array( 'shop' => self::shop_name() )
		);
	}

	/**
	 * Puts facts into words. A line disappears when none of its facts is known,
	 * so nobody reads "Note:" when there is no note.
	 *
	 * What a customer writes is put in last and never read again. Somebody who
	 * calls himself "{email}" stays "{email}".
	 *
	 * @param string                $words Lines with facts such as {total}.
	 * @param array<string, string> $facts The facts.
	 * @return string[]
	 */
	public static function fill( string $words, array $facts ): array {
		$lines = array();

		foreach ( explode( "\n", str_replace( "\r", '', $words ) ) as $line ) {
			$known   = 0;
			$unknown = 0;

			$filled = preg_replace_callback(
				'/(, )?\{(\w+)\}/',
				static function ( array $found ) use ( $facts, &$known, &$unknown ): string {
					if ( ! isset( $facts[ $found[2] ] ) ) {
						return $found[0];
					}

					$fact = trim( $facts[ $found[2] ] );

					if ( '' === $fact ) {
						++$unknown;
						return '';
					}

					// The comma goes together with the fact behind it.
					$comma = 0 === $known && $unknown > 0 ? '' : $found[1];
					++$known;

					return $comma . $fact;
				},
				$line
			);

			if ( '' !== trim( $filled ) && ( $known > 0 || 0 === $unknown ) ) {
				array_push( $lines, ...explode( "\n", trim( $filled ) ) );
			}
		}

		return $lines;
	}

	/**
	 * "$120.00" as plain text.
	 *
	 * @param float  $amount   The amount.
	 * @param string $currency For example "USD".
	 */
	private static function price( float $amount, string $currency ): string {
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
