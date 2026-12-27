<?php
/**
 * Loads the few styles of the theme.
 *
 * @package Mitti
 */

add_action(
	'wp_enqueue_scripts',
	static fn() => wp_enqueue_style( 'mitti', get_stylesheet_uri(), array(), '1.0.0' )
);
