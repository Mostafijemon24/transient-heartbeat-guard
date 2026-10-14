<?php
/**
 * Plugin bootstrap.
 *
 * @package TransientHeartbeatGuard
 */

namespace TransientHeartbeatGuard;

defined( 'ABSPATH' ) || exit;

/**
 * Wires hooks for the plugin's components.
 */
class Plugin {

	const CRON_HOOK = 'thguard_daily_maintenance';

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns the plugin instance, booting it on first call.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	private function boot() {
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( self::CRON_HOOK, array( __NAMESPACE__ . '\\Activity_Log', 'prune_stored' ) );

		Heartbeat_Policy::register_hooks();

		if ( is_admin() ) {
			( new Admin\Admin() )->register_hooks();
			( new Admin\Admin_Actions() )->register_hooks();
		}
	}

	/**
	 * Loads translations.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'transient-heartbeat-guard', false, dirname( plugin_basename( THGUARD_FILE ) ) . '/languages' );
	}
}
