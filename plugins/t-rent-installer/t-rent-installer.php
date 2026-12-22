<?php
/**
 * Plugin Name: T-Rent Installatør
 * Description: Henter T-Rent-utvidelser fra GitHub, installerer, oppdaterer og aktiverer dem automatisk. Deaktiver denne for å stoppe.
 * Version: 1.1.0
 * Author: T-Rent
 */

defined( 'ABSPATH' ) || exit;

define( 'TRENT_INSTALLER_KILDE', 'https://raw.githubusercontent.com/Trentutleiefirma/T-rent.no/main/releases/' );

function trent_installer_intervall( $schedules ) {
	$schedules['trent_fem_min'] = array( 'interval' => 300, 'display' => 'Hvert 5. minutt' );
	return $schedules;
}
add_filter( 'cron_schedules', 'trent_installer_intervall' );

function trent_installer_planlegg() {
	if ( ! wp_next_scheduled( 'trent_installer_kjor' ) ) {
		wp_schedule_event( time(), 'trent_fem_min', 'trent_installer_kjor' );
	}
}
add_action( 'init', 'trent_installer_planlegg' );

function trent_installer_stopp() {
	wp_clear_scheduled_hook( 'trent_installer_kjor' );
}
register_deactivation_hook( __FILE__, 'trent_installer_stopp' );

/** Uten dette kan besøkende se gamle sider fra hurtigbufferen etter en oppdatering. */
function trent_installer_tom_buffer() {
	do_action( 'cache_enabler_clear_complete_cache' );
}

/** Tømmer én gang etter at installatøren selv er oppdatert. */
function trent_installer_etter_egen_oppdatering() {
	if ( '1.1.0' !== get_option( 'trent_installer_buffer' ) ) {
		update_option( 'trent_installer_buffer', '1.1.0', false );
		trent_installer_tom_buffer();
	}
}
add_action( 'init', 'trent_installer_etter_egen_oppdatering', 1000 );

/** Går gjennom listen på GitHub. Returnerer én linje per hendelse. */
function trent_installer_kjor() {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

	$svar = wp_remote_get( TRENT_INSTALLER_KILDE . 'manifest.json', array( 'timeout' => 15 ) );
	if ( is_wp_error( $svar ) || 200 !== wp_remote_retrieve_response_code( $svar ) ) {
		return trent_installer_logg( array( 'Fikk ikke hentet listen fra GitHub.' ) );
	}
	$liste = json_decode( wp_remote_retrieve_body( $svar ), true );
	if ( ! is_array( $liste ) ) {
		return trent_installer_logg( array( 'Listen på GitHub kunne ikke leses.' ) );
	}

	wp_clean_plugins_cache();
	$installert = get_plugins();
	$feilet     = (array) get_option( 'trent_installer_feilet', array() );
	$linjer     = array();
	$endret     = false;

	foreach ( $liste as $slug => $versjon ) {
		// Bare egne utvidelser, aldri andres.
		if ( ! preg_match( '/^t-rent-[a-z0-9-]+$/', $slug ) || ! is_string( $versjon ) ) {
			continue;
		}
		$fil    = "$slug/$slug.php";
		$finnes = isset( $installert[ $fil ] );
		if ( $finnes && version_compare( $installert[ $fil ]['Version'], $versjon, '>=' ) ) {
			continue;
		}
		if ( isset( $feilet[ $slug ] ) && $feilet[ $slug ] === $versjon ) {
			continue; // Ikke prøv samme ødelagte versjon om og om igjen.
		}

		// Merkes før forsøket, slik at en krasj ikke gjentas.
		$feilet[ $slug ] = $versjon;
		update_option( 'trent_installer_feilet', $feilet, false );

		// En utvidelse du selv har slått av, forblir av.
		$aktiver  = ! $finnes || is_plugin_active( $fil );
		$upgrader = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
		$resultat = $upgrader->install( TRENT_INSTALLER_KILDE . $slug . '.zip', array( 'overwrite_package' => true ) );
		if ( true !== $resultat ) {
			$linjer[] = "$slug $versjon: installasjonen feilet.";
			continue;
		}

		wp_clean_plugins_cache();
		if ( $aktiver && ! is_plugin_active( $fil ) ) {
			$feil = activate_plugin( $fil );
			if ( is_wp_error( $feil ) ) {
				$linjer[] = "$slug $versjon: installert, men kunne ikke aktiveres.";
				continue;
			}
		}

		$endret = true;
		unset( $feilet[ $slug ] );
		update_option( 'trent_installer_feilet', $feilet, false );
		$linjer[] = "$slug $versjon: " . ( $finnes ? 'oppdatert.' : 'installert og aktivert.' );
	}

	if ( $endret ) {
		trent_installer_tom_buffer();
	}

	return trent_installer_logg( $linjer );
}
add_action( 'trent_installer_kjor', 'trent_installer_kjor' );

function trent_installer_logg( $linjer ) {
	if ( $linjer ) {
		$logg = (array) get_option( 'trent_installer_logg', array() );
		foreach ( $linjer as $linje ) {
			array_unshift( $logg, current_time( 'd.m.Y H:i' ) . ' - ' . $linje );
		}
		update_option( 'trent_installer_logg', array_slice( $logg, 0, 30 ), false );
	}
	return $linjer;
}

function trent_installer_meny() {
	add_management_page( 'T-Rent utvidelser', 'T-Rent utvidelser', 'install_plugins', 'trent-installer', 'trent_installer_side' );
}
add_action( 'admin_menu', 'trent_installer_meny' );

function trent_installer_side() {
	if ( ! current_user_can( 'install_plugins' ) ) {
		return;
	}
	if ( isset( $_POST['trent_hent'] ) && check_admin_referer( 'trent_hent' ) ) {
		delete_option( 'trent_installer_feilet' );
		trent_installer_kjor();
	}
	echo '<div class="wrap"><h1>T-Rent utvidelser</h1><p>Sjekkes automatisk hvert 5. minutt når siden har besøk.</p>';
	echo '<form method="post">';
	wp_nonce_field( 'trent_hent' );
	echo '<p><button class="button button-primary" name="trent_hent" value="1">Hent nå</button></p></form><ul>';
	foreach ( (array) get_option( 'trent_installer_logg', array() ) as $linje ) {
		echo '<li>' . esc_html( $linje ) . '</li>';
	}
	echo '</ul></div>';
}
