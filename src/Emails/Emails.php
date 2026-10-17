<?php
/**
 * Email registration and gift card delivery.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards\Emails;

use BrainlessITC\GiftCards\Card\Card;
use BrainlessITC\GiftCards\Card\CardRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Registers our WooCommerce emails and delivers issued cards.
 */
class Emails {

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
		add_filter( 'woocommerce_email_classes', array( $this, 'register' ) );
		add_action( 'bitcgc_card_issued', array( $this, 'maybe_deliver' ), 20 );
		add_filter( 'woocommerce_prepare_email_for_preview', array( $this, 'prepare_preview' ) );
	}

	/**
	 * Register email classes.
	 *
	 * @param array $emails Emails.
	 * @return array
	 */
	public function register( $emails ) {
		$emails['bitcgc_gift_card'] = new GiftCardEmail();

		/**
		 * Filter the plugin's email classes.
		 *
		 * @param array $emails Emails.
		 */
		return apply_filters( 'bitcgc_email_classes', $emails );
	}

	/**
	 * Deliver a freshly issued email card.
	 *
	 * @param Card $card Card.
	 */
	public function maybe_deliver( $card ) {
		if ( ! $card instanceof Card || 'email' !== $card->get( 'delivery' ) ) {
			return;
		}

		/**
		 * Filter whether a card is emailed right after it is issued.
		 *
		 * @param bool $now  Deliver now.
		 * @param Card $card Card.
		 */
		if ( apply_filters( 'bitcgc_deliver_card_now', true, $card ) ) {
			$this->deliver( $card );
		}
	}

	/**
	 * Send the gift card email and record the delivery.
	 *
	 * @param Card|int $card Card or ID.
	 * @param bool     $resend Whether this is a manual resend.
	 * @return bool
	 */
	public function deliver( $card, $resend = false ) {
		$card = $card instanceof Card ? $card : $this->cards->find( $card );
		if ( ! $card || ! $card->get_recipient_email() ) {
			return false;
		}

		$mailer = WC()->mailer();
		$emails = $mailer->get_emails();
		if ( empty( $emails['bitcgc_gift_card'] ) ) {
			return false;
		}

		$sent = $emails['bitcgc_gift_card']->trigger( $card );

		if ( $sent ) {
			$this->cards->update_meta( $card->get_id(), 'sent_at', bitcgc_now() );
			$this->cards->log(
				$card->get_id(),
				'note',
				0,
				$card->get_balance(),
				0,
				/* translators: %s: email address */
				sprintf( $resend ? __( 'Gift card email resent to %s.', 'brainlessitc-gift-cards-for-woocommerce' ) : __( 'Gift card email sent to %s.', 'brainlessitc-gift-cards-for-woocommerce' ), $card->get_recipient_email() )
			);

			/**
			 * Fires after a gift card email was sent.
			 *
			 * @param Card $card   Card.
			 * @param bool $resend Manual resend.
			 */
			do_action( 'bitcgc_card_delivered', $this->cards->find( $card->get_id() ), $resend );
		}

		return $sent;
	}

	/**
	 * Dummy card for the WooCommerce email preview.
	 *
	 * @param \WC_Email $email Email.
	 * @return \WC_Email
	 */
	public function prepare_preview( $email ) {
		if ( $email instanceof GiftCardEmail ) {
			$email->set_card( self::dummy_card() );
		}
		return $email;
	}

	/**
	 * A sample card (not saved).
	 *
	 * @return Card
	 */
	public static function dummy_card() {
		return new Card(
			array(
				'id'              => 0,
				'code'            => 'GIFT-7KQ2-M9XA-T4PB-H3ZD',
				'lookup'          => 'GIFT7KQ2M9XAT4PBH3ZD',
				'status'          => Card::STATUS_ACTIVE,
				'initial_amount'  => 50,
				'balance'         => 50,
				'currency'        => get_woocommerce_currency(),
				'product_id'      => 0,
				'sender_name'     => 'Alex',
				'sender_email'    => 'alex@example.com',
				'recipient_name'  => 'Sam',
				'recipient_email' => 'sam@example.com',
				'message'         => __( 'Happy birthday! Treat yourself to something nice.', 'brainlessitc-gift-cards-for-woocommerce' ),
				'delivery'        => 'email',
				'meta'            => '',
			)
		);
	}
}
