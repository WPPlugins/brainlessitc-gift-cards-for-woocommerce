<?php
/**
 * Script integration for the Cart and Checkout blocks.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards\Blocks;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;
use BrainlessITC\GiftCards\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the gift card field for the Cart and Checkout blocks.
 */
class CheckoutIntegration implements IntegrationInterface {

	/**
	 * Integration name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'bitcgc-gift-cards';
	}

	/**
	 * Register scripts.
	 */
	public function initialize() {
		$asset = array(
			'dependencies' => array( 'wc-blocks-checkout', 'wc-settings', 'wp-plugins', 'wp-element', 'wp-i18n', 'wp-data' ),
			'version'      => BITCGC_VERSION,
		);
		wp_register_script( 'bitcgc-blocks-checkout', BITCGC_URL . 'assets/js/blocks-checkout.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'bitcgc-blocks-checkout', 'brainlessitc-gift-cards-for-woocommerce', BITCGC_PATH . 'languages' );
		wp_register_style( 'bitcgc-blocks-checkout', BITCGC_URL . 'assets/css/frontend.css', array(), BITCGC_VERSION );
		wp_enqueue_style( 'bitcgc-blocks-checkout' );
	}

	/**
	 * Frontend script handles.
	 *
	 * @return string[]
	 */
	public function get_script_handles() {
		return array( 'bitcgc-blocks-checkout' );
	}

	/**
	 * Editor script handles.
	 *
	 * @return string[]
	 */
	public function get_editor_script_handles() {
		return array();
	}

	/**
	 * Data for the script (available as wc.wcSettings.getSetting( 'bitcgc-gift-cards_data' )).
	 *
	 * @return array
	 */
	public function get_script_data() {
		return array(
			'cartForm'     => Settings::enabled( 'cart_form' ),
			'checkoutForm' => Settings::enabled( 'checkout_form' ),
		);
	}
}
