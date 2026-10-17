<?php
/**
 * Applying gift cards to the cart.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards\Redemption;

use BrainlessITC\GiftCards\Card\Card;
use BrainlessITC\GiftCards\Card\CardRepository;
use BrainlessITC\GiftCards\Product\GiftCardProduct;
use BrainlessITC\GiftCards\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Gift cards are a payment method, not a discount: they reduce the order total
 * after taxes and shipping, so tax reports stay correct.
 *
 * Applied codes live in the WooCommerce session. The amounts are calculated on
 * every cart total calculation (classic, Store API and blocks).
 */
class CartRedemption {

	const SESSION_KEY = 'bitcgc_applied_cards';
	const NONCE       = 'bitcgc-cart';

	/**
	 * Card repository.
	 *
	 * @var CardRepository
	 */
	private $cards;

	/**
	 * Amounts of the last calculation: lookup => [card_id, code, amount, balance].
	 *
	 * @var array
	 */
	private $applied = array();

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
		add_filter( 'woocommerce_calculated_total', array( $this, 'calculated_total' ), 999, 2 );
		add_action( 'woocommerce_cart_emptied', array( $this, 'clear' ) );

		// Classic cart / checkout.
		add_action( 'woocommerce_before_cart_collaterals', array( $this, 'render_cart_form' ) );
		add_action( 'woocommerce_before_checkout_form', array( $this, 'render_checkout_form' ), 11 );
		add_action( 'woocommerce_cart_totals_before_order_total', array( $this, 'render_total_rows' ) );
		add_action( 'woocommerce_review_order_before_order_total', array( $this, 'render_total_rows' ) );

