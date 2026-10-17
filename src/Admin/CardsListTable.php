<?php
/**
 * Gift cards list table.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards\Admin;

use BrainlessITC\GiftCards\Card\Card;
use BrainlessITC\GiftCards\Card\CardRepository;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Lists gift cards with search, status views and bulk actions.
 */
class CardsListTable extends \WP_List_Table {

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
		parent::__construct(
			array(
				'singular' => 'giftcard',
				'plural'   => 'giftcards',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Current status filter.
	 *
	 * @return string
	 */
	private function current_status() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		return array_key_exists( $status, Card::status_labels() ) ? $status : '';
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		$columns = array(
			'cb'             => '<input type="checkbox" />',
			'code'           => __( 'Code', 'brainlessitc-gift-cards-for-woocommerce' ),
			'status'         => __( 'Status', 'brainlessitc-gift-cards-for-woocommerce' ),
			'balance'        => __( 'Balance', 'brainlessitc-gift-cards-for-woocommerce' ),
			'initial_amount' => __( 'Amount', 'brainlessitc-gift-cards-for-woocommerce' ),
			'recipient'      => __( 'Recipient', 'brainlessitc-gift-cards-for-woocommerce' ),
			'order'          => __( 'Order', 'brainlessitc-gift-cards-for-woocommerce' ),
			'created_at'     => __( 'Created', 'brainlessitc-gift-cards-for-woocommerce' ),
		);

		/**
		 * Filter the gift cards list columns.
		 *
		 * @param array $columns Columns.
		 */
		return apply_filters( 'bitcgc_admin_list_columns', $columns );
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'code'           => array( 'code', false ),
			'balance'        => array( 'balance', false ),
			'initial_amount' => array( 'initial_amount', false ),
			'recipient'      => array( 'recipient', false ),
			'created_at'     => array( 'created_at', true ),
		);
	}

	/**
	 * Status views.
	 *
	 * @return array
	 */
	protected function get_views() {
		$counts  = $this->cards->count_by_status();
		$current = $this->current_status();
		$base    = admin_url( 'admin.php?page=' . Admin::PAGE );
		$views   = array(
			'all' => sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( $base ),
				'' === $current ? ' class="current" aria-current="page"' : '',
				esc_html__( 'All', 'brainlessitc-gift-cards-for-woocommerce' ),
				array_sum( $counts )
			),
		);
		foreach ( Card::status_labels() as $status => $label ) {
			$views[ $status ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( add_query_arg( 'status', $status, $base ) ),
				$current === $status ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				(int) $counts[ $status ]
			);
		}
		return $views;
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array(
			'bitcgc_enable'  => __( 'Enable', 'brainlessitc-gift-cards-for-woocommerce' ),
			'bitcgc_disable' => __( 'Disable', 'brainlessitc-gift-cards-for-woocommerce' ),
			'bitcgc_delete'  => __( 'Delete permanently', 'brainlessitc-gift-cards-for-woocommerce' ),
		);
	}

	/**
	 * Load items.
	 */
	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list parameters.
		$search  = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'id';
		$order   = isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ? 'ASC' : 'DESC';
		// phpcs:enable

		$per_page = $this->get_items_per_page( 'bitcgc_cards_per_page', 20 );
		$result   = $this->cards->query(
			array(
				'status'   => $this->current_status(),
				'search'   => $search,
				'orderby'  => $orderby,
				'order'    => $order,
				'per_page' => $per_page,
				'page'     => $this->get_pagenum(),
			)
		);

		$this->items = $result['items'];
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
			)
		);
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'code' );
	}

	/**
	 * Empty list text.
	 */
	public function no_items() {
		esc_html_e( 'No gift cards found. Gift cards are created when customers buy a gift card product, or manually with "Add Gift Card".', 'brainlessitc-gift-cards-for-woocommerce' );
	}

	/**
	 * Checkbox column.
	 *
	 * @param Card $item Card.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="card[]" value="%d" />', $item->get_id() );
	}

	/**
	 * Code column with row actions.
	 *
	 * @param Card $item Card.
	 * @return string
	 */
	protected function column_code( $item ) {
		$edit    = admin_url( 'admin.php?page=' . Admin::PAGE . '&action=edit&card=' . $item->get_id() );
		$actions = array(
			'edit' => sprintf( '<a href="%s">%s</a>', esc_url( $edit ), esc_html__( 'View / edit', 'brainlessitc-gift-cards-for-woocommerce' ) ),
		);
		return sprintf( '<a class="row-title bitcgc-code" href="%s">%s</a>', esc_url( $edit ), esc_html( $item->get_code() ) ) . $this->row_actions( $actions );
	}

	/**
	 * Status column.
	 *
	 * @param Card $item Card.
	 * @return string
	 */
	protected function column_status( $item ) {
		return sprintf( '<mark class="bitcgc-status bitcgc-status--%1$s"><span>%2$s</span></mark>', esc_attr( $item->get_display_status() ), esc_html( $item->get_status_label() ) );
	}

	/**
	 * Balance column.
	 *
	 * @param Card $item Card.
	 * @return string
	 */
	protected function column_balance( $item ) {
		return wp_kses_post( wc_price( $item->get_balance(), array( 'currency' => $item->get_currency() ) ) );
	}

	/**
	 * Amount column.
	 *
	 * @param Card $item Card.
	 * @return string
	 */
	protected function column_initial_amount( $item ) {
		return wp_kses_post( wc_price( $item->get_initial_amount(), array( 'currency' => $item->get_currency() ) ) );
	}

	/**
	 * Recipient column.
	 *
	 * @param Card $item Card.
	 * @return string
	 */
	protected function column_recipient( $item ) {
		$out = '';
		if ( $item->get_recipient_name() ) {
			$out .= esc_html( $item->get_recipient_name() ) . '<br>';
		}
		if ( $item->get_recipient_email() ) {
			$out .= '<a href="mailto:' . esc_attr( $item->get_recipient_email() ) . '">' . esc_html( $item->get_recipient_email() ) . '</a>';
		}
		return $out ? $out : '&ndash;';
	}

	/**
	 * Order column.
	 *
	 * @param Card $item Card.
	 * @return string
	 */
	protected function column_order( $item ) {
		$order = $item->get_order_id() ? wc_get_order( $item->get_order_id() ) : null;
		if ( ! $order ) {
			return $item->get_order_id() ? '#' . absint( $item->get_order_id() ) : esc_html__( 'Manual', 'brainlessitc-gift-cards-for-woocommerce' );
		}
		return sprintf( '<a href="%s">#%s</a>', esc_url( $order->get_edit_order_url() ), esc_html( $order->get_order_number() ) );
	}

	/**
	 * Created column.
	 *
	 * @param Card $item Card.
	 * @return string
	 */
	protected function column_created_at( $item ) {
		return esc_html( bitcgc_format_date( (string) $item->get( 'created_at' ) ) );
	}

	/**
	 * Other columns (extensions).
	 *
	 * @param Card   $item        Card.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		/**
		 * Output of a custom list column.
		 *
		 * @param string $html        HTML.
		 * @param Card   $item        Card.
		 * @param string $column_name Column.
		 */
		return wp_kses_post( (string) apply_filters( 'bitcgc_admin_list_column', '', $item, $column_name ) );
	}
}
