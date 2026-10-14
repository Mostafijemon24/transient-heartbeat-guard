<?php
/**
 * Scanner and classification tests.
 *
 * @package TransientHeartbeatGuard
 */

use TransientHeartbeatGuard\Settings;
use TransientHeartbeatGuard\Transient_Classifier;
use TransientHeartbeatGuard\Transient_Repository;
use TransientHeartbeatGuard\Transient_Scanner;

class Test_Transient_Scanner extends THGuard_TestCase {

	private function find( array $state, $name ) {
		foreach ( $state['records'] as $record ) {
			if ( $record['n'] === $name ) {
				return $record;
			}
		}
		return null;
	}

	public function test_status_is_not_scanned_initially() {
		$this->assertSame( 'not_scanned', Transient_Scanner::status() );
	}

	public function test_classifier_rules() {
		$now = 1000000;
		$this->assertSame( 'eligible', Transient_Classifier::classify( 'feed_x', '999999', $now, array() )['kind'] );
		$this->assertSame( 'preserved', Transient_Classifier::classify( 'feed_x', '1000001', $now, array() )['kind'] );
		$this->assertSame( 'no_expiration', Transient_Classifier::classify( 'feed_x', null, $now, array() )['reason'] );
		$this->assertSame( 'invalid_timeout', Transient_Classifier::classify( 'feed_x', 'abc', $now, array() )['reason'] );
		$this->assertSame( 'invalid_timeout', Transient_Classifier::classify( 'feed_x', '-5', $now, array() )['reason'] );
		$this->assertSame( 'protected', Transient_Classifier::classify( 'my_cron_lock', '1', $now, null )['reason'] );
		$this->assertSame( 'preserved', Transient_Classifier::classify( 'my_cron_lock', '2000000', $now, null )['kind'] );
	}

	public function test_parse_name_roles() {
		$this->assertSame(
			array(
				'type'    => 'transient',
				'timeout' => true,
				'key'     => 'a',
			),
			Transient_Repository::parse_name( '_transient_timeout_a' )
		);
		$this->assertSame(
			array(
				'type'    => 'site_transient',
				'timeout' => false,
				'key'     => 'b',
			),
			Transient_Repository::parse_name( '_site_transient_b' )
		);
		$this->assertNull( Transient_Repository::parse_name( 'siteurl' ) );
		$this->assertNull( Transient_Repository::parse_name( '_transient_' ) );
	}

	public function test_scan_classifies_and_counts_logical_entries() {
		$this->make_transient( 'old_feed', -3600 );
		$this->make_transient( 'fresh_feed', 3600 );
		$this->make_persistent_transient( 'forever' );
		$this->make_transient( 'queue_lock', -3600 );
		$this->make_transient( 'site_old', -60, 'x', true );
		update_option( '_transient_timeout_orphan_one', time() - 10, false );

		$state = ( new Transient_Scanner() )->run();

		$this->assertSame( 'completed', $state['status'] );
		$this->assertSame( 5, $state['counts']['logical'], 'Timeout rows must not count as logical transients.' );
		$this->assertSame( 2, $state['counts']['eligible'] );
		$this->assertSame( 1, $state['counts']['preserved'] );
		$this->assertSame( 2, $state['counts']['uncertain'] );
		$this->assertSame( 1, $state['counts']['no_expiration'] );
		$this->assertSame( 1, $state['counts']['protected'] );
		$this->assertSame( 1, $state['counts']['orphan_timeouts'] );
		$this->assertSame( 1, $state['counts']['orphan_eligible'] );
		$this->assertSame( 10, $state['rows_inspected'] );

		$this->assertSame( 'eligible', $this->find( $state, '_transient_old_feed' )['k'] );
		$this->assertSame( 'site_transient', $this->find( $state, '_site_transient_site_old' )['y'] );
		$this->assertSame( 'orphan', $this->find( $state, '_transient_timeout_orphan_one' )['y'] );
	}

	public function test_scan_is_read_only() {
		$this->make_transient( 'old_feed', -3600 );
		( new Transient_Scanner() )->run();
		$this->assertTrue( $this->row_exists( '_transient_old_feed' ) );
		$this->assertTrue( $this->row_exists( '_transient_timeout_old_feed' ) );
	}

	public function test_scope_site_transients_only() {
		$this->make_transient( 'regular', -60 );
		$this->make_transient( 'sitewide', -60, 'x', true );
		$state = ( new Transient_Scanner() )->run( 'site_transients' );
		$this->assertSame( 1, $state['counts']['logical'] );
		$this->assertSame( '_site_transient_sitewide', $state['records'][0]['n'] );
	}

	public function test_invalid_scope_rejected() {
		$this->assertWPError( ( new Transient_Scanner() )->start( 'everything' ) );
	}

	public function test_scan_pages_across_batch_boundaries() {
		for ( $i = 0; $i < 300; $i++ ) {
			$this->make_transient( 'bulk_' . $i, -60 );
		}
		$scanner = new Transient_Scanner();
		$state   = $scanner->start( 'all' );
		$steps   = 0;
		while ( 'scanning' === $state['status'] && $steps < 50 ) {
			$state = $scanner->step();
			++$steps;
		}
		$this->assertGreaterThan( 1, $steps, '600 rows must take more than one 500-row page.' );
		$this->assertSame( 'completed', $state['status'] );
		$this->assertSame( 300, $state['counts']['eligible'] );
		$this->assertSame( 600, $state['rows_inspected'] );
	}

	public function test_row_limit_produces_partial_result() {
		list( $settings ) = Settings::sanitize( array_merge( Settings::defaults(), array( 'scan_limit' => 500 ) ) );
		Settings::save( $settings );
		for ( $i = 0; $i < 300; $i++ ) {
			$this->make_transient( 'bulk_' . $i, -60 );
		}
		$state = ( new Transient_Scanner() )->run();
		$this->assertSame( 'partial', $state['status'] );
		$this->assertSame( 500, $state['rows_inspected'] );
		$this->assertContains( 'row_limit', $state['warnings'] );
	}

	public function test_cannot_start_while_scanning_and_cancel_works() {
		$scanner = new Transient_Scanner();
		$scanner->start( 'all' );
		$this->assertWPError( $scanner->start( 'all' ) );
		$state = $scanner->cancel();
		$this->assertSame( 'cancelled', $state['status'] );
		$this->assertSame( 'cancelled', Transient_Scanner::status() );
	}

	public function test_stale_scan_reports_failed() {
		$scanner             = new Transient_Scanner();
		$state               = $scanner->start( 'all' );
		$state['updated_at'] = time() - 600;
		update_option( Transient_Scanner::OPTION, $state, false );
		$this->assertSame( 'failed', Transient_Scanner::status() );
	}

	public function test_results_become_outdated_after_cleanup() {
		$this->make_transient( 'old_feed', -3600 );
		( new Transient_Scanner() )->run();
		$this->assertSame( 'completed', Transient_Scanner::status() );
		$this->run_cleanup();
		$this->assertSame( 'outdated', Transient_Scanner::status() );
	}

	public function test_payloads_never_stored_in_scan_state() {
		$this->make_transient( 'secret_feed', -60, 'TOP-SECRET-PAYLOAD' );
		( new Transient_Scanner() )->run();
		$this->assertStringNotContainsString( 'TOP-SECRET-PAYLOAD', maybe_serialize( get_option( Transient_Scanner::OPTION ) ) );
	}

	public function test_disabled_features_block_scan() {
		Settings::save( array_merge( Settings::defaults(), array( 'features_enabled' => false ) ) );
		$this->assertWPError( ( new Transient_Scanner() )->start( 'all' ) );
	}
}
