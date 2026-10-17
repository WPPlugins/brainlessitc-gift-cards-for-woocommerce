<?php
/**
 * "Have a gift card?" form on the classic cart and checkout pages.
 *
 * Override by copying to yourtheme/brainlessitc-gift-cards-for-woocommerce/cart/bitcgc-redeem-form.php
 *
 * @package BrainlessITC\GiftCards
 * @version 1.0.0
 *
 * @var string $context cart|checkout
 * @var string $nonce
 */

defined( 'ABSPATH' ) || exit;

$bitcgc_id = 'bitcgc-code-' . $context;
?>
<div class="bitcgc-redeem bitcgc-redeem--<?php echo esc_attr( $context ); ?>" data-context="<?php echo esc_attr( $context ); ?>">
	<?php if ( 'checkout' === $context ) : ?>
		<div class="woocommerce-form-coupon-toggle bitcgc-redeem__toggle-wrap">
			<?php
			wc_print_notice(
				esc_html__( 'Have a gift card?', 'brainlessitc-gift-cards-for-woocommerce' ) . ' <a href="#' . esc_attr( $bitcgc_id ) . '" class="bitcgc-redeem__toggle" aria-expanded="false" aria-controls="' . esc_attr( $bitcgc_id ) . '-form">' . esc_html__( 'Click here to enter your code', 'brainlessitc-gift-cards-for-woocommerce' ) . '</a>',
				'notice'
			);
			?>
		</div>
	<?php else : ?>
		<p class="bitcgc-redeem__title"><?php esc_html_e( 'Have a gift card?', 'brainlessitc-gift-cards-for-woocommerce' ); ?></p>
	<?php endif; ?>

	<form class="bitcgc-redeem__form" id="<?php echo esc_attr( $bitcgc_id ); ?>-form" method="post"<?php echo 'checkout' === $context ? ' hidden' : ''; ?>>
		<label for="<?php echo esc_attr( $bitcgc_id ); ?>" class="bitcgc-redeem__label"><?php esc_html_e( 'Gift card code', 'brainlessitc-gift-cards-for-woocommerce' ); ?></label>
		<span class="bitcgc-redeem__row">
			<input type="text" name="bitcgc_code" id="<?php echo esc_attr( $bitcgc_id ); ?>" class="input-text" autocomplete="off" placeholder="<?php esc_attr_e( 'XXXX-XXXX-XXXX-XXXX', 'brainlessitc-gift-cards-for-woocommerce' ); ?>">
			<button type="submit" class="button<?php echo esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '' ); ?>" name="bitcgc_apply_card" value="1"><?php esc_html_e( 'Apply gift card', 'brainlessitc-gift-cards-for-woocommerce' ); ?></button>
		</span>
		<input type="hidden" name="bitcgc_nonce" value="<?php echo esc_attr( $nonce ); ?>">
		<span class="bitcgc-redeem__message" role="status" aria-live="polite"></span>
	</form>
</div>
