<?php
/**
 * Personal data export / erasure.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards;

use BrainlessITC\GiftCards\Card\CardRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Integrates gift cards with the WordPress privacy tools.
 */
class Privacy {

	/**
	 * Repository.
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
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
		add_action( 'admin_init', array( $this, 'policy_content' ) );
	}

	/**
	 * Suggested privacy policy text.
	 */
	public function policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content = '<p>' . esc_html__( 'When you buy a gift card we store the recipient’s name and email address, your name and email address and your personal message, to deliver the gift card and to show its balance. When you receive a gift card, the same data is stored together with the card’s balance and its usage history. This data is kept as long as the gift card exists, as part of our sales records.', 'brainlessitc-gift-cards-for-woocommerce' ) . '</p>';
		wp_add_privacy_policy_content( __( 'BrainlessITC Gift Cards', 'brainlessitc-gift-cards-for-woocommerce' ), wp_kses_post( $content ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public function register_exporter( $exporters ) {
		$exporters['bitcgc-gift-cards'] = array(
			'exporter_friendly_name' => __( 'Gift cards', 'brainlessitc-gift-cards-for-woocommerce' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public function register_eraser( $erasers ) {
		$erasers['bitcgc-gift-cards'] = array(
			'eraser_friendly_name' => __( 'Gift cards', 'brainlessitc-gift-cards-for-woocommerce' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Card IDs linked to an email (as recipient or sender), paged.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page (1 based).
	 * @return int[]
	 */
	private function card_ids( $email, $page ) {
		global $wpdb;
		$limit = 50;
		return array_map(
			'absint',
			(array) $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					'SELECT id FROM %i WHERE recipient_email = %s OR sender_email = %s ORDER BY id ASC LIMIT %d OFFSET %d',
					$this->cards->table(),
					$email,
					$email,
					$limit,
					( max( 1, (int) $page ) - 1 ) * $limit
				)
			)
		);
	}

	/**
	 * Export personal data.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public function export( $email, $page = 1 ) {
		$data = array();
		$ids  = $this->card_ids( sanitize_email( $email ), $page );
		foreach ( $ids as $id ) {
			$card = $this->cards->find( $id );
			if ( ! $card ) {
				continue;
			}
			$data[] = array(
				'group_id'    => 'bitcgc-gift-cards',
				'group_label' => __( 'Gift cards', 'brainlessitc-gift-cards-for-woocommerce' ),
				'item_id'     => 'bitcgc-card-' . $card->get_id(),
				'data'        => array(
					array(
						'name'  => __( 'Code', 'brainlessitc-gift-cards-for-woocommerce' ),
						'value' => bitcgc_mask_code( $card->get_code() ),
					),
					array(
						'name'  => __( 'Amount', 'brainlessitc-gift-cards-for-woocommerce' ),
						'value' => bitcgc_plain_price( $card->get_initial_amount(), $card->get_currency() ),
					),
					array(
						'name'  => __( 'Balance', 'brainlessitc-gift-cards-for-woocommerce' ),
						'value' => bitcgc_plain_price( $card->get_balance(), $card->get_currency() ),
					),
					array(
						'name'  => __( 'Recipient', 'brainlessitc-gift-cards-for-woocommerce' ),
						'value' => trim( $card->get_recipient_name() . ' ' . $card->get_recipient_email() ),
					),
					array(
						'name'  => __( 'Sender', 'brainlessitc-gift-cards-for-woocommerce' ),
						'value' => trim( $card->get_sender_name() . ' ' . $card->get_sender_email() ),
					),
					array(
						'name'  => __( 'Message', 'brainlessitc-gift-cards-for-woocommerce' ),
						'value' => $card->get_message(),
					),
					array(
						'name'  => __( 'Created', 'brainlessitc-gift-cards-for-woocommerce' ),
						'value' => bitcgc_format_date( (string) $card->get( 'created_at' ) ),
					),
				),
			);
		}
		return array(
			'data' => $data,
			'done' => count( $ids ) < 50,
		);
	}

	/**
	 * Anonymize personal data. Balances are kept (they are store liabilities).
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array
	 */
	public function erase( $email, $page = 1 ) {
		$email   = sanitize_email( $email );
		$removed = false;
		// Always read page 1: anonymized cards no longer match the email.
		$ids = $this->card_ids( $email, 1 );
		foreach ( $ids as $id ) {
			$card = $this->cards->find( $id );
			if ( ! $card ) {
				continue;
			}
			$fields = array();
			if ( strtolower( $card->get_recipient_email() ) === strtolower( $email ) ) {
				$fields['recipient_email'] = '';
				$fields['recipient_name']  = '';
				$fields['message']         = '';
			}
			if ( strtolower( $card->get_sender_email() ) === strtolower( $email ) ) {
				$fields['sender_email'] = '';
				$fields['sender_name']  = '';
				$fields['message']      = '';
			}
			if ( $fields ) {
				$this->cards->update( $id, $fields );
				$removed = true;
			}
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => $removed ? array() : false,
			'messages'       => $removed ? array( __( 'Gift card names, emails and messages were anonymized; balances were kept.', 'brainlessitc-gift-cards-for-woocommerce' ) ) : array(),
			'done'           => count( $ids ) < 50,
		);
	}
}
