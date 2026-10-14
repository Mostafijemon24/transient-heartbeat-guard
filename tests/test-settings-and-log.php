<?php
/**
 * Settings, activity log and diagnostics tests.
 *
 * @package TransientHeartbeatGuard
 */

use TransientHeartbeatGuard\Activity_Log;
use TransientHeartbeatGuard\Admin\Admin_Actions;
use TransientHeartbeatGuard\Diagnostics;
use TransientHeartbeatGuard\Settings;
use TransientHeartbeatGuard\Transient_Scanner;

class Test_Settings_And_Log extends THGuard_TestCase {

	public function test_defaults() {
		$this->assertSame( Settings::defaults(), Settings::all() );
	}

	public function test_sanitize_clamps_and_reports() {
		list( $clean, $adjusted ) = Settings::sanitize(
			array(
				'batch_size'         => '99999',
				'scan_limit'         => 'abc',
				'retention_days'     => '1',
				'uncertain_handling' => 'delete_all',
				'features_enabled'   => '1',
			)
		);
		$this->assertSame( 1000, $clean['batch_size'] );
		$this->assertSame( 5000, $clean['scan_limit'] );
		$this->assertSame( 7, $clean['retention_days'] );
		$this->assertSame( 'exclude', $clean['uncertain_handling'] );
		$this->assertTrue( $clean['features_enabled'] );
		$this->assertFalse( $clean['admin_notices'], 'Unchecked boxes are false.' );
		$this->assertEqualSets( array( 'batch_size', 'scan_limit', 'retention_days', 'uncertain_handling' ), $adjusted );
	}

	public function test_sanitize_rejects_non_array() {
		list( $clean ) = Settings::sanitize( 'garbage' );
		$this->assertSame( 200, $clean['batch_size'] );
	}

	public function test_unknown_stored_keys_are_ignored() {
		update_option(
			Settings::OPTION,
			array(
				'evil'       => 1,
				'batch_size' => 300,
			)
		);
		$this->assertArrayNotHasKey( 'evil', Settings::all() );
		$this->assertSame( 300, Settings::get( 'batch_size' ) );
	}

	public function test_log_sanitizes_messages() {
		Activity_Log::add( 'settings_changed', 'bogus', "<script>alert(1)</script>Hello\x00 world" );
		$entry = Activity_Log::query()[0];
		$this->assertSame( 'info', $entry['severity'] );
		$this->assertStringNotContainsString( '<script>', $entry['message'] );
		$this->assertStringNotContainsString( "\x00", $entry['message'] );
	}

	public function test_log_retention_and_cap() {
		update_option(
			Activity_Log::OPTION,
			array(
				array(
					't' => time() - 100 * DAY_IN_SECONDS,
					'e' => 'export',
					's' => 'info',
					'm' => 'old',
					'u' => 1,
				),
			)
		);
		Activity_Log::add( 'export', 'info', 'new' );
		$this->assertCount( 1, Activity_Log::raw() );
		for ( $i = 0; $i < 510; $i++ ) {
			Activity_Log::add( 'export', 'info', 'n' . $i );
		}
		$this->assertCount( Activity_Log::MAX_ENTRIES, Activity_Log::raw() );
	}

	public function test_log_query_filters() {
		Activity_Log::add( 'scan_completed', 'info', 'alpha' );
		Activity_Log::add( 'cleanup_failed', 'error', 'beta' );
		$this->assertCount( 1, Activity_Log::query( array( 'severity' => 'error' ) ) );
		$this->assertCount( 1, Activity_Log::query( array( 'search' => 'ALPHA' ) ) );
		$this->assertSame( 'beta', Activity_Log::query()[0]['message'], 'Newest first.' );
	}

	public function test_debug_entries_only_when_enabled() {
		Activity_Log::debug( 'cleanup_batch', 'x' );
		$this->assertCount( 0, Activity_Log::raw() );
		Settings::save( array_merge( Settings::defaults(), array( 'debug_logging' => true ) ) );
		Activity_Log::debug( 'cleanup_batch', 'x' );
		$this->assertCount( 1, Activity_Log::raw() );
	}

	public function test_diagnostics_report_excludes_transient_names() {
		$this->make_transient( 'private_name_xyz', -60, 'secret' );
		( new Transient_Scanner() )->run();
		$checks = Diagnostics::run();
		$this->assertNotEmpty( $checks );
		foreach ( $checks as $check ) {
			$this->assertContains( $check['status'], array( 'passed', 'warning', 'failed', 'na' ) );
		}
		$report = Diagnostics::report();
		$this->assertStringNotContainsString( 'private_name_xyz', $report );
		$this->assertStringNotContainsString( 'secret', $report );
		$this->assertStringContainsString( 'eligible: 1', $report );
	}

	public function test_csv_formula_injection_neutralized() {
		$this->assertSame( "'=cmd()", Admin_Actions::csv_safe( '=cmd()' ) );
		$this->assertSame( '_transient_x', Admin_Actions::csv_safe( '_transient_x' ) );
	}

	public function test_uninstall_removes_only_plugin_options() {
		$this->make_transient( 'keep_cache', 600 );
		update_option( 'thguard_scan', array( 'x' ) );
		define( 'WP_UNINSTALL_PLUGIN', 'transient-heartbeat-guard/transient-heartbeat-guard.php' );
		include dirname( __DIR__ ) . '/uninstall.php';
		$this->assertFalse( get_option( 'thguard_scan' ) );
		$this->assertFalse( get_option( 'thguard_settings' ) );
		$this->assertTrue( $this->row_exists( '_transient_keep_cache' ) );
	}
}
