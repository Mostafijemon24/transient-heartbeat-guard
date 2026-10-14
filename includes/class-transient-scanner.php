<?php
/**
 * Bounded, resumable transient scanner.
 *
 * @package TransientHeartbeatGuard
 */

namespace TransientHeartbeatGuard;

defined( 'ABSPATH' ) || exit;

/**
 * Inventories transient storage page by page. Read-only: nothing is deleted here.
 *
 * Scan state is persisted in a non-autoloaded option so the admin UI can drive the
 * scan through short AJAX steps and show real progress.
 */
class Transient_Scanner {

	const OPTION         = 'thguard_scan';
	const PAGE_SIZE      = 500;
	const MAX_RECORDS    = 1000;
	const OUTDATED_AFTER = DAY_IN_SECONDS;
	const STALE_AFTER    = 120;
	const SCOPES         = array( 'all', 'transients', 'site_transients' );

	/**
	 * Repository.
	 *
	 * @var Transient_Repository
	 */
	private $repo;

	/**
	 * Constructor.
	 *
	 * @param Transient_Repository|null $repo Repository.
	 */
	public function __construct( $repo = null ) {
		$this->repo = $repo ? $repo : new Transient_Repository();
	}

	/**
	 * Stored scan state, or null if no scan has run.
	 *
	 * @return array|null
	 */
	public static function get_state() {
		$state = get_option( self::OPTION, null );
		return is_array( $state ) ? $state : null;
	}

	/**
	 * Effective status: not_scanned, scanning, completed, partial, failed, cancelled or outdated.
	 *
	 * @param array|null $state Scan state.
	 * @return string
	 */
	public static function status( $state = null ) {
		$state = null === $state ? self::get_state() : $state;
		if ( ! $state ) {
			return 'not_scanned';
		}
		if ( 'scanning' === $state['status'] ) {
			return ( time() - (int) $state['updated_at'] ) > self::STALE_AFTER ? 'failed' : 'scanning';
		}
		if ( in_array( $state['status'], array( 'completed', 'partial' ), true ) ) {
			$job = Cleanup_Manager::get_job();
			if ( ( time() - (int) $state['finished_at'] ) > self::OUTDATED_AFTER ) {
				return 'outdated';
			}
			if ( $job && ! empty( $job['finished_at'] ) && (int) $job['finished_at'] >= (int) $state['finished_at'] && ( $job['removed'] + $job['orphan_removed'] ) > 0 ) {
				return 'outdated';
			}
		}
		return $state['status'];
	}

	/**
	 * Starts a new scan.
	 *
	 * @param string $scope Scope.
	 * @return array|\WP_Error New state.
	 */
	public function start( $scope = 'all' ) {
		if ( ! Settings::features_enabled() ) {
			return new \WP_Error( 'thguard_disabled', __( 'Plugin features are disabled in Settings.', 'transient-heartbeat-guard' ) );
		}
		if ( ! in_array( $scope, self::SCOPES, true ) ) {
			return new \WP_Error( 'thguard_invalid_scope', __( 'Invalid scan scope.', 'transient-heartbeat-guard' ) );
		}
		if ( 'scanning' === self::status() ) {
			return new \WP_Error( 'thguard_scan_running', __( 'A scan is already in progress.', 'transient-heartbeat-guard' ) );
		}

		$stores   = Transient_Repository::stores_for_scope( $scope );
		$warnings = array();
		if ( is_multisite() && 'transients' !== $scope && ! Capabilities::current_user_can_manage_network() ) {
			$warnings[] = 'network_skipped';
		}
		$object_cache = Settings::get( 'object_cache_detect' ) ? (bool) wp_using_ext_object_cache() : null;
		if ( $object_cache ) {
			$warnings[] = 'object_cache';
		}

		$state = array(
			'id'                => wp_generate_uuid4(),
			'status'            => 'scanning',
			'scope'             => $scope,
			'stores'            => $stores,
			'cursor'            => array(
				'store'    => 0,
				'after_id' => 0,
			),
			'started_at'        => time(),
			'updated_at'        => time(),
			'finished_at'       => 0,
			'duration'          => 0.0,
			'scan_limit'        => (int) Settings::get( 'scan_limit' ),
			'rows_inspected'    => 0,
			'counts'            => array(
				'logical'         => 0,
				'eligible'        => 0,
				'preserved'       => 0,
				'uncertain'       => 0,
				'no_expiration'   => 0,
				'protected'       => 0,
				'invalid_timeout' => 0,
				'orphan_timeouts' => 0,
				'orphan_eligible' => 0,
			),
			'bytes'             => array(
				'total'    => 0,
				'eligible' => 0,
			),
			'rows_eligible'     => 0,
			'records'           => array(),
			'records_truncated' => false,
			'object_cache'      => $object_cache,
			'warnings'          => $warnings,
			'error'             => '',
		);

		$this->save( $state );
		Activity_Log::debug( 'scan_started', sprintf( 'Scan started (scope: %s).', $scope ) );
		return $state;
	}

