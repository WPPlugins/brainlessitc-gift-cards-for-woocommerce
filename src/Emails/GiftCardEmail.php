<?php
/**
 * Gift card email to the recipient.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards\Emails;

use BrainlessITC\GiftCards\Card\Card;

defined( 'ABSPATH' ) || exit;

/**
 * Sends the gift card (code, amount, message) to the recipient.
 */
class GiftCardEmail extends \WC_Email {

	/**
	 * Card being sent.
	 *
	 * @var Card|null
	 */
	public $card = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id             = 'bitcgc_gift_card';
		$this->customer_email = true;
		$this->title          = __( 'Gift card', 'brainlessitc-gift-cards-for-woocommerce' );
		$this->description    = __( 'Sent to the recipient of a gift card with its code, amount and personal message.', 'brainlessitc-gift-cards-for-woocommerce' );
		$this->template_html  = 'emails/bitcgc-gift-card.php';
		$this->template_plain = 'emails/plain/bitcgc-gift-card.php';
		$this->template_base  = BITCGC_PATH . 'templates/';
		$this->placeholders   = array(
			'{amount}'         => '',
			'{sender_name}'    => '',
			'{recipient_name}' => '',
		);

		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( '{sender_name} sent you a {amount} gift card', 'brainlessitc-gift-cards-for-woocommerce' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'You received a gift card!', 'brainlessitc-gift-cards-for-woocommerce' );
	}

	/**
	 * Default additional content.
	 *
	 * @return string
	 */
	public function get_default_additional_content() {
		return __( 'Enter the code at checkout to pay with your gift card. Any remaining balance stays on the card for your next order.', 'brainlessitc-gift-cards-for-woocommerce' );
	}

	/**
	 * Prepare placeholders for a card.
	 *
	 * @param Card $card Card.
	 */
	public function set_card( Card $card ) {
		$this->card                           = $card;
		$this->recipient                      = $card->get_recipient_email();
		$this->placeholders['{amount}']       = bitcgc_plain_price( $card->get_initial_amount(), $card->get_currency() );
		$this->placeholders['{sender_name}']  = '' !== $card->get_sender_name() ? $card->get_sender_name() : $this->get_blogname();
		$this->placeholders['{recipient_name}'] = $card->get_recipient_name();
	}

	/**
	 * Send the email.
	 *
	 * @param Card $card Card.
	 * @return bool
	 */
	public function trigger( $card ) {
		if ( ! $card instanceof Card ) {
			return false;
		}
		$this->setup_locale();
		$this->set_card( $card );

		$sent = false;
		if ( $this->is_enabled() && $this->get_recipient() ) {
			$sent = (bool) $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}

		$this->restore_locale();
		return $sent;
	}

	/**
	 * Headers, with an optional Bcc to the purchaser.
	 *
	 * @return string
	 */
	public function get_headers() {
		$headers = parent::get_headers();
		if ( $this->card && 'yes' === $this->get_option( 'bcc_purchaser', 'no' ) ) {
			$sender = $this->card->get_sender_email();
			if ( $sender && is_email( $sender ) && strtolower( $sender ) !== strtolower( (string) $this->get_recipient() ) ) {
				$headers .= 'Bcc: ' . $sender . "\r\n";
			}
		}
		return $headers;
	}

	/**
	 * Attachments.
	 *
	 * @return array
	 */
	public function get_attachments() {
		$attachments = parent::get_attachments();
		/**
		 * Filter attachments of the gift card email.
		 *
		 * @param array     $attachments File paths.
		 * @param Card|null $card        Card.
		 */
		return (array) apply_filters( 'bitcgc_gift_card_email_attachments', $attachments, $this->card );
	}

	/**
	 * Template variables.
	 *
	 * @param bool $plain_text Plain text.
	 * @return array
	 */
	protected function template_args( $plain_text ) {
		return array(
			'card'               => $this->card,
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'image_url'          => bitcgc_card_image_url( $this->card ),
			'redeem_url'         => bitcgc_card_redeem_url( $this->card ),
			'sent_to_admin'      => false,
			'plain_text'         => $plain_text,
			'email'              => $this,
		);
	}

	/**
	 * HTML content.
	 *
	 * @return string
	 */
	public function get_content_html() {
		if ( ! $this->card ) {
			return '';
		}
		return wc_get_template_html( $this->template_html, $this->template_args( false ), 'brainlessitc-gift-cards-for-woocommerce/', $this->template_base );
	}

	/**
	 * Plain text content.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		if ( ! $this->card ) {
			return '';
		}
		return wc_get_template_html( $this->template_plain, $this->template_args( true ), 'brainlessitc-gift-cards-for-woocommerce/', $this->template_base );
	}

	/**
	 * Settings fields.
	 */
	public function init_form_fields() {
		parent::init_form_fields();
		$this->form_fields = array_merge(
			array_slice( $this->form_fields, 0, 1, true ),
			array(
				'bcc_purchaser' => array(
					'title'   => __( 'Copy to purchaser', 'brainlessitc-gift-cards-for-woocommerce' ),
					'type'    => 'checkbox',
					'label'   => __( 'Send a blind copy (Bcc) of the gift card email to the person who bought it', 'brainlessitc-gift-cards-for-woocommerce' ),
					'default' => 'no',
				),
			),
			array_slice( $this->form_fields, 1, null, true )
		);
	}
}
