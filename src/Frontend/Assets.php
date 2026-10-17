<?php
/**
 * Frontend scripts and styles.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards\Frontend;

use BrainlessITC\GiftCards\Product\GiftCardProduct;
use BrainlessITC\GiftCards\Redemption\CartRedemption;

defined( 'ABSPATH' ) || exit;

/**
 * Registers assets and loads them only where needed.
 */
class Assets {

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'wp_enqueue_scripts', array( $this, 'register' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Register assets.
	 */
	public function register() {
		wp_register_style( 'bitcgc-frontend', BITCGC_URL . 'assets/css/frontend.css', array(), BITCGC_VERSION );
		wp_register_script( 'bitcgc-frontend', BITCGC_URL . 'assets/js/frontend.js', array( 'jquery' ), BITCGC_VERSION, true );
		wp_localize_script(
			'bitcgc-frontend',
			'bitcgcParams',
			array(
				'ajaxUrl'   => \WC_AJAX::get_endpoint( '%%endpoint%%' ),
				'cartNonce' => wp_create_nonce( CartRedemption::NONCE ),
				'i18n'      => array(
					'error'        => __( 'Something went wrong. Please try again.', 'brainlessitc-gift-cards-for-woocommerce' ),
					'enterCode'    => __( 'Please enter a gift card code.', 'brainlessitc-gift-cards-for-woocommerce' ),
					/* translators: %d: number of characters left */
					'charsLeft'    => __( '%d characters left', 'brainlessitc-gift-cards-for-woocommerce' ),
					'invalidEmail' => __( 'Please enter a valid recipient email address.', 'brainlessitc-gift-cards-for-woocommerce' ),
					'pendingCode'  => __( 'Your gift card code is filled in. Click "Apply gift card" to use it.', 'brainlessitc-gift-cards-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Enqueue on gift card product pages, the cart/checkout and pages opened
	 * from the "Shop now" link of a gift card email (to remember the code).
	 */
	public function enqueue() {
		$load = false;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: only decides whether to load the script.
		if ( isset( $_GET['bitcgc_code'] ) ) {
			$load = true;
		} elseif ( is_product() ) {
			$product = wc_get_product( get_queried_object_id() );
			$load    = $product instanceof GiftCardProduct;
		} elseif ( is_cart() || is_checkout() ) {
			$load = true;
		}

		/**
		 * Filter whether the gift card frontend assets load on the current page.
		 *
		 * @param bool $load Load.
		 */
		if ( apply_filters( 'bitcgc_load_frontend_assets', $load ) ) {
			wp_enqueue_style( 'bitcgc-frontend' );
			wp_enqueue_script( 'bitcgc-frontend' );
		}
	}
}