	/**
	 * Processes one bounded page of rows.
	 *
	 * @return array|\WP_Error Updated state.
	 */
	public function step() {
		$state = self::get_state();
		if ( ! $state || 'scanning' !== $state['status'] ) {
			return new \WP_Error( 'thguard_no_scan', __( 'No scan is in progress.', 'transient-heartbeat-guard' ) );
		}

		$started = microtime( true );
		$index   = (int) $state['cursor']['store'];

		if ( ! isset( $state['stores'][ $index ] ) ) {
			return $this->finish( $state, 'completed' );
		}

		$remaining = (int) $state['scan_limit'] - (int) $state['rows_inspected'];
		if ( $remaining <= 0 ) {
			return $this->finish( $state, 'partial' );
		}

		$limit = min( self::PAGE_SIZE, $remaining );
		$store = $state['stores'][ $index ]['store'];
		$types = $state['stores'][ $index ]['types'];
		$rows  = $this->repo->fetch_page( $store, $types, (int) $state['cursor']['after_id'], $limit );

		if ( is_wp_error( $rows ) ) {
			$state['error'] = $rows->get_error_message();
			return $this->finish( $state, 'failed' );
		}

		$state = $this->process_rows( $state, $store, $rows );

		$state['rows_inspected'] += count( $rows );
		if ( $rows ) {
			$last                        = end( $rows );
			$state['cursor']['after_id'] = $last['id'];
		}
		if ( count( $rows ) < $limit ) {
			$state['cursor'] = array(
				'store'    => $index + 1,
				'after_id' => 0,
			);
		}

		$state['duration']  += microtime( true ) - $started;
		$state['updated_at'] = time();

		if ( ! isset( $state['stores'][ $state['cursor']['store'] ] ) ) {
			return $this->finish( $state, 'completed' );
		}
		if ( $state['rows_inspected'] >= $state['scan_limit'] ) {
			return $this->finish( $state, 'partial' );
		}

		$this->save( $state );
		return $state;
	}

	/**
	 * Classifies a page of rows and updates aggregate counters.
	 *
	 * @param array  $state Scan state.
	 * @param string $store Store.
	 * @param array  $rows  Rows from the repository.
	 * @return array
	 */
	private function process_rows( array $state, $store, array $rows ) {
		$now      = time();
		$patterns = Transient_Classifier::protected_patterns();
		$values   = array();
		$timeouts = array();

		foreach ( $rows as $row ) {
			$parsed = Transient_Repository::parse_name( $row['name'] );
			if ( ! $parsed ) {
				continue;
			}
			$row['parsed'] = $parsed;
			if ( $parsed['timeout'] ) {
				$timeouts[ $row['name'] ] = $row;
			} else {
				$values[ $row['name'] ] = $row;
			}
		}

		$timeout_names = array();
		foreach ( array_keys( $values ) as $value_name ) {
			$timeout_names[ $value_name ] = Transient_Repository::timeout_name_for( $value_name );
		}
		$timeout_values = $this->repo->fetch_values( $store, array_values( $timeout_names ) );

		foreach ( $values as $value_name => $row ) {
			$timeout_name = $timeout_names[ $value_name ];
			$timeout_raw  = isset( $timeout_values[ $timeout_name ] ) ? $timeout_values[ $timeout_name ] : null;
			$result       = Transient_Classifier::classify( $row['parsed']['key'], $timeout_raw, $now, $patterns );
			$bytes        = $row['bytes'] + ( null === $timeout_raw ? 0 : strlen( $timeout_raw ) );

			++$state['counts']['logical'];
			++$state['counts'][ $result['kind'] ];
			if ( isset( $state['counts'][ $result['reason'] ] ) ) {
				++$state['counts'][ $result['reason'] ];
			}
			$state['bytes']['total'] += $bytes;
			if ( Transient_Classifier::ELIGIBLE === $result['kind'] ) {
				$state['bytes']['eligible'] += $bytes;
				$state['rows_eligible']     += 2;
			}

			$state = $this->add_record( $state, $value_name, $row['parsed']['type'], $result, $bytes, $store );
		}

		if ( $timeouts ) {
			$value_names = array();
			foreach ( array_keys( $timeouts ) as $timeout_name ) {
				$value_names[ $timeout_name ] = Transient_Repository::value_name_for( $timeout_name );
			}
			$existing = $this->repo->fetch_sizes( $store, array_values( $value_names ) );
			$orphans  = array();
			foreach ( $value_names as $timeout_name => $value_name ) {
				if ( ! isset( $existing[ $value_name ] ) ) {
					$orphans[] = $timeout_name;
				}
			}
			$orphan_values = $this->repo->fetch_values( $store, $orphans );
			foreach ( $orphans as $timeout_name ) {
				$raw = isset( $orphan_values[ $timeout_name ] ) ? $orphan_values[ $timeout_name ] : '';
				++$state['counts']['orphan_timeouts'];
				$bytes                    = $timeouts[ $timeout_name ]['bytes'];
				$state['bytes']['total'] += $bytes;

				if ( preg_match( '/^\d{1,20}$/', $raw ) && (int) $raw < $now ) {
					$result = array(
						'kind'    => Transient_Classifier::ELIGIBLE,
						'reason'  => 'orphan_expired',
						'expires' => (int) $raw,
					);
					++$state['counts']['orphan_eligible'];
					++$state['rows_eligible'];
					$state['bytes']['eligible'] += $bytes;
				} elseif ( preg_match( '/^\d{1,20}$/', $raw ) ) {
					$result = array(
						'kind'    => Transient_Classifier::PRESERVED,
						'reason'  => 'orphan_valid',
						'expires' => (int) $raw,
					);
				} else {
					$result = array(
						'kind'    => Transient_Classifier::UNCERTAIN,
						'reason'  => 'invalid_timeout',
						'expires' => null,
					);
				}//end if
				$state = $this->add_record( $state, $timeout_name, 'orphan', $result, $bytes, $store );
			}//end foreach
		}//end if

		return $state;
	}

