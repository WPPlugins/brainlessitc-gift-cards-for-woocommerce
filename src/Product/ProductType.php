<?php
/**
 * Registers the gift card product type and its admin fields.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards\Product;

use BrainlessITC\GiftCards\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Product type registration + product data panel.
 */
class ProductType {

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_filter( 'product_type_selector', array( $this, 'add_type' ) );
		add_filter( 'woocommerce_product_class', array( $this, 'product_class' ), 10, 2 );
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'data_tabs' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'data_panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save' ) );
		add_filter( 'woocommerce_data_stores', array( $this, 'data_stores' ) );
	}

	/**
	 * Use the standard product data store for our type.
	 *
	 * @param array $stores Stores.
	 * @return array
	 */
	public function data_stores( $stores ) {
		if ( ! isset( $stores[ 'product-' . GiftCardProduct::TYPE ] ) ) {
			$stores[ 'product-' . GiftCardProduct::TYPE ] = 'WC_Product_Data_Store_CPT';
		}
		return $stores;
	}

	/**
	 * Add "Gift card" to the product type dropdown.
	 *
	 * @param array $types Types.
	 * @return array
	 */
	public function add_type( $types ) {
		$types[ GiftCardProduct::TYPE ] = __( 'Gift card', 'brainlessitc-gift-cards-for-woocommerce' );
		return $types;
	}

	/**
	 * Map our type to its class.
	 *
	 * @param string $classname    Class.
	 * @param string $product_type Type.
	 * @return string
	 */
	public function product_class( $classname, $product_type ) {
		return GiftCardProduct::TYPE === $product_type ? GiftCardProduct::class : $classname;
	}

	/**
	 * Add the "Gift card" tab; hide shipping for gift cards.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public function data_tabs( $tabs ) {
		if ( isset( $tabs['shipping']['class'] ) && is_array( $tabs['shipping']['class'] ) ) {
			$tabs['shipping']['class'][] = 'hide_if_' . GiftCardProduct::TYPE;
		}
		// Inventory is limited to listed types, so add ours. Never add a show_if_ class to
		// General: it is shown for all types, and the class would hide it (and the price
		// fields) for simple, variable and external products.
		if ( isset( $tabs['inventory']['class'] ) && is_array( $tabs['inventory']['class'] ) ) {
			$tabs['inventory']['class'][] = 'show_if_' . GiftCardProduct::TYPE;
		}
		$tabs['bitcgc_gift_card'] = array(
			'label'    => __( 'Gift card', 'brainlessitc-gift-cards-for-woocommerce' ),
			'target'   => 'bitcgc_gift_card_data',
			'class'    => array( 'show_if_' . GiftCardProduct::TYPE ),
			'priority' => 11,
		);
		return $tabs;
	}

	/**
	 * Product data panel.
	 */
	public function data_panel() {
		global $product_object;

		$amounts = '';
		if ( $product_object instanceof \WC_Product ) {
			$amounts = Settings::format_amounts( Settings::parse_amounts( $product_object->get_meta( '_bitcgc_amounts' ) ) );
		}
		if ( '' === $amounts && ( ! $product_object instanceof GiftCardProduct ) ) {
			$amounts = Settings::format_amounts( Settings::parse_amounts( (string) Settings::get( 'default_amounts' ) ) );
		}
		?>
		<div id="bitcgc_gift_card_data" class="panel woocommerce_options_panel hidden">
			<div class="options_group">
				<?php
				woocommerce_wp_text_input(
					array(
						'id'          => '_bitcgc_amounts',
						'value'       => $amounts,
						'label'       => sprintf(
							/* translators: %s: currency symbol */
							__( 'Amounts (%s)', 'brainlessitc-gift-cards-for-woocommerce' ),
							get_woocommerce_currency_symbol()
						),
						'placeholder' => '25, 50, 100',
						'desc_tip'    => true,
						'description' => __( 'Comma separated gift card amounts the customer can choose from, e.g. 25, 50, 100.', 'brainlessitc-gift-cards-for-woocommerce' ),
					)
				);
				?>
				<p class="form-field bitcgc-admin-hint">
					<?php esc_html_e( 'Gift cards are virtual: the recipient receives the code by email when the order is paid. The lowest amount is used as the product price for sorting and filters.', 'brainlessitc-gift-cards-for-woocommerce' ); ?>
				</p>
			</div>
			<?php
			/**
			 * Add fields to the gift card product panel.
			 *
			 * @param \WC_Product|null $product_object Product being edited.
			 */
			do_action( 'bitcgc_product_options', $product_object );
			?>
		</div>
		<?php
	}

	/**
	 * Save the panel (WooCommerce verified the product meta box nonce before this hook).
	 *
	 * @param \WC_Product $product Product.
	 */
	public function save( $product ) {
		if ( ! $product instanceof GiftCardProduct ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by WooCommerce in WC_Admin_Meta_Boxes::save_meta_boxes().
		$raw     = isset( $_POST['_bitcgc_amounts'] ) ? sanitize_text_field( wp_unslash( $_POST['_bitcgc_amounts'] ) ) : '';
		$amounts = Settings::parse_amounts( $raw );

		$product->update_meta_data( '_bitcgc_amounts', $amounts );

		if ( $amounts ) {
			$product->set_regular_price( (string) min( $amounts ) );
			$product->set_sale_price( '' );
			$product->set_price( (string) min( $amounts ) );
		}

		$product->set_virtual( true );
		$product->set_downloadable( false );

		// Gift cards are usually not taxed when sold (tax applies when they are spent).
		if ( ! $product->get_meta( '_bitcgc_tax_set' ) ) {
			$product->set_tax_status( 'none' );
			$product->update_meta_data( '_bitcgc_tax_set', 'yes' );
		}

		/**
		 * Fires when a gift card product is saved from the admin.
		 *
		 * @param GiftCardProduct $product Product.
		 */
		do_action( 'bitcgc_product_save', $product );
	}
}
