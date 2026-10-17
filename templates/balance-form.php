<?php
/**
 * Gift card balance checker form.
 *
 * Override by copying to yourtheme/brainlessitc-gift-cards-for-woocommerce/balance-form.php
 *
 * @package BrainlessITC\GiftCards
 * @version 1.0.0
 *
 * @var string     $title
 * @var string     $nonce
 * @var array|null $result
 */

defined( 'ABSPATH' ) || exit;

$bitcgc_id = wp_unique_id( 'bitcgc-balance-' );
?>
<div class="bitcgc-balance">
	<?php if ( '' !== $title ) : ?>
		<h2 class="bitcgc-balance__title"><?php echo esc_html( $title ); ?></h2>
	<?php endif; ?>
	<form class="bitcgc-balance__form" method="post">
		<label for="<?php echo esc_attr( $bitcgc_id ); ?>" class="bitcgc-balance__label"><?php esc_html_e( 'Gift card code', 'brainlessitc-gift-cards-for-woocommerce' ); ?></label>
		<span class="bitcgc-balance__row">
			<input type="text" id="<?php echo esc_attr( $bitcgc_id ); ?>" name="bitcgc_balance_code" class="input-text" autocomplete="off" required placeholder="<?php esc_attr_e( 'XXXX-XXXX-XXXX-XXXX', 'brainlessitc-gift-cards-for-woocommerce' ); ?>">
			<button type="submit" class="button<?php echo esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '' ); ?>"><?php esc_html_e( 'Check balance', 'brainlessitc-gift-cards-for-woocommerce' ); ?></button>
		</span>
		<input type="hidden" name="bitcgc_balance_nonce" value="<?php echo esc_attr( $nonce ); ?>">
		<p class="bitcgc-balance__result<?php echo $result ? ( $result['success'] ? ' is-success' : ' is-error' ) : ''; ?>" role="status" aria-live="polite"><?php echo $result ? esc_html( $result['message'] ) : ''; ?></p>
	</form>
</div>
