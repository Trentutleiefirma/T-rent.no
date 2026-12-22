<?php
/**
 * Plugin Name: T-Rent Kompakt produktside
 * Description: Mindre logo og mindre luft på produktsidene på mobil. Endrer bare utseendet.
 * Version: 1.0.0
 * Author: T-Rent
 */

defined( 'ABSPATH' ) || exit;

function trent_produktside_stil() {
	if ( function_exists( 'is_product' ) && is_product() ) {
		wp_enqueue_style( 'trent-produktside', plugin_dir_url( __FILE__ ) . 'produktside.css', array(), '1.0.0' );
	}
}
add_action( 'wp_enqueue_scripts', 'trent_produktside_stil', 999 );
