<?php
/**
 * Plugin Name: T-Rent Koblinger
 * Description: Legger tilleggsutstyr på «Trenger du mer utstyr?» for en maskin. Hver kobling legges inn én gang, så du kan fjerne den igjen på produktet.
 * Version: 1.0.0
 * Author: T-Rent
 */

defined( 'ABSPATH' ) || exit;

/** Feltet T-Rent Linked Bookings leser valgene fra. */
const TRENT_KOBLING_FELT = '_trent_linked_booking_products';

function trent_koblinger_kjor() {
	// Maskinens adresse => tilleggets adresse.
	$koblinger = array(
		'hydraulisk-fjellboremaskin' => '34-mm-sprengkiler',
	);
	foreach ( $koblinger as $maskin => $tillegg ) {
		$nokkel = 'trent_kobling_' . $maskin . '_' . $tillegg;
		if ( get_option( $nokkel ) ) {
			continue;
		}
		$fra = get_page_by_path( $maskin, OBJECT, 'product' );
		$til = get_page_by_path( $tillegg, OBJECT, 'product' );
		// add_option lykkes bare én gang, så samme kobling aldri legges inn to ganger.
		if ( ! $fra || ! $til || ! add_option( $nokkel, 'ferdig' ) ) {
			continue;
		}
		trent_koblinger_legg_til( $fra->ID, $til->ID );
		clean_post_cache( $fra->ID );
		do_action( 'cache_enabler_clear_complete_cache' );
	}
}
add_action( 'init', 'trent_koblinger_kjor', 999 );

/** Legger til ett valg, i samme format som en maskin som allerede har valg. */
function trent_koblinger_legg_til( $maskin, $tillegg ) {
	$mal    = get_page_by_path( 'pakke-borhammer-og-kiler', OBJECT, 'product' );
	$kilde  = get_post_meta( $maskin, TRENT_KOBLING_FELT ) || ! $mal ? $maskin : $mal->ID;
	$rader  = get_post_meta( $kilde, TRENT_KOBLING_FELT );
	$verdi  = $rader ? $rader[0] : array();
	$finnes = get_post_meta( $maskin, TRENT_KOBLING_FELT, true );

	// Ett felt per valg.
	if ( $rader && ! is_array( $verdi ) && count( $rader ) > 1 ) {
		if ( ! in_array( $tillegg, array_map( 'intval', get_post_meta( $maskin, TRENT_KOBLING_FELT ) ), true ) ) {
			add_post_meta( $maskin, TRENT_KOBLING_FELT, $tillegg );
		}
		return;
	}

	$tekst = is_string( $verdi ) && '' !== $verdi;
	$valg  = is_array( $finnes ) ? $finnes : preg_split( '/\s*,\s*/', (string) $finnes, -1, PREG_SPLIT_NO_EMPTY );
	$valg  = array_values( array_unique( array_map( 'intval', array_merge( $valg, array( $tillegg ) ) ) ) );
	update_post_meta( $maskin, TRENT_KOBLING_FELT, $tekst ? implode( ',', $valg ) : $valg );
}
