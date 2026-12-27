<?php
/**
 * The settings page.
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
 * A page under WooCommerce, Settings, Integration.
 */
final class Settings extends \WC_Integration {

	private const ID   = 'order_alerts';
	private const TEST = 'order_alerts_test';

	/**
	 * Prepares the page.
	 */
	public function __construct() {
		$this->id                 = self::ID;
		$this->method_title       = __( 'Order alerts', 'order-alerts' );
		$this->method_description = __( 'Get a message for every paid order and when a product is almost sold out. Fill in one place or more.', 'order-alerts' );
		$this->form_fields        = $this->fields();

		$this->init_settings();

		add_action( 'woocommerce_update_options_integration_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * The page that WooCommerce made, with the settings as they are now.
	 */
	public static function load(): self {
		$settings = WC()->integrations->get_integration( self::ID );
		$settings->init_settings();

		return $settings;
	}

	/**
	 * The address of the page.
	 */
	public static function url(): string {
		return admin_url( 'admin.php?page=wc-settings&tab=integration&section=' . self::ID );
	}

	/**
	 * Every place that can get alerts.
	 *
	 * @return array<string, Channel>
	 */
	public function channels(): array {
		return array(
			'slack'    => new Slack( $this->get_option( 'slack_url' ) ),
			'telegram' => new Telegram( $this->get_option( 'telegram_token' ), $this->get_option( 'telegram_chat' ) ),
			'webhook'  => new Webhook( $this->get_option( 'webhook_url' ), $this->get_option( 'webhook_secret' ) ),
		);
	}

	/**
	 * Is this kind of alert switched on?
	 *
	 * @param string $kind "orders" or "stock".
	 */
	public function wants( string $kind ): bool {
		return 'yes' === $this->get_option( $kind );
	}

	/**
	 * Orders below this total get no alert.
	 */
	public function lowest_total(): float {
		return (float) $this->get_option( 'lowest_total' );
	}

	/**
	 * Shows the page, with a button for a test message.
	 */
	public function admin_options(): void {
		parent::admin_options();

		// WooCommerce saves the page only when the button is called "save".
		printf(
			'<p><button type="submit" name="save" value="%s" class="button">%s</button></p>',
			esc_attr( self::TEST ),
			esc_html__( 'Save and send a test message', 'order-alerts' )
		);
	}

	/**
	 * Saves the page. WooCommerce has checked the user and the form before.
	 */
	public function process_admin_options(): bool {
		$this->errors = array();

		$is_saved = parent::process_admin_options();
		$errors   = $this->get_errors();

		array_map( array( \WC_Admin_Settings::class, 'add_error' ), $errors );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked by WooCommerce in WC_Admin_Settings::save().
		$is_test = isset( $_POST['save'] ) && self::TEST === $_POST['save'];

		if ( $is_test && ! $errors ) {
			$this->send_test();
		}

		return $is_saved;
	}

	/**
	 * Sends a test message to every place, and says how it went.
	 */
	private function send_test(): void {
		$ready = array_filter( $this->channels(), static fn( Channel $channel ) => $channel->is_ready() );

		if ( ! $ready ) {
			\WC_Admin_Settings::add_error( __( 'Fill in Slack, Telegram or your own app first.', 'order-alerts' ) );
		}

		foreach ( $ready as $name => $channel ) {
			try {
				$channel->send( Message::for_test() );
				/* translators: %s: for example Slack */
				\WC_Admin_Settings::add_message( sprintf( __( 'The test message is sent to %s.', 'order-alerts' ), ucfirst( $name ) ) );
			} catch ( \RuntimeException $problem ) {
				/* translators: 1: for example Slack, 2: what went wrong */
				\WC_Admin_Settings::add_error( sprintf( __( '%1$s did not accept the test message. %2$s', 'order-alerts' ), ucfirst( $name ), $problem->getMessage() ) );
			}
		}
	}

	/**
	 * Checks the address of Slack. An exception keeps the old value.
	 *
	 * @param string      $key   Name of the field.
	 * @param string|null $value What was typed.
	 * @throws \Exception When it is not an address of Slack.
	 */
	public function validate_slack_url_field( string $key, ?string $value ): string {
		$url = esc_url_raw( trim( (string) $value ) );

		if ( '' !== $url && ! str_starts_with( $url, 'https://hooks.slack.com/' ) ) {
			throw new \Exception( __( 'The Slack address starts with https://hooks.slack.com/.', 'order-alerts' ) );
		}

		return $url;
	}

	/**
	 * Checks the token of the Telegram bot.
	 *
	 * @param string      $key   Name of the field.
	 * @param string|null $value What was typed.
	 * @throws \Exception When it does not look like a token.
	 */
	public function validate_telegram_token_field( string $key, ?string $value ): string {
		$token = trim( (string) $value );

		if ( '' !== $token && ! preg_match( '/^\d+:[\w-]+$/', $token ) ) {
			throw new \Exception( __( 'The Telegram token looks like 123456789:ABC-def. You get it from @BotFather.', 'order-alerts' ) );
		}

		return $token;
	}

	/**
	 * Checks the address of your own app.
	 *
	 * @param string      $key   Name of the field.
	 * @param string|null $value What was typed.
	 * @throws \Exception When it is not a safe address.
	 */
	public function validate_webhook_url_field( string $key, ?string $value ): string {
		$url = esc_url_raw( trim( (string) $value ) );

		if ( '' !== $url && ! str_starts_with( $url, 'https://' ) ) {
			throw new \Exception( __( 'The address of your app has to start with https://, because it gets data of your customers.', 'order-alerts' ) );
		}

		return $url;
	}

	/**
	 * The fields of the page.
	 */
	private function fields(): array {
		return array(
			'orders'         => array(
				'title'   => __( 'Alerts', 'order-alerts' ),
				'label'   => __( 'Every paid order', 'order-alerts' ),
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			'stock'          => array(
				'label'   => __( 'A product is almost or completely sold out', 'order-alerts' ),
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			'lowest_total'   => array(
				'title'       => __( 'Only orders from', 'order-alerts' ),
				'description' => __( 'Smaller orders get no alert. Leave it empty for every order.', 'order-alerts' ),
				'type'        => 'price',
				'css'         => 'width: 8em',
			),
			'slack'          => array(
				'title' => __( 'Slack', 'order-alerts' ),
				'type'  => 'title',
			),
			'slack_url'      => array(
				'title'       => __( 'Webhook address', 'order-alerts' ),
				'description' => __( 'In Slack, make an app with an incoming webhook, pick a channel and copy the address.', 'order-alerts' ),
				'type'        => 'password',
			),
			'telegram'       => array(
				'title' => __( 'Telegram', 'order-alerts' ),
				'type'  => 'title',
			),
			'telegram_token' => array(
				'title'       => __( 'Bot token', 'order-alerts' ),
				'description' => __( 'Write /newbot to @BotFather in Telegram and copy the token.', 'order-alerts' ),
				'type'        => 'password',
			),
			'telegram_chat'  => array(
				'title'       => __( 'Chat', 'order-alerts' ),
				'description' => __( 'The number of the chat, or the @name of a channel.', 'order-alerts' ),
				'type'        => 'text',
			),
			'webhook'        => array(
				'title' => __( 'Your own app', 'order-alerts' ),
				'type'  => 'title',
			),
			'webhook_url'    => array(
				'title'       => __( 'Address', 'order-alerts' ),
				'description' => __( 'For n8n, Make, Zapier or your own code. Gets the order as JSON.', 'order-alerts' ),
				'type'        => 'url',
			),
			'webhook_secret' => array(
				'title'       => __( 'Secret', 'order-alerts' ),
				'description' => __( 'Any long text. Your app uses it to check the X-Signature header, so it knows that the message comes from this shop.', 'order-alerts' ),
				'type'        => 'password',
			),
		);
	}
}
