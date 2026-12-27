<?php
/**
 * Removes everything, tokens included, when the plugin is deleted.
 *
 * @package OrderAlerts
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

delete_option( 'woocommerce_order_alerts_settings' );
delete_option( 'order_alerts_rules' );
delete_option( 'order_alerts_table' );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The own table of the plugin.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}order_alerts" );
