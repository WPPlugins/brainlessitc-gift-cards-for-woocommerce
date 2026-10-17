<?php
/**
 * Uninstall cleanup: removes data ONLY when "Remove data on uninstall" is enabled.
 *
 * Deleting the plugin to reinstall it keeps every gift card and setting by
 * default.
 *
 * There is intentionally no uninstall.php: the Freemius SDK registers the
 * uninstall hook and fires `after_uninstall`, where this cleanup runs. When the
 * SDK is not configured the cleanup is registered with register_uninstall_hook()
 * on activation instead.
 *
 * @package BrainlessITC\GiftCards
 */

defined( 'ABSPATH' ) || exit;

/**
 * Whether another copy of the plugin (another folder with the same main file)
 * is still installed and uses the same data.
 *
 * @return bool
 */
function bitcgc_other_copy_installed() {
	$this_dir = basename( dirname( __DIR__ ) );
	foreach ( (array) glob( WP_PLUGIN_DIR . '/*/brainlessitc-gift-cards-for-woocommerce.php' ) as $file ) {
		if ( basename( dirname( (string) $file ) ) !== $this_dir ) {
			return true;
		}
	}
	return false;
}

/**
 * Remove data for the current site.
 */
function bitcgc_uninstall_site() {
	global $wpdb;

	if ( 'yes' !== get_option( 'bitcgc_delete_data', 'no' ) ) {
		return;
	}

	foreach ( array( 'bitcgc_transactions', 'bitcgc_cards' ) as $table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
	}

	// Plugin options, WooCommerce email settings of our emails and transients.
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'bitcgc\\_%' OR option_name LIKE 'woocommerce\\_bitcgc\\_%' OR option_name LIKE '\\_transient\\_bitcgc\\_%' OR option_name LIKE '\\_transient\\_timeout\\_bitcgc\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( '', array(), 'bitcgc' );
	}

	wp_cache_flush();
}

/**
 * Uninstall callback (all sites on multisite).
 */
function bitcgc_uninstall_cleanup() {
	// Keep the data while another copy of the plugin is still installed: it uses the same data.
	if ( bitcgc_other_copy_installed() ) {
		return;
	}

	if ( is_multisite() ) {
		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site_id ) {
			switch_to_blog( $site_id );
			bitcgc_uninstall_site();
			restore_current_blog();
		}
		return;
	}
	bitcgc_uninstall_site();
}
