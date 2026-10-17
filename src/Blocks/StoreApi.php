<?php
/**
 * Cart and Checkout blocks support (Store API).
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards\Blocks;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema;
use BrainlessITC\GiftCards\Redemption\CartRedemption;

defined( 'ABSPATH' ) || exit;

/**
 * Exposes applied gift cards on the Store API cart and accepts apply/remove
 * requests through the cart extensions endpoint.
 */
class StoreApi {

	const NAMESPACE_KEY = 'bitcgc';

	/**
	 * Cart redemption.
	 *
	 * @var CartRedemption
	 */
	private $cart;

	/**
	 * Constructor.
	 *
	 * @param CartRedemption $cart Cart redemption.
	 */
	public function __construct( CartRedemption $cart ) {
		$this->cart = $cart;
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			$this->register();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( $this, 'register' ) );
		}

		add_action(
			'woocommerce_blocks_cart_block_registration',
			static function ( $registry ) {
				$registry->register( new CheckoutIntegration() );
			}
		);
		add_action(
			'woocommerce_blocks_checkout_block_registration',
			static function ( $registry ) {
				$registry->register( new CheckoutIntegration() );
			}
		);
	}

	/**
	 * Register endpoint data and the update callback.
	 */
	public function register() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => CartSchema::IDENTIFIER,
				'namespace'       => self::NAMESPACE_KEY,
				'data_callback'   => array( $this, 'cart_data' ),
				'schema_callback' => array( $this, 'cart_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);

		woocommerce_store_api_register_update_callback(
			array(
				'namespace' => self::NAMESPACE_KEY,
				'callback'  => array( $this, 'update' ),
			)
		);
	}

	/**
	 * Data added to the cart response.
	 *
	 * @return array
	 */
	public function cart_data() {
		$decimals = wc_get_price_decimals();
		$cards    = array();
		foreach ( $this->cart->get_applied() as $row ) {
			$cards[] = array(
				'code'         => bitcgc_mask_code( $row['code'] ),
				'id'           => $row['lookup'],
				'amount'       => bitcgc_plain_price( $row['amount'] ),
				'amount_minor' => (int) round( $row['amount'] * pow( 10, $decimals ) ),
				'balance'      => bitcgc_plain_price( $row['balance'] ),
			);
		}
		return array(
			'cards' => $cards,
			'total' => bitcgc_plain_price( $this->cart->get_total() ),
		);
	}

	/**
	 * Schema of the cart data.
	 *
	 * @return array
	 */
	public function cart_schema() {
		return array(
			'cards' => array(
				'description' => __( 'Gift cards applied to the cart.', 'brainlessitc-gift-cards-for-woocommerce' ),
				'type'        => 'array',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
				'items'       => array(
					'type'       => 'object',
					'properties' => array(
						'code'         => array( 'type' => 'string' ),
						'id'           => array( 'type' => 'string' ),
						'amount'       => array( 'type' => 'string' ),
						'amount_minor' => array( 'type' => 'integer' ),
						'balance'      => array( 'type' => 'string' ),
					),
				),
			),
			'total' => array(
				'description' => __( 'Total paid with gift cards.', 'brainlessitc-gift-cards-for-woocommerce' ),
				'type'        => 'string',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
		);
	}

	/**
	 * Apply or remove a card (POST /wc/store/v1/cart/extensions, namespace "bitcgc").
	 *
	 * @param array $data { action: apply|remove, code: string }.
	 * @throws RouteException On invalid input.
	 */
	public function update( $data ) {
		$action = isset( $data['action'] ) ? sanitize_key( $data['action'] ) : '';
		$code   = isset( $data['code'] ) ? sanitize_text_field( (string) $data['code'] ) : '';

		if ( 'apply' === $action ) {
			$result = $this->cart->apply( $code );
			if ( is_wp_error( $result ) ) {
				throw new RouteException( esc_html( $result->get_error_code() ), esc_html( $result->get_error_message() ), 400 );
			}
			return;
		}
		if ( 'remove' === $action ) {
			$this->cart->remove( $code );
			return;
		}
		throw new RouteException( 'bitcgc_invalid_action', esc_html__( 'Invalid gift card request.', 'brainlessitc-gift-cards-for-woocommerce' ), 400 );
	}
}
