<?php
/**
 * Plugin Name:          Order Alerts for WooCommerce
 * Plugin URI:           https://github.com/MMHFS-Hub/woocommerce-order-alerts
 * Description:          Rings when it matters: your own rules decide which orders reach your team in Slack, Telegram or your own app.
 * Version:              2.0.0
 * Requires at least:    6.8
 * Requires PHP:         8.1
 * Requires Plugins:     woocommerce
 * WC requires at least: 10.0
 * WC tested up to:      11.4
 * Author:               Muhammad Hammad
 * Author URI:           https://github.com/MMHFS-Hub
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          order-alerts
 *
 * @package OrderAlerts
 */

namespace OrderAlerts;

use Automattic\WooCommerce\Utilities\FeaturesUtil;

defined( 'ABSPATH' ) || exit;

const VERSION = '2.0.0';
const FILE    = __FILE__;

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
		$queue = new Queue( new Letters() );

		( new Alerts( $queue ) )->register();
		( new Api( $queue ) )->register();
		( new Page() )->register();
		$queue->register();
	}
);
