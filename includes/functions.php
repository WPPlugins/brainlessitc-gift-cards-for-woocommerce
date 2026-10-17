<?php
/**
 * Public helper functions.
 *
 * @package BrainlessITC\GiftCards
 */

defined( 'ABSPATH' ) || exit;

use BrainlessITC\GiftCards\Plugin;

/**
 * Main plugin instance.
 *
 * @return Plugin
 */
function bitcgc() {
	return Plugin::instance();
}

/**
 * Get a plugin setting (stored as the WooCommerce option "bitcgc_{$key}").
 *
 * @param string $key Setting key without prefix.
 * @return mixed
 */
function bitcgc_get_option( $key ) {
	return \BrainlessITC\GiftCards\Settings::get( $key );
}

/**
 * Get a gift card by ID or code.
 *
 * @param int|string $id_or_code Card ID or code.
 * @return \BrainlessITC\GiftCards\Card\Card|null
 */
function bitcgc_get_card( $id_or_code ) {
	$repo = bitcgc()->cards;
	if ( is_numeric( $id_or_code ) && (int) $id_or_code > 0 && (string) (int) $id_or_code === (string) $id_or_code ) {
		return $repo->find( (int) $id_or_code );
	}
	return $repo->find_by_code( (string) $id_or_code );
}

/**
 * Normalize a code typed by a customer for lookups: uppercase letters and digits only.
 *
 * @param string $code Raw code.
 * @return string
 */
function bitcgc_lookup_code( $code ) {
	return (string) preg_replace( '/[^A-Z0-9]/', '', strtoupper( (string) $code ) );
}

/**
 * Sanitize a code for display/storage: uppercase letters, digits and dashes.
 *
 * @param string $code Raw code.
 * @return string
 */
function bitcgc_sanitize_code( $code ) {
	$code = strtoupper( trim( (string) $code ) );
	$code = (string) preg_replace( '/\s+/', '', $code );
	$code = (string) preg_replace( '/[^A-Z0-9\-]/', '', $code );
	return substr( trim( $code, '-' ), 0, 64 );
}

/**
 * Mask a code, keeping only the last 4 characters visible.
 *
 * @param string $code Code.
 * @return string
 */
function bitcgc_mask_code( $code ) {
	$plain = bitcgc_lookup_code( $code );
	if ( strlen( $plain ) <= 4 ) {
		return $plain;
	}
	return '••••' . substr( $plain, -4 );
}

/**
 * Round an amount to the store's price decimals.
 *
 * @param float|string $amount Amount.
 * @return float
 */
function bitcgc_round( $amount ) {
	return round( (float) $amount, wc_get_price_decimals() );
}

/**
 * Format an amount as a plain text price (no HTML), e.g. for scripts and plain emails.
 *
 * @param float  $amount   Amount.
 * @param string $currency Currency code (defaults to the store currency).
 * @return string
 */
function bitcgc_plain_price( $amount, $currency = '' ) {
	$args = $currency ? array( 'currency' => $currency ) : array();
	return html_entity_decode( wp_strip_all_tags( wc_price( $amount, $args ) ), ENT_QUOTES, get_bloginfo( 'charset' ) );
}

/**
 * Image shown on a gift card: product image or the default image.
 *
 * @param \BrainlessITC\GiftCards\Card\Card|null $card Card.
 * @return string URL or empty string.
 */
function bitcgc_card_image_url( $card ) {
	$image_id = 0;
	if ( $card ) {
		$product = $card->get( 'product_id' ) ? wc_get_product( (int) $card->get( 'product_id' ) ) : null;
		if ( $product && $product->get_image_id() ) {
			$image_id = (int) $product->get_image_id();
		}
	}
	if ( ! $image_id ) {
		$image_id = (int) bitcgc_get_option( 'default_image_id' );
	}
	$url = $image_id ? wp_get_attachment_image_url( $image_id, 'woocommerce_single' ) : '';

	/**
	 * Filter the gift card image URL used in emails.
	 *
	 * @param string                                 $url  URL.
	 * @param \BrainlessITC\GiftCards\Card\Card|null $card Card.
	 */
	return (string) apply_filters( 'bitcgc_card_image_url', $url ? $url : '', $card );
}

/**
 * "Shop now" link of the gift card email. When enabled, the link carries the
 * code so the browser can remember it and fill it in on the cart and checkout.
 * Nothing is changed by opening the link: the customer applies the card with
 * the regular (nonce protected) form.
 *
 * @param \BrainlessITC\GiftCards\Card\Card|null $card Card.
 * @return string
 */
function bitcgc_card_redeem_url( $card ) {
	$shop = wc_get_page_permalink( 'shop' );
	if ( ! $card || 'yes' !== bitcgc_get_option( 'apply_link' ) ) {
		return $shop;
	}
	return add_query_arg( 'bitcgc_code', rawurlencode( $card->get_code() ), $shop );
}

/**
 * Load a template, overridable from `yourtheme/brainlessitc-gift-cards-for-woocommerce/`.
 *
 * @param string $template_name Relative template path.
 * @param array  $args          Variables for the template.
 */
function bitcgc_get_template( $template_name, array $args = array() ) {
	/**
	 * Filter the default (plugin) template directory for a template.
	 *
	 * @param string $path          Directory with trailing slash.
	 * @param string $template_name Template name.
	 */
	$default_path = apply_filters( 'bitcgc_template_default_path', BITCGC_PATH . 'templates/', $template_name );
	wc_get_template( $template_name, $args, 'brainlessitc-gift-cards-for-woocommerce/', $default_path );
}

/**
 * Render a template into a string.
 *
 * @param string $template_name Relative template path.
 * @param array  $args          Variables.
 * @return string
 */
function bitcgc_get_template_html( $template_name, array $args = array() ) {
	ob_start();
	bitcgc_get_template( $template_name, $args );
	return (string) ob_get_clean();
}

/**
 * Current UTC time as MySQL datetime.
 *
 * @return string
 */
function bitcgc_now() {
	return gmdate( 'Y-m-d H:i:s' );
}

/**
 * Format a stored UTC datetime for display in the site timezone.
 *
 * @param string|null $datetime UTC datetime (Y-m-d H:i:s).
 * @param bool        $with_time Include the time.
 * @return string
 */
function bitcgc_format_date( $datetime, $with_time = false ) {
	if ( empty( $datetime ) || '0000-00-00 00:00:00' === $datetime ) {
		return '';
	}
	$timestamp = strtotime( $datetime . ' UTC' );
	if ( ! $timestamp ) {
		return '';
	}
	$format = wc_date_format() . ( $with_time ? ' ' . wc_time_format() : '' );
	return wp_date( $format, $timestamp );
}

/**
 * Activation callback used when another copy of the plugin is running and
 * Freemius is not configured: deactivate the other copy.
 */
function bitcgc_deactivate_other_copy() {
	if ( defined( 'BITCGC_BASENAME' ) && is_plugin_active( BITCGC_BASENAME ) ) {
		deactivate_plugins( BITCGC_BASENAME, true );
	}
}

/**
 * Deactivation: stop the plugin's background jobs, if any. Data is kept.
 */
function bitcgc_deactivate() {
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( '', array(), 'bitcgc' );
	}
}

/**
 * Without the Freemius SDK (which registers its own uninstall hook and then
 * runs our cleanup), register the cleanup with WordPress directly.
 */
function bitcgc_register_uninstall_fallback() {
	if ( ! bitcgc_fs() ) {
		register_uninstall_hook( BITCGC_FILE, 'bitcgc_uninstall_cleanup' );
	}
}
