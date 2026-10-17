<?php
/**
 * Gift card persistence.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards\Card;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Data access for gift cards and their transaction log.
 *
 * Balance changes use single conditional UPDATE statements, so two checkouts
 * can never spend the same balance twice.
 */
class CardRepository {

	const CACHE_GROUP = 'bitcgc_cards';

	/**
	 * Columns that can be changed with update().
	 *
	 * @var string[]
	 */
	private $updatable = array( 'status', 'order_id', 'order_item_id', 'product_id', 'customer_id', 'sender_name', 'sender_email', 'recipient_name', 'recipient_email', 'message', 'delivery' );

	/**
	 * Additional columns registered by extensions (column => int|datetime|text|key|email).
	 *
	 * @return array
	 */
	public function extra_columns() {
		/**
		 * Filter additional card columns that create() and update() may write.
		 * Code that registers a column must also add it to the table.
		 *
		 * @param array $columns Column => type (int, datetime, text, key or email).
		 */
		$columns = (array) apply_filters( 'bitcgc_card_columns', array() );
		return array_diff_key( $columns, array_flip( array_merge( $this->updatable, array( 'id', 'code', 'lookup', 'initial_amount', 'balance', 'currency', 'meta', 'created_by', 'created_at', 'updated_at' ) ) ) );
	}

	/**
	 * Sanitize a value for an extra column.
	 *
	 * @param string $type  Column type.
	 * @param mixed  $value Value.
	 * @return mixed
	 */
	private function sanitize_extra( $type, $value ) {
		switch ( $type ) {
			case 'datetime':
				return $this->sanitize_datetime( $value );
			case 'text':
				return sanitize_text_field( (string) $value );
			case 'key':
				return sanitize_key( (string) $value );
			case 'email':
				return sanitize_email( (string) $value );
			default:
				return absint( $value );
		}
	}

	/**
	 * Cards table.
	 *
	 * @return string
	 */
	public function table() {
		global $wpdb;
		return $wpdb->prefix . 'bitcgc_cards';
	}

	/**
	 * Transactions table.
	 *
	 * @return string
	 */
	public function tx_table() {
		global $wpdb;
		return $wpdb->prefix . 'bitcgc_transactions';
	}

	/**
	 * Find a card by ID.
	 *
	 * @param int $id ID.
	 * @return Card|null
	 */
	public function find( $id ) {
		global $wpdb;
		$id = absint( $id );
		if ( ! $id ) {
			return null;
		}
		$row = wp_cache_get( $id, self::CACHE_GROUP );
		if ( false === $row ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->table(), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			wp_cache_set( $id, $row ? $row : 0, self::CACHE_GROUP );
		}
		return $row ? new Card( $row ) : null;
	}

	/**
	 * Find a card by code (case, spaces and dashes are ignored).
	 *
	 * @param string $code Code.
	 * @return Card|null
	 */
	public function find_by_code( $code ) {
		global $wpdb;
		$lookup = bitcgc_lookup_code( $code );
		if ( strlen( $lookup ) < 4 ) {
			return null;
		}
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE lookup = %s', $this->table(), $lookup ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $id ? $this->find( $id ) : null;
	}

	/**
	 * Cards bought with an order.
	 *
	 * @param int $order_id Order ID.
	 * @return Card[]
	 */
	public function find_by_order( $order_id ) {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE order_id = %d ORDER BY id ASC', $this->table(), absint( $order_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_values( array_filter( array_map( array( $this, 'find' ), $ids ) ) );
	}

