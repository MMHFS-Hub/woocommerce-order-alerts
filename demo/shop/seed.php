<?php
/**
 * Fills the new shop: products, settings, and two rules.
 *
 * @package Ghanti
 */

require_once '/wordpress/wp-load.php';

ghanti_seed();

/** Runs once, after WooCommerce and the plugin are switched on. */
function ghanti_seed(): void {
	global $wpdb;

	$options = array(
		'blogname'                               => 'Mitti',
		'timezone_string'                        => 'Asia/Karachi',
		'permalink_structure'                    => '/%postname%/',
		'woocommerce_coming_soon'                => 'no',
		'woocommerce_currency'                   => 'USD',
		'woocommerce_default_country'            => 'PK:PB',
		'woocommerce_calc_taxes'                 => 'no',
		'woocommerce_onboarding_profile'         => array( 'skipped' => true ),
		'woocommerce_task_list_hidden'           => 'yes',
		'woocommerce_allow_tracking'             => 'no',
		'woocommerce_enable_guest_checkout'      => 'yes',
		'woocommerce_cod_settings'               => array(
			'enabled' => 'yes',
			'title'   => 'Pay when it arrives',
		),
		'woocommerce_order_alerts_settings'      => array(
			'slack_url'      => 'https://hooks.slack.com/services/T0EXAMPLE/B0EXAMPLE/mitti',
			'telegram_token' => '123456789:EXAMPLE-mitti',
			'telegram_chat'  => '42',
			'night_from'     => '22:00',
			'night_to'       => '07:00',
		),
		'ghanti_down'                            => array(),
		'ghanti_shift'                           => 0,
	);
	array_walk( $options, static fn( $value, $name ) => update_option( $name, $value ) );

	switch_theme( 'mitti' );
	delete_transient( '_wc_activation_redirect' );

	$folder = wp_upload_dir()['basedir'];
	$goods  = array(
		'large-mug'    => array( 'Large mug', 28, 'mug-sea' ),
		'four-bowls'   => array( 'Four bowls', 72, 'bowls-ink' ),
		'spice-jar'    => array( 'Spice jar', 36, 'jar-sage' ),
		'tall-bottle'  => array( 'Tall bottle', 64, 'bottle-rust' ),
		'serving-dish' => array( 'Serving dish', 58, 'dish-sea' ),
		'olive-mug'    => array( 'Olive mug', 28, 'mug-olive' ),
	);
	$kitchen = wp_insert_term( 'Kitchen', 'product_cat' )['term_id'] ?? 0;
	$order   = 0;

	foreach ( $goods as $slug => list( $name, $price, $picture ) ) {
		$file  = "products/$picture.webp";
		$image = wp_insert_attachment(
			array(
				'post_title'     => $name,
				'post_mime_type' => 'image/webp',
				'post_status'    => 'inherit',
			),
			"$folder/$file"
		);
		list( $width, $height ) = getimagesize( "$folder/$file" );
		wp_update_attachment_metadata( $image, compact( 'width', 'height', 'file' ) + array( 'sizes' => array() ) );
		update_post_meta( $image, '_wp_attachment_image_alt', $name );

		$product = new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_slug( $slug );
		$product->set_regular_price( (string) $price );
		$product->set_image_id( $image );
		$product->set_category_ids( array( $kitchen ) );
		$product->set_menu_order( $order++ );
		$product->save();
	}

	// The checkout is filled in already.
	$customer = new WC_Customer( 1 );
	foreach ( array( 'billing', 'shipping' ) as $kind ) {
		$customer->{"set_{$kind}_first_name"}( 'Sara' );
		$customer->{"set_{$kind}_last_name"}( 'Khan' );
		$customer->{"set_{$kind}_address_1"}( '12 Garden Road' );
		$customer->{"set_{$kind}_city"}( 'Lahore' );
		$customer->{"set_{$kind}_postcode"}( '54000' );
		$customer->{"set_{$kind}_state"}( 'PB' );
		$customer->{"set_{$kind}_country"}( 'PK' );
	}
	$customer->set_billing_email( 'sara@example.com' );
	$customer->save();

	OrderAlerts\Letters::install();
	OrderAlerts\Rules::save(
		array(
			array(
				'id'     => 'orders',
				'name'   => 'Every paid order',
				'is_on'  => true,
				'event'  => 'paid',
				'places' => array( 'slack' ),
			),
			array(
				'id'      => 'big',
				'name'    => 'Big orders ring at night too',
				'is_on'   => true,
				'event'   => 'paid',
				'when'    => array(
					array(
						'what'  => 'total',
						'is'    => 'yes',
						'value' => 300,
					),
				),
				'places'  => array( 'telegram' ),
				'words'   => "Call {customer} today: {total}\n{items}\n{country}",
				'is_loud' => true,
			),
		)
	);

	flush_rewrite_rules();
	$wpdb->query( "DELETE FROM {$wpdb->prefix}posts WHERE post_type IN ( 'post' )" ); // phpcs:ignore WordPress.DB
}
