<?php
/**
 * A short, dismiss-free note below the plugin settings about the separate
 * premium plugin. It is shown only on the plugin's own settings tab.
 *
 * @package BrainlessITC\GiftCards
 */

defined( 'ABSPATH' ) || exit;

/**
 * Output the note.
 */
function bitcgc_upgrade_box() {
	$url = bitcgc_fs() ? bitcgc_fs()->get_upgrade_url() : 'https://brainlessitc.github.io/wpplugins/brainlessitc-gift-cards-for-woocommerce/#pro';
	?>
	<div class="bitcgc-upgrade-box">
		<h2><?php esc_html_e( 'Need more?', 'brainlessitc-gift-cards-for-woocommerce' ); ?></h2>
		<p><?php esc_html_e( 'BrainlessITC Gift Cards Pro is a separate plugin that adds custom amounts, scheduled delivery, card designs, PDF gift cards with QR codes, expiry dates and reminders, a gift card wallet in My Account, redemption rules, bulk generation with CSV import/export, refunds to gift cards and reports. Your gift cards and settings are kept when you switch.', 'brainlessitc-gift-cards-for-woocommerce' ); ?></p>
		<p><a class="button" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn about BrainlessITC Gift Cards Pro', 'brainlessitc-gift-cards-for-woocommerce' ); ?></a></p>
	</div>
	<?php
}
add_action( 'bitcgc_after_settings', 'bitcgc_upgrade_box' );
