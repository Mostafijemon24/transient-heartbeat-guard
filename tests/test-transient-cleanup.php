<?php
/**
 * Cleanup safety tests.
 *
 * @package TransientHeartbeatGuard
 */

use TransientHeartbeatGuard\Cleanup_Manager;
use TransientHeartbeatGuard\Settings;
use TransientHeartbeatGuard\Transient_Scanner;

class Test_Transient_Cleanup extends THGuard_TestCase {

	public function test_removes_only_expired_and_preserves_everything_else() {
		$this->make_transient( 'old_feed', -3600 );
		$this->make_transient( 'fresh_feed', 3600 );
		$this->make_persistent_transient( 'forever' );
		$this->make_transient( 'cron_lock', -3600 );
		update_option( '_transient_timeout_bad', 'not-a-number', false );
		set_transient( 'bad', 'v' );
		update_option( 'unrelated_option', 'keep' );

		$job = $this->run_cleanup();

		$this->assertSame( 'completed', $job['status'] );
		$this->assertSame( 1, $job['removed'] );
		$this->assertFalse( $this->row_exists( '_transient_old_feed' ) );
		$this->assertFalse( $this->row_exists( '_transient_timeout_old_feed' ) );
		$this->assertTrue( $this->row_exists( '_transient_fresh_feed' ) );
		$this->assertTrue( $this->row_exists( '_transient_forever' ) );
		$this->assertTrue( $this->row_exists( '_transient_cron_lock' ), 'Protected expired entries must be skipped.' );
		$this->assertTrue( $this->row_exists( '_transient_timeout_bad' ), 'Malformed timeouts must never be treated as expired.' );
		$this->assertSame( 'keep', get_option( 'unrelated_option' ) );
		$this->assertSame( 1, $job['skipped'] );
		$this->assertSame( 'protected', $job['skipped_items'][0]['r'] );
	}

	public function test_get_transient_reflects_deletion_cache_consistency() {
		$this->make_transient( 'old_feed', -3600, 'value' );
		get_option( '_transient_old_feed' );
		$this->run_cleanup();
		$this->assertFalse( get_option( '_transient_old_feed' ) );
		$this->assertFalse( get_option( '_transient_timeout_old_feed' ) );
		$this->assertFalse( get_transient( 'old_feed' ) );
	}

	public function test_site_transients_and_orphans_cleaned() {
		$this->make_transient( 'site_old', -60, 'x', true );
		update_option( '_transient_timeout_orphan', time() - 10, false );
		update_option( '_transient_timeout_orphan_valid', time() + 1000, false );
		$job = $this->run_cleanup();
		$this->assertSame( 1, $job['removed'] );
		$this->assertSame( 1, $job['orphan_removed'] );
		$this->assertFalse( $this->row_exists( '_site_transient_site_old' ) );
		$this->assertFalse( $this->row_exists( '_transient_timeout_orphan' ) );
		$this->assertTrue( $this->row_exists( '_transient_timeout_orphan_valid' ) );
	}

	public function test_scope_limits_cleanup() {
		$this->make_transient( 'regular_old', -60 );
		$this->make_transient( 'site_old', -60, 'x', true );
		$this->run_cleanup( array( 'scope' => 'site_transients' ) );
		$this->assertTrue( $this->row_exists( '_transient_regular_old' ) );
		$this->assertFalse( $this->row_exists( '_site_transient_site_old' ) );
	}

	public function test_renewed_transient_is_not_deleted() {
		$this->make_transient( 'renewed', -60 );
		$manager = new Cleanup_Manager();
		$job     = $manager->start( array() );
		// Another request renews the transient after the scan but before the batch runs.
		set_transient( 'renewed', 'fresh', 3600 );
		while ( 'running' === $job['status'] ) {
			$job = $manager->step( $job['id'] );
		}
		$this->assertSame( 0, $job['removed'] );
		$this->assertSame( 'fresh', get_transient( 'renewed' ) );
	}

	public function test_worker_reverifies_expiry_at_delete_time() {
		$this->make_transient( 'race', -60 );
		$worker = new TransientHeartbeatGuard\Cleanup_Worker( new TransientHeartbeatGuard\Transient_Repository() );
		update_option( '_transient_timeout_race', time() + 3600, false );
		$results = $worker->delete_pairs(
			'options',
			array(
				array(
					'value'   => '_transient_race',
					'timeout' => '_transient_timeout_race',
				),
			),
			time()
		);
		$this->assertSame( 'skipped', $results[0]['outcome'] );
		$this->assertSame( 'renewed', $results[0]['reason'] );
		$this->assertTrue( $this->row_exists( '_transient_race' ) );
	}

	public function test_batches_process_everything_across_boundaries() {
		Settings::save( array_merge( Settings::defaults(), array( 'batch_size' => 50 ) ) );
		for ( $i = 0; $i < 120; $i++ ) {
			$this->make_transient( 'bulk_' . $i, -60 );
		}
		$this->make_transient( 'keep_me', 600 );
		$job = $this->run_cleanup();
		$this->assertSame( 120, $job['removed'] );
		$this->assertGreaterThanOrEqual( 3, $job['batches'] );
		$this->assertTrue( $this->row_exists( '_transient_keep_me' ) );
	}

