<?php
/**
 * Brute force protection for code lookups.
 *
 * @package BrainlessITC\GiftCards
 */

namespace BrainlessITC\GiftCards\Redemption;

defined( 'ABSPATH' ) || exit;

/**
 * Counts failed code lookups per visitor IP and blocks further lookups for a
 * while once the limit is reached.
 */
class RateLimiter {

	/**
	 * Transient key of the current visitor.
	 *
	 * @return string
	 */
	private static function key() {
		$ip = class_exists( '\WC_Geolocation' ) ? \WC_Geolocation::get_ip_address() : '';
		return 'bitcgc_rl_' . md5( (string) $ip . wp_salt( 'nonce' ) );
	}

	/**
	 * Maximum failed attempts per window.
	 *
	 * @return int
	 */
	private static function limit() {
		/**
		 * Filter the number of failed gift card lookups allowed per visitor per window.
		 *
		 * @param int $limit Attempts.
		 */
		return max( 1, (int) apply_filters( 'bitcgc_rate_limit_attempts', 10 ) );
	}

	/**
	 * Window length in seconds.
	 *
	 * @return int
	 */
	private static function window() {
		/**
		 * Filter the rate limit window in seconds.
		 *
		 * @param int $seconds Seconds.
		 */
		return max( 60, (int) apply_filters( 'bitcgc_rate_limit_window', 15 * MINUTE_IN_SECONDS ) );
	}

	/**
	 * Whether the visitor is currently blocked.
	 *
	 * @return bool
	 */
	public static function is_blocked() {
		return (int) get_transient( self::key() ) >= self::limit();
	}

	/**
	 * Record a failed attempt.
	 */
	public static function hit() {
		$key = self::key();
		set_transient( $key, (int) get_transient( $key ) + 1, self::window() );
	}
}
