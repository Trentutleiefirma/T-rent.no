<?php
/**
 * Plugin Name: T-Rent Annonser
 * Description: Oppretter nye utleieannonser som utkast, med samme utleieoppsett som et eksisterende produkt. Publiserer aldri selv.
 * Version: 1.2.0
 * Author: T-Rent
 */

defined( 'ABSPATH' ) || exit;

/** Kjører bare i admin og i planlagte jobber, aldri for vanlige besøkende. */
function trent_annonser_kjor() {
	if ( ! wp_doing_cron() && ! is_admin() ) {
		return;
	}
	foreach ( (array) glob( __DIR__ . '/annonser/*', GLOB_ONLYDIR ) as $mappe ) {
		$nokkel = 'trent_annonse_' . basename( $mappe );
		// add_option lykkes bare én gang, så samme annonse aldri lages to ganger.
		if ( get_option( $nokkel ) || ! add_option( $nokkel, 'Arbeider ...', '', false ) ) {
			continue;
		}
		update_option( $nokkel, trent_annonser_opprett( $mappe ), false );
	}
	trent_annonser_bygg_og_verktoy();
	trent_annonser_rett_dieselvarmer();
}
add_action( 'init', 'trent_annonser_kjor', 999 );

/**
 * Engangsjobb: «Verktøy» får navnet «Bygg & Verktøy», og dieselvarmeren legges der.
 * Adressen til kategorien (verktoy) beholdes, så gamle lenker virker.
 */
function trent_annonser_bygg_og_verktoy() {
	global $wpdb;
	if ( get_option( 'trent_annonser_bygg_verktoy' ) ) {
		return;
	}
	$kategori = get_term_by( 'slug', 'verktoy', 'product_cat' );
	if ( ! $kategori ) {
		return;
	}
	if ( 'Verktøy' === $kategori->name ) {
		wp_update_term( $kategori->term_id, 'product_cat', array( 'name' => 'Bygg & Verktøy' ) );
	}

	// Flisen på framsiden har navnet skrevet inn i selve siden.
	$forside = get_post( (int) get_option( 'page_on_front' ) );
	if ( $forside && false !== strpos( $forside->post_content, '>Verktøy</a>' ) ) {
		// Uten innlogget bruker ville WordPress ellers vasket bort deler av siden.
		kses_remove_filters();
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $forside->ID,
					'post_content' => str_replace( '>Verktøy</a>', '>Bygg &amp; Verktøy</a>', $forside->post_content ),
				)
			)
		);
		kses_init();
	}

	if ( preg_match( '/#(\d+)/', (string) get_option( 'trent_annonse_dieselvarmer-20kw' ), $treff ) && get_post( (int) $treff[1] ) ) {
		$id = (int) $treff[1];
		wp_set_object_terms( $id, array( (int) $kategori->term_id ), 'product_cat' );
		// WordPress viser « - » som lang strek. Skrives direkte, så utleieoppsettet ikke lagres på nytt.
		if ( 'Dieselvarmer 20 kW - byggtørk' === get_post( $id )->post_title ) {
			$wpdb->update( $wpdb->posts, array( 'post_title' => 'Dieselvarmer 20 kW byggtørk' ), array( 'ID' => $id ) );
			clean_post_cache( $id );
		}
		update_option( 'trent_annonser_bygg_verktoy', 'ferdig', false );
	}
}

/** Bytter verdier rekursivt og teller treffene. */
function trent_annonser_bytt( $verdi, $kart, &$treff ) {
	if ( is_array( $verdi ) ) {
		foreach ( $verdi as $k => $v ) {
			$verdi[ $k ] = trent_annonser_bytt( $v, $kart, $treff );
		}
		return $verdi;
	}
	if ( is_numeric( $verdi ) ) {
		$tall = (string) (float) $verdi;
		if ( isset( $kart[ $tall ] ) ) {
			$treff[ $tall ] = true;
			return $kart[ $tall ];
		}
	}
	return $verdi;
}

/** Sant for felter som kobler annonsen til andre maskiner. */
function trent_annonser_er_kobling( $felt, $verdi ) {
	if ( '_product_image_gallery' === $felt || preg_match( '/pric|cost|rate|range|day/i', $felt ) ) {
		return false;
	}
	if ( preg_match( '/linked|kobl|upsell|crosssell|_children$/i', $felt ) ) {
		return true;
	}
	// En ren liste med produktnumre er også en kobling, uansett hva feltet heter.
	if ( is_string( $verdi ) && preg_match( '/^\s*\d+(\s*,\s*\d+)+\s*$/', $verdi ) ) {
		$verdi = explode( ',', $verdi );
	}
	if ( ! is_array( $verdi ) || ! $verdi ) {
		return false;
	}
	foreach ( $verdi as $id ) {
		if ( ! is_numeric( $id ) || 'product' !== get_post_type( (int) $id ) ) {
			return false;
		}
	}
	return true;
}