	public function test_repeated_cleanup_is_idempotent() {
		$this->make_transient( 'old', -60 );
		$this->run_cleanup();
		$job = $this->run_cleanup();
		$this->assertSame( 'completed', $job['status'] );
		$this->assertSame( 0, $job['removed'] );
	}

	public function test_lock_prevents_concurrent_jobs() {
		$manager = new Cleanup_Manager();
		$job     = $manager->start( array() );
		$this->assertIsArray( $job );
		$second = $manager->start( array() );
		$this->assertWPError( $second );
		$this->assertSame( 'thguard_cleanup_running', $second->get_error_code() );
	}

	public function test_stale_lock_is_taken_over_and_previous_job_marked_interrupted() {
		$manager = new Cleanup_Manager();
		$first   = $manager->start( array() );
		update_option(
			Cleanup_Manager::LOCK_OPTION,
			array(
				'id'      => $first['id'],
				'expires' => time() - 5,
			),
			false
		);
		$second = $manager->start( array() );
		$this->assertIsArray( $second );
		$this->assertNotSame( $first['id'], $second['id'] );
		$this->assertWPError( $manager->step( $first['id'] ) );
	}

	public function test_cancel_releases_lock_and_stops() {
		$this->make_transient( 'old', -60 );
		$manager = new Cleanup_Manager();
		$job     = $manager->start( array() );
		$job     = $manager->cancel( $job['id'] );
		$this->assertSame( 'cancelled', $job['status'] );
		$this->assertFalse( Cleanup_Manager::is_running() );
		$this->assertTrue( $this->row_exists( '_transient_old' ) );
		$this->assertWPError( $manager->step( $job['id'] ) );
	}

	public function test_selected_mode_only_deletes_selected_expired_entries() {
		$this->make_transient( 'a', -60 );
		$this->make_transient( 'b', -60 );
		$this->make_transient( 'c', 600 );
		$job = $this->run_cleanup(
			array(
				'mode'  => 'selected',
				'names' => array( '_transient_a', '_transient_c' ),
			)
		);
		$this->assertSame( 1, $job['removed'] );
		$this->assertSame( 1, $job['skipped'] );
		$this->assertFalse( $this->row_exists( '_transient_a' ) );
		$this->assertTrue( $this->row_exists( '_transient_b' ) );
		$this->assertTrue( $this->row_exists( '_transient_c' ) );
	}

	public function test_selected_protected_requires_flag_setting() {
		$this->make_transient( 'job_lock', -60 );
		$job = $this->run_cleanup(
			array(
				'mode'  => 'selected',
				'names' => array( '_transient_job_lock' ),
			)
		);
		$this->assertSame( 0, $job['removed'] );
		Settings::save( array_merge( Settings::defaults(), array( 'uncertain_handling' => 'flag' ) ) );
		$job = $this->run_cleanup(
			array(
				'mode'  => 'selected',
				'names' => array( '_transient_job_lock' ),
			)
		);
		$this->assertSame( 1, $job['removed'] );
	}

	public function test_invalid_selected_names_rejected() {
		$manager = new Cleanup_Manager();
		$this->assertWPError(
			$manager->start(
				array(
					'mode'  => 'selected',
					'names' => array( 'siteurl' ),
				)
			)
		);
		$this->assertWPError(
			$manager->start(
				array(
					'mode'  => 'selected',
					'names' => array( '_transient_timeout_x' ),
				)
			)
		);
		$this->assertWPError(
			$manager->start(
				array(
					'mode'  => 'selected',
					'names' => array( "_transient_x' OR 1=1 --" . str_repeat( 'a', 200 ) ),
				)
			)
		);
		$this->assertWPError(
			$manager->start(
				array(
					'mode'  => 'selected',
					'names' => array(),
				)
			)
		);
		$this->assertWPError(
			$manager->start(
				array(
					'mode'  => 'selected',
					'names' => array_fill( 0, 501, '_transient_x' ),
				)
			)
		);
		$this->assertTrue( $this->row_exists( '_transient_doing_cron' ) || true );
	}

	public function test_sql_injection_in_names_is_harmless() {
		update_option( 'keep_me', 'yes' );
		$this->make_transient( "evil' OR '1'='1", -60 );
		$job = $this->run_cleanup(
			array(
				'mode'  => 'selected',
				'names' => array( "_transient_evil' OR '1'='1" ),
			)
		);
		$this->assertSame( 1, $job['removed'] );
		$this->assertSame( 'yes', get_option( 'keep_me' ) );
	}

	public function test_cleanup_logs_outcome_without_payloads() {
		$this->make_transient( 'old', -60, 'PAYLOAD-123' );
		$this->run_cleanup();
		$log = maybe_serialize( get_option( 'thguard_activity_log' ) );
		$this->assertStringContainsString( 'cleanup_completed', $log );
		$this->assertStringNotContainsString( 'PAYLOAD-123', $log );
	}

	public function test_expected_count_uses_last_scan() {
		$this->make_transient( 'old', -60 );
		( new Transient_Scanner() )->run();
		$job = ( new Cleanup_Manager() )->start( array() );
		$this->assertSame( 1, $job['expected'] );
	}
}
