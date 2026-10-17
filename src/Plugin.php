<?php
/**
 * Main plugin bootstrap.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards;

use BrainlessITC\GiftCards\Card\CardRepository;
use BrainlessITC\GiftCards\Emails\Emails;
use BrainlessITC\GiftCards\Redemption\CartRedemption;
use BrainlessITC\GiftCards\Redemption\OrderRedemption;

defined( 'ABSPATH' ) || exit;

/**
 * Service container / bootstrapper.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Card repository.
	 *
	 * @var CardRepository
	 */
	public $cards;

	/**
	 * Cart redemption.
	 *
	 * @var CartRedemption
	 */
	public $cart;

	/**
	 * Order redemption.
	 *
	 * @var OrderRedemption
	 */
	public $orders;

	/**
	 * Emails / delivery.
	 *
	 * @var Emails
	 */
	public $emails;

	/**
	 * Purchase flow.
	 *
	 * @var Product\Purchase
	 */
	public $purchase;

	/**
	 * Card issuer.
	 *
	 * @var Orders\Issuer
	 */
	public $issuer;

	/**
	 * Get the instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Boot on plugins_loaded.
	 */
	public static function boot() {
		if ( ! self::woocommerce_ready() ) {
			add_action( 'admin_notices', array( __CLASS__, 'woocommerce_missing_notice' ) );
			return;
		}
		self::instance()->init();
	}

	/**
	 * Whether a supported WooCommerce is active.
	 *
	 * @return bool
	 */
	public static function woocommerce_ready() {
		return class_exists( 'WooCommerce' ) && defined( 'WC_VERSION' ) && version_compare( WC_VERSION, BITCGC_MIN_WC, '>=' );
	}

	/**
	 * Admin notice when WooCommerce is missing or too old.
	 */
	public static function woocommerce_missing_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>';
		/* translators: %s: minimum WooCommerce version. */
		echo esc_html( sprintf( __( 'BrainlessITC Gift Cards requires WooCommerce %s or newer to be installed and active.', 'brainlessitc-gift-cards-for-woocommerce' ), BITCGC_MIN_WC ) );
		echo '</p></div>';
	}

	/**
	 * Wire up services.
	 */
	private function init() {
		Install::init();

		$this->cards    = new CardRepository();
		$this->cart     = new CartRedemption( $this->cards );
		$this->orders   = new OrderRedemption( $this->cards, $this->cart );
		$this->emails   = new Emails( $this->cards );
		$this->purchase = new Product\Purchase();
		$this->issuer   = new Orders\Issuer( $this->cards );

		( new Product\ProductType() )->hooks();
		$this->purchase->hooks();
		$this->issuer->hooks();
		$this->cart->hooks();
		$this->orders->hooks();
		$this->emails->hooks();
		( new Blocks\StoreApi( $this->cart ) )->hooks();
		( new Frontend\Assets() )->hooks();
		( new Frontend\BalanceChecker( $this->cards ) )->hooks();
		( new Privacy( $this->cards ) )->hooks();

		if ( is_admin() ) {
			( new Admin\Admin( $this->cards, $this->emails ) )->hooks();
		}

		/**
		 * Fires once the plugin is fully loaded.
		 *
		 * @param Plugin $plugin Plugin instance.
		 */
		do_action( 'bitcgc_loaded', $this );
	}

	/**
	 * Prevent cloning.
	 */
	private function __clone() {}
}
