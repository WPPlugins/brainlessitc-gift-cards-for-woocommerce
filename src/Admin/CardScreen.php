<?php
/**
 * Gift card admin screens and form handlers.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards\Admin;

use BrainlessITC\GiftCards\Card\Card;
use BrainlessITC\GiftCards\Card\CardRepository;
use BrainlessITC\GiftCards\Emails\Emails;

defined( 'ABSPATH' ) || exit;

/**
 * List, view/edit and create screens.
 */
class CardScreen {

	/**
	 * Repository.
	 *
	 * @var CardRepository
	 */
	private $cards;

	/**
	 * Emails.
	 *
	 * @var Emails
	 */
	private $emails;

	/**
	 * List table (list screen only).
	 *
	 * @var CardsListTable|null
	 */
	private $table = null;

	/**
	 * Constructor.
	 *
	 * @param CardRepository $cards  Repository.
	 * @param Emails         $emails Emails.
	 */
	public function __construct( CardRepository $cards, Emails $emails ) {
		$this->cards  = $cards;
		$this->emails = $emails;
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'admin_post_bitcgc_create_card', array( $this, 'handle_create' ) );
		add_action( 'admin_post_bitcgc_save_card', array( $this, 'handle_save' ) );
		add_action( 'admin_post_bitcgc_adjust_balance', array( $this, 'handle_adjust' ) );
		add_action( 'admin_post_bitcgc_resend_card', array( $this, 'handle_resend' ) );
		add_action( 'admin_post_bitcgc_delete_card', array( $this, 'handle_delete' ) );
		add_filter( 'set-screen-option', array( $this, 'set_screen_option' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'notices' ) );
	}

	/**
	 * Screen load: screen options + bulk actions.
	 */
	public function load() {
		if ( ! current_user_can( Admin::CAP ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		if ( '' === $action || -1 === (int) $action || 0 === strpos( $action, 'bitcgc_' ) ) {
			add_screen_option(
				'per_page',
				array(
					'default' => 20,
					'option'  => 'bitcgc_cards_per_page',
				)
			);
			$this->table = new CardsListTable( $this->cards );
			$this->process_bulk_action();
		}
	}

	/**
	 * Save the per page screen option.
	 *
	 * @param mixed  $status Status.
	 * @param string $option Option.
	 * @param mixed  $value  Value.
	 * @return mixed
	 */
	public function set_screen_option( $status, $option, $value ) {
		return 'bitcgc_cards_per_page' === $option ? max( 1, min( 200, absint( $value ) ) ) : $status;
	}

	/**
	 * Bulk enable/disable/delete.
	 */
	private function process_bulk_action() {
		$action = $this->table ? $this->table->current_action() : false;
		if ( ! $action || 0 !== strpos( $action, 'bitcgc_' ) ) {
			return;
		}
		check_admin_referer( 'bulk-giftcards' );

		$ids = isset( $_REQUEST['card'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_REQUEST['card'] ) ) ) : array();
		$done = 0;
		foreach ( $ids as $id ) {
			if ( 'bitcgc_delete' === $action ) {
				$done += $this->cards->delete( $id ) ? 1 : 0;
			} elseif ( 'bitcgc_enable' === $action ) {
				$done += $this->cards->set_status( $id, Card::STATUS_ACTIVE, __( 'Enabled by bulk action.', 'brainlessitc-gift-cards-for-woocommerce' ) ) ? 1 : 0;
			} elseif ( 'bitcgc_disable' === $action ) {
				$done += $this->cards->set_status( $id, Card::STATUS_DISABLED, __( 'Disabled by bulk action.', 'brainlessitc-gift-cards-for-woocommerce' ) ) ? 1 : 0;
			}
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'bitcgc_notice' => 'bulk',
					'count'          => $done,
				),
				remove_query_arg( array( 'action', 'action2', 'card', '_wpnonce', '_wp_http_referer' ), wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=' . Admin::PAGE ) )
			)
		);
		exit;
	}

	/**
	 * Main page: list or edit.
	 */
	public function render() {
		if ( ! current_user_can( Admin::CAP ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- routing only.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$card   = isset( $_GET['card'] ) ? $this->cards->find( absint( $_GET['card'] ) ) : null;
		// phpcs:enable

		if ( 'edit' === $action ) {
			if ( ! $card ) {
				echo '<div class="wrap"><h1>' . esc_html__( 'Gift card not found', 'brainlessitc-gift-cards-for-woocommerce' ) . '</h1></div>';
				return;
			}
			$this->render_edit( $card );
			return;
		}
		$this->render_list();
	}

	/**
	 * List screen.
	 */
	private function render_list() {
		if ( ! $this->table ) {
			$this->table = new CardsListTable( $this->cards );
		}
		$this->table->prepare_items();
		?>
		<div class="wrap bitcgc-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Gift Cards', 'brainlessitc-gift-cards-for-woocommerce' ); ?></h1>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=bitcgc-add-card' ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add Gift Card', 'brainlessitc-gift-cards-for-woocommerce' ); ?></a>
			<?php
			/**
			 * Fires after the title of the gift cards list.
			 */
			do_action( 'bitcgc_admin_list_title_actions' );
			?>
			<hr class="wp-header-end">
			<?php $this->table->views(); ?>
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( Admin::PAGE ); ?>">
				<?php
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- keeps the current filter.
				if ( isset( $_GET['status'] ) ) :
					?>
					<input type="hidden" name="status" value="<?php echo esc_attr( sanitize_key( wp_unslash( $_GET['status'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>">
				<?php endif; ?>
				<?php
				$this->table->search_box( __( 'Search gift cards', 'brainlessitc-gift-cards-for-woocommerce' ), 'bitcgc-search' );
				$this->table->display();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Edit screen.
	 *
	 * @param Card $card Card.
	 */
	private function render_edit( Card $card ) {
		$currency = array( 'currency' => $card->get_currency() );
		$order    = $card->get_order_id() ? wc_get_order( $card->get_order_id() ) : null;
		$product  = $card->get( 'product_id' ) ? wc_get_product( (int) $card->get( 'product_id' ) ) : null;
		$tx       = $this->cards->transactions( $card->get_id() );
		$labels   = CardRepository::transaction_labels();
		$back     = admin_url( 'admin.php?page=' . Admin::PAGE );
		?>
		<div class="wrap bitcgc-wrap bitcgc-edit">
			<h1 class="wp-heading-inline">
				<?php
				/* translators: %s: gift card code */
				echo esc_html( sprintf( __( 'Gift card %s', 'brainlessitc-gift-cards-for-woocommerce' ), $card->get_code() ) );
				?>
			</h1>
			<a href="<?php echo esc_url( $back ); ?>" class="page-title-action"><?php esc_html_e( 'Back to gift cards', 'brainlessitc-gift-cards-for-woocommerce' ); ?></a>
			<hr class="wp-header-end">

			<div class="bitcgc-columns">
				<div class="bitcgc-main">
					<div class="bitcgc-card-summary">
						<div class="bitcgc-card-summary__code">
							<code id="bitcgc-code"><?php echo esc_html( $card->get_code() ); ?></code>
							<button type="button" class="button button-small bitcgc-copy" data-target="bitcgc-code"><?php esc_html_e( 'Copy', 'brainlessitc-gift-cards-for-woocommerce' ); ?></button>
						</div>
						<div class="bitcgc-card-summary__figures">
							<div><span class="bitcgc-card-summary__label"><?php esc_html_e( 'Balance', 'brainlessitc-gift-cards-for-woocommerce' ); ?></span><strong><?php echo wp_kses_post( wc_price( $card->get_balance(), $currency ) ); ?></strong></div>
							<div><span class="bitcgc-card-summary__label"><?php esc_html_e( 'Amount', 'brainlessitc-gift-cards-for-woocommerce' ); ?></span><strong><?php echo wp_kses_post( wc_price( $card->get_initial_amount(), $currency ) ); ?></strong></div>
							<div><span class="bitcgc-card-summary__label"><?php esc_html_e( 'Status', 'brainlessitc-gift-cards-for-woocommerce' ); ?></span><mark class="bitcgc-status bitcgc-status--<?php echo esc_attr( $card->get_display_status() ); ?>"><span><?php echo esc_html( $card->get_status_label() ); ?></span></mark></div>
						</div>
						<ul class="bitcgc-card-summary__meta">
							<li>
								<?php esc_html_e( 'Created:', 'brainlessitc-gift-cards-for-woocommerce' ); ?>
								<?php echo esc_html( bitcgc_format_date( (string) $card->get( 'created_at' ), true ) ); ?>
							</li>
							<li>
								<?php esc_html_e( 'Order:', 'brainlessitc-gift-cards-for-woocommerce' ); ?>
								<?php if ( $order ) : ?>
									<a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">#<?php echo esc_html( $order->get_order_number() ); ?></a>
								<?php else : ?>
									<?php esc_html_e( 'Created manually', 'brainlessitc-gift-cards-for-woocommerce' ); ?>
								<?php endif; ?>
							</li>
							<?php if ( $product ) : ?>
								<li><?php esc_html_e( 'Product:', 'brainlessitc-gift-cards-for-woocommerce' ); ?> <a href="<?php echo esc_url( (string) get_edit_post_link( $product->get_id() ) ); ?>"><?php echo esc_html( $product->get_name() ); ?></a></li>
							<?php endif; ?>
							<li>
								<?php esc_html_e( 'Email sent:', 'brainlessitc-gift-cards-for-woocommerce' ); ?>
								<?php
								if ( $card->get_meta( 'sent_at' ) ) {
									$bitcgc_sent = bitcgc_format_date( (string) $card->get_meta( 'sent_at' ), true );
								} elseif ( 'email' !== $card->get( 'delivery' ) ) {
									$bitcgc_sent = __( 'Not sent by email', 'brainlessitc-gift-cards-for-woocommerce' );
								} else {
									$bitcgc_sent = __( 'Not yet', 'brainlessitc-gift-cards-for-woocommerce' );
								}

								/**
								 * Filter the "Email sent" text on the gift card screen.
								 *
								 * @param string $text Text.
								 * @param Card   $card Card.
								 */
								echo esc_html( (string) apply_filters( 'bitcgc_admin_card_delivery_text', $bitcgc_sent, $card ) );
								?>
							</li>
							<?php
							/**
							 * Extra summary rows.
							 *
							 * @param Card $card Card.
							 */
							do_action( 'bitcgc_admin_card_summary', $card );
							?>
						</ul>
					</div>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bitcgc-panel">
						<h2><?php esc_html_e( 'Details', 'brainlessitc-gift-cards-for-woocommerce' ); ?></h2>
						<input type="hidden" name="action" value="bitcgc_save_card">
						<input type="hidden" name="card" value="<?php echo esc_attr( (string) $card->get_id() ); ?>">
						<?php wp_nonce_field( 'bitcgc_save_card_' . $card->get_id() ); ?>
						<table class="form-table" role="presentation">
							<?php $this->field_rows( $card ); ?>
							<tr>
								<th scope="row"><label for="bitcgc-status"><?php esc_html_e( 'Status', 'brainlessitc-gift-cards-for-woocommerce' ); ?></label></th>
								<td>
									<select id="bitcgc-status" name="bitcgc_status">
										<option value="active" <?php selected( Card::STATUS_DISABLED !== $card->get_status() ); ?>><?php esc_html_e( 'Active', 'brainlessitc-gift-cards-for-woocommerce' ); ?></option>
										<option value="disabled" <?php selected( Card::STATUS_DISABLED === $card->get_status() ); ?>><?php esc_html_e( 'Disabled', 'brainlessitc-gift-cards-for-woocommerce' ); ?></option>
									</select>
									<p class="description"><?php esc_html_e( 'Disabled cards cannot be used at checkout.', 'brainlessitc-gift-cards-for-woocommerce' ); ?></p>
								</td>
							</tr>
							<?php
							/**
							 * Extra edit rows.
							 *
							 * @param Card $card Card.
							 */
							do_action( 'bitcgc_admin_card_fields', $card );
							?>
						</table>
						<?php submit_button( __( 'Save changes', 'brainlessitc-gift-cards-for-woocommerce' ) ); ?>
					</form>

					<div class="bitcgc-panel">
						<h2><?php esc_html_e( 'History', 'brainlessitc-gift-cards-for-woocommerce' ); ?></h2>
						<table class="widefat striped bitcgc-history">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Date', 'brainlessitc-gift-cards-for-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'Event', 'brainlessitc-gift-cards-for-woocommerce' ); ?></th>
									<th class="num"><?php esc_html_e( 'Change', 'brainlessitc-gift-cards-for-woocommerce' ); ?></th>
									<th class="num"><?php esc_html_e( 'Balance', 'brainlessitc-gift-cards-for-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'Order', 'brainlessitc-gift-cards-for-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'Note', 'brainlessitc-gift-cards-for-woocommerce' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $tx as $row ) : ?>
									<?php
									$bitcgc_amount = (float) $row['amount'];
									$bitcgc_order  = $row['order_id'] ? wc_get_order( (int) $row['order_id'] ) : null;
									$bitcgc_user   = $row['user_id'] ? get_userdata( (int) $row['user_id'] ) : null;
									?>
									<tr>
										<td><?php echo esc_html( bitcgc_format_date( $row['created_at'], true ) ); ?></td>
										<td><?php echo esc_html( isset( $labels[ $row['type'] ] ) ? $labels[ $row['type'] ] : $row['type'] ); ?></td>
										<td class="num <?php echo $bitcgc_amount < 0 ? 'is-negative' : ( $bitcgc_amount > 0 ? 'is-positive' : '' ); ?>">
											<?php echo abs( $bitcgc_amount ) > 0 ? ( $bitcgc_amount < 0 ? '&minus;' : '+' ) . wp_kses_post( wc_price( abs( $bitcgc_amount ), $currency ) ) : '&ndash;'; ?>
										</td>
										<td class="num"><?php echo wp_kses_post( wc_price( (float) $row['balance'], $currency ) ); ?></td>
										<td>
											<?php if ( $bitcgc_order ) : ?>
												<a href="<?php echo esc_url( $bitcgc_order->get_edit_order_url() ); ?>">#<?php echo esc_html( $bitcgc_order->get_order_number() ); ?></a>
											<?php elseif ( $row['order_id'] ) : ?>
												#<?php echo esc_html( (string) absint( $row['order_id'] ) ); ?>
											<?php else : ?>
												&ndash;
											<?php endif; ?>
										</td>
										<td>
											<?php echo esc_html( (string) $row['note'] ); ?>
											<?php if ( $bitcgc_user ) : ?>
												<span class="description">(<?php echo esc_html( $bitcgc_user->display_name ); ?>)</span>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>

				<div class="bitcgc-side">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bitcgc-panel">
						<h2><?php esc_html_e( 'Adjust balance', 'brainlessitc-gift-cards-for-woocommerce' ); ?></h2>
						<input type="hidden" name="action" value="bitcgc_adjust_balance">
						<input type="hidden" name="card" value="<?php echo esc_attr( (string) $card->get_id() ); ?>">
						<?php wp_nonce_field( 'bitcgc_adjust_balance_' . $card->get_id() ); ?>
						<p>
							<label for="bitcgc-new-balance"><?php esc_html_e( 'New balance', 'brainlessitc-gift-cards-for-woocommerce' ); ?> (<?php echo esc_html( get_woocommerce_currency_symbol( $card->get_currency() ) ); ?>)</label>
							<input type="text" inputmode="decimal" id="bitcgc-new-balance" name="bitcgc_new_balance" class="widefat wc_input_price" value="<?php echo esc_attr( wc_format_localized_price( (string) $card->get_balance() ) ); ?>" required>
						</p>
						<p>
							<label for="bitcgc-adjust-note"><?php esc_html_e( 'Reason (shown in the history)', 'brainlessitc-gift-cards-for-woocommerce' ); ?></label>
							<input type="text" id="bitcgc-adjust-note" name="bitcgc_note" class="widefat" maxlength="200">
						</p>
						<?php submit_button( __( 'Update balance', 'brainlessitc-gift-cards-for-woocommerce' ), 'secondary', 'submit', false ); ?>
					</form>

					<?php if ( $card->get_recipient_email() ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bitcgc-panel">
							<h2><?php esc_html_e( 'Email', 'brainlessitc-gift-cards-for-woocommerce' ); ?></h2>
							<input type="hidden" name="action" value="bitcgc_resend_card">
							<input type="hidden" name="card" value="<?php echo esc_attr( (string) $card->get_id() ); ?>">
							<?php wp_nonce_field( 'bitcgc_resend_card_' . $card->get_id() ); ?>
							<p>
								<?php
								/* translators: %s: email address */
								echo esc_html( sprintf( __( 'Send the gift card email to %s again.', 'brainlessitc-gift-cards-for-woocommerce' ), $card->get_recipient_email() ) );
								?>
							</p>
							<?php submit_button( __( 'Resend gift card email', 'brainlessitc-gift-cards-for-woocommerce' ), 'secondary', 'submit', false ); ?>
						</form>
					<?php endif; ?>

					<?php
					/**
					 * Extra sidebar boxes on the gift card screen.
					 *
					 * @param Card $card Card.
					 */
					do_action( 'bitcgc_admin_card_sidebar', $card );
					?>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bitcgc-panel bitcgc-panel--danger">
						<h2><?php esc_html_e( 'Delete', 'brainlessitc-gift-cards-for-woocommerce' ); ?></h2>
						<input type="hidden" name="action" value="bitcgc_delete_card">
						<input type="hidden" name="card" value="<?php echo esc_attr( (string) $card->get_id() ); ?>">
						<?php wp_nonce_field( 'bitcgc_delete_card_' . $card->get_id() ); ?>
						<p class="description"><?php esc_html_e( 'Deleting removes the card and its history. To stop the card from being used, disable it instead.', 'brainlessitc-gift-cards-for-woocommerce' ); ?></p>
						<button type="submit" class="button-link bitcgc-delete"><?php esc_html_e( 'Delete permanently', 'brainlessitc-gift-cards-for-woocommerce' ); ?></button>
					</form>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Recipient / sender / message rows (shared by edit and new).
	 *
	 * @param Card|null $card Card.
	 */
	private function field_rows( $card ) {
		$value = static function ( $key ) use ( $card ) {
			return $card ? (string) $card->get( $key ) : '';
		};
		?>
		<tr>
			<th scope="row"><label for="bitcgc-recipient-email"><?php esc_html_e( 'Recipient email', 'brainlessitc-gift-cards-for-woocommerce' ); ?></label></th>
			<td><input type="email" id="bitcgc-recipient-email" name="bitcgc_recipient_email" class="regular-text" value="<?php echo esc_attr( $value( 'recipient_email' ) ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="bitcgc-recipient-name"><?php esc_html_e( 'Recipient name', 'brainlessitc-gift-cards-for-woocommerce' ); ?></label></th>
			<td><input type="text" id="bitcgc-recipient-name" name="bitcgc_recipient_name" class="regular-text" maxlength="100" value="<?php echo esc_attr( $value( 'recipient_name' ) ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="bitcgc-sender-name"><?php esc_html_e( 'From (sender name)', 'brainlessitc-gift-cards-for-woocommerce' ); ?></label></th>
			<td><input type="text" id="bitcgc-sender-name" name="bitcgc_sender_name" class="regular-text" maxlength="100" value="<?php echo esc_attr( $value( 'sender_name' ) ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="bitcgc-message"><?php esc_html_e( 'Message', 'brainlessitc-gift-cards-for-woocommerce' ); ?></label></th>
			<td><textarea id="bitcgc-message" name="bitcgc_message" class="large-text" rows="3"><?php echo esc_textarea( $value( 'message' ) ); ?></textarea></td>
		</tr>
		<?php
	}

	/**
	 * "Add gift card" screen.
	 */
	public function render_new() {
		if ( ! current_user_can( Admin::CAP ) ) {
			return;
		}
		?>
		<div class="wrap bitcgc-wrap">
			<h1><?php esc_html_e( 'Add Gift Card', 'brainlessitc-gift-cards-for-woocommerce' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Create a gift card manually, for example as a giveaway, a store credit or a replacement.', 'brainlessitc-gift-cards-for-woocommerce' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bitcgc-panel bitcgc-new">
				<input type="hidden" name="action" value="bitcgc_create_card">
				<?php wp_nonce_field( 'bitcgc_create_card' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="bitcgc-amount"><?php esc_html_e( 'Amount', 'brainlessitc-gift-cards-for-woocommerce' ); ?> (<?php echo esc_html( get_woocommerce_currency_symbol() ); ?>) <span class="required">*</span></label></th>
						<td><input type="text" inputmode="decimal" id="bitcgc-amount" name="bitcgc_amount" class="regular-text wc_input_price" required></td>
					</tr>
					<tr>
						<th scope="row"><label for="bitcgc-code"><?php esc_html_e( 'Code', 'brainlessitc-gift-cards-for-woocommerce' ); ?></label></th>
						<td>
							<input type="text" id="bitcgc-code" name="bitcgc_code" class="regular-text" maxlength="64" autocomplete="off">
							<p class="description"><?php esc_html_e( 'Leave empty to generate a secure random code. Custom codes need at least 6 letters or digits.', 'brainlessitc-gift-cards-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<?php $this->field_rows( null ); ?>
					<?php
					/**
					 * Extra rows on the "Add gift card" screen.
					 *
					 * @param Card|null $card Always null here.
					 */
					do_action( 'bitcgc_admin_card_fields', null );
					?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Email', 'brainlessitc-gift-cards-for-woocommerce' ); ?></th>
						<td><label><input type="checkbox" name="bitcgc_send_email" value="1" checked> <?php esc_html_e( 'Email the gift card to the recipient now', 'brainlessitc-gift-cards-for-woocommerce' ); ?></label></td>
					</tr>
				</table>
				<?php submit_button( __( 'Create gift card', 'brainlessitc-gift-cards-for-woocommerce' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Read the shared text fields from the current (nonce-verified) request.
	 *
	 * @return array
	 */
	private function posted_fields() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- callers verify the nonce first.
		return array(
			'recipient_email' => isset( $_POST['bitcgc_recipient_email'] ) ? sanitize_email( wp_unslash( $_POST['bitcgc_recipient_email'] ) ) : '',
			'recipient_name'  => isset( $_POST['bitcgc_recipient_name'] ) ? sanitize_text_field( wp_unslash( $_POST['bitcgc_recipient_name'] ) ) : '',
			'sender_name'     => isset( $_POST['bitcgc_sender_name'] ) ? sanitize_text_field( wp_unslash( $_POST['bitcgc_sender_name'] ) ) : '',
			'message'         => isset( $_POST['bitcgc_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['bitcgc_message'] ) ) : '',
		);
		// phpcs:enable
	}

	/**
	 * Card ID from the current request.
	 *
	 * @return int
	 */
	private function posted_card_id() {
		return isset( $_POST['card'] ) ? absint( $_POST['card'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce includes the ID and is verified right after.
	}

	/**
	 * Deny without capability.
	 */
	private function require_cap() {
		if ( ! current_user_can( Admin::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to manage gift cards.', 'brainlessitc-gift-cards-for-woocommerce' ), 403 );
		}
	}

	/**
	 * Redirect back to a card with a notice.
	 *
	 * @param int    $card_id Card ID.
	 * @param string $notice  Notice key.
	 */
	private function back( $card_id, $notice ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => Admin::PAGE,
					'action'         => 'edit',
					'card'           => absint( $card_id ),
					'bitcgc_notice' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Create a card manually.
	 */
	public function handle_create() {
		$this->require_cap();
		check_admin_referer( 'bitcgc_create_card' );

		$fields = $this->posted_fields();
		$amount = isset( $_POST['bitcgc_amount'] ) ? bitcgc_round( wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['bitcgc_amount'] ) ) ) ) : 0;
		$code   = isset( $_POST['bitcgc_code'] ) ? bitcgc_sanitize_code( sanitize_text_field( wp_unslash( $_POST['bitcgc_code'] ) ) ) : '';

		if ( '' !== $fields['recipient_email'] && ! is_email( $fields['recipient_email'] ) ) {
			$this->fail_new( 'email' );
		}

		$args = array_merge(
			$fields,
			array(
				'amount'      => $amount,
				'code'        => $code,
				'created_by'  => get_current_user_id(),
				'note'        => __( 'Created manually.', 'brainlessitc-gift-cards-for-woocommerce' ),
				'sender_name' => '' !== $fields['sender_name'] ? $fields['sender_name'] : get_bloginfo( 'name' ),
			)
		);

		/**
		 * Filter the data of a card created on the "Add gift card" screen.
		 * The request nonce was verified.
		 *
		 * @param array $args Card data.
		 */
		$card = $this->cards->create( apply_filters( 'bitcgc_admin_create_card_args', $args ) );
		if ( is_wp_error( $card ) ) {
			set_transient( 'bitcgc_admin_error_' . get_current_user_id(), $card->get_error_message(), 60 );
			$this->fail_new( 'error' );
		}

		$notice = 'created';
		if ( ! empty( $_POST['bitcgc_send_email'] ) && $card->get_recipient_email() ) {
			$notice = $this->emails->deliver( $card ) ? 'created_sent' : 'created_not_sent';
		}
		$this->back( $card->get_id(), $notice );
	}

	/**
	 * Redirect back to the new card form with an error.
	 *
	 * @param string $notice Notice key.
	 */
	private function fail_new( $notice ) {
		wp_safe_redirect( add_query_arg( 'bitcgc_notice', $notice, admin_url( 'admin.php?page=bitcgc-add-card' ) ) );
		exit;
	}

	/**
	 * Save details.
	 */
	public function handle_save() {
		$this->require_cap();
		$card_id = $this->posted_card_id();
		check_admin_referer( 'bitcgc_save_card_' . $card_id );

		$card = $this->cards->find( $card_id );
		if ( ! $card ) {
			wp_die( esc_html__( 'Gift card not found.', 'brainlessitc-gift-cards-for-woocommerce' ), 404 );
		}

		$fields = $this->posted_fields();
		if ( '' !== $fields['recipient_email'] && ! is_email( $fields['recipient_email'] ) ) {
			$this->back( $card_id, 'email' );
		}
		$this->cards->update( $card_id, $fields );

		$status = isset( $_POST['bitcgc_status'] ) ? sanitize_key( wp_unslash( $_POST['bitcgc_status'] ) ) : '';
		if ( in_array( $status, array( Card::STATUS_ACTIVE, Card::STATUS_DISABLED ), true ) && $status !== $card->get_status() ) {
			$this->cards->set_status( $card_id, $status, __( 'Changed by an administrator.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		}

		/**
		 * Fires after a card was saved on its admin screen. The nonce was verified.
		 *
		 * @param int $card_id Card ID.
		 */
		do_action( 'bitcgc_admin_card_saved', $card_id );

		$this->back( $card_id, 'saved' );
	}

	/**
	 * Adjust the balance.
	 */
	public function handle_adjust() {
		$this->require_cap();
		$card_id = $this->posted_card_id();
		check_admin_referer( 'bitcgc_adjust_balance_' . $card_id );

		$raw     = isset( $_POST['bitcgc_new_balance'] ) ? wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['bitcgc_new_balance'] ) ) ) : '';
		$note    = isset( $_POST['bitcgc_note'] ) ? sanitize_text_field( wp_unslash( $_POST['bitcgc_note'] ) ) : '';
		if ( '' === $raw || ! is_numeric( $raw ) || (float) $raw < 0 ) {
			$this->back( $card_id, 'invalid_balance' );
		}

		$result = $this->cards->set_balance( $card_id, (float) $raw, '' !== $note ? $note : __( 'Adjusted by an administrator.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		$this->back( $card_id, is_wp_error( $result ) ? 'conflict' : 'balance' );
	}

	/**
	 * Resend the email.
	 */
	public function handle_resend() {
		$this->require_cap();
		$card_id = $this->posted_card_id();
		check_admin_referer( 'bitcgc_resend_card_' . $card_id );
		$this->back( $card_id, $this->emails->deliver( $card_id, true ) ? 'sent' : 'not_sent' );
	}

	/**
	 * Delete a card.
	 */
	public function handle_delete() {
		$this->require_cap();
		$card_id = $this->posted_card_id();
		check_admin_referer( 'bitcgc_delete_card_' . $card_id );
		$this->cards->delete( $card_id );
		wp_safe_redirect( add_query_arg( 'bitcgc_notice', 'deleted', admin_url( 'admin.php?page=' . Admin::PAGE ) ) );
		exit;
	}

	/**
	 * Result notices (keys only in the URL, messages are fixed strings).
	 */
	public function notices() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		if ( ! isset( $_GET['bitcgc_notice'] ) || ! Admin::is_plugin_screen() ) {
			return;
		}
		$key   = sanitize_key( wp_unslash( $_GET['bitcgc_notice'] ) );
		$count = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0;
		// phpcs:enable

		$messages = array(
			'created'          => array( 'success', __( 'Gift card created.', 'brainlessitc-gift-cards-for-woocommerce' ) ),
			'created_sent'     => array( 'success', __( 'Gift card created and emailed to the recipient.', 'brainlessitc-gift-cards-for-woocommerce' ) ),
			'created_not_sent' => array( 'warning', __( 'Gift card created, but the email could not be sent.', 'brainlessitc-gift-cards-for-woocommerce' ) ),
			'saved'            => array( 'success', __( 'Gift card saved.', 'brainlessitc-gift-cards-for-woocommerce' ) ),
			'balance'          => array( 'success', __( 'Balance updated.', 'brainlessitc-gift-cards-for-woocommerce' ) ),
			'invalid_balance'  => array( 'error', __( 'Please enter a valid balance (0 or more).', 'brainlessitc-gift-cards-for-woocommerce' ) ),
			'conflict'         => array( 'error', __( 'The balance changed in the meantime. Please review it and try again.', 'brainlessitc-gift-cards-for-woocommerce' ) ),
			'sent'             => array( 'success', __( 'Gift card email sent.', 'brainlessitc-gift-cards-for-woocommerce' ) ),
			'not_sent'         => array( 'error', __( 'The email could not be sent. Check that the "Gift card" email is enabled in WooCommerce > Settings > Emails.', 'brainlessitc-gift-cards-for-woocommerce' ) ),
			'deleted'          => array( 'success', __( 'Gift card deleted.', 'brainlessitc-gift-cards-for-woocommerce' ) ),
			'email'            => array( 'error', __( 'Please enter a valid recipient email address.', 'brainlessitc-gift-cards-for-woocommerce' ) ),
			/* translators: %d: number of gift cards */
			'bulk'             => array( 'success', sprintf( _n( '%d gift card updated.', '%d gift cards updated.', $count, 'brainlessitc-gift-cards-for-woocommerce' ), $count ) ),
		);

		if ( 'error' === $key ) {
			$error = get_transient( 'bitcgc_admin_error_' . get_current_user_id() );
			delete_transient( 'bitcgc_admin_error_' . get_current_user_id() );
			$messages['error'] = array( 'error', $error ? (string) $error : __( 'The gift card could not be created.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		}

		/**
		 * Filter admin notice messages (key => [type, message]).
		 *
		 * @param array $messages Messages.
		 */
		$messages = apply_filters( 'bitcgc_admin_notice_messages', $messages );

		if ( isset( $messages[ $key ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $key ][0] ), esc_html( $messages[ $key ][1] ) );
		}
	}
}
