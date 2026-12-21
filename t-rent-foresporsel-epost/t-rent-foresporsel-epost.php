<?php
/**
 * Plugin Name: T-Rent Forespørsel fra e-post
 * Description: Knappene «Godkjenn» og «Avslå» i e-posten om nye RnB-forespørsler, med valgfri begrunnelse ved avslag. Ingen innlogging nødvendig.
 * Version: 1.0.0
 * Author: T-Rent
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Text Domain: t-rent-foresporsel-epost
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/class-quote-email-actions.php';

add_action('plugins_loaded', static function () {
    if (!class_exists('WooCommerce') || !defined('RNB_VERSION')) {
        add_action('admin_notices', static function () {
            echo '<div class="notice notice-warning"><p><strong>T-Rent Forespørsel fra e-post krever WooCommerce og RnB.</strong></p></div>';
        });
        return;
    }

    \TRent_Foresporsel\Quote_Email_Actions::init();
}, 30);
