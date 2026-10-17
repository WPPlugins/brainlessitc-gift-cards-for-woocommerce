<?php
/**
 * Admin bootstrap: menu, assets, links.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards\Admin;

use BrainlessITC\GiftCards\Card\CardRepository;
use BrainlessITC\GiftCards\Emails\Emails;
use BrainlessITC\GiftCards\Product\GiftCardProduct;

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI wiring.
 */
class Admin {

	const PAGE = 'bitcgc-gift-cards';
	const CAP  = 'manage_woocommerce';

	/**
	 * Card screens.
	 *
	 * @var CardScreen
	 */
	private $screen;

	/**
	 * Constructor.
	 *
	 * @param CardRepository $cards  Repository.
	 * @param Emails         $emails Emails service.
	 */
	public function __construct( CardRepository $cards, Emails $emails ) {
		$this->screen = new CardScreen( $cards, $emails );
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		$this->screen->hooks();

		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'woocommerce_get_settings_pages', array( $this, 'settings_page' ) );
		add_filter( 'plugin_action_links_' . BITCGC_BASENAME, array( $this, 'action_links' ) );
		add_filter( 'woocommerce_screen_ids', array( $this, 'screen_ids' ) );
		add_action( 'admin_notices', array( $this, 'setup_notice' ) );
		add_action( 'admin_post_bitcgc_create_product', array( $this, 'create_product' ) );
		add_action( 'admin_post_bitcgc_dismiss_setup', array( $this, 'dismiss_setup' ) );
	}

	/**
	 * Admin menu.
	 */
	public function menu() {
		$hook = add_menu_page(
			__( 'Gift Cards', 'brainlessitc-gift-cards-for-woocommerce' ),
			__( 'Gift Cards', 'brainlessitc-gift-cards-for-woocommerce' ),
			self::CAP,
			self::PAGE,
			array( $this->screen, 'render' ),
			'dashicons-tickets-alt',
			'55.8'
		);
		add_action( 'load-' . $hook, array( $this->screen, 'load' ) );

		add_submenu_page( self::PAGE, __( 'All Gift Cards', 'brainlessitc-gift-cards-for-woocommerce' ), __( 'All Gift Cards', 'brainlessitc-gift-cards-for-woocommerce' ), self::CAP, self::PAGE, array( $this->screen, 'render' ) );
		$new = add_submenu_page( self::PAGE, __( 'Add Gift Card', 'brainlessitc-gift-cards-for-woocommerce' ), __( 'Add Gift Card', 'brainlessitc-gift-cards-for-woocommerce' ), self::CAP, 'bitcgc-add-card', array( $this->screen, 'render_new' ) );
		add_action( 'load-' . $new, array( $this->screen, 'load' ) );

		/**
		 * Fires after the plugin's own submenus were added.
		 *
		 * @param string $parent Parent menu slug.
		 */
		do_action( 'bitcgc_admin_menu', self::PAGE );

		add_submenu_page( self::PAGE, __( 'Gift Card Settings', 'brainlessitc-gift-cards-for-woocommerce' ), __( 'Settings', 'brainlessitc-gift-cards-for-woocommerce' ), self::CAP, 'admin.php?page=wc-settings&tab=bitcgc' );
	}

	/**
	 * Treat our pages as WooCommerce screens (styles, help tabs).
	 *
	 * @param array $ids Screen IDs.
	 * @return array
	 */
	public function screen_ids( $ids ) {
		$ids[] = 'toplevel_page_' . self::PAGE;
		$ids[] = 'gift-cards_page_bitcgc-add-card';
		return $ids;
	}

	/**
	 * Whether the current screen belongs to the plugin.
	 *
	 * @return bool
	 */
	public static function is_plugin_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		return false !== strpos( $screen->id, 'bitcgc' );
	}

	/**
	 * Admin assets.
	 *
	 * @param string $hook_suffix Hook suffix.
	 */
	public function assets( $hook_suffix ) {
		wp_register_style( 'bitcgc-admin', BITCGC_URL . 'assets/css/admin.css', array(), BITCGC_VERSION );
		wp_register_script( 'bitcgc-admin', BITCGC_URL . 'assets/js/admin.js', array( 'jquery' ), BITCGC_VERSION, true );
		wp_localize_script(
			'bitcgc-admin',
			'bitcgcAdmin',
			array(
				'productType'   => GiftCardProduct::TYPE,
				'confirmDelete' => __( 'Delete this gift card permanently? Its balance and history will be lost.', 'brainlessitc-gift-cards-for-woocommerce' ),
				'copied'        => __( 'Copied', 'brainlessitc-gift-cards-for-woocommerce' ),
				'chooseImage'   => __( 'Choose gift card image', 'brainlessitc-gift-cards-for-woocommerce' ),
				'useImage'      => __( 'Use this image', 'brainlessitc-gift-cards-for-woocommerce' ),
			)
		);

		$screen    = get_current_screen();
		$is_ours   = self::is_plugin_screen();
		$is_wc_tab = 'woocommerce_page_wc-settings' === $hook_suffix && isset( $_GET['tab'] ) && 'bitcgc' === sanitize_key( wp_unslash( $_GET['tab'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides which assets to load.
		$is_prod   = $screen && 'product' === $screen->id;
		$is_order  = $screen && in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true );

		if ( $is_ours || $is_wc_tab || $is_prod || $is_order ) {
			wp_enqueue_style( 'bitcgc-admin' );
			wp_enqueue_script( 'bitcgc-admin' );
		}
		if ( $is_wc_tab ) {
			wp_enqueue_media();
		}
	}

	/**
	 * Register the WooCommerce settings tab.
	 *
	 * @param array $pages Pages.
	 * @return array
	 */
	public function settings_page( $pages ) {
		$pages[] = new SettingsPage();
		return $pages;
	}

	/**
	 * Plugin list links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=wc-settings&tab=bitcgc' ) ), esc_html__( 'Settings', 'brainlessitc-gift-cards-for-woocommerce' ) ),
			sprintf( '<a href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ), esc_html__( 'Gift Cards', 'brainlessitc-gift-cards-for-woocommerce' ) )
		);
		return $links;
	}

	/**
	 * One-time, dismissible setup hint shown only on the plugin's own screens and the plugins list,
	 * until a gift card product exists.
	 */
	public function setup_notice() {
		if ( ! current_user_can( self::CAP ) || get_option( 'bitcgc_setup_dismissed' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! ( 'plugins' === $screen->id || self::is_plugin_screen() ) ) {
			return;
		}
		$existing = wc_get_products(
			array(
				'type'   => GiftCardProduct::TYPE,
				'limit'  => 1,
				'return' => 'ids',
				'status' => array( 'publish', 'draft', 'private' ),
			)
		);
		if ( $existing ) {
			return;
		}
		?>
		<div class="notice notice-info bitcgc-setup-notice">
			<p><strong><?php esc_html_e( 'BrainlessITC Gift Cards is ready.', 'brainlessitc-gift-cards-for-woocommerce' ); ?></strong> <?php esc_html_e( 'Create your first gift card product to start selling gift cards.', 'brainlessitc-gift-cards-for-woocommerce' ); ?></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bitcgc_create_product' ), 'bitcgc_create_product' ) ); ?>"><?php esc_html_e( 'Create a gift card product', 'brainlessitc-gift-cards-for-woocommerce' ); ?></a>
				<a class="button-link" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bitcgc_dismiss_setup' ), 'bitcgc_dismiss_setup' ) ); ?>"><?php esc_html_e( 'Dismiss', 'brainlessitc-gift-cards-for-woocommerce' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Create a draft gift card product and open it.
	 */
	public function create_product() {
		check_admin_referer( 'bitcgc_create_product' );
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_die( esc_html__( 'You are not allowed to create products.', 'brainlessitc-gift-cards-for-woocommerce' ), 403 );
		}

		$product = new GiftCardProduct();
		$product->set_name( __( 'Gift Card', 'brainlessitc-gift-cards-for-woocommerce' ) );
		$product->set_status( 'draft' );
		$product->set_short_description( __( 'Give the gift of choice. Pick an amount, add a personal message and we will email the gift card to the recipient right after purchase.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		$amounts = \BrainlessITC\GiftCards\Settings::parse_amounts( (string) \BrainlessITC\GiftCards\Settings::get( 'default_amounts' ) );
		$amounts = $amounts ? $amounts : array( 25, 50, 100 );
		$product->update_meta_data( '_bitcgc_amounts', $amounts );
		$product->set_regular_price( (string) min( $amounts ) );
		$product->set_virtual( true );
		$product->set_tax_status( 'none' );
		$product->update_meta_data( '_bitcgc_tax_set', 'yes' );
		$product_id = $product->save();

		update_option( 'bitcgc_setup_dismissed', 1, false );
		wp_safe_redirect( admin_url( 'post.php?post=' . absint( $product_id ) . '&action=edit' ) );
		exit;
	}

	/**
	 * Dismiss the setup notice.
	 */
	public function dismiss_setup() {
		check_admin_referer( 'bitcgc_dismiss_setup' );
		if ( current_user_can( self::CAP ) ) {
			update_option( 'bitcgc_setup_dismissed', 1, false );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'plugins.php' ) );
		exit;
	}
}
