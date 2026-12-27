<?php
/**
 * Plugin Name:          Order Alerts for WooCommerce
 * Plugin URI:           https://github.com/MMHFS-Hub/woocommerce-order-alerts
 * Description:          Tells you about every paid order and low stock in Slack, Telegram or your own app.
 * Version:              1.0.0
 * Requires at least:    6.8
 * Requires PHP:         8.1
 * Requires Plugins:     woocommerce
 * WC requires at least: 10.0
 * WC tested up to:      11.4
 * Author:               Muhammad Hammad
 * Author URI:           https://codeskitchen.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          order-alerts
 *
 * @package OrderAlerts
 */

namespace OrderAlerts;

use Automattic\WooCommerce\Utilities\FeaturesUtil;

defined( 'ABSPATH' ) || exit;

// OrderAlerts\Channels\Slack is in src/Channels/Slack.php.
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = __NAMESPACE__ . '\\';

		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}

		$path = str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) );
		$file = __DIR__ . '/src/' . $path . '.php';

		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

// The plugin never reads the order tables itself, so both kinds of order storage work.
add_action(
	'before_woocommerce_init',
	static function (): void {
		FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__ );
		FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__ );
	}
);

add_action(
	'woocommerce_loaded',
	static function (): void {
		( new Alerts( new Queue() ) )->register();
	}
);

add_filter(
	'woocommerce_integrations',
	static function ( array $integrations ): array {
		$integrations[] = Settings::class;

		return $integrations;
	}
);

// A link to the settings in the list of plugins.
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( array $links ): array {
		$link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( Settings::url() ),
			esc_html__( 'Settings', 'order-alerts' )
		);

		return array( 'settings' => $link ) + $links;
	}
);
