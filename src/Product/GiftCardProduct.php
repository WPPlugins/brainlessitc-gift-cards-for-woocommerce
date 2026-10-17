<?php
/**
 * Gift card product class.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards\Product;

use BrainlessITC\GiftCards\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * "Gift card" product type. Customers choose one of the configured amounts;
 * the stored price is the lowest amount (used for sorting and filters).
 */
class GiftCardProduct extends \WC_Product_Simple {

	const TYPE = 'bitcgc_gift_card';

	/**
	 * Product type.
	 *
	 * @return string
	 */
	public function get_type() {
		return self::TYPE;
	}

	/**
	 * Preset amounts.
	 *
	 * @return float[]
	 */
	public function get_amounts() {
		$amounts = Settings::parse_amounts( $this->get_meta( '_bitcgc_amounts' ) );

		/**
		 * Filter the preset amounts of a gift card product.
		 *
		 * @param float[]         $amounts Amounts.
		 * @param GiftCardProduct $product Product.
		 */
		return (array) apply_filters( 'bitcgc_product_amounts', $amounts, $this );
	}

	/**
	 * Whether an amount is valid for this product.
	 *
	 * @param float $amount Amount.
	 * @return bool
	 */
	public function is_valid_amount( $amount ) {
		$amount = bitcgc_round( $amount );
		$valid  = false;
		if ( $amount > 0 ) {
			foreach ( $this->get_amounts() as $preset ) {
				if ( abs( $preset - $amount ) < 0.00001 ) {
					$valid = true;
					break;
				}
			}
		}

		/**
		 * Filter whether an amount can be bought with this product.
		 *
		 * @param bool            $valid   Valid.
		 * @param float           $amount  Amount.
		 * @param GiftCardProduct $product Product.
		 */
		return $amount > 0 && (bool) apply_filters( 'bitcgc_is_valid_amount', $valid, $amount, $this );
	}

	/**
	 * Whether the product offers at least one amount to buy.
	 *
	 * @return bool
	 */
	public function has_amounts() {
		/**
		 * Filter whether a gift card product offers amounts to buy.
		 *
		 * @param bool            $has     Has amounts.
		 * @param GiftCardProduct $product Product.
		 */
		return (bool) apply_filters( 'bitcgc_product_has_amounts', (bool) $this->get_amounts(), $this );
	}

	/**
	 * Can be bought when it has amounts.
	 *
	 * @return bool
	 */
	public function is_purchasable() {
		$purchasable = $this->exists()
			&& ( 'publish' === $this->get_status() || current_user_can( 'edit_post', $this->get_id() ) )
			&& $this->has_amounts();

		return (bool) apply_filters( 'woocommerce_is_purchasable', $purchasable, $this );
	}

	/**
	 * Gift cards are virtual (no shipping).
	 *
	 * @param string $context View or edit.
	 * @return bool
	 */
	public function get_virtual( $context = 'view' ) {
		if ( 'view' !== $context ) {
			return parent::get_virtual( $context );
		}
		/**
		 * Filter whether a gift card product is virtual (no shipping).
		 *
		 * @param bool            $virtual Virtual.
		 * @param GiftCardProduct $product Product.
		 */
		return (bool) apply_filters( 'bitcgc_product_is_virtual', true, $this );
	}

	/**
	 * The amount has to be chosen on the product page.
	 *
	 * @return string
	 */
	public function add_to_cart_url() {
		return apply_filters( 'woocommerce_product_add_to_cart_url', $this->get_permalink(), $this );
	}

	/**
	 * Loop button text.
	 *
	 * @return string
	 */
	public function add_to_cart_text() {
		$text = $this->is_purchasable() && $this->is_in_stock() ? __( 'Choose amount', 'brainlessitc-gift-cards-for-woocommerce' ) : __( 'Read more', 'brainlessitc-gift-cards-for-woocommerce' );
		return apply_filters( 'woocommerce_product_add_to_cart_text', $text, $this );
	}

	/**
	 * Accessible button description.
	 *
	 * @return string
	 */
	public function add_to_cart_description() {
		/* translators: %s: product name */
		$text = sprintf( __( 'Choose an amount for &ldquo;%s&rdquo;', 'brainlessitc-gift-cards-for-woocommerce' ), $this->get_name() );
		return apply_filters( 'woocommerce_product_add_to_cart_description', $text, $this );
	}

	/**
	 * No AJAX add to cart from lists.
	 *
	 * @param string $feature Feature.
	 * @return bool
	 */
	public function supports( $feature ) {
		if ( 'ajax_add_to_cart' === $feature ) {
			return false;
		}
		return parent::supports( $feature );
	}

	/**
	 * Has options to select on the product page.
	 *
	 * @return bool
	 */
	public function has_options() {
		return true;
	}

	/**
	 * Price HTML: one amount or a range.
	 *
	 * @param string $deprecated Unused.
	 * @return string
	 */
	public function get_price_html( $deprecated = '' ) {
		$amounts = $this->get_amounts();
		$html    = '';

		if ( count( $amounts ) > 1 ) {
			$html = wc_format_price_range( min( $amounts ), max( $amounts ) );
		} elseif ( $amounts ) {
			$html = wc_price( $amounts[0] );
		}

		return apply_filters( 'woocommerce_get_price_html', $html, $this );
	}
}
