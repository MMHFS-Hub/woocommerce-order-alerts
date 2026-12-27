<?php
/**
 * All rules of the shop.
 *
 * @package OrderAlerts
 */

namespace OrderAlerts;

defined( 'ABSPATH' ) || exit;

/**
 * Loads and saves the rules. What comes from the browser is never trusted.
 */
final class Rules {

	public const OPTION = 'order_alerts_rules';

	/** Conditions, and what their value looks like. */
	public const CONDITIONS = array(
		'total'    => 'number',
		'country'  => 'list',
		'category' => 'list',
		'payment'  => 'list',
		'customer' => 'none',
		'note'     => 'none',
	);

	private const MOST = 50;

	/**
	 * The rules, in the order in which the owner sees them.
	 *
	 * @return Rule[]
	 */
	public static function load(): array {
		$saved = get_option( self::OPTION );

		return array_map( array( self::class, 'read' ), is_array( $saved ) ? $saved : self::first() );
	}

	/**
	 * One rule, or null when it is deleted.
	 *
	 * @param string $id The id of the rule.
	 */
	public static function find( string $id ): ?Rule {
		return array_column( self::load(), null, 'id' )[ $id ] ?? null;
	}

	/**
	 * Saves all rules.
	 *
	 * @param array[] $rules The rules as arrays, as the browser sends them.
	 */
	public static function save( array $rules ): void {
		$clean = array_map(
			static fn( $rule ) => get_object_vars( self::read( (array) $rule ) ),
			array_slice( array_values( $rules ), 0, self::MOST )
		);

		update_option( self::OPTION, $clean, true );
	}

	/**
	 * Makes a rule from an array, and leaves out everything that makes no sense.
	 *
	 * @param array $data The array.
	 */
	public static function read( array $data ): Rule {
		$event = $data['event'] ?? '';
		$event = isset( Rule::WORDS[ $event ] ) ? $event : 'paid';
		$words = trim( sanitize_textarea_field( (string) ( $data['words'] ?? '' ) ) );

		return new Rule(
			preg_match( '/^\w{1,20}$/', (string) ( $data['id'] ?? '' ) ) ? (string) $data['id'] : wp_generate_password( 8, false ),
			mb_substr( sanitize_text_field( (string) ( $data['name'] ?? '' ) ), 0, 60 ),
			! empty( $data['is_on'] ),
			$event,
			'stock' === $event ? array() : self::read_conditions( (array) ( $data['when'] ?? array() ) ),
			array_values( array_intersect( Settings::PLACES, (array) ( $data['places'] ?? array() ) ) ),
			'' === $words ? Rule::WORDS[ $event ] : mb_substr( $words, 0, 1000 ),
			! empty( $data['is_loud'] )
		);
	}

	/**
	 * Keeps only conditions that can be checked.
	 *
	 * @param array $conditions The conditions as arrays.
	 */
	private static function read_conditions( array $conditions ): array {
		$clean = array();

		foreach ( array_slice( $conditions, 0, 10 ) as $condition ) {
			$what = is_array( $condition ) ? ( $condition['what'] ?? '' ) : '';
			$kind = self::CONDITIONS[ $what ] ?? null;

			if ( ! $kind ) {
				continue;
			}

			$value = match ( $kind ) {
				'number' => max( 0.0, (float) wc_format_decimal( $condition['value'] ?? 0 ) ),
				'list'   => array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', (array) ( $condition['value'] ?? array() ) ) ) ) ),
				'none'   => null,
			};

			// A list without a choice would never fit, and nobody would know why.
			if ( array() === $value ) {
				continue;
			}

			$clean[] = array(
				'what'  => $what,
				'is'    => 'not' === ( $condition['is'] ?? '' ) ? 'not' : 'yes',
				'value' => $value,
			);
		}

		return $clean;
	}

	/**
	 * The rules of a new shop, or the settings of version 1 as rules.
	 */
	private static function first(): array {
		$before = (array) get_option( Settings::OPTION, array() );
		$lowest = (float) ( $before['lowest_total'] ?? 0 );

		return array(
			array(
				'id'     => 'orders',
				'name'   => __( 'Every paid order', 'order-alerts' ),
				'is_on'  => 'no' !== ( $before['orders'] ?? 'yes' ),
				'event'  => 'paid',
				'when'   => $lowest > 0 ? array(
					array(
						'what'  => 'total',
						'is'    => 'yes',
						'value' => $lowest,
					),
				) : array(),
				'places' => Settings::PLACES,
			),
			array(
				'id'     => 'stock',
				'name'   => __( 'Almost sold out', 'order-alerts' ),
				'is_on'  => 'no' !== ( $before['stock'] ?? 'yes' ),
				'event'  => 'stock',
				'places' => Settings::PLACES,
			),
		);
	}
}
