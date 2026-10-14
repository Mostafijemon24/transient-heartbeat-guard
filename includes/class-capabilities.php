<?php
/**
 * Capability checks.
 *
 * @package TransientHeartbeatGuard
 */

namespace TransientHeartbeatGuard;

defined( 'ABSPATH' ) || exit;

/**
 * Centralizes authorization rules.
 */
class Capabilities {

	/**
	 * Capability required to use the plugin.
	 *
	 * @return string
	 */
	public static function required() {
		/**
		 * Filters the capability required to access Transient & Heartbeat Guard.
		 *
		 * @param string $capability Default 'manage_options'.
		 */
		$cap = apply_filters( 'thguard_required_capability', 'manage_options' );
		return is_string( $cap ) && '' !== $cap ? $cap : 'manage_options';
	}

	/**
	 * Whether the current user may use the plugin.
	 *
	 * @return bool
	 */
	public static function current_user_can_manage() {
		return current_user_can( self::required() );
	}

	/**
	 * Whether the current user may inspect and clean network-wide site transients.
	 *
	 * @return bool
	 */
	public static function current_user_can_manage_network() {
		return is_multisite() && is_main_site() && current_user_can( 'manage_network_options' );
	}
}
