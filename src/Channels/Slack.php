<?php
/**
 * Alerts in a Slack channel.
 *
 * @package OrderAlerts
 */

namespace OrderAlerts\Channels;

use OrderAlerts\Message;

defined( 'ABSPATH' ) || exit;

/**
 * Uses an "incoming webhook" of Slack.
 */
final class Slack extends Channel {

	/**
	 * Creates the channel.
	 *
	 * @param string $url The address of the incoming webhook.
	 */
	public function __construct( private readonly string $url ) {}

	/**
	 * Is everything filled in?
	 */
	public function is_ready(): bool {
		return '' !== $this->url;
	}

	/**
	 * Sends a message.
	 *
	 * @param Message $message The message.
	 */
	public function send( Message $message ): void {
		$lines   = array_map( array( $this, 'escape' ), $message->lines );
		$lines[] = sprintf( '<%s|%s>', $message->url, $this->escape( $message->link ) );

		$text = '*' . $this->escape( $message->title ) . "*\n" . implode( "\n", $lines );

		$this->post( $this->url, wp_json_encode( array( 'text' => $text ) ) );
	}

	/**
	 * Slack reads these three signs as commands. Without this, a customer could
	 * call the whole team by writing "<!channel>" in the order note.
	 *
	 * @param string $text Plain text.
	 */
	private function escape( string $text ): string {
		return str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), $text );
	}
}