	/**
	 * Whether a code (or its lookup form) already exists.
	 *
	 * @param string $code Code.
	 * @return bool
	 */
	public function code_exists( $code ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE lookup = %s', $this->table(), bitcgc_lookup_code( $code ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Create a card.
	 *
	 * @param array $args {
	 *     Card data. `amount` is required; `code` is generated when empty.
	 * }
	 * @return Card|WP_Error
	 */
	public function create( array $args ) {
		global $wpdb;

		$defaults = array(
			'code'            => '',
			'amount'          => 0,
			'currency'        => get_woocommerce_currency(),
			'status'          => Card::STATUS_ACTIVE,
			'order_id'        => 0,
			'order_item_id'   => 0,
			'product_id'      => 0,
			'customer_id'     => 0,
			'sender_name'     => '',
			'sender_email'    => '',
			'recipient_name'  => '',
			'recipient_email' => '',
			'message'         => '',
			'delivery'        => 'email',
			'created_by'      => get_current_user_id(),
			'meta'            => array(),
			'note'            => '',
		);

		/**
		 * Filter the data of a card about to be created.
		 *
		 * @param array $args Card data.
		 */
		$args   = wp_parse_args( apply_filters( 'bitcgc_create_card_args', $args ), $defaults );
		$amount = bitcgc_round( $args['amount'] );
		if ( $amount <= 0 ) {
			return new WP_Error( 'bitcgc_invalid_amount', __( 'The gift card amount must be greater than zero.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		}

		$custom_code = bitcgc_sanitize_code( $args['code'] );
		if ( '' !== $custom_code ) {
			if ( strlen( bitcgc_lookup_code( $custom_code ) ) < 6 ) {
				return new WP_Error( 'bitcgc_invalid_code', __( 'Gift card codes must contain at least 6 letters or digits.', 'brainlessitc-gift-cards-for-woocommerce' ) );
			}
			if ( $this->code_exists( $custom_code ) ) {
				return new WP_Error( 'bitcgc_duplicate_code', __( 'A gift card with this code already exists.', 'brainlessitc-gift-cards-for-woocommerce' ) );
			}
		}

		$now      = bitcgc_now();
		$attempts = 0;
		do {
			$code = '' !== $custom_code ? $custom_code : CodeGenerator::generate();
			++$attempts;

			$row = array(
				'code'            => $code,
				'lookup'          => bitcgc_lookup_code( $code ),
				'status'          => in_array( $args['status'], array( Card::STATUS_ACTIVE, Card::STATUS_DISABLED ), true ) ? $args['status'] : Card::STATUS_ACTIVE,
				'initial_amount'  => $amount,
				'balance'         => $amount,
				'currency'        => substr( sanitize_text_field( $args['currency'] ), 0, 10 ),
				'order_id'        => absint( $args['order_id'] ),
				'order_item_id'   => absint( $args['order_item_id'] ),
				'product_id'      => absint( $args['product_id'] ),
				'customer_id'     => absint( $args['customer_id'] ),
				'sender_name'     => substr( sanitize_text_field( $args['sender_name'] ), 0, 200 ),
				'sender_email'    => substr( sanitize_email( $args['sender_email'] ), 0, 200 ),
				'recipient_name'  => substr( sanitize_text_field( $args['recipient_name'] ), 0, 200 ),
				'recipient_email' => substr( sanitize_email( $args['recipient_email'] ), 0, 200 ),
				'message'         => sanitize_textarea_field( $args['message'] ),
				'delivery'        => sanitize_key( $args['delivery'] ),
				'created_by'      => absint( $args['created_by'] ),
				'meta'            => wp_json_encode( is_array( $args['meta'] ) ? $args['meta'] : array() ),
				'created_at'      => $now,
				'updated_at'      => $now,
			);
			foreach ( $this->extra_columns() as $column => $type ) {
				if ( array_key_exists( $column, $args ) ) {
					$row[ $column ] = $this->sanitize_extra( $type, $args[ $column ] );
				}
			}

			$wpdb->suppress_errors( true );
			$inserted = $wpdb->insert( $this->table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->suppress_errors( false );
		} while ( ! $inserted && '' === $custom_code && $attempts < 10 );

		if ( ! $inserted ) {
			return new WP_Error( 'bitcgc_db_error', __( 'The gift card could not be saved.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		}

		$card_id = (int) $wpdb->insert_id;
		$this->log( $card_id, 'issued', $amount, $amount, absint( $args['order_id'] ), (string) $args['note'] );

		$card = $this->find( $card_id );

		/**
		 * Fires after a gift card was created.
		 *
		 * @param Card  $card Card.
		 * @param array $args Creation arguments.
		 */
		do_action( 'bitcgc_card_created', $card, $args );

		return $card;
	}

	/**
	 * Update non-balance fields.
	 *
	 * @param int   $id     Card ID.
	 * @param array $fields Column => value.
	 * @return bool
	 */
	public function update( $id, array $fields ) {
		global $wpdb;

		$data  = array();
		$extra = $this->extra_columns();
		foreach ( $fields as $key => $value ) {
			if ( isset( $extra[ $key ] ) ) {
				$data[ $key ] = $this->sanitize_extra( $extra[ $key ], $value );
				continue;
			}
			if ( ! in_array( $key, $this->updatable, true ) ) {
				continue;
			}
			switch ( $key ) {
				case 'sender_email':
				case 'recipient_email':
					$data[ $key ] = substr( sanitize_email( $value ), 0, 200 );
					break;
				case 'message':
					$data[ $key ] = sanitize_textarea_field( $value );
					break;
				case 'status':
				case 'delivery':
					$data[ $key ] = sanitize_key( $value );
					break;
				case 'sender_name':
				case 'recipient_name':
					$data[ $key ] = substr( sanitize_text_field( $value ), 0, 200 );
					break;
				default:
					$data[ $key ] = absint( $value );
			}
		}
		if ( ! $data ) {
			return false;
		}
		$data['updated_at'] = bitcgc_now();

		$result = $wpdb->update( $this->table(), $data, array( 'id' => absint( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->flush( $id );

		/**
		 * Fires after card fields were updated.
		 *
		 * @param int   $id   Card ID.
		 * @param array $data Changed columns.
		 */
		do_action( 'bitcgc_card_updated', absint( $id ), $data );

		return false !== $result;
	}

	/**
	 * Set a meta value (JSON column). Null removes the key.
	 *
	 * @param int    $id    Card ID.
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 * @return bool
	 */
	public function update_meta( $id, $key, $value ) {
		global $wpdb;
		$card = $this->find( $id );
		if ( ! $card ) {
			return false;
		}
		$meta = $card->get( 'meta' );
		if ( null === $value ) {
			unset( $meta[ $key ] );
		} else {
			$meta[ $key ] = $value;
		}
		$result = $wpdb->update( $this->table(), array( 'meta' => wp_json_encode( $meta ) ), array( 'id' => $card->get_id() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->flush( $id );
		return false !== $result;
	}

	/**
	 * Atomically take an amount from a card.
	 *
	 * @param int   $id     Card ID.
	 * @param float $amount Positive amount.
	 * @param array $args   type (default "redeemed"), order_id, note.
	 * @return float|WP_Error New balance.
	 */
	public function debit( $id, $amount, array $args = array() ) {
		global $wpdb;

		$amount = bitcgc_round( $amount );
		if ( $amount <= 0 ) {
			return new WP_Error( 'bitcgc_invalid_amount', __( 'Invalid amount.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		}
		$card = $this->find( $id );
		if ( ! $card || ! $card->is_usable() ) {
			return new WP_Error( 'bitcgc_insufficient_balance', __( 'The gift card balance is not sufficient or the card can no longer be used.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		}

		$updated = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'UPDATE %i SET balance = balance - %f, updated_at = %s WHERE id = %d AND status = %s AND balance >= %f',
				$this->table(),
				$amount,
				bitcgc_now(),
				absint( $id ),
				Card::STATUS_ACTIVE,
				$amount
			)
		);
		$this->flush( $id );

		if ( 1 !== (int) $updated ) {
			return new WP_Error( 'bitcgc_insufficient_balance', __( 'The gift card balance is not sufficient or the card can no longer be used.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		}

		$balance = $this->current_balance( $id );
		$this->log( $id, isset( $args['type'] ) ? $args['type'] : 'redeemed', -$amount, $balance, isset( $args['order_id'] ) ? $args['order_id'] : 0, isset( $args['note'] ) ? $args['note'] : '' );

		return $balance;
	}

	/**
	 * Add an amount back to a card.
	 *
	 * @param int   $id     Card ID.
	 * @param float $amount Positive amount.
	 * @param array $args   type (default "restored"), order_id, note.
	 * @return float|WP_Error New balance.
	 */
	public function credit( $id, $amount, array $args = array() ) {
		global $wpdb;

		$amount = bitcgc_round( $amount );
		if ( $amount <= 0 ) {
			return new WP_Error( 'bitcgc_invalid_amount', __( 'Invalid amount.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		}

		$updated = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET balance = balance + %f, updated_at = %s WHERE id = %d', $this->table(), $amount, bitcgc_now(), absint( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->flush( $id );
		if ( 1 !== (int) $updated ) {
			return new WP_Error( 'bitcgc_not_found', __( 'Gift card not found.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		}

		$balance = $this->current_balance( $id );
		$this->log( $id, isset( $args['type'] ) ? $args['type'] : 'restored', $amount, $balance, isset( $args['order_id'] ) ? $args['order_id'] : 0, isset( $args['note'] ) ? $args['note'] : '' );

		return $balance;
	}

	/**
	 * Set the balance to an exact value (admin adjustment), logging the difference.
	 *
	 * @param int    $id          Card ID.
	 * @param float  $new_balance New balance (>= 0).
	 * @param string $note        Reason.
	 * @return float|WP_Error
	 */
	public function set_balance( $id, $new_balance, $note = '' ) {
		global $wpdb;

		$card = $this->find( $id );
		if ( ! $card ) {
			return new WP_Error( 'bitcgc_not_found', __( 'Gift card not found.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		}
		$new_balance = max( 0, bitcgc_round( $new_balance ) );
		$old_balance = $card->get_balance();
		if ( abs( $new_balance - $old_balance ) < 0.00001 ) {
			return $old_balance;
		}

		// Conditional on the balance read above, so a concurrent redemption is never overwritten.
		$updated = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET balance = %f, updated_at = %s WHERE id = %d AND balance = %f', $this->table(), $new_balance, bitcgc_now(), $card->get_id(), $old_balance ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->flush( $id );
		if ( 1 !== (int) $updated ) {
			return new WP_Error( 'bitcgc_conflict', __( 'The balance changed in the meantime. Please reload and try again.', 'brainlessitc-gift-cards-for-woocommerce' ) );
		}

		$this->log( $card->get_id(), 'adjusted', $new_balance - $old_balance, $new_balance, 0, $note );
		return $new_balance;
	}

	/**
	 * Change status and log it.
	 *
	 * @param int    $id     Card ID.
	 * @param string $status A stored status (see Card::stored_statuses()).
	 * @param string $note   Note.
	 * @return bool
	 */
	public function set_status( $id, $status, $note = '' ) {
		$card = $this->find( $id );
		if ( ! $card || ! in_array( $status, Card::stored_statuses(), true ) || $card->get_status() === $status ) {
			return false;
		}
		$this->update( $card->get_id(), array( 'status' => $status ) );
		$this->log( $card->get_id(), $status, 0, $card->get_balance(), 0, $note );

		/**
		 * Fires after a card status changed.
		 *
		 * @param int    $id         Card ID.
		 * @param string $status     New status.
		 * @param string $old_status Previous status.
		 */
		do_action( 'bitcgc_card_status_changed', $card->get_id(), $status, $card->get_status() );
		return true;
	}

	/**
	 * Delete a card and its log.
	 *
	 * @param int $id Card ID.
	 * @return bool
	 */
	public function delete( $id ) {
		global $wpdb;
		$id = absint( $id );

		/**
		 * Fires before a card is deleted.
		 *
		 * @param int $id Card ID.
		 */
		do_action( 'bitcgc_before_delete_card', $id );

		$wpdb->delete( $this->tx_table(), array( 'card_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$deleted = $wpdb->delete( $this->table(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->flush( $id );
		return (bool) $deleted;
	}

	/**
	 * Query cards for lists.
	 *
	 * @param array $args status (a display status), search, order_id, customer_id,
	 *                    email (recipient), orderby, order, per_page, page.
	 * @return array{items: Card[], total: int}
	 */
	public function query( array $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'status'      => '',
				'search'      => '',
				'order_id'    => 0,
				'customer_id' => 0,
				'email'       => '',
				'orderby'     => 'id',
				'order'       => 'DESC',
				'per_page'    => 20,
				'page'        => 1,
			)
		);

		$where  = array( '1 = %d' );
		$params = array( 1 );

		$status_clause = null;
		switch ( (string) $args['status'] ) {
			case '':
				break;
			case 'active':
				$status_clause = array( 'status = %s AND balance > 0', array( Card::STATUS_ACTIVE ) );
				break;
			case 'redeemed':
				$status_clause = array( 'status = %s AND balance <= 0', array( Card::STATUS_ACTIVE ) );
				break;
			default:
				$status_clause = array( 'status = %s', array( sanitize_key( $args['status'] ) ) );
		}

		/**
		 * Filter the SQL condition of a status filter in card queries.
		 *
		 * @param array|null $clause Array( SQL with placeholders, values ) or null for no condition.
		 * @param string     $status Requested display status.
		 */
		$status_clause = apply_filters( 'bitcgc_card_query_status_clause', $status_clause, (string) $args['status'] );
		if ( is_array( $status_clause ) && 2 === count( $status_clause ) ) {
			$where[] = (string) $status_clause[0];
			$params  = array_merge( $params, array_values( (array) $status_clause[1] ) );
		}

		if ( '' !== (string) $args['search'] ) {
			$like     = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$lookup   = bitcgc_lookup_code( $args['search'] );
			$where[]  = '( lookup LIKE %s OR recipient_email LIKE %s OR recipient_name LIKE %s OR sender_email LIKE %s OR sender_name LIKE %s OR order_id = %d )';
			$params[] = '%' . $wpdb->esc_like( '' !== $lookup ? $lookup : '#' ) . '%';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			// Order number only for numeric searches ("123" or "#123"); -1 never matches.
			$number   = ltrim( trim( (string) $args['search'] ), '#' );
			$params[] = ctype_digit( $number ) ? absint( $number ) : -1;
		}
		if ( $args['order_id'] ) {
			$where[]  = 'order_id = %d';
			$params[] = absint( $args['order_id'] );
		}
		if ( $args['customer_id'] || $args['email'] ) {
			// "Cards of a customer": bought by them or sent to their email.
			$or        = array();
			$or_params = array();
			if ( $args['customer_id'] ) {
				$or[]        = 'customer_id = %d';
				$or_params[] = absint( $args['customer_id'] );
			}
			if ( $args['email'] ) {
				$or[]        = 'recipient_email = %s';
				$or_params[] = sanitize_email( $args['email'] );
			}

			/**
			 * Filter the conditions that make a card belong to a customer (joined with OR).
			 *
			 * @param array $clauses Array( SQL conditions with placeholders, values ).
			 * @param array $args    Query arguments.
			 */
			$customer = apply_filters( 'bitcgc_card_query_customer_clauses', array( $or, $or_params ), $args );
			if ( is_array( $customer ) && ! empty( $customer[0] ) ) {
				$where[] = '( ' . implode( ' OR ', (array) $customer[0] ) . ' )';
				$params  = array_merge( $params, array_values( (array) $customer[1] ) );
			}
		}

		$orderby_map = array(
			'id'             => 'id',
			'code'           => 'code',
			'initial_amount' => 'initial_amount',
			'balance'        => 'balance',
			'created_at'     => 'created_at',
			'recipient'      => 'recipient_email',
		);

		/**
		 * Filter the sortable columns of card queries (orderby key => column).
		 *
		 * @param array $orderby_map Map.
		 */
		$orderby_map = (array) apply_filters( 'bitcgc_card_query_orderby_columns', $orderby_map );
		$orderby     = isset( $orderby_map[ $args['orderby'] ] ) ? $orderby_map[ $args['orderby'] ] : 'id';
		$order       = 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$per_page    = max( 1, min( 500, absint( $args['per_page'] ) ) );
		$offset      = ( max( 1, absint( $args['page'] ) ) - 1 ) * $per_page;
		$where_sql   = implode( ' AND ', $where );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where_sql contains only placeholders; all values go through prepare().
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where_sql}", array_merge( array( $this->table() ), $params ) ) );

		$sql_params = array_merge( array( $this->table() ), $params, array( $orderby, $per_page, $offset ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where_sql contains only placeholders and $order is a whitelisted keyword.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$where_sql} ORDER BY %i {$order}, id {$order} LIMIT %d OFFSET %d", $sql_params ), ARRAY_A );

		$items = array();
		foreach ( (array) $rows as $row ) {
			wp_cache_set( (int) $row['id'], $row, self::CACHE_GROUP );
			$items[] = new Card( $row );
		}

		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Count cards per display status.
	 *
	 * @return array
	 */
	public function count_by_status() {
		$counts = array();
		foreach ( array_keys( Card::status_labels() ) as $status ) {
			$result            = $this->query(
				array(
					'status'   => $status,
					'per_page' => 1,
				)
			);
			$counts[ $status ] = $result['total'];
		}
		return $counts;
	}

	/**
	 * Transactions of a card, newest first.
	 *
	 * @param int $card_id Card ID.
	 * @param int $limit   Max rows.
	 * @return array[]
	 */
	public function transactions( $card_id, $limit = 200 ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE card_id = %d ORDER BY id DESC LIMIT %d', $this->tx_table(), absint( $card_id ), absint( $limit ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Transaction type labels.
	 *
	 * @return array
	 */
	public static function transaction_labels() {
		$labels = array(
			'issued'   => __( 'Issued', 'brainlessitc-gift-cards-for-woocommerce' ),
			'redeemed' => __( 'Used for order', 'brainlessitc-gift-cards-for-woocommerce' ),
			'restored' => __( 'Returned from order', 'brainlessitc-gift-cards-for-woocommerce' ),
			'adjusted' => __( 'Balance adjusted', 'brainlessitc-gift-cards-for-woocommerce' ),
			'refunded' => __( 'Refund added', 'brainlessitc-gift-cards-for-woocommerce' ),
			'topup'    => __( 'Funds added', 'brainlessitc-gift-cards-for-woocommerce' ),
			'active'   => __( 'Enabled', 'brainlessitc-gift-cards-for-woocommerce' ),
			'disabled' => __( 'Disabled', 'brainlessitc-gift-cards-for-woocommerce' ),
			'note'     => __( 'Note', 'brainlessitc-gift-cards-for-woocommerce' ),
		);

		/**
		 * Filter the transaction type labels (type => label).
		 *
		 * @param array $labels Labels.
		 */
		return (array) apply_filters( 'bitcgc_transaction_labels', $labels );
	}

	/**
	 * Write a transaction row.
	 *
	 * @param int    $card_id  Card ID.
	 * @param string $type     Type.
	 * @param float  $amount   Signed amount.
	 * @param float  $balance  Balance after.
	 * @param int    $order_id Order ID.
	 * @param string $note     Note.
	 */
	public function log( $card_id, $type, $amount, $balance, $order_id = 0, $note = '' ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->tx_table(),
			array(
				'card_id'    => absint( $card_id ),
				'type'       => sanitize_key( $type ),
				'amount'     => (float) $amount,
				'balance'    => (float) $balance,
				'order_id'   => absint( $order_id ),
				'user_id'    => get_current_user_id(),
				'note'       => sanitize_textarea_field( (string) $note ),
				'created_at' => bitcgc_now(),
			)
		);
	}

	/**
	 * Balance straight from the database.
	 *
	 * @param int $id Card ID.
	 * @return float
	 */
	private function current_balance( $id ) {
		global $wpdb;
		return (float) $wpdb->get_var( $wpdb->prepare( 'SELECT balance FROM %i WHERE id = %d', $this->table(), absint( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Validate a UTC datetime string (or null).
	 *
	 * @param mixed $value Value.
	 * @return string|null
	 */
	private function sanitize_datetime( $value ) {
		if ( empty( $value ) ) {
			return null;
		}
		$timestamp = strtotime( (string) $value . ' UTC' );
		return $timestamp ? gmdate( 'Y-m-d H:i:s', $timestamp ) : null;
	}

	/**
	 * Drop the cached row.
	 *
	 * @param int $id Card ID.
	 */
	public function flush( $id ) {
		wp_cache_delete( absint( $id ), self::CACHE_GROUP );
	}
}
