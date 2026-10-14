<?php
/**
 * Shared helpers for plugin tests.
 *
 * @package TransientHeartbeatGuard
 */

use TransientHeartbeatGuard\Activator;
use TransientHeartbeatGuard\Cleanup_Manager;
use TransientHeartbeatGuard\Plugin;

abstract class THGuard_TestCase extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Plugin::instance();
		foreach ( array( 'thguard_settings', 'thguard_heartbeat', 'thguard_scan', 'thguard_cleanup_job', 'thguard_cleanup_lock', 'thguard_activity_log' ) as $option ) {
			delete_option( $option );
		}
		Activator::activate();
		$this->purge_transient_rows();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Removes all transient rows so each test starts from a known state.
	 */
	protected function purge_transient_rows() {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%' OR option_name LIKE '\\_site\\_transient\\_%'" );
		wp_cache_flush();
	}

	/**
	 * Creates a transient whose timeout is $offset seconds from now (negative = expired).
	 */
	protected function make_transient( $key, $offset, $value = 'cached', $site = false ) {
		if ( $site ) {
			set_site_transient( $key, $value, 3600 );
			update_option( '_site_transient_timeout_' . $key, time() + $offset, false );
		} else {
			set_transient( $key, $value, 3600 );
			update_option( '_transient_timeout_' . $key, time() + $offset, false );
		}
	}

	/**
	 * Creates a transient without an expiration (no timeout row).
	 */
	protected function make_persistent_transient( $key, $value = 'cached' ) {
		set_transient( $key, $value );
	}

	protected function row_exists( $name ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name = %s", $name ) );
	}

	protected function run_cleanup( array $args = array() ) {
		$job = ( new Cleanup_Manager() )->run( $args );
		$this->assertIsArray( $job, is_wp_error( $job ) ? $job->get_error_message() : '' );
		return $job;
	}
}
