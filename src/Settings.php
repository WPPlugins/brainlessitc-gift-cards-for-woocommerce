<?php
/**
 * Settings access.
 *
 * Settings are stored as individual WooCommerce options named "bitcgc_{key}"
 * and edited on WooCommerce > Settings > Gift Cards.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards;

defined( 'ABSPATH' ) || exit;

/**
 * Settings defaults and getter.
 */
final class Settings {

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		$defaults = array(
			'issue_on'                   => 'processing',
			'code_prefix'                => '',
			'default_amounts'            => '25, 50, 100',
			'message_max_length'         => '300',
			'live_preview'               => 'yes',
			'default_image_id'           => '',
			'show_codes_to_buyer'        => 'yes',
			'cart_form'                  => 'yes',
			'checkout_form'              => 'yes',
			'prevent_gift_card_purchase' => 'yes',
			'apply_link'                 => 'yes',
			'delete_data'                => 'no',
		);

		/**
		 * Filter the default settings.
		 *
		 * @param array $defaults Key => default value.
		 */
		return (array) apply_filters( 'bitcgc_settings_defaults', $defaults );
	}

	/**
	 * Get a setting.
	 *
	 * @param string $key Key without the "bitcgc_" prefix.
	 * @return mixed
	 */
	public static function get( $key ) {
		$defaults = self::defaults();
		$value    = get_option( 'bitcgc_' . $key, isset( $defaults[ $key ] ) ? $defaults[ $key ] : '' );

		/**
		 * Filter a setting value.
		 *
		 * @param mixed $value Value.
		 */
		return apply_filters( 'bitcgc_option_' . $key, $value );
	}

	/**
	 * Whether a yes/no setting is enabled.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function enabled( $key ) {
		return 'yes' === self::get( $key );
	}

	/**
	 * Parse a comma separated list of amounts into sorted unique positive floats.
	 *
	 * @param string|array $raw Raw list.
	 * @return float[]
	 */
	public static function parse_amounts( $raw ) {
		if ( is_array( $raw ) ) {
			$parts = $raw;
			// Stored arrays are canonical (dot decimals); typed lists are localized.
			$localized = false;
		} else {
			$parts     = preg_split( '/' . preg_quote( self::amount_separator(), '/' ) . '|[|;]/', (string) $raw );
			$localized = true;
		}
		$amounts = array();
		foreach ( (array) $parts as $part ) {
			$value = $localized ? wc_format_decimal( trim( (string) $part ) ) : trim( (string) $part );
			if ( '' === $value || ! is_numeric( $value ) ) {
				continue;
			}
			$value = bitcgc_round( $value );
			if ( $value > 0 ) {
				$amounts[ (string) $value ] = $value;
			}
		}
		$amounts = array_values( $amounts );
		sort( $amounts, SORT_NUMERIC );
		return array_slice( $amounts, 0, 30 );
	}

	/**
	 * Separator for typed amount lists: "," unless the store uses "," as decimal separator, then "|".
	 *
	 * @return string
	 */
	public static function amount_separator() {
		return ',' === wc_get_price_decimal_separator() ? '|' : ',';
	}

	/**
	 * Format amounts for an input field (localized decimals).
	 *
	 * @param float[] $amounts Amounts.
	 * @return string
	 */
	public static function format_amounts( array $amounts ) {
		return implode( self::amount_separator() . ' ', array_map( 'wc_format_localized_price', $amounts ) );
	}
}
