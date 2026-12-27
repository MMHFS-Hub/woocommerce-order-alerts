<?php
/**
 * Removes the settings, and with them the tokens, when the plugin is deleted.
 *
 * @package OrderAlerts
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'woocommerce_order_alerts_settings' );
