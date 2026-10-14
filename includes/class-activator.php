<?php
/**
 * Activation routine.
 *
 * @package TransientHeartbeatGuard
 */

namespace TransientHeartbeatGuard;

defined( 'ABSPATH' ) || exit;

/**
 * Sets up defaults and scheduled maintenance on activation.
 */
class Activator {

	/**
	 * Runs on plugin activation. Never deletes data.
	 *
	 * @return void
	 */
	public static function activate() {
		add_option( Settings::OPTION, Settings::defaults(), '', false );
		add_option( Heartbeat_Policy::OPTION, Heartbeat_Policy::defaults(), '', false );
		add_option( 'thguard_version', THGUARD_VERSION, '', false );

		if ( ! wp_next_scheduled( Plugin::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Plugin::CRON_HOOK );
		}
	}
}
