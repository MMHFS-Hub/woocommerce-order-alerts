<?php
/**
 * The page in the menu of WooCommerce.
 *
 * @package OrderAlerts
 */

namespace OrderAlerts;

defined( 'ABSPATH' ) || exit;

/**
 * An almost empty page. assets/page.js fills it.
 */
final class Page {

	private const SLUG = 'order-alerts';

	/**
	 * Adds the page to the menu.
	 */
	public function register(): void {
		add_action(
			'admin_menu',
			function (): void {
				$name = __( 'Order alerts', 'order-alerts' );
				$hook = add_submenu_page( 'woocommerce', $name, $name, 'manage_woocommerce', self::SLUG, array( $this, 'show' ) );

				add_action( 'admin_print_styles-' . $hook, array( $this, 'load' ) );
			}
		);

		// A link to the page in the list of plugins.
		add_filter(
			'plugin_action_links_' . plugin_basename( FILE ),
			static fn( array $links ) => array(
				'settings' => sprintf( '<a href="%s">%s</a>', esc_url( self::url() ), esc_html__( 'Settings', 'order-alerts' ) ),
			) + $links
		);
	}

	/**
	 * The address of the page.
	 */
	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	/**
	 * Shows the empty page.
	 */
	public function show(): void {
		printf( '<div class="wrap"><h1>%s</h1><div id="order-alerts"></div></div>', esc_html__( 'Order alerts', 'order-alerts' ) );
	}

	/**
	 * Loads the script and gives it what never changes.
	 */
	public function load(): void {
		wp_enqueue_style( self::SLUG, plugins_url( 'assets/page.css', FILE ), array(), VERSION );
		wp_enqueue_script( self::SLUG, plugins_url( 'assets/page.js', FILE ), array( 'wp-api-fetch', 'wp-i18n' ), VERSION, array( 'in_footer' => true ) );
		wp_add_inline_script( self::SLUG, 'window.orderAlerts = ' . wp_json_encode( $this->choices() ) . ';', 'before' );
	}

	/**
	 * What can be chosen in a rule.
	 */
	private function choices(): array {
		$categories = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'fields'     => 'id=>name',
			)
		);

		return array(
			'words'    => Rule::WORDS,
			'currency' => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
			'zone'     => wp_timezone_string(),
			'lists'    => array(
				'country'  => self::pairs( array_map( static fn( $name ) => html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ), WC()->countries->get_countries() ) ),
				'category' => self::pairs( is_array( $categories ) ? $categories : array() ),
				'payment'  => self::pairs( array_map( static fn( $gateway ) => wp_strip_all_tags( $gateway->get_title() ), array_filter( WC()->payment_gateways()->payment_gateways(), static fn( $gateway ) => 'yes' === $gateway->enabled ) ) ),
			),
		);
	}

	/**
	 * Pairs keep their order in JavaScript, also with numbers as keys.
	 *
	 * @param array $names Names by key.
	 */
	private static function pairs( array $names ): array {
		return array_map( null, array_map( 'strval', array_keys( $names ) ), array_values( $names ) );
	}
}