/** Engangsjobb: fjerner koblede maskiner fra dieselvarmeren og bytter hovedbildet. */
function trent_annonser_rett_dieselvarmer() {
	if ( get_option( 'trent_annonser_rettet_dieselvarmer' ) ) {
		return;
	}
	if ( ! preg_match( '/#(\d+)/', (string) get_option( 'trent_annonse_dieselvarmer-20kw' ), $treff ) ) {
		return;
	}
	$id = (int) $treff[1];
	if ( 'product' !== get_post_type( $id ) || ! add_option( 'trent_annonser_rettet_dieselvarmer', 'Arbeider ...', '', false ) ) {
		return;
	}

	$fjernet = array();
	foreach ( get_post_meta( $id ) as $felt => $verdier ) {
		foreach ( $verdier as $verdi ) {
			if ( trent_annonser_er_kobling( $felt, maybe_unserialize( $verdi ) ) ) {
				delete_post_meta( $id, $felt );
				$fjernet[] = $felt;
				break;
			}
		}
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$tmp = wp_tempnam( '4.jpg' );
	copy( __DIR__ . '/annonser/dieselvarmer-20kw/4.jpg', $tmp );
	$bilde = media_handle_sideload(
		array(
			'name'     => 'dieselvarmer-20kw-forfra.jpg',
			'tmp_name' => $tmp,
		),
		$id,
		'Dieselvarmer 20 kW byggtørk'
	);
	if ( is_wp_error( $bilde ) ) {
		delete_option( 'trent_annonser_rettet_dieselvarmer' );
		return;
	}
	$gammelt = (int) get_post_meta( $id, '_thumbnail_id', true );
	$galleri = array_filter( explode( ',', (string) get_post_meta( $id, '_product_image_gallery', true ) ) );
	update_post_meta( $id, '_thumbnail_id', $bilde );
	update_post_meta( $id, '_product_image_gallery', implode( ',', array_diff( $galleri, array( (string) $gammelt ) ) ) );
	clean_post_cache( $id );

	// Skrives i bildets beskrivelse, så resultatet kan kontrolleres.
	$resultat = 'Koblede felter fjernet: ' . ( $fjernet ? implode( ', ', $fjernet ) : 'ingen funnet' );
	wp_update_post( array( 'ID' => $bilde, 'post_content' => $resultat ) );
	update_option( 'trent_annonser_rettet_dieselvarmer', $resultat, false );
}

/** Kopierer alle metafelter, bortsett fra det som hører til akkurat den gamle annonsen. */
function trent_annonser_kopier_meta( $fra, $til, $priser, $inventar, &$treff ) {
	$hopp = '/^(_edit_|_wp_old|_thumbnail_id$|_product_image_gallery$|_sku$|_global_unique_id$|total_sales$|_wc_(average_rating|rating_count|review_count)|_yoast|_wc_gla|_oembed)|availab|maskin|sms/i';
	foreach ( get_post_meta( $fra ) as $felt => $verdier ) {
		if ( preg_match( $hopp, $felt ) ) {
			continue;
		}
		foreach ( $verdier as $verdi ) {
			$verdi = maybe_unserialize( $verdi );
			if ( trent_annonser_er_kobling( $felt, $verdi ) ) {
				continue;
			}
			if ( preg_match( '/pric|cost|rate|range/i', $felt ) ) {
				$verdi = trent_annonser_bytt( $verdi, $priser, $treff );
			} elseif ( $inventar && false !== stripos( $felt, 'inventory' ) ) {
				$ubrukt = array();
				$verdi  = trent_annonser_bytt( $verdi, $inventar, $ubrukt );
			}
			add_post_meta( $til, $felt, wp_slash( $verdi ) );
		}
	}
}

function trent_annonser_opprett( $mappe ) {
	global $wpdb;

	$data = json_decode( (string) file_get_contents( $mappe . '/annonse.json' ), true );
	if ( ! $data ) {
		return 'Feil: annonsefilen kunne ikke leses.';
	}
	$mal = get_page_by_path( $data['mal_slug'], OBJECT, 'product' );
	if ( ! $mal ) {
		return 'Feil: fant ikke produktet som skulle brukes som mal.';
	}

	$tabell   = $wpdb->prefix . 'rnb_inventory_product';
	$koblet   = $wpdb->get_col( $wpdb->prepare( "SELECT inventory FROM {$tabell} WHERE product = %d", $mal->ID ) );
	if ( ! $koblet ) {
		$koblet = (array) get_post_meta( $mal->ID, '_redq_product_inventory', true );
	}
	$koblet = array_filter( array_map( 'absint', $koblet ) );
	if ( ! $koblet ) {
		return 'Feil: malen har ikke noe utleieinventar.';
	}

	$tekst = implode( "\n\n", $data['beskrivelse'] );
	$ny    = wp_insert_post(
		wp_slash(
			array(
				'post_type'    => 'product',
				'post_status'  => 'draft',
				'post_title'   => $data['tittel'],
				'post_content' => $tekst,
				'post_excerpt' => $mal->post_excerpt,
				'post_author'  => $mal->post_author,
			)
		),
		true
	);
	if ( is_wp_error( $ny ) ) {
		return 'Feil: kunne ikke opprette utkastet.';
	}
	$opprettet = array( $ny );

	// Produkttypen må være den samme. Kategori velger du selv.
	foreach ( array( 'product_type', 'product_shipping_class' ) as $tax ) {
		$termer = wp_get_object_terms( $mal->ID, $tax, array( 'fields' => 'ids' ) );
		if ( ! is_wp_error( $termer ) && $termer ) {
			wp_set_object_terms( $ny, array_map( 'intval', $termer ), $tax );
		}
	}

	// Eget inventar, slik at kalenderen ikke deles med malen.
	$priser  = $data['priser'];
	$treff   = array();
	$kobling = array();
	$dep     = $data['depositum'];
	$byttet  = false;
	foreach ( $koblet as $gammel ) {
		$inv = get_post( $gammel );
		if ( ! $inv ) {
			continue;
		}
		$nytt = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => $inv->post_type,
					'post_status' => $inv->post_status,
					'post_title'  => $data['tittel'],
					'post_author' => $inv->post_author,
				)
			)
		);
		if ( ! $nytt ) {
			continue;
		}
		$opprettet[]        = $nytt;
		$kobling[ $gammel ] = $nytt;
		foreach ( get_object_taxonomies( $inv->post_type ) as $tax ) {
			$termer = wp_get_object_terms( $gammel, $tax, array( 'fields' => 'ids' ) );
			if ( ! is_wp_error( $termer ) && $termer ) {
				$termer = array_map( 'intval', $termer );
				$plass  = array_search( (int) $dep['fra'], $termer, true );
				if ( false !== $plass && term_exists( (int) $dep['til'], $tax ) ) {
					$termer[ $plass ] = (int) $dep['til'];
					$byttet           = true;
				}
				wp_set_object_terms( $nytt, $termer, $tax );
			}
		}
		trent_annonser_kopier_meta( $gammel, $nytt, $priser, array(), $treff );
	}

	trent_annonser_kopier_meta( $mal->ID, $ny, $priser, $kobling, $treff );

	// Uten riktige priser og riktig depositum beholdes ingenting.
	if ( ! $kobling || ! $byttet || count( $treff ) !== count( $priser ) ) {
		foreach ( $opprettet as $id ) {
			wp_delete_post( $id, true );
		}
		return 'Feil: fant ikke prisene eller depositumet i malen, så ingenting ble opprettet.';
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$bilder = array();
	foreach ( $data['bilder'] as $i => $fil ) {
		$tmp = wp_tempnam( $fil );
		copy( $mappe . '/' . $fil, $tmp );
		$id = media_handle_sideload(
			array(
				'name'     => basename( $mappe ) . '-' . ( $i + 1 ) . '.jpg',
				'tmp_name' => $tmp,
			),
			$ny,
			$data['tittel']
		);
		if ( ! is_wp_error( $id ) ) {
			$bilder[] = $id;
		}
	}
	if ( $bilder ) {
		update_post_meta( $ny, '_thumbnail_id', $bilder[0] );
		update_post_meta( $ny, '_product_image_gallery', implode( ',', array_slice( $bilder, 1 ) ) );
	}

	if ( function_exists( 'wc_get_product' ) ) {
		$produkt = wc_get_product( $ny );
		if ( $produkt ) {
			$produkt->save();
		}
	}
	foreach ( $kobling as $nytt ) {
		$wpdb->delete( $tabell, array( 'product' => $ny, 'inventory' => $nytt ) );
		$wpdb->insert( $tabell, array( 'inventory' => $nytt, 'product' => $ny ) );
	}

	return sprintf( 'Utkast #%d er opprettet med %d bilder.', $ny, count( $bilder ) );
}

function trent_annonser_melding() {
	if ( ! current_user_can( 'edit_products' ) ) {
		return;
	}
	$skjerm = get_current_screen();
	if ( ! $skjerm || 'edit-product' !== $skjerm->id ) {
		return;
	}
	foreach ( (array) glob( __DIR__ . '/annonser/*', GLOB_ONLYDIR ) as $mappe ) {
		$status = get_option( 'trent_annonse_' . basename( $mappe ) );
		if ( $status ) {
			echo '<div class="notice notice-info"><p>T-Rent Annonser - ' . esc_html( basename( $mappe ) . ': ' . $status ) . '</p></div>';
		}
	}
}
add_action( 'admin_notices', 'trent_annonser_melding' );
