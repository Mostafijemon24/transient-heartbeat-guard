<?php
/**
 * Uninstall: removes only data created by this plugin.
 *
 * Transients, other plugins' options and WordPress core data are never touched.
 *
 * @package TransientHeartbeatGuard
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$thguard_options = array(
	'thguard_settings',
	'thguard_heartbeat',
	'thguard_version',
	'thguard_scan',
	'thguard_cleanup_job',
	'thguard_cleanup_lock',
	'thguard_activity_log',
);

foreach ( $thguard_options as $thguard_option ) {
	delete_option( $thguard_option );
}

wp_clear_scheduled_hook( 'thguard_daily_maintenance' );
