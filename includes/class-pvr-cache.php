<?php
/**
 * Lightweight cache layer for expensive review queries.
 *
 * Cache keys embed wp_cache_get_last_changed( 'comment' ) so entries are
 * automatically invalidated whenever any comment or comment meta changes
 * (stale entries expire by TTL — no manual invalidation required).
 *
 * @package PVRMediaReviews
 */

defined( 'ABSPATH' ) || exit;

class PVREV_Cache {

	/**
	 * Get a cached value or compute it via $callback.
	 *
	 * @param string   $key      Logical cache key (hashed together with the comment salt).
	 * @param callable $callback Value producer.
	 * @param int      $ttl      Time to live in seconds.
	 * @return mixed
	 */
	public static function remember( $key, $callback, $ttl = HOUR_IN_SECONDS ) {
		$salt = function_exists( 'wp_cache_get_last_changed' ) ? wp_cache_get_last_changed( 'comment' ) : '';
		$hash = md5( $key . '|' . $salt );

		$cached = get_transient( 'pvrev_cache_' . $hash );
		if ( false !== $cached && is_array( $cached ) && array_key_exists( 'v', $cached ) ) {
			return $cached['v'];
		}

		$value = $callback();
		set_transient( 'pvrev_cache_' . $hash, [ 'v' => $value ], max( 60, (int) $ttl ) );

		return $value;
	}
}
