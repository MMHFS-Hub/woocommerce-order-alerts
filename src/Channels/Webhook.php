<?php
/**
 * Alerts for your own app, for example n8n, Make or Zapier.
 *
 * @package OrderAlerts
 */

namespace OrderAlerts\Channels;

use OrderAlerts\Message;

defined( 'ABSPATH' ) || exit;

/**
 * Sends the facts as JSON, with a signature that proves where they come from.
 */
final class Webhook extends Channel {

	/**
	 * Creates the channel.
	 *
	 * @param string $url    The address of your app.
	 * @param string $secret A text that only the shop and your app know.
	 */
	public function __construct(
		private readonly string $url,
		private readonly string $secret
	) {}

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
		$body = wp_json_encode(
			array(
				'event' => $message->event,
				'text'  => $message->title,
				'url'   => $message->url,
				'data'  => $message->data,
			)
		);

		$headers = '' === $this->secret
			? array()
			: array( 'X-Signature' => 'sha256=' . hash_hmac( 'sha256', $body, $this->secret ) );

		$this->post( $this->url, $body, $headers );
	}
}
