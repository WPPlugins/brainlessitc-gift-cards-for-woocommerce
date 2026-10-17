<?php
/**
 * Gift card email (HTML).
 *
 * Override by copying to yourtheme/brainlessitc-gift-cards-for-woocommerce/emails/bitcgc-gift-card.php
 *
 * @package BrainlessITC\GiftCards
 * @version 1.0.0
 *
 * @var \BrainlessITC\GiftCards\Card\Card $card
 * @var string    $email_heading
 * @var string    $additional_content
 * @var string    $image_url
 * @var string    $redeem_url
 * @var \WC_Email $email
 */

defined( 'ABSPATH' ) || exit;

$bitcgc_base_color = sanitize_hex_color( (string) get_option( 'woocommerce_email_base_color', '#7f54b3' ) );
$bitcgc_base_color = $bitcgc_base_color ? $bitcgc_base_color : '#7f54b3';
$bitcgc_text_color = wc_light_or_dark( $bitcgc_base_color, '#202020', '#ffffff' );
$bitcgc_sender     = '' !== $card->get_sender_name() ? $card->get_sender_name() : get_bloginfo( 'name' );

do_action( 'woocommerce_email_header', $email_heading, $email );
?>

<p>
	<?php
	if ( '' !== $card->get_recipient_name() ) {
		/* translators: %s: recipient name */
		echo esc_html( sprintf( __( 'Hi %s,', 'brainlessitc-gift-cards-for-woocommerce' ), $card->get_recipient_name() ) );
	} else {
		esc_html_e( 'Hi there,', 'brainlessitc-gift-cards-for-woocommerce' );
	}
	?>
</p>
<p>
	<?php
	/* translators: 1: sender name, 2: amount, 3: store name */
	echo wp_kses_post( sprintf( __( '%1$s sent you a <strong>%2$s</strong> gift card for %3$s.', 'brainlessitc-gift-cards-for-woocommerce' ), esc_html( $bitcgc_sender ), wc_price( $card->get_initial_amount(), array( 'currency' => $card->get_currency() ) ), esc_html( get_bloginfo( 'name' ) ) ) );
	?>
</p>

<table class="bitcgc-email-card" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin: 0 0 24px; border-collapse: separate; border-radius: 12px; overflow: hidden; border: 1px solid #e5e5e5;">
	<?php if ( $image_url ) : ?>
		<tr>
			<td style="padding: 0; line-height: 0;">
				<img src="<?php echo esc_url( $image_url ); ?>" alt="<?php esc_attr_e( 'Gift card', 'brainlessitc-gift-cards-for-woocommerce' ); ?>" width="600" style="display: block; width: 100%; max-width: 600px; height: auto; border: 0; margin: 0;">
			</td>
		</tr>
	<?php endif; ?>
	<tr>
		<td style="padding: 24px; text-align: center; background-color: <?php echo esc_attr( $bitcgc_base_color ); ?>; color: <?php echo esc_attr( $bitcgc_text_color ); ?>;">
			<p style="margin: 0 0 4px; font-size: 14px; letter-spacing: 1px; text-transform: uppercase; color: <?php echo esc_attr( $bitcgc_text_color ); ?>;"><?php esc_html_e( 'Gift card value', 'brainlessitc-gift-cards-for-woocommerce' ); ?></p>
			<p style="margin: 0 0 16px; font-size: 36px; font-weight: bold; line-height: 1.2; color: <?php echo esc_attr( $bitcgc_text_color ); ?>;"><?php echo wp_kses_post( wc_price( $card->get_initial_amount(), array( 'currency' => $card->get_currency() ) ) ); ?></p>
			<p style="margin: 0 0 4px; font-size: 14px; color: <?php echo esc_attr( $bitcgc_text_color ); ?>;"><?php esc_html_e( 'Your code', 'brainlessitc-gift-cards-for-woocommerce' ); ?></p>
			<p style="margin: 0; display: inline-block; padding: 10px 16px; background: #ffffff; color: #202020; border-radius: 6px; font-family: 'Courier New', Courier, monospace; font-size: 20px; font-weight: bold; letter-spacing: 2px;"><?php echo esc_html( $card->get_code() ); ?></p>
			<?php
			/**
			 * Content after the code in the gift card email (HTML).
			 *
			 * @param \BrainlessITC\GiftCards\Card\Card $card       Card.
			 * @param string                            $text_color Text color.
			 */
			do_action( 'bitcgc_email_after_code', $card, $bitcgc_text_color );
			?>
		</td>
	</tr>
</table>

<?php if ( '' !== $card->get_message() ) : ?>
	<div class="bitcgc-email-message" style="margin: 0 0 24px; padding: 16px 20px; border-left: 4px solid <?php echo esc_attr( $bitcgc_base_color ); ?>; background: #f8f8f8; font-style: italic;">
		<?php echo wp_kses_post( wpautop( wptexturize( esc_html( $card->get_message() ) ) ) ); ?>
		<p style="margin: 0; font-style: normal;">&mdash; <?php echo esc_html( $bitcgc_sender ); ?></p>
	</div>
<?php endif; ?>

<p style="text-align: center; margin: 0 0 24px;">
	<a href="<?php echo esc_url( $redeem_url ); ?>" style="display: inline-block; padding: 12px 28px; background-color: <?php echo esc_attr( $bitcgc_base_color ); ?>; color: <?php echo esc_attr( $bitcgc_text_color ); ?>; border-radius: 6px; font-weight: bold; text-decoration: none;"><?php esc_html_e( 'Shop now', 'brainlessitc-gift-cards-for-woocommerce' ); ?></a>
</p>

<?php
/**
 * Fires after the gift card details in the email.
 *
 * @param \BrainlessITC\GiftCards\Card\Card $card  Card.
 * @param \WC_Email                    $email Email.
 */
do_action( 'bitcgc_email_after_card', $card, $email );

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
