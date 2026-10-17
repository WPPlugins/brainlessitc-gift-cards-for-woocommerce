<?php
/**
 * WooCommerce > Settings > Gift Cards.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards\Admin;

use BrainlessITC\GiftCards\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Settings tab built on the WooCommerce settings API (WooCommerce sanitizes and saves each field).
 */
class SettingsPage extends \WC_Settings_Page {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id    = 'bitcgc';
		$this->label = __( 'Gift Cards', 'brainlessitc-gift-cards-for-woocommerce' );
		parent::__construct();

		add_action( 'woocommerce_admin_field_bitcgc_image', array( $this, 'image_field' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_bitcgc_default_image_id', 'absint' );
		add_filter( 'woocommerce_admin_settings_sanitize_option_bitcgc_code_prefix', array( $this, 'sanitize_prefix' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_bitcgc_default_amounts', array( $this, 'sanitize_amounts' ) );
		add_filter( 'woocommerce_admin_settings_sanitize_option_bitcgc_message_max_length', array( $this, 'sanitize_length' ) );
	}

	/**
	 * Sections.
	 *
	 * @return array
	 */
	protected function get_own_sections() {
		return array(
			''           => __( 'General', 'brainlessitc-gift-cards-for-woocommerce' ),
			'redemption' => __( 'Redemption', 'brainlessitc-gift-cards-for-woocommerce' ),
			'advanced'   => __( 'Advanced', 'brainlessitc-gift-cards-for-woocommerce' ),
		);
	}

	/**
	 * General section.
	 *
	 * @return array
	 */
	protected function get_settings_for_default_section() {
		$d = Settings::defaults();
		return array(
			array(
				'title' => __( 'Gift cards', 'brainlessitc-gift-cards-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => sprintf(
					/* translators: 1: link to products, 2: link to email settings */
					__( 'Sell gift cards by creating a product of the type "Gift card" (%1$s). The email sent to recipients can be customized in %2$s.', 'brainlessitc-gift-cards-for-woocommerce' ),
					'<a href="' . esc_url( admin_url( 'post-new.php?post_type=product' ) ) . '">' . esc_html__( 'Products > Add New', 'brainlessitc-gift-cards-for-woocommerce' ) . '</a>',
					'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=email&section=bitcgc_gift_card' ) ) . '">' . esc_html__( 'Emails > Gift card', 'brainlessitc-gift-cards-for-woocommerce' ) . '</a>'
				),
				'id'    => 'bitcgc_general',
			),
			array(
				'title'    => __( 'Issue gift cards when the order is', 'brainlessitc-gift-cards-for-woocommerce' ),
				'id'       => 'bitcgc_issue_on',
				'type'     => 'select',
				'class'    => 'wc-enhanced-select',
				'default'  => $d['issue_on'],
				'desc_tip' => __( 'Codes are created and emailed when the purchase order reaches this status.', 'brainlessitc-gift-cards-for-woocommerce' ),
				'options'  => array(
					'processing' => __( 'Processing (paid)', 'brainlessitc-gift-cards-for-woocommerce' ),
					'completed'  => __( 'Completed', 'brainlessitc-gift-cards-for-woocommerce' ),
				),
			),
			array(
				'title'             => __( 'Code prefix', 'brainlessitc-gift-cards-for-woocommerce' ),
				'id'                => 'bitcgc_code_prefix',
				'type'              => 'text',
				'default'           => $d['code_prefix'],
				'placeholder'       => 'GIFT',
				'desc'              => __( 'Optional. Letters and digits only, e.g. GIFT gives codes like GIFT-7KQ2-M9XA-T4PB-H3ZD.', 'brainlessitc-gift-cards-for-woocommerce' ),
				'custom_attributes' => array( 'maxlength' => 12 ),
			),
			array(
				'title'    => __( 'Default amounts', 'brainlessitc-gift-cards-for-woocommerce' ),
				'id'       => 'bitcgc_default_amounts',
				'type'     => 'text',
				'default'  => $d['default_amounts'],
				'desc_tip' => __( 'Amounts pre-filled for new gift card products.', 'brainlessitc-gift-cards-for-woocommerce' ),
			),
			array(
				'title'             => __( 'Message length', 'brainlessitc-gift-cards-for-woocommerce' ),
				'id'                => 'bitcgc_message_max_length',
				'type'              => 'number',
				'default'           => $d['message_max_length'],
				'desc'              => __( 'Maximum characters of the personal message (0 = no limit).', 'brainlessitc-gift-cards-for-woocommerce' ),
				'custom_attributes' => array(
					'min'  => 0,
					'max'  => 2000,
					'step' => 1,
				),
			),
			array(
				'title'   => __( 'Live preview', 'brainlessitc-gift-cards-for-woocommerce' ),
				'id'      => 'bitcgc_live_preview',
				'type'    => 'checkbox',
				'default' => $d['live_preview'],
				'desc'    => __( 'Show a live preview of the gift card on the product page', 'brainlessitc-gift-cards-for-woocommerce' ),
			),
			array(
				'title'    => __( 'Default gift card image', 'brainlessitc-gift-cards-for-woocommerce' ),
				'id'       => 'bitcgc_default_image_id',
				'type'     => 'bitcgc_image',
				'default'  => '',
				'desc_tip' => __( 'Used in the preview and the email when the product has no image.', 'brainlessitc-gift-cards-for-woocommerce' ),
			),
			array(
				'title'   => __( 'Show codes to the buyer', 'brainlessitc-gift-cards-for-woocommerce' ),
				'id'      => 'bitcgc_show_codes_to_buyer',
				'type'    => 'checkbox',
				'default' => $d['show_codes_to_buyer'],
				'desc'    => __( 'Show the issued codes in the buyer’s order details and order emails', 'brainlessitc-gift-cards-for-woocommerce' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'bitcgc_general',
			),
		);
	}

	/**
	 * Redemption section.
	 *
	 * @return array
	 */
	protected function get_settings_for_redemption_section() {
		$d = Settings::defaults();
		return array(
			array(
				'title' => __( 'Redemption', 'brainlessitc-gift-cards-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'Gift cards are applied after taxes and shipping, like a payment. Customers can combine several cards and keep the remaining balance for later. Use the "Gift Card Balance" block or the [bitcgc_balance] shortcode to let customers check their balance.', 'brainlessitc-gift-cards-for-woocommerce' ),
				'id'    => 'bitcgc_redemption',
			),
			array(
				'title'         => __( 'Gift card field', 'brainlessitc-gift-cards-for-woocommerce' ),
				'id'            => 'bitcgc_cart_form',
				'type'          => 'checkbox',
				'default'       => $d['cart_form'],
				'desc'          => __( 'Show on the cart page', 'brainlessitc-gift-cards-for-woocommerce' ),
				'checkboxgroup' => 'start',
			),
			array(
				'id'            => 'bitcgc_checkout_form',
				'type'          => 'checkbox',
				'default'       => $d['checkout_form'],
				'desc'          => __( 'Show on the checkout page', 'brainlessitc-gift-cards-for-woocommerce' ),
				'checkboxgroup' => 'end',
			),
			array(
				'title'   => __( 'Buying gift cards', 'brainlessitc-gift-cards-for-woocommerce' ),
				'id'      => 'bitcgc_prevent_gift_card_purchase',
				'type'    => 'checkbox',
				'default' => $d['prevent_gift_card_purchase'],
				'desc'    => __( 'Gift cards cannot be used to pay for other gift cards', 'brainlessitc-gift-cards-for-woocommerce' ),
			),
			array(
				'title'   => __( 'Remember code from email', 'brainlessitc-gift-cards-for-woocommerce' ),
				'id'      => 'bitcgc_apply_link',
				'type'    => 'checkbox',
				'default' => $d['apply_link'],
				'desc'    => __( 'The "Shop now" button in the gift card email fills in the code on the cart and checkout, so the recipient only has to click Apply', 'brainlessitc-gift-cards-for-woocommerce' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'bitcgc_redemption',
			),
		);
	}

	/**
	 * Advanced section.
	 *
	 * @return array
	 */
	protected function get_settings_for_advanced_section() {
		return array(
			array(
				'title' => __( 'Advanced', 'brainlessitc-gift-cards-for-woocommerce' ),
				'type'  => 'title',
				'id'    => 'bitcgc_advanced',
			),
			array(
				'title'   => __( 'Remove data on uninstall', 'brainlessitc-gift-cards-for-woocommerce' ),
				'id'      => 'bitcgc_delete_data',
				'type'    => 'checkbox',
				'default' => 'no',
				'desc'    => __( 'Delete all gift cards, their history and the settings when the plugin is deleted. Gift card products and orders are kept. Data is never removed while another copy of this plugin is installed.', 'brainlessitc-gift-cards-for-woocommerce' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'bitcgc_advanced',
			),
		);
	}

	/**
	 * Output the section.
	 */
	public function output() {
		parent::output();

		/**
		 * Fires after the settings of the gift cards tab.
		 */
		do_action( 'bitcgc_after_settings' );
	}

	/**
	 * Media picker field.
	 *
	 * @param array $field Field.
	 */
	public function image_field( $field ) {
		$value = absint( get_option( $field['id'], '' ) );
		$url   = $value ? wp_get_attachment_image_url( $value, 'medium' ) : '';
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $field['id'] ); ?>"><?php echo esc_html( $field['title'] ); ?> <?php echo wp_kses_post( wc_help_tip( $field['desc_tip'] ) ); ?></label>
			</th>
			<td class="forminp bitcgc-image-field">
				<input type="hidden" id="<?php echo esc_attr( $field['id'] ); ?>" name="<?php echo esc_attr( $field['id'] ); ?>" value="<?php echo esc_attr( $value ? (string) $value : '' ); ?>">
				<span class="bitcgc-image-field__preview"><?php if ( $url ) : ?><img src="<?php echo esc_url( $url ); ?>" alt=""><?php endif; ?></span>
				<button type="button" class="button bitcgc-image-field__choose"><?php esc_html_e( 'Choose image', 'brainlessitc-gift-cards-for-woocommerce' ); ?></button>
				<button type="button" class="button-link bitcgc-image-field__remove"<?php echo $url ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove', 'brainlessitc-gift-cards-for-woocommerce' ); ?></button>
			</td>
		</tr>
		<?php
	}

	/**
	 * Sanitize the code prefix.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public function sanitize_prefix( $value ) {
		return substr( (string) preg_replace( '/[^A-Z0-9]/', '', strtoupper( (string) $value ) ), 0, 12 );
	}

	/**
	 * Normalize the default amounts.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public function sanitize_amounts( $value ) {
		return Settings::format_amounts( Settings::parse_amounts( sanitize_text_field( (string) $value ) ) );
	}

	/**
	 * Clamp the message length.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public function sanitize_length( $value ) {
		return (string) max( 0, min( 2000, absint( $value ) ) );
	}
}
