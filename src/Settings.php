<?php
/**
 * Where alerts go, and when the team sleeps.
 *
 * @package OrderAlerts
 */

namespace OrderAlerts;

use OrderAlerts\Channels\Channel;
use OrderAlerts\Channels\Slack;
use OrderAlerts\Channels\Telegram;
use OrderAlerts\Channels\Webhook;

defined( 'ABSPATH' ) || exit;

/**
 * Loads, checks and saves the addresses. Secrets never go back to the browser.
 */
final class Settings {

	/** The same name as in version 1, so an update keeps everything. */
	public const OPTION = 'woocommerce_order_alerts_settings';

	public const PLACES = array( 'slack', 'telegram', 'webhook' );

	private const SECRETS = array( 'slack_url', 'telegram_token', 'webhook_secret' );

	private const FIELDS = array(
		'slack_url'      => '',
		'telegram_token' => '',
		'telegram_chat'  => '',
		'webhook_url'    => '',
		'webhook_secret' => '',
		'night_from'     => '',
		'night_to'       => '',
	);

	/**
	 * Creates the object.
	 *
	 * @param array<string, string> $values The fields.
	 */
	private function __construct( private readonly array $values ) {}

	/**
	 * The settings as they are now.
	 */
	public static function load(): self {
		$saved = array_intersect_key( (array) get_option( self::OPTION, array() ), self::FIELDS );

		return new self( array_map( 'strval', $saved ) + self::FIELDS );
	}

	/**
	 * Checks and saves the fields. A field that is not there keeps its value.
	 *
	 * @param array $changes Only the fields that the owner has changed.
	 * @throws \InvalidArgumentException With a sentence for the owner.
	 */
	public static function save( array $changes ): void {
		$values = array_map(
			static fn( $value ) => trim( sanitize_text_field( (string) $value ) ),
			array_intersect_key( $changes, self::FIELDS )
		) + self::load()->values;

		$is_time = static fn( string $time ) => '' === $time || preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time );

		$problem = match ( true ) {
			'' !== $values['slack_url'] && ! str_starts_with( $values['slack_url'], 'https://hooks.slack.com/' )
				=> __( 'The Slack address starts with https://hooks.slack.com/.', 'order-alerts' ),
			'' !== $values['telegram_token'] && ! preg_match( '/^\d+:[\w-]+$/', $values['telegram_token'] )
				=> __( 'The Telegram token looks like 123456789:ABC-def. You get it from @BotFather.', 'order-alerts' ),
			'' !== $values['webhook_url'] && ! str_starts_with( esc_url_raw( $values['webhook_url'] ), 'https://' )
				=> __( 'The address of your app has to start with https://, because it gets data of your customers.', 'order-alerts' ),
			! $is_time( $values['night_from'] ) || ! $is_time( $values['night_to'] )
				=> __( 'A time looks like 22:00.', 'order-alerts' ),
			default => null,
		};

		if ( $problem ) {
			throw new \InvalidArgumentException( esc_html( $problem ) );
		}

		update_option( self::OPTION, $values, true );
	}

	/**
	 * One field.
	 *
	 * @param string $name The name of the field.
	 */
	public function get( string $name ): string {
		return $this->values[ $name ];
	}

	/**
	 * The fields for the browser. Of a secret, only the last four signs.
	 *
	 * @return array<string, string>
	 */
	public function for_browser(): array {
		$values = $this->values;

		foreach ( self::SECRETS as $name ) {
			if ( '' !== $values[ $name ] ) {
				$values[ $name ] = '•••• ' . substr( $values[ $name ], -4 );
			}
		}

		return $values;
	}

	/**
	 * Every place that can get alerts.
	 *
	 * @return array<string, Channel>
	 */
	public function channels(): array {
		return array(
			'slack'    => new Slack( $this->get( 'slack_url' ) ),
			'telegram' => new Telegram( $this->get( 'telegram_token' ), $this->get( 'telegram_chat' ) ),
			'webhook'  => new Webhook( $this->get( 'webhook_url' ), $this->get( 'webhook_secret' ) ),
		);
	}

	/**
	 * When the night around this moment ends, or null when it is day.
	 *
	 * @param int $now A moment.
	 */
	public function end_of_night( int $now ): ?int {
		$from = $this->get( 'night_from' );
		$to   = $this->get( 'night_to' );

		if ( '' === $from || '' === $to || $from === $to ) {
			return null;
		}

		$here = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( wp_timezone() );
		$time = $here->format( 'H:i' );

		// Most nights go over midnight.
		$is_night = $from < $to
			? $time >= $from && $time < $to
			: $time >= $from || $time < $to;

		if ( ! $is_night ) {
			return null;
		}

		$end = $here->modify( $to );

		return ( $end <= $here ? $end->modify( '+1 day' ) : $end )->getTimestamp();
	}
}
