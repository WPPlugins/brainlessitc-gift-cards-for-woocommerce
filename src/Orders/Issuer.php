<?php
/**
 * Issues gift cards for paid orders.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards\Orders;

use BrainlessITC\GiftCards\Card\Card;
use BrainlessITC\GiftCards\Card\CardRepository;
use BrainlessITC\GiftCards\Product\Purchase;
use BrainlessITC\GiftCards\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the cards of an order once it is paid and disables unused cards when
 * the order is cancelled or refunded.
 */
class Issuer {

	/**
	 * Cards repository.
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
		add_action( 'woocommerce_order_status_processing', array( $this, 'on_processing' ), 5 );
		add_action( 'woocommerce_order_status_completed', array( $this, 'issue' ), 5 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'on_status_changed' ), 10, 3 );
		add_action( 'woocommerce_order_action_bitcgc_issue_cards', array( $this, 'issue_from_admin' ) );
		add_filter( 'woocommerce_order_actions', array( $this, 'order_actions' ), 10, 2 );
	}

	/**
	 * Issue on "processing" when that is the configured trigger.
	 *
	 * @param int $order_id Order ID.
	 */
	public function on_processing( $order_id ) {
		if ( 'processing' === Settings::get( 'issue_on' ) ) {
			$this->issue( $order_id );
		}
	}

	/**
	 * Create the cards of an order (idempotent per order item).
	 *
	 * @param int|\WC_Order $order Order or ID.
	 * @return Card[] Newly created cards.
	 */
	public function issue( $order ) {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order );
		if ( ! $order instanceof \WC_Order || 'shop_order' !== $order->get_type() ) {
			return array();
		}

		// Guard against two requests issuing the same order at the same time.
		$lock = 'bitcgc_issue_lock_' . $order->get_id();
		if ( ! add_option( $lock, time(), '', false ) ) {
			if ( (int) get_option( $lock ) > time() - 60 ) {
				return array();
			}
			update_option( $lock, time(), false );
		}

		$created = array();
		try {
			foreach ( $order->get_items() as $item ) {
				$data = Purchase::item_data( $item );
				if ( null === $data ) {
					continue;
				}
				$created = array_merge( $created, $this->issue_item( $order, $item, $data ) );
			}
		} finally {
			delete_option( $lock );
		}

		if ( $created ) {
			/**
			 * Fires after gift cards were issued for an order.
			 *
			 * @param Card[]    $created Cards.
			 * @param \WC_Order $order   Order.
			 */
			do_action( 'bitcgc_order_cards_issued', $created, $order );
		}

