<?php
/**
 * Plugin Name:          Gift Cards, Gift Certificates & Store Credit for WooCommerce – BrainlessITC
 * Plugin URI:           https://brainlessitc.github.io/wpplugins/brainlessitc-gift-cards-for-woocommerce/
 * Description:          Sell digital gift cards in your store. Customers pick an amount, add a personal message and the recipient gets the code by email. Gift cards can be redeemed on the classic and block cart and checkout, with partial balances.
 * Version:              1.0.2
 * Author:               BrainlessITC
 * Author URI:           https://brainlessitc.github.io/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          brainlessitc-gift-cards-for-woocommerce
 * Domain Path:          /languages
 * Requires at least:    6.4
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.5
 * WC tested up to:      11.1
 *
 * @package BrainlessITC\GiftCards
 */

defined( 'ABSPATH' ) || exit;

/*
 * Only one copy of the plugin can run at a time: when another copy is already
 * loaded, activating this one deactivates it.
 */
if ( defined( 'BITCGC_FILE' ) ) {
	if ( function_exists( 'bitcgc_fs' ) && bitcgc_fs() ) {
		bitcgc_fs()->set_basename( false, __FILE__ );
	} else {
		register_activation_hook( __FILE__, 'bitcgc_deactivate_other_copy' );
	}
	return;
}

define( 'BITCGC_VERSION', '1.0.2' );
define( 'BITCGC_DB_VERSION', '1.0.0' );
define( 'BITCGC_FILE', __FILE__ );
define( 'BITCGC_PATH', plugin_dir_path( __FILE__ ) );
define( 'BITCGC_URL', plugin_dir_url( __FILE__ ) );
define( 'BITCGC_BASENAME', plugin_basename( __FILE__ ) );
define( 'BITCGC_MIN_WC', '8.5' );

require_once BITCGC_PATH . 'src/Autoloader.php';
\BrainlessITC\GiftCards\Autoloader::register( 'BrainlessITC\\GiftCards\\', BITCGC_PATH . 'src/' );

require_once BITCGC_PATH . 'includes/functions.php';
require_once BITCGC_PATH . 'includes/cleanup.php';
require_once BITCGC_PATH . 'includes/freemius.php';
require_once BITCGC_PATH . 'includes/upgrade-box.php';

register_activation_hook( __FILE__, array( '\BrainlessITC\GiftCards\Install', 'activate' ) );
register_activation_hook( __FILE__, 'bitcgc_register_uninstall_fallback' );
register_deactivation_hook( __FILE__, 'bitcgc_deactivate' );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', BITCGC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', BITCGC_FILE, true );
		}
	}
);

add_action( 'plugins_loaded', array( '\BrainlessITC\GiftCards\Plugin', 'boot' ), 5 );
