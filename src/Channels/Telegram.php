<?php
/**
 * Alerts in a Telegram chat.
 *
 * @package OrderAlerts
 */

namespace OrderAlerts\Channels;

use OrderAlerts\Message;

defined( 'ABSPATH' ) || exit;

/**
 * Uses a bot that you make with @BotFather in Telegram.
 */
final class Telegram extends Channel {

	/**
	 * Creates the channel.
	 *
	 * @param string $token The token of the bot.
	 * @param string $chat  The number of the chat, or the @name of a channel.
	 */
	public function __construct(
		private readonly string $token,
		private readonly string $chat
	) {}

	/**
	 * Is everything filled in?
	 */
	public function is_ready(): bool {
		return '' !== $this->token && '' !== $this->chat;
	}

	/**
	 * Sends a message.
	 *
	 * @param Message $message The message.
	 */
	public function send( Message $message ): void {
		$lines   = array_map( 'esc_html', $message->lines );
		$lines[] = sprintf( '<a href="%s">%s</a>', esc_url( $message->url ), esc_html( $message->link ) );

		$this->post(
			'https://api.telegram.org/bot' . $this->token . '/sendMessage',
			wp_json_encode(
				array(
					'chat_id'              => $this->chat,
					'parse_mode'           => 'HTML',
					'text'                 => '<b>' . esc_html( $message->title ) . "</b>\n" . implode( "\n", $lines ),
					'link_preview_options' => array( 'is_disabled' => true ),
				)
			)
		);
	}
}
