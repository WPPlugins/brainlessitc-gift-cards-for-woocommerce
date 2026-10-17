<?php
/**
 * Gift card entity.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards\Card;

defined( 'ABSPATH' ) || exit;

/**
 * A gift card row (read model). Changes go through CardRepository so balance
 * updates stay atomic.
 */
class Card {

	const STATUS_ACTIVE   = 'active';
	const STATUS_DISABLED = 'disabled';

	/**
	 * Row data.
	 *
	 * @var array
	 */
	protected $data;

	/**
	 * Constructor.
	 *
	 * @param array $row Database row.
	 */
	public function __construct( array $row ) {
		$meta = array();
		if ( ! empty( $row['meta'] ) && is_string( $row['meta'] ) ) {
			$decoded = json_decode( $row['meta'], true );
			$meta    = is_array( $decoded ) ? $decoded : array();
		} elseif ( isset( $row['meta'] ) && is_array( $row['meta'] ) ) {
			$meta = $row['meta'];
		}
		$row['meta'] = $meta;
		$this->data  = $row;
	}

	/**
	 * Raw field.
	 *
	 * @param string $key Column.
	 * @return mixed
	 */
	public function get( $key ) {
		return isset( $this->data[ $key ] ) ? $this->data[ $key ] : null;
	}

	/**
	 * All data.
	 *
	 * @return array
	 */
	public function to_array() {
		return $this->data;
	}

	/**
	 * ID.
	 *
	 * @return int
	 */
	public function get_id() {
		return (int) $this->get( 'id' );
	}

	/**
	 * Code as issued (with dashes).
	 *
	 * @return string
	 */
	public function get_code() {
		return (string) $this->get( 'code' );
	}

	/**
	 * Stored status (active or disabled).
	 *
	 * @return string
	 */
	public function get_status() {
		return (string) $this->get( 'status' );
	}

	/**
	 * Initial value.
	 *
	 * @return float
	 */
	public function get_initial_amount() {
		return (float) $this->get( 'initial_amount' );
	}

	/**
	 * Remaining balance.
	 *
	 * @return float
	 */
	public function get_balance() {
		return (float) $this->get( 'balance' );
	}

	/**
	 * Currency code.
	 *
	 * @return string
	 */
	public function get_currency() {
		$currency = (string) $this->get( 'currency' );
		return $currency ? $currency : get_woocommerce_currency();
	}

	/**
	 * Purchase order ID (0 for manually created cards).
	 *
	 * @return int
	 */
	public function get_order_id() {
		return (int) $this->get( 'order_id' );
	}

	/**
	 * Recipient email.
	 *
	 * @return string
	 */
	public function get_recipient_email() {
		return (string) $this->get( 'recipient_email' );
	}

	/**
	 * Recipient name.
	 *
	 * @return string
	 */
	public function get_recipient_name() {
		return (string) $this->get( 'recipient_name' );
	}

	/**
	 * Sender name.
	 *
	 * @return string
	 */
	public function get_sender_name() {
		return (string) $this->get( 'sender_name' );
	}

	/**
	 * Sender email.
	 *
	 * @return string
	 */
	public function get_sender_email() {
		return (string) $this->get( 'sender_email' );
	}

	/**
	 * Personal message.
	 *
	 * @return string
	 */
	public function get_message() {
		return (string) $this->get( 'message' );
	}

	/**
	 * Meta value.
	 *
	 * @param string $key      Key.
	 * @param mixed  $fallback Default.
	 * @return mixed
	 */
	public function get_meta( $key, $fallback = null ) {
		$meta = $this->data['meta'];
		return array_key_exists( $key, $meta ) ? $meta[ $key ] : $fallback;
	}

	/**
	 * Whether the card can be used to pay.
	 *
	 * @return bool
	 */
	public function is_usable() {
		$usable = self::STATUS_ACTIVE === $this->get_status() && $this->get_balance() > 0;

		/**
		 * Filter whether a card can be used to pay.
		 *
		 * @param bool $usable Usable.
		 * @param Card $card   Card.
		 */
		return (bool) apply_filters( 'bitcgc_card_is_usable', $usable, $this );
	}

	/**
	 * Display status: active, redeemed, disabled (or a custom status).
	 *
	 * @return string
	 */
	public function get_display_status() {
		$status = $this->get_status();
		if ( self::STATUS_ACTIVE === $status ) {
			$status = $this->get_balance() <= 0 ? 'redeemed' : 'active';
		}

		/**
		 * Filter the status shown for a card in lists and screens.
		 *
		 * @param string $status Display status.
		 * @param Card   $card   Card.
		 */
		return (string) apply_filters( 'bitcgc_card_display_status', $status, $this );
	}

	/**
	 * Human readable status.
	 *
	 * @return string
	 */
	public function get_status_label() {
		$labels = self::status_labels();
		$status = $this->get_display_status();
		return isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( $status );
	}

	/**
	 * Statuses that can be stored for a card.
	 *
	 * @return string[]
	 */
	public static function stored_statuses() {
		/**
		 * Filter the statuses a card can be set to.
		 *
		 * @param string[] $statuses Statuses.
		 */
		return array_values( array_unique( array_merge( array( self::STATUS_ACTIVE, self::STATUS_DISABLED ), (array) apply_filters( 'bitcgc_card_stored_statuses', array() ) ) ) );
	}

	/**
	 * Display status labels.
	 *
	 * @return array
	 */
	public static function status_labels() {
		$labels = array(
			'active'   => __( 'Active', 'brainlessitc-gift-cards-for-woocommerce' ),
			'redeemed' => __( 'Fully redeemed', 'brainlessitc-gift-cards-for-woocommerce' ),
			'disabled' => __( 'Disabled', 'brainlessitc-gift-cards-for-woocommerce' ),
		);

		/**
		 * Filter the card status labels (status => label).
		 *
		 * @param array $labels Labels.
		 */
		return (array) apply_filters( 'bitcgc_card_status_labels', $labels );
	}
}
