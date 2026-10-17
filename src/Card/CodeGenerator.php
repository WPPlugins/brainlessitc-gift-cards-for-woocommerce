<?php
/**
 * Gift card code generator.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards\Card;

use BrainlessITC\GiftCards\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Generates unguessable codes such as GIFT-7KQ2-M9XA-T4PB-H3ZD.
 *
 * 16 random characters from a 32 character alphabet (no 0/O/1/I) give 80 bits
 * of entropy, generated with random_int() (CSPRNG).
 */
class CodeGenerator {

	const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

	/**
	 * Generate a code (not checked for uniqueness; the repository does that).
	 *
	 * @return string
	 */
	public static function generate() {
		/**
		 * Filter the number of 4-character groups in a code (3 to 8).
		 *
		 * @param int $groups Groups.
		 */
		$groups = (int) apply_filters( 'bitcgc_code_groups', 4 );
		$groups = max( 3, min( 8, $groups ) );

		$max   = strlen( self::ALPHABET ) - 1;
		$parts = array();
		for ( $g = 0; $g < $groups; $g++ ) {
			$part = '';
			for ( $i = 0; $i < 4; $i++ ) {
				$part .= self::ALPHABET[ random_int( 0, $max ) ];
			}
			$parts[] = $part;
		}

		$prefix = self::prefix();
		$code   = ( '' !== $prefix ? $prefix . '-' : '' ) . implode( '-', $parts );

		/**
		 * Filter a newly generated code. Must stay unique and contain only A-Z, 0-9 and dashes.
		 *
		 * @param string $code Code.
		 */
		return bitcgc_sanitize_code( apply_filters( 'bitcgc_generated_code', $code ) );
	}

	/**
	 * Sanitized code prefix from the settings.
	 *
	 * @return string
	 */
	public static function prefix() {
		$prefix = strtoupper( (string) Settings::get( 'code_prefix' ) );
		$prefix = (string) preg_replace( '/[^A-Z0-9]/', '', $prefix );
		return substr( $prefix, 0, 12 );
	}
}
