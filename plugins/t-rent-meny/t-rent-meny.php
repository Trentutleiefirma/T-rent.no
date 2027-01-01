<?php
/**
 * Plugin Name: T-Rent Mobilmeny
 * Description: Slankere menyknapp og en større meny i samme stil som fordelspanelet, med språkvalget øverst. Bare på mobil og nettbrett.
 * Version: 1.0.0
 * Author: T-Rent
 */

defined( 'ABSPATH' ) || exit;

function trent_meny_assets() {
	$url = plugin_dir_url( __FILE__ );
	wp_enqueue_style( 'trent-meny', $url . 'meny.css', array(), '1.0.0' );
	wp_enqueue_script( 'trent-meny', $url . 'meny.js', array(), '1.0.0', true );
}
add_action( 'wp_enqueue_scripts', 'trent_meny_assets', 999 );

/** Tomt panel. Lenkene hentes fra den vanlige menyen, så endringer i WordPress følger med. */
function trent_meny_panel() {
	echo '<dialog id="trm-panel" class="trm-panel" aria-labelledby="trm-tittel">';
	echo '<div class="trm-topp"><h2 id="trm-tittel"><span class="trm-no">Meny</span><span class="trm-en" lang="en">Menu</span></h2>';
	echo '<div class="trm-sprak"></div>';
	echo '<form method="dialog"><button class="trm-lukk" aria-label="Lukk / Close" autofocus>×</button></form></div>';
	echo '<nav><ul></ul></nav></dialog>';
}
add_action( 'wp_footer', 'trent_meny_panel', 5 );
