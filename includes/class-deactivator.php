<?php
/**
 * Deactivation routine.
 *
 * @package TransientHeartbeatGuard
 */

namespace TransientHeartbeatGuard;

defined( 'ABSPATH' ) || exit;

/**
 * Removes scheduled events and transient locks. Settings are kept until uninstall.
 */
class Deactivator {

	/**
	 * Runs on plugin deactivation.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( Plugin::CRON_HOOK );
		delete_option( Cleanup_Manager::LOCK_OPTION );
	}
}