		add_action( 'wc_ajax_bitcgc_apply_card', array( $this, 'ajax_apply' ) );
		add_action( 'wc_ajax_bitcgc_remove_card', array( $this, 'ajax_remove' ) );
		add_action( 'wp_loaded', array( $this, 'handle_requests' ), 30 );
	}

	/**
	 * Codes in the session.
	 *
	 * @return string[] Lookup codes.
	 */
	public function get_codes() {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return array();
		}
		$codes = WC()->session->get( self::SESSION_KEY, array() );
		return is_array( $codes ) ? array_values( array_unique( array_map( 'bitcgc_lookup_code', $codes ) ) ) : array();
	}

	/**
	 * Store codes in the session.
	 *
	 * @param string[] $codes Lookup codes.
	 */
	private function set_codes( array $codes ) {
		if ( WC()->session ) {
			WC()->session->set( self::SESSION_KEY, array_values( array_unique( $codes ) ) );
		}
	}

	/**
	 * Remove all applied cards.
	 */
	public function clear() {
		$this->applied = array();
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( self::SESSION_KEY, array() );
		}
	}

	/**
	 * Applied cards with the amounts of the last calculation.
	 *
	 * @return array[] Each: card_id, code, lookup, amount, balance.
	 */
	public function get_applied() {
		return array_values( $this->applied );
	}

	/**
	 * Total amount paid with gift cards in the cart.
	 *
	 * @return float
	 */
	public function get_total() {
		return bitcgc_round( array_sum( wp_list_pluck( $this->applied, 'amount' ) ) );
	}

	/**
	 * Validate a card for use in the current cart.
	 *
	 * @param Card|null $card Card.
	 * @return true|WP_Error
	 */
	public function validate_card( $card ) {
		if ( ! $card instanceof Card ) {
			return new WP_Error( 'bitcgc_not_found', __( 'This gift card code is not valid.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		}
		if ( Card::STATUS_ACTIVE !== $card->get_status() ) {
			return new WP_Error( 'bitcgc_disabled', __( 'This gift card is not active.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		}
		if ( $card->get_balance() <= 0 ) {
			return new WP_Error( 'bitcgc_empty', __( 'This gift card has no remaining balance.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		}
		if ( $card->get_currency() !== get_woocommerce_currency() ) {
			/* translators: %s: currency code */
			return new WP_Error( 'bitcgc_currency', sprintf( __( 'This gift card can only be used for payments in %s.', 'brainlessitc-gift-cards-for-woocommerce' ), $card->get_currency() ) );
		}

		/**
		 * Filter whether a card can be used in the current cart.
		 *
		 * @param true|WP_Error $valid Result.
		 * @param Card          $card  Card.
		 */
		return apply_filters( 'bitcgc_validate_card_for_cart', true, $card );
	}

	/**
	 * Apply a code to the cart.
	 *
	 * @param string $code Code as typed.
	 * @return Card|WP_Error
	 */
	public function apply( $code ) {
		$lookup = bitcgc_lookup_code( $code );
		if ( '' === $lookup ) {
			return new WP_Error( 'bitcgc_empty_code', __( 'Please enter a gift card code.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		}
		if ( RateLimiter::is_blocked() ) {
			return new WP_Error( 'bitcgc_rate_limited', __( 'Too many invalid attempts. Please try again later.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		}

		$card  = $this->cards->find_by_code( $lookup );
		$valid = $this->validate_card( $card );
		if ( is_wp_error( $valid ) ) {
			if ( 'bitcgc_not_found' === $valid->get_error_code() ) {
				RateLimiter::hit();
			}
			return $valid;
		}

		/**
		 * Filter whether a card can be applied to the current cart right now.
		 *
		 * @param true|WP_Error $can  Result.
		 * @param Card          $card Card.
		 */
		$can = apply_filters( 'bitcgc_can_apply_card', true, $card );
		if ( is_wp_error( $can ) ) {
			return $can;
		}

		$codes = $this->get_codes();
		if ( in_array( $card->get( 'lookup' ), $codes, true ) ) {
			return new WP_Error( 'bitcgc_already_applied', __( 'This gift card is already applied.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		}

		/**
		 * Filter the maximum number of gift cards per order.
		 *
		 * @param int $max Max cards.
		 */
		$max = (int) apply_filters( 'bitcgc_max_cards_per_order', 5 );
		if ( count( $codes ) >= $max ) {
			/* translators: %d: maximum number of gift cards */
			return new WP_Error( 'bitcgc_too_many', sprintf( __( 'You can use up to %d gift cards per order.', 'brainlessitc-gift-cards-for-woocommerce' ), $max ) );
		}

		$codes[] = $card->get( 'lookup' );
		$this->set_codes( $codes );

		if ( WC()->cart ) {
			WC()->cart->calculate_totals();
		}

		/**
		 * Fires after a gift card was applied to the cart.
		 *
		 * @param Card $card Card.
		 */
		do_action( 'bitcgc_card_applied', $card );

		return $card;
	}

	/**
	 * Remove a code from the cart.
	 *
	 * @param string $code Code.
	 * @return bool
	 */
	public function remove( $code ) {
		$lookup = bitcgc_lookup_code( $code );
		$codes  = $this->get_codes();
		$key    = array_search( $lookup, $codes, true );
		if ( false === $key ) {
			return false;
		}
		unset( $codes[ $key ], $this->applied[ $lookup ] );
		$this->set_codes( $codes );
		if ( WC()->cart ) {
			WC()->cart->calculate_totals();
		}
		return true;
	}

	/**
	 * Part of the total that may be paid with gift cards.
	 *
	 * @param float    $total Cart total.
	 * @param \WC_Cart $cart  Cart.
	 * @return float
	 */
	private function eligible_total( $total, $cart ) {
		$eligible = (float) $total;

		// Gift cards cannot be used to buy other gift cards (prevents laundering of balances).
		if ( Settings::enabled( 'prevent_gift_card_purchase' ) ) {
			foreach ( $cart->get_cart() as $item ) {
				if ( isset( $item['data'] ) && $item['data'] instanceof GiftCardProduct ) {
					$eligible -= (float) $item['line_total'] + (float) $item['line_tax'];
				}
			}
		}

		/**
		 * Filter the part of the cart total that can be paid with gift cards.
		 *
		 * @param float    $eligible Eligible amount.
		 * @param float    $total    Cart total.
		 * @param \WC_Cart $cart     Cart.
		 */
		$eligible = (float) apply_filters( 'bitcgc_cart_eligible_total', $eligible, (float) $total, $cart );

		return max( 0, min( (float) $total, $eligible ) );
	}

	/**
	 * Subtract applied gift cards from the calculated cart total.
	 *
	 * @param float    $total Total.
	 * @param \WC_Cart $cart  Cart.
	 * @return float
	 */
	public function calculated_total( $total, $cart ) {
		$this->applied = array();
		$codes         = $this->get_codes();
		if ( ! $codes || ! $cart instanceof \WC_Cart ) {
			return $total;
		}

		$remaining = bitcgc_round( $this->eligible_total( $total, $cart ) );
		$keep      = array();

		foreach ( $codes as $lookup ) {
			$card  = $this->cards->find_by_code( $lookup );
			$valid = $this->validate_card( $card );
			if ( is_wp_error( $valid ) ) {
				// The card was used up elsewhere or disabled: drop it and tell the customer.
				/* translators: 1: masked code, 2: reason */
				wc_add_notice( esc_html( sprintf( __( 'Gift card %1$s was removed: %2$s', 'brainlessitc-gift-cards-for-woocommerce' ), bitcgc_mask_code( $lookup ), $valid->get_error_message() ) ), 'notice' );
				continue;
			}
			$keep[] = $lookup;
			$amount = bitcgc_round( min( $card->get_balance(), $remaining ) );

			$this->applied[ $lookup ] = array(
				'card_id' => $card->get_id(),
				'code'    => $card->get_code(),
				'lookup'  => $lookup,
				'amount'  => $amount,
				'balance' => $card->get_balance(),
			);
			$remaining = bitcgc_round( $remaining - $amount );
		}

		if ( count( $keep ) !== count( $codes ) ) {
			$this->set_codes( $keep );
		}

		return max( 0, bitcgc_round( (float) $total - $this->get_total() ) );
	}

	/**
	 * Gift card form on the classic cart page.
	 */
	public function render_cart_form() {
		if ( Settings::enabled( 'cart_form' ) ) {
			$this->render_form( 'cart' );
		}
	}

	/**
	 * Gift card form on the classic checkout page.
	 */
	public function render_checkout_form() {
		if ( Settings::enabled( 'checkout_form' ) ) {
			$this->render_form( 'checkout' );
		}
	}

	/**
	 * Output the form.
	 *
	 * @param string $context cart|checkout.
	 */
	private function render_form( $context ) {
		bitcgc_get_template(
			'cart/bitcgc-redeem-form.php',
			array(
				'context' => $context,
				'nonce'   => wp_create_nonce( self::NONCE ),
			)
		);
	}

	/**
	 * Applied cards as rows of the classic totals table.
	 */
	public function render_total_rows() {
		foreach ( $this->get_applied() as $row ) {
			$remove_url = wp_nonce_url( add_query_arg( 'bitcgc_remove_card', rawurlencode( $row['lookup'] ) ), self::NONCE, 'bitcgc_nonce' );
			?>
			<tr class="bitcgc-applied-card">
				<th>
					<?php
					/* translators: %s: masked gift card code */
					echo esc_html( sprintf( __( 'Gift card %s', 'brainlessitc-gift-cards-for-woocommerce' ), bitcgc_mask_code( $row['code'] ) ) );
					?>
				</th>
				<td data-title="<?php esc_attr_e( 'Gift card', 'brainlessitc-gift-cards-for-woocommerce' ); ?>">
					&minus;<?php echo wp_kses_post( wc_price( $row['amount'] ) ); ?>
					<a href="<?php echo esc_url( $remove_url ); ?>" class="bitcgc-remove-card" data-code="<?php echo esc_attr( $row['lookup'] ); ?>"><?php esc_html_e( '[Remove]', 'brainlessitc-gift-cards-for-woocommerce' ); ?></a>
				</td>
			</tr>
			<?php
		}
	}

	/**
	 * Verify the cart nonce of the current request.
	 *
	 * @return bool
	 */
	private function verify_nonce() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- this is the nonce check.
		$nonce = isset( $_REQUEST['bitcgc_nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['bitcgc_nonce'] ) ) : '';
		return (bool) wp_verify_nonce( $nonce, self::NONCE );
	}

	/**
	 * AJAX: apply a code.
	 */
	public function ajax_apply() {
		if ( ! $this->verify_nonce() ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please reload the page and try again.', 'brainlessitc-gift-cards-for-woocommerce' ) ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_nonce().
		$code   = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';
		$result = $this->apply( $code );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		$amount = isset( $this->applied[ $result->get( 'lookup' ) ] ) ? $this->applied[ $result->get( 'lookup' ) ]['amount'] : 0;
		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: 1: masked code, 2: amount applied, 3: card balance */
					__( 'Gift card %1$s applied: %2$s of %3$s will be used for this order.', 'brainlessitc-gift-cards-for-woocommerce' ),
					bitcgc_mask_code( $result->get_code() ),
					bitcgc_plain_price( $amount ),
					bitcgc_plain_price( $result->get_balance() )
				),
			)
		);
	}

	/**
	 * AJAX: remove a code.
	 */
	public function ajax_remove() {
		if ( ! $this->verify_nonce() ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please reload the page and try again.', 'brainlessitc-gift-cards-for-woocommerce' ) ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_nonce().
		$code = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';
		$this->remove( $code );
		wp_send_json_success( array( 'message' => __( 'Gift card removed.', 'brainlessitc-gift-cards-for-woocommerce' ) ) );
	}

	/**
	 * Non-JS fallbacks (form post / remove link) and the "Redeem now" link from the email.
	 */
	public function handle_requests() {
		if ( is_admin() || wp_doing_ajax() || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}

		// Form post without JavaScript.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_nonce().
		if ( isset( $_POST['bitcgc_apply_card'], $_POST['bitcgc_code'] ) && $this->verify_nonce() ) {
			$code   = sanitize_text_field( wp_unslash( $_POST['bitcgc_code'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
			$result = $this->apply( $code );
			if ( is_wp_error( $result ) ) {
				wc_add_notice( esc_html( $result->get_error_message() ), 'error' );
			} else {
				wc_add_notice( esc_html__( 'Gift card applied.', 'brainlessitc-gift-cards-for-woocommerce' ) );
			}
			wp_safe_redirect( remove_query_arg( array( 'bitcgc_remove_card', 'bitcgc_nonce' ), wp_get_referer() ? wp_get_referer() : wc_get_cart_url() ) );
			exit;
		}

		// Remove link without JavaScript.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified in verify_nonce().
		if ( isset( $_GET['bitcgc_remove_card'] ) && $this->verify_nonce() ) {
			$this->remove( sanitize_text_field( wp_unslash( $_GET['bitcgc_remove_card'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified above.
			wc_add_notice( esc_html__( 'Gift card removed.', 'brainlessitc-gift-cards-for-woocommerce' ) );
			wp_safe_redirect( remove_query_arg( array( 'bitcgc_remove_card', 'bitcgc_nonce' ) ) );
			exit;
		}
	}
}
