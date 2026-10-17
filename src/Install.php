<?php
/**
 * Installation and database schema.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards;

defined( 'ABSPATH' ) || exit;

/**
 * Creates/upgrades the tables. Upgrades only add columns and indexes, so
 * existing gift cards and their history are never removed.
 */
final class Install {

	/**
	 * Run the upgrade routine when the stored DB version is older.
	 */
	public static function init() {
		if ( get_option( 'bitcgc_db_version' ) !== BITCGC_DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Activation hook.
	 */
	public static function activate() {
		self::install();
		if ( ! get_option( 'bitcgc_installed_at' ) ) {
			add_option( 'bitcgc_installed_at', time(), '', false );
		}
	}

	/**
	 * Create tables and default options.
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate = $wpdb->get_charset_collate();
		$cards   = $wpdb->prefix . 'bitcgc_cards';
		$tx      = $wpdb->prefix . 'bitcgc_transactions';

		// dbDelta() needs two spaces after PRIMARY KEY and one field per line.
		dbDelta(
			"CREATE TABLE {$cards} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
code varchar(64) NOT NULL,
lookup varchar(64) NOT NULL,
status varchar(20) NOT NULL DEFAULT 'active',
initial_amount decimal(19,4) NOT NULL DEFAULT 0,
balance decimal(19,4) NOT NULL DEFAULT 0,
currency varchar(10) NOT NULL DEFAULT '',
order_id bigint(20) unsigned NOT NULL DEFAULT 0,
order_item_id bigint(20) unsigned NOT NULL DEFAULT 0,
product_id bigint(20) unsigned NOT NULL DEFAULT 0,
customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
sender_name varchar(200) NOT NULL DEFAULT '',
sender_email varchar(200) NOT NULL DEFAULT '',
recipient_name varchar(200) NOT NULL DEFAULT '',
recipient_email varchar(200) NOT NULL DEFAULT '',
message text NULL,
delivery varchar(20) NOT NULL DEFAULT 'email',
created_by bigint(20) unsigned NOT NULL DEFAULT 0,
meta longtext NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY lookup (lookup),
KEY status (status),
KEY order_id (order_id),
KEY recipient_email (recipient_email(100)),
KEY customer_id (customer_id)
) {$collate};
CREATE TABLE {$tx} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
card_id bigint(20) unsigned NOT NULL,
type varchar(20) NOT NULL,
amount decimal(19,4) NOT NULL DEFAULT 0,
balance decimal(19,4) NOT NULL DEFAULT 0,
order_id bigint(20) unsigned NOT NULL DEFAULT 0,
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
note text NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY card_id (card_id),
KEY order_id (order_id),
KEY type_created (type,created_at)
) {$collate};"
		);

		foreach ( Settings::defaults() as $key => $value ) {
			add_option( 'bitcgc_' . $key, $value );
		}

		update_option( 'bitcgc_db_version', BITCGC_DB_VERSION, true );

		/**
		 * Fires after the tables were created or upgraded.
		 */
		do_action( 'bitcgc_installed' );
	}
}
