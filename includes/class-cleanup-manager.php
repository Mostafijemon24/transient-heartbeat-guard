<?php
/**
 * Cleanup job orchestration: locking, batching, cancellation and reporting.
 *
 * @package TransientHeartbeatGuard
 */

namespace TransientHeartbeatGuard;

defined( 'ABSPATH' ) || exit;

/**
 * Runs expired-transient cleanup as a resumable job processed in bounded batches.
 *
 * Only one job may run at a time. The lock is an option created with add_option(),
 * which is atomic because option_name is a unique key.
 */
class Cleanup_Manager {

	const OPTION      = 'thguard_cleanup_job';
	const LOCK_OPTION = 'thguard_cleanup_lock';
	const LOCK_TTL    = 300;
	const MAX_ITEMS   = 100;
	const MAX_NAMES   = 500;

	/**
	 * Worker.
	 *
	 * @var Cleanup_Worker
	 */
	private $worker;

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
		$this->repo   = $repo ? $repo : new Transient_Repository();
		$this->worker = new Cleanup_Worker( $this->repo );
	}

	/**
	 * Current or last job.
	 *
	 * @return array|null
	 */
	public static function get_job() {
		$job = get_option( self::OPTION, null );
		return is_array( $job ) ? $job : null;
	}

	/**
	 * Current lock data, or null.
	 *
	 * @return array|null
	 */
	public static function get_lock() {
		wp_cache_delete( self::LOCK_OPTION, 'options' );
		$lock = get_option( self::LOCK_OPTION, null );
		return is_array( $lock ) ? $lock : null;
	}

	/**
	 * Attempts to acquire the job lock, taking over a stale lock if necessary.
	 *
	 * @param string $job_id Job ID.
	 * @return bool
	 */
	private function acquire_lock( $job_id ) {
		$data = array(
			'id'      => $job_id,
			'expires' => time() + self::LOCK_TTL,
		);
		if ( add_option( self::LOCK_OPTION, $data, '', false ) ) {
			return true;
		}
		$lock = self::get_lock();
		if ( $lock && (int) $lock['expires'] > time() ) {
			return false;
		}

		$this->mark_interrupted();
		delete_option( self::LOCK_OPTION );
		return add_option( self::LOCK_OPTION, $data, '', false );
	}

	/**
	 * Marks a previous job whose lock went stale as interrupted.
	 *
	 * @return void
	 */
	private function mark_interrupted() {
		$job = self::get_job();
		if ( $job && 'running' === $job['status'] ) {
			$job['status']      = 'interrupted';
			$job['finished_at'] = time();
			update_option( self::OPTION, $job, false );
			Activity_Log::add(
				'cleanup_interrupted',
				'warning',
				sprintf( 'Previous cleanup was interrupted after %d removals. Expired-only cleanup is safe to re-run.', $job['removed'] )
			);
		}
	}

	/**
	 * Releases the lock if held by the given job.
	 *
	 * @param string $job_id Job ID.
	 * @return void
	 */
	private function release_lock( $job_id ) {
		$lock = self::get_lock();
		if ( $lock && $lock['id'] === $job_id ) {
			delete_option( self::LOCK_OPTION );
		}
	}

	/**
	 * Whether a job is actively running (lock held and fresh).
	 *
	 * @return bool
	 */
	public static function is_running() {
		$lock = self::get_lock();
		return $lock && (int) $lock['expires'] > time();
	}

	/**
	 * Validates selected value-row names and resolves their store.
	 *
	 * @param mixed $names Raw names.
	 * @return array<int, array{name: string, store: string}>|\WP_Error
	 */
	public static function validate_names( $names ) {
		if ( ! is_array( $names ) || ! $names ) {
			return new \WP_Error( 'thguard_no_selection', __( 'Select at least one transient.', 'transient-heartbeat-guard' ) );
		}
		if ( count( $names ) > self::MAX_NAMES ) {
			return new \WP_Error( 'thguard_selection_too_large', __( 'Too many transients selected.', 'transient-heartbeat-guard' ) );
		}
		$items = array();
		foreach ( array_unique( array_map( 'strval', $names ) ) as $name ) {
			$parsed = Transient_Repository::parse_name( $name );
			if ( ! $parsed || $parsed['timeout'] || strlen( $name ) > 191 || preg_match( '/[\x00-\x1F\x7F]/', $name ) ) {
				return new \WP_Error( 'thguard_invalid_name', __( 'The selection contains an invalid transient identifier.', 'transient-heartbeat-guard' ) );
			}
			$store = 'options';
			if ( is_multisite() && 'site_transient' === $parsed['type'] ) {
				if ( ! Capabilities::current_user_can_manage_network() ) {
					return new \WP_Error( 'thguard_forbidden_network', __( 'You cannot clean network-wide site transients.', 'transient-heartbeat-guard' ) );
				}
				$store = 'sitemeta';
			}
			$items[] = array(
				'name'  => $name,
				'store' => $store,
			);
		}
		return $items;
	}

	/**
	 * Starts a cleanup job.
	 *
	 * @param array $args Start arguments: 'mode' ('expired' or 'selected'), 'scope' and 'names' (value-row names for selected mode).
	 * @return array|\WP_Error Job.
	 */
	public function start( array $args = array() ) {
		if ( ! Settings::features_enabled() ) {
			return new \WP_Error( 'thguard_disabled', __( 'Plugin features are disabled in Settings.', 'transient-heartbeat-guard' ) );
		}
		$mode  = isset( $args['mode'] ) && 'selected' === $args['mode'] ? 'selected' : 'expired';
		$scope = isset( $args['scope'] ) && in_array( $args['scope'], Transient_Scanner::SCOPES, true ) ? $args['scope'] : 'all';
		$items = array();

		if ( 'selected' === $mode ) {
			$items = self::validate_names( isset( $args['names'] ) ? $args['names'] : array() );
			if ( is_wp_error( $items ) ) {
				return $items;
			}
		}

		$job_id = wp_generate_uuid4();
		if ( ! $this->acquire_lock( $job_id ) ) {
			return new \WP_Error( 'thguard_cleanup_running', __( 'Another cleanup is already running. Wait for it to finish or cancel it.', 'transient-heartbeat-guard' ) );
		}

		$scan     = Transient_Scanner::get_state();
		$expected = 0;
		if ( 'selected' === $mode ) {
			$expected = count( $items );
		} elseif ( $scan ) {
			$expected = $scan['counts']['eligible'] + $scan['counts']['orphan_eligible'] + $scan['counts']['protected'];
		}

		$job = array(
			'id'             => $job_id,
			'status'         => 'running',
			'mode'           => $mode,
			'scope'          => $scope,
			'stores'         => 'expired' === $mode ? Transient_Repository::stores_for_scope( $scope ) : array(),
			'items'          => $items,
			'cursor'         => array(
				'store'    => 0,
				'after_id' => 0,
				'offset'   => 0,
			),
			'batch_size'     => (int) Settings::get( 'batch_size' ),
			'expected'       => $expected,
			'processed'      => 0,
			'batches'        => 0,
			'removed'        => 0,
			'orphan_removed' => 0,
			'skipped'        => 0,
			'failed'         => 0,
			'bytes_freed'    => 0,
			'skipped_items'  => array(),
			'failed_items'   => array(),
			'started_at'     => time(),
			'updated_at'     => time(),
			'finished_at'    => 0,
			'user_id'        => get_current_user_id(),
		);
		update_option( self::OPTION, $job, false );

		Activity_Log::add(
			'cleanup_started',
			'info',
			'selected' === $mode
				? sprintf( 'Selected cleanup started for %d transients.', count( $items ) )
				: sprintf( 'Expired-transient cleanup started (scope: %s, batch size: %d).', $scope, $job['batch_size'] )
		);
		return $job;
	}

	/**
	 * Processes one batch of the running job.
	 *
	 * @param string $job_id Job ID.
	 * @return array|\WP_Error Updated job.
	 */
	public function step( $job_id ) {
		$job = self::get_job();
		if ( ! $job || $job['id'] !== $job_id || 'running' !== $job['status'] ) {
			return new \WP_Error( 'thguard_no_job', __( 'This cleanup job is not running.', 'transient-heartbeat-guard' ) );
		}
		$lock = self::get_lock();
		if ( ! $lock || $lock['id'] !== $job_id ) {
			return new \WP_Error( 'thguard_lock_lost', __( 'The cleanup lock was lost. Start the cleanup again; it is safe to retry.', 'transient-heartbeat-guard' ) );
		}
		$lock['expires'] = time() + self::LOCK_TTL;
		update_option( self::LOCK_OPTION, $lock, false );

		$job  = 'selected' === $job['mode'] ? $this->step_selected( $job ) : $this->step_expired( $job );
		$done = ! empty( $job['_done'] );
		unset( $job['_done'] );

		++$job['batches'];
		$job['updated_at'] = time();

		if ( isset( $job['_error'] ) ) {
			unset( $job['_error'] );
			return $this->finish( $job, 'failed' );
		}
		if ( $done ) {
			return $this->finish( $job, $job['failed'] > 0 ? ( $job['removed'] + $job['orphan_removed'] > 0 ? 'partial' : 'failed' ) : 'completed' );
		}

		Activity_Log::debug(
			'cleanup_batch',
			sprintf( 'Batch %1$d: %2$d removed, %3$d skipped, %4$d failed so far.', $job['batches'], $job['removed'], $job['skipped'], $job['failed'] )
		);
		update_option( self::OPTION, $job, false );
		return $job;
	}

	/**
	 * Expired mode: selects expired timeout rows by cursor and deletes validated pairs.
	 *
	 * @param array $job Job.
	 * @return array
	 */
	private function step_expired( array $job ) {
		$index = (int) $job['cursor']['store'];
		if ( ! isset( $job['stores'][ $index ] ) ) {
			$job['_done'] = true;
			return $job;
		}

		$now   = time();
		$store = $job['stores'][ $index ]['store'];
		$rows  = $this->repo->fetch_expired_timeouts( $store, $job['stores'][ $index ]['types'], (int) $job['cursor']['after_id'], (int) $job['batch_size'], $now );

		if ( is_wp_error( $rows ) ) {
			$job['_error'] = $rows->get_error_message();
			return $job;
		}

		$pairs = array();
		foreach ( $rows as $row ) {
			$value_name = Transient_Repository::value_name_for( $row['name'] );
			$parsed     = Transient_Repository::parse_name( $row['name'] );
			if ( Transient_Classifier::is_protected( $parsed['key'] ) ) {
				$job = $this->record( $job, 'skipped', $value_name, 'protected' );
				continue;
			}
			$pairs[] = array(
				'value'   => $value_name,
				'timeout' => $row['name'],
			);
		}

		$job = $this->apply_results( $job, $this->worker->delete_pairs( $store, $pairs, $now ) );

		if ( $rows ) {
			$last                      = end( $rows );
			$job['cursor']['after_id'] = $last['id'];
		}
		if ( count( $rows ) < (int) $job['batch_size'] ) {
			$job['cursor']['store']    = $index + 1;
			$job['cursor']['after_id'] = 0;
			if ( ! isset( $job['stores'][ $index + 1 ] ) ) {
				$job['_done'] = true;
			}
		}
		return $job;
	}

	/**
	 * Selected mode: re-validates each explicitly selected transient before deletion.
	 *
	 * @param array $job Job.
	 * @return array
	 */
	private function step_selected( array $job ) {
		$offset = (int) $job['cursor']['offset'];
		$slice  = array_slice( $job['items'], $offset, (int) $job['batch_size'] );
		$now    = time();

		if ( ! $slice ) {
			$job['_done'] = true;
			return $job;
		}

		$by_store = array();
		foreach ( $slice as $item ) {
			$by_store[ $item['store'] ][] = $item['name'];
		}

		$allow_protected = 'flag' === Settings::get( 'uncertain_handling' );

		foreach ( $by_store as $store => $names ) {
			$timeouts = array();
			foreach ( $names as $name ) {
				$timeouts[ $name ] = Transient_Repository::timeout_name_for( $name );
			}
			$values = $this->repo->fetch_values( $store, array_values( $timeouts ) );
			$pairs  = array();
			foreach ( $names as $name ) {
				$parsed = Transient_Repository::parse_name( $name );
				$raw    = isset( $values[ $timeouts[ $name ] ] ) ? $values[ $timeouts[ $name ] ] : null;
				$class  = Transient_Classifier::classify( $parsed['key'], $raw, $now, $allow_protected ? array() : null );
				if ( Transient_Classifier::ELIGIBLE !== $class['kind'] ) {
					$job = $this->record( $job, 'skipped', $name, $class['reason'] );
					continue;
				}
				$pairs[] = array(
					'value'   => $name,
					'timeout' => $timeouts[ $name ],
				);
			}
			$job = $this->apply_results( $job, $this->worker->delete_pairs( $store, $pairs, $now ) );
		}//end foreach

		$job['cursor']['offset'] = $offset + count( $slice );
		if ( $job['cursor']['offset'] >= count( $job['items'] ) ) {
			$job['_done'] = true;
		}
		return $job;
	}

	/**
	 * Applies worker results to job counters.
	 *
	 * @param array $job     Job.
	 * @param array $results Worker results.
	 * @return array
	 */
	private function apply_results( array $job, array $results ) {
		foreach ( $results as $result ) {
			switch ( $result['outcome'] ) {
				case 'removed':
					++$job['removed'];
					++$job['processed'];
					$job['bytes_freed'] += $result['bytes'];
					break;
				case 'orphan_removed':
					++$job['orphan_removed'];
					++$job['processed'];
					$job['bytes_freed'] += $result['bytes'];
					break;
				case 'failed':
					$job = $this->record( $job, 'failed', $result['name'], $result['reason'] );
					break;
				default:
					$job = $this->record( $job, 'skipped', $result['name'], $result['reason'] );
			}
		}
		return $job;
	}

	/**
	 * Records a skipped or failed item (bounded list).
	 *
	 * @param array  $job    Job.
	 * @param string $type   'skipped' or 'failed'.
	 * @param string $name   Row name.
	 * @param string $reason Reason code.
	 * @return array
	 */
	private function record( array $job, $type, $name, $reason ) {
		++$job[ $type ];
		++$job['processed'];
		if ( count( $job[ $type . '_items' ] ) < self::MAX_ITEMS ) {
			$job[ $type . '_items' ][] = array(
				'n' => (string) $name,
				'r' => (string) $reason,
			);
		}
		return $job;
	}

	/**
	 * Finalizes a job, releases the lock and logs the outcome.
	 *
	 * @param array  $job    Job.
	 * @param string $status Final status.
	 * @return array
	 */
	private function finish( array $job, $status ) {
		$job['status']      = $status;
		$job['finished_at'] = time();
		update_option( self::OPTION, $job, false );
		$this->release_lock( $job['id'] );

		$severity = array(
			'completed' => 'success',
			'partial'   => 'warning',
			'failed'    => 'error',
		);
		Activity_Log::add(
			'cleanup_' . $status,
			isset( $severity[ $status ] ) ? $severity[ $status ] : 'info',
			sprintf(
				'Removed %1$d expired transients and %2$d orphaned timeouts · %3$d skipped · %4$d failed · ~%5$s freed.',
				$job['removed'],
				$job['orphan_removed'],
				$job['skipped'],
				$job['failed'],
				size_format( $job['bytes_freed'] )
			)
		);
		return $job;
	}

	/**
	 * Cancels a running job. Already-deleted rows stay deleted.
	 *
	 * @param string $job_id Job ID.
	 * @return array|\WP_Error
	 */
	public function cancel( $job_id ) {
		$job = self::get_job();
		if ( ! $job || $job['id'] !== $job_id || 'running' !== $job['status'] ) {
			return new \WP_Error( 'thguard_no_job', __( 'This cleanup job is not running.', 'transient-heartbeat-guard' ) );
		}
		$job['status']      = 'cancelled';
		$job['finished_at'] = time();
		update_option( self::OPTION, $job, false );
		$this->release_lock( $job_id );
		Activity_Log::add( 'cleanup_cancelled', 'warning', sprintf( 'Cleanup cancelled after %d removals. Deleted entries cannot be restored; remaining expired entries were left untouched.', $job['removed'] ) );
		return $job;
	}

	/**
	 * Runs a job synchronously (tests and maintenance).
	 *
	 * @param array $args      Start arguments.
	 * @param int   $max_steps Iteration bound.
	 * @return array|\WP_Error
	 */
	public function run( array $args = array(), $max_steps = 10000 ) {
		$job = $this->start( $args );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		for ( $i = 0; $i < $max_steps && 'running' === $job['status']; $i++ ) {
			$job = $this->step( $job['id'] );
			if ( is_wp_error( $job ) ) {
				return $job;
			}
		}
		return $job;
	}

	/**
	 * Public job summary for JSON.
	 *
	 * @param array $job Job.
	 * @return array
	 */
	public static function summarize( array $job ) {
		$summary = $job;
		unset( $summary['items'], $summary['stores'] );
		$summary['progress'] = 'running' === $job['status']
			? ( $job['expected'] > 0 ? min( 99, (int) floor( 100 * $job['processed'] / $job['expected'] ) ) : 50 )
			: 100;
		return $summary;
	}
}
