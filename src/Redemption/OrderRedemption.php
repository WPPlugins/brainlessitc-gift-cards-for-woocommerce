<?php
/**
 * Gift cards used to pay orders.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards\Redemption;

use BrainlessITC\GiftCards\Card\CardRepository;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Stores the gift cards used for an order and keeps card balances in sync.
 *
 * Two order meta values are kept:
 *  - `_bitcgc_redemptions`: what the order should be paid with (card_id, code, amount).
 *  - `_bitcgc_debits`: what was actually taken from each card (card_id => amount).
 *
 * reconcile() moves the debits towards the target (or to zero when the order is
 * cancelled), so retries, cancellations and restores are all idempotent.
 */
class OrderRedemption {

	const META   = '_bitcgc_redemptions';
	const DEBITS = '_bitcgc_debits';

	/**
	 * Card repository.
	 *
	 * @var CardRepository
	 */
	private $cards;

	/**
	 * Cart redemption.
	 *
	 * @var CartRedemption
	 */
	private $cart;

	/**
	 * Constructor.
	 *
	 * @param CardRepository $cards Repository.
	 * @param CartRedemption $cart  Cart redemption.
	 */
	public function __construct( CardRepository $cards, CartRedemption $cart ) {
		$this->cards = $cards;
		$this->cart  = $cart;
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		// Classic checkout.
		add_action( 'woocommerce_checkout_create_order', array( $this, 'set_from_cart' ) );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'classic_processed' ), 10, 3 );

		// Block checkout (Store API).
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'store_api_update_order' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'store_api_processed' ) );

		// Keep the order total right whenever it is recalculated.
		add_action( 'woocommerce_order_after_calculate_totals', array( $this, 'after_calculate_totals' ), 10, 2 );

		// Balance restore / re-apply.
		add_action( 'woocommerce_order_status_changed', array( $this, 'status_changed' ), 10, 3 );
		add_action( 'woocommerce_before_trash_order', array( $this, 'before_trash' ), 10, 2 );
		add_action( 'woocommerce_before_delete_order', array( $this, 'before_trash' ), 10, 2 );
		add_action( 'woocommerce_untrash_order', array( $this, 'untrash' ) );

		// Display.
		add_filter( 'woocommerce_get_order_item_totals', array( $this, 'order_item_totals' ), 10, 2 );
		add_action( 'woocommerce_admin_order_totals_after_tax', array( $this, 'admin_totals' ) );
	}

	/**
	 * Redemptions of an order.
	 *
	 * @param \WC_Order $order Order.
	 * @return array[] Each: card_id, code, amount.
	 */
	public static function get_redemptions( $order ) {
		$rows = $order->get_meta( self::META );
		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * Sum paid with gift cards.
	 *
	 * @param \WC_Order $order Order.
	 * @return float
	 */
	public static function get_total( $order ) {
		return bitcgc_round( array_sum( wp_list_pluck( self::get_redemptions( $order ), 'amount' ) ) );
	}

	/**
	 * Copy the applied cards of the cart to the order (no save).
	 *
	 * @param \WC_Order $order Order.
	 */
	public function set_from_cart( $order ) {
		if ( ! WC()->cart ) {
			return;
		}
		if ( $this->cart->get_codes() && ! $this->cart->get_applied() ) {
			WC()->cart->calculate_totals();
		}

		$rows = array();
		foreach ( $this->cart->get_applied() as $applied ) {
			if ( $applied['amount'] > 0 ) {
				$rows[] = array(
					'card_id' => (int) $applied['card_id'],
					'code'    => (string) $applied['code'],
					'amount'  => (float) $applied['amount'],
				);
			}
		}

		if ( $rows ) {
			$order->update_meta_data( self::META, $rows );
		} else {
			$order->delete_meta_data( self::META );
		}
	}

	/**
	 * Classic checkout: take the balances once the order exists.
	 *
	 * @param int       $order_id Order ID.
	 * @param array     $posted   Posted data.
	 * @param \WC_Order $order    Order.
	 * @throws \Exception When a balance is no longer available.
	 */
	public function classic_processed( $order_id, $posted, $order ) {
		$order  = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
		$result = $this->reconcile( $order );
		if ( is_wp_error( $result ) ) {
			throw new \Exception( esc_html( $result->get_error_message() ) );
		}
	}

	/**
	 * Store API: copy the cart cards to the order and recalculate.
	 *
	 * @param \WC_Order $order Order.
	 */
	public function store_api_update_order( $order ) {
		$this->set_from_cart( $order );
		$order->calculate_totals();
	}

	/**
	 * Store API: take the balances before payment.
	 *
	 * @param \WC_Order $order Order.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When a balance is no longer available.
	 */
	public function store_api_processed( $order ) {
		$result = $this->reconcile( $order );
		if ( is_wp_error( $result ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'bitcgc_balance_changed', esc_html( $result->get_error_message() ), 409 );
		}
	}

	/**
	 * Subtract gift cards from a recalculated order total.
	 *
	 * @param bool                $and_taxes Taxes recalculated.
	 * @param \WC_Abstract_Order $order     Order.
	 */
	public function after_calculate_totals( $and_taxes, $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$used = self::get_total( $order );
		if ( $used > 0 ) {
			$order->set_total( max( 0, bitcgc_round( (float) $order->get_total( 'edit' ) - $used ) ) );
		}
	}

	/**
	 * Move the card balances of an order to the target state.
	 *
	 * @param \WC_Order $order   Order.
	 * @param bool      $release True to give all taken balances back.
	 * @return true|WP_Error
	 */
	public function reconcile( $order, $release = false ) {
		if ( ! $order instanceof \WC_Order ) {
			return true;
		}

		$target = array();
		if ( ! $release ) {
			foreach ( self::get_redemptions( $order ) as $row ) {
				$card_id            = (int) $row['card_id'];
				$target[ $card_id ] = bitcgc_round( ( isset( $target[ $card_id ] ) ? $target[ $card_id ] : 0 ) + (float) $row['amount'] );
			}
		}

		$debits = $order->get_meta( self::DEBITS );
		$debits = is_array( $debits ) ? array_map( 'floatval', $debits ) : array();
		if ( ! $target && ! array_filter( $debits ) ) {
			return true;
		}

		$lock = 'bitcgc_order_lock_' . $order->get_id();
		if ( ! add_option( $lock, time(), '', false ) && (int) get_option( $lock ) > time() - 30 ) {
			return new WP_Error( 'bitcgc_locked', __( 'This order is being updated. Please try again in a moment.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		}
		update_option( $lock, time(), false );

		$number = $order->get_order_number();
		$error  = null;
		$taken  = array();

		// 1. Give back what is no longer needed.
		foreach ( $debits as $card_id => $amount ) {
			$want = isset( $target[ $card_id ] ) ? $target[ $card_id ] : 0;
			$diff = bitcgc_round( $amount - $want );
			if ( $diff > 0 ) {
				/* translators: %s: order number */
				$result = $this->cards->credit( $card_id, $diff, array( 'order_id' => $order->get_id(), 'note' => sprintf( __( 'Returned from order #%s', 'brainlessitc-gift-cards-for-woocommerce' ), $number ) ) );
				if ( ! is_wp_error( $result ) ) {
					$debits[ $card_id ] = $want;
					$this->note( $order, $card_id, -$diff );
				}
			}
		}

		// 2. Take what is missing; roll back this run on failure.
		foreach ( $target as $card_id => $want ) {
			$have = isset( $debits[ $card_id ] ) ? $debits[ $card_id ] : 0;
			$diff = bitcgc_round( $want - $have );
			if ( $diff <= 0 ) {
				continue;
			}
			/* translators: %s: order number */
			$result = $this->cards->debit( $card_id, $diff, array( 'order_id' => $order->get_id(), 'note' => sprintf( __( 'Used for order #%s', 'brainlessitc-gift-cards-for-woocommerce' ), $number ) ) );
			if ( is_wp_error( $result ) ) {
				$card  = $this->cards->find( $card_id );
				$error = new WP_Error(
					'bitcgc_balance_changed',
					sprintf(
						/* translators: %s: masked code */
						__( 'The balance of gift card %s changed. Please review your order and try again.', 'brainlessitc-gift-cards-for-woocommerce' ),
						$card ? bitcgc_mask_code( $card->get_code() ) : ''
					)
				);
				break;
			}
			$taken[ $card_id ]  = $diff;
			$debits[ $card_id ] = $want;
		}

		if ( $error ) {
			foreach ( $taken as $card_id => $amount ) {
				/* translators: %s: order number */
				$this->cards->credit( $card_id, $amount, array( 'order_id' => $order->get_id(), 'note' => sprintf( __( 'Checkout of order #%s failed', 'brainlessitc-gift-cards-for-woocommerce' ), $number ) ) );
				$debits[ $card_id ] = bitcgc_round( $debits[ $card_id ] - $amount );
			}
		} else {
			foreach ( $taken as $card_id => $amount ) {
				$this->note( $order, $card_id, $amount );
			}
		}

		$debits = array_filter(
			$debits,
			static function ( $amount ) {
				return $amount > 0;
			}
		);
		if ( $debits ) {
			$order->update_meta_data( self::DEBITS, $debits );
		} else {
			$order->delete_meta_data( self::DEBITS );
		}
		$order->save();
		delete_option( $lock );

		if ( ! $error ) {
			/**
			 * Fires after the gift card balances of an order were synchronised.
			 *
			 * @param \WC_Order $order   Order.
			 * @param bool      $release Whether balances were released.
			 */
			do_action( 'bitcgc_order_reconciled', $order, $release );
		}

		return $error ? $error : true;
	}

	/**
	 * Order note for a balance change.
	 *
	 * @param \WC_Order $order   Order.
	 * @param int       $card_id Card ID.
	 * @param float     $amount  Positive = taken, negative = returned.
	 */
	private function note( $order, $card_id, $amount ) {
		$card = $this->cards->find( $card_id );
		$code = $card ? bitcgc_mask_code( $card->get_code() ) : '#' . $card_id;
		$order->add_order_note(
			$amount > 0
				/* translators: 1: amount, 2: masked code */
				? sprintf( __( '%1$s paid with gift card %2$s.', 'brainlessitc-gift-cards-for-woocommerce' ), bitcgc_plain_price( $amount, $order->get_currency() ), $code )
				/* translators: 1: amount, 2: masked code */
				: sprintf( __( '%1$s returned to gift card %2$s.', 'brainlessitc-gift-cards-for-woocommerce' ), bitcgc_plain_price( -$amount, $order->get_currency() ), $code )
		);
	}

	/**
	 * Release balances of cancelled/refunded orders and take them again if the order comes back.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $from     Old status.
	 * @param string $to       New status.
	 */
	public function status_changed( $order_id, $from, $to ) {
		$release_statuses = array( 'cancelled', 'refunded' );
		$order            = wc_get_order( $order_id );
		if ( ! $order || ! self::get_redemptions( $order ) ) {
			return;
		}

		if ( in_array( $to, $release_statuses, true ) ) {
			$this->reconcile( $order, true );
		} elseif ( in_array( $from, $release_statuses, true ) ) {
			$result = $this->reconcile( $order );
			if ( is_wp_error( $result ) ) {
				$order->add_order_note( __( 'The gift card balance could not be taken again because the card no longer has enough funds. Please collect the difference.', 'brainlessitc-gift-cards-for-woocommerce' ) );
			}
		}
	}

	/**
	 * Release balances when an unpaid order is trashed or deleted.
	 *
	 * @param int       $order_id Order ID.
	 * @param \WC_Order $order    Order.
	 */
	public function before_trash( $order_id, $order = null ) {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || ! $order->get_meta( self::DEBITS ) ) {
			return;
		}
		if ( in_array( $order->get_status(), array( 'pending', 'failed', 'on-hold', 'checkout-draft' ), true ) ) {
			$order->update_meta_data( '_bitcgc_released_on_trash', 'yes' );
			$this->reconcile( $order, true );
		}
	}

	/**
	 * Take the balances again when such an order is restored from the trash.
	 *
	 * @param int $order_id Order ID.
	 */
	public function untrash( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order && 'yes' === $order->get_meta( '_bitcgc_released_on_trash' ) ) {
			$order->delete_meta_data( '_bitcgc_released_on_trash' );
			$result = $this->reconcile( $order );
			if ( is_wp_error( $result ) ) {
				$order->add_order_note( __( 'The gift card balance could not be taken again because the card no longer has enough funds.', 'brainlessitc-gift-cards-for-woocommerce' ) );
			}
		}
	}

	/**
	 * Gift card rows in customer facing order totals (emails, thank you page, account).
	 *
	 * @param array     $rows  Rows.
	 * @param \WC_Order $order Order.
	 * @return array
	 */
	public function order_item_totals( $rows, $order ) {
		$redemptions = $order instanceof \WC_Order ? self::get_redemptions( $order ) : array();
		if ( ! $redemptions ) {
			return $rows;
		}
		$new = array();
		foreach ( $rows as $key => $row ) {
			if ( 'order_total' === $key ) {
				foreach ( $redemptions as $i => $redemption ) {
					$new[ 'bitcgc_card_' . $i ] = array(
						/* translators: %s: masked code */
						'label' => esc_html( sprintf( __( 'Gift card %s:', 'brainlessitc-gift-cards-for-woocommerce' ), bitcgc_mask_code( $redemption['code'] ) ) ),
						'value' => '&minus;' . wc_price( $redemption['amount'], array( 'currency' => $order->get_currency() ) ),
					);
				}
			}
			$new[ $key ] = $row;
		}
		return $new;
	}

	/**
	 * Gift card rows in the admin order totals.
	 *
	 * @param int $order_id Order ID.
	 */
	public function admin_totals( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$debits = $order->get_meta( self::DEBITS );
		foreach ( self::get_redemptions( $order ) as $redemption ) {
			$released = ! isset( $debits[ $redemption['card_id'] ] ) || ! is_array( $debits );
			?>
			<tr class="bitcgc-admin-total">
				<td class="label">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=bitcgc-gift-cards&action=edit&card=' . absint( $redemption['card_id'] ) ) ); ?>">
						<?php
						/* translators: %s: masked code */
						echo esc_html( sprintf( __( 'Gift card %s', 'brainlessitc-gift-cards-for-woocommerce' ), bitcgc_mask_code( $redemption['code'] ) ) );
						?></a><?php echo $released ? ' <span class="description">(' . esc_html__( 'returned to card', 'brainlessitc-gift-cards-for-woocommerce' ) . ')</span>' : ''; ?>:
				</td>
				<td width="1%"></td>
				<td class="total">&minus;<?php echo wp_kses_post( wc_price( $redemption['amount'], array( 'currency' => $order->get_currency() ) ) ); ?></td>
			</tr>
			<?php
		}
	}
}
