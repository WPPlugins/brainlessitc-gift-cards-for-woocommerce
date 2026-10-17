<?php
/**
 * Gift card balance checker (shortcode + block).
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards\Frontend;

use BrainlessITC\GiftCards\Card\CardRepository;
use BrainlessITC\GiftCards\Redemption\RateLimiter;

defined( 'ABSPATH' ) || exit;

/**
 * [bitcgc_balance] shortcode and "Gift card balance" block.
 */
class BalanceChecker {

	const NONCE = 'bitcgc-balance';

	/**
	 * Card repository.
	 *
	 * @var CardRepository
	 */
	private $cards;

	/**
	 * Constructor.
	 *
	 * @param CardRepository $cards Repository.
	 */
	public function __construct( CardRepository $cards ) {
		$this->cards = $cards;
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_shortcode( 'bitcgc_balance', array( $this, 'shortcode' ) );
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'wc_ajax_bitcgc_check_balance', array( $this, 'ajax' ) );
	}

	/**
	 * Register the block (server rendered).
	 */
	public function register_block() {
		wp_register_script( 'bitcgc-balance-block-editor', BITCGC_URL . 'assets/js/balance-block.js', array( 'wp-blocks', 'wp-element', 'wp-i18n', 'wp-block-editor', 'wp-components', 'wp-server-side-render' ), BITCGC_VERSION, true );
		wp_set_script_translations( 'bitcgc-balance-block-editor', 'brainlessitc-gift-cards-for-woocommerce', BITCGC_PATH . 'languages' );

		register_block_type(
			BITCGC_PATH . 'blocks/balance',
			array(
				'render_callback' => array( $this, 'render_block' ),
			)
		);
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Attributes.
	 * @return string
	 */
	public function render_block( $attributes ) {
		$title = isset( $attributes['title'] ) ? (string) $attributes['title'] : '';
		return '<div ' . get_block_wrapper_attributes() . '>' . $this->render( $title ) . '</div>';
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'title' => __( 'Check your gift card balance', 'brainlessitc-gift-cards-for-woocommerce' ) ), (array) $atts, 'bitcgc_balance' );
		return $this->render( (string) $atts['title'] );
	}

	/**
	 * Form HTML, including the result of a non-JS form post.
	 *
	 * @param string $title Title.
	 * @return string
	 */
	public function render( $title ) {
		wp_enqueue_style( 'bitcgc-frontend' );
		wp_enqueue_script( 'bitcgc-frontend' );

		$result = null;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified right here.
		if ( isset( $_POST['bitcgc_balance_code'], $_POST['bitcgc_balance_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bitcgc_balance_nonce'] ) ), self::NONCE ) ) {
			$result = $this->lookup( sanitize_text_field( wp_unslash( $_POST['bitcgc_balance_code'] ) ) );
		}

		return bitcgc_get_template_html(
			'balance-form.php',
			array(
				'title'  => $title,
				'nonce'  => wp_create_nonce( self::NONCE ),
				'result' => $result,
			)
		);
	}

	/**
	 * Look up a code.
	 *
	 * @param string $code Code.
	 * @return array{success: bool, message: string}
	 */
	public function lookup( $code ) {
		if ( '' === bitcgc_lookup_code( $code ) ) {
			return array(
				'success' => false,
				'message' => __( 'Please enter a gift card code.', 'brainlessitc-gift-cards-for-woocommerce' ),
			);
		}
		if ( RateLimiter::is_blocked() ) {
			return array(
				'success' => false,
				'message' => __( 'Too many invalid attempts. Please try again later.', 'brainlessitc-gift-cards-for-woocommerce' ),
			);
		}

		$card = $this->cards->find_by_code( $code );
		if ( ! $card ) {
			RateLimiter::hit();
			return array(
				'success' => false,
				'message' => __( 'This gift card code is not valid.', 'brainlessitc-gift-cards-for-woocommerce' ),
			);
		}

		$status = $card->get_display_status();
		/* translators: 1: masked code, 2: balance */
		$message = sprintf( __( 'Gift card %1$s has a balance of %2$s.', 'brainlessitc-gift-cards-for-woocommerce' ), bitcgc_mask_code( $card->get_code() ), bitcgc_plain_price( $card->get_balance(), $card->get_currency() ) );
		if ( 'disabled' === $status ) {
			/* translators: %s: masked code */
			$message = sprintf( __( 'Gift card %s is not active.', 'brainlessitc-gift-cards-for-woocommerce' ), bitcgc_mask_code( $card->get_code() ) );
		} elseif ( 'active' !== $status && 'redeemed' !== $status ) {
			/* translators: %s: masked code */
			$message = sprintf( __( 'Gift card %s can no longer be used.', 'brainlessitc-gift-cards-for-woocommerce' ), bitcgc_mask_code( $card->get_code() ) );
		}

		/**
		 * Filter the balance check result message.
		 *
		 * @param string $message Message.
		 * @param Card   $card    Card.
		 * @param string $status  Display status.
		 */
		$message = (string) apply_filters( 'bitcgc_balance_message', $message, $card, $status );

		return array(
			'success' => 'active' === $status || 'redeemed' === $status,
			'message' => $message,
		);
	}

	/**
	 * AJAX endpoint.
	 */
	public function ajax() {
		if ( ! isset( $_POST['bitcgc_balance_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bitcgc_balance_nonce'] ) ), self::NONCE ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please reload the page and try again.', 'brainlessitc-gift-cards-for-woocommerce' ) ), 403 );
		}
		$code   = isset( $_POST['bitcgc_balance_code'] ) ? sanitize_text_field( wp_unslash( $_POST['bitcgc_balance_code'] ) ) : '';
		$result = $this->lookup( $code );
		if ( $result['success'] ) {
			wp_send_json_success( array( 'message' => $result['message'] ) );
		}
		wp_send_json_error( array( 'message' => $result['message'] ) );
	}
}
