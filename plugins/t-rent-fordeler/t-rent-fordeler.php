<?php
/**
 * Plugin Name: T-Rent Fordeler på forsiden
 * Description: Kompakt topp på forsiden med tre små fordeler og et panel med mer info.
 * Version: 1.4.0
 * Author: T-Rent
 * Update URI: https://github.com/Trentutleiefirma/T-rent.no
 */

defined( 'ABSPATH' ) || exit;

define( 'TRENT_FORDELER_KILDE', 'https://raw.githubusercontent.com/Trentutleiefirma/T-rent.no/main/releases/' );

/** Viser «Oppdater» under Utvidelser når det ligger en nyere versjon på GitHub. */
function trent_fordeler_oppdatering( $update, $plugin_data, $plugin_file ) {
	if ( plugin_basename( __FILE__ ) !== $plugin_file ) {
		return $update;
	}
	$svar = wp_remote_get( TRENT_FORDELER_KILDE . 't-rent-fordeler.json', array( 'timeout' => 8 ) );
	if ( is_wp_error( $svar ) || 200 !== wp_remote_retrieve_response_code( $svar ) ) {
		return $update;
	}
	$info = json_decode( wp_remote_retrieve_body( $svar ), true );
	if ( empty( $info['version'] ) ) {
		return $update;
	}
	return array(
		'slug'    => 't-rent-fordeler',
		'version' => $info['version'],
		'url'     => 'https://github.com/Trentutleiefirma/T-rent.no',
		'package' => TRENT_FORDELER_KILDE . 't-rent-fordeler.zip',
	);
}
add_filter( 'update_plugins_github.com', 'trent_fordeler_oppdatering', 10, 3 );

/** Aldri automatisk: du godkjenner hver oppdatering selv. */
function trent_fordeler_ikke_automatisk( $update, $item ) {
	return isset( $item->plugin ) && plugin_basename( __FILE__ ) === $item->plugin ? false : $update;
}
add_filter( 'auto_update_plugin', 'trent_fordeler_ikke_automatisk', 99, 2 );

/** Norsk og engelsk tekst skrives ut sammen; språkklassen på body velger. */
function trent_fordeler_tekst( $no, $en ) {
	return '<span class="trf-no">' . esc_html( $no ) . '</span><span class="trf-en" lang="en">' . esc_html( $en ) . '</span>';
}

/** Ikon, kort tekst og forklaring. De tre første vises på forsiden, alle i panelet. */
function trent_fordeler_liste() {
	return array(
		array(
			'<path d="M20 14.5A8.5 8.5 0 0 1 9.5 4a8.5 8.5 0 1 0 10.5 10.5z"/>',
			array( 'Hent kvelden før', 'Pick up the evening before' ),
			array( 'Hent mellom kl. 19 og 21 kvelden før, etter avtale, hvis utstyret er ledig.', 'Pick up between 7 and 9 pm the evening before, by agreement, if the equipment is available.' ),
		),
		array(
			'<path d="M19 5 5 19"/><circle cx="7" cy="7" r="2.5"/><circle cx="17" cy="17" r="2.5"/>',
			array( '5 % bonus', '5% bonus' ),
			array( 'Du får 5 % av leiebeløpet i bonus, som du kan bruke på leie.', 'You get 5% of the rental amount as a bonus to use on rentals.' ),
		),
		array(
			'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 10h18M8.5 15.5l2.5 2.5 4.5-4.5"/>',
			array( 'Gratis avbestilling', 'Free cancellation' ),
			array( 'Avbestill gratis inntil 24 timer før leien starter.', 'Cancel for free up to 24 hours before the rental starts.' ),
		),
		array(
			'<path d="M7 16a4.5 4.5 0 0 1-.5-9 6 6 0 0 1 11.3 1.5A3.8 3.8 0 0 1 17 16M9 19l-1 2M13 19l-1 2M17 19l-1 2"/>',
			array( 'Bytt dag ved dårlig vær', 'Change day in bad weather' ),
			array( 'Dårlig vær? Du kan bytte til en annen dag, hvis utstyret er ledig.', 'Bad weather? You can move to another day, if the equipment is available.' ),
		),
		array(
			'<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/>',
			array( 'Personlig service hele veien', 'Personal service all the way' ),
			array( 'Jeg er tilgjengelig og hjelper deg å finne en løsning.', 'I am available and will help you find a solution.' ),
		),
		array(
			'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			array( 'Åpent i helgen', 'Open at weekends' ),
			array( 'Man-fre 8-20, lør-søn 9-20.', 'Mon-Fri 8 am-8 pm, Sat-Sun 9 am-8 pm.' ),
		),
	);
}

function trent_fordeler_ikon( $path ) {
	return '<span class="trf-ikon"><svg viewBox="0 0 24 24" aria-hidden="true">' . $path . '</svg></span>';
}

/** Overskriften skjules på alle andre sider enn forsiden. */
function trent_fordeler_head() {
	if ( ! is_front_page() ) {
		echo '<style id="trent-fordeler-skjul">#masthead .site-branding .site-title{display:none!important}</style>';
	}
}
add_action( 'wp_head', 'trent_fordeler_head', 999 );

function trent_fordeler_assets() {
	if ( ! is_front_page() ) {
		return;
	}
	$url = plugin_dir_url( __FILE__ );
	wp_enqueue_style( 'trent-fordeler', $url . 'fordeler.css', array(), '1.4.0' );
	wp_enqueue_script( 'trent-fordeler', $url . 'fordeler.js', array(), '1.4.0', true );
}
add_action( 'wp_enqueue_scripts', 'trent_fordeler_assets', 999 );

function trent_fordeler_footer() {
	if ( ! is_front_page() ) {
		return;
	}
	$liste = trent_fordeler_liste();

	echo '<template id="trf-mal"><div class="trf">';
	echo '<p class="trf-tider">' . trent_fordeler_tekst( 'Man-fre 8-20 · Lør-søn 9-20', 'Mon-Fri 8-20 · Sat-Sun 9-20' ) . '</p>';
	echo '<ul class="trf-rad">';
	foreach ( array_slice( $liste, 0, 3 ) as $f ) {
		echo '<li><button type="button" class="trf-apne">' . trent_fordeler_ikon( $f[0] ) . trent_fordeler_tekst( ...$f[1] ) . '</button></li>';
	}
	echo '</ul>';
	echo '<button type="button" class="trf-apne trf-mer">' . trent_fordeler_tekst( 'Les alle fordeler', 'See all benefits' ) . ' →</button>';
	echo '</div></template>';

	echo '<dialog id="trf-panel" class="trf-panel" aria-labelledby="trf-tittel">';
	echo '<div class="trf-topp"><h2 id="trf-tittel">' . trent_fordeler_tekst( 'Fordeler', 'Benefits' ) . '</h2>';
	echo '<form method="dialog"><button class="trf-lukk" aria-label="Lukk / Close">×</button></form></div><ul>';
	foreach ( $liste as $f ) {
		echo '<li>' . trent_fordeler_ikon( $f[0] ) . '<div><strong>' . trent_fordeler_tekst( ...$f[1] ) . '</strong><p>' . trent_fordeler_tekst( ...$f[2] ) . '</p></div></li>';
	}
	echo '</ul></dialog>';
}
add_action( 'wp_footer', 'trent_fordeler_footer', 5 );