		return $created;
	}

	/**
	 * Create the missing cards of one order item.
	 *
	 * @param \WC_Order              $order Order.
	 * @param \WC_Order_Item_Product $item  Item.
	 * @param array                  $data  Purchase data.
	 * @return Card[]
	 */
	private function issue_item( \WC_Order $order, \WC_Order_Item_Product $item, array $data ) {
		$existing = $item->get_meta( '_bitcgc_card_ids' );
		$existing = is_array( $existing ) ? array_map( 'absint', $existing ) : array();
		$quantity = max( 0, (int) $item->get_quantity() - absint( $order->get_qty_refunded_for_item( $item->get_id() ) ) );
		$missing  = $quantity - count( $existing );
		if ( $missing <= 0 ) {
			return array();
		}

		$recipient_email = $data['to_self'] || '' === $data['recipient_email'] ? $order->get_billing_email() : $data['recipient_email'];
		$recipient_name  = $data['to_self'] ? trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) : $data['recipient_name'];
		$sender_name     = '' !== $data['sender_name'] ? $data['sender_name'] : trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );

		$created = array();
		for ( $i = 0; $i < $missing; $i++ ) {
			$index = count( $existing );
			$args  = array(
				'amount'          => $data['amount'],
				'currency'        => $order->get_currency(),
				'order_id'        => $order->get_id(),
				'order_item_id'   => $item->get_id(),
				'product_id'      => $item->get_product_id(),
				'customer_id'     => $order->get_customer_id(),
				'sender_name'     => $sender_name,
				'sender_email'    => $order->get_billing_email(),
				'recipient_name'  => $recipient_name,
				'recipient_email' => $recipient_email,
				'message'         => $data['message'],
				'created_by'      => 0,
				/* translators: %s: order number */
				'note'            => sprintf( __( 'Purchased with order #%s', 'brainlessitc-gift-cards-for-woocommerce' ), $order->get_order_number() ),
			);

			/**
			 * Filter the data of a card issued for an order item.
			 *
			 * @param array                  $args  Card data.
			 * @param \WC_Order              $order Order.
			 * @param \WC_Order_Item_Product $item  Item.
			 * @param array                  $data  Purchase data.
			 * @param int                    $index Index of the card within the item (0 based).
			 */
			$args = apply_filters( 'bitcgc_issue_card_args', $args, $order, $item, $data, $index );

			$card = $this->cards->create( $args );
			if ( is_wp_error( $card ) ) {
				/* translators: %s: error message */
				$order->add_order_note( sprintf( __( 'Gift card could not be created: %s', 'brainlessitc-gift-cards-for-woocommerce' ), $card->get_error_message() ) );
				break;
			}

			$existing[] = $card->get_id();
			$created[]  = $card;

			// Persist after every card so a failure never issues duplicates.
			$item->update_meta_data( '_bitcgc_card_ids', $existing );
			$item->save_meta_data();

			$order->add_order_note(
				sprintf(
					/* translators: 1: masked code, 2: amount, 3: recipient email */
					__( 'Gift card %1$s (%2$s) issued for %3$s.', 'brainlessitc-gift-cards-for-woocommerce' ),
					bitcgc_mask_code( $card->get_code() ),
					bitcgc_plain_price( $card->get_initial_amount(), $card->get_currency() ),
					$card->get_recipient_email() ? $card->get_recipient_email() : __( 'no email', 'brainlessitc-gift-cards-for-woocommerce' )
				)
			);

			/**
			 * Fires after a card was issued for an order; delivery is hooked here.
			 *
			 * @param Card      $card  Card.
			 * @param \WC_Order $order Order.
			 */
			do_action( 'bitcgc_card_issued', $card, $order );
		}

		return $created;
	}

	/**
	 * Disable unused cards when the purchase is cancelled or refunded; re-enable them if it is restored.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $from     Old status.
	 * @param string $to       New status.
	 */
	public function on_status_changed( $order_id, $from, $to ) {
		$void_statuses = array( 'cancelled', 'refunded', 'failed' );
		$void          = in_array( $to, $void_statuses, true );
		$restore       = in_array( $from, $void_statuses, true ) && in_array( $to, array( 'processing', 'completed', 'on-hold' ), true );
		if ( ! $void && ! $restore ) {
			return;
		}

		$order = wc_get_order( $order_id );
		foreach ( $this->cards->find_by_order( $order_id ) as $card ) {
			if ( $void && Card::STATUS_ACTIVE === $card->get_status() ) {
				/* translators: %s: order status */
				$this->cards->set_status( $card->get_id(), Card::STATUS_DISABLED, sprintf( __( 'Purchase order changed to %s.', 'brainlessitc-gift-cards-for-woocommerce' ), wc_get_order_status_name( $to ) ) );
				$this->cards->update_meta( $card->get_id(), 'disabled_by_order', 1 );
				if ( $order && $card->get_balance() < $card->get_initial_amount() ) {
					$order->add_order_note(
						sprintf(
							/* translators: 1: masked code, 2: balance */
							__( 'Gift card %1$s was disabled but had already been partly used (remaining balance %2$s).', 'brainlessitc-gift-cards-for-woocommerce' ),
							bitcgc_mask_code( $card->get_code() ),
							bitcgc_plain_price( $card->get_balance(), $card->get_currency() )
						)
					);
				}
			} elseif ( $restore && Card::STATUS_DISABLED === $card->get_status() && $card->get_meta( 'disabled_by_order' ) ) {
				$this->cards->set_status( $card->get_id(), Card::STATUS_ACTIVE, __( 'Purchase order restored.', 'brainlessitc-gift-cards-for-woocommerce' ) );
				$this->cards->update_meta( $card->get_id(), 'disabled_by_order', null );
			}
		}
	}

	/**
	 * "Issue gift cards" order action (for orders paid outside the normal flow).
	 *
	 * @param array     $actions Actions.
	 * @param \WC_Order $order   Order.
	 * @return array
	 */
	public function order_actions( $actions, $order = null ) {
		if ( $order instanceof \WC_Order && $order->is_paid() ) {
			foreach ( $order->get_items() as $item ) {
				if ( null !== Purchase::item_data( $item ) ) {
					$actions['bitcgc_issue_cards'] = __( 'Issue missing gift cards', 'brainlessitc-gift-cards-for-woocommerce' );
					break;
				}
			}
		}
		return $actions;
	}

	/**
	 * Run the order action.
	 *
	 * @param \WC_Order $order Order.
	 */
	public function issue_from_admin( $order ) {
		$created = $this->issue( $order );
		if ( ! $created ) {
			$order->add_order_note( __( 'All gift cards of this order were already issued.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		}
	}
}
