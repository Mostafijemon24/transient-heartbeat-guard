<?php
/**
 * Transient classification rules.
 *
 * @package TransientHeartbeatGuard
 */

namespace TransientHeartbeatGuard;

defined( 'ABSPATH' ) || exit;

/**
 * Pure classification of logical transients into eligible, preserved or uncertain.
 *
 * Rules (see docs/TRANSIENT_MANAGEMENT.md):
 * - Timeout present, numeric and in the past  => eligible (expired), unless protected.
 * - Timeout present, numeric and in the future => preserved (valid).
 * - No timeout record                          => uncertain (no expiration; never auto-cleaned).
 * - Timeout present but not numeric            => uncertain (invalid timeout).
 * - Expired and matching a protected pattern   => uncertain (possible operational use).
 */
class Transient_Classifier {

	const ELIGIBLE  = 'eligible';
	const PRESERVED = 'preserved';
	const UNCERTAIN = 'uncertain';

	/**
	 * Default name patterns (shell wildcards, matched against the transient key) that
	 * may be used for coordination rather than caching. Expired entries matching
	 * these are reported as uncertain and excluded from bulk cleanup.
	 *
	 * @return string[]
	 */
	public static function protected_patterns() {
		$defaults = array( 'doing_cron', '*lock*', '*_queue*', '*session*', '*_sync_*', '*mutex*', '*semaphore*' );
		/**
		 * Filters transient key patterns excluded from bulk cleanup when expired.
		 *
		 * @param string[] $patterns Shell wildcard patterns matched against the transient key.
		 */
		$patterns = apply_filters( 'thguard_protected_transient_patterns', $defaults );
		return array_values( array_filter( array_map( 'strval', (array) $patterns ) ) );
	}

	/**
	 * Whether a transient key matches a protected pattern.
	 *
	 * @param string        $key      Transient key (without prefix).
	 * @param string[]|null $patterns Patterns.
	 * @return bool
	 */
	public static function is_protected( $key, $patterns = null ) {
		$patterns = null === $patterns ? self::protected_patterns() : $patterns;
		foreach ( $patterns as $pattern ) {
			if ( fnmatch( strtolower( $pattern ), strtolower( (string) $key ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Classifies one logical transient.
	 *
	 * @param string        $key         Transient key.
	 * @param string|null   $timeout_raw Raw timeout value, null if no timeout row exists.
	 * @param int           $now         Current timestamp.
	 * @param string[]|null $patterns    Protected patterns.
	 * @return array{kind: string, reason: string, expires: int|null}
	 */
	public static function classify( $key, $timeout_raw, $now, $patterns = null ) {
		if ( null === $timeout_raw ) {
			return array(
				'kind'    => self::UNCERTAIN,
				'reason'  => 'no_expiration',
				'expires' => null,
			);
		}
		if ( ! preg_match( '/^\d{1,20}$/', (string) $timeout_raw ) ) {
			return array(
				'kind'    => self::UNCERTAIN,
				'reason'  => 'invalid_timeout',
				'expires' => null,
			);
		}
		$expires = (int) $timeout_raw;
		if ( $expires >= $now ) {
			return array(
				'kind'    => self::PRESERVED,
				'reason'  => 'valid',
				'expires' => $expires,
			);
		}
		if ( self::is_protected( $key, $patterns ) ) {
			return array(
				'kind'    => self::UNCERTAIN,
				'reason'  => 'protected',
				'expires' => $expires,
			);
		}
		return array(
			'kind'    => self::ELIGIBLE,
			'reason'  => 'expired',
			'expires' => $expires,
		);
	}

	/**
	 * Explains a reason code.
	 *
	 * @param string $reason Reason code.
	 * @return string
	 */
	public static function reason_label( $reason ) {
		$labels = array(
			'expired'         => __( 'Expired — verified at delete time', 'transient-heartbeat-guard' ),
			'valid'           => __( 'Not expired — preserved', 'transient-heartbeat-guard' ),
			'no_expiration'   => __( 'No expiration recorded — never auto-cleaned', 'transient-heartbeat-guard' ),
			'invalid_timeout' => __( 'Malformed timeout value — excluded', 'transient-heartbeat-guard' ),
			'protected'       => __( 'Possible operational use (lock/queue/session) — excluded', 'transient-heartbeat-guard' ),
			'orphan_expired'  => __( 'Orphaned timeout record (expired)', 'transient-heartbeat-guard' ),
			'orphan_valid'    => __( 'Orphaned timeout record (not expired)', 'transient-heartbeat-guard' ),
			'renewed'         => __( 'Renewed after scan — preserved', 'transient-heartbeat-guard' ),
			'gone'            => __( 'Already removed', 'transient-heartbeat-guard' ),
			'invalid_name'    => __( 'Not a transient record', 'transient-heartbeat-guard' ),
		);
		return isset( $labels[ $reason ] ) ? $labels[ $reason ] : $reason;
	}

	/**
	 * Best-effort ownership hint from well-known key prefixes. Informational only;
	 * it never affects eligibility.
	 *
	 * @param string $key Transient key.
	 * @return string
	 */
	public static function owner_hint( $key ) {
		$map = array(
			'feed_'                    => __( 'Core · feeds', 'transient-heartbeat-guard' ),
			'feed_mod_'                => __( 'Core · feeds', 'transient-heartbeat-guard' ),
			'dash_'                    => __( 'Core · dashboard', 'transient-heartbeat-guard' ),
			'update_'                  => __( 'Core · updates', 'transient-heartbeat-guard' ),
			'theme_roots'              => __( 'Core · themes', 'transient-heartbeat-guard' ),
			'browser_'                 => __( 'Core · browser check', 'transient-heartbeat-guard' ),
			'php_check_'               => __( 'Core · PHP check', 'transient-heartbeat-guard' ),
			'health-check'             => __( 'Core · Site Health', 'transient-heartbeat-guard' ),
			'wp_core_block_css_files'  => __( 'Core · blocks', 'transient-heartbeat-guard' ),
			'wp_remote_block_patterns' => __( 'Core · patterns', 'transient-heartbeat-guard' ),
			'wp_theme_files_patterns'  => __( 'Core · patterns', 'transient-heartbeat-guard' ),
			'dirsize_cache'            => __( 'Core · filesystem', 'transient-heartbeat-guard' ),
			'doing_cron'               => __( 'Core · WP-Cron', 'transient-heartbeat-guard' ),
			'available_translations'   => __( 'Core · translations', 'transient-heartbeat-guard' ),
			'poptags_'                 => __( 'Core · plugin installer', 'transient-heartbeat-guard' ),
			'plugin_slugs'             => __( 'Core · plugins', 'transient-heartbeat-guard' ),
			'community-events-'        => __( 'Core · events', 'transient-heartbeat-guard' ),
			'wc_'                      => 'WooCommerce',
			'woocommerce_'             => 'WooCommerce',
			'jetpack_'                 => 'Jetpack',
			'yoast'                    => 'Yoast SEO',
			'wpseo'                    => 'Yoast SEO',
			'elementor'                => 'Elementor',
			'as_'                      => __( 'Action Scheduler', 'transient-heartbeat-guard' ),
		);
		foreach ( $map as $prefix => $owner ) {
			if ( 0 === strpos( (string) $key, $prefix ) ) {
				return $owner;
			}
		}
		return __( 'Unknown', 'transient-heartbeat-guard' );
	}
}
