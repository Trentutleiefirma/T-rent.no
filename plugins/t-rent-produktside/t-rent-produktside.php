<?php
/**
 * Plugin Name: T-Rent Kompakt produktside
 * Description: Mindre logo og mindre luft på produktsidene på mobil, og henting kvelden før på egen linje. Endrer bare visningen.
 * Version: 1.1.1
 * Author: T-Rent
 */

defined( 'ABSPATH' ) || exit;

function trent_produktside_stil() {
	if ( function_exists( 'is_product' ) && is_product() ) {
		wp_enqueue_style( 'trent-produktside', plugin_dir_url( __FILE__ ) . 'produktside.css', array(), '1.1.1' );
		wp_enqueue_script( 'trent-produktside-henting', plugin_dir_url( __FILE__ ) . 'henting.js', array(), '1.1.1', true );
	}
}
add_action( 'wp_enqueue_scripts', 'trent_produktside_stil', 999 );