	/**
	 * Appends a compact display record, bounded by MAX_RECORDS. Payloads are never stored.
	 *
	 * @param array  $state  State.
	 * @param string $name   Row name.
	 * @param string $type   transient, site_transient or orphan.
	 * @param array  $result Classification result.
	 * @param int    $bytes  Bytes.
	 * @param string $store  Store.
	 * @return array
	 */
	private function add_record( array $state, $name, $type, array $result, $bytes, $store ) {
		if ( count( $state['records'] ) >= self::MAX_RECORDS ) {
			$state['records_truncated'] = true;
			return $state;
		}
		$state['records'][] = array(
			'n' => $name,
			'y' => $type,
			'k' => $result['kind'],
			'r' => $result['reason'],
			'e' => $result['expires'],
			'b' => (int) $bytes,
			's' => $store,
		);
		return $state;
	}

	/**
	 * Finalizes the scan and logs the result.
	 *
	 * @param array  $state  State.
	 * @param string $status Final status.
	 * @return array
	 */
	private function finish( array $state, $status ) {
		$state['status']      = $status;
		$state['finished_at'] = time();
		$state['updated_at']  = time();
		if ( 'partial' === $status && ! in_array( 'row_limit', $state['warnings'], true ) ) {
			$state['warnings'][] = 'row_limit';
		}
		$this->save( $state );

		$counts = $state['counts'];
		if ( 'failed' === $status ) {
			Activity_Log::add( 'scan_failed', 'error', sprintf( 'Scan failed after %d rows: %s', $state['rows_inspected'], $state['error'] ) );
		} else {
			Activity_Log::add(
				'partial' === $status ? 'scan_partial' : 'scan_completed',
				'partial' === $status ? 'warning' : 'info',
				sprintf(
					'%1$d rows inspected · %2$d logical transients · %3$d eligible · %4$d uncertain · %5$d orphaned timeouts%6$s.',
					$state['rows_inspected'],
					$counts['logical'],
					$counts['eligible'],
					$counts['uncertain'],
					$counts['orphan_timeouts'],
					'partial' === $status ? ' · row limit reached' : ''
				)
			);
		}
		return $state;
	}

	/**
	 * Cancels a running scan, keeping counted results flagged as cancelled.
	 *
	 * @return array|\WP_Error
	 */
	public function cancel() {
		$state = self::get_state();
		if ( ! $state || 'scanning' !== $state['status'] ) {
			return new \WP_Error( 'thguard_no_scan', __( 'No scan is in progress.', 'transient-heartbeat-guard' ) );
		}
		$state['status']      = 'cancelled';
		$state['finished_at'] = time();
		$this->save( $state );
		Activity_Log::add( 'scan_cancelled', 'warning', sprintf( 'Scan cancelled by user after %d rows; results are incomplete.', $state['rows_inspected'] ) );
		return $state;
	}

	/**
	 * Runs a full scan synchronously (used by tests and maintenance).
	 *
	 * @param string $scope     Scope.
	 * @param int    $max_steps Safety bound on iterations.
	 * @return array|\WP_Error
	 */
	public function run( $scope = 'all', $max_steps = 1000 ) {
		$state = $this->start( $scope );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		for ( $i = 0; $i < $max_steps && 'scanning' === $state['status']; $i++ ) {
			$state = $this->step();
			if ( is_wp_error( $state ) ) {
				return $state;
			}
		}
		return $state;
	}

	/**
	 * Persists state.
	 *
	 * @param array $state State.
	 * @return void
	 */
	private function save( array $state ) {
		update_option( self::OPTION, $state, false );
	}

	/**
	 * Returns a public summary of a state for JSON responses (records excluded).
	 *
	 * @param array $state State.
	 * @return array
	 */
	public static function summarize( array $state ) {
		$summary = $state;
		unset( $summary['records'], $summary['stores'] );
		$summary['effective_status'] = self::status( $state );
		$summary['progress']         = 'scanning' === $state['status'] && $state['scan_limit'] > 0
			? min( 99, (int) floor( 100 * $state['rows_inspected'] / max( 1, $state['scan_limit'] ) ) )
			: 100;
		return $summary;
	}
}
