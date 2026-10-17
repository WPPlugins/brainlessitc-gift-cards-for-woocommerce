<?php
/**
 * Gift card email (plain text).
 *
 * Override by copying to yourtheme/brainlessitc-gift-cards-for-woocommerce/emails/plain/bitcgc-gift-card.php
 *
 * @package BrainlessITC\GiftCards
 * @version 1.0.0
 *
 * @var \BrainlessITC\GiftCards\Card\Card $card
 * @var string    $email_heading
 * @var string    $additional_content
 * @var string    $redeem_url
 * @var \WC_Email $email
 */

defined( 'ABSPATH' ) || exit;

$bitcgc_sender = '' !== $card->get_sender_name() ? $card->get_sender_name() : get_bloginfo( 'name' );

echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n";
echo esc_html( wp_strip_all_tags( $email_heading ) );
echo "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

/* translators: 1: sender name, 2: amount, 3: store name */
echo esc_html( sprintf( __( '%1$s sent you a %2$s gift card for %3$s.', 'brainlessitc-gift-cards-for-woocommerce' ), $bitcgc_sender, bitcgc_plain_price( $card->get_initial_amount(), $card->get_currency() ), get_bloginfo( 'name' ) ) ) . "\n\n";

/* translators: %s: gift card code */
echo esc_html( sprintf( __( 'Your code: %s', 'brainlessitc-gift-cards-for-woocommerce' ), $card->get_code() ) ) . "\n";

/**
 * Content after the code in the plain text gift card email.
 *
 * @param \BrainlessITC\GiftCards\Card\Card $card Card.
 */
do_action( 'bitcgc_email_after_code_plain', $card );

if ( '' !== $card->get_message() ) {
	echo "\n----------------------------------------\n";
	echo esc_html( $card->get_message() ) . "\n";
	echo '— ' . esc_html( $bitcgc_sender ) . "\n";
	echo "----------------------------------------\n";
}

/* translators: %s: URL */
echo "\n" . esc_html( sprintf( __( 'Shop now: %s', 'brainlessitc-gift-cards-for-woocommerce' ), esc_url( $redeem_url ) ) ) . "\n\n";

/** This action is documented in templates/emails/bitcgc-gift-card.php */
do_action( 'bitcgc_email_after_card', $card, $email );

if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) );
	echo "\n\n----------------------------------------\n\n";
}

echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
