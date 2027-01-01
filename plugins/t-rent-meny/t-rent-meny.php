<?php
/**
 * Plugin Name: T-Rent Mobilmeny
 * Description: Slankere menyknapp og en ryddig meny nedenfra, med språkvalget øverst og åpningstidene nederst. Bare på mobil og nettbrett.
 * Version: 1.0.1
 * Author: T-Rent
 */

defined( 'ABSPATH' ) || exit;

function trent_meny_assets() {
	$url = plugin_dir_url( __FILE__ );
	wp_enqueue_style( 'trent-meny', $url . 'meny.css', array(), '1.0.1' );
	wp_enqueue_script( 'trent-meny', $url . 'meny.js', array(), '1.0.1', true );
}
add_action( 'wp_enqueue_scripts', 'trent_meny_assets', 999 );

/** Tomt panel. Lenkene hentes fra den vanlige menyen, så endringer i WordPress følger med. */
function trent_meny_panel() {
	echo '<dialog id="trm-panel" class="trm-panel" aria-labelledby="trm-tittel">';
	echo '<div class="trm-topp"><h2 id="trm-tittel"><span class="trm-no">Meny</span><span class="trm-en" lang="en">Menu</span></h2>';
	echo '<div class="trm-sprak"></div>';
	echo '<form method="dialog"><button class="trm-lukk" aria-label="Lukk / Close" autofocus>×</button></form></div>';
	echo '<nav><ul></ul></nav>';
	echo '<p class="trm-bunn"><span class="trm-no">Personlig service hele veien<small>Man-fre 8-20 · Lør-søn 9-20</small></span>';
	echo '<span class="trm-en" lang="en">Personal service all the way<small>Mon-Fri 8-20 · Sat-Sun 9-20</small></span></p></dialog>';
}
add_action( 'wp_footer', 'trent_meny_panel', 5 );
