<?php
/**
 * Gift card purchase form.
 *
 * Override by copying to yourtheme/brainlessitc-gift-cards-for-woocommerce/single-product/add-to-cart/bitcgc-gift-card.php
 *
 * @package BrainlessITC\GiftCards
 * @version 1.0.0
 *
 * @var \BrainlessITC\GiftCards\Product\GiftCardProduct $product
 * @var float[]    $amounts
 * @var float      $selected
 * @var array      $values
 * @var int        $max_length
 * @var bool       $requires_email
 * @var bool       $preview
 * @var string     $preview_image
 * @var string     $nonce_field
 * @var string     $store_name
 */

defined( 'ABSPATH' ) || exit;

if ( ! $product->is_purchasable() ) {
	return;
}

echo wp_kses_post( wc_get_stock_html( $product ) );

if ( ! $product->is_in_stock() ) {
	return;
}

$bitcgc_uid = 'bitcgc-' . $product->get_id();

do_action( 'woocommerce_before_add_to_cart_form' );
?>
<form class="cart bitcgc-form" action="<?php echo esc_url( apply_filters( 'woocommerce_add_to_cart_form_action', $product->get_permalink() ) ); ?>" method="post" enctype="multipart/form-data" novalidate data-max-length="<?php echo esc_attr( (string) $max_length ); ?>">
	<?php do_action( 'woocommerce_before_add_to_cart_button' ); ?>

	<?php if ( $preview ) : ?>
		<div class="bitcgc-preview" aria-hidden="true">
			<div class="bitcgc-preview__card<?php echo $preview_image ? ' has-image' : ''; ?>">
				<?php if ( $preview_image ) : ?>
					<img class="bitcgc-preview__image" src="<?php echo esc_url( $preview_image ); ?>" alt="">
				<?php endif; ?>
				<div class="bitcgc-preview__body">
					<span class="bitcgc-preview__store"><?php echo esc_html( $store_name ); ?></span>
					<span class="bitcgc-preview__amount" data-bitcgc-preview="amount"><?php echo $selected > 0 ? wp_kses_post( wc_price( $selected ) ) : ''; ?></span>
					<span class="bitcgc-preview__label"><?php esc_html_e( 'Gift card', 'brainlessitc-gift-cards-for-woocommerce' ); ?></span>
				</div>
			</div>
			<div class="bitcgc-preview__note">
				<p class="bitcgc-preview__to"><?php esc_html_e( 'To:', 'brainlessitc-gift-cards-for-woocommerce' ); ?> <span data-bitcgc-preview="to"><?php echo esc_html( $values['recipient_name'] ); ?></span></p>
				<p class="bitcgc-preview__from"><?php esc_html_e( 'From:', 'brainlessitc-gift-cards-for-woocommerce' ); ?> <span data-bitcgc-preview="from"><?php echo esc_html( $values['sender_name'] ); ?></span></p>
				<p class="bitcgc-preview__message" data-bitcgc-preview="message"><?php echo esc_html( $values['message'] ); ?></p>
			</div>
		</div>
	<?php endif; ?>

	<fieldset class="bitcgc-field bitcgc-amounts">
		<legend class="bitcgc-label"><?php esc_html_e( 'Amount', 'brainlessitc-gift-cards-for-woocommerce' ); ?> <abbr class="required" title="<?php esc_attr_e( 'required', 'brainlessitc-gift-cards-for-woocommerce' ); ?>">*</abbr></legend>
		<div class="bitcgc-amounts__list">
			<?php foreach ( $amounts as $bitcgc_amount ) : ?>
				<label class="bitcgc-amount">
					<input type="radio" name="bitcgc_amount" value="<?php echo esc_attr( wc_format_decimal( $bitcgc_amount ) ); ?>" data-price="<?php echo esc_attr( wp_strip_all_tags( wc_price( $bitcgc_amount ) ) ); ?>" <?php checked( abs( $bitcgc_amount - $selected ) < 0.00001 ); ?>>
					<span class="bitcgc-amount__label"><?php echo wp_kses_post( wc_price( $bitcgc_amount ) ); ?></span>
				</label>
			<?php endforeach; ?>
			<?php
			/**
			 * Additional amount choices after the preset amounts.
			 *
			 * @param \BrainlessITC\GiftCards\Product\GiftCardProduct $product Product.
			 * @param array                                           $values  Posted values.
			 */
			do_action( 'bitcgc_purchase_form_amounts_list_end', $product, $values );
			?>
		</div>
		<?php
		/**
		 * Content at the end of the amount field.
		 *
		 * @param \BrainlessITC\GiftCards\Product\GiftCardProduct $product Product.
		 * @param array                                           $values  Posted values.
		 */
		do_action( 'bitcgc_purchase_form_amounts_after', $product, $values );
		?>
	</fieldset>

	<?php
	/**
	 * Fields right after the amount.
	 *
	 * @param \BrainlessITC\GiftCards\Product\GiftCardProduct $product Product.
	 */
	do_action( 'bitcgc_purchase_form_after_amount', $product );
	?>

	<?php if ( $requires_email ) : ?>
	<div class="bitcgc-field bitcgc-to-self">
		<label class="bitcgc-checkbox">
			<input type="checkbox" name="bitcgc_to_self" value="1" <?php checked( ! empty( $values['to_self'] ) ); ?>>
			<span><?php esc_html_e( 'This gift card is for me', 'brainlessitc-gift-cards-for-woocommerce' ); ?></span>
		</label>
	</div>
	<?php endif; ?>

	<div class="bitcgc-recipient"<?php echo ! empty( $values['to_self'] ) ? ' hidden' : ''; ?>>
		<?php if ( $requires_email ) : ?>
		<p class="bitcgc-field bitcgc-recipient-email">
			<label class="bitcgc-label" for="<?php echo esc_attr( $bitcgc_uid ); ?>-recipient-email"><?php esc_html_e( 'Recipient email', 'brainlessitc-gift-cards-for-woocommerce' ); ?> <abbr class="required" title="<?php esc_attr_e( 'required', 'brainlessitc-gift-cards-for-woocommerce' ); ?>">*</abbr></label>
			<input type="email" class="input-text" id="<?php echo esc_attr( $bitcgc_uid ); ?>-recipient-email" name="bitcgc_recipient_email" value="<?php echo esc_attr( $values['recipient_email'] ); ?>" autocomplete="off" maxlength="200">
		</p>
		<?php endif; ?>
		<?php
		/**
		 * Extra recipient fields.
		 *
		 * @param \BrainlessITC\GiftCards\Product\GiftCardProduct $product Product.
		 */
		do_action( 'bitcgc_purchase_form_recipient_fields', $product );
		?>
		<p class="bitcgc-field">
			<label class="bitcgc-label" for="<?php echo esc_attr( $bitcgc_uid ); ?>-recipient-name"><?php esc_html_e( 'Recipient name', 'brainlessitc-gift-cards-for-woocommerce' ); ?></label>
			<input type="text" class="input-text" id="<?php echo esc_attr( $bitcgc_uid ); ?>-recipient-name" name="bitcgc_recipient_name" value="<?php echo esc_attr( $values['recipient_name'] ); ?>" autocomplete="off" maxlength="100" data-bitcgc-input="to">
		</p>
	</div>

	<p class="bitcgc-field">
		<label class="bitcgc-label" for="<?php echo esc_attr( $bitcgc_uid ); ?>-sender-name"><?php esc_html_e( 'Your name', 'brainlessitc-gift-cards-for-woocommerce' ); ?></label>
		<input type="text" class="input-text" id="<?php echo esc_attr( $bitcgc_uid ); ?>-sender-name" name="bitcgc_sender_name" value="<?php echo esc_attr( $values['sender_name'] ); ?>" autocomplete="name" maxlength="100" data-bitcgc-input="from">
	</p>

	<p class="bitcgc-field">
		<label class="bitcgc-label" for="<?php echo esc_attr( $bitcgc_uid ); ?>-message"><?php esc_html_e( 'Message', 'brainlessitc-gift-cards-for-woocommerce' ); ?></label>
		<textarea class="input-text" id="<?php echo esc_attr( $bitcgc_uid ); ?>-message" name="bitcgc_message" rows="3"<?php echo $max_length > 0 ? ' maxlength="' . esc_attr( (string) $max_length ) . '"' : ''; ?> data-bitcgc-input="message" aria-describedby="<?php echo esc_attr( $bitcgc_uid ); ?>-counter"><?php echo esc_textarea( $values['message'] ); ?></textarea>
		<?php if ( $max_length > 0 ) : ?>
			<small class="bitcgc-counter" id="<?php echo esc_attr( $bitcgc_uid ); ?>-counter" aria-live="polite">
				<?php
				/* translators: %d: maximum number of characters */
				echo esc_html( sprintf( __( 'Up to %d characters', 'brainlessitc-gift-cards-for-woocommerce' ), $max_length ) );
				?>
			</small>
		<?php endif; ?>
	</p>

	<?php
	/**
	 * Additional purchase fields.
	 *
	 * @param \BrainlessITC\GiftCards\Product\GiftCardProduct $product Product.
	 */
	do_action( 'bitcgc_purchase_form_fields', $product );
	?>

	<?php wp_nonce_field( $nonce_field, 'bitcgc_nonce' ); ?>

	<div class="bitcgc-actions">
		<?php
		do_action( 'woocommerce_before_add_to_cart_quantity' );

		woocommerce_quantity_input(
			array(
				'min_value'   => $product->get_min_purchase_quantity(),
				'max_value'   => $product->get_max_purchase_quantity(),
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only re-displays the posted quantity.
				'input_value' => isset( $_POST['quantity'] ) ? wc_stock_amount( sanitize_text_field( wp_unslash( $_POST['quantity'] ) ) ) : $product->get_min_purchase_quantity(),
			)
		);

		do_action( 'woocommerce_after_add_to_cart_quantity' );
		?>
		<button type="submit" name="add-to-cart" value="<?php echo esc_attr( (string) $product->get_id() ); ?>" class="single_add_to_cart_button button alt<?php echo esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '' ); ?>"><?php echo esc_html( $product->single_add_to_cart_text() ); ?></button>
	</div>

	<?php do_action( 'woocommerce_after_add_to_cart_button' ); ?>
</form>
<?php
do_action( 'woocommerce_after_add_to_cart_form' );
