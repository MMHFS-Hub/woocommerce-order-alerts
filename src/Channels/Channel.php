<?php
/**
 * A place that can get alerts.
 *
 * @package OrderAlerts
 */

namespace OrderAlerts\Channels;

use OrderAlerts\Message;

defined( 'ABSPATH' ) || exit;

/**
 * To add another place, extend this class and add it to Settings::channels().
 */
abstract class Channel {

	/**
	 * Is everything filled in?
	 */
	abstract public function is_ready(): bool;

	/**
	 * Sends a message, or throws an exception with the reason as plain text.
	 *
	 * @param Message $message The message.
	 * @throws \RuntimeException When the message did not arrive.
	 */
	abstract public function send( Message $message ): void;

	/**
	 * Sends JSON to an address outside of the shop.
	 *
	 * @param string $url     The address.
	 * @param string $body    The JSON text.
	 * @param array  $headers Extra headers.
	 * @throws \RuntimeException When the other side does not accept it.
	 */
	protected function post( string $url, string $body, array $headers = array() ): void {
		// The "safe" version refuses addresses inside the network of the server.
		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 0,
				'headers'     => array( 'Content-Type' => 'application/json' ) + $headers,
				'body'        => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			throw new \RuntimeException( $response->get_error_message() );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( $status < 200 || $status > 299 ) {
			$answer = wp_strip_all_tags( wp_remote_retrieve_body( $response ) );

			throw new \RuntimeException( sprintf( 'Status %d: %s', $status, substr( $answer, 0, 200 ) ) );
		}
	}
}
