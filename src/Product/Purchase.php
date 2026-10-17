<?php
/**
 * Buying a gift card: product page form, cart item data, order item meta.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards\Product;

use BrainlessITC\GiftCards\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Purchase flow of the gift card product type.
 */
class Purchase {

	const NONCE = 'bitcgc-purchase';

	/**
	 * Order item meta keys (hidden, shown through formatted_meta()).
	 */
	const ITEM_KEYS = array( '_bitcgc_amount', '_bitcgc_recipient_name', '_bitcgc_recipient_email', '_bitcgc_sender_name', '_bitcgc_message', '_bitcgc_to_self', '_bitcgc_extra', '_bitcgc_card_ids' );

	/**
	 * Validated purchase data of the current request, per product ID.
	 *
	 * @var array
	 */
	private $validated = array();

	/**
	 * Whether a gift card was added to the cart in this request (the form then starts empty).
	 *
	 * @var bool
	 */
	private $added = false;

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'woocommerce_' . GiftCardProduct::TYPE . '_add_to_cart', array( $this, 'render_form' ) );
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate' ), 10, 3 );
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'cart_item_data' ), 10, 2 );
		add_action(
			'woocommerce_add_to_cart',
			function () {
				$this->added = true;
			}
		);
		add_filter( 'woocommerce_add_cart_item', array( $this, 'apply_price' ), 20 );
		add_filter( 'woocommerce_get_cart_item_from_session', array( $this, 'apply_price' ), 20 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply_cart_prices' ), 5 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'cart_item_rows' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'order_item_meta' ), 10, 4 );
		add_filter( 'woocommerce_order_item_get_formatted_meta_data', array( $this, 'formatted_meta' ), 10, 2 );
		add_action( 'woocommerce_store_api_validate_add_to_cart', array( $this, 'store_api_validate' ) );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( $this, 'hidden_item_meta' ) );
	}

	/**
	 * Hide our raw meta keys on the admin order screen (formatted rows are shown instead).
	 *
	 * @param array $keys Hidden keys.
	 * @return array
	 */
	public function hidden_item_meta( $keys ) {
		return array_merge( (array) $keys, self::ITEM_KEYS );
	}

	/**
	 * Purchase form on the product page (replaces the standard add to cart form).
	 */
	public function render_form() {
		global $product;

		if ( ! $product instanceof GiftCardProduct ) {
			return;
		}

		$posted = $this->added ? array() : $this->posted_values();
		$user   = wp_get_current_user();

		$amounts  = $product->get_amounts();
		$selected = isset( $posted['amount'] ) ? (float) $posted['amount'] : ( $amounts ? (float) $amounts[0] : 0 );

		$image_id = $product->get_image_id() ? $product->get_image_id() : (int) Settings::get( 'default_image_id' );

		bitcgc_get_template(
			'single-product/add-to-cart/bitcgc-gift-card.php',
			array(
				'product'        => $product,
				'amounts'        => $amounts,
				'selected'       => $selected,
				'values'         => wp_parse_args(
					$posted,
					array(
						'recipient_name'  => '',
						'recipient_email' => '',
						'sender_name'     => $user->exists() ? $user->display_name : '',
						'message'         => '',
						'to_self'         => false,
					)
				),
				'max_length'     => max( 0, (int) Settings::get( 'message_max_length' ) ),
				'requires_email' => self::requires_email( $product ),
				'preview'        => Settings::enabled( 'live_preview' ),
				'preview_image'  => $image_id ? wp_get_attachment_image_url( $image_id, 'woocommerce_single' ) : '',
				'nonce_field'    => self::NONCE,
				'store_name'     => get_bloginfo( 'name' ),
			)
		);
	}

	/**
	 * Whether the recipient email is required.
	 *
	 * @param GiftCardProduct $product Product.
	 * @return bool
	 */
	public static function requires_email( $product ) {
		/**
		 * Filter whether buying this gift card requires a recipient email.
		 *
		 * @param bool            $required Required.
		 * @param GiftCardProduct $product  Product.
		 */
		return (bool) apply_filters( 'bitcgc_purchase_requires_email', true, $product );
	}

	/**
	 * Whether the purchase nonce of the current request is valid.
	 *
	 * @return bool
	 */
	public static function nonce_valid() {
		return isset( $_POST['bitcgc_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bitcgc_nonce'] ) ), self::NONCE );
	}

	/**
	 * Sanitized values posted with the form (empty when there is no valid form post).
	 *
	 * @return array
	 */
	private function posted_values() {
		if ( ! self::nonce_valid() ) {
			return array();
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in nonce_valid() above.
		$values = array();
		if ( isset( $_POST['bitcgc_amount'] ) ) {
			$values['amount'] = (float) wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['bitcgc_amount'] ) ) );
		}
		$values['to_self']         = ! empty( $_POST['bitcgc_to_self'] );
		$values['recipient_name']  = isset( $_POST['bitcgc_recipient_name'] ) ? sanitize_text_field( wp_unslash( $_POST['bitcgc_recipient_name'] ) ) : '';
		$values['recipient_email'] = isset( $_POST['bitcgc_recipient_email'] ) ? sanitize_email( wp_unslash( $_POST['bitcgc_recipient_email'] ) ) : '';
		$values['sender_name']     = isset( $_POST['bitcgc_sender_name'] ) ? sanitize_text_field( wp_unslash( $_POST['bitcgc_sender_name'] ) ) : '';
		$values['message']         = isset( $_POST['bitcgc_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['bitcgc_message'] ) ) : '';
		// phpcs:enable

		return $values;
	}

	/**
	 * Validate the form when a gift card is added to the cart.
	 *
	 * @param bool $passed     Validation so far.
	 * @param int  $product_id Product ID.
	 * @param int  $quantity   Quantity.
	 * @return bool
	 */
	public function validate( $passed, $product_id, $quantity ) {
		$product = wc_get_product( $product_id );
		if ( ! $passed || ! $product instanceof GiftCardProduct ) {
			return $passed;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only checks whether the form was posted; the nonce is verified below.
		if ( ! isset( $_POST['bitcgc_nonce'] ) ) {
			wc_add_notice( __( 'Please choose the gift card amount and recipient on the product page.', 'brainlessitc-gift-cards-for-woocommerce' ), 'error' );
			return false;
		}
		if ( ! self::nonce_valid() ) {
			wc_add_notice( __( 'Your session has expired. Please reload the page and try again.', 'brainlessitc-gift-cards-for-woocommerce' ), 'error' );
			return false;
		}

		$values = $this->posted_values();
		$errors = new WP_Error();

		/**
		 * Filter the amount chosen on the purchase form. The purchase nonce was verified.
		 *
		 * @param float           $amount  Amount.
		 * @param GiftCardProduct $product Product.
		 */
		$amount = bitcgc_round( apply_filters( 'bitcgc_posted_amount', isset( $values['amount'] ) ? (float) $values['amount'] : 0.0, $product ) );
		if ( ! $product->is_valid_amount( $amount ) ) {
			/**
			 * Filter the error shown when the chosen amount is not valid.
			 *
			 * @param string          $message Message.
			 * @param float           $amount  Amount.
			 * @param GiftCardProduct $product Product.
			 */
			$errors->add( 'amount', (string) apply_filters( 'bitcgc_invalid_amount_message', __( 'Please choose one of the available amounts.', 'brainlessitc-gift-cards-for-woocommerce' ), $amount, $product ) );
		}

		if ( ! self::requires_email( $product ) ) {
			if ( '' !== $values['recipient_email'] && ! is_email( $values['recipient_email'] ) ) {
				$errors->add( 'recipient_email', __( 'Please enter a valid recipient email address.', 'brainlessitc-gift-cards-for-woocommerce' ) );
			}
		} elseif ( ! $values['to_self'] ) {
			if ( '' === $values['recipient_email'] ) {
				$errors->add( 'recipient_email', __( 'Please enter the recipient’s email address.', 'brainlessitc-gift-cards-for-woocommerce' ) );
			} elseif ( ! is_email( $values['recipient_email'] ) ) {
				$errors->add( 'recipient_email', __( 'Please enter a valid recipient email address.', 'brainlessitc-gift-cards-for-woocommerce' ) );
			}
		}

		$max = (int) Settings::get( 'message_max_length' );
		if ( $max > 0 && $this->strlen( $values['message'] ) > $max ) {
			/* translators: %d: maximum number of characters */
			$errors->add( 'message', sprintf( __( 'The message can be at most %d characters long.', 'brainlessitc-gift-cards-for-woocommerce' ), $max ) );
		}
		if ( $this->strlen( $values['recipient_name'] ) > 100 || $this->strlen( $values['sender_name'] ) > 100 ) {
			$errors->add( 'name', __( 'Names can be at most 100 characters long.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		}

		$data = array(
			'amount'          => $amount,
			'to_self'         => (bool) $values['to_self'],
			'recipient_name'  => $values['to_self'] ? '' : $values['recipient_name'],
			'recipient_email' => $values['to_self'] ? '' : $values['recipient_email'],
			'sender_name'     => $values['sender_name'],
			'message'         => $values['message'],
			'extra'           => array(),
		);

		/**
		 * Validate additional purchase fields. Add errors to $errors.
		 * Callbacks can read their own fields; the purchase nonce was verified.
		 *
		 * @param WP_Error        $errors   Errors.
		 * @param array           $data     Purchase data.
		 * @param GiftCardProduct $product  Product.
		 * @param int             $quantity Quantity.
		 */
		do_action( 'bitcgc_validate_purchase', $errors, $data, $product, $quantity );

		if ( $errors->has_errors() ) {
			foreach ( $errors->get_error_messages() as $message ) {
				wc_add_notice( esc_html( $message ), 'error' );
			}
			return false;
		}

		/**
		 * Filter the purchase data stored with the cart item (extensions add values to "extra").
		 *
		 * @param array           $data    Purchase data.
		 * @param GiftCardProduct $product Product.
		 */
		$this->validated[ $product->get_id() ] = $this->sanitize_item_data( apply_filters( 'bitcgc_purchase_data', $data, $product ) );

		return true;
	}

	/**
	 * Attach the validated data to the cart item.
	 *
	 * @param array $cart_item_data Cart item data.
	 * @param int   $product_id     Product ID.
	 * @return array
	 */
	public function cart_item_data( $cart_item_data, $product_id ) {
		if ( isset( $this->validated[ $product_id ] ) ) {
			$cart_item_data['bitcgc'] = $this->validated[ $product_id ];
			unset( $this->validated[ $product_id ] );
		} elseif ( isset( $cart_item_data['bitcgc'] ) && is_array( $cart_item_data['bitcgc'] ) ) {
			// Added programmatically.
			$cart_item_data['bitcgc'] = $this->sanitize_item_data( $cart_item_data['bitcgc'] );
		}
		return $cart_item_data;
	}

	/**
	 * Sanitize gift card cart item data.
	 *
	 * @param array $data Data.
	 * @return array
	 */
	public function sanitize_item_data( array $data ) {
		return array(
			'amount'          => bitcgc_round( isset( $data['amount'] ) ? $data['amount'] : 0 ),
			'to_self'         => ! empty( $data['to_self'] ),
			'recipient_name'  => isset( $data['recipient_name'] ) ? sanitize_text_field( $data['recipient_name'] ) : '',
			'recipient_email' => isset( $data['recipient_email'] ) ? sanitize_email( $data['recipient_email'] ) : '',
			'sender_name'     => isset( $data['sender_name'] ) ? sanitize_text_field( $data['sender_name'] ) : '',
			'message'         => isset( $data['message'] ) ? sanitize_textarea_field( $data['message'] ) : '',
			'extra'           => isset( $data['extra'] ) && is_array( $data['extra'] ) ? map_deep( $data['extra'], 'sanitize_text_field' ) : array(),
		);
	}

	/**
	 * Set the cart item price to the chosen amount.
	 *
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	public function apply_price( $cart_item ) {
		if ( isset( $cart_item['bitcgc']['amount'], $cart_item['data'] ) && $cart_item['data'] instanceof GiftCardProduct ) {
			$cart_item['data']->set_price( (float) $cart_item['bitcgc']['amount'] );
		}
		return $cart_item;
	}

	/**
	 * Re-apply prices before totals (other plugins may reload products).
	 *
	 * @param \WC_Cart $cart Cart.
	 */
	public function apply_cart_prices( $cart ) {
		foreach ( $cart->get_cart() as $key => $item ) {
			$this->apply_price( $item );
		}
	}

	/**
	 * Show the recipient, sender and message under the cart item.
	 *
	 * @param array $rows      Rows.
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	public function cart_item_rows( $rows, $cart_item ) {
		if ( empty( $cart_item['bitcgc'] ) || ! is_array( $cart_item['bitcgc'] ) ) {
			return $rows;
		}
		foreach ( $this->describe( $cart_item['bitcgc'] ) as $row ) {
			$rows[] = array(
				'key'   => $row['label'],
				'value' => $row['value'],
			);
		}
		return $rows;
	}

	/**
	 * Human readable rows for purchase data.
	 *
	 * @param array $data Purchase data.
	 * @return array[] label/value pairs (plain text).
	 */
	public function describe( array $data ) {
		$rows = array();

		if ( ! empty( $data['to_self'] ) ) {
			$rows[] = array(
				'label' => __( 'To', 'brainlessitc-gift-cards-for-woocommerce' ),
				'value' => __( 'Me (sent to my billing email)', 'brainlessitc-gift-cards-for-woocommerce' ),
			);
		} elseif ( ! empty( $data['recipient_email'] ) ) {
			$rows[] = array(
				'label' => __( 'To', 'brainlessitc-gift-cards-for-woocommerce' ),
				'value' => ! empty( $data['recipient_name'] ) ? sprintf( '%s (%s)', $data['recipient_name'], $data['recipient_email'] ) : $data['recipient_email'],
			);
		}
		if ( ! empty( $data['sender_name'] ) ) {
			$rows[] = array(
				'label' => __( 'From', 'brainlessitc-gift-cards-for-woocommerce' ),
				'value' => $data['sender_name'],
			);
		}
		if ( ! empty( $data['message'] ) ) {
			$rows[] = array(
				'label' => __( 'Message', 'brainlessitc-gift-cards-for-woocommerce' ),
				'value' => $data['message'],
			);
		}

		/**
		 * Filter the rows describing a gift card purchase (cart, order).
		 *
		 * @param array $rows Label/value rows.
		 * @param array $data Purchase data.
		 */
		return (array) apply_filters( 'bitcgc_purchase_description', $rows, $data );
	}

	/**
	 * Copy purchase data to the order item.
	 *
	 * @param \WC_Order_Item_Product $item          Item.
	 * @param string                 $cart_item_key Cart key.
	 * @param array                  $values        Cart item.
	 * @param \WC_Order              $order         Order.
	 */
	public function order_item_meta( $item, $cart_item_key, $values, $order ) {
		if ( empty( $values['bitcgc'] ) || ! is_array( $values['bitcgc'] ) ) {
			return;
		}
		$data = $this->sanitize_item_data( $values['bitcgc'] );

		$item->add_meta_data( '_bitcgc_amount', $data['amount'], true );
		$item->add_meta_data( '_bitcgc_to_self', $data['to_self'] ? 'yes' : 'no', true );
		$item->add_meta_data( '_bitcgc_recipient_name', $data['recipient_name'], true );
		$item->add_meta_data( '_bitcgc_recipient_email', $data['recipient_email'], true );
		$item->add_meta_data( '_bitcgc_sender_name', $data['sender_name'], true );
		$item->add_meta_data( '_bitcgc_message', $data['message'], true );
		$item->add_meta_data( '_bitcgc_extra', $data['extra'], true );
	}

	/**
	 * Purchase data stored on an order item.
	 *
	 * @param \WC_Order_Item $item Item.
	 * @return array|null
	 */
	public static function item_data( $item ) {
		if ( ! $item instanceof \WC_Order_Item_Product || '' === (string) $item->get_meta( '_bitcgc_amount' ) ) {
			return null;
		}
		$extra = $item->get_meta( '_bitcgc_extra' );
		return array(
			'amount'          => (float) $item->get_meta( '_bitcgc_amount' ),
			'to_self'         => 'yes' === $item->get_meta( '_bitcgc_to_self' ),
			'recipient_name'  => (string) $item->get_meta( '_bitcgc_recipient_name' ),
			'recipient_email' => (string) $item->get_meta( '_bitcgc_recipient_email' ),
			'sender_name'     => (string) $item->get_meta( '_bitcgc_sender_name' ),
			'message'         => (string) $item->get_meta( '_bitcgc_message' ),
			'extra'           => is_array( $extra ) ? $extra : array(),
		);
	}

	/**
	 * Show purchase details and issued codes with the order item.
	 *
	 * @param array          $formatted Formatted meta.
	 * @param \WC_Order_Item $item      Item.
	 * @return array
	 */
	public function formatted_meta( $formatted, $item ) {
		$data = self::item_data( $item );
		if ( null === $data ) {
			return $formatted;
		}

		$rows = $this->describe( $data );
		foreach ( $rows as $i => $row ) {
			$formatted[ 'bitcgc_' . $i ] = (object) array(
				'key'           => 'bitcgc_' . $i,
				'value'         => $row['value'],
				'display_key'   => esc_html( $row['label'] ),
				'display_value' => wpautop( esc_html( $row['value'] ) ),
			);
		}

		$card_ids = $item->get_meta( '_bitcgc_card_ids' );
		if ( is_array( $card_ids ) && $card_ids ) {
			$is_admin_screen = is_admin() && ! wp_doing_ajax() && current_user_can( 'manage_woocommerce' );
			if ( $is_admin_screen || Settings::enabled( 'show_codes_to_buyer' ) ) {
				$codes = array();
				foreach ( $card_ids as $card_id ) {
					$card = bitcgc()->cards->find( $card_id );
					if ( ! $card ) {
						continue;
					}
					$codes[] = $is_admin_screen
						? sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=bitcgc-gift-cards&action=edit&card=' . $card->get_id() ) ), esc_html( $card->get_code() ) )
						: '<code>' . esc_html( $card->get_code() ) . '</code>';
				}
				if ( $codes ) {
					$formatted['bitcgc_codes'] = (object) array(
						'key'           => 'bitcgc_codes',
						'value'         => '',
						'display_key'   => esc_html( _n( 'Gift card code', 'Gift card codes', count( $codes ), 'brainlessitc-gift-cards-for-woocommerce' ) ),
						'display_value' => '<p>' . implode( '<br>', $codes ) . '</p>',
					);
				}
			}
		}

		return $formatted;
	}

	/**
	 * Gift cards need the product page form; block Store API "add to cart" without it.
	 *
	 * @param \WC_Product $product Product.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When it is a gift card.
	 */
	public function store_api_validate( $product ) {
		if ( $product instanceof GiftCardProduct && class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
				'bitcgc_choose_amount',
				esc_html__( 'Please choose the gift card amount and recipient on the product page.', 'brainlessitc-gift-cards-for-woocommerce' ),
				400
			);
		}
	}

	/**
	 * Multibyte safe length.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private function strlen( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text ) : strlen( (string) $text );
	}
}
