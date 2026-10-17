<?php
/**
 * Freemius SDK integration.
 *
 * Used for the optional usage-data opt-in and the upgrade page. Nothing is
 * sent unless the site owner opts in.
 *
 * The SDK is only loaded when the product ID and public key are set.
 *
 * @package BrainlessITC\GiftCards
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'BITCGC_FS_ID' ) ) {
	define( 'BITCGC_FS_ID', '41334' );
}
if ( ! defined( 'BITCGC_FS_PUBLIC_KEY' ) ) {
	define( 'BITCGC_FS_PUBLIC_KEY', 'pk_0d783c50da1d386e4f32592232a9d' );
}

if ( ! function_exists( 'bitcgc_fs' ) ) {
	/**
	 * Freemius instance, or null when the SDK is not configured.
	 *
	 * @return \Freemius|null
	 */
	function bitcgc_fs() {
		global $bitcgc_fs;

		if ( isset( $bitcgc_fs ) ) {
			return $bitcgc_fs ? $bitcgc_fs : null;
		}

		$sdk = BITCGC_PATH . 'vendor/freemius/wordpress-sdk/start.php';
		if ( '' === BITCGC_FS_ID || '' === BITCGC_FS_PUBLIC_KEY || ! is_readable( $sdk ) ) {
			$bitcgc_fs = false;
			return null;
		}

		require_once $sdk;

		$bitcgc_fs = fs_dynamic_init(
			array(
				'id'                  => BITCGC_FS_ID,
				'slug'                => 'brainlessitc-gift-cards-for-woocommerce',
				'premium_slug'        => 'brainlessitc-gift-cards-for-woocommerce-pro',
				'type'                => 'plugin',
				'public_key'          => BITCGC_FS_PUBLIC_KEY,
				'is_premium'          => false,
				'premium_suffix'      => 'Pro',
				'has_premium_version' => true,
				'has_addons'          => false,
				'has_paid_plans'      => true,
				'is_org_compliant'    => true,
				'trial'               => array(
					'days'               => 14,
					'is_require_payment' => false,
				),
				'menu'                => array(
					'slug'       => 'bitcgc-gift-cards',
					'first-path' => 'admin.php?page=bitcgc-gift-cards',
					'contact'    => false,
					'support'    => false,
				),
			)
		);

		return $bitcgc_fs;
	}

	if ( bitcgc_fs() ) {
		// Product icon on the SDK screens (opt-in, license activation).
		bitcgc_fs()->add_filter(
			'plugin_icon',
			static function () {
				return BITCGC_PATH . 'assets/images/icon.png';
			}
		);

		// Data cleanup on uninstall (replaces uninstall.php, which the SDK does not allow).
		bitcgc_fs()->add_action( 'after_uninstall', 'bitcgc_uninstall_cleanup' );

		/**
		 * Fires once the Freemius SDK is initiated.
		 */
		do_action( 'bitcgc_fs_loaded' );
	}
}
